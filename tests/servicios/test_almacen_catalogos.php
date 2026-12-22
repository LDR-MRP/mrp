<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
require_once "$root/Enums/AuditAction.php";
require_once "$root/Enums/LogLevel.php";
foreach (['Auditable', 'ServiceResponse', 'Requests', 'ApiResponser'] as $file) {
    require_once "$root/Libraries/Core/$file.php";
}
require_once "$root/Requests/Srv_ordenes/BaseOrdenRequest.php";
require_once "$root/Requests/Srv_catalogos/BaseCatalogoRequest.php";
require_once "$root/Requests/Srv_catalogos/EstadoRequest.php";
require_once "$root/Requests/Srv_inventario/BaseInventarioRequest.php";
foreach (['Almacen', 'Unidad', 'Insumo', 'Conversion', 'Nivel', 'CentroConsumo', 'Motivo', 'Parametro', 'Usuario'] as $file) {
    require_once "$root/Requests/Srv_inventario/{$file}Request.php";
}

const SRV_ALMACEN = 214;
class Mysql {}
trait Loggable
{
    protected function logMessage(string|Throwable $message, LogLevel $level = LogLevel::ERROR, array $context = []): void
    {
        $GLOBALS['inventoryLogs'][] = [$message, $level, $context];
    }
}
foreach (['COMPRAS_ADMINISTRADOR', 'COMPRAS_GERENTE', 'COMPRAS_COMPRADOR', 'COMPRAS_JEFE_DEPARTAMENTO',
    'COMPRAS_SOLICITANTE', 'RADMINISTRADOR', 'COMPRAS_DIRECTOR', 'COMPRAS_DIRECTOR_CORPORATIVO', 'COMPRAS_CONTADOR', 'COMPRAS_TESORERO'] as $index => $constant) {
    define($constant, $index + 1);
}
require_once "$root/Enums/RoleEnum.php";
require_once "$root/Services/Srv_permisosService.php";
class InventoryPolicy extends Srv_permisosService
{
    public function can(array $user, string $permission, ?int $module = null): bool
    {
        return $module === SRV_ALMACEN && in_array($permission, $user['permissions'], true);
    }
}

foreach (['Srv_inventarioCatalogoBase', 'Srv_almacen', 'Srv_insumo', 'Srv_almacenCatalogo'] as $file) {
    require_once "$root/Models/{$file}Model.php";
}
foreach (['Srv_inventarioCatalogoBase', 'Srv_almacenes', 'Srv_insumos', 'Srv_almacenCatalogos'] as $file) {
    require_once "$root/Services/{$file}Service.php";
}
require_once "$root/Controllers/Api/V1/Srv_inventarioController.php";

class InventoryControllerFake extends Controllers\Api\V1\Srv_inventarioController
{
    public function apiResponse(ServiceResponse $response) { return $response; }
}

class InventoryPDO extends PDO
{
    public array $rows = [];
    public array $audit = [];
    public array $movements = [];
    public array $users = [2 => 1, 3 => 0];
    public array $stock = [];
    public bool $failAudit = false;
    public bool $locked = false;
    public bool $available = true;
    public int $starts = 0;
    private ?array $snapshot = null;

    public function __construct() {}
    public function beginTransaction(): bool
    {
        $this->starts++;
        $this->snapshot = [$this->rows, $this->audit];
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; return true; }
    public function rollBack(): bool
    {
        [$this->rows, $this->audit] = $this->snapshot;
        $this->snapshot = null;
        return true;
    }
}

trait InventoryMemory
{
    public function __construct(private InventoryPDO $db) {}
    public function getConexion(): PDO { return $this->db; }
    public function lockCatalog(): bool { return $this->db->locked = $this->db->available; }
    public function unlockCatalog(): void
    {
        if ($this->db->inTransaction()) {
            throw new LogicException('Liberación antes de cerrar la transacción.');
        }
        $this->db->locked = false;
    }

    private function key(array $identity): string { return implode(':', $identity); }

    private function assertWrite(): void
    {
        if (!$this->db->locked || !$this->db->inTransaction()) {
            throw new LogicException('Escritura sin bloqueo y transacción.');
        }
    }

    public function rows(string $table, array $parent = []): array
    {
        return array_values(array_filter($this->db->rows[$table] ?? [], static function ($row) use ($parent) {
            return ($row['estado'] ?? 2) !== 0 && !array_diff_assoc($parent, $row);
        }));
    }

