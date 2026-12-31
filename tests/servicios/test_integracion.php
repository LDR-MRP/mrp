<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: servicios reales con modelos en memoria; nunca carga bootstrap, Config, Helpers ni BD.
$project = dirname(__DIR__, 2);
foreach (['LogLevel', 'AuditAction', 'Srv_estatusEnum', 'Srv_accionEnum', 'Srv_checklistEnum', 'Srv_tipoDatoEnum'] as $enum) {
    require_once $project . '/Enums/' . $enum . '.php';
}
foreach (['ServiceResponse', 'Requests', 'Auditable'] as $core) {
    require_once $project . '/Libraries/Core/' . $core . '.php';
}

trait Loggable
{
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void {}
}

/** Conexión con transacciones sobre arreglos; prepare() solo registra el SQL de los modelos reales. */
class IntegracionPDO extends PDO
{
    public array $t = ['ordenes' => [], 'actividades' => [], 'materiales' => [], 'valores' => [], 'inspecciones' => [], 'programacion' => [], 'historial' => []];
    private ?array $snapshot = null;
    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->inTransaction()) { throw new RuntimeException('Transacción anidada.'); }
        $this->snapshot = $this->t;
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; return true; }
    public function rollBack(): bool { $this->t = $this->snapshot; $this->snapshot = null; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class($query) extends PDOStatement {
            public function __construct(private string $sql) {}
            public function execute(?array $params = null): bool { Mysql::record($this->sql, $params ?? []); return true; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                if (str_contains($this->sql, 'FROM srv_cat_insumos i')) {
                    return ['idinsumo' => 7, 'descripcion' => 'Insumo', 'unidad' => 'PZ'];
                }
                if (str_contains($this->sql, 'SUM(e.cantidad)')) {
                    return ['cantidad_planta' => '10.0000', 'valor_planta' => '26.00'];
                }
                return false;
            }
        };
    }
}

class Mysql
{
    public static array $queries = [];
    public static array $lastParams = [];
    public function __construct() {}
    public static function record(string $sql, array $params): void
    {
        self::$queries[] = $sql;
        self::$lastParams = $params;
        if (substr_count($sql, '?') !== count($params)) {
            throw new LogicException('Marcadores y parámetros no coinciden: ' . $sql);
        }
    }
    public function insert(string $query, array $arrValues) { self::record($query, $arrValues); return '1'; }
    public function update(string $query, array $arrValues) { self::record($query, $arrValues); return true; }
    public function select_all(string $query, array $arrValues = []) { self::record($query, $arrValues); return []; }
    public function getConexion() { return new IntegracionPDO(); }
}

class Srv_permisosService
{
    /** Solo concede operar OT: cualquier consulta de permisos de catálogos fallaría. */
    public function can(array $user, string $permiso, ?int $modulo = null): bool { return $modulo === null && !($permiso === 'r' && ($user['deny_read'] ?? false)); }
    public function canView(array $user, array $orden): bool { return $user['plantaid'] === $orden['plantaid']; }
    public function scopeFilters(array $user): array { return ['plantaid' => $user['plantaid']]; }
    public function allowedActions(array $user, array $orden): array { return []; }
}
class Srv_vinService
{
    public function lookup(string $vin): ?array { return ['vin' => $vin, 'marca' => null, 'modelo' => 'Demo', 'anio' => null, 'color' => null]; }
}

foreach (['Srv_ordenModel', 'Srv_alcanceModel', 'Srv_inspeccionModel', 'Srv_evidenciaModel', 'Srv_catalogoModel', 'Srv_agendaModel', 'Srv_proveedorMrpModel', 'Srv_tramoModel', 'Srv_tarifaModel'] as $model) {
    require_once $project . '/Models/' . $model . '.php';
}
foreach (['Srv_costosService', 'Srv_camposService', 'Srv_catalogosService', 'Srv_flujoService', 'Srv_ordenesService', 'Srv_evidenciasService', 'Srv_relojService', 'Srv_tallerService', 'Srv_agendaService', 'Srv_proveedorMrpService', 'Srv_tarifasService', 'Srv_tiemposService'] as $file) {
    require_once $project . '/Services/' . $file . '.php';
}
foreach (['BaseOrdenRequest', 'StoreOrdenRequest', 'StoreScopeRequest', 'StoreExtraWorkRequest', 'QualityVerdictRequest', 'StoreInspectionRequest', 'StoreExecutionRequest', 'UploadEvidenceRequest', 'ChangeStatusRequest', 'SupplySearchRequest'] as $file) {
    require_once $project . '/Requests/Srv_ordenes/' . $file . '.php';
}

