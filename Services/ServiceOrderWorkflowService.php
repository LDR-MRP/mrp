<?php

class ServiceOrderWorkflowService
{
    use Loggable;

    private PDO $db;
    private Srv_ordenModel $ordenModel;
    private Srv_alcanceModel $alcanceModel;
    private Srv_inspeccionModel $inspeccionModel;
    private Srv_evidenciaModel $evidenciaModel;
    private ServiceOrderPolicy $policy;
    private ServiceOrderCostService $costService;

    public function __construct(
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_alcanceModel $alcanceModel = null,
        ?Srv_inspeccionModel $inspeccionModel = null,
        ?Srv_evidenciaModel $evidenciaModel = null,
        ?ServiceOrderPolicy $policy = null,
        ?ServiceOrderCostService $costService = null
    ) {
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->db = $this->ordenModel->getConexion();
        $this->alcanceModel = $alcanceModel ?? new Srv_alcanceModel();
        $this->inspeccionModel = $inspeccionModel ?? new Srv_inspeccionModel();
        $this->evidenciaModel = $evidenciaModel ?? new Srv_evidenciaModel();
        $this->policy = $policy ?? new ServiceOrderPolicy();
        $this->costService = $costService ?? new ServiceOrderCostService();
    }

    /**
     * Único punto de escritura de estatus para una OT existente.
     * El Request valida antes de invocarlo; se mantienen defensas de entrada aquí.
     * Para inspecciones, payload['guardar_archivos'] es un callback interno, nunca del cliente.
     */
    public function transition(
        int $idorden,
        ServiceOrderActionEnum $accion,
        array $user,
        array $payload = []
    ): ServiceResponse {
        if (!(($payload['guardar_archivos'] ?? null) instanceof Closure)) {
            unset($payload['guardar_archivos']);
        }
        $rutas = [];
        try {
            $comentario = $this->validateInput($accion, $payload);
            $this->persisted($this->db->beginTransaction());
            $orden = $this->ordenModel->getForUpdate($idorden);
            if (!$orden || !$this->policy->canView($user, $orden)) {
                throw new Exception('Orden no encontrada.', 404);
            }
            if (!$this->policy->can($user, $accion->permission())) {
                throw new Exception('No tienes permiso para esta acción.', 403);
            }
            $anterior = ServiceOrderStatusEnum::tryFrom((string)$orden['estatus']);
            if ($anterior === null || !in_array($anterior, $accion->fromStatuses(), true)) {
                throw new Exception('La acción no está permitida en el estatus actual.', 409);
            }
            $data = $this->applyAction($orden, $accion, $user, $payload, $rutas);
            $nuevo = $accion->to();
            $userId = (int)$user['id'];
            $this->persisted($this->ordenModel->updateStatus($idorden, $nuevo, $userId));
            $this->persisted($this->ordenModel->addHistory(
                $idorden, $accion, $anterior, $nuevo, $comentario, $userId
            ));
            $this->persisted($this->ordenModel->logAudit(
                $idorden, $accion->auditAction(), $comentario, (int)$user['id']
            ));
            $this->persisted($this->db->commit());
            return ServiceResponse::success(array_merge($data, ['estatus' => $nuevo->value]));
        } catch (InvalidArgumentException $e) {
            $this->revert($rutas);
            return ServiceResponse::validation($e->getMessage());
        } catch (PDOException | Error $e) {
            $this->revert($rutas);
            $this->logMessage($e, LogLevel::CRITICAL, ['idorden' => $idorden, 'accion' => $accion->value]);
            return ServiceResponse::error('Falla crítica de persistencia. Operación revertida.', 500);
        } catch (Exception $e) {
            $this->revert($rutas);
            $negocio = $e->getCode() >= 400 && $e->getCode() <= 409;
            $this->logMessage($e, $negocio ? LogLevel::WARNING : LogLevel::CRITICAL, [
                'idorden' => $idorden, 'accion' => $accion->value,
            ]);
            return ServiceResponse::error(
                $negocio ? $e->getMessage() : 'Falla crítica de persistencia. Operación revertida.',
                $negocio ? (int)$e->getCode() : 500
            );
        }
    }

