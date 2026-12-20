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

class ExternalProvider extends Srv_proveedorModel
{
    use EnMemoria;
    public array $row = ['idproveedor' => 7, 'estado' => 2, 'razon_social' => 'Proveedor ficticio', 'rfc' => 'XAXX010101000'];

    public function find(string $table, int $id, bool $lock = false): array|false
    {
        return $table === self::PROVEEDOR && $id === 7 ? $this->row : false;
    }

    public function activeOptions(int $limit = 500, int $offset = 0): array
    {
        return $offset === 0 && $this->row['estado'] === 2 ? [$this->row] : [];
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

class ExternalSegments extends Srv_tramoModel
{
    use EnMemoria;
    public function measuredActivities(int $orderId): array { return []; }
    public function openByOrder(int $orderId): array { return []; }
    public function byOrder(int $orderId): array { return []; }
}

try {
    $pdo = new IntegracionPDO();
    $pdo->t['evidencias'] = [];
    $policy = new ExternalPolicy();
    $orders = new OrdenFake($pdo);
    $scope = new AlcanceFake($pdo);
    $agenda = new AgendaFake($pdo);
    $segments = new ExternalSegments($pdo);
    $docs = new ExternalDocuments($pdo);
    $provider = new ExternalProvider($pdo);
    $inspections = new InspeccionFake($pdo);
    $user = ['id' => 7, 'plantaid' => 1];
    $service = new Srv_ordenesService($orders, $scope, $inspections, $docs, $policy, null, new Srv_vinService(),
        new Srv_catalogosService(new CatalogoFake($pdo), $policy), null, $agenda, $segments, $provider);
    $flow = new Srv_flujoService($orders, $scope, $inspections, $docs, $policy, null, null, $agenda, $segments, null, null, $provider);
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
    $external = ['tipo_ejecutor' => 'proveedor', 'idproveedor' => 7, 'descripcion' => 'Externa',
        'costo_estimado' => '150.00', 'materiales' => [], 'campos' => []];
    $internal = ['descripcion' => 'Interna', 'horas_estimadas' => '1.00', 'costo_estimado' => '50.00',
        'materiales' => [], 'campos' => []];
    $save = fn(array $activities) => $service->saveScope($id,
        ['fecha_compromiso' => '2026-12-30', 'actividades' => $activities, 'materiales_generales' => []], $user);
    $document = fn(int $act, string $kind, string $path = 'storage/srv_evidencias/test.pdf') => $docs->create($id,
        ['idactividad' => $act, 'tipo_documento' => $kind, 'tipo_archivo' => 'documento', 'etapa' => 'avance',
            'ruta' => $path, 'nombre_original' => 'ficticio.pdf', 'mime' => 'application/pdf', 'tamano' => 5], 7);

    foreach ([
        ['tipo_ejecutor' => 'otro'] + $external,
        ['idproveedor' => 999] + $external,
        ['tecnicoid' => 1] + $external,
        ['horas_estimadas' => '1.00'] + $external,
        ['horas_reales' => '1.00'] + $external,
        ['tarifa_hora' => '1.00'] + $external,
        ['idproveedor' => 7] + $internal,
    ] as $bad) {
        $expect(422, fn() => $save([$bad]), 'Ejecutor inválido');
    }
    $provider->row['estado'] = 1;
    $expect(422, fn() => $save([$external]), 'Proveedor inactivo');
    $provider->row['estado'] = 2;
    $expect(200, fn() => $save([$external, $internal]), 'Alcance mixto');
    [$old, $tech] = $scope->getActivities($id);
    $oldId = $old['idactividad'];
    verify($old['horas_estimadas'] === '0.00' && $old['tipo_ejecutor'] === 'proveedor', 'Proveedor sin horas estimadas.');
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

    $expect(200, fn() => $flow->submit($id, $user), 'Enviar a autorización');
    // Sustituye temporalmente el vínculo por uno de otro ID; la autorización debe exigir la cotización de la versión vigente.
    $copyId = $current[0]['idevidencia'];
    $pdo->t['evidencias'][$copyId]['idactividad'] = $oldId;
    $expect(422, fn() => $flow->approve($id, $user), 'Cotización de versión histórica no autoriza');
    $pdo->t['evidencias'][$copyId]['idactividad'] = $act;
    $expect(200, fn() => $flow->approve($id, $user), 'Autorizar con cotización');
    $provider->row['razon_social'] = 'Editado';
    $provider->row['rfc'] = 'XEXX010101000';
    $frozen = $scope->getActivity($id, $act);
    verify($frozen['proveedor_razon_social'] === 'Proveedor ficticio' && $frozen['proveedor_rfc'] === 'XAXX010101000', 'Identidad congelada.');
    $expect(422, fn() => $flow->start($id, $user, ['asignaciones' => [['idactividad' => $act, 'tecnicoid' => 9]]]), 'Proveedor no admite técnico');
    $expect(200, fn() => $flow->start($id, $user), 'OT solo externa inicia sin técnico');
    $execute = fn(array $activities, array $materials = []) => $service->saveExecution($id, ['actividades' => $activities, 'materiales' => $materials], $user);
    $dates = ['fecha_inicio' => '2026-12-20 08:00:00', 'fecha_fin' => '2026-12-20 09:00:00'];
    $expect(422, fn() => $flow->sendToQuality($id, $user), 'Calidad sin inicio/fin');
    $expect(422, fn() => $execute([['idactividad' => $act, 'horas_reales' => 0] + $dates]), 'Proveedor no admite horas reales');
    $expect(200, fn() => $execute([['idactividad' => $act] + $dates]), 'Ejecución de proveedor');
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

    // Request: preserva campos nuevos y exige el proveedor, sin obligar horas de un externo.
    $_POST = ['fecha_compromiso' => '2026-12-30', 'actividades' => [$external], 'materiales_generales' => []];
    verify(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest()) === [], 'Request acepta proveedor sin horas.');
    $_POST = ['fecha_compromiso' => '2026-12-30', 'actividades' => [array_diff_key($external, ['idproveedor' => true])], 'materiales_generales' => []];
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest())['actividades.0.idproveedor']), 'Request exige proveedor.');
    $_POST = $external;
    $request = new Requests\Srv_ordenes\StoreExtraWorkRequest();
    verify(requestErrors($request) === [] && $request->all()['tipo_ejecutor'] === 'proveedor', 'Request adicional conserva ejecutor.');
    $_POST = ['actividades' => [['idactividad' => $act, 'costo_real' => '150.00']], 'materiales' => []];
    verify(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest()) === [], 'Request permite factura sin fechas.');
    $_POST = ['actividades' => [['idactividad' => $act, 'fecha_inicio' => null]], 'materiales' => []];
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreExecutionRequest())['actividades.0.fecha_inicio']),
        'Request rechaza inicio nulo explícito.');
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