trait EnMemoria
{
    public function __construct(private IntegracionPDO $pdo) {}
    public function getConexion(): PDO { return $this->pdo; }
    private function add(string $table, string $pk, array $row): int
    {
        $id = count($this->pdo->t[$table]) + 1;
        $this->pdo->t[$table][$id] = [$pk => $id] + $row + ['estado' => 2];
        return $id;
    }
    private function of(string $table, int $orderId, int $offset): array
    {
        return array_slice(array_values(array_filter($this->pdo->t[$table],
            fn(array $r): bool => $r['idorden'] === $orderId && $r['estado'] !== 0)), $offset, 500);
    }
}
class OrdenFake extends Srv_ordenModel
{
    use EnMemoria;
    public function users(int $plantId, int $limit = 500, int $offset = 0): array { return []; }
    public function supplies(string $query): array
    {
        return $query === 'pintura' ? [['idinsumo' => '5', 'clave' => 'P01', 'descripcion' => 'Pintura', 'unidad' => 'L', 'promedio' => '12.00']] : [];
    }
    public function supplyDecimals(array $ids): array
    {
        return array_map(static fn(int $id): array => ['idinsumo' => $id, 'decimales_unidad' => $id === 1 ? 3 : 0], $ids);
    }
    public function insert(string|array $query, array $arrValues = [])
    {
        $query['estatus'] = $query['estatus'] instanceof Srv_estatusEnum ? $query['estatus']->value : $query['estatus'];
        return $this->add('ordenes', 'idorden', $query + ['total_estimado' => 0, 'total_real' => null, 'created_at' => '2026-12-16 10:00:00']);
    }
    public function get(int $id): array|false { return $this->pdo->t['ordenes'][$id] ?? false; }
    public function getForUpdate(int $id): array|false { return $this->get($id); }
    public function setFolio(int $id, string $folio, int $userId): bool { return $this->updateHeader($id, ['folio' => $folio], $userId); }
    public function updateHeader(int $id, array $data, int $userId): bool
    { $this->pdo->t['ordenes'][$id] = array_replace($this->pdo->t['ordenes'][$id], $data); return true; }
    public function updateTotals(int $id, float $estimated, ?float $actual, int $userId): bool
    { return $this->updateHeader($id, ['total_estimado' => $estimated, 'total_real' => $actual], $userId); }
    public function confirmZeroConsumption(int $id, int $userId): bool
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('Confirmación fuera de transacción.'); }
        return $this->updateHeader($id, ['consumo_cero_por' => $userId, 'consumo_cero_fecha' => '2026-12-21 12:00:00'], $userId);
    }
    public function updateStatus(int $id, Srv_estatusEnum $status, int $userId): bool
    { return $this->updateHeader($id, ['estatus' => $status->value], $userId); }
    public function list(array $filters = []): array
    {
        return array_values(array_map(
            fn(array $o): array => array_diff_key($o, ['config_servicio' => 1]) + ['tipo_servicio_label' => 'Nombre actual'],
            array_filter($this->pdo->t['ordenes'], fn(array $o): bool => $o['idorden'] === ($filters['idorden'] ?? $o['idorden']))
        ));
    }
    public function addHistory(int $id, Srv_accionEnum $action, ?Srv_estatusEnum $previous, Srv_estatusEnum $next, ?string $comment, int $userId): int { return $this->add('historial', 'idhistorial', ['idorden' => $id, 'accion' => $action->value, 'comentario' => $comment]); }
    public function getHistory(int $id, int $limit = 100, int $offset = 0): array { return []; }
    public function logAudit(int $resourceId, AuditAction $action, ?string $comment = '', ?int $userId = null): bool { return true; }
}
class AgendaFake extends Srv_agendaModel
{
    use EnMemoria;
    public function activeByOrder(int $orderId): array
    { return array_values(array_filter($this->pdo->t['programacion'], fn($r) => $r['idorden'] === $orderId && $r['estado'] === 2)); }
    public function archive(int $id, string $reason, string $now, int $userId): bool
    { $this->pdo->t['programacion'][$id]['estado'] = 1; return true; }
    public function logAudit(int $resourceId, AuditAction $action, ?string $comment = '', ?int $userId = null): bool { return true; }
}
class ProveedorScopeFake extends Srv_proveedorMrpModel
{
    use EnMemoria;
    public function identities(array $ids, int $plantId): array { return []; }
}
class EstimateTarifaFake extends Srv_tarifasService
{
    public function __construct() {}
    public function estimateAssignment(array $activity, array $order, string $now): array
    {
        $id = (int)($activity['tecnicoid'] ?? 0);
        $rate = [7 => '50.0000', 8 => '100.0000', 9 => '75.0000'][$id] ?? null;
        if (!$rate || (int)$order['plantaid'] !== 1) throw new InvalidArgumentException(json_encode(['tecnicoid' => 'El técnico no tiene salario activo configurado.']), 422);
        return ['tecnicoid' => $id, 'tarifa_hora' => $rate, 'idhistorial_tarifa' => $id,
            'tarifa_asignada_at' => $now, 'costo_estimado' => self::calculateActivityCost((string)$activity['horas_estimadas'], $rate)];
    }
    public function estimateOptions(int $plant, bool $canReadRates): array
    {
        return $plant === 1 ? [['tecnicoid' => 7, 'nombre' => 'Técnico', 'tarifa_vigente' => true,
            'tarifa_hora' => $canReadRates ? '50.0000' : null]] : [];
    }
}
class AlcanceFake extends Srv_alcanceModel
{
    use EnMemoria;
    public function getActivities(int $orderId, int $limit = 100, int $offset = 0): array { return $this->of('actividades', $orderId, $offset); }
    public function getActivity(int $orderId, int $activityId): array|false
    {
        $row = $this->pdo->t['actividades'][$activityId] ?? false;
        return $row && $row['idorden'] === $orderId && $row['estado'] !== 0 ? $row : false;
    }
    public function resolveExtra(int $orderId, int $activityId, bool $approved, int $userId): bool
    {
        return $this->updateActivity($orderId, $activityId,
            ['estatus_autorizacion' => $approved ? 'autorizada' : 'no_autorizada'], $userId);
    }
    public function getMaterials(int $orderId, int $limit = 100, int $offset = 0): array { return $this->of('materiales', $orderId, $offset); }
    public function inventoryEstimate(int $supply, int $plant): array|false
    {
        return $this->pdo->t['inventory_estimates'][$plant][$supply] ?? false;
    }
    public function getConsumption(int $orderId, int $limit = 100, int $offset = 0, bool $lock = false): array
    {
        if ($lock && !$this->pdo->inTransaction()) { throw new LogicException('Lectura bloqueante fuera de transacción.'); }
        if ((int)($this->pdo->t['ordenes'][$orderId]['materiales_historicos'] ?? 1) === 1) {
            throw new LogicException('Consulta de almacén de OT histórica.');
        }
        return array_slice($this->pdo->t['consumption'][$orderId] ?? [], $offset, $limit);
    }
    public function insertMaterial(int $orderId, array $data, int $userId): int
    { return $this->add('materiales', 'idmaterial', ['idorden' => $orderId] + $data); }
    public function updateMaterial(int $orderId, int $materialId, array $data, int $userId): bool
    { $this->pdo->t['materiales'][$materialId] = array_replace($this->pdo->t['materiales'][$materialId], $data); return true; }
    public function insertActivity(int $orderId, array $data, int $userId): int
    { return $this->add('actividades', 'idactividad', ['idorden' => $orderId] + $data + ['estatus_autorizacion' => null]); }
    public function updateActivity(int $orderId, int $activityId, array $data, int $userId): bool
    { $this->pdo->t['actividades'][$activityId] = array_replace($this->pdo->t['actividades'][$activityId], $data); return true; }
    /** Equivale al índice único (idactividad, idcampo). */
    public function insertFieldValue(int $activityId, array $row, int $userId): int
    {
        foreach ($this->pdo->t['valores'] as $v) {
            if ($v['idactividad'] === $activityId && $v['idcampo'] === $row['idcampo']) { throw new PDOException('Campo duplicado.'); }
        }
        return $this->add('valores', 'idvalor', ['idactividad' => $activityId] + $row);
    }
    /** Misma condición que el SQL real: solo actividades no eliminadas. */
    public function getFieldValues(int $orderId, int $limit = 100, int $offset = 0): array
    {
        $ids = array_column($this->of('actividades', $orderId, 0), 'idactividad');
        return array_slice(array_values(array_filter($this->pdo->t['valores'],
            fn(array $v): bool => in_array($v['idactividad'], $ids, true))), $offset, 500);
    }
}
class InspeccionFake extends Srv_inspeccionModel
{
    use EnMemoria;
    public function list(int $orderId, int $limit = 100, int $offset = 0): array { return $this->of('inspecciones', $orderId, $offset); }
}
class EvidenciaFake extends Srv_evidenciaModel
{
    use EnMemoria;
    public function list(int $orderId, array $filters = []): array { return []; }
}
class CatalogoFake extends Srv_catalogoModel
{
    use EnMemoria;
    public array $tipos = [];
    public array $hijos = [];
    public function types(): array { return array_values($this->tipos); }
    public function typeByClaveForShare(string $clave): array|false
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('La configuración debe leerse dentro de la transacción.'); }
        return $this->tipos[$clave] ?? false;
    }
    public function children(string $section, int $parentId, bool $onlyActive = false, bool $share = false): array
    {
        return array_values(array_filter($this->hijos[$section][$parentId] ?? [],
            fn(array $r): bool => !$onlyActive || $r['estado'] === 2));
    }
}