    /**
     * Callback: fn(int $idinspeccion, array &$rutas): array.
     * Devuelve ['ids_evidencia' => int[], 'rutas' => string[]] tras insertar evidencias
     * en la conexión compartida. Debe anexar cada ruta NUEVA al segundo argumento
     * apenas la escribe, incluso si después lanza una excepción. No abre ni cierra transacciones.
     */
    public function inspect(
        int $idorden, array $user, array $payload = [], ?callable $guardarArchivos = null
    ): ServiceResponse {
        $payload['guardar_archivos'] = $guardarArchivos;
        return $this->transition($idorden, ServiceOrderActionEnum::INSPECCIONAR, $user, $payload);
    }

    public function submit(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::ENVIAR_AUTORIZACION, $user, $payload);
    }

    public function approve(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::AUTORIZAR, $user, $payload);
    }

    public function reject(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::NO_AUTORIZAR, $user, $payload);
    }

    public function start(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::INICIAR, $user, $payload);
    }

    public function requestExtra(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::SOLICITAR_ADICIONAL, $user, $payload);
    }

    public function approveExtra(
        int $idorden, int $idactividad, array $user, array $payload = []
    ): ServiceResponse {
        $payload['idactividad'] = $idactividad;
        return $this->transition($idorden, ServiceOrderActionEnum::AUTORIZAR_ADICIONAL, $user, $payload);
    }

    public function rejectExtra(
        int $idorden, int $idactividad, array $user, array $payload = []
    ): ServiceResponse {
        $payload['idactividad'] = $idactividad;
        return $this->transition($idorden, ServiceOrderActionEnum::RECHAZAR_ADICIONAL, $user, $payload);
    }

    public function sendToQuality(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::ENVIAR_CALIDAD, $user, $payload);
    }

    /** Mismo contrato de callback que inspect(); respuestas ya decodificadas y validadas. */
    public function qualityVerdict(
        int $idorden, array $user, array $payload = [], ?callable $guardarArchivos = null
    ): ServiceResponse {
        $accion = ($payload['resultado'] ?? null) === 'rechazada'
            ? ServiceOrderActionEnum::RECHAZAR_CALIDAD : ServiceOrderActionEnum::APROBAR_CALIDAD;
        $payload['guardar_archivos'] = $guardarArchivos;
        return $this->transition($idorden, $accion, $user, $payload);
    }

    public function close(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::CERRAR, $user, $payload);
    }

    public function cancel(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, ServiceOrderActionEnum::CANCELAR, $user, $payload);
    }

    private function validateInput(ServiceOrderActionEnum $accion, array $payload): ?string
    {
        $calidad = in_array($accion, [
            ServiceOrderActionEnum::APROBAR_CALIDAD, ServiceOrderActionEnum::RECHAZAR_CALIDAD,
        ], true);
        $comentario = $calidad ? ($payload['observaciones'] ?? null) : ($payload['comentario'] ?? null);
        if ($comentario !== null && !is_string($comentario)) {
            $this->invalid([$calidad ? 'observaciones' : 'comentario' => 'Debe ser texto.']);
        }
        $comentario = $comentario === null ? null : trim($comentario);
        if ($accion->requiresComment() && mb_strlen($comentario ?? '', 'UTF-8') < 10) {
            $this->invalid([$calidad ? 'observaciones' : 'comentario' => 'Debe tener al menos 10 caracteres.']);
        }
        if ($accion === ServiceOrderActionEnum::INSPECCIONAR) {
            if (!is_array($payload['respuestas'] ?? null)) {
                $this->invalid(['respuestas' => 'Se requiere un arreglo de respuestas.']);
            }
            $errores = ServiceChecklistEnum::validate('inspeccion_inicial', $payload['respuestas']);
            if ($errores) {
                $this->invalid($errores);
            }
        }
        if ($calidad) {
            $resultado = $accion === ServiceOrderActionEnum::APROBAR_CALIDAD ? 'aprobada' : 'rechazada';
            if (($payload['resultado'] ?? null) !== $resultado) {
                $this->invalid(['resultado' => 'El resultado no corresponde a la acción.']);
            }
            if (!is_array($payload['respuestas'] ?? null)) {
                $this->invalid(['respuestas' => 'Se requiere un arreglo de respuestas.']);
            }
        }
        return $comentario;
    }

    private function applyAction(
        array $orden, ServiceOrderActionEnum $accion, array $user, array $payload, array &$rutas
    ): array {
        $idorden = (int)$orden['idorden'];
        $userId = (int)$user['id'];
        if ($accion === ServiceOrderActionEnum::INSPECCIONAR) {
            $id = $this->createInspection($idorden, 'inicial', 0, $payload, $userId);
            $this->saveFiles($idorden, $id, 'inspeccion', 'foto', $payload, $rutas);
            return ['idinspeccion' => $id];
        }
        if (in_array($accion, [ServiceOrderActionEnum::APROBAR_CALIDAD, ServiceOrderActionEnum::RECHAZAR_CALIDAD], true)) {
            $tipo = ServiceTypeEnum::from($orden['tipo_servicio'])->qualityChecklist();
            $errores = ServiceChecklistEnum::validate($tipo->value, $payload['respuestas']);
            if ($errores) {
                $this->invalid($errores);
            }
            $intento = $this->inspeccionModel->countQualityAttempts($idorden) + 1;
            $id = $this->createInspection($idorden, 'calidad', $intento, $payload, $userId);
            $this->saveFiles($idorden, $id, 'calidad',
                $accion === ServiceOrderActionEnum::APROBAR_CALIDAD ? 'pdi' : null, $payload, $rutas);
            return ['idinspeccion' => $id, 'intento' => $intento];
        }
        if (in_array($accion, [ServiceOrderActionEnum::AUTORIZAR, ServiceOrderActionEnum::NO_AUTORIZAR,
            ServiceOrderActionEnum::CANCELAR], true)) {
            return [];
        }

        $actividades = $this->allRows('getActivities', $idorden);
        $originales = array_filter($actividades, static fn(array $a): bool => $a['origen'] === 'original');
        $pendientes = array_filter($actividades, static fn(array $a): bool =>
            $a['origen'] === 'adicional' && $a['estatus_autorizacion'] === 'pendiente');
        switch ($accion) {
            case ServiceOrderActionEnum::ENVIAR_AUTORIZACION:
                $errores = [];
                if (!$originales) {
                    $errores['actividades'] = 'Se requiere al menos una actividad original.';
                }
                if (empty($orden['fecha_compromiso'])) {
                    $errores['fecha_compromiso'] = 'La fecha de compromiso es obligatoria.';
                }
                if ((float)$orden['total_estimado'] <= 0) {
                    $errores['total_estimado'] = 'El total estimado debe ser mayor que cero.';
                }
                if ($errores) {
                    $this->invalid($errores);
                }
                return [];
            case ServiceOrderActionEnum::INICIAR:
                $asignaciones = $payload['asignaciones'] ?? [];
                if (!is_array($asignaciones)) {
                    $this->invalid(['asignaciones' => 'Debe ser un arreglo.']);
                }
                $porId = array_column($originales, null, 'idactividad');
                $vistos = [];
                foreach ($asignaciones as $index => $asignacion) {
                    $id = (int)($asignacion['idactividad'] ?? 0);
                    $tecnico = filter_var($asignacion['tecnicoid'] ?? null, FILTER_VALIDATE_INT);
                    if (!isset($porId[$id]) || isset($vistos[$id]) || $tecnico === false || $tecnico < 1) {
                        $this->invalid(['asignaciones.' . $index => 'Actividad original única y técnico válido requeridos.']);
                    }
                    $vistos[$id] = true;
                    $this->persisted($this->alcanceModel->updateActivity($idorden, $id, ['tecnicoid' => $tecnico], $userId));
                    $porId[$id]['tecnicoid'] = $tecnico;
                }
                foreach ($porId as $id => $actividad) {
                    if ((int)($actividad['tecnicoid'] ?? 0) < 1) {
                        $this->invalid(['actividades.' . $id . '.tecnicoid' => 'Asigna un técnico a cada actividad original.']);
                    }
                }
                return [];
            case ServiceOrderActionEnum::SOLICITAR_ADICIONAL:
                if ($pendientes) {
                    throw new Exception('Ya existe un adicional pendiente de autorización.', 409);
                }
                return $this->createExtra($idorden, $payload, $userId);
            case ServiceOrderActionEnum::AUTORIZAR_ADICIONAL:
            case ServiceOrderActionEnum::RECHAZAR_ADICIONAL:
                $id = (int)($payload['idactividad'] ?? 0);
                $extra = $this->alcanceModel->getActivity($idorden, $id);
                if (!$extra) {
                    throw new Exception('Adicional no encontrado.', 404);
                }
                if ($extra['origen'] !== 'adicional' || $extra['estatus_autorizacion'] !== 'pendiente'
                    || count($pendientes) !== 1) {
                    throw new Exception('El adicional no está pendiente de resolución.', 409);
                }
                $aprobado = $accion === ServiceOrderActionEnum::AUTORIZAR_ADICIONAL;
                $this->persisted($this->alcanceModel->resolveExtra($idorden, $id, $aprobado, $userId));
                return $aprobado ? $this->updateTotals($orden, $userId, false) : [];
            case ServiceOrderActionEnum::ENVIAR_CALIDAD:
                if ($pendientes) {
                    throw new Exception('Hay adicionales pendientes de autorización.', 409);
                }
                foreach ($actividades as $actividad) {
                    if ($this->authorized($actividad) && (empty($actividad['fecha_fin'])
                        || !$this->captured($actividad['horas_reales'] ?? null))) {
                        $this->invalid(['actividades.' . $actividad['idactividad'] => 'Captura fecha de fin y horas reales.']);
                    }
                }
                return [];
            case ServiceOrderActionEnum::CERRAR:
                $materiales = $this->allRows('getMaterials', $idorden);
                $autorizadas = [];
                foreach ($actividades as $actividad) {
                    if ($this->authorized($actividad)) {
                        $autorizadas[(int)$actividad['idactividad']] = true;
                        if (!$this->captured($actividad['costo_real'] ?? null)) {
                            $this->invalid(['actividades.' . $actividad['idactividad'] . '.costo_real' => 'Captura el costo real.']);
                        }
                    }
                }
                if (!$autorizadas) {
                    $this->invalid(['actividades' => 'Se requieren actividades con costos reales capturados.']);
                }
                foreach ($materiales as $material) {
                    if (($material['idactividad'] === null || isset($autorizadas[(int)$material['idactividad']]))
                        && (!$this->captured($material['cantidad_consumida'] ?? null)
                            || !$this->captured($material['costo_unitario_real'] ?? null))) {
                        $this->invalid(['materiales.' . $material['idmaterial'] => 'Captura consumo y costo unitario real.']);
                    }
                }
                if (!$this->evidenciaModel->list($idorden, ['etapa' => 'cierre', 'tipo_archivo' => 'foto', 'limit' => 1])) {
                    $this->invalid(['evidencias' => 'Se requiere al menos una foto de cierre.']);
                }
                return $this->updateTotals($orden, $userId, true);
            default:
                throw new Exception('Acción no disponible para una OT existente.', 409);
        }
    }

    private function createExtra(int $idorden, array $payload, int $userId): array
    {
        if (!is_string($payload['descripcion'] ?? null) || trim($payload['descripcion']) === ''
            || mb_strlen($payload['descripcion'], 'UTF-8') > 500) {
            $this->invalid(['descripcion' => 'Se requiere una descripción de hasta 500 caracteres.']);
        }
        foreach (['horas_estimadas', 'costo_estimado'] as $campo) {
            if (!$this->captured($payload[$campo] ?? null)) {
                $this->invalid([$campo => 'Se requiere un número mayor o igual a cero.']);
            }
        }
        if (!is_array($payload['materiales'] ?? [])) {
            $this->invalid(['materiales' => 'Debe ser un arreglo.']);
        }
        $id = $this->alcanceModel->insertActivity($idorden, [
            'origen' => 'adicional', 'estatus_autorizacion' => 'pendiente',
            'descripcion' => trim($payload['descripcion']), 'horas_estimadas' => $payload['horas_estimadas'],
            'costo_estimado' => $payload['costo_estimado'],
        ], $userId);
        $this->persisted($id);
        foreach ($payload['materiales'] ?? [] as $index => $material) {
            if (!is_array($material) || !is_string($material['descripcion'] ?? null)
                || trim($material['descripcion']) === '' || mb_strlen($material['descripcion'], 'UTF-8') > 255
                || !$this->captured($material['cantidad_estimada'] ?? null)
                || !$this->captured($material['costo_unitario_estimado'] ?? null)) {
                $this->invalid(['materiales.' . $index => 'Descripción, cantidad y costo estimados válidos requeridos.']);
            }
            $this->persisted($this->alcanceModel->insertMaterial($idorden, [
                'idactividad' => $id, 'descripcion' => trim($material['descripcion']),
                'unidad' => $material['unidad'] ?? null, 'cantidad_estimada' => $material['cantidad_estimada'],
                'costo_unitario_estimado' => $material['costo_unitario_estimado'],
            ], $userId));
        }
        return ['idactividad' => $id];
    }

    private function createInspection(int $idorden, string $tipo, int $intento, array $payload, int $userId): int
    {
        $id = $this->inspeccionModel->create($idorden, [
            'tipo' => $tipo, 'intento' => $intento, 'resultado' => $tipo === 'calidad' ? $payload['resultado'] : null,
            'respuestas' => json_encode($payload['respuestas'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'observaciones' => $payload['observaciones'] ?? null,
        ], $userId);
        $this->persisted($id);
        return $id;
    }

    private function saveFiles(
        int $idorden, int $idinspeccion, string $etapa, ?string $tipoRequerido, array $payload, array &$rutas
    ): void {
        $guardar = $payload['guardar_archivos'] ?? null;
        $ids = [];
        if ($guardar !== null) {
            if (!($guardar instanceof Closure)) {
                throw new UnexpectedValueException('Callback de evidencias inválido.');
            }
            $guardados = $guardar($idinspeccion, $rutas);
            if (is_array($guardados) && is_array($guardados['rutas'] ?? null)) {
                $rutas = array_merge($rutas, $guardados['rutas']);
            }
            if (!is_array($guardados) || !is_array($guardados['ids_evidencia'] ?? null)
                || !is_array($guardados['rutas'] ?? null)) {
                throw new UnexpectedValueException('Resultado del callback de evidencias inválido.');
            }
            $ids = $guardados['ids_evidencia'];
        }
        $encontrado = false;
        foreach ($ids as $id) {
            $evidencia = $this->evidenciaModel->get((int)$id);
            if (!$evidencia || (int)$evidencia['idorden'] !== $idorden
                || (int)$evidencia['idinspeccion'] !== $idinspeccion || $evidencia['etapa'] !== $etapa) {
                throw new UnexpectedValueException('La evidencia no pertenece al dictamen actual.');
            }
            $encontrado = $encontrado || $evidencia['tipo_archivo'] === $tipoRequerido;
        }
        if ($tipoRequerido !== null && !$encontrado) {
            $this->invalid([$tipoRequerido === 'pdi' ? 'pdi' : 'fotos' =>
                $tipoRequerido === 'pdi' ? 'Debes cargar un PDI en este dictamen.' : 'Debes guardar al menos una foto.']);
        }
    }

    /** Recorre todas las páginas: una OT con más de 500 filas no se calcula parcialmente. */
    private function allRows(string $method, int $idorden): array
    {
        $rows = [];
        $offset = 0;
        do {
            $page = $this->alcanceModel->$method($idorden, 500, $offset);
            $rows = array_merge($rows, $page);
            $offset += 500;
        } while (count($page) === 500);
        return $rows;
    }

    private function updateTotals(array $orden, int $userId, bool $cerrar): array
    {
        $id = (int)$orden['idorden'];
        $costos = $this->costService->calculate($this->allRows('getActivities', $id), $this->allRows('getMaterials', $id));
        $real = $cerrar ? $costos['real']['total'] : (isset($orden['total_real']) ? (float)$orden['total_real'] : null);
        $this->persisted($this->ordenModel->updateTotals($id, $costos['estimado']['total'], $real, $userId));
        return $cerrar ? ['total_real' => $real, 'total_estimado' => $costos['estimado']['total']]
            : ['total_estimado' => $costos['estimado']['total']];
    }

    private function authorized(array $actividad): bool
    {
        return $actividad['origen'] === 'original' || $actividad['estatus_autorizacion'] === 'autorizada';
    }

    private function captured(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float)$value) && (float)$value >= 0;
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir la operación.', 500);
        }
    }

    private function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function revert(array $rutas): void
    {
        try {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        } catch (Throwable $e) {
            $this->logMessage($e, LogLevel::CRITICAL, ['action' => 'rollback_service_order']);
        } finally {
            foreach (array_unique(array_filter($rutas, 'is_string')) as $ruta) {
                if (is_file($ruta) && !unlink($ruta)) {
                    $this->logMessage('No se pudo limpiar una evidencia revertida.', LogLevel::CRITICAL);
                }
            }
        }
    }
}
