<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Reutiliza los dobles transaccionales de integración y ejecuta los servicios reales.
ob_start();
require __DIR__ . '/test_integracion.php';
ob_end_clean();
$checks = 0;

class ExternalPolicy extends Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool
    {
        return !($permiso === 'w' && !empty($user['deny_write']))
            && !($permiso === 'r' && !empty($user['deny_read'])) && parent::can($user, $permiso, $modulo);
    }
}

class ExternalProvider extends Srv_proveedorMrpModel
{
    use EnMemoria;
    public array $row = ['id' => '18446744073709551615', 'razon_social' => 'Proveedor ficticio', 'rfc' => 'XAXX010101000'];
    public array $alternate = ['id' => '1000000001', 'razon_social' => 'Otro proveedor ficticio', 'rfc' => 'XAXX010101000'];
    public bool $eligible = true;
    public int $plantId = 1;
    public int $identityCalls = 0;

    public function findEligible(string $id, int $plantId): array|false
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('Elegibilidad fuera de la transacción OT.'); }
        if (!$this->eligible || $plantId !== $this->plantId) { return false; }
        return match ($id) {
            $this->row['id'] => $this->row,
            $this->alternate['id'] => $this->alternate,
            default => false,
        };
    }

    public function identities(array $ids, int $plantId): array
    {
        $this->identityCalls++;
        $rows = array_filter([$this->row, $this->alternate], static fn(array $row): bool => in_array($row['id'], $ids, true));
        return array_map(fn(array $row): array => $row + ['elegible' => (int)($this->eligible && $plantId === $this->plantId)], $rows);
    }
}

class ExternalDocuments extends Srv_evidenciaModel
{
    use EnMemoria;
    public function create(int $orderId, array $data, int $userId): int
    {
        return $this->add('evidencias', 'idevidencia', ['idorden' => $orderId] + $data);
    }

    public function list(int $orderId, array $filters = []): array
    {
        $where = array_intersect_key($filters, array_flip(['etapa', 'idactividad', 'tipo_documento', 'tipo_archivo', 'estado']));
        return array_slice(array_values(array_filter($this->of('evidencias', $orderId, 0),
            fn(array $row): bool => !array_diff_assoc($where, array_intersect_key($row, $where)))),
            (int)($filters['offset'] ?? 0), (int)($filters['limit'] ?? 100));
    }
}

require_once dirname(__DIR__, 2) . '/Services/Srv_tiemposService.php';
require_once dirname(__DIR__, 2) . '/Services/Srv_tramosService.php';
class ExternalOrders extends OrdenFake
{
    public function getHistory(int $id, int $limit = 100, int $offset = 0): array
    {
        return $this->get($id)['test_history'] ?? array_values(array_map(
            fn($row) => $row + ['created_at' => '2026-12-19 12:00:00'],
            array_filter($this->getConexion()->t['historial'], fn($row) => $row['idorden'] === $id)));

    }
    public function captureAuthor(int $userId): string { return 'Coordinador de prueba'; }
}

class ExternalRates extends EstimateTarifaFake
{
    public function __construct(private PDO $connection) {}
    public function lockActiveRate(int $technician): array
    {
        if (!$this->connection->inTransaction()) throw new LogicException('Tarifa fuera de transacción.');
        $rate = [7 => '50.0000', 8 => '100.0000', 9 => '75.0000'][$technician] ?? null;
        if ($rate === null) throw new Exception('El técnico no tiene salario activo configurado.', 422);
        return ['tarifa_hora' => $rate, 'idhistorial_tarifa' => $technician];
    }
}
class ExternalSegments extends Srv_tramoModel
{
    use EnMemoria;
    public function measuredActivities(int $orderId): array { return []; }
    public function openByOrder(int $orderId): array { return []; }
    public function byOrder(int $orderId): array { return []; }
    public function overlapsWork(int $technicianId, string $start, string $end, int $exceptId): bool
    {
        foreach ($this->pdo->t['tramos'] ?? [] as $row) {
            if ($row['tecnicoid'] === $technicianId && $row['inicio'] < $end && $row['fin'] > $start) return true;
        }
        return false;
    }
    public function createClosed(array $data, string $now, int $userId): int
    {
        $this->pdo->t['tramos'] ??= [];
        return $this->add('tramos', 'idtramo', $data);
    }
    public function totals(int $activityId, ?int $cycle = null): array
    {
        $rows = array_values(array_filter($this->pdo->t['tramos'] ?? [], fn($t) => $t['idactividad'] === $activityId
            && ($cycle === null || $t['ciclo'] === $cycle)));
        return ['tramos' => count($rows), 'abiertos' => 0, 'inicio' => $rows[0]['inicio'] ?? null,
            'fin' => $rows[0]['fin'] ?? null, 'segundos_trabajo' => $rows ? strtotime($rows[0]['fin']) - strtotime($rows[0]['inicio']) : 0];
    }
}

