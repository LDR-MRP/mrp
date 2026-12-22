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
            ['idinsumo' => 1, 'cantidad_estimada' => '1', 'costo_unitario_estimado' => '4.00'],
            ['idinsumo' => 2, 'cantidad_estimada' => '1'],
        ],
    ];
    $response = $expect(200, fn() => $service->saveScope($warehouseOrder, $scopeInput, $user), 'Alcance OT almacén');
    verify($response['total_estimado'] === 59.2, 'Estimado usa promedio ponderado 26/10 y costo editable.');
    $estimated = $scope->getMaterials($warehouseOrder);
    verify($estimated[0]['idinsumo'] === 1 && $estimated[0]['unidad'] === 'PZ'
        && $estimated[0]['costo_unitario_estimado'] === '2.6000' && $estimated[1]['costo_unitario_estimado'] === '4.00'
        && $estimated[2]['costo_unitario_estimado'] === '0.0000', 'Insumo, unidad base, propuesta editable y sin existencias.');
    foreach ([['cantidad_estimada' => 1], ['idinsumo' => 999, 'cantidad_estimada' => 1]] as $bad) {
        $expect(422, fn() => $service->saveScope($warehouseOrder, ['materiales_generales' => [$bad]] + $scopeInput, $user),
            'Estimado sin insumo activo');
    }
    $maskedScope = $expect(200, fn() => $service->saveScope($warehouseOrder, $scopeInput, ['deny_read' => true] + $user),
        'Alcance OT almacén sin permiso r');
    verify($maskedScope['total_estimado'] === null && count($scope->getMaterials($warehouseOrder)) === 3,
        'Reemplazo de estimado conserva versiones y protege importe.');
    $internalId = $scope->getActivities($warehouseOrder)[0]['idactividad'];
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
    verify($response['total_estimado'] === 111.8, 'Adicional autorizado incluye estimado de insumo.');
    $pdo->t['consumption'][$warehouseOrder] = [
        ['idinsumo' => 1, 'descripcion' => 'Insumo A', 'unidad' => 'PZ', 'cantidad_real' => '2.0000', 'importe_real' => '7.01'],
        ['idinsumo' => 3, 'descripcion' => 'Insumo sin estimado', 'unidad' => 'PZ', 'cantidad_real' => '1.0000', 'importe_real' => '0.00'],
    ];
    $consumption = $expect(200, fn() => $service->consumption($warehouseOrder, $user), 'Consumo neto por insumo');
    verify($consumption['items'][0]['cantidad_estimada'] === 4.0 && $consumption['items'][0]['importe_estimado'] === 11.8
        && $consumption['items'][0]['cantidad_real'] === 2.0 && $consumption['items'][0]['importe_real'] === 7.01
        && $consumption['items'][0]['desviacion_cantidad'] === -2.0 && $consumption['items'][0]['desviacion_importe'] === -4.79
        && $consumption['items'][2]['cantidad_estimada'] === 0.0, 'Comparación de alcance vigente contra kárdex.');
    $expect(403, fn() => $service->consumption($warehouseOrder, ['deny_read' => true] + $user), 'Consumo exige SRV_ORDENES r');
    $expect(404, fn() => $service->consumption($warehouseOrder, ['plantaid' => 2] + $user), 'Consumo respeta alcance de planta');
    $execution = $expect(200, fn() => $service->saveExecution($warehouseOrder, ['actividades' => [
        ['idactividad' => $internalId, 'horas_reales' => 1, 'costo_real' => 50] + $dates,
        ['idactividad' => $extraId, 'horas_reales' => 1, 'costo_real' => 50] + $dates,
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