    public function find(string $table, array $identity, bool $lock = false): array|false
    {
        if ($lock) {
            $this->assertWrite();
        }
        $row = $this->db->rows[$table][$this->key($identity)] ?? false;
        return ($row['estado'] ?? 2) === 0 ? false : $row;
    }

    public function duplicate(string $table, array $data, int $except): bool
    {
        $this->assertWrite();
        [$keys, , $unique] = static::TABLES[$table];
        foreach ($this->db->rows[$table] ?? [] as $row) {
            if ((int)$row[$keys[0]] === $except) {
                continue;
            }
            $matches = true;
            foreach ($unique as $field) {
                $matches = $matches && strcasecmp((string)$row[$field], (string)$data[$field]) === 0;
            }
            if ($matches) {
                return true;
            }
        }
        return false;
    }

    public function create(string $table, array $identity, array $data, int $actor): array
    {
        $this->assertWrite();
        [$keys, $fields] = static::TABLES[$table];
        if (!$identity) {
            $identity = [$keys[0] => count($this->db->rows[$table] ?? []) + 1];
        }
        $this->db->rows[$table][$this->key($identity)] = $identity + array_intersect_key($data, array_flip($fields)) + ['estado' => 2];
        return $identity;
    }

    public function change(string $table, array $identity, array $data, int $actor): bool
    {
        $this->assertWrite();
        $this->db->rows[$table][$this->key($identity)] = array_replace($this->find($table, $identity), $data);
        return true;
    }

    public function audit(string $table, array $identity, AuditAction $action, int $actor): bool
    {
        $this->assertWrite();
        $this->db->audit[] = [$table, $identity, $action, $actor];
        return !$this->db->failAudit;
    }
}

class WarehouseFake extends Srv_almacenModel
{
    use InventoryMemory {
        rows as private memoryRows;
        find as private memoryFind;
    }
    public array $userQueries = [];
    public array $warehouseQueries = [];

    public function rows(string $table, array $parent = []): array
    {
        return $table === self::ALMACEN && !array_diff_key($parent, ['plantaid' => true])
            ? parent::rows($table, $parent) : $this->memoryRows($table, $parent);
    }

    public function find(string $table, array $identity, bool $lock = false): array|false
    {
        return $table === self::ALMACEN && !$lock
            ? parent::find($table, $identity, $lock) : $this->memoryFind($table, $identity, $lock);
    }

    public function select_all(string $query, array $params = []): array
    {
        if (str_contains($query, 'FROM srv_cat_almacenes a')) {
            $this->warehouseQueries[] = [$query, $params];
            return array_map(static fn(array $row): array => $row + ['responsable' => 'Usuario Prueba'], $this->memoryRows(self::ALMACEN, $params ? ['plantaid' => $params[0]] : []));
        }
        $this->userQueries[] = [$query, $params];
        return [['id' => '2', 'nombre' => 'Usuario Prueba']];
    }

    public function select(string $query, array $params = []): array|false
    {
        $this->warehouseQueries[] = [$query, $params];
        $row = $this->memoryFind(self::ALMACEN, ['idalmacen' => $params[0]]);
        return $row ? $row + ['responsable' => 'Usuario Prueba'] : false;
    }
    public function activeSupply(int $id): bool
    {
        return ($this->db->rows[Srv_insumoModel::INSUMO][$id]['estado'] ?? 0) === 2;
    }
    public function activeResponsible(int $id): bool { return ($this->db->users[$id] ?? 0) === 1; }
    public function hasStock(int $id): bool
    {
        foreach ($this->db->stock as $row) {
            if ($row['idalmacen'] === $id && $row['cantidad'] > 0) {
                return true;
            }
        }
        return false;
    }
}

