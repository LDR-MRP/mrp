<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// El caso de arranque se ejecuta en otro proceso: no comparte constantes ni modelos falsos.
if (in_array('--arranque-local', $argv, true)) {
    chdir(dirname(__DIR__, 2));
    define('ENV_TYPE', 'local');
    ob_start();
    try {
        // Carga normal de la configuración; nunca se imprime su contenido.
        if (!is_file('Config/Config_local.php')) {
            throw new RuntimeException('Falta la configuración local.');
        }
        require 'Config/Config_local.php';
        require 'Libraries/Core/Autoload.php';

        if (!defined('SRV_TARIFAS') || !is_int(SRV_TARIFAS) || SRV_TARIFAS <= 0) {
            throw new RuntimeException('SRV_TARIFAS no está definida en el arranque local.');
        }
        $host = getenv('DB_HOST') ?: (defined('DB_HOST') ? DB_HOST : '');
        if (!in_array($host, ['mrp-db', 'localhost', '127.0.0.1'], true)) {
            throw new RuntimeException('El destino de BD no es local.');
        }

        // Ejecutar el SQL real del modelo acotando su consulta: nunca leer todo el catálogo salarial.
        class TarifaModelLocal extends Srv_tarifaModel
        {
            public int $reads = 0;

            public function select_all(string $query, array $arrValues = [])
            {
                $this->reads++;
                return parent::select_all($query . ' LIMIT 1', $arrValues);
            }
        }
        class TarifaControllerLocal extends Controllers\Api\V1\Srv_tarifasController
        {
            public function apiResponse(ServiceResponse $response) { return $response; }
        }

        $model = new TarifaModelLocal();
        $module = $model->select('SELECT idmodulo FROM modulo WHERE titulo = ? LIMIT 1', ['<strong>Servicios - </strong> Tarifas']);
        if ((int)($module['idmodulo'] ?? 0) !== SRV_TARIFAS) {
            throw new RuntimeException('SRV_TARIFAS no coincide con el módulo local.');
        }
        $allowed = $model->select('SELECT p.rolid, p.r, p.w, p.u, p.d FROM permisos p
            WHERE p.moduloid = ? AND p.r = 1 AND EXISTS
            (SELECT 1 FROM usuarios u WHERE u.rolid = p.rolid AND u.status = 1 AND u.plantaid > 0) LIMIT 1', [SRV_TARIFAS]);
        $denied = $model->select('SELECT u.rolid AS idrol FROM usuarios u WHERE u.status = 1 AND u.rolid > 0 AND NOT EXISTS
            (SELECT 1 FROM permisos p WHERE p.rolid = u.rolid AND p.moduloid = ? AND (p.r = 1 OR p.w = 1 OR p.u = 1 OR p.d = 1)) LIMIT 1', [SRV_TARIFAS]);
        $plant = $allowed ? $model->select('SELECT plantaid FROM usuarios WHERE rolid = ? AND status = 1 AND plantaid > 0 LIMIT 1', [(int)$allowed['rolid']]) : false;
        if (!$allowed || !$denied || !$plant) {
            throw new RuntimeException('Faltan roles de prueba o una planta local.');
        }

        // Alimenta la caché de permisos con los permisos reales consultados por módulo con LIMIT.
        // Así can() sigue siendo el método real y evita leer todos los permisos de cada rol.
        $policy = new Srv_permisosService();
        (new ReflectionProperty(Srv_permisosService::class, 'permisos'))->setValue($policy, [
            (int)$allowed['rolid'] => [SRV_TARIFAS => $allowed],
            (int)$denied['idrol'] => [],
        ]);
        $controller = new TarifaControllerLocal();
        $service = new Srv_tarifasService($model, $policy);
        (new ReflectionProperty(Controllers\Api\V1\Srv_tarifasController::class, 'policy'))->setValue($controller, $policy);
        (new ReflectionProperty(Controllers\Api\V1\Srv_tarifasController::class, 'service'))->setValue($controller, $service);
        $controller->request = ['auth_user' => ['rolid' => (int)$allowed['rolid'], 'plantaid' => (int)$plant['plantaid']]];
        foreach (['periods', 'index'] as $method) {
            $response = $controller->$method();
            if (!$response->success || $response->code !== 200) {
                throw new RuntimeException("El endpoint $method no respondió 200.");
            }
        }
        if ($model->reads !== 2) {
            throw new RuntimeException('No se ejecutaron ambas consultas reales de tarifas.');
        }
        $controller->request['auth_user']['rolid'] = (int)$denied['idrol'];
        foreach (['periods', 'index', 'history', 'store', 'update', 'status', 'preview', 'updatePeriod'] as $method) {
            $args = in_array($method, ['history', 'update', 'status', 'preview', 'updatePeriod'], true) ? [1] : [];
            $response = $controller->$method(...$args);
            if ($response->code !== 403 || $response->data !== null) {
                throw new RuntimeException("El endpoint $method no respondió 403 sin datos.");
            }
        }
        if ($model->reads !== 2) {
            throw new RuntimeException('Un rol sin permiso accedió al modelo de tarifas.');
        }
        // Regresión 3a: asignación y bloqueo reales, sin persistir datos.
        class TramoModelLocal extends Srv_tramoModel
        {
            public function select_all(string $query, array $arrValues = [])
            {
                return parent::select_all($query . ' LIMIT 1', $arrValues);
            }
        }
        $segments = new TramoModelLocal();
        $db = $model->getConexion();
        $db->beginTransaction();
        try {
            $missing = $model->select('SELECT tecnicoid FROM srv_cat_tarifas_tecnico WHERE tecnicoid = ? LIMIT 1', [2147483647]);
            if ($missing) {
                throw new RuntimeException('El identificador sintético de prueba está ocupado.');
            }
            try {
                $service->assignment(
                    ['idactividad' => 0, 'horas_estimadas' => '2.00'], 2147483647,
                    ['idorden' => 0, 'estatus' => 'por_autorizar'], $segments, '2026-12-20 12:00:00'
                );
                throw new RuntimeException('Se aceptó una asignación sin salario.');
            } catch (Exception $e) {
                if ($e->getCode() !== 422) {
                    throw $e;
                }
            }
            // Comprueba también que las columnas de congelamiento existen en el esquema aplicado.
            $model->select('SELECT tarifa_hora, idhistorial_tarifa, tarifa_asignada_at FROM srv_tra_actividades WHERE 1 = 0 LIMIT 1');
        } finally {
            $db->rollBack();
        }
        ob_end_clean();
        echo "OK: arranque local, 2 respuestas 200 y 8 respuestas 403; SQL real limitado, bloqueo sin salario 422 y columnas de congelamiento; sin datos expuestos.\n";
        exit(0);
    } catch (Throwable $e) {
        ob_end_clean();
        // Evitar mensajes de PDO u otros errores que puedan contener valores de la BD.
        $message = $e instanceof RuntimeException && !$e instanceof PDOException
            ? $e->getMessage() : get_class($e) . ' en ' . basename($e->getFile()) . ':' . $e->getLine();
        fwrite(STDERR, "ERROR: arranque local: $message\n");
        exit(1);
    }
}

if (!in_array('--solo-dobles', $argv, true)) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --arranque-local', $exitCode);
    if ($exitCode !== 0) {
        exit($exitCode);
    }
}

// Reutiliza los modelos y la OT de la suite de integración para probar su respuesta real.
ob_start();
require __DIR__ . '/test_integracion.php';
ob_end_clean();
$checks = 0;
$root = dirname(__DIR__, 2);
const SRV_TARIFAS = 213;
const SRV_AGENDA = 211;
const SRV_BANDEJA = 212;
require_once "$root/Libraries/Core/ApiResponser.php";
require_once "$root/Models/Srv_tarifaModel.php";
require_once "$root/Services/Srv_tarifasService.php";
require_once "$root/Controllers/Api/V1/Srv_tarifasController.php";
require_once "$root/Controllers/Api/V1/Srv_ordenesController.php";
require_once "$root/Requests/Srv_catalogos/BaseCatalogoRequest.php";
require_once "$root/Requests/Srv_catalogos/EstadoRequest.php";
require_once "$root/Requests/Srv_tarifas/TarifaRequest.php";
require_once "$root/Requests/Srv_tarifas/HorasPeriodoRequest.php";
require_once "$root/Requests/Srv_tarifas/FactorExtraRequest.php";

class TarifaPolicy extends Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool {
        return $modulo === SRV_TARIFAS && ($user['tarifas'] ?? false)
            && (!isset($user['permiso_tarifas']) || $user['permiso_tarifas'] === $permiso);
    }
}
class OtVisibilityPolicy extends Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool
    {
        if ($modulo === SRV_AGENDA) {
            return $permiso === 'u' && ($user['agenda'] ?? false);
        }
        if ($modulo === SRV_TARIFAS) {
            return $permiso === 'r' && ($user['permiso_tarifas'] ?? null) === 'r';
        }
        return $modulo === null && ($permiso !== 'r' || ($user['leer_ot'] ?? true));
    }
}

