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

passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --arranque-local', $exitCode);
if ($exitCode !== 0) {
    exit($exitCode);
}

// Reutiliza los modelos y la OT de la suite de integración para probar su respuesta real.
ob_start();
require __DIR__ . '/test_integracion.php';
ob_end_clean();
$checks = 0;
$root = dirname(__DIR__, 2);
const SRV_TARIFAS = 213;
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

class TarifaPolicy extends Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool {
        return $modulo === SRV_TARIFAS && ($user['tarifas'] ?? false);
    }
}
class TarifaFake extends Srv_tarifaModel
{
    public bool $failVersion = false;
    public function __construct(private IntegracionPDO $db) {
        $db->t['tarifas'] = [];
        $db->t['versiones'] = [];
        $db->t['audit'] = [];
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
        if ($this->failVersion) { return 0; }
        $id = count($this->db->t['versiones']) + 1;
        $this->db->t['versiones'][] = $row + ['idhistorial_tarifa' => $id, 'estado_tarifa' => $row['estado'], 'accion' => $action];
        return $id;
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
    $model = new TarifaFake(new IntegracionPDO());
    $db = $model->getConexion();
    $rates = new Srv_tarifasService($model, new TarifaPolicy());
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
    verify($rates->save(2, $input, $authorized, true)->code === 201, 'Alta segundo');
    verify($rates->save(4, $input, $authorized, true)->code === 422, 'No elegible');
    verify($rates->save(1, ['salario_neto' => '11000.00'] + $input, $authorized, false)->success, 'Cambio');
    verify(count($model->history(1)) === 2 && $model->history(1)[0]['salario_neto'] === '11000.00', 'Historial');
    verify($rates->preview(3, ['horas' => '200.00'], $authorized)->data['tecnicos_afectados'] === 2, 'Vista previa');
    verify($rates->updatePeriod(3, ['horas' => '200.00'], $authorized)->data['tecnicos_afectados'] === 2, 'Recálculo');
    verify($model->find(1)['tarifa_hora'] === '55.0000' && count($model->history(1)) === 3 && count($model->history(2)) === 2, 'Historial recálculo');
    $before = $db->t;
    $model->failVersion = true;
    verify($rates->updatePeriod(3, ['horas' => '100.00'], $authorized)->code === 500 && $db->t === $before && !$db->inTransaction(), 'Rollback de horas e historial');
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
    $controller->request = ['auth_user' => $authorized];
    (new ReflectionProperty(Controllers\Api\V1\Srv_tarifasController::class, 'service'))->setValue($controller, $rates);
    $_GET = [];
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