class SupplyFake extends Srv_insumoModel
{
    use InventoryMemory;
    public function hasMovements(int $id): bool { return in_array($id, $this->db->movements, true); }
    public function hasConversionsOrLevels(int $id): bool
    {
        foreach ([self::CONVERSION, Srv_almacenModel::NIVEL] as $table) {
            foreach ($this->db->rows[$table] ?? [] as $row) {
                if ((int)$row['idinsumo'] === $id) {
                    return true;
                }
            }
        }
        return false;
    }
    public function hasStock(int $id): bool
    {
        foreach ($this->db->stock as $row) {
            if ($row['idinsumo'] === $id && $row['cantidad'] > 0) {
                return true;
            }
        }
        return false;
    }
    public function unitInUse(int $id): bool
    {
        foreach ($this->db->rows[self::INSUMO] ?? [] as $row) {
            if ((int)$row['idunidad'] === $id && $row['estado'] !== 0) {
                return true;
            }
        }
        foreach ($this->db->rows[self::CONVERSION] ?? [] as $row) {
            if ((int)$row['idunidad'] === $id && $row['estado'] === 2) {
                return true;
            }
        }
        return false;
    }
    public function conversionExists(int $supply, int $unit): bool
    {
        return isset($this->db->rows[self::CONVERSION]["$supply:$unit"]);
    }
}

class WarehouseCatalogFake extends Srv_almacenCatalogoModel
{
    use InventoryMemory;
}

