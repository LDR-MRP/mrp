<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Prueba autónoma del SQL, contratos y alcance. Usa únicamente datos ficticios.
$root = dirname(__DIR__, 2);
foreach (['ServiceResponse', 'Requests', 'ApiResponser', 'Route'] as $file) {
    require_once "$root/Libraries/Core/$file.php";
}
require_once "$root/Enums/LogLevel.php";
const SRV_ORDENES = 201;
const SRV_ALMACEN = 214;

trait Loggable
{
    public array $logs = [];
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void
    {
        $this->logs[] = [$message, $level, $context];
    }
}

class Mysql
{
    private const PROVIDER_SCHEMA = [
        'prv_cat_proveedores' => ['id_proveedor', 'razon_social', 'nombre_comercial', 'rfc', 'origen',
            'estatus_onboarding', 'estatus_operativo', 'deleted_at'],
        'prv_rel_proveedores_plantas' => ['id_proveedor', 'id_planta'],
        'prv_det_contactos' => ['id_contacto', 'id_proveedor', 'nombre', 'email', 'telefono', 'deleted_at'],
        'prv_det_direcciones' => ['id_direccion', 'id_proveedor', 'tipo', 'calle', 'num_ext', 'num_int',
            'colonia', 'cp', 'municipio', 'ciudad', 'estado', 'es_principal', 'deleted_at'],
    ];

    public array $calls = [];
    public array $rows = [];
    public array|false $row = false;
    public ?Throwable $failure = null;

    public function select(string $sql, array $params = []): array|false
    {
        $this->record($sql, $params);
        return $this->row;
    }

    public function select_all(string $sql, array $params = []): array
    {
        $this->record($sql, $params);
        return $this->rows;
    }

    private function record(string $sql, array $params): void
    {
        if (!str_starts_with($sql, 'SELECT ') || substr_count($sql, '?') !== count($params)) {
            throw new LogicException('Consulta inválida o no parametrizada.');
        }
        $this->validateProviderColumns($sql);
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->calls[] = [$sql, $params];
    }

    private function validateProviderColumns(string $sql): void
    {
        // Todas las consultas de proveedores califican sus columnas con el alias de la tabla.
        $sql = preg_replace("/'(?:''|[^'])*'/", ' ', str_replace('`', '', $sql));
        preg_match_all('/\b(?:FROM|JOIN)\s+(\w+)\s+(?:AS\s+)?(\w+)\b/i', $sql, $tables, PREG_SET_ORDER);
        $aliases = [];
        foreach ($tables as [, $table, $alias]) {
            if (!str_starts_with($table, 'prv_')) {
                continue;
            }
            if (!isset(self::PROVIDER_SCHEMA[$table])) {
                throw new LogicException('Tabla de proveedores fuera de la lista blanca: ' . $table);
            }
            $aliases[$alias] = $table;
        }
        if (preg_match('/\bSELECT\s+(?:DISTINCT\s+)?\*/i', $sql)) {
            throw new LogicException('La consulta debe seleccionar columnas explícitas.');
        }
        preg_match_all('/\b(\w+)\s*\.\s*(\w+|\*)/i', $sql, $columns, PREG_SET_ORDER);
        foreach ($columns as [, $alias, $column]) {
            if (isset($aliases[$alias]) && !in_array($column, self::PROVIDER_SCHEMA[$aliases[$alias]], true)) {
                throw new LogicException('Columna de proveedores fuera de la lista blanca: ' . $aliases[$alias] . '.' . $column);
            }
        }

        // En estas consultas, una columna sin alias eludiría la comprobación por tabla.
        $remaining = preg_replace([
            '/\b(?:FROM|JOIN)\s+\w+\s+(?:AS\s+)?\w+\b/i',
            '/\b\w+\s*\.\s*(?:\w+|\*)/i',
            '/\bAS\s+\w+\b/i',
            '/\)\s+(?:usados|recientes)\b/i',
        ], ' ', $sql);
        preg_match_all('/\b[A-Za-z_][A-Za-z0-9_]*\b/', $remaining, $identifiers);
        $keywords = ['SELECT', 'FROM', 'JOIN', 'LEFT', 'ON', 'WHERE', 'AND', 'OR', 'EXISTS', 'IS', 'NULL', 'NOT',
            'CAST', 'MAX', 'LIKE', 'ESCAPE', 'ORDER', 'BY', 'GROUP', 'LIMIT', 'UNION', 'ALL', 'DESC', 'ASC', 'IN', 'DISTINCT',
            'CASE', 'WHEN', 'THEN', 'ELSE', 'END'];
        foreach ($identifiers[0] as $identifier) {
            if (!in_array(strtoupper($identifier), $keywords, true)) {
                throw new LogicException('Identificador sin calificar fuera de la lista blanca: ' . $identifier);
            }
        }
    }
}