try {
    $pdo = new IntegracionPDO();
    $pdo->t['evidencias'] = [];
    $policy = new ExternalPolicy();
    $orders = new ExternalOrders($pdo);
    $scope = new AlcanceFake($pdo);
    $agenda = new AgendaFake($pdo);
    $segments = new ExternalSegments($pdo);
    $docs = new ExternalDocuments($pdo);
    $provider = new ExternalProvider($pdo);
    $inspections = new InspeccionFake($pdo);
    $user = ['id' => 7, 'plantaid' => 1];
    $service = new Srv_ordenesService($orders, $scope, $inspections, $docs, $policy, null, new Srv_vinService(),
        new Srv_catalogosService(new CatalogoFake($pdo), $policy), null, $agenda, $segments, $provider, new ExternalRates($pdo));
    $flow = new Srv_flujoService($orders, $scope, $inspections, $docs, $policy, null, null, $agenda, $segments, null, new EstimateTarifaFake(), $provider);
    $evidence = new Srv_evidenciasService($orders, $docs, $inspections, $policy, $flow, $scope);

    $expect = function (int $code, Closure $call, string $case) use ($pdo): mixed {
        $before = $pdo->t;
        $response = $call();
        verify($response->code === $code, $case . ': esperado ' . $code . ', recibido ' . $response->code);
        verify(!$pdo->inTransaction(), $case . ': dejó transacción abierta.');
        verify($code < 400 || $before === $pdo->t, $case . ': modificó datos pese al error.');
        return $response->data;
    };
    $rejectUpload = function (int $id, int $act, string $kind, int $code) use ($evidence, $user, $pdo): void {
        $before = $pdo->t;
        try {
            $evidence->store($id, 'avance', [], $user, null, 'documento', $act, $kind);
            throw new RuntimeException('Se aceptó contexto inválido.');
        } catch (InvalidArgumentException | Exception $e) {
            verify(($e instanceof InvalidArgumentException ? 422 : $e->getCode()) === $code, 'Contexto de evidencia incorrecto.');
        }
        verify($before === $pdo->t && !$pdo->inTransaction(), 'Documento inválido dejó cambios.');
    };
    $newOrder = fn(): int => (int)$orders->insert([
        'estatus' => 'inspeccionada', 'plantaid' => 1, 'usuarioid' => 7, 'vin' => str_repeat('X', 17),
        'tipo_servicio' => 'mecanica', 'fecha_compromiso' => '2026-12-30',
        'config_servicio' => json_encode(['version' => 2, 'campos' => [], 'checklist_inicial' => [], 'checklist' => []]),
    ]);
    $id = $newOrder();
    $external = ['tipo_ejecutor' => 'proveedor', 'idproveedor_mrp' => $provider->row['id'], 'descripcion' => 'Externa',
        'materiales' => [], 'campos' => []];
    $internal = ['descripcion' => 'Interna', 'horas_estimadas' => '1.00', 'tecnicoid' => 7,
        'materiales' => [], 'campos' => []];
    $save = fn(array $activities) => $service->saveScope($id,
        ['fecha_compromiso' => '2026-12-30', 'actividades' => $activities, 'materiales_generales' => []], $user);
    $registerQuote = static function (int $order, int $activity) use ($scope, $orders): void {
        $scope->updateActivity($order, $activity, ['costo_estimado' => '150.00'], 7);
        $orders->updateTotals($order, (new Srv_costosService())->estimatedOrder($order, $scope), null, 7);
    };
    $document = function (int $act, string $kind, string $path = 'storage/srv_evidencias/test.pdf') use ($docs, $id, $registerQuote) {
        $result = $docs->create($id, ['idactividad' => $act, 'tipo_documento' => $kind, 'tipo_archivo' => 'documento', 'etapa' => 'avance',
            'ruta' => $path, 'nombre_original' => 'ficticio.pdf', 'mime' => 'application/pdf', 'tamano' => 5], 7);
        if ($kind === 'cotizacion') $registerQuote($id, $act);
        return $result;
    };

    foreach ([
        ['tipo_ejecutor' => 'otro'] + $external,
        ['idproveedor_mrp' => 999] + $external,
        ['idproveedor_mrp' => '18446744073709551616'] + $external,
        ['tecnicoid' => 1] + $external,
        ['horas_estimadas' => '1.00'] + $external,
        ['horas_reales' => '1.00'] + $external,
        ['tarifa_hora' => '1.00'] + $external,
        ['idproveedor_mrp' => $provider->row['id']] + $internal,
    ] as $bad) {
        $expect(422, fn() => $save([$bad]), 'Ejecutor inválido');
    }
    $provider->eligible = false;
    $expect(422, fn() => $save([$external]), 'Proveedor inactivo');
    $provider->eligible = true;
    $provider->plantId = 2;
    $expect(422, fn() => $save([$external]), 'Proveedor sin asignación a planta de OT');
    $provider->plantId = 1;
    $pending = ['idproveedor_mrp' => null] + $external;
    $pendingOrder = $newOrder();
    $savePending = fn(array $activities) => $service->saveScope($pendingOrder,
        ['fecha_compromiso' => '2026-12-30', 'actividades' => $activities, 'materiales_generales' => []], $user);
    $expect(200, fn() => $savePending([$pending]), 'Alcance original admite proveedor pendiente');
    $pendingId = $scope->getActivities($pendingOrder)[0]['idactividad'];
    verify($scope->getActivity($pendingOrder, $pendingId)['idproveedor_mrp'] === null, 'Proveedor pendiente persistido.');
    $pendingDetail = $expect(200, fn() => $service->show($pendingOrder, $user), 'Detalle proveedor pendiente');
    verify($pendingDetail['actividades'][0]['idproveedor_mrp'] === null
        && $pendingDetail['actividades'][0]['proveedor_elegible'] === false
        && $pendingDetail['actividades'][0]['proveedor_razon_social'] === null, 'Detalle identifica pendiente.');

    // Carga real de un PDF ficticio en un directorio temporal, con persistencia en memoria.
    $uploadRoot = sys_get_temp_dir() . '/srv-external-docs-' . bin2hex(random_bytes(8));
    mkdir($uploadRoot, 0750);
    $source = $uploadRoot . '/cotizacion.pdf';
    $directory = $uploadRoot . '/storage/srv_evidencias/' . $pendingOrder;
    $uploadService = new class($orders, $docs, $inspections, $policy, $flow, $scope) extends Srv_evidenciasService {
        public string $root;
        public int $moves = 0;
        protected function projectRoot(): string { return $this->root; }
        protected function isUploadedFile(string $path): bool { return $path === $this->root . '/cotizacion.pdf' && is_file($path); }
        protected function moveUploadedFile(string $source, string $destination): bool
        {
            $this->moves++;
            return rename($source, $destination);
        }
    };
    $uploadService->root = $uploadRoot;
    try {
        $pdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n";
        file_put_contents($source, $pdf);
        $file = ['tmp_name' => $source, 'name' => 'cotizacion.pdf', 'error' => UPLOAD_ERR_OK,
            'size' => strlen($pdf), 'type' => 'application/pdf'];
        foreach (['cotizacion', 'factura'] as $kind) {
            $before = $pdo->t;
            try {
                $uploadService->store($pendingOrder, 'avance', [$file], $user, null, 'documento', $pendingId, $kind);
                throw new RuntimeException('Se aceptó documento sin proveedor.');
            } catch (InvalidArgumentException $e) {
                verify($e->getCode() === 422 && json_decode($e->getMessage(), true)['idproveedor_mrp'] ===
                    'Selecciona el proveedor antes de cargar la cotización', '422 con mensaje de proveedor pendiente: ' . $kind);
            }
            verify($pdo->t === $before && !$pdo->inTransaction(), 'Documento pendiente no deja registro ni transacción: ' . $kind);
            verify($uploadService->moves === 0 && is_file($source) && !is_dir($directory),
                'Documento pendiente se rechaza antes de guardar el archivo: ' . $kind);
        }
        $expect(422, fn() => $flow->submit($pendingOrder, $user), 'Proveedor pendiente impide envío');
        $expect(200, fn() => $savePending([['idactividad' => $pendingId] + $external]), 'Seleccionar proveedor pendiente');
        $selectedId = $scope->getActivities($pendingOrder)[0]['idactividad'];
        verify($docs->list($pendingOrder, ['idactividad' => $selectedId]) === [], 'La actividad seleccionada aún no tiene cotización.');
        $expect(422, fn() => $flow->submit($pendingOrder, $user), 'Proveedor elegible sin cotización impide envío');
        foreach ([null, '0', '-1', '1.001'] as $amount) {
            $before = $pdo->t;
            try {
                $uploadService->store($pendingOrder, 'avance', [$file], $user, null, 'documento', $selectedId, 'cotizacion', $amount);
                throw new RuntimeException('Se aceptó importe de cotización inválido.');
            } catch (InvalidArgumentException $e) {
                verify(isset(json_decode($e->getMessage(), true)['importe_cotizacion']) && $pdo->t === $before
                    && $uploadService->moves === 0, 'Cotización exige importe positivo antes de guardar archivos.');
            }
        }
        $stored = $uploadService->store($pendingOrder, 'avance', [$file], $user, null, 'documento', $selectedId, 'cotizacion', '150.00');
        verify((float)$scope->getActivity($pendingOrder, $selectedId)['costo_estimado'] === 150.0
            && (float)$orders->get($pendingOrder)['total_estimado'] === 150.0, 'Importe y presupuesto se actualizan al cargar cotización.');

        $quote = $docs->list($pendingOrder, ['idactividad' => $selectedId, 'tipo_documento' => 'cotizacion']);
        verify($uploadService->moves === 1 && !is_file($source) && count($stored['rutas']) === 1
            && is_file($stored['rutas'][0]) && file_get_contents($stored['rutas'][0]) === $pdf, 'Cotización guardada tras seleccionar proveedor.');
        verify(count($quote) === 1 && $quote[0]['idevidencia'] === $stored['ids_evidencia'][0]
            && (int)$quote[0]['estado'] === 2 && !$pdo->inTransaction(), 'La cotización queda vigente y vinculada a la actividad seleccionada.');
        $expect(200, fn() => $flow->submit($pendingOrder, $user), 'Enviar a autorización con proveedor y cotización cargada');
    } finally {
        foreach (glob($directory . '/*') ?: [] as $path) { unlink($path); }
        if (is_file($source)) { unlink($source); }
        foreach ([$directory, dirname($directory), $uploadRoot . '/storage', $uploadRoot] as $path) {
            if (is_dir($path)) { rmdir($path); }
        }
    }
    $expect(200, fn() => $save([$external, $internal]), 'Alcance mixto');
    [$old, $tech] = $scope->getActivities($id);
    $oldId = $old['idactividad'];
    verify($old['horas_estimadas'] === '0.00' && $old['tipo_ejecutor'] === 'proveedor', 'Proveedor sin horas estimadas.');
    verify($old['idproveedor_mrp'] === $provider->row['id'], 'ID unsigned se guarda sin pérdida de precisión.');
    $catalogs = $expect(200, fn() => $service->catalogs($user), 'Catálogos OT');
    verify(!array_key_exists('proveedores', $catalogs), 'Catálogos no descarga proveedores.');
    $otherOrder = $newOrder();
    $foreign = $scope->insertActivity($otherOrder, $external + ['origen' => 'original'], 7);
    $rejectUpload($id, $foreign, 'cotizacion', 422);
    $rejectUpload($id, $tech['idactividad'], 'cotizacion', 422);
    $rejectUpload($id, $oldId, 'invalido', 422);
    $rejectUpload($id, $oldId, 'factura', 409);
    $oldDoc = $document($oldId, 'cotizacion');
    $document($oldId, 'factura');
    $expect(422, fn() => $save([['idactividad' => $foreign] + $external]), 'Versión ajena');
    $expect(422, fn() => $save([['idactividad' => $oldId] + $external, ['idactividad' => $oldId] + $external]), 'Versión duplicada');
    $expect(200, fn() => $save([['idactividad' => $oldId] + $external]), 'Versionar proveedor');
    $act = $scope->getActivities($id)[0]['idactividad'];
    $current = $docs->list($id, ['idactividad' => $act]);
    verify(count($current) === 2 && count($docs->list($id, ['idactividad' => $oldId])) === 2, 'Se conservaron ambos documentos en las dos versiones.');
    verify($current[0]['idevidencia'] !== $oldDoc && $current[0]['ruta'] === 'storage/srv_evidencias/test.pdf', 'La copia conserva referencia física e ID independiente.');
    verify($scope->getActivity($id, $oldId) === false, 'Versión anterior histórica.');

    // Mismo RFC genérico, otro identificador: conserva documentos solo en la versión anterior.
    $expect(200, fn() => $save([['idactividad' => $act, 'idproveedor_mrp' => $provider->alternate['id']] + $external]), 'Cambiar proveedor con RFC genérico compartido');
    $changedId = $scope->getActivities($id)[0]['idactividad'];
    verify($docs->list($id, ['idactividad' => $changedId]) === [] && count($docs->list($id, ['idactividad' => $act])) === 2,
        'No se copian documentos a otro ID aunque comparta RFC.');
    $expect(422, fn() => $flow->submit($id, $user), 'Proveedor sustituido exige su propia cotización');
    $expect(200, fn() => $save([['idactividad' => $changedId] + $external]), 'Regresar al proveedor original en nueva versión');
    $act = $scope->getActivities($id)[0]['idactividad'];
    $copyId = $document($act, 'cotizacion');
    $document($act, 'factura');
    $provider->eligible = false;
    $expect(422, fn() => $flow->submit($id, $user), 'Proveedor pierde elegibilidad antes del envío');
    $pendingDetail = $expect(200, fn() => $service->show($id, $user), 'Detalle de proveedor inelegible pendiente');
    verify($pendingDetail['actividades'][0]['proveedor_elegible'] === false
        && $pendingDetail['actividades'][0]['proveedor_razon_social'] === $provider->row['razon_social'], 'Identidad actual y señal de inelegibilidad.');
    $provider->eligible = true;

    $expect(200, fn() => $flow->submit($id, $user), 'Enviar a autorización');
    verify(!isset($scope->getActivity($id, $act)['proveedor_rfc']), 'El envío no congela identidad.');
    // Sustituye temporalmente el vínculo por uno de otro ID; la autorización debe exigir la cotización de la versión vigente.
    $pdo->t['evidencias'][$copyId]['idactividad'] = $oldId;
    $expect(422, fn() => $flow->approve($id, $user), 'Cotización de versión histórica no autoriza');
    $pdo->t['evidencias'][$copyId]['idactividad'] = $act;
    $provider->plantId = 2;
    $expect(422, fn() => $flow->approve($id, $user), 'Revalidar planta al autorizar');
    $provider->plantId = 1;
    $provider->row['razon_social'] = 'Identidad al autorizar';
    $provider->row['rfc'] = 'XEXX010101000';
    $pendingDetail = $expect(200, fn() => $service->show($id, $user), 'Detalle vigente antes de autorizar');
    verify($pendingDetail['actividades'][0]['proveedor_razon_social'] === $provider->row['razon_social']
        && $pendingDetail['actividades'][0]['proveedor_rfc'] === $provider->row['rfc']
        && $pendingDetail['actividades'][0]['proveedor_elegible'] === true, 'El detalle consulta la identidad actual.');
    $expect(200, fn() => $flow->approve($id, $user), 'Autorizar con cotización');
    $provider->row['razon_social'] = 'Editado';
    $provider->row['rfc'] = 'XAXX010101000';
    $provider->eligible = false;
    $frozen = $scope->getActivity($id, $act);
    verify($frozen['proveedor_razon_social'] === 'Identidad al autorizar' && $frozen['proveedor_rfc'] === 'XEXX010101000', 'Identidad congelada.');
    $identityCalls = $provider->identityCalls;
    $approvedDetail = $expect(200, fn() => $service->show($id, $user), 'Detalle de proveedor autorizado e inelegible');
    verify($approvedDetail['actividades'][0]['proveedor_razon_social'] === $frozen['proveedor_razon_social']
        && $approvedDetail['actividades'][0]['proveedor_rfc'] === $frozen['proveedor_rfc']
        && $approvedDetail['actividades'][0]['proveedor_elegible'] === null
        && $provider->identityCalls === $identityCalls, 'Identidad congelada sin consultar el maestro.');
    $expect(409, fn() => $save([$external]), 'El alcance autorizado no se reabre');
    $expect(409, fn() => $flow->start($id, $user), 'Inicio manual retirado');
    $execute = fn(array $activities, array $materials = []) => $service->saveExecution($id, ['actividades' => $activities, 'materiales' => $materials], $user);
    $dates = ['captura_manual' => true, 'motivo_captura' => 'Registro de prueba', 'fecha_inicio' => '2026-12-20 08:00:00', 'fecha_fin' => '2026-12-20 09:00:00'];
    $expect(409, fn() => $flow->sendToQuality($id, $user), 'Calidad antes de iniciar');
    $expect(422, fn() => $execute([['idactividad' => $act, 'horas_reales' => 0] + $dates]), 'Proveedor no admite horas reales');
    $expect(200, fn() => $execute([['idactividad' => $act] + $dates]), 'Ejecución de proveedor inicia OT');
    verify($orders->get($id)['estatus'] === 'en_proceso', 'OT solo externa inicia con actividad');
    $expect(409, fn() => $execute([['idactividad' => $act] + $dates]), 'Segundo registro externo');
    verify(count(array_filter($pdo->t['historial'], fn($h) => $h['idorden'] === $id && $h['accion'] === 'iniciar')) === 1, 'Transición de inicio única');
    $expect(200, fn() => $flow->sendToQuality($id, $user), 'Calidad sin costo real');
    $expect(409, fn() => $execute([['idactividad' => $act, 'costo_real' => '150.00'] + $dates]), 'Factura tardía no modifica fechas');
    $expect(409, fn() => $execute([['idactividad' => $act, 'costo_real' => '150.00']], [['idmaterial' => 1]]), 'Factura tardía no modifica materiales');
    $expect(403, fn() => $service->saveExecution($id, ['actividades' => [['idactividad' => $act, 'costo_real' => '150.00']],
        'materiales' => []], ['deny_write' => true] + $user), 'Factura sin permiso w');
    try {
        $evidence->store($id, 'avance', [], ['deny_write' => true] + $user, null, 'documento', $act, 'factura');
        throw new RuntimeException('Documento sin permiso de escritura aceptado.');
    } catch (Exception $e) {
        verify($e->getCode() === 403, 'La evidencia requiere permiso w.');
    }
    $response = $expect(200, fn() => $execute([['idactividad' => $act, 'costo_real' => '150.00']]), 'Factura en Calidad');
    verify($response['costos']['real'] === ['mano_obra' => 0.0, 'servicios_externos' => 150.0, 'materiales' => 0.0, 'total' => 150.0],
        'La ejecución externa devuelve su renglón y total.');
    $response = $expect(200, fn() => $service->saveExecution($id, ['actividades' => [['idactividad' => $act, 'costo_real' => '150.00']],
        'materiales' => []], ['deny_read' => true] + $user), 'Factura con w sin OT r');
    verify($response['costos']['real'] === ['mano_obra' => null, 'servicios_externos' => null, 'materiales' => null, 'total' => null]
        && (float)$scope->getActivity($id, $act)['costo_real'] === 150.0, 'La operación conserva su escritura y protege agregados.');
    verify($orders->get($id)['estatus'] === 'en_calidad', 'Factura sin transición.');
    $rejectUpload($id, $act, 'cotizacion', 409);
    $orders->updateHeader($id, ['estatus' => 'liberada'], 7);
    $docs->create($id, ['etapa' => 'cierre', 'tipo_archivo' => 'foto'], 7);
    $response = $expect(200, fn() => $flow->close($id, $user), 'Cierre de proveedor autorizado que perdió elegibilidad');
    verify($response['estatus'] === 'finalizada' && $response['total_real'] === 150.0, 'El cierre conserva costo real del proveedor.');

    $extraOrder = $newOrder();
    $orders->updateHeader($extraOrder, ['estatus' => 'en_proceso'], 7);
    $expect(422, fn() => $flow->requestExtra($extraOrder, $user, $pending), 'Adicional no admite proveedor pendiente');
    $expect(422, fn() => $flow->requestExtra($extraOrder, $user, $external), 'Adicional no admite proveedor inelegible');
    $provider->eligible = true;
    $extraResponse = $expect(200, fn() => $flow->requestExtra($extraOrder, $user, $external), 'Solicitar adicional externo elegible');
    $externalExtraId = $extraResponse['idactividad'];
    verify($orders->get($extraOrder)['estatus'] === 'adicional_por_autorizar', 'Adicional conserva transición existente.');
    $extra = $scope->getActivity($extraOrder, $externalExtraId);
    verify($extra['idproveedor_mrp'] === $provider->row['id'] && !isset($extra['proveedor_rfc']), 'Adicional conserva ID y aún no congela identidad.');
    $expect(422, fn() => $flow->approveExtra($extraOrder, $externalExtraId, $user), 'Adicional sin cotización');
    $docs->create($extraOrder, ['idactividad' => $externalExtraId, 'tipo_documento' => 'cotizacion',
        'tipo_archivo' => 'documento', 'etapa' => 'avance', 'ruta' => 'storage/srv_evidencias/test.pdf',
        'nombre_original' => 'ficticio.pdf', 'mime' => 'application/pdf', 'tamano' => 5], 7);
    $registerQuote($extraOrder, $externalExtraId);
    $provider->eligible = false;
    $expect(422, fn() => $flow->approveExtra($extraOrder, $externalExtraId, $user), 'Adicional perdió elegibilidad antes de autorizar');
    $provider->eligible = true;
    $expect(200, fn() => $flow->approveExtra($extraOrder, $externalExtraId, $user), 'Autorizar adicional externo con cotización');
    $extra = $scope->getActivity($extraOrder, $externalExtraId);
    verify($extra['proveedor_razon_social'] === $provider->row['razon_social']
        && $extra['proveedor_rfc'] === $provider->row['rfc'], 'Identidad fiscal congelada del adicional.');
    $provider->eligible = false;
    $orders->updateHeader($extraOrder, ['test_history' => [['accion' => 'autorizar', 'created_at' => '2026-12-19 12:00:00']]], 7);
    $expect(200, fn() => $service->saveExecution($extraOrder, ['actividades' => [['idactividad' => $externalExtraId] + $dates],
        'materiales' => []], $user), 'Adicional autorizado continúa aunque el proveedor deje de ser elegible');

    $multiOrder = $newOrder();
    $provider->eligible = true;
    $expect(200, fn() => $service->saveScope($multiOrder, ['fecha_compromiso' => '2026-12-30',
        'actividades' => [$external, ['idproveedor_mrp' => $provider->alternate['id']] + $external], 'materiales_generales' => []], $user),
        'Alcance con dos proveedores distintos');
    [$first, $last] = $scope->getActivities($multiOrder);
    $quoteIds = [];
    foreach ([$first, $last] as $activity) {
        $quoteIds[] = $docs->create($multiOrder, ['idactividad' => $activity['idactividad'], 'tipo_documento' => 'cotizacion',
            'tipo_archivo' => 'documento', 'etapa' => 'avance', 'ruta' => 'storage/srv_evidencias/test.pdf',
            'nombre_original' => 'ficticio.pdf', 'mime' => 'application/pdf', 'tamano' => 5], 7);
        $registerQuote($multiOrder, $activity['idactividad']);
    }
    $expect(200, fn() => $flow->submit($multiOrder, $user), 'Enviar dos proveedores con sus cotizaciones');
    $pdo->t['evidencias'][$quoteIds[1]]['estado'] = 0;
    $expect(422, fn() => $flow->approve($multiOrder, $user), 'Cotización no vigente de segunda actividad revierte autorización');
    verify(!isset($scope->getActivity($multiOrder, $first['idactividad'])['proveedor_rfc']), 'No queda identidad parcial congelada tras el rechazo.');

    // MVP6: estimado y cierre de OT con almacén; la histórica conserva captura manual.
    $pdo->t['inventory_estimates'] = [1 => [
        1 => ['idinsumo' => 1, 'descripcion' => 'Insumo A', 'unidad' => 'PZ', 'cantidad_planta' => '10.0000', 'valor_planta' => '26.00'],
        2 => ['idinsumo' => 2, 'descripcion' => 'Insumo B', 'unidad' => 'L', 'cantidad_planta' => '0.0000', 'valor_planta' => '0.00'],
    ]];
    $warehouseOrder = $newOrder();
    $orders->updateHeader($warehouseOrder, ['materiales_historicos' => 0], 7);
    $scopeInput = [
        'fecha_compromiso' => '2026-12-30',
        'actividades' => [['materiales' => [['idinsumo' => 1, 'unidad' => 'otra', 'cantidad_estimada' => '2']]] + $internal],
        'materiales_generales' => [
            ['idinsumo' => 1, 'cantidad_estimada' => '1'],
            ['idinsumo' => 2, 'cantidad_estimada' => '1'],
        ],
    ];
    $expect(422, fn() => $service->saveScope($warehouseOrder,
        ['materiales_generales' => [['idinsumo' => 1, 'cantidad_estimada' => '1', 'costo_unitario_estimado' => '4.00']]] + $scopeInput, $user), 'Rechazar costo de material manual');
    $expect(422, fn() => $service->saveScope($warehouseOrder, ['actividades' => [
        ['costo_estimado' => 999] + $scopeInput['actividades'][0]]] + $scopeInput, $user), 'Rechazar importe técnico manual');
    $expect(422, fn() => $service->saveScope($warehouseOrder, ['actividades' => [
        ['tecnicoid' => 999] + $scopeInput['actividades'][0]]] + $scopeInput, $user), 'Rechazar técnico sin tarifa');
    $expect(200, fn() => $service->saveScope($warehouseOrder, ['actividades' => [
        ['tecnicoid' => null] + $scopeInput['actividades'][0]]] + $scopeInput, $user), 'Guardar técnico pendiente');
    $expect(422, fn() => $flow->submit($warehouseOrder, $user), 'Enviar sin técnico asignado');
    $response = $expect(200, fn() => $service->saveScope($warehouseOrder, $scopeInput, $user), 'Alcance OT almacén');
    verify($response['total_estimado'] === 57.8, 'Estimado usa promedio ponderado 26/10 exclusivamente.');
    $changed = $expect(200, fn() => $service->saveScope($warehouseOrder, ['actividades' => [
        ['horas_estimadas' => '5.00'] + $scopeInput['actividades'][0]]] + $scopeInput, $user), 'Cambiar horas antes de autorizar');
    verify($changed['total_estimado'] === 257.8, 'Recalcula horas con tarifa vigente del técnico.');
    $changed = $expect(200, fn() => $service->saveScope($warehouseOrder, ['actividades' => [
        ['tecnicoid' => 8, 'horas_estimadas' => '5.00'] + $scopeInput['actividades'][0]]] + $scopeInput, $user), 'Cambiar técnico antes de autorizar');
    verify($changed['total_estimado'] === 507.8 && $scope->getActivities($warehouseOrder)[0]['tarifa_hora'] === '100.0000',
        'Recalcula importe y congela tarifa del nuevo técnico.');
    $expect(200, fn() => $service->saveScope($warehouseOrder, $scopeInput, $user), 'Restaurar estimado de prueba');

    $pdo->t['inventory_estimates'][1][5] = ['idinsumo' => 5, 'descripcion' => 'Pintura', 'unidad' => 'L', 'cantidad_planta' => '4.0000', 'valor_planta' => '10.00'];
    $supply = $expect(200, fn() => $service->supplies('pintura', $user, $warehouseOrder), 'Promedio con contexto de la OT');
    verify($supply[0]['costo_unitario_estimado'] === '2.5000' && $supply[0]['costo_en_planta'], 'Buscador y guardado comparten promedio ponderado.');
    $pdo->t['inventory_estimates'][1][5]['cantidad_planta'] = '0.0000';
    $supply = $expect(200, fn() => $service->supplies('pintura', $user, $warehouseOrder), 'Insumo sin existencias');
    verify($supply[0]['costo_unitario_estimado'] === '0.0000' && !$supply[0]['costo_en_planta'], 'Buscador distingue ausencia de existencias.');
    $expect(404, fn() => $service->supplies('pintura', ['plantaid' => 2] + $user, $warehouseOrder), 'Búsqueda con contexto ajeno rechazada');
    $catalogue = $expect(200, fn() => $service->catalogs($user, $warehouseOrder), 'Técnicos de planta de OT');
    verify($catalogue['tecnicos_alcance'][0]['tarifa_hora'] === null && !$catalogue['puede_ver_tarifas'], 'Sin SRV_TARIFAS r no expone tarifa.');

    $estimated = $scope->getMaterials($warehouseOrder);
    verify($estimated[0]['idinsumo'] === 1 && $estimated[0]['unidad'] === 'PZ'
        && $estimated[0]['costo_unitario_estimado'] === '2.6000' && $estimated[1]['costo_unitario_estimado'] === '2.6000'
        && $estimated[2]['costo_unitario_estimado'] === '0.0000', 'Insumo, unidad base, promedio automático y sin existencias.');
    foreach ([['cantidad_estimada' => 1], ['idinsumo' => 999, 'cantidad_estimada' => 1]] as $bad) {
        $expect(422, fn() => $service->saveScope($warehouseOrder, ['materiales_generales' => [$bad]] + $scopeInput, $user),
            'Estimado sin insumo activo');
    }
    $maskedScope = $expect(200, fn() => $service->saveScope($warehouseOrder, $scopeInput, ['deny_read' => true] + $user),
        'Alcance OT almacén sin permiso r');
    verify($maskedScope['total_estimado'] === null && count($scope->getMaterials($warehouseOrder)) === 3,
        'Reemplazo de estimado conserva versiones y protege importe.');
    $internalId = $scope->getActivities($warehouseOrder)[0]['idactividad'];
    $expect(200, fn() => $flow->submit($warehouseOrder, $user), 'Material sin existencias no impide enviar a autorización');
    $orders->updateHeader($warehouseOrder, ['estatus' => 'en_proceso'], 7);
    $expect(422, fn() => $service->saveExecution($warehouseOrder, ['actividades' => [], 'materiales' => [
        ['idmaterial' => $scope->getMaterials($warehouseOrder)[0]['idmaterial'], 'cantidad_consumida' => 1, 'costo_unitario_real' => 10],
    ]], $user), 'OT almacén rechaza consumo manual');
    $extraInput = ['materiales' => [['idinsumo' => 1, 'cantidad_estimada' => 1]]] + $internal;
    $extraResponse = $expect(200, fn() => $flow->requestExtra($warehouseOrder, $user, $extraInput), 'Adicional de OT almacén');
    $extraId = $extraResponse['idactividad'];
    $pending = $expect(200, fn() => $service->consumption($warehouseOrder, $user), 'Consumo con adicional pendiente');
    verify($pending['items'][0]['cantidad_estimada'] === 3.0, 'Adicional pendiente fuera del estimado vigente.');
    verify($pending['items'][0]['decimales_unidad'] === 3, 'Consumo expone precisión de unidad base incluso sin salidas y con permiso exclusivo de OT.');
    $response = $expect(200, fn() => $flow->approveExtra($warehouseOrder, $extraId, $user), 'Autorizar adicional de almacén');
    verify($response['total_estimado'] === 110.4, 'Adicional autorizado incluye estimado de insumo.');
    $pdo->t['consumption'][$warehouseOrder] = [
        ['idinsumo' => 1, 'descripcion' => 'Insumo A', 'unidad' => 'PZ', 'cantidad_real' => '2.0000', 'importe_real' => '7.01'],
        ['idinsumo' => 3, 'descripcion' => 'Insumo sin estimado', 'unidad' => 'PZ', 'cantidad_real' => '1.0000', 'importe_real' => '0.00'],
    ];
    $consumption = $expect(200, fn() => $service->consumption($warehouseOrder, $user), 'Consumo neto por insumo');
    verify($consumption['items'][0]['cantidad_estimada'] === 4.0 && $consumption['items'][0]['importe_estimado'] === 10.4
        && $consumption['items'][0]['cantidad_real'] === 2.0 && $consumption['items'][0]['importe_real'] === 7.01
        && $consumption['items'][0]['desviacion_cantidad'] === -2.0 && $consumption['items'][0]['desviacion_importe'] === -3.39
        && $consumption['items'][2]['cantidad_estimada'] === 0.0, 'Comparación de alcance vigente contra kárdex.');
    $expect(403, fn() => $service->consumption($warehouseOrder, ['deny_read' => true] + $user), 'Consumo exige SRV_ORDENES r');
    $expect(404, fn() => $service->consumption($warehouseOrder, ['plantaid' => 2] + $user), 'Consumo respeta alcance de planta');
    $orders->updateHeader($warehouseOrder, ['test_history' => [['accion' => 'autorizar', 'created_at' => '2026-12-19 12:00:00']]], 7);
    $manual = ['captura_manual' => true, 'motivo_captura' => 'Registro de prueba'];
    $execution = $expect(200, fn() => $service->saveExecution($warehouseOrder, ['actividades' => [
        ['idactividad' => $internalId] + $manual + $dates,
        ['idactividad' => $extraId, 'fecha_inicio' => '2026-12-20 09:00:00', 'fecha_fin' => '2026-12-20 10:00:00'] + $manual,
    ], 'materiales' => []], $user), 'Ejecución de OT almacén');
    verify($execution['costos']['real']['materiales'] === 7.01 && $execution['costos']['real']['total'] === 107.01,
        'Ejecución calcula consumo desde kárdex.');
    $detail = $expect(200, fn() => $service->show($warehouseOrder, $user), 'Detalle de OT almacén');
    verify($detail['costos']['real']['materiales'] === 7.01 && $detail['materiales_historicos'] === 0
        && $detail['actividades'][0]['materiales'][0]['idinsumo'] === 1
        && $detail['actividades'][0]['materiales'][0]['cantidad_consumida'] === null, 'Detalle usa consumo por OT sin repartirlo entre estimados.');
    $expect(403, fn() => $service->show($warehouseOrder, ['deny_read' => true] + $user), 'Detalle OT sin r');
    $masked = $expect(200, fn() => $service->saveExecution($warehouseOrder, ['actividades' => [], 'materiales' => []],
        ['deny_read' => true] + $user), 'Ejecución OT almacén con w sin r');
    verify($masked['costos']['real']['materiales'] === null && $masked['costos']['estimado']['materiales'] === null,
        'Importes de almacén protegidos.');
    $closePhoto = fn(int $orderId) => $docs->create($orderId, ['etapa' => 'cierre', 'tipo_archivo' => 'foto'], 7);
    $orders->updateHeader($warehouseOrder, ['estatus' => 'liberada'], 7);
    $closePhoto($warehouseOrder);
    $response = $expect(200, fn() => $flow->close($warehouseOrder, $user, ['confirmar_consumo_cero' => true]), 'Cierre con consumo real');
    verify($response['total_real'] === 107.01 && !isset($orders->get($warehouseOrder)['consumo_cero_por']),
        'Cierre calcula materiales de kárdex e ignora confirmación cuando hay consumo.');

    $zeroOrder = $newOrder();
    $orders->updateHeader($zeroOrder, ['materiales_historicos' => 0, 'estatus' => 'liberada'], 7);
    $scope->insertActivity($zeroOrder, ['origen' => 'original', 'costo_real' => 0, 'costo_estimado' => 0], 7);
    $pdo->t['consumption'][$zeroOrder] = [
        ['idinsumo' => 1, 'descripcion' => 'Devuelto', 'unidad' => 'PZ', 'cantidad_real' => '0.0000', 'importe_real' => '0.00'],
    ];
    $expect(422, fn() => $flow->close($zeroOrder, $user), 'Cierre con todo devuelto exige confirmar cero');
    $expect(422, fn() => $flow->close($zeroOrder, $user, ['confirmar_consumo_cero' => false]), 'Confirmación falsa no cierra');
    $expect(422, fn() => $flow->close($zeroOrder, $user, ['confirmar_consumo_cero' => true]), 'Sin foto revierte la confirmación');
    $closePhoto($zeroOrder);
    $response = $expect(200, fn() => $flow->close($zeroOrder, ['deny_read' => true] + $user, ['confirmar_consumo_cero' => true]), 'Cierre confirmado sin consumo');
    verify($response['total_real'] === null && $orders->get($zeroOrder)['total_real'] === 0.0
        && $orders->get($zeroOrder)['consumo_cero_por'] === 7 && isset($orders->get($zeroOrder)['consumo_cero_fecha']),
        'Confirmación y costo cero quedan persistidos; importes protegidos sin r.');

    $freeOrder = $newOrder();
    $orders->updateHeader($freeOrder, ['materiales_historicos' => 0, 'estatus' => 'liberada'], 7);
    $scope->insertActivity($freeOrder, ['origen' => 'original', 'costo_real' => 0, 'costo_estimado' => 0], 7);
    $pdo->t['consumption'][$freeOrder] = [
        ['idinsumo' => 1, 'descripcion' => 'Gratuito', 'unidad' => 'PZ', 'cantidad_real' => '1.0000', 'importe_real' => '0.00'],
    ];
    $closePhoto($freeOrder);
    $expect(200, fn() => $flow->close($freeOrder, $user), 'Cantidad consumida con importe cero permite cierre');
    verify(!isset($orders->get($freeOrder)['consumo_cero_por']), 'El consumo se determina por cantidad, no por importe.');

    $historicOrder = $newOrder();
    $orders->updateHeader($historicOrder, ['materiales_historicos' => 1], 7);
    $historicInput = ['materiales_generales' => [['descripcion' => 'Manual', 'unidad' => 'L', 'cantidad_estimada' => 2,
        'costo_unitario_estimado' => 3]], 'actividades' => [$internal]] + $scopeInput;
    $expect(200, fn() => $service->saveScope($historicOrder, $historicInput, $user), 'Estimado manual histórico');
    $historicMaterial = $scope->getMaterials($historicOrder)[0];
    $historicActivity = $scope->getActivities($historicOrder)[0]['idactividad'];
    $scope->updateActivity($historicOrder, $historicActivity, ['costo_real' => 50], 7);
    $orders->updateHeader($historicOrder, ['estatus' => 'liberada'], 7);
    $closePhoto($historicOrder);
    $expect(422, fn() => $flow->close($historicOrder, $user, ['confirmar_consumo_cero' => true]), 'Histórica sigue exigiendo consumo manual');
    $orders->updateHeader($historicOrder, ['estatus' => 'en_proceso'], 7);
    $response = $expect(200, fn() => $service->saveExecution($historicOrder, ['actividades' => [], 'materiales' => [
        ['idmaterial' => $historicMaterial['idmaterial'], 'cantidad_consumida' => 1, 'costo_unitario_real' => 4],
    ]], $user), 'Captura manual histórica');
    verify($response['costos']['real']['materiales'] === 4.0, 'Costo manual histórico intacto.');
    $orders->updateHeader($historicOrder, ['estatus' => 'liberada'], 7);
    $response = $expect(200, fn() => $flow->close($historicOrder, $user), 'Cierre histórico sin nueva confirmación');
    verify($response['total_real'] === 54.0 && !isset($orders->get($historicOrder)['consumo_cero_por']), 'Cierre histórico conserva total manual.');
    $historicalConsumption = $expect(200, fn() => $service->consumption($historicOrder, $user), 'Consumo histórico sin kárdex');
    verify($historicalConsumption['materiales_historicos'] && $historicalConsumption['items'] === [], 'Histórica identificada sin inventar consumo por insumo.');

    $cancelOrder = $newOrder();
    $orders->updateHeader($cancelOrder, ['materiales_historicos' => 0, 'estatus' => 'en_proceso'], 7);
    $pdo->t['consumption'][$cancelOrder] = $pdo->t['consumption'][$warehouseOrder];
    $beforeCancel = $pdo->t['consumption'];
    require_once $project . '/Services/Srv_tiemposService.php';
    $expect(200, fn() => $flow->cancel($cancelOrder, $user, ['comentario' => 'Cancelación de prueba']), 'Cancelar OT con almacén');
    verify($beforeCancel === $pdo->t['consumption'], 'Cancelar conserva movimientos de almacén.');

    $_POST = $scopeInput;
    $estimateRequest = new Requests\Srv_ordenes\StoreScopeRequest();
    verify(requestErrors($estimateRequest) === [] && $estimateRequest->all()['actividades'][0]['materiales'][0]['idinsumo'] === 1,
        'Request de estimado admite insumo y propuesta omitida.');
    $_POST = $extraInput;
    verify(requestErrors(new Requests\Srv_ordenes\StoreExtraWorkRequest()) === [], 'Request de adicional admite insumo.');
    $_POST = ['confirmar_consumo_cero' => 'true'];
    $closeRequest = new Requests\Srv_ordenes\ChangeStatusRequest(Srv_accionEnum::CERRAR);
    verify(requestErrors($closeRequest) === [] && $closeRequest->all()['confirmar_consumo_cero'] === true,
        'Request de cierre conserva confirmación explícita.');

    // Request: el alcance permite proveedor pendiente y el adicional lo exige.
    $_POST = ['fecha_compromiso' => '2026-12-30', 'actividades' => [['costo_estimado' => 999] + $internal], 'materiales_generales' => []];
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest())['actividades.0.costo_estimado']), 'Request rechaza costo técnico enviado.');
    $_POST = ['fecha_compromiso' => '2026-12-30', 'actividades' => [$internal], 'materiales_generales' => [
        ['idinsumo' => 1, 'cantidad_estimada' => '1', 'costo_unitario_estimado' => 999]]];
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest())['materiales_generales.0.costo_unitario_estimado']), 'Request rechaza costo de catálogo enviado.');

    $_POST = ['fecha_compromiso' => '2026-12-30', 'actividades' => [$external], 'materiales_generales' => []];
    verify(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest()) === [], 'Request acepta proveedor sin horas.');
    $_POST = ['fecha_compromiso' => '2026-12-30', 'actividades' => [array_diff_key($external, ['idproveedor_mrp' => true])], 'materiales_generales' => []];
    verify(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest()) === [], 'Request de alcance admite proveedor pendiente.');
    $_POST = array_diff_key($external, ['idproveedor_mrp' => true]);
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreExtraWorkRequest())['adicional.idproveedor_mrp']), 'Request de adicional exige proveedor.');
    $_POST = $external;
    $request = new Requests\Srv_ordenes\StoreExtraWorkRequest();
    verify(requestErrors($request) === [] && $request->all()['tipo_ejecutor'] === 'proveedor'
        && $request->all()['idproveedor_mrp'] === $provider->row['id'], 'Request adicional conserva ejecutor e ID unsigned.');
    $_POST = ['actividades' => [['idactividad' => $act, 'costo_real' => '150.00']], 'materiales' => []];
    verify(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest()) === [], 'Request permite factura sin fechas.');
    $_POST = ['actividades' => [['idactividad' => $act, 'fecha_inicio' => null]], 'materiales' => []];
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest())['actividades.0.fecha_inicio']),
        'Request rechaza inicio nulo explícito.');
    $_POST = ['actividades' => [['idactividad' => $act] + array_diff_key($dates, ['motivo_captura' => true])], 'materiales' => []];
    verify(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest()) === [], 'D87 Request admite motivo omitido; servicio valida el ejecutor.');
    $_POST['actividades'][0]['motivo_captura'] = str_repeat('a', 400);
    verify(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest()) === [], 'D87 Request admite 400 caracteres.');
    $_POST['actividades'][0]['motivo_captura'] .= 'a';
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest())['actividades.0.motivo_captura']), 'D87 Request rechaza 401 caracteres.');
    $_FILES['archivos'] = ['error' => UPLOAD_ERR_OK, 'size' => 5];
    $_POST = ['etapa' => 'avance', 'tipo_documento' => 'factura', 'idactividad' => $act];
    $request = new Requests\Srv_ordenes\UploadEvidenceRequest();
    verify(requestErrors($request) === [] && $request->all()['idactividad'] === $act, 'Request conserva vínculo de factura.');
    $_POST = ['etapa' => 'avance', 'tipo_documento' => 'factura'];
    verify(isset(requestErrors(new Requests\Srv_ordenes\UploadEvidenceRequest())['idactividad']), 'Request exige vínculo del documento.');
    unset($_FILES['archivos']);
    echo "OK: ejecución externa, $checks comprobaciones; sin BD.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n");
    exit(1);
}