$checks = 0;
function verify(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
}
function requestErrors(object $request): array
{
    try { $request->validate(); return []; }
    catch (InvalidArgumentException $e) { return json_decode($e->getMessage(), true)['errors']; }
}

try {
    $pdo = new IntegracionPDO();
    $catalogo = new CatalogoFake($pdo);
    $tipo = fn(int $id, string $clave, int $estado, int $obligatorios, ?int $iniciales = null): array => ['idtipo_servicio' => $id,
        'clave' => $clave, 'nombre' => ucfirst($clave), 'estado' => $estado, 'orden' => $id, 'reactivos_obligatorios' => $obligatorios,
        'reactivos_inicial_obligatorios' => $iniciales ?? $obligatorios];
    $catalogo->tipos = ['mecanica' => $tipo(1, 'mecanica', 2, 1), 'herreria' => $tipo(2, 'herreria', 2, 0), 'viejo' => $tipo(3, 'viejo', 1, 1),
        'solo_final' => $tipo(4, 'solo_final', 2, 1, 0)];
    $campo = fn(int $id, string $clave, string $etiqueta, string $dato, int $oblig): array => ['idcampo' => $id, 'clave' => $clave,
        'etiqueta' => $etiqueta, 'tipo_dato' => $dato, 'obligatorio' => $oblig, 'orden' => $id, 'estado' => 2];
    $catalogo->hijos = [
        'campo' => [1 => [$campo(1, 'sistema', 'Sistema', 'lista', 1), $campo(2, 'diagnostico', 'Diagnóstico', 'texto', 0),
            $campo(3, 'presion', 'Presión', 'numero', 0)]],
        'opcion' => [1 => [['idopcion' => 7, 'etiqueta' => 'Motor', 'estado' => 2], ['idopcion' => 8, 'etiqueta' => 'Frenos', 'estado' => 2],
            ['idopcion' => 9, 'etiqueta' => 'Retirada', 'estado' => 1]]],
        'reactivo' => [1 => [['clave' => 'pruebas', 'descripcion' => 'Pruebas', 'obligatorio' => 1, 'requiere_foto' => 0, 'estado' => 2]],
            4 => [['clave' => 'pruebas', 'descripcion' => 'Pruebas', 'obligatorio' => 1, 'requiere_foto' => 0, 'estado' => 2]]],
        'reactivo_inicial' => [1 => [['clave' => 'llantas', 'descripcion' => 'Llantas', 'obligatorio' => 1, 'estado' => 2],
            ['clave' => 'tapetes', 'descripcion' => 'Tapetes', 'obligatorio' => 0, 'estado' => 1]]],
    ];
    $policy = new Srv_permisosService();
    $orden = new OrdenFake($pdo);
    $alcance = new AlcanceFake($pdo);
    $inspeccion = new InspeccionFake($pdo);
    $evidencia = new EvidenciaFake($pdo);
    $service = new Srv_ordenesService($orden, $alcance, $inspeccion, $evidencia, $policy, null, new Srv_vinService(),
        new Srv_catalogosService($catalogo, $policy), null, new AgendaFake($pdo), null, new ProveedorScopeFake($pdo), new EstimateTarifaFake());
    $flow = new Srv_flujoService($orden, $alcance, $inspeccion, $evidencia, $policy, tarifas: new EstimateTarifaFake());
    $user = ['id' => 7, 'plantaid' => 1];
    $supplies = $service->supplies('pintura', $user);
    verify($supplies->code === 200 && $supplies->data === [['idinsumo' => 5, 'clave' => 'P01', 'descripcion' => 'Pintura', 'unidad' => 'L']], 'Selector de insumos con permiso OT y solo cuatro campos');
    verify($service->supplies('pintura', ['deny_read' => true] + $user)->code === 403, 'Selector exige lectura de OT');
    verify($service->supplies('otro', $user)->data === [], 'Selector sin coincidencias');
    require_once $project . '/Libraries/Core/ApiResponser.php';
    require_once $project . '/Controllers/Api/V1/Srv_ordenesController.php';
    $supplyController = new class extends Controllers\Api\V1\Srv_ordenesController {
        public function apiResponse(ServiceResponse $response) { return $response; }
    };
    (new ReflectionProperty(Controllers\Api\V1\Srv_ordenesController::class, 'ordenesService'))->setValue($supplyController, $service);
    $supplyController->request['auth_user'] = $user;
    $_GET = ['q' => ' pintura '];
    verify($supplyController->supplies()->data === $supplies->data, 'API de insumos entrega catálogo autorizado');
    $_GET = [];
    verify($supplyController->supplies()->code === 422, 'API valida búsqueda ausente');
    $_GET = ['q' => ' p '];
    verify($supplyController->supplies()->code === 422, 'Busca insumos con mínimo dos caracteres');
    $_GET = ['q' => ['pintura']];
    verify($supplyController->supplies()->code === 422, 'Rechaza búsqueda con valor que no es texto');
    $_GET = [];
    require_once $project . '/Libraries/Core/Route.php';
    require $project . '/Routes/api.php';
    $supplyRoutes = array_values(array_filter(Libraries\Core\Route::$routes, static fn(array $route): bool => $route['uri'] === 'api/v1/service-orders/supplies'));
    verify(count($supplyRoutes) === 1 && $supplyRoutes[0]['method'] === 'GET'
        && $supplyRoutes[0]['action'] === [Controllers\Api\V1\Srv_ordenesController::class, 'supplies']
        && $supplyRoutes[0]['middlewares'] === [Middlewares\AuthMiddleware::class], 'Ruta del selector protegida por AuthMiddleware');
    Libraries\Core\Route::$routes = [];

    // Exige el código y, si es error, que no haya cambiado nada.
    $expect = function (int $code, Closure $call, string $case, string $field = '') use ($pdo): ServiceResponse {
        $before = $pdo->t;
        $r = $call();
        verify($r->code === $code, "{$case}: se esperaba {$code} y llegó {$r->code} ({$r->message}) " . json_encode($r->data, JSON_UNESCAPED_UNICODE));
        verify(!$pdo->inTransaction(), "{$case}: transacción abierta.");
        verify($code < 400 || $pdo->t === $before, "{$case}: cambió datos pese al error.");
        verify($field === '' || isset($r->data->{$field}), "{$case}: falta el error de {$field}: " . json_encode($r->data, JSON_UNESCAPED_UNICODE));
        return $r;
    };

    // Apertura: tipos no disponibles (CAT-02, CAT-07) y configuración congelada.
    $header = ['vin' => str_repeat('X', 17), 'descripcion_solicitud' => 'Prueba'];
    foreach (['herreria' => 'sin checklist', 'viejo' => 'inactivo', 'nada' => 'inexistente', '' => 'vacío'] as $clave => $reason) {
        $expect(422, fn() => $service->store(['tipo_servicio' => $clave] + $header, $user), "Apertura {$reason}", 'tipo_servicio');
    }
    $r = $expect(422, fn() => $service->store(['tipo_servicio' => 'solo_final'] + $header, $user), 'Apertura sin inspección inicial', 'tipo_servicio');
    verify($r->data->tipo_servicio === 'Falta configurar el Checklist de inspección inicial de este tipo de servicio.', 'Mensaje sin el checklist que falta.');
    $id = $expect(201, fn() => $service->store(['tipo_servicio' => 'mecanica'] + $header, $user), 'Apertura')->data['idorden'];
    $frozen = $pdo->t['ordenes'][$id]['config_servicio'];
    $config = json_decode($frozen, true);
    verify($config['version'] === 2 && $config['checklist_inicial'] === [['clave' => 'llantas', 'descripcion' => 'Llantas', 'obligatorio' => true]]
        && $config['checklist'] === [['clave' => 'pruebas', 'descripcion' => 'Pruebas', 'obligatorio' => true]],
        'No congeló los dos checklists (versión 2, sin inactivos ni requiere_foto).');
    verify(array_column(json_decode($frozen, true)['campos'][0]['opciones'], 'etiqueta') === ['Motor', 'Frenos'], 'Congeló opciones inactivas.');
    $types = $expect(200, fn() => $service->catalogs($user), 'Catálogos de la OT')->data['tipos_servicio'];
    verify(array_column($types, 'disponible', 'valor') === ['mecanica' => true, 'herreria' => false, 'viejo' => false, 'solo_final' => false], 'Tipos incorrectos.');

    // CAT-07 y CAT-08: cambia todo el catálogo; la OT sigue con lo suyo.
    $catalogo->tipos['mecanica']['estado'] = 1;
    $catalogo->hijos['campo'][1][0]['etiqueta'] = 'Renombrado';
    $catalogo->hijos['campo'][1][1]['estado'] = 1;
    $catalogo->hijos['opcion'][1][0]['etiqueta'] = 'Otro nombre';
    $catalogo->hijos['reactivo'][1] = [];

    $scope = fn(?array $campos): array => ['fecha_compromiso' => '2026-12-20', 'materiales_generales' => [], 'actividades' => [
        ['descripcion' => 'Revisar', 'horas_estimadas' => 1, 'tecnicoid' => 8, 'materiales' => []] + ($campos === null ? [] : ['campos' => $campos]),
    ]];
    $c = fn(string $clave, mixed $valor): array => ['clave' => $clave, 'valor' => $valor];

    // CAT-10: el alcance solo se guarda en inspeccionada.
    $expect(409, fn() => $service->saveScope($id, $scope([$c('sistema', 7)]), $user), 'CAT-10');
    $pdo->t['ordenes'][$id]['estatus'] = 'inspeccionada';

    // CAT-09: se guarda un alcance válido antes, para comprobar que el error no lo reemplaza.
    $expect(200, fn() => $service->saveScope($id, $scope([$c('sistema', 7)]), $user), 'Alcance previo');
    foreach ([
        [null, 'sistema'], [[], 'sistema'], [[$c('sistema', '')], 'sistema'], [[$c('sistema', 99)], 'sistema'],
        [[$c('sistema', 'Motor')], 'sistema'], [[$c('sistema', true)], 'sistema'], [[$c('sistema', 7), $c('sistema', 8)], 'sistema'],
        [[$c('sistema', 7), $c('presion', 'alta')], 'presion'], [[$c('sistema', 7), $c('diagnostico', 5)], 'diagnostico'],
        [[$c('sistema', 7), $c('diagnostico', str_repeat('a', 501))], 'diagnostico'],
        [[$c('sistema', 7), $c('ajeno', 1)], '1'], [[$c('sistema', 7), 'x'], '1'],
    ] as $n => [$campos, $field]) {
        $expect(422, fn() => $service->saveScope($id, $scope($campos), $user), "CAT-09.{$n}", "actividades.0.campos.{$field}");
    }
    $expect(404, fn() => $service->saveScope($id, $scope([$c('sistema', 7)]), ['plantaid' => 2] + $user), 'CAT-13');

    // CAT-17: dos guardados seguidos; cada campo una sola vez y con el último valor.
    $expect(200, fn() => $service->saveScope($id, $scope([$c('diagnostico', ' Fuga '), $c('sistema', '7')]), $user), 'Alcance 1');
    $previousId = $alcance->getActivities($id)[0]['idactividad'];
    $pdo->t['programacion'][1] = ['idprogramacion' => 1, 'idorden' => $id, 'idactividad' => $previousId, 'estado' => 2];
    $expect(200, fn() => $service->saveScope($id, $scope([$c('sistema', 8), $c('presion', 32.5), $c('diagnostico', '')]), $user), 'Alcance 2');
    verify($pdo->t['programacion'][1]['estado'] === 1 && $pdo->t['actividades'][$previousId]['estado'] === 0, 'Versionado libera programación anterior');
    $detail = $expect(200, fn() => $service->show($id, $user), 'Detalle')->data;
    verify($detail['plantaid'] === $user['plantaid'], 'Detalle expone plantaid para filtrar almacenes de la OT');
    verify(count($detail['actividades']) === 1 && $detail['actividades'][0]['campos'] == [
        ['clave' => 'sistema', 'etiqueta' => 'Sistema', 'tipo_dato' => 'lista', 'valor' => 'Frenos', 'idopcion' => 8],
        ['clave' => 'presion', 'etiqueta' => 'Presión', 'tipo_dato' => 'numero', 'valor' => '32.5', 'idopcion' => null],
    ], 'CAT-17: ' . json_encode($detail['actividades'], JSON_UNESCAPED_UNICODE));
    verify(array_column($pdo->t['valores'], 'valor') === ['Motor', 'Motor', 'Fuga', 'Frenos', '32.5'], 'CAT-17: no conserva el historial de valores.');
    verify($detail['config_servicio'] === json_decode($frozen, true) && $detail['tipo_servicio_label'] === 'Nombre actual'
        && $pdo->t['ordenes'][$id]['config_servicio'] === $frozen, 'CAT-07: cambió la configuración de la OT.');

    // Trabajo adicional: mismas reglas.
    $pdo->t['ordenes'][$id]['estatus'] = 'en_proceso';
    $extra = ['descripcion' => 'Extra', 'horas_estimadas' => 1, 'tecnicoid' => 7, 'materiales' => []];
    $expect(422, fn() => $flow->requestExtra($id, $user, $extra), 'CAT-09 adicional', 'campos.sistema');
    $expect(200, fn() => $flow->requestExtra($id, $user, $extra + ['campos' => [$c('sistema', 7)]]), 'Adicional');
    verify($service->show($id, $user)->data['actividades'][1]['campos'][0]['valor'] === 'Motor', 'El adicional no muestra sus campos.');

    // CAT-12: OT del MVP1 ya migrada, y OT abierta con el código anterior (sin configuración).
    $migrada = '{"version":1,"clave":"pintura","nombre":"Pintura","campos":[],"checklist":'
        . '[{"clave":"color","descripcion":"Color","obligatorio":true,"requiere_foto":false}]}';
    foreach ([[$migrada, 'Color'], [null, 'color']] as [$config, $label]) {
        $old = $orden->insert(['vin' => str_repeat('Y', 17), 'tipo_servicio' => 'pintura', 'estatus' => 'inspeccionada',
            'plantaid' => 1, 'usuarioid' => 7, 'config_servicio' => $config]);
        foreach ([['inicial', null, 'carroceria', 'ok'], ['calidad', 'rechazada', 'color', 'rechazado']] as [$kind, $result, $clave, $valor]) {
            $pdo->t['inspecciones'][] = ['idinspeccion' => count($pdo->t['inspecciones']) + 1, 'idorden' => $old, 'tipo' => $kind, 'intento' => 0,
                'resultado' => $result, 'respuestas' => json_encode([['clave' => $clave, 'valor' => $valor, 'comentario' => '']]), 'estado' => 2];
        }
        $expect(200, fn() => $service->saveScope($old, $scope(null), $user), "CAT-12 alcance ({$label})");
        $detail = $expect(200, fn() => $service->show($old, $user), "CAT-12 detalle ({$label})")->data;
        verify($detail['actividades'][0]['campos'] === [] && $detail['inspecciones'][0]['respuestas'][0]['etiqueta'] === 'Carrocería'
            && $detail['inspecciones'][1]['respuestas'][0]['etiqueta'] === $label, "CAT-12: etiquetas incorrectas ({$label}).");
        verify(($detail['config_servicio'] === null) === ($config === null), 'CAT-12: configuración incorrecta en el detalle.');
        $pdo->t['ordenes'][$old]['estatus'] = 'en_proceso';
        $expect(200, fn() => $flow->requestExtra($old, $user, $extra), "CAT-12 adicional ({$label})");
    }

    // Inspección inicial de versión 2 sin etiqueta guardada: se resuelve con el checklist congelado.
    $pdo->t['inspecciones'][] = ['idinspeccion' => count($pdo->t['inspecciones']) + 1, 'idorden' => $id, 'tipo' => 'inicial', 'intento' => 0,
        'resultado' => null, 'respuestas' => json_encode([['clave' => 'llantas', 'valor' => 'con_observacion']]), 'estado' => 2];
    $initial = array_values(array_filter($service->show($id, $user)->data['inspecciones'], fn(array $i): bool => $i['tipo'] === 'inicial'));
    verify($initial[0]['respuestas'][0]['etiqueta'] === 'Llantas', 'Etiqueta de la inspección inicial de versión 2.');

    // Requests: solo estructura; el contenido depende de la OT.
    $_POST = $scope([$c('sistema', 7), $c('x', null)]);
    $request = new Requests\Srv_ordenes\StoreScopeRequest();
    verify(requestErrors($request) === [] && $request->all()['actividades'][0]['campos'][0]['valor'] === 7, 'StoreScopeRequest pierde los campos.');
    $_POST = $scope([['valor' => 1], $c('a', ['x'])]);
    verify(array_keys(requestErrors(new Requests\Srv_ordenes\StoreScopeRequest()))
        === ['actividades.0.campos.0.clave', 'actividades.0.campos.1.valor'], 'Estructura de campos sin validar.');
    $_POST = $extra + ['campos' => 'x'];
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreExtraWorkRequest())['campos']), 'StoreExtraWorkRequest acepta campos inválidos.');
    $_POST = ['tipo_servicio' => 'herreria_2'] + $header;
    verify(requestErrors(new Requests\Srv_ordenes\StoreOrdenRequest()) === [], 'El Request rechaza un tipo del catálogo.');
    $_POST = ['tipo_servicio' => "x' OR 1"] + $header;
    verify(isset(requestErrors(new Requests\Srv_ordenes\StoreOrdenRequest())['tipo_servicio']), 'El Request acepta un tipo mal formado.');
    $file = fn(int $n, int $size = 5): array => ['name' => array_fill(0, $n, 'a'), 'error' => array_fill(0, $n, 0), 'size' => array_fill(0, $n, $size)];
    // foto_reactivo[clave][]: el arreglo de $_FILES llega anidado por clave.
    $nested = fn(int $n): array => array_map(fn(array $v): array => ['color' => $v], $file($n));
    $verdictRequest = fn(): array => requestErrors(new Requests\Srv_ordenes\QualityVerdictRequest());
    // D42: observaciones opcionales y sin mínimo de caracteres en ambos resultados.
    foreach ([[], ['observaciones' => ''], ['observaciones' => 'ok']] as $observaciones) {
        $_POST = ['resultado' => 'rechazada', 'respuestas' => '[]'] + $observaciones;
        $_FILES = [];
        verify($verdictRequest() === [], 'El Request exige observaciones al rechazar: ' . json_encode($observaciones));
    }
    $_POST = ['resultado' => 'rechazada', 'observaciones' => 'Corregir acabado', 'respuestas' => '[]'];
    $_FILES = ['fotos' => $file(11), 'foto_reactivo' => $nested(10)];
    verify(isset($verdictRequest()['archivos']), 'Las fotos por reactivo no cuentan para el máximo de 20.');
    $_FILES = ['fotos' => $file(10), 'foto_reactivo' => $nested(10)];
    verify($verdictRequest() === [], 'Rechaza 20 archivos.');
    $_FILES = ['fotos' => $file(10, 10 * 1024 * 1024), 'foto_reactivo' => $nested(1)];
    verify(isset($verdictRequest()['archivos']) && str_contains($verdictRequest()['archivos'], '100 MB'), 'Acepta más de 100 MB por envío.');
    $_FILES = ['foto_reactivo' => $nested(1)];
    $_FILES['foto_reactivo']['size']['color'][0] = 10 * 1024 * 1024 + 1;
    verify(array_keys($verdictRequest()) === ['foto_reactivo.color.0'], 'No valida el tamaño de una foto anidada.');
    $_SERVER['CONTENT_LENGTH'] = (string)(100 * 1024 * 1024 + 1);
    $_POST = [];
    $_FILES = [];
    verify(array_keys($verdictRequest()) === ['archivos'] && str_contains($verdictRequest()['archivos'], 'descartó'),
        'Un envío descartado por PHP no se explica.');
    $inspectionRequest = fn(): array => requestErrors(new Requests\Srv_ordenes\StoreInspectionRequest());
    verify(array_keys($inspectionRequest()) === ['archivos'], 'La inspección no explica un envío descartado.');
    unset($_SERVER['CONTENT_LENGTH']);
    // Inspección inicial: estructura; el checklist (9 puntos o congelado) lo valida el servicio.
    $_POST = ['respuestas' => json_encode([['clave' => 'llantas', 'valor' => 'con_observacion', 'comentario' => 'Rayón']])];
    verify(array_keys($inspectionRequest()) === ['fotos'], 'La inspección no exige al menos una foto.');
    $_FILES = ['foto_reactivo' => $nested(1)];
    verify($inspectionRequest() === [], 'La foto del reactivo no cuenta como foto de la inspección.');
    $_FILES = ['fotos' => $file(20), 'foto_reactivo' => $nested(1)];
    verify(isset($inspectionRequest()['archivos']), 'La inspección acepta más de 20 archivos.');
    $_POST = ['respuestas' => json_encode([['clave' => 'llantas'], ['valor' => 'ok']])];
    $_FILES = ['fotos' => $file(1)];
    verify(array_keys($inspectionRequest()) === ['respuestas.0.valor', 'respuestas.1.clave'], 'Estructura de la inspección sin validar.');
    $_POST = [];
    $_FILES = [];

    // SQL de los modelos reales: marcadores completos y condiciones clave. No se ejecuta.
    Mysql::$queries = [];
    (new Srv_ordenModel())->insert(['vin' => 'x', 'tipo_servicio' => 'pintura', 'config_servicio' => '{}', 'plantaid' => 1, 'usuarioid' => 1, 'created_by' => 1]);
    (new Srv_ordenModel())->list(['idorden' => 1, 'tipo_servicio' => 'pintura']);
    (new Srv_alcanceModel())->insertFieldValue(1, ['idcampo' => 1, 'idopcion' => null, 'clave' => 'a', 'etiqueta' => 'A', 'tipo_dato' => 'texto', 'valor' => 'x'], 7);
    (new Srv_alcanceModel())->getFieldValues(1);
    (new Srv_evidenciaModel())->create(1, ['etapa' => 'calidad', 'tipo_archivo' => 'foto', 'reactivo_clave' => 'color', 'ruta' => 'r',
        'nombre_original' => 'n', 'mime' => 'm', 'tamano' => 1], 7);
    verify(count(Mysql::$queries) === 5 && !preg_match('/config_servicio|o\.\*/', Mysql::$queries[1])
        && str_contains(Mysql::$queries[3], 'a.estado != 0'), 'SQL de los modelos incorrecto.');
    Mysql::$queries = [];
    (new Srv_alcanceModel())->getConsumption(1);
    (new Srv_alcanceModel())->insertMaterial(1, ['idinsumo' => 7, 'descripcion' => 'Insumo', 'unidad' => 'PZ'], 7);
    (new Srv_ordenModel())->confirmZeroConsumption(1, 7);
    verify(str_contains(Mysql::$queries[0], 'SUM(-l.cantidad_base)') && str_contains(Mysql::$queries[0], 'SUM(-l.importe)')
        && str_contains(Mysql::$queries[0], "d.tipo IN ('salida_ot', 'devolucion_ot')") && str_contains(Mysql::$queries[0], 'd.idorden = ?'),
        'SQL de consumo neto por OT.');
    verify(str_contains(Mysql::$queries[1], 'idinsumo') && str_contains(Mysql::$queries[2], 'consumo_cero_por = ?, consumo_cero_fecha = NOW()'),
        'SQL persiste insumo y confirmación de consumo cero.');
    $inventoryEstimate = (new Srv_alcanceModel())->inventoryEstimate(7, 1);
    verify($inventoryEstimate['unidad'] === 'PZ' && $inventoryEstimate['valor_planta'] === '26.00'
        && str_contains(Mysql::$queries[3], 'i.estado = 2') && str_contains(Mysql::$queries[3], 'LOCK IN SHARE MODE')
        && str_contains(Mysql::$queries[4], 'SUM(e.cantidad)') && str_contains(Mysql::$queries[4], 'SUM(e.valor_total)')
        && str_contains(Mysql::$queries[4], 'a.plantaid = ?'), 'SQL de estimado usa sumas de existencias de la planta y unidad base activa.');
    (new Srv_alcanceModel())->getConsumption(1, 500, 0, true);
    verify(!str_contains(Mysql::$queries[0], 'LOCK IN SHARE MODE')
        && str_contains(Mysql::$queries[5], 'LOCK IN SHARE MODE) AS consumo')
        && str_contains(Mysql::$queries[5], 'LIMIT 500 OFFSET 0'), 'Solo el consumo del cierre usa lectura bloqueante y mantiene paginación.');

    (new Srv_ordenModel())->supplies('a%_!');
    $supplySql = end(Mysql::$queries);
    verify(Mysql::$lastParams === ['%a!%!_!!%', '%a!%!_!!%'] && str_contains($supplySql, "ESCAPE '!'")
        && str_contains($supplySql, 's.estado = 2') && str_contains($supplySql, 'LIMIT 20')
        && str_contains($supplySql, 'u.clave AS unidad') && !str_contains($supplySql, 'existencias'), 'SQL de insumos activos, escape literal, unidad base y límite');

    $activityModel = new Srv_alcanceModel();
    $providerId = '18446744073709551615';
    $activityModel->insertActivity(1, ['tipo_ejecutor' => 'proveedor', 'idproveedor_mrp' => $providerId], 7);
    verify(str_contains(end(Mysql::$queries), '(tipo_ejecutor, idproveedor_mrp, idorden, created_by)')
        && Mysql::$lastParams === ['proveedor', $providerId, 1, 7], 'SQL persiste el ID unsigned como texto en la columna MRP.');
    $activityModel->insertActivity(1, ['tipo_ejecutor' => 'proveedor', 'idproveedor_mrp' => null], 7);
    verify(str_contains(end(Mysql::$queries), 'idproveedor_mrp') && Mysql::$lastParams === ['proveedor', null, 1, 7],
        'SQL conserva nulo para proveedor pendiente.');
    $activityModel->updateActivity(1, 2, ['proveedor_razon_social' => 'Ficticio', 'proveedor_rfc' => 'XAXX010101000'], 7);
    verify(str_contains(end(Mysql::$queries), 'proveedor_razon_social = ?, proveedor_rfc = ?')
        && Mysql::$lastParams === ['Ficticio', 'XAXX010101000', 7, 1, 2], 'SQL congela identidad sin cambiar referencia del proveedor.');

    echo "OK: integración de catálogos con la OT, {$checks} comprobaciones; sin BD.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . ' (' . basename($exception->getFile()) . ':' . $exception->getLine() . ")\n");
    exit(1);
}