class Srv_permisosService
{
    public function can(array $user, string $permission, ?int $module = null): bool
    {
        return $permission === 'r' && in_array($module, $user['modules'], true);
    }

    public function canView(array $user, array $order): bool
    {
        return $this->canViewPlant($user, $order['plantaid'])
            && (empty($user['own']) || $order['usuarioid'] === $user['id']);
    }

    public function canViewPlant(array $user, int $plant): bool
    {
        return !empty($user['total']) || $user['plantaid'] === $plant;
    }
}

class Srv_ordenModel
{
    public function get(int $id): array|false
    {
        return match ($id) {
            1 => ['plantaid' => 1, 'usuarioid' => 7],
            2 => ['plantaid' => 2, 'usuarioid' => 7],
            3 => ['plantaid' => 1, 'usuarioid' => 8],
            default => false,
        };
    }
}

class Srv_movimientoModel
{
    public function catalog(string $name, int $id, bool $lock = false): array|false
    {
        if ($name !== 'almacen' || $lock) {
            throw new LogicException('Consulta de almacén inesperada.');
        }
        return match ($id) {
            1 => ['plantaid' => 1, 'estado' => 2],
            2 => ['plantaid' => 2, 'estado' => 2],
            3 => ['plantaid' => 1, 'estado' => 0],
            default => false,
        };
    }
}

require_once "$root/Requests/Srv_ordenes/BaseOrdenRequest.php";
require_once "$root/Requests/Srv_ordenes/ProveedorBusquedaRequest.php";
require_once "$root/Models/Srv_proveedorMrpModel.php";
require_once "$root/Services/Srv_proveedorMrpService.php";
require_once "$root/Controllers/Api/V1/Srv_ordenesController.php";
require_once "$root/Controllers/Api/V1/Srv_movimientosController.php";

$checks = 0;
function check(bool $ok, string $message): void
{
    global $checks;
    $checks++;
    if (!$ok) { throw new RuntimeException($message); }
}

function eligibilitySql(string $sql): void
{
    foreach (["p.estatus_onboarding = 'Aprobado'", 'p.estatus_operativo = 1', 'p.deleted_at IS NULL',
        'EXISTS (SELECT 1 FROM prv_rel_proveedores_plantas rp', 'rp.id_proveedor = p.id_proveedor AND rp.id_planta = ?'] as $condition) {
        check(str_contains($sql, $condition), 'Falta condición de elegibilidad: ' . $condition);
    }
    check(!str_contains($sql, 'p.tipo'), 'No se restringe el tipo de proveedor.');
}