$checks = 0;
function check(bool $ok, string $message): void
{
    global $checks;
    $checks++;
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

try {
    $db = new InventoryPDO();
    $warehouseModel = new WarehouseFake($db);
    $warehouses = new Srv_almacenesService($warehouseModel, new InventoryPolicy());
    $supplies = new Srv_insumosService(new SupplyFake($db), new InventoryPolicy());
    $catalogs = new Srv_almacenCatalogosService(new WarehouseCatalogFake($db), new InventoryPolicy());
    $user = ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => ['r', 'w', 'u', 'd']];
    $denied = ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => []];
    $read = ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => ['r']];
    $write = ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => ['w']];
    $update = ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => ['u']];
    $delete = ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => ['d']];
    $unit = Srv_insumoModel::UNIDAD;
    $supply = Srv_insumoModel::INSUMO;
    $center = Srv_almacenCatalogoModel::CENTRO;
    $reason = Srv_almacenCatalogoModel::MOTIVO;
    $parameter = Srv_almacenCatalogoModel::PARAMETRO;
    $key = Srv_almacenCatalogosService::VARIACION;
    $warehouse = ['plantaid' => 1, 'clave' => 'A', 'nombre' => 'Almacén', 'responsableid' => 2];
    $unitData = ['clave' => 'L', 'nombre' => 'Litro', 'decimales' => 4];
    $supplyData = ['clave' => 'I', 'descripcion' => 'Insumo', 'idunidad' => 1, 'variacion_pct' => null];
    $level = ['minimo' => '1.0000', 'punto_reorden' => '2.0000', 'maximo' => '3.0000'];
    $centerData = ['plantaid' => 1, 'clave' => 'C', 'nombre' => 'Centro'];
    $reasonData = ['clave' => 'otro', 'nombre' => 'Otro', 'aplica_a' => 'ajuste_positivo', 'requiere_texto' => true];
    $db->rows[$parameter][$key] = ['clave' => $key, 'valor' => '10.00'];

    check($warehouses->index($denied)->code === 403, 'Lectura denegada');
    check($warehouses->save(0, $warehouse, $read)->code === 403, 'Alta denegada');
    check($warehouses->save(0, $warehouse, $write)->code === 201, 'Alta de almacén con w');
    check($warehouses->index($read)->code === 200 && $warehouses->show(1, $read)->data['activo'], 'Consulta de almacenes');
    $warehouseModel->warehouseQueries = [];
    $list = $warehouses->index($read);
    $detail = $warehouses->show(1, $read);
    check($list->data[0]['responsableid'] === 2 && $list->data[0]['responsable'] === 'Usuario Prueba', 'Listado devuelve ID y nombre del responsable');
    check($detail->data['responsableid'] === 2 && $detail->data['responsable'] === 'Usuario Prueba', 'Detalle devuelve ID y nombre del responsable');
    foreach ($warehouseModel->warehouseQueries as [$query, $params]) {
        check(str_contains($query, "SELECT a.*, CONCAT(u.nombres, ' ', u.apellidos) AS responsable") && str_contains($query, 'LEFT JOIN usuarios u ON u.idusuario = a.responsableid'), 'Consulta enlaza responsable y proyecta solo su nombre');
        check(str_contains($query, 'a.estado != 0') && !str_contains($query, 'u.status'), 'Conserva almacenes vigentes y el nombre del responsable aun si fue inactivado');
    }
    check($warehouseModel->warehouseQueries[0][1] === [] && str_contains($warehouseModel->warehouseQueries[0][0], 'ORDER BY a.idalmacen'), 'Orden del listado de almacenes');
    check($warehouseModel->warehouseQueries[1][1] === [1] && str_contains($warehouseModel->warehouseQueries[1][0], 'a.idalmacen = ?') && str_contains($warehouseModel->warehouseQueries[1][0], 'LIMIT 1'), 'Detalle de almacén parametrizado');
    check($warehouses->show(999, $read)->code === 404, 'Almacén inexistente conserva 404');
    check($warehouses->save(1, $warehouse, $write)->code === 403, 'Edición denegada');
    check($warehouses->save(1, $warehouse, $update)->code === 200, 'Edición con u');
    check($warehouses->save(1, array_replace($warehouse, ['plantaid' => 2]), $update)->code === 422, 'Planta de almacén inmutable');
    foreach ([3, 99] as $responsible) {
        $invalidWarehouse = array_replace($warehouse, ['responsableid' => $responsible]);
        check($warehouses->save(0, $invalidWarehouse, $write)->code === 422, 'Alta sin responsable activo');
        check($warehouses->save(1, $invalidWarehouse, $update)->code === 422, 'Edición sin responsable activo');
    }
    check($warehouses->status(1, false, $update)->code === 403, 'Baja denegada');
    check($warehouses->save(0, $warehouse, $user)->code === 422, 'Clave duplicada');
    check($warehouses->save(0, array_replace($warehouse, ['plantaid' => 2]), $user)->code === 201, 'Misma clave en otra planta');
    check($warehouses->status(2, false, $delete)->data['estado'] === 1, 'Baja lógica');
    check($warehouses->status(2, true, $delete)->data['estado'] === 2, 'Reactivación');
    check($warehouses->show(99, $read)->code === 404, 'Almacén desconocido');

    foreach ([-1, 5, '1.5', true] as $decimals) {
        check($supplies->save($unit, 0, array_replace($unitData, ['decimales' => $decimals]), $user)->code === 422, 'Decimales inválidos');
    }
    check($supplies->save($unit, 0, $unitData, $user)->code === 201, 'Unidad base');
    check($supplies->save($unit, 0, array_replace($unitData, ['clave' => 'l']), $user)->code === 422, 'Unidad duplicada');
    check($supplies->save($unit, 0, ['clave' => 'ML', 'nombre' => 'Mililitro', 'decimales' => 0], $user)->code === 201, 'Unidad alterna');
    check($supplies->save($unit, 0, ['clave' => 'G', 'nombre' => 'Galón', 'decimales' => 2], $user)->code === 201, 'Tercera unidad');
    check($supplies->save($supply, 0, array_replace($supplyData, ['idunidad' => 99]), $user)->code === 422, 'Unidad inexistente');
    check($supplies->save($supply, 0, array_replace($supplyData, ['variacion_pct' => 0]), $user)->code === 422, 'Variación cero');
    check($supplies->save($supply, 0, $supplyData, $user)->code === 201, 'Alta insumo con porcentaje heredado');
    check($supplies->show(1, $read)->data['variacion_pct'] === null, 'Porcentaje heredado');
    check($supplies->save($supply, 0, $supplyData, $user)->code === 422, 'Insumo duplicado');
    check($supplies->status($unit, 1, false, $user)->code === 409, 'Unidad base en uso');
    foreach (['0', '-1', '0.0000001', '1000000000000', 'NaN'] as $factor) {
        check($supplies->saveConversion(1, 0, ['idunidad' => 2, 'factor' => $factor], $user, true)->code === 422, 'Factor inválido');
    }
    check($supplies->saveConversion(1, 0, ['idunidad' => 1, 'factor' => 1], $user, true)->code === 422, 'Alterna igual a la base');
    check($supplies->saveConversion(1, 0, ['idunidad' => 2, 'factor' => '0.001000'], $write, true)->code === 201, 'Alta conversión');
    check($supplies->saveConversion(1, 0, ['idunidad' => 2, 'factor' => 1], $user, true)->code === 422, 'Conversión duplicada');
    check($supplies->saveConversion(1, 2, ['factor' => '0.002'], $write, false)->code === 403, 'Edición de conversión denegada');
    check($supplies->saveConversion(1, 2, ['factor' => '0.002'], $update, false)->code === 200, 'Edición de conversión');
    check($supplies->conversions(1, $read)->data[0]['factor'] === '0.002', 'Consulta conversión');
    check($supplies->saveConversion(1, 2, ['factor' => 0.000001], $update, false)->code === 200, 'Factor JSON mínimo');
    $dependencyMessage = 'Elimina sus conversiones y niveles antes de cambiar la unidad base';
    $response = $supplies->save($supply, 1, array_replace($supplyData, ['idunidad' => 2]), $user);
    check($response->code === 409 && $response->message === $dependencyMessage, 'Base congelada por conversiones');
    check($supplies->status($unit, 2, false, $user)->code === 409, 'Unidad usada en conversión');
    check($supplies->conversionStatus(1, 2, false, $delete)->data['estado'] === 1, 'Baja conversión');
    check($supplies->status($unit, 2, false, $delete)->code === 200, 'Baja unidad sin conversiones activas');
    check($supplies->conversionStatus(1, 2, true, $delete)->code === 422, 'Reactivación con unidad inactiva');
    $response = $supplies->save($supply, 1, array_replace($supplyData, ['idunidad' => 3]), $user);
    check($response->code === 409 && $response->message === $dependencyMessage, 'Base congelada incluso con conversiones inactivas');
    $second = array_replace($supplyData, ['clave' => 'I2']);
    check($supplies->save($supply, 0, $second, $user)->code === 201, 'Insumo para prueba de niveles');
    $third = array_replace($supplyData, ['clave' => 'I3']);
    check($supplies->save($supply, 0, $third, $user)->code === 201, 'Insumo para prueba de movimientos');
    $db->movements[] = 3;
    check($supplies->save($supply, 3, array_replace($third, ['idunidad' => 3]), $user)->code === 409, 'Base congelada con movimientos');
    $fourth = array_replace($supplyData, ['clave' => 'I4']);
    check($supplies->save($supply, 0, $fourth, $user)->code === 201, 'Insumo sin dependencias');
    check($supplies->save($supply, 4, array_replace($fourth, ['idunidad' => 3]), $user)->code === 200, 'Cambio de base sin dependencias');
    check($supplies->save($supply, 1, array_replace($supplyData, ['variacion_pct' => '2.50']), $update)->code === 200, 'Edición permitida con movimientos');

    check($warehouses->saveLevel(1, 1, $level, $write)->code === 403, 'Nivel requiere u');
    check($warehouses->saveLevel(1, 1, $level, $update)->code === 200, 'Alta de nivel');
    check($warehouses->saveLevel(1, 1, array_replace($level, ['maximo' => null]), $update)->data['maximo'] === null, 'Máximo opcional');
    check(count($warehouses->levels(1, $read)->data) === 1, 'Nivel se actualiza sin duplicar');
    foreach ([['minimo' => 3], ['maximo' => 1], ['minimo' => -1], ['minimo' => '0.00001']] as $bad) {
        check($warehouses->saveLevel(1, 1, array_replace($level, $bad), $user)->code === 422, 'Nivel inválido');
    }
    check($warehouses->saveLevel(1, 99, $level, $user)->code === 422, 'Nivel sin insumo activo');
    check($warehouses->levels(99, $read)->code === 404, 'Niveles sin almacén');
    check($warehouses->saveLevel(1, 2, $level, $update)->code === 200, 'Nivel sin conversiones');
    $response = $supplies->save($supply, 2, array_replace($second, ['idunidad' => 3]), $user);
    check($response->code === 409 && $response->message === $dependencyMessage, 'Base congelada por niveles');

    $db->stock = [['idalmacen' => 2, 'idinsumo' => 1, 'cantidad' => '0.0001'], ['idalmacen' => 1, 'idinsumo' => 1, 'cantidad' => '0.0000']];
    check($warehouses->status(2, false, $delete)->code === 409, 'Almacén con saldo positivo');
    check($supplies->status($supply, 1, false, $delete)->code === 409, 'Insumo con saldo positivo en otro almacén');
    check($warehouses->status(1, false, $delete)->code === 200, 'Almacén con saldo cero');
    check($supplies->status($supply, 2, false, $delete)->code === 200, 'Insumo sin existencias');
    $db->stock[0]['cantidad'] = '0.0000';
    check($warehouses->status(2, false, $delete)->code === 200, 'Almacén tras agotar saldo');
    check($supplies->status($supply, 1, false, $delete)->code === 200, 'Insumo tras agotar saldo');

    check($catalogs->save($center, 0, $centerData, $user)->code === 201, 'Centro alta');
    check($catalogs->save($center, 0, $centerData, $user)->code === 422, 'Centro duplicado');
    check($catalogs->save($center, 0, array_replace($centerData, ['plantaid' => 2]), $user)->code === 201, 'Centro de otra planta');
    check($catalogs->save($center, 1, array_replace($centerData, ['nombre' => 'Otro centro']), $update)->code === 200, 'Centro edición');
    check($catalogs->save($center, 1, array_replace($centerData, ['plantaid' => 2]), $update)->code === 422, 'Planta del centro inmutable');
    check($catalogs->status($center, 1, false, $delete)->data['estado'] === 1, 'Centro baja lógica');
    check($catalogs->save($reason, 0, $reasonData, $user)->code === 201, 'Motivo alta');
    check($catalogs->index($reason, $read)->data[0]['requiere_texto'] === 1, 'Booleano persistible en MySQL');
    check($catalogs->save($reason, 0, $reasonData, $user)->code === 422, 'Motivo duplicado');
    check($catalogs->save($reason, 0, array_replace($reasonData, ['aplica_a' => 'ajuste_negativo']), $user)->code === 201, 'Motivo de otro movimiento');
    check($catalogs->save($reason, 0, array_replace($reasonData, ['aplica_a' => 'compra']), $user)->code === 422, 'Aplicación inválida');
    check($catalogs->save($reason, 1, $reasonData, $update)->code === 422, 'Motivo no editable');
    check($catalogs->status($reason, 1, false, $delete)->data['estado'] === 1, 'Motivo baja');
    check($catalogs->status($reason, 1, true, $delete)->data['estado'] === 2, 'Motivo reactivado');

    check($catalogs->index($parameter, $read)->data[0]['valor'] === '10.00', 'Lectura parámetro');
    check($catalogs->updateParameter($key, ['valor' => 0], $update)->code === 422, 'Parámetro positivo');
    check($catalogs->updateParameter('OTRO', ['valor' => 3], $user)->code === 404, 'Parámetro desconocido');
    check($catalogs->updateParameter($key, ['clave' => 'OTRO', 'valor' => 3], $user)->code === 422, 'Clave inmutable');
    check($catalogs->updateParameter($key, ['valor' => '12.50'], $update)->data['valor'] === '12.50', 'Actualiza parámetro');
    $before = [$db->rows, $db->audit];
    $db->failAudit = true;
    $GLOBALS['inventoryLogs'] = [];
    check($catalogs->updateParameter($key, ['valor' => '15'], $user)->code === 500, 'Auditoría fallida');
    check(count($GLOBALS['inventoryLogs']) === 1, 'Error 500 registrado');
    [$message, $logLevel, $context] = $GLOBALS['inventoryLogs'][0];
    check($logLevel === LogLevel::ERROR && $message === 'Catálogos de almacén Srv_almacenCatalogosService updateParameter, ID 0, código 500.'
        && array_keys($context) === ['excepcion', 'archivo', 'linea'] && $context['excepcion'] === RuntimeException::class
        && basename($context['archivo']) === 'Srv_inventarioCatalogoBaseService.php' && is_int($context['linea']) && $context['linea'] > 0,
        'Log ERROR con clase, archivo y línea, sin mensaje de excepción ni payload');
    check($before === [$db->rows, $db->audit], 'Rollback revierte valor y auditoría');
    check(!$db->locked && !$db->inTransaction(), 'Liberación tras rollback');
    $db->failAudit = false;
    $db->available = false;
    check($warehouses->save(0, $warehouse, $user)->code === 409, 'Bloqueo ocupado');
    check(!$db->inTransaction(), 'Bloqueo fallido no inicia transacción');
    $db->available = true;

    $controller = new InventoryControllerFake();
    foreach (['warehousesService' => $warehouses, 'suppliesService' => $supplies, 'catalogsService' => $catalogs, 'policy' => new InventoryPolicy()] as $property => $service) {
        (new ReflectionProperty(Controllers\Api\V1\Srv_inventarioController::class, $property))->setValue($controller, $service);
    }
    $actions = [
        'r' => ['users' => [], 'warehouses' => [], 'showWarehouse' => [1], 'levels' => [1], 'units' => [], 'supplies' => [], 'showSupply' => [1], 'conversions' => [1], 'consumptionCenters' => [], 'reasons' => [], 'parameters' => []],
        'w' => ['storeWarehouse' => [], 'storeUnit' => [], 'storeSupply' => [], 'storeConversion' => [1], 'storeConsumptionCenter' => [], 'storeReason' => []],
        'u' => ['updateWarehouse' => [1], 'updateLevel' => [1, 1], 'updateUnit' => [1], 'updateSupply' => [1], 'updateConversion' => [1, 2], 'updateConsumptionCenter' => [1], 'updateParameter' => [$key]],
        'd' => ['warehouseStatus' => [1], 'unitStatus' => [1], 'supplyStatus' => [1], 'conversionStatus' => [1, 2], 'consumptionCenterStatus' => [1], 'reasonStatus' => [1]],
    ];
    foreach ($actions as $permission => $methods) {
        $controller->request = ['auth_user' => ['id' => 7, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => array_values(array_diff($user['permissions'], [$permission]))]];
        foreach ($methods as $method => $arguments) {
            check($controller->$method(...$arguments)->code === 403, "Permiso $permission requerido en $method");
        }
    }
    $controller->request = ['auth_user' => $read];
    foreach ([[], ['q' => ' A '], ['q' => ['Ana']], ['q' => '  ']] as $query) {
        $_GET = $query;
        check($controller->users()->code === 422, 'Búsqueda de usuario requiere dos caracteres de texto');
    }
    check($warehouseModel->userQueries === [], 'Permiso y validación antes de consultar usuarios');
    $_GET = ['q' => '  Pr%_  '];
    $response = $controller->users();
    check($response->code === 200 && $response->data === [['id' => 2, 'nombre' => 'Usuario Prueba']], 'Selector devuelve exclusivamente ID y nombre con permiso de almacén r');
    [$query, $params] = $warehouseModel->userQueries[0];
    check(str_contains($query, "SELECT idusuario AS id, CONCAT(nombres, ' ', apellidos) AS nombre") && str_contains($query, 'WHERE status = 1'), 'Proyección mínima y usuarios activos');
    check(str_contains($query, "LIKE ? ESCAPE '!'") && str_contains($query, 'ORDER BY nombre, idusuario LIMIT 20') && $params === ['%Pr!%!_%'], 'Búsqueda literal parametrizada, orden estable y máximo 20');
    $_GET = [];
    $response = $controller->warehouses();
    check($response->code === 200 && $response->data[0]['responsable'] === 'Usuario Prueba', 'API listado con nombre y permiso r');
    check($controller->showWarehouse('1')->data['responsable'] === 'Usuario Prueba', 'API detalle con nombre del responsable');
    check($controller->showWarehouse('abc')->code === 422, 'API ID inválido');
    $controller->request = ['auth_user' => $update];
    $_POST = $warehouse;
    check($controller->updateWarehouse('0')->code === 422, 'API PUT con ID cero no crea');
    $controller->request = ['auth_user' => $delete];
    $_POST = ['activo' => false];
    check($controller->reasonStatus('1')->data['estado'] === 1, 'API baja de motivo');
    $_POST = ['activo' => true];
    check($controller->reasonStatus('1')->data['estado'] === 2, 'API reactivación de motivo');
    $_POST = [];

    require_once "$root/Libraries/Core/Route.php";
    require "$root/Routes/api.php";
    $routes = array_values(array_filter(Libraries\Core\Route::$routes, static fn($route) => str_starts_with($route['uri'], 'api/v1/service-inventory/')
        && $route['action'][0] === Controllers\Api\V1\Srv_inventarioController::class));
    check(count($routes) === 30, 'API registra 30 endpoints');
    check(count(array_filter($routes, static fn($route) => $route['uri'] === 'api/v1/service-inventory/users' && $route['action'][1] === 'users')) === 1, 'Ruta del selector de usuarios');
    $methodsByPermission = ['r' => 'GET', 'w' => 'POST', 'u' => 'PUT', 'd' => 'POST'];
    $registered = [];
    foreach ($routes as $route) {
        [$class, $method] = $route['action'];
        $registered[$method] = $route['method'];
        check($class === Controllers\Api\V1\Srv_inventarioController::class && is_callable([$controller, $method]), 'Ruta enlazada al controlador');
        check($route['middlewares'] === [Middlewares\AuthMiddleware::class], 'Ruta protegida');
        if (str_ends_with($route['uri'], '/status')) {
            check($route['method'] === 'POST' && isset($actions['d'][$method]), 'Status usa POST y permiso d');
        }
    }
    foreach ($actions as $permission => $methods) {
        foreach ($methods as $method => $arguments) {
            check(($registered[$method] ?? null) === $methodsByPermission[$permission], "Verbo HTTP de $method");
        }
    }

    $plantX = array_replace($user, ['rolid' => COMPRAS_JEFE_DEPARTAMENTO]);
    $plantY = array_replace($plantX, ['plantaid' => 2]);
    $own = array_replace($plantX, ['rolid' => COMPRAS_SOLICITANTE]);
    $warehouseModel->warehouseQueries = [];
    check(array_column($warehouses->index($plantX)->data, 'plantaid') === [1], 'Selector de almacenes limitado a planta X');
    check(array_column($warehouses->index($plantY)->data, 'plantaid') === [2], 'Selector de almacenes limitado a planta Y');
    check(array_column($warehouses->index($own)->data, 'plantaid') === [1], 'Alcance propio usa planta X');
    check(count($warehouses->index($user)->data) === 2, 'Alcance total lista ambos almacenes');
    check(str_contains($warehouseModel->warehouseQueries[0][0], 'a.plantaid = ?') && $warehouseModel->warehouseQueries[0][1] === [1], 'Almacenes filtrados en SQL parametrizado');
    check($warehouses->show(2, $plantX)->code === 404 && $warehouses->levels(2, $plantX)->code === 404, 'Detalle y niveles de almacén ajeno ocultos');
    check($warehouses->show(2, $user)->code === 200 && $warehouses->levels(2, $user)->code === 200, 'Alcance total permite consultar almacén y niveles de Y');
    check(array_column($catalogs->index($center, $plantX)->data, 'plantaid') === [1]
        && array_column($catalogs->index($center, $plantY)->data, 'plantaid') === [2]
        && count($catalogs->index($center, $user)->data) === 2, 'Centros por planta y alcance total');
    $warehouseY = array_replace($warehouse, ['plantaid' => 2]);
    $centerY = array_replace($centerData, ['plantaid' => 2]);
    $snapshot = [$db->rows, $db->audit, $db->starts];
    $GLOBALS['inventoryLogs'] = [];
    foreach ([
        $warehouses->save(0, $warehouseY, $plantX),
        $warehouses->save(2, $warehouseY, $plantX),
        $warehouses->status(2, false, $plantX),
        $warehouses->saveLevel(2, 1, $level, $plantX),
        $catalogs->save($center, 0, $centerY, $plantX),
        $catalogs->save($center, 2, $centerY, $plantX),
        $catalogs->status($center, 2, false, $plantX),
    ] as $forbidden) {
        check($forbidden->code === 403 && $forbidden->data === null, 'Catálogo ajeno 403 sin datos');
    }
    check($snapshot === [$db->rows, $db->audit, $db->starts] && !$db->locked, 'Catálogos fuera de alcance no toman lock ni abren transacción');
    check(count($GLOBALS['inventoryLogs']) === 7 && $GLOBALS['inventoryLogs'][1] === ['Catálogos de almacén Srv_almacenesService save, ID 2, código 403.', LogLevel::WARNING, []], 'WARNING de catálogo sin payload');
    check($warehouses->save(2, $warehouseY, $plantY)->code === 200 && $catalogs->save($center, 2, $centerY, $user)->code === 200, 'Escrituras permitidas por planta y alcance total');
    check($supplies->index($supply, $plantX)->data === $supplies->index($supply, $plantY)->data
        && $supplies->index($unit, $plantX)->data === $supplies->index($unit, $plantY)->data
        && $supplies->conversions(1, $plantX)->data === $supplies->conversions(1, $plantY)->data
        && $catalogs->index($reason, $plantX)->data === $catalogs->index($reason, $plantY)->data
        && $catalogs->index($parameter, $plantX)->data === $catalogs->index($parameter, $plantY)->data, 'Catálogos globales conservan alcance');
    $GLOBALS['inventoryLogs'] = [];
    check($warehouses->save(0, $warehouse, $plantX)->code === 422 && $GLOBALS['inventoryLogs'] === [], 'Validación 422 no registra log');

    echo "OK: almacén catálogos, $checks comprobaciones; sin BD.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