class TarifaFake extends Srv_tarifaModel
{
    public bool $failVersion = false;
    public bool $failFactorAudit = false;
    public function __construct(private IntegracionPDO $db) {
        $db->t['tarifas'] = [];
        $db->t['versiones'] = [];
        $db->t['audit'] = [];
        $db->t['factor'] = '2.00';
        $db->t['periodos'] = [
            1 => ['idperiodo' => 1, 'horas' => '48.00', 'estado' => 2],
            2 => ['idperiodo' => 2, 'horas' => '96.00', 'estado' => 2],
            3 => ['idperiodo' => 3, 'horas' => '208.00', 'estado' => 2],
        ];
    }
    public function getConexion(): PDO { return $this->db; }
    public function eligible(int $technician, int $plant, int $module): bool { return $technician < 4 && $plant === 1 && $module === SRV_BANDEJA; }
    public function periods(bool $lock = false): array { return array_values($this->db->t['periodos']); }
    public function find(int $technician, bool $lock = false): array|false { return $this->db->t['tarifas'][$technician] ?? false; }
    public function affected(int $period, bool $lock = false): array {
        return array_values(array_filter($this->db->t['tarifas'], fn($r) => $r['idperiodo'] === $period && $r['estado'] === 2));
    }
    public function technicians(int $plant, int $module): array { return array_values($this->db->t['tarifas']); }
    public function history(int $technician): array { return array_reverse(array_values(array_filter($this->db->t['versiones'], fn($r) => $r['tecnicoid'] === $technician))); }
    public function latestHistory(int $rate): array|false {
        foreach (array_reverse($this->db->t['versiones']) as $row) { if ($row['idtarifa'] === $rate) { return $row; } }
        return false;
    }
    public function save(array $row, int $actor): int {
        if (!$this->db->inTransaction()) { throw new LogicException('Sin transacción.'); }
        $row['idtarifa'] ??= count($this->db->t['tarifas']) + 1;
        $this->db->t['tarifas'][$row['tecnicoid']] = $row;
        return $row['idtarifa'];
    }
    public function version(array $row, string $action, int $actor): int {
        if ($this->failVersion) { throw new RuntimeException('Detalle interno ficticio de salario 11000.00'); }
        $id = count($this->db->t['versiones']) + 1;
        $this->db->t['versiones'][] = $row + ['idhistorial_tarifa' => $id, 'estado_tarifa' => $row['estado'], 'accion' => $action];
        return $id;
    }
    public function select(string $query, array $arrValues): array|false
    {
        self::record($query, $arrValues);
        return isset($this->db->t['factor']) ? ['valor' => $this->db->t['factor']] : false;
    }
    public function update(string $query, array $arrValues): bool
    {
        self::record($query, $arrValues);
        $this->db->t['factor'] = $arrValues[0];
        return true;
    }
    public function logAudit(int $resourceId, AuditAction $action, ?string $comment = '', ?int $userId = null): bool
    {
        $this->db->t['audit'][] = [$this->getTableName(), $resourceId, $action->value, $comment, $userId];
        return !$this->failFactorAudit;
    }
    public function updateHours(int $period, string $hours, int $actor): bool {
        $this->db->t['periodos'][$period]['horas'] = $hours;
        return true;
    }
    public function audit(int $id, AuditAction $action, int $actor, bool $period = false): bool {
        $this->db->t['audit'][] = [$id, $actor, $action->value];
        return true;
    }
}
class TarifaServiceTest extends Srv_tarifasService
{
    public array $messages = [];
    public function __construct(private IntegracionPDO $testDb, TarifaFake $model) { parent::__construct($model, new TarifaPolicy()); }
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void {
        $this->messages[] = ['message' => $message, 'level' => $level, 'context' => $context, 'transaction' => $this->testDb->inTransaction()];
    }
}
class TarifaControllerTest extends Controllers\Api\V1\Srv_tarifasController
{
    public function apiResponse(ServiceResponse $response) { return $response; }
}
class OrdenControllerTest extends Controllers\Api\V1\Srv_ordenesController
{
    public function apiResponse(ServiceResponse $response) { return $response; }
}
try {
    $orders = $service;
    $orderController = new OrdenControllerTest();
    $orderController->request = ['auth_user' => $user];
    (new ReflectionProperty(Controllers\Api\V1\Srv_ordenesController::class, 'ordenesService'))->setValue($orderController, $orders);
    foreach ($pdo->t['actividades'] as &$activity) {
        $activity['tarifa_hora'] = '48.0769';
        $activity['salario_neto'] = '10000.00';
    }
    unset($activity);
    $id = array_key_first($pdo->t['ordenes']);
    foreach ([$orderController->catalogs(), $orderController->show($id)] as $response) {
        verify($response->success && !preg_match('/"(salario_neto|tarifa_hora)"\s*:/', json_encode($response->data)), 'OT expone salarios o tarifas');
    }
    // Detalle real con ambas versiones congeladas y todas las combinaciones de lectura.
    $visibilityDb = new IntegracionPDO();
    $visibilityOrders = new OrdenFake($visibilityDb);
    $visibilityScope = new AlcanceFake($visibilityDb);
    $visibilityPolicy = new OtVisibilityPolicy();
    $visibility = new Srv_ordenesService($visibilityOrders, $visibilityScope,
        new InspeccionFake($visibilityDb), new EvidenciaFake($visibilityDb), $visibilityPolicy, null,
        new Srv_vinService(), new Srv_catalogosService(new CatalogoFake($visibilityDb), $visibilityPolicy),
        null, new AgendaFake($visibilityDb), null, new ProveedorScopeFake($visibilityDb), new EstimateTarifaFake());
    $reader = ['id' => 7, 'plantaid' => 1];
    $rateReader = ['permiso_tarifas' => 'r'] + $reader;
    $rateWriter = ['permiso_tarifas' => 'w'] + $reader;
    $noOrderRead = ['leer_ot' => false, 'permiso_tarifas' => 'r'] + $reader;
    foreach ([1, 2] as $version) {
        $config = ['version' => $version, 'clave' => 'mecanica', 'nombre' => 'Mecánica', 'campos' => [],
            'checklist' => [['clave' => 'pruebas', 'descripcion' => 'Pruebas', 'obligatorio' => true]]];
        if ($version === 2) {
            $config['checklist_inicial'] = [['clave' => 'llantas', 'descripcion' => 'Llantas', 'obligatorio' => true]];
        }
        $orderId = (int)$visibilityOrders->insert(['estatus' => 'inspeccionada', 'plantaid' => 1, 'usuarioid' => 7,
            'tipo_servicio' => 'mecanica', 'vin' => str_repeat('X', 17), 'config_servicio' => json_encode($config),
            'total_estimado' => 350, 'total_real' => 400]);
        $internalId = $visibilityScope->insertActivity($orderId, ['origen' => 'original', 'descripcion' => 'Interna',
            'tipo_ejecutor' => 'tecnico', 'horas_estimadas' => '2.00', 'costo_estimado' => '100.00',
            'horas_reales' => '3.00', 'costo_real' => '150.00', 'tarifa_hora' => '50.0000',
            'idhistorial_tarifa' => 7, 'tarifa_asignada_at' => '2026-12-20 08:00:00', 'salario_neto' => '9600.00'], 7);
        $externalId = $visibilityScope->insertActivity($orderId, ['origen' => 'original', 'descripcion' => 'Externa',
            'tipo_ejecutor' => 'proveedor', 'idproveedor_mrp' => '8', 'costo_estimado' => '200.00', 'costo_real' => '225.00'], 7);
        // Una asignación histórica conserva el costo manual; la tarifa puede ser nula.
        $legacyId = $visibilityScope->insertActivity($orderId, ['origen' => 'original', 'descripcion' => 'Histórica',
            'costo_estimado' => '25.00', 'costo_real' => '10.00'], 7);
        $manualId = $visibilityScope->insertActivity($orderId, ['origen' => 'original', 'tipo_ejecutor' => 'tecnico',
            'descripcion' => 'Manual sin tarifa', 'tarifa_hora' => null, 'costo_estimado' => '0.00', 'costo_real' => '0.00'], 7);
        $zeroRateId = $visibilityScope->insertActivity($orderId, ['origen' => 'original', 'tipo_ejecutor' => 'tecnico',
            'descripcion' => 'Tarifa congelada cero', 'tarifa_hora' => '0.0000', 'costo_estimado' => '0.00', 'costo_real' => '0.00'], 7);
        $visibilityDb->t['materiales'][count($visibilityDb->t['materiales']) + 1] = [
            'idorden' => $orderId, 'idmaterial' => count($visibilityDb->t['materiales']) + 1,
            'idactividad' => $internalId, 'estado' => 2, 'cantidad_estimada' => '1.00', 'costo_unitario_estimado' => '25.00',
            'cantidad_consumida' => '1.00', 'costo_unitario_real' => '15.00',
        ];
        $expected = [
            'estimado' => ['mano_obra' => 125.0, 'servicios_externos' => 200.0, 'materiales' => 25.0, 'total' => 350.0],
            'real' => ['mano_obra' => 160.0, 'servicios_externos' => 225.0, 'materiales' => 15.0, 'total' => 400.0],
        ];
        foreach ([$reader, $rateWriter] as $withoutPermission) {
            $response = $visibility->show($orderId, $withoutPermission);
            verify($response->success && $response->data['config_servicio'] === $config, 'Detalle compatible con versión congelada');
            $detail = $response->data;
            $rows = array_column($detail['actividades'], null, 'idactividad');
            foreach ([$internalId, $zeroRateId] as $hiddenId) {
                verify(array_key_exists('costo_estimado', $rows[$hiddenId]) && $rows[$hiddenId]['costo_estimado'] === null
                    && array_key_exists('costo_real', $rows[$hiddenId]) && $rows[$hiddenId]['costo_real'] === null,
                    'Costo interno por actividad restringido, claves conservadas');
            }
            verify($rows[$externalId]['costo_estimado'] === 200.0 && $rows[$externalId]['costo_real'] === 225.0,
                'Costo de proveedor visible con OT r');
            verify($rows[$legacyId]['costo_estimado'] === 25.0 && $rows[$legacyId]['costo_real'] === 10.0
                && $rows[$manualId]['costo_estimado'] === 0.0 && $rows[$manualId]['costo_real'] === 0.0,
                'Costos manuales actuales e históricos visibles con OT r');
            verify($detail['costos'] === $expected, 'Totales reales independientes de la máscara de permisos');
            verify(!preg_match('/"(salario_neto|tarifa_hora|idhistorial_tarifa|tarifa_asignada_at)"\s*:/', json_encode($detail)),
                'Detalle sin salario ni metadatos de tarifa');
        }
        $response = $visibility->show($orderId, $rateReader);
        verify($response->success && $response->data['config_servicio'] === $config && $response->data['costos'] === $expected,
            'Detalle autorizado conserva versión y agregados');
        $rows = array_column($response->data['actividades'], null, 'idactividad');
        verify($rows[$internalId]['costo_estimado'] === 100.0 && $rows[$internalId]['costo_real'] === 150.0
            && $rows[$internalId]['tarifa_hora'] === '50.0000' && $rows[$internalId]['idhistorial_tarifa'] === 7
            && $rows[$internalId]['tarifa_asignada_at'] === '2026-12-20 08:00:00',
            'Permiso r de tarifas habilita desglose congelado');
        verify($rows[$legacyId]['costo_estimado'] === 25.0 && $rows[$legacyId]['costo_real'] === 10.0
            && array_key_exists('tarifa_hora', $rows[$legacyId]) && $rows[$legacyId]['tarifa_hora'] === null,
            'Costo histórico manual visible también con permiso de tarifas');
        verify(!array_key_exists('tarifa_hora', $rows[$externalId]) && !str_contains(json_encode($response->data), '"salario_neto"'),
            'Proveedor no tiene tarifa y la OT no expone salario');
        verify($visibility->show($orderId, $noOrderRead)->code === 403, 'Tarifas r no sustituye OT r');
        $updated = $visibility->update($orderId, ['descripcion_solicitud' => 'Cambio de prueba'], $noOrderRead);
        verify($updated->success && $updated->data['total_estimado'] === null && $updated->data['total_real'] === null
            && $updated->data['costos']['estimado'] === array_fill_keys(array_keys($expected['estimado']), null)
            && $updated->data['costos']['real'] === array_fill_keys(array_keys($expected['real']), null),
            'Respuesta de actualización protege agregados sin OT r');
        verify(!preg_match('/"(salario_neto|tarifa_hora|idhistorial_tarifa|tarifa_asignada_at)"\s*:/', json_encode($updated->data)),
            'Respuesta de actualización no expone tarifa sin OT r');
    }

    $visibilityDb->t['ordenes'][$orderId]['estatus'] = 'en_proceso';
    $visibilityDb->t['actividades'][$internalId]['tecnicoid'] = 9;
    $segments = new class extends Srv_tramoModel {
        public array $rows = [];
        public function byOrder(int $orderId): array { return $this->rows; }
    };
    $segment = ['idactividad' => $internalId, 'ciclo' => 1, 'tipo' => 'trabajo', 'tecnicoid' => 9,
        'inicio' => '2026-12-20 08:00:00', 'fin' => '2026-12-20 09:00:00', 'inicio_vigente' => '2026-12-20 08:00:00',
        'fin_vigente' => '2026-12-20 09:00:00', 'es_extra_vigente' => 1, 'origen_extra' => 'tecnico'];
    $segments->rows = [
        ['idtramo' => 1, 'estatus_extra' => 'aprobada', 'factor_extra' => '2.00'] + $segment,
        ['idtramo' => 2, 'estatus_extra' => 'pendiente', 'inicio' => '2026-12-20 09:00:00', 'fin' => '2026-12-20 10:00:00',
            'inicio_vigente' => '2026-12-20 09:00:00', 'fin_vigente' => '2026-12-20 10:00:00'] + $segment,
    ];
    (new ReflectionProperty(Srv_ordenesService::class, 'tramoModel'))->setValue($visibility, $segments);
    (new ReflectionProperty(Controllers\Api\V1\Srv_ordenesController::class, 'ordenesService'))->setValue($orderController, $visibility);
    $orderController->request = ['auth_user' => ['agenda' => true] + $reader];
    $response = $orderController->show($orderId);
    $detail = $response->data;
    $internal = array_column($detail['actividades'], null, 'idactividad')[$internalId];
    verify(!$internal['propio'] && array_column($internal['tramos'], 'propio') === [false, false],
        'El detalle distingue actividad y tramos ajenos');
    $orderController->request = ['auth_user' => ['id' => 9, 'agenda' => true] + $reader];
    $ownDetail = $orderController->show($orderId)->data;
    $ownActivity = array_column($ownDetail['actividades'], null, 'idactividad')[$internalId];
    verify($ownActivity['propio'] && array_column($ownActivity['tramos'], 'propio') === [true, true]
        && !$ownDetail['horas_extra_pendientes'][0]['puede_dictaminar'], 'El detalle identifica los tramos propios del usuario actual');
    verify($response->code === 200 && $detail['costos']['real']['horas_extra'] === 1.0
        && $detail['horas_extra_pendientes'][0]['horas'] === 1.0 && $detail['horas_extra_pendientes'][0]['puede_dictaminar']
        && array_column($internal['tramos'], 'estatus_extra') === ['aprobada', 'pendiente']
        && $internal['costo_real'] === null && !str_contains(json_encode($detail), 'importe_horas_extra')
        && !str_contains(json_encode($detail), 'factor_extra'), 'HE-10 GET OT: horas y estados sin importes de extras');
    $orderController->request = ['auth_user' => $rateReader];
    $detail = $orderController->show($orderId)->data;
    verify($detail['costos']['real']['importe_horas_extra'] === '100.00'
        && $detail['costos']['real']['mano_obra'] === 160.0 && !$detail['horas_extra_pendientes'][0]['puede_dictaminar'],
        'HE-11 importe completo incluido en mano de obra sin duplicarlo');

    $writeOnlyOrder = (int)$visibilityOrders->insert(['estatus' => 'inspeccionada', 'plantaid' => 1, 'usuarioid' => 7,
        'tipo_servicio' => 'mecanica', 'vin' => str_repeat('Y', 17), 'config_servicio' => json_encode($config)]);
    $scopeResponse = $visibility->saveScope($writeOnlyOrder, [
        'fecha_compromiso' => '2026-12-30', 'actividades' => [
            ['descripcion' => 'Interna', 'horas_estimadas' => 1, 'tecnicoid' => 9, 'materiales' => [], 'campos' => []],
        ], 'materiales_generales' => [],
    ], $noOrderRead);
    verify($scopeResponse->success && array_key_exists('total_estimado', $scopeResponse->data)
        && $scopeResponse->data['total_estimado'] === null && (float)$visibilityOrders->get($writeOnlyOrder)['total_estimado'] === 75.0,
        'Guardar alcance con w sin OT r conserva escritura y protege presupuesto');

    $extraOrder = (int)$visibilityOrders->insert(['estatus' => 'adicional_por_autorizar', 'plantaid' => 1, 'usuarioid' => 7,
        'tipo_servicio' => 'mecanica', 'vin' => str_repeat('Z', 17), 'config_servicio' => json_encode($config)]);
    $visibilityScope->insertActivity($extraOrder, ['origen' => 'original', 'costo_estimado' => 100], 7);
    $extraId = $visibilityScope->insertActivity($extraOrder,
        ['origen' => 'adicional', 'estatus_autorizacion' => 'pendiente', 'costo_estimado' => 25], 7);
    $visibilityFlow = new Srv_flujoService($visibilityOrders, $visibilityScope, new InspeccionFake($visibilityDb),
        new EvidenciaFake($visibilityDb), $visibilityPolicy, null, null, new AgendaFake($visibilityDb));
    $approved = $visibilityFlow->approveExtra($extraOrder, $extraId, $noOrderRead);
    verify($approved->success && array_key_exists('total_estimado', $approved->data)
        && $approved->data['total_estimado'] === null && (float)$visibilityOrders->get($extraOrder)['total_estimado'] === 125.0,
        'Autorización con u sin OT r conserva el presupuesto sin devolverlo');

    $model = new TarifaFake(new IntegracionPDO());
    $db = $model->getConexion();
    $rates = new TarifaServiceTest($db, $model);
    $authorized = ['id' => 7, 'plantaid' => 1, 'tarifas' => true];
    $denied = ['id' => 7, 'plantaid' => 1];
    $calculate = [Srv_tarifasService::class, 'calculateRate'];
    verify($calculate('10000.00', '208') === '48.0769', 'Mensual');
    verify($calculate('7777.77', '96') === '81.0184', 'Quincenal');
    verify($calculate('2400.00', '48') === '50.0000', 'Semanal');
    verify($calculate('1.00', '32') === '0.0313', 'Mitad exacta');
    verify($calculate('999999999999.99', '100') === '9999999999.9999', 'Precisión al límite decimal');
    verify(Srv_tarifasService::calculateActivityCost('1.50', '0.0100') === '0.02', 'Costo half-up');
    $input = ['idperiodo' => 3, 'salario_neto' => '10000.00'];
    verify($rates->save(1, $input, $authorized, true)->code === 201, 'Alta');
    $db->beginTransaction();
    $assigned = $rates->estimateAssignment(['tecnicoid' => 1, 'horas_estimadas' => '5.00'], ['plantaid' => 1], '2026-12-22 12:00:00');
    verify($assigned['costo_estimado'] === Srv_tarifasService::calculateActivityCost('5.00', $assigned['tarifa_hora'])
        && $assigned['idhistorial_tarifa'] === 1 && $assigned['tecnicoid'] === 1, 'Alcance congela tarifa vigente y calcula por horas');
    foreach ([[3, 1], [1, 2]] as [$technician, $plant]) {
        try {
            $rates->estimateAssignment(['tecnicoid' => $technician, 'horas_estimadas' => '5.00'], ['plantaid' => $plant], '2026-12-22 12:00:00');
            throw new RuntimeException('Se aceptó técnico sin tarifa o de otra planta.');
        } catch (InvalidArgumentException $e) {
            verify(isset(json_decode($e->getMessage(), true)['tecnicoid']), 'Estimado rechaza técnico sin tarifa o de otra planta con 422');
        }
    }
    $db->rollBack();

    $before = $db->t;
    verify($rates->save(1, $input, $authorized, true)->code === 409 && $db->t === $before, 'Alta duplicada revertida');
    verify(end($rates->messages) === ['message' => 'Tarifas save, ID 1, código 409.', 'level' => LogLevel::WARNING,
        'context' => [], 'transaction' => false], 'Conflicto registrado después del rollback sin datos salariales');
    verify($rates->save(2, $input, $authorized, true)->code === 201, 'Alta segundo');
    $logs = count($rates->messages);
    verify($rates->save(4, $input, $authorized, true)->code === 422, 'No elegible');
    verify(count($rates->messages) === $logs, '422 no genera log');
    verify($rates->save(1, ['salario_neto' => '11000.00'] + $input, $authorized, false)->success, 'Cambio');
    verify(count($model->history(1)) === 2 && $model->history(1)[0]['salario_neto'] === '11000.00', 'Historial');
    verify($rates->preview(3, ['horas' => '200.00'], $authorized)->data['tecnicos_afectados'] === 2, 'Vista previa');
    verify($rates->updatePeriod(3, ['horas' => '200.00'], $authorized)->data['tecnicos_afectados'] === 2, 'Recálculo');
    verify($model->find(1)['tarifa_hora'] === '55.0000' && count($model->history(1)) === 3 && count($model->history(2)) === 2, 'Historial recálculo');
    $before = $db->t;
    $model->failVersion = true;
    verify($rates->updatePeriod(3, ['horas' => '100.00'], $authorized)->code === 500 && $db->t === $before && !$db->inTransaction(), 'Rollback de horas e historial');
    verify(end($rates->messages) === ['message' => 'Tarifas updatePeriod, ID 3, código 500.', 'level' => LogLevel::ERROR,
        'context' => [], 'transaction' => false], 'Error registrado después del rollback sin detalle de excepción ni datos sensibles');
    $model->failVersion = false;
    verify($rates->status(1, false, $authorized)->success && $model->history(1)[0]['estado_tarifa'] === 1, 'Baja');
    $db->beginTransaction();
    try { $rates->lockActiveRate(1); verify(false, 'Tarifa inactiva disponible'); }
    catch (Exception $e) { verify($e->getCode() === 422, 'Tarifa inactiva 422'); }
    $db->rollBack();
    verify($rates->status(1, true, $authorized)->success, 'Reactivación');
    $db->beginTransaction();
    $frozen = $rates->lockActiveRate(1);
    $db->commit();
    verify($frozen['tarifa_hora'] === '55.0000' && $frozen['idhistorial_tarifa'] === $model->history(1)[0]['idhistorial_tarifa'], 'Tarifa congelable');
    $controller = new TarifaControllerTest();
    $controller->request = ['auth_user' => $denied];
    (new ReflectionProperty(Controllers\Api\V1\Srv_tarifasController::class, 'policy'))->setValue($controller, new TarifaPolicy());
    foreach ([$controller->index(), $controller->history(1), $controller->store(), $controller->update(1), $controller->status(1), $controller->periods(), $controller->preview(3), $controller->updatePeriod(3)] as $response) {
        verify($response->code === 403 && $response->data === null, 'Acceso salarial denegado');
    }
    $invalid = $rates->save(1, ['salario_neto' => '9999999999999.99'] + $input, $authorized, false);
    verify($invalid->code === 422 && !str_contains(json_encode($invalid), '9999999999999.99'), '422 sin importe');
    verify($rates->index($denied)->code === 403 && $rates->save(1, $input, $denied, false)->code === 403, 'Permiso en service');
    verify(end($rates->messages) === ['message' => 'Tarifas save, ID 1, código 403.', 'level' => LogLevel::WARNING,
        'context' => [], 'transaction' => false], 'Denegación registrada sin payload ni transacción abierta');
    $controller->request = ['auth_user' => $authorized];
    (new ReflectionProperty(Controllers\Api\V1\Srv_tarifasController::class, 'service'))->setValue($controller, $rates);
    $_GET = [];
    $controller->request = ['auth_user' => ['permiso_tarifas' => 'r'] + $authorized];
    verify($controller->overtimeFactor()->data === ['factor' => '2.00']
        && Mysql::$lastParams === ['SRV_HE_FACTOR'], 'Factor de horas extra por clave');
    $_POST = ['factor' => '3.00'];
    verify($controller->updateOvertimeFactor()->code === 403 && $db->t['factor'] === '2.00', 'Lectura sin edición');
    $controller->request = ['auth_user' => ['permiso_tarifas' => 'u'] + $authorized];
    verify($controller->overtimeFactor()->code === 403, 'Edición sin permiso de lectura');
    foreach (['1.00', '5.01', '2.001', '2.0', '2', 2.0, null] as $invalidFactor) {
        $_POST = ['factor' => $invalidFactor];
        verify($controller->updateOvertimeFactor()->code === 422 && $db->t['factor'] === '2.00', 'Factor inválido');
    }
    $previousTable = $model->getTableName();
    foreach (['1.01', '5.00', '3.00'] as $factor) {
        $_POST = ['factor' => $factor];
        verify($controller->updateOvertimeFactor()->data === ['factor' => $factor]
            && $db->t['factor'] === $factor && Mysql::$lastParams === [$factor, 7, 'SRV_HE_FACTOR']
            && str_ends_with(Mysql::$queries[count(Mysql::$queries) - 2], ' FOR UPDATE'), 'Cambio de factor bajo bloqueo');
    }
    verify(end($db->t['audit']) === ['srv_cat_parametros', 0, AuditAction::UPDATED->value, 'SRV_HE_FACTOR: 5.00 a 3.00', 7],
        'Auditoría del cambio de factor');
    verify($model->getTableName() === $previousTable, 'Restaura la tabla tras auditar el factor');
    $before = $db->t;
    verify($controller->updateOvertimeFactor()->code === 200 && $db->t === $before, 'Repetir el factor no duplica auditoría');
    $model->failFactorAudit = true;
    $_POST = ['factor' => '2.00'];
    verify($controller->updateOvertimeFactor()->code === 500 && $db->t === $before && !$db->inTransaction(),
        'Reversión del cambio si falla auditoría');
    verify($model->getTableName() === $previousTable, 'Restaura la tabla si falla la auditoría del factor');
    $model->failFactorAudit = false;
    unset($db->t['factor']);
    verify($controller->updateOvertimeFactor()->code === 404 && !$db->inTransaction(), 'Parámetro ausente');
    $controller->request = ['auth_user' => $authorized];
    $_POST = ['tecnicoid' => 3, 'idperiodo' => 1, 'salario_neto' => '2400.00'];
    verify($controller->store()->code === 201 && $model->find(3)['tarifa_hora'] === '50.0000', 'Alta por controlador');
    $_POST = ['idperiodo' => 2, 'salario_neto' => '7777.77'];
    verify($controller->update(3)->success && $model->find(3)['tarifa_hora'] === '81.0184', 'Cambio por controlador');
    $_POST = ['idperiodo' => 2, 'salario_neto' => 7777.77];
    verify($controller->update(3)->code === 422, 'Rechaza float');
    $_POST = ['horas' => '100.00'];
    verify($controller->preview(2)->data['tecnicos_afectados'] === 1 && $controller->updatePeriod(2)->success, 'Vista previa y aplicación por controlador');
    $_POST = ['activo' => false];
    verify($controller->status(3)->success && $model->find(3)['estado'] === 1, 'Baja por controlador');
    $_POST = [];
    verify(!str_contains(json_encode($db->t['audit']), '11000'), 'Auditoría sin importes');
    echo "OK: tarifas, $checks comprobaciones; sin BD.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