try {
    $model = new Srv_proveedorMrpModel();
    foreach ([
        'SELECT p.tipo FROM prv_cat_proveedores p',
        'SELECT rp.deleted_at FROM prv_rel_proveedores_plantas rp',
        'SELECT pc.es_principal FROM prv_det_contactos pc',
        'SELECT es_principal FROM prv_det_contactos pc',
        'SELECT pd.telefono FROM prv_det_direcciones pd',
        'SELECT p.* FROM prv_cat_proveedores p',
    ] as $invalidSql) {
        try {
            $model->select_all($invalidSql);
            check(false, 'La lista blanca admitió una columna ajena.');
        } catch (LogicException $e) {
            check(str_contains($e->getMessage(), 'fuera de la lista blanca'), 'La lista blanca detecta columnas ajenas.');
        }
    }
    $id = '18446744073709551615';
    $item = ['id' => $id, 'razon_social' => 'Proveedor ficticio', 'nombre_comercial' => 'Comercial ficticio',
        'rfc' => 'XEXX010101000', 'origen' => 'Extranjero'];
    $second = ['id' => '1000000001'] + $item;
    $model->rows = [$item, $second];
    check($model->search('  %_!  ', 2) === [$item, $second], 'Acepta IDs distintos con RFC genérico repetido.');
    [$sql, $params] = end($model->calls);
    eligibilitySql($sql);
    check($params === [2, '%!%!_!!%', '%!%!_!!%', '%!%!_!!%'], 'LIKE escapa comodines y liga planta.');
    foreach (['p.razon_social', 'p.nombre_comercial', 'p.rfc'] as $field) {
        check(str_contains($sql, "$field LIKE ? ESCAPE '!'"), 'Búsqueda por ' . $field);
    }
    check(str_contains($sql, 'CAST(p.id_proveedor AS CHAR) AS id'), 'ID serializado sin pérdida de precisión.');
    check(str_contains($sql, 'ORDER BY p.razon_social, p.id_proveedor LIMIT 20'), 'Orden y límite del listado.');
    check(!str_contains($sql, 'prv_det_contactos') && !str_contains($sql, 'prv_det_direcciones'), 'Listado sin datos de contacto o domicilio.');
    $count = count($model->calls);
    check($model->search('x', 1) === [] && count($model->calls) === $count, 'El modelo evita consultas con menos de dos caracteres.');

    check($model->frequent(2) === [$item, $second], 'Frecuentes conservan el formato del listado.');
    [$sql, $params] = end($model->calls);
    eligibilitySql($sql);
    check($params === [2, 2, 2], 'Fuentes de frecuentes y elegibilidad limitadas a la misma planta.');
    foreach (['srv_tra_actividades', 'srv_tra_alm_documentos', 'o.plantaid = ?', 'd.plantaid = ?', 'a.estado != 0',
        'UNION ALL', 'MAX(usados.fecha)', 'GROUP BY usados.idproveedor_mrp', 'd.iddocumento_revertido IS NULL',
        'recientes.idproveedor_mrp = p.id_proveedor', 'ORDER BY recientes.ultimo_uso DESC, p.id_proveedor DESC LIMIT 10'] as $fragment) {
        check(str_contains($sql, $fragment), 'Frecuentes: ' . $fragment);
    }

    $model->row = $item;
    check($model->findEligible($id, 1) === $item, 'Recupera identidad elegible por ID del maestro.');
    [$sql, $params] = end($model->calls);
    eligibilitySql($sql);
    check(str_contains($sql, 'p.id_proveedor = CAST(? AS UNSIGNED)') && $params === [1, $id], 'ID unsigned parametrizado.');
    $model->rows = [$item + ['elegible' => 1], $second + ['elegible' => 0]];
    check($model->identities([$id, $second['id'], $id], 2) === $model->rows, 'Identidades actuales incluyen inelegibles.');
    [$sql, $params] = end($model->calls);
    eligibilitySql($sql);
    check(str_contains($sql, 'CASE WHEN') && str_contains($sql, 'END AS elegible')
        && str_contains($sql, 'FROM prv_cat_proveedores p WHERE p.id_proveedor IN (CAST(? AS UNSIGNED), CAST(? AS UNSIGNED))')
        && $params === [2, $id, $second['id']], 'Identidad por ID sin filtrar al inelegible, con predicado compartido.');
    $count = count($model->calls);
    check($model->identities([], 1) === [] && count($model->calls) === $count, 'Sin seleccionados no consulta el maestro.');
    $model->rows = [$item, $second];
    foreach (['Pendiente onboarding', 'Inactivo', 'Baja', 'Sin planta'] as $reason) {
        $model->row = false;
        check($model->findEligible($id, 1) === false, 'Sin identidad elegible: ' . $reason);
    }
    $count = count($model->calls);
    foreach ([null, 0, -1, true, 1.1, '0', '12a', '18446744073709551616', '1e12', []] as $badId) {
        check(Srv_proveedorMrpModel::normalizeId($badId) === null, 'Rechaza identificador fuera de contrato.');
    }
    check($model->findEligible('12a', 1) === false && $model->detail('12a', 1) === false && count($model->calls) === $count, 'No convierte IDs malformados en SQL.');
    check(Srv_proveedorMrpModel::normalizeId($id) === $id && Srv_proveedorMrpModel::normalizeId(1000000001) === '1000000001', 'Normalización exacta de IDs.');

    $model->row = $item + ['id_contacto' => null, 'id_direccion' => null];
    check($model->detail($id, 2) === $item + ['contacto' => null, 'domicilio' => null], 'Sin contacto vigente ni dirección principal devuelve nulos.');
    [$sql, $params] = end($model->calls);
    eligibilitySql($sql);
    check($params === [2, $id], 'Detalle limitado a ID y planta.');
    foreach (['pc.deleted_at IS NULL', 'ORDER BY pc.id_contacto LIMIT 1',
        'pd.es_principal = 1', 'pd.deleted_at IS NULL', 'ORDER BY pd.id_direccion LIMIT 1'] as $fragment) {
        check(str_contains($sql, $fragment), 'Contacto vigente o domicilio principal vigente de menor ID: ' . $fragment);
    }
    check(!str_contains($sql, 'pc.es_principal'), 'El contacto no tiene indicador de principal.');
    $contact = ['nombre' => 'Contacto ficticio', 'telefono' => '0000000000', 'correo' => 'ficticio@example.invalid'];
    $address = ['tipo' => 'Fiscal', 'calle' => 'Ejemplo', 'num_ext' => '1', 'num_int' => null,
        'colonia' => 'Ejemplo', 'cp' => '00000', 'municipio' => 'Ejemplo', 'ciudad' => 'Ejemplo', 'estado' => 'Ejemplo'];
    $model->row = $item + ['id_contacto' => 1, 'id_direccion' => 1, 'contacto_nombre' => $contact['nombre'],
        'telefono' => $contact['telefono'], 'correo' => $contact['correo']] + $address;
    $detail = $item + ['contacto' => $contact, 'domicilio' => $address];
    check($model->detail($id, 2) === $detail, 'Detalle expone únicamente identidad, contacto y domicilio.');

    $service = new Srv_proveedorMrpService($model, new Srv_permisosService(), new Srv_ordenModel(), new Srv_movimientoModel());
    $orderUser = ['id' => 7, 'plantaid' => 1, 'modules' => [SRV_ORDENES], 'own' => true];
    $warehouseUser = ['id' => 7, 'plantaid' => 1, 'modules' => [SRV_ALMACEN]];
    check($service->forOrder(1, $orderUser, ['q' => '  ab '])->data === [$item, $second], 'Lectura con permiso exclusivo de OT.');
    check(end($model->calls)[1] === [1, '%ab%', '%ab%', '%ab%'], 'Búsqueda usa planta de la OT y normaliza texto.');
    check($service->forWarehouse(1, $warehouseUser, [])->data === [$item, $second], 'Lectura con permiso exclusivo de almacén.');
    check(end($model->calls)[1] === [1, 1, 1], 'Búsqueda vacía obtiene frecuentes de planta del almacén.');
    $maxQuery = str_repeat('á', 100);
    check($service->forOrder(1, $orderUser, ['q' => $maxQuery])->code === 200, 'Acepta 100 caracteres multibyte.');
    check(end($model->calls)[1] === [1, '%' . $maxQuery . '%', '%' . $maxQuery . '%', '%' . $maxQuery . '%'], 'Conserva el texto de 100 caracteres.');
    $count = count($model->calls);
    check($service->forOrder(1, $warehouseUser, [])->code === 403, 'Almacén no concede permiso de OT.');
    check($service->forWarehouse(1, $orderUser, [])->code === 403, 'OT no concede permiso de almacén.');
    check($service->forOrder(2, $orderUser, [])->code === 404, 'OT de otra planta.');
    check($service->forOrder(3, $orderUser, [], $id)->code === 404, 'Detalle de proveedor por OT ajena del mismo alcance propio.');
    check($service->forOrder(99, $orderUser, [])->code === 404, 'OT inexistente.');
    check($service->forWarehouse(2, $warehouseUser, [], $id)->code === 404, 'Almacén de otra planta.');
    check($service->forWarehouse(3, $warehouseUser, [])->code === 404, 'Almacén eliminado.');
    check($service->forWarehouse(99, $warehouseUser, [])->code === 404, 'Almacén inexistente.');
    check($service->forOrder('x', $orderUser, [])->code === 422, 'ID de OT no válido.');
    check($service->forOrder(1, $orderUser, ['q' => 'a'])->code === 422, 'Búsqueda de un carácter.');
    check($service->forWarehouse(1, $warehouseUser, ['q' => ['a']])->code === 422, 'Búsqueda no textual.');
    check($service->forOrder(1, $orderUser, ['q' => $maxQuery . 'á'])->code === 422, 'OT rechaza 101 caracteres.');
    check($service->forWarehouse(1, $warehouseUser, ['q' => $maxQuery . ' '])->code === 422, 'Almacén rechaza más de 100 caracteres incluso antes de recortar.');
    check($service->forWarehouse(1, $warehouseUser, [], '18446744073709551616')->code === 422, 'ID de proveedor fuera del rango.');
    check(count($model->calls) === $count, 'Rechazos ocurren antes de consultar proveedores.');

    check($service->forOrder(2, ['total' => true] + $orderUser, [], $id)->data === $detail, 'Alcance total, detalle OT.');
    check(end($model->calls)[1] === [2, $id], 'El alcance total sigue consultando la planta de la OT.');
    check($service->forWarehouse(2, ['total' => true] + $warehouseUser, [], $id)->data === $detail, 'Alcance total, detalle almacén.');
    check(end($model->calls)[1] === [2, $id], 'El alcance total sigue consultando la planta del almacén.');
    $model->row = false;
    check($service->forOrder(1, $orderUser, [], $id)->code === 404, 'Detalle inelegible no expone identidad.');
    $model->rows = [];
    check($service->forWarehouse(1, $warehouseUser, ['q' => 'zz'])->data === [], 'Búsqueda sin coincidencias.');
    $logCount = count($service->logs);
    $validation = $service->forOrder(1, $orderUser, ['q' => 'a']);
    check($validation->code === 422 && count($service->logs) === $logCount, 'Validación sin registro de error técnico.');
    foreach ([400, 404, 409] as $code) {
        $model->failure = new Exception('Error de negocio simulado', $code);
        $error = $service->forOrder(1, $orderUser, ['q' => 'dato ficticio']);
        check($error->code === $code && $error->message === $model->failure->getMessage(), "Negocio conserva código y mensaje $code.");
        check(end($service->logs)[1] === LogLevel::WARNING, "Negocio registra advertencia $code.");
    }
    foreach ([
        new PDOException('Mensaje interno simulado', 409),
        new Error('Mensaje interno simulado', 409),
        new Exception('Mensaje interno simulado', 410),
    ] as $failure) {
        $model->failure = $failure;
        $error = $service->forOrder(1, $orderUser, ['q' => 'dato ficticio']);
        check($error->code === 500 && $error->message === 'No se pudo completar la consulta de proveedores.', 'Fallo técnico con respuesta genérica.');
        $log = end($service->logs);
        check($log[1] === LogLevel::ERROR && $log[2]['excepcion'] === get_class($failure), 'Fallo técnico registrado con su clase.');
    }
    check(!str_contains(json_encode($service->logs), 'dato ficticio') && !str_contains(json_encode($service->logs), 'Mensaje interno'), 'Logs sin consulta ni datos de proveedor.');
    $model->failure = null;

    $orderController = new class extends Controllers\Api\V1\Srv_ordenesController {
        public function apiResponse(ServiceResponse $response) { return $response; }
    };
    $warehouseController = new class extends Controllers\Api\V1\Srv_movimientosController {
        public function apiResponse(ServiceResponse $response) { return $response; }
    };
    (new ReflectionProperty(Controllers\Api\V1\Srv_ordenesController::class, 'proveedorMrpService'))->setValue($orderController, $service);
    (new ReflectionProperty(Controllers\Api\V1\Srv_movimientosController::class, 'proveedorMrpService'))->setValue($warehouseController, $service);
    $orderController->request['auth_user'] = $orderUser;
    $warehouseController->request['auth_user'] = $warehouseUser;
    $_GET = [];
    check($orderController->providers('1')->code === 200 && $warehouseController->providers('1')->code === 200, 'API admite búsqueda vacía.');
    $_GET = ['q' => ['xx']];
    check($orderController->providers('1')->code === 422 && $warehouseController->providers('1')->code === 422, 'API valida búsqueda.');
    $_GET = ['q' => str_repeat('á', 101)];
    check($orderController->providers('1')->code === 422 && $warehouseController->providers('1')->code === 422, 'API limita la búsqueda a 100 caracteres.');
    $model->row = $item + ['id_contacto' => null, 'id_direccion' => null];
    check($orderController->providerDetail('1', $id)->data['id'] === $id
        && $warehouseController->providerDetail('1', $id)->data['id'] === $id, 'API conserva identificador unsigned completo.');

    require "$root/Routes/api.php";
    $routes = [
        'api/v1/service-orders/{id}/providers' => [Controllers\Api\V1\Srv_ordenesController::class, 'providers'],
        'api/v1/service-orders/{id}/providers/{providerId}' => [Controllers\Api\V1\Srv_ordenesController::class, 'providerDetail'],
        'api/v1/service-inventory/warehouses/{id}/providers' => [Controllers\Api\V1\Srv_movimientosController::class, 'providers'],
        'api/v1/service-inventory/warehouses/{id}/providers/{providerId}' => [Controllers\Api\V1\Srv_movimientosController::class, 'providerDetail'],
    ];
    foreach ($routes as $uri => $action) {
        $registered = array_values(array_filter(Libraries\Core\Route::$routes, static fn(array $route): bool => $route['uri'] === $uri));
        check(count($registered) === 1 && $registered[0]['method'] === 'GET'
            && $registered[0]['action'] === $action
            && $registered[0]['middlewares'] === [Middlewares\AuthMiddleware::class]
            && method_exists($action[0], $action[1]), 'Ruta de consulta registrada y protegida: ' . $uri);
    }

    $obsoleteRoutes = array_filter(Libraries\Core\Route::$routes,
        static fn(array $route): bool => str_starts_with($route['uri'], 'api/v1/service-catalogs/provider'));
    check($obsoleteRoutes === [], 'El catálogo de Servicios no registra rutas de proveedores.');

    echo "OK: proveedores MRP, $checks comprobaciones; sin BD.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
