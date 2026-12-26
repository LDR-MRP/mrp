<?php

class Srv_evidenciasService
{
    use Loggable;

    private const MAX_BYTES = 10 * 1024 * 1024;
    /** Por envío de inspección o dictamen: fotos generales, fotos por reactivo y PDI. */
    public const MAX_ARCHIVOS_ENVIO = 20;
    /** Igual a post_max_size (100M): por encima, PHP descarta el envío completo. */
    public const MAX_BYTES_ENVIO = 100 * 1024 * 1024;
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
    ];

    private PDO $db;
    private Srv_ordenModel $ordenModel;
    private Srv_evidenciaModel $evidenciaModel;
    private Srv_inspeccionModel $inspeccionModel;
    private Srv_permisosService $policy;
    private ?Srv_flujoService $workflow;

    public function __construct(
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_evidenciaModel $evidenciaModel = null,
        ?Srv_inspeccionModel $inspeccionModel = null,
        ?Srv_permisosService $policy = null,
        ?Srv_flujoService $workflow = null,
        private ?Srv_alcanceModel $alcanceModel = null,
        private ?Srv_bandejaModel $bandejaModel = null
    ) {
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->db = $this->ordenModel->getConexion();
        $this->evidenciaModel = $evidenciaModel ?? new Srv_evidenciaModel();
        $this->inspeccionModel = $inspeccionModel ?? new Srv_inspeccionModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->workflow = $workflow;
    }

    /** #24. Las rutas devueltas son internas; nunca enviarlas al cliente. */
    public function store(
        int $idorden, string $etapa, array $files, array $user,
        ?int $idinspeccion = null, string $tipoArchivo = 'foto', ?int $idactividad = null, ?string $tipoDocumento = null,
        mixed $importeCotizacion = null
    ): array {
        $rutas = [];
        if ($this->db->inTransaction()) {
            throw new LogicException('Para inspecciones usa workflowFiles().');
        }
        try {
            $this->persisted($this->db->beginTransaction());
            $order = $this->writableOrder($idorden, $user, 'w');
            if ($idactividad !== null || $tipoDocumento !== null) {
                $this->validateDocument($order, $idactividad, $tipoDocumento, $tipoArchivo, $idinspeccion);
            }
            if ($tipoDocumento === 'cotizacion'
                && (!is_numeric($importeCotizacion) || !is_finite((float)$importeCotizacion) || (float)$importeCotizacion <= 0
                    || !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', (string)$importeCotizacion))) {
                $this->invalid(['importe_cotizacion' => 'Captura un importe de cotización mayor que cero, con hasta dos decimales.']);
            }
            $this->validateContext($idorden, $etapa, $tipoArchivo, $idinspeccion);
            $entries = $this->entries($files, $tipoArchivo, 'archivos');
            $validated = $this->validateFiles($entries);
            $result = $this->writeFiles($idorden, $etapa, $validated, $user, $idinspeccion, $rutas, $idactividad, $tipoDocumento);
            if ($tipoDocumento === 'cotizacion') {
                $this->persisted($this->alcanceModel->updateActivity($idorden, $idactividad,
                    ['costo_estimado' => (string)$importeCotizacion], (int)$user['id']));
                $total = (new Srv_costosService())->estimatedOrder($idorden, $this->alcanceModel);
                $this->persisted($this->ordenModel->updateTotals($idorden, $total,
                    isset($order['total_real']) ? (float)$order['total_real'] : null, (int)$user['id']));
            }
            if ($tipoDocumento !== null) {
                $this->persisted($this->ordenModel->logAudit($idorden, AuditAction::UPDATED,
                    'Documento de proveedor: ' . $tipoDocumento . ', actividad ' . $idactividad, (int)$user['id']));
            }
            $this->persisted($this->db->commit());
            return $result;
        } catch (Throwable $e) {
            try {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } finally {
                foreach ($rutas as $ruta) {
                    if (is_file($ruta) && !unlink($ruta)) {
                        throw new RuntimeException('No se pudo limpiar una evidencia revertida.', 500, $e);
                    }
                }
            }
            throw $e;
        }
    }

    /** #10: el Workflow conserva la única transacción y el cambio de estatus. */
    public function inspect(int $idorden, array $user, array $payload, array $files): ServiceResponse
    {
        return $this->flow()->inspect(
            $idorden, $user, $payload, $this->workflowFiles($idorden, 'inspeccion', $files, $user)
        );
    }

    /** #21: PDI y fotos se vinculan al dictamen creado por el Workflow. */
    public function qualityVerdict(int $idorden, array $user, array $payload, array $files): ServiceResponse
    {
        return $this->flow()->qualityVerdict(
            $idorden, $user, $payload, $this->workflowFiles($idorden, 'calidad', $files, $user)
        );
    }

    /** No inicia, confirma ni revierte transacciones. Nunca recibir este Closure del cliente. */
    public function workflowFiles(int $idorden, string $etapa, array $files, array $user): Closure
    {
        return function (int $idinspeccion, array &$rutas) use ($idorden, $etapa, $files, $user): array {
            if (!$this->db->inTransaction()) {
                throw new LogicException('El Workflow debe iniciar la transacción.');
            }
            if (!in_array($etapa, ['inspeccion', 'calidad'], true)) {
                $this->invalid(['etapa' => 'Etapa de inspección inválida.']);
            }
            $this->writableOrder($idorden, $user, $etapa === 'calidad' ? 'u' : 'w');
            $this->validateContext($idorden, $etapa, 'foto', $idinspeccion);
            $entries = $this->entries($files['fotos'] ?? [], 'foto', 'fotos');
            if ($etapa === 'calidad' && isset($files['pdi'])
                && ($files['pdi']['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
                $entries = array_merge($entries, $this->entries($files['pdi'], 'pdi', 'pdi'));
            }
            // foto_reactivo[clave][]: el Workflow comprueba la clave, la respuesta y la cantidad.
            if (isset($files['foto_reactivo'])) {
                $entries = array_merge($entries, $this->itemEntries($files['foto_reactivo']));
            }
            // Rechazar calidad puede no incluir archivos; el Workflow exige el PDI al aprobar.
            $validated = $this->validateFiles($entries, $etapa === 'calidad', self::MAX_ARCHIVOS_ENVIO);
            return $this->writeFiles($idorden, $etapa, $validated, $user, $idinspeccion, $rutas);
        };
    }

    /** #25. Omite ruta, usuario de auditoría y demás campos internos. */
    public function list(int $idorden, array $user): array
    {
        $this->visibleOrder($idorden, $user);
        $this->permission($user, 'r');
        $rows = [];
        $offset = 0;
        do {
            $page = $this->evidenciaModel->list($idorden, ['limit' => 500, 'offset' => $offset]);
            foreach ($page as $row) {
                $item = array_intersect_key($row, array_flip([
                    'idevidencia', 'etapa', 'tipo_archivo', 'idinspeccion', 'reactivo_clave', 'nombre_original', 'mime', 'tamano', 'created_at', 'idactividad', 'tipo_documento',
                ]));
                foreach (['idevidencia', 'tamano', 'idinspeccion'] as $key) {
                    $item[$key] = isset($item[$key]) ? (int)$item[$key] : null;
                }
                if (isset($item['idactividad'])) {
                    $item['idactividad'] = (int)$item['idactividad'];
                }
                $item['url'] = 'api/v1/service-orders/evidences/' . $item['idevidencia'] . '/file';
                $rows[] = $item;
            }
            $offset += 500;
        } while (count($page) === 500);
        return $rows;
    }

    /** #26. Excepción explícita al servicio sin cabeceras: entrega binaria solicitada. */
    public function download(int $idevidencia, array $user): void
    {
        $row = $this->evidenciaModel->get($idevidencia);
        if (!$row) {
            throw new Exception('Evidencia no encontrada.', 404);
        }
        $order = $this->ordenModel->get((int)$row['idorden']);
        if (!$order || (!($this->policy->can($user, 'r') && $this->policy->canView($user, $order))
            && !$this->canDownloadRejection($row, $user))) {
            throw new Exception('Evidencia no encontrada.', 404);
        }
        $root = realpath($this->projectRoot() . '/storage/srv_evidencias');
        $path = realpath($this->projectRoot() . '/' . $row['ruta']);
        if ($root === false || $path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)
            || !is_file($path) || !is_readable($path) || !isset(self::EXTENSIONS[$row['mime']])) {
            throw new Exception('Evidencia no encontrada.', 404);
        }
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new Exception('Evidencia no encontrada.', 404);
        }
        try {
            $name = $this->safeName((string)$row['nombre_original']);
            $fallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
            $stat = fstat($stream);
            if ($stat === false) {
                throw new RuntimeException('No se pudo determinar el tamaño de la evidencia.', 500);
            }
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (headers_sent($f, $l)) {
                $this->logMessage('Cabeceras de descarga ya enviadas en ' . $f . ':' . $l, LogLevel::CRITICAL);
                throw new RuntimeException('No se pudo iniciar la descarga de la evidencia.', 500);
            }
            $this->sendDownloadHeader('Content-Type: ' . $row['mime']);
            $this->sendDownloadHeader('X-Content-Type-Options: nosniff');
            $this->sendDownloadHeader('Content-Length: ' . (string)$stat['size']);
            $this->sendDownloadHeader('Content-Disposition: inline; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            $this->sendDownloadHeader('Cache-Control: private, no-store');
            fpassthru($stream);
        } finally {
            fclose($stream);
        }
    }

    private function canDownloadRejection(array $row, array $user): bool
    {
        if (!defined('SRV_BANDEJA') || !$this->policy->can($user, 'r', SRV_BANDEJA)
            || ($row['etapa'] ?? null) !== 'calidad' || empty($row['idinspeccion'])
            || isset($row['idactividad']) || isset($row['tipo_documento'])) return false;
        $model = $this->bandejaModel ??= new Srv_bandejaModel();
        $orderId = (int)$row['idorden'];
        foreach ($model->activities((int)$user['id'], null, $orderId) as $activity) {
            if (!Srv_bandejaModel::currentReprocess($activity)) continue;
            $latest = $model->latestQualityRejection($orderId);
            return $latest && (int)$latest['idinspeccion'] === (int)$row['idinspeccion'];
        }
        return false;
    }

    private function entries(mixed $files, string $tipo, string $field): array
    {
        if (!is_array($files)) {
            $this->invalid([$field . '.0' => 'La carga HTTP del archivo no es válida.']);
        }
        if (array_key_exists('tmp_name', $files)) {
            if (is_array($files['tmp_name'])) {
                $rows = [];
                foreach ($files['tmp_name'] as $i => $tmp) {
                    foreach (['tmp_name', 'name', 'error', 'size'] as $key) {
                        $rows[$i][$key] = is_array($files[$key] ?? null) ? ($files[$key][$i] ?? null) : null;
                    }
                }
                $files = $rows;
            } else {
                $files = [$files];
            }
        }
        $entries = [];
        foreach ($files as $i => $file) {
            // El navegador envía los campos de archivo vacíos con este código: no son una carga.
            if (is_array($file) && ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $entries[] = ['file' => $file, 'tipo' => $tipo, 'field' => $field . '.' . $i, 'indice' => (string)$i];
        }
        return $entries;
    }

    /**
     * foto_reactivo[clave] (un archivo) o foto_reactivo[clave][] (varios), con la forma de $_FILES.
     * Cada entrada lleva su clave; el campo de error es foto_reactivo.<clave>.<índice>.
     */
    private function itemEntries(mixed $files): array
    {
        if (!is_array($files) || !is_array($files['tmp_name'] ?? null)) {
            $this->invalid(['foto_reactivo' => 'La carga HTTP del archivo no es válida.']);
        }
        $entries = [];
        foreach (array_keys($files['tmp_name']) as $clave) {
            $clave = (string)$clave;
            if (strlen($clave) > 60) {
                $this->invalid(['foto_reactivo' => 'El reactivo no pertenece al checklist.']);
            }
            $group = [];
            foreach (['tmp_name', 'name', 'error', 'size'] as $key) {
                $group[$key] = is_array($files[$key] ?? null) ? ($files[$key][$clave] ?? null) : null;
            }
            foreach ($this->entries($group, 'foto', 'foto_reactivo.' . $clave) as $entry) {
                $entries[] = $entry + ['reactivo' => $clave];
            }
        }
        return $entries;
    }

    private function validateFiles(array $entries, bool $allowEmpty = false, int $max = 10): array
    {
        if (count($entries) > $max) {
            $this->invalid([$entries[$max]['field'] => $max === 10 ? 'Máximo 10 archivos por petición.'
                : "Máximo {$max} archivos por envío, contando fotos generales, fotos por reactivo y PDI."]);
        }
        if (!$entries && !$allowEmpty) {
            $this->invalid(['archivos.0' => 'Se requiere al menos un archivo.']);
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $total = 0;
        foreach ($entries as &$entry) {
            $file = $entry['file'];
            $field = $entry['field'];
            if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !$this->isUploadedFile($file['tmp_name'])) {
                $this->invalid([$field => 'La carga HTTP del archivo no es válida.']);
            }
            $size = filesize($file['tmp_name']);
            if ($size === false || $size <= 0 || $size > self::MAX_BYTES) {
                $this->invalid([$field => 'El archivo debe pesar entre 1 byte y 10 MB.']);
            }
            if (!is_string($file['name'] ?? null)) {
                $this->invalid([$field => 'El nombre del archivo no es válido.']);
            }
            $name = basename(str_replace('\\', '/', $file['name']));
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $extension = $extension === 'jpeg' ? 'jpg' : $extension;
            if (!in_array($extension, self::EXTENSIONS, true)) {
                $this->invalid([$field => 'La extensión del archivo no está permitida.']);
            }
            $mime = $finfo->file($file['tmp_name']);
            if (!isset(self::EXTENSIONS[$mime]) || ($entry['tipo'] === 'foto' && $mime === 'application/pdf')) {
                $this->invalid([$field => 'El tipo real del archivo no está permitido.']);
            }
            if (self::EXTENSIONS[$mime] !== $extension) {
                $this->invalid([$field => 'El contenido del archivo no coincide con su extensión.']);
            }
            $entry['mime'] = $mime;
            $entry['tamano'] = $size;
            $entry['nombre_original'] = $this->safeName($file['name']);
            $total += $size;
            if ($total > self::MAX_BYTES_ENVIO) {
                $this->invalid([$field => 'Los archivos suman más de 100 MB, el máximo por envío.']);
            }
        }
        unset($entry);
        return $entries;
    }

    private function writeFiles(
        int $idorden, string $etapa, array $entries, array $user, ?int $idinspeccion, array &$rutas,
        ?int $idactividad = null, ?string $tipoDocumento = null
    ): array {
        $result = ['ids_evidencia' => [], 'rutas' => [], 'evidencias' => []];
        if (!$entries) {
            return $result;
        }
        $relative = 'storage/srv_evidencias/' . $idorden;
        $directory = $this->projectRoot() . '/' . $relative;
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear la carpeta de evidencias.', 500);
        }
        $root = realpath($this->projectRoot() . '/storage/srv_evidencias');
        $directory = realpath($directory);
        if ($root === false || $directory === false || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Carpeta de evidencias inválida.', 500);
        }
        foreach ($entries as $entry) {
            do {
                $name = bin2hex(random_bytes(16)) . '.' . self::EXTENSIONS[$entry['mime']];
                $path = $directory . '/' . $name;
            } while (file_exists($path) || is_link($path));
            if (!$this->moveUploadedFile($entry['file']['tmp_name'], $path)) {
                throw new RuntimeException('No se pudo guardar una evidencia.', 500);
            }
            $rutas[] = $path;
            $result['rutas'][] = $path;
            if (!chmod($path, 0640)) {
                throw new RuntimeException('No se pudieron proteger los permisos de la evidencia.', 500);
            }
            $id = $this->evidenciaModel->create($idorden, [
                'etapa' => $etapa, 'tipo_archivo' => $entry['tipo'], 'idinspeccion' => $idinspeccion,
                'reactivo_clave' => $entry['reactivo'] ?? null,
                'ruta' => $relative . '/' . $name, 'nombre_original' => $entry['nombre_original'],
                'mime' => $entry['mime'], 'tamano' => $entry['tamano'],
                'idactividad' => $idactividad, 'tipo_documento' => $tipoDocumento,
            ], (int)$user['id']);
            $this->persisted($id);
            $result['ids_evidencia'][] = $id;
            $result['evidencias'][] = ['idevidencia' => $id, 'nombre_original' => $entry['nombre_original']];
        }
        return $result;
    }

    private function validateDocument(array $order, ?int $activityId, ?string $document, string $type, ?int $inspection): void
    {
        if (!$activityId || !in_array($document, ['cotizacion', 'factura'], true)
            || $type !== 'documento' || $inspection !== null) {
            $this->invalid(['tipo_documento' => 'Se requiere cotización o factura vinculada a una actividad.']);
        }
        $activity = ($this->alcanceModel ??= new Srv_alcanceModel())->getActivity((int)$order['idorden'], $activityId);
        if (!$activity || ($activity['tipo_ejecutor'] ?? 'tecnico') !== 'proveedor') {
            $this->invalid(['idactividad' => 'Selecciona una actividad vigente de proveedor de esta OT.']);
        }
        if (!isset($activity['idproveedor_mrp'])) {
            $this->invalid(['idproveedor_mrp' => 'Selecciona el proveedor antes de cargar la cotización']);
        }
        $pending = $activity['origen'] === 'original'
            ? in_array($order['estatus'], [Srv_estatusEnum::INSPECCIONADA->value, Srv_estatusEnum::POR_AUTORIZAR->value], true)
            : $activity['estatus_autorizacion'] === 'pendiente';
        if ($document === 'cotizacion' && !$pending) {
            throw new Exception('La cotización se registra antes de autorizar la actividad.', 409);
        }
        if ($document === 'factura' && ($pending
            || ($activity['origen'] !== 'original' && $activity['estatus_autorizacion'] !== 'autorizada')
            || !in_array($order['estatus'], [Srv_estatusEnum::EN_PROCESO->value, Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR->value, Srv_estatusEnum::EN_CALIDAD->value, Srv_estatusEnum::LIBERADA->value], true))) {
            throw new Exception('La factura requiere una actividad de proveedor autorizada y en ejecución o cierre.', 409);
        }
    }

    private function validateContext(int $idorden, string $etapa, string $tipo, ?int $idinspeccion): void
    {
        if (!in_array($etapa, ['inspeccion', 'avance', 'calidad', 'cierre'], true)) {
            $this->invalid(['etapa' => 'Etapa de evidencia inválida.']);
        }
        if (!in_array($tipo, ['foto', 'pdi', 'documento'], true)) {
            $this->invalid(['tipo_archivo' => 'Tipo de evidencia inválido.']);
        }
        if ($tipo === 'pdi' && ($etapa !== 'calidad' || $idinspeccion === null)) {
            $this->invalid(['idinspeccion' => 'El PDI debe pertenecer a un dictamen de calidad.']);
        }
        if ($idinspeccion !== null) {
            $inspection = $this->inspeccionModel->get($idorden, $idinspeccion);
            if (!$inspection || !in_array($etapa, ['inspeccion', 'calidad'], true)
                || $inspection['tipo'] !== ($etapa === 'inspeccion' ? 'inicial' : 'calidad')) {
                $this->invalid(['idinspeccion' => 'La inspección no corresponde a la OT y etapa.']);
            }
        }
    }

    private function visibleOrder(int $idorden, array $user, bool $lock = false): array
    {
        $order = $lock ? $this->ordenModel->getForUpdate($idorden) : $this->ordenModel->get($idorden);
        if (!$order || !$this->policy->canView($user, $order)) {
            throw new Exception('Orden no encontrada.', 404);
        }
        return $order;
    }

    private function writableOrder(int $idorden, array $user, string $permission): array
    {
        $order = $this->visibleOrder($idorden, $user, true);
        $this->permission($user, $permission);
        if (Srv_estatusEnum::from($order['estatus'])->isFinal()) {
            throw new Exception('No se pueden agregar evidencias a esta orden.', 409);
        }
        return $order;
    }

    private function permission(array $user, string $permission): void
    {
        if (!$this->policy->can($user, $permission)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    private function safeName(string $name): string
    {
        $name = mb_convert_encoding($name, 'UTF-8', 'UTF-8');
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/\p{C}/u', '', $name);
        $name = trim(str_replace(['"', ':', ';'], '_', $name), " .\t\n\r\0\x0B");
        return mb_substr($name === '' ? 'archivo' : $name, 0, 255, 'UTF-8');
    }

    protected function projectRoot(): string
    {
        return dirname(__DIR__);
    }

    /** Punto de sustitución para comprobar las cabeceras en CLI. */
    protected function sendDownloadHeader(string $header): void
    {
        header($header);
    }

    // Puntos de sustitución para pruebas CLI; producción siempre usa la carga HTTP nativa.
    protected function isUploadedFile(string $path): bool
    {
        return is_uploaded_file($path);
    }

    protected function moveUploadedFile(string $source, string $destination): bool
    {
        return move_uploaded_file($source, $destination);
    }

    private function flow(): Srv_flujoService
    {
        return $this->workflow ??= new Srv_flujoService(
            $this->ordenModel, null, $this->inspeccionModel, $this->evidenciaModel, $this->policy
        );
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir la evidencia.', 500);
        }
    }

    private function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 422);
    }
}
