<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
foreach (['AuditAction', 'LogLevel', 'Srv_estatusEnum'] as $file) {
    require_once "$root/Enums/$file.php";
}
foreach (['Auditable', 'ServiceResponse', 'Requests', 'ApiResponser'] as $file) {
    require_once "$root/Libraries/Core/$file.php";
}
foreach (['Srv_ordenes/BaseOrdenRequest', 'Srv_catalogos/BaseCatalogoRequest', 'Srv_inventario/BaseInventarioRequest', 'Srv_inventario/ReversoRequest', 'Srv_inventario/MovimientoRequest', 'Srv_inventario/ConsultaMovimientoRequest'] as $file) {
    require_once "$root/Requests/$file.php";
}

use Requests\Srv_inventario\MovimientoRequest;
use Requests\Srv_inventario\ReversoRequest;
use Requests\Srv_inventario\ConsultaMovimientoRequest;

const SRV_ALMACEN = 214;
const PROVIDER_MRP_ID = '18446744073709551615';
class Mysql {}
trait Loggable
{
    protected function logMessage(string|Throwable $message, LogLevel $level = LogLevel::ERROR, array $context = []): void { $GLOBALS['movementLogs'][] = [$message, $level, $context]; }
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
require_once "$root/Models/Srv_movimientoModel.php";
require_once "$root/Models/Srv_proveedorMrpModel.php";
require_once "$root/Services/Srv_movimientosService.php";
require_once "$root/Services/Srv_proveedorMrpService.php";
require_once "$root/Controllers/Api/V1/Srv_movimientosController.php";

class MovementControllerFake extends Controllers\Api\V1\Srv_movimientosController
{
    public function apiResponse(ServiceResponse $response) { return $response; }
}

class MovementPDO extends PDO
{
    public array $stock = [];
    public array $documents = [];
    public array $lines = [];
    public array $counters = [];
    public array $audit = [];
    public array $events = [];
    public int $starts = 0;
    public int $rollbacks = 0;
    public ?Closure $beforeOrderLock = null;
    private ?array $snapshot = null;

    public function __construct() {}
    public function beginTransaction(): bool
    {
        $this->starts++;
        $this->events = [];
        $this->snapshot = [$this->stock, $this->documents, $this->lines, $this->counters, $this->audit];
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; return true; }
    public function rollBack(): bool
    {
        $this->rollbacks++;
        [$this->stock, $this->documents, $this->lines, $this->counters, $this->audit] = $this->snapshot;
        $this->snapshot = null;
        return true;
    }

    /** Emula una transacción ganadora que confirma mientras esta solicitud espera la fila de OT. */
    public function waitForOrder(): void
    {
        if ($this->beforeOrderLock === null) return;
        $winner = $this->beforeOrderLock;
        $this->beforeOrderLock = null;
        $events = $this->events;
        $this->snapshot = null;
        $winner();
        $this->snapshot = [$this->stock, $this->documents, $this->lines, $this->counters, $this->audit];
        $this->events = $events;
    }
}

class MovementMemory extends Srv_movimientoModel
{
    public bool $failAudit = false;
    public bool $missUuidOnce = false;
    public bool $trackCatalogs = false;
    public array $stockRows = [];
    public array $receivedFilters = [];
    public array $orders = [];
    public array $estimated = [];
    public ?string $globalVariation = '10.00';
    public function supplyBalance(int $order): array
    {
        if ($this->db->inTransaction() && ($this->db->events[0] ?? '') !== "ot:$order") {
            throw new LogicException('Pendiente consultado sin bloqueo previo de la OT.');
        }
        $rows = [];
        $add = function (int $id, string $estimated, string $out, string $returned) use (&$rows): void {
            $supply = $this->catalogs['insumo'][$id];
            $rows[$id] ??= ['idinsumo' => $id, 'clave' => "I$id", 'descripcion' => "Insumo $id", 'idunidad' => $supply['idunidad'],
                'unidad' => 'L', 'decimales_unidad' => 4, 'variacion_pct' => $supply['variacion_pct'], 'cantidad_estimada' => '0.0000', 'cantidad_entregada' => '0.0000', 'cantidad_devuelta' => '0.0000'];
            foreach (['cantidad_estimada' => $estimated, 'cantidad_entregada' => $out, 'cantidad_devuelta' => $returned] as $key => $value) {
                $rows[$id][$key] = bcadd($rows[$id][$key], $value, 4);
            }
        };
        foreach ($this->estimated[$order] ?? [] as $material) {
            if (($material['estado'] ?? 2) !== 0 && (($material['origen'] ?? 'original') === 'original' || ($material['estatus_autorizacion'] ?? null) === 'autorizada')) {
                $add($material['idinsumo'], $material['cantidad_estimada'], '0', '0');
            }
        }
        foreach ($this->orderOutputs($order) as $row) $add($row['idinsumo'], '0', $row['cantidad_salida'], $row['cantidad_devuelta']);
        ksort($rows);
        return array_values($rows);
    }
    public function pendingSupplyOrders(array $filters): array
    {
        $statuses = match ($filters['modo']) {
            'surtir' => ['autorizada', 'en_proceso'], 'adicional' => ['adicional_por_autorizar'],
            'devolver' => ['autorizada', 'en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'cancelada'],
        };
        $rows = [];
        foreach ($this->orders as $id => $order) {
            $order += ['idorden' => $id, 'folio' => "OT-$id"];
            if ($order['materiales_historicos'] || !in_array($order['estatus'], $statuses, true)
                || array_diff_assoc($filters['plant_scope'], $order) || array_diff_assoc($filters['order_scope'], $order)
                || (isset($filters['plantaid']) && (int)$filters['plantaid'] !== $order['plantaid'])
                || (isset($filters['folio']) && $filters['folio'] !== $order['folio'])) continue;
            foreach ($this->supplyBalance($id) as $item) {
                $net = bcsub($item['cantidad_entregada'], $item['cantidad_devuelta'], 4);
                if ($filters['modo'] === 'devolver' ? bccomp($net, '0', 4) > 0 : bccomp($item['cantidad_estimada'], $net, 4) > 0) {
                    $rows[] = $order;
                    break;
                }
            }
        }
        usort($rows, static fn($a, $b) => $b['idorden'] <=> $a['idorden']);
        return $this->memoryPage($rows, 'idorden', count($rows), $filters);
    }
    public array $catalogs = [
        'almacen' => [1 => ['plantaid' => 1], 2 => ['plantaid' => 1], 3 => ['plantaid' => 2], 4 => ['plantaid' => 1, 'estado' => 1]],
        'insumo' => [1 => ['idunidad' => 1, 'variacion_pct' => null], 2 => ['idunidad' => 2, 'variacion_pct' => '20.00'], 3 => ['idunidad' => 1, 'estado' => 1]],
        'unidad' => [1 => ['decimales' => 4], 2 => ['decimales' => 0], 3 => ['decimales' => 4], 4 => ['decimales' => 4, 'estado' => 1]],
        'centro' => [1 => ['plantaid' => 1], 2 => ['plantaid' => 2]],
        'motivo' => [1 => ['aplica_a' => 'ajuste_positivo', 'requiere_texto' => 1], 2 => ['aplica_a' => 'ajuste_negativo', 'requiere_texto' => 0], 3 => ['aplica_a' => 'devolucion_proveedor', 'requiere_texto' => 0]],
    ];

    public function __construct(private MovementPDO $db) {}
    public function getConexion(): PDO { return $this->db; }
    private function writeEvent(string $event): void
    {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Escritura fuera de transacción.');
        }
        $this->db->events[] = $event;
    }
    public function catalog(string $name, int $id, bool $lock = false): array|false
    {
        if ($lock && ($this->trackCatalogs || str_starts_with($this->db->events[0] ?? '', 'ot:'))) {
            $this->writeEvent("catalog:$name:$id");
        }
        $row = $this->catalogs[$name][$id] ?? false;
        return !$row ? false : $row + ['estado' => 2];
    }
    public function activeReceiver(int $id): bool
    {
        if (str_starts_with($this->db->events[0] ?? '', 'ot:')) {
            $this->writeEvent("catalog:tecnico:$id");
        }
        return $id === 2;
    }
    public function order(int $id, bool $lock = false): array|false
    {
        return $lock ? $this->lockOrder($id) : ($this->orders[$id] ?? false);
    }
    public function lockOrder(int $id): array|false
    {
        $this->db->waitForOrder();
        $this->writeEvent("ot:$id");
        return $this->orders[$id] ?? false;
    }
    public function returnOrigin(int $line, int $order, int $warehouse, int $supply): array|false
    {
        $this->writeEvent("saldo:$line");
        if ($this->db->events[0] !== "ot:$order") {
            throw new LogicException('Consulta de saldo sin bloqueo previo de la OT.');
        }
        $origin = $this->db->lines[$line] ?? false;
        if (!$origin || $origin['tipo'] !== 'salida_ot' || $origin['idalmacen'] !== $warehouse
            || $origin['idinsumo'] !== $supply || (int)($this->db->documents[$origin['iddocumento']]['idorden'] ?? 0) !== $order
            || $this->db->documents[$origin['iddocumento']]['tipo'] !== 'salida_ot') {
            return false;
        }
        $quantity = '0.0000';
        $amount = '0.00';
        foreach ($this->db->lines as $returned) {
            if ($returned['tipo'] === 'devolucion_ot' && (int)($returned['idlinea_origen'] ?? 0) === $line) {
                $quantity = bcadd($quantity, $returned['cantidad_base'], 4);
                $amount = bcadd($amount, $returned['importe'], 2);
            }
        }
        return $origin + ['cantidad_devuelta' => $quantity, 'importe_devuelto' => $amount];
    }
    public function orderOutputs(int $order): array
    {
        if (!isset($this->orders[$order]) || $this->orders[$order]['materiales_historicos']) {
            return [];
        }
        $items = [];
        foreach (array_reverse($this->db->lines) as $line) {
            $document = $this->db->documents[$line['iddocumento']];
            if ($line['tipo'] !== 'salida_ot' || $document['tipo'] !== 'salida_ot' || $document['idorden'] !== $order) {
                continue;
            }
            $returned = '0.0000';
            foreach ($this->db->lines as $entry) {
                if ($entry['tipo'] === 'devolucion_ot' && $entry['idlinea_origen'] === $line['idlinea']) {
                    $returned = bcadd($returned, $entry['cantidad_base'], 4);
                }
            }
            $items[] = $line + ['cantidad_salida' => bcsub('0', $line['cantidad_base'], 4), 'cantidad_devuelta' => $returned];
        }
        return $items;
    }
    public function conversion(int $supply, int $unit): array|false
    {
        return $unit === 3 ? ['factor' => '3.785411', 'estado' => 2] : false;
    }
    public function variationThreshold(?string $fallback = null, bool $lock = true): string { return $this->globalVariation ?? $fallback ?? throw new RuntimeException('Falta parámetro'); }
    public function byUuid(string $uuid): array|false
    {
        if ($this->missUuidOnce) {
            $this->missUuidOnce = false;
            return false;
        }
        foreach ($this->db->documents as $doc) {
            if ($doc['operacion_uuid'] === $uuid) { return $this->document($doc['iddocumento']); }
        }
        return false;
    }
    public function document(int $id): array|false
    {
        $doc = $this->db->documents[$id] ?? false;
        if (!$doc) { return false; }
        $reversals = array_column(array_filter($this->db->documents, static fn($row) => ($row['iddocumento_revertido'] ?? null) === $id), 'iddocumento');
        return $doc + ['registrado_por' => 'Usuario de prueba', 'iddocumento_reverso' => $reversals[0] ?? null];
    }
    public function lines(int $id): array
    {
        return array_values(array_filter($this->db->lines, static fn($line) => $line['iddocumento'] === $id));
    }
    public function listDocuments(array $filters): array
    {
        $this->receivedFilters = $filters;
        $rows = array_values(array_filter($this->db->documents, fn($row) => $this->visibleDocument($row, $filters)));
        usort($rows, static fn($a, $b) => [$b['created_at'], $b['iddocumento']] <=> [$a['created_at'], $a['iddocumento']]);
        $total = count($rows);
        if (isset($filters['cursor'])) {
            $rows = array_values(array_filter($rows, static fn($row) => [$row['created_at'], $row['iddocumento']] < [$filters['cursor_fecha'], (int)$filters['cursor']]));
        }
        return $this->memoryPage($rows, 'iddocumento', $total, $filters);
    }
    public function stock(int $warehouse): array { return $this->stockRows; }
    public function kardex(int $warehouse, int $supply, array $filters): array
    {
        $rows = array_values(array_filter($this->db->lines, fn($line) => $line['idalmacen'] === $warehouse && $line['idinsumo'] === $supply && $this->visibleDocument($this->db->documents[$line['iddocumento']], $filters)));
        $total = count($rows);
        if (isset($filters['cursor'])) {
            $rows = array_values(array_filter($rows, static fn($line) => $line['idlinea'] < (int)$filters['cursor']));
        }
        return $this->memoryPage(array_reverse($rows), 'idlinea', $total, $filters);
    }
    private function visibleDocument(array $document, array $filters): bool
    {
        if (isset($filters['plant_scope']['plantaid']) && $document['plantaid'] !== $filters['plant_scope']['plantaid']) {
            return false;
        }
        if (!empty($document['idorden']) && isset($filters['order_scope'])) {
            $order = $this->orders[$document['idorden']] ?? false;
            return $order && !array_diff_assoc($filters['order_scope'], $order);
        }
        return true;
    }
    private function memoryPage(array $rows, string $key, int $total, array $filters): array
    {
        $limit = (int)$filters['limit'];
        $items = array_slice($rows, 0, $limit);
        $result = ['items' => $items, 'next_cursor' => count($rows) > $limit ? (int)end($items)[$key] : null];
        if ($filters['con_total'] ?? false) {
            $result['total'] = $total;
        }
        return $result;
    }
    public function nextFolio(int $plant, string $series, int $actor): int
    {
        $this->writeEvent('folio');
        $key = "$plant:$series";
        return $this->db->counters[$key] = ($this->db->counters[$key] ?? 0) + 1;
    }
    public function lockStock(int $warehouse, int $supply, int $actor): array
    {
        $key = "$warehouse:$supply";
        $this->writeEvent("lock:$key");
        return $this->db->stock[$key] ??= ['cantidad' => '0.0000', 'valor_total' => '0.00'];
    }
    public function hasLaterLines(int $warehouse, int $supply, int $after = 0): bool
    {
        foreach ($this->db->lines as $line) {
            if ($line['idalmacen'] === $warehouse && $line['idinsumo'] === $supply && $line['idlinea'] > $after) { return true; }
        }
        return false;
    }
    public function createDocument(array $row): int
    {
        $this->writeEvent('document');
        if ($this->byUuid($row['operacion_uuid'])) {
            $error = new PDOException('Clave única de operación.');
            $error->errorInfo = ['23000', 1062, 'Duplicate entry'];
            throw $error;
        }
        $id = count($this->db->documents) + 1;
        $row = array_intersect_key($row, array_flip(['plantaid', 'serie', 'consecutivo', 'folio', 'operacion_uuid', 'tipo', 'idalmacen', 'idalmacen_destino', 'idorden', 'idcentro', 'idtecnico', 'idproveedor_mrp', 'proveedor', 'referencia', 'idmotivo', 'motivo_texto', 'iddocumento_revertido', 'created_by']));
        $this->db->documents[$id] = ['iddocumento' => $id, 'created_at' => '2026-12-21 10:00:00'] + $row;
        return $id;
    }
    public function createLine(int $document, array $row): int
    {
        $this->writeEvent('line');
        $id = count($this->db->lines) + 1;
        $this->db->lines[$id] = ['idlinea' => $id, 'iddocumento' => $document] + $row;
        return $id;
    }
    public function updateStock(array $line, int $actor): bool
    {
        $this->writeEvent('stock');
        $this->db->stock[$line['idalmacen'] . ':' . $line['idinsumo']] = ['cantidad' => $line['existencia_resultante'], 'valor_total' => $line['valor_resultante']];
        return true;
    }
    public function audit(int $id, int $actor, string $folio): bool
    {
        $this->writeEvent('audit');
        $this->db->audit[] = [$id, $actor, $folio];
        return !$this->failAudit;
    }
}

class MovementProviderMemory extends Srv_proveedorMrpModel
{
    public bool $eligible = true;
    public array $plants = [1, 2];
    public string $name = 'Proveedor MRP ficticio';
    public array $calls = [];

    public function __construct(private MovementPDO $db) {}

    public function findEligible(string $id, int $plantId): array|false
    {
        if (!$this->db->inTransaction() || !in_array('folio', $this->db->events, true)) {
            throw new LogicException('Elegibilidad fuera de transacción o antes del folio.');
        }
        $this->db->events[] = "proveedor:$plantId";
        $this->calls[] = [$id, $plantId];
        return $this->eligible && $id === PROVIDER_MRP_ID && in_array($plantId, $this->plants, true)
            ? ['id' => $id, 'razon_social' => $this->name] : false;
    }
}

// Ejecuta los métodos SQL reales del modelo con un doble del resultado de Mysql.
class MovementSqlMemory extends Srv_movimientoModel
{
    public array $queries = [];
    public array $resultRows = [];

    public function __construct() {}
    public function insert(string $query, array $params)
    {
        $this->queries[] = [$query, $params];
        return '7';
    }
    public function update(string $query, array $params)
    {
        $this->queries[] = [$query, $params];
        return str_contains($query, 'ON DUPLICATE KEY UPDATE') ? 0 : 1;
    }
    public function select(string $query, array $params = [])
    {
        $this->queries[] = [$query, $params];
        if (str_contains($query, 'COUNT(*)')) {
            return ['total' => 9];
        }
        if (str_contains($query, 'srv_tra_alm_folios')) {
            return ['consecutivo' => 6];
        }
        return ['cantidad' => '2.0000', 'valor_total' => '3.50'];
    }
    public function select_all(string $query, array $params = [])
    {
        $this->queries[] = [$query, $params];
        return $this->resultRows;
    }
}

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
/** Condiciones de srv_tra_alm_documentos en srv_010, sobre filas persistidas por el doble. */
function checkReverseDocument(array $row, array $original): void
{
    $type = $row['tipo'];
    check($row['serie'] === 'R' && $type === $original['tipo']
        && $row['iddocumento_revertido'] === $original['iddocumento'], 'Reverso conserva tipo y vínculo original');
    check(!in_array($type, ['salida_ot', 'devolucion_ot'], true) || isset($row['idorden']),
        'CHECK chk_srv_alm_documentos_orden');
    check($type !== 'salida_centro_consumo' || isset($row['idcentro']),
        'CHECK chk_srv_alm_documentos_centro');
    check(($type === 'traspaso' && isset($row['idalmacen_destino']) && $row['idalmacen_destino'] !== $row['idalmacen'])
        || ($type !== 'traspaso' && !isset($row['idalmacen_destino'])), 'CHECK chk_srv_alm_documentos_destino');
    check(!in_array($type, ['ajuste_positivo', 'ajuste_negativo', 'devolucion_proveedor'], true) || isset($row['idmotivo']),
        'CHECK chk_srv_alm_documentos_motivo');
    $requiresProvider = in_array($type, ['compra', 'devolucion_proveedor'], true);
    check(($requiresProvider && isset($row['idproveedor_mrp'], $row['proveedor']))
        || (!$requiresProvider && !isset($row['idproveedor_mrp']) && !isset($row['proveedor'])),
        'CHECK chk_srv_alm_documentos_proveedor');
    check(($row['idmotivo'] ?? null) === ($original['idmotivo'] ?? null)
        && !empty($row['motivo_texto']), 'Reverso conserva motivo de catálogo y registra motivo de corrección');
}
function uuid(): string
{
    static $sequence = 0;
    return sprintf('00000000-0000-4000-8000-%012d', ++$sequence);
}
function line(int $supply, string $quantity, ?string $cost = null, int $unit = 1): array
{
    return ['idinsumo' => $supply, 'idunidad_capturada' => $unit, 'cantidad_capturada' => $quantity, 'costo_capturado' => $cost];
}
function payload(string $type, array $lines, array $header = []): array
{
    return $header + ['operacion_uuid' => uuid(), 'tipo' => $type, 'idalmacen' => 1, 'lineas' => $lines];
}

try {
    $db = new MovementPDO();
    $model = new MovementMemory($db);
    $providers = new MovementProviderMemory($db);
    $service = new Srv_movimientosService($model, new InventoryPolicy(), $providers);
    $user = ['id' => 1, 'rolid' => COMPRAS_ADMINISTRADOR, 'plantaid' => 1, 'permissions' => ['r', 'w', 'u']];
    $store = static fn(array $data) => $service->store($user, new MovimientoRequest($data));
    $reverse = static fn(int $id) => $service->reverse($user, $id, new ReversoRequest(['operacion_uuid' => uuid(), 'motivo_texto' => 'Corrección de prueba']));

    $sql = new MovementSqlMemory();
    check($sql->nextFolio(1, 'E', 1) === 7, 'Upsert de contador con cero filas afectadas');
    check(str_contains($sql->queries[1][0], 'FOR UPDATE'), 'Contador existente bloqueado');
    check($sql->lockStock(1, 1, 1) === ['cantidad' => '2.0000', 'valor_total' => '3.50'], 'Upsert de existencia con cero filas afectadas');
    check(str_contains($sql->queries[4][0], 'FOR UPDATE'), 'Existencia existente bloqueada');
    check($sql->createDocument(['idproveedor_mrp' => PROVIDER_MRP_ID, 'proveedor' => 'Identidad ficticia']) === 7, 'Inserción de documento MRP');
    [$insertSql, $insertParams] = end($sql->queries);
    check(str_contains($insertSql, 'idproveedor_mrp, proveedor') && $insertParams[11] === PROVIDER_MRP_ID
        && $insertParams[12] === 'Identidad ficticia', 'SQL guarda ID unsigned y razón social congelada');
    $sql->document(7);
    [$documentQuery, $documentParams] = end($sql->queries);
    check(str_contains($documentQuery, 'u.idusuario = d.created_by')
        && str_contains($documentQuery, 'AS registrado_por') && str_contains($documentQuery, 'rev.iddocumento_revertido = d.iddocumento')
        && str_contains($documentQuery, 'AS iddocumento_reverso') && $documentParams === [7], 'Detalle consulta registrador y reverso por referencias');
    $retryUuid = uuid();
    $sql->byUuid($retryUuid);
    [$retryQuery, $retryParams] = end($sql->queries);
    check(str_contains($retryQuery, 'AS registrado_por') && str_contains($retryQuery, 'AS iddocumento_reverso')
        && $retryParams === [$retryUuid], 'Lectura por UUID devuelve los mismos campos de presentación');


    $initial = $store(payload('inventario_inicial', [line(1, '3', '1.01')]));
    check($initial->code === 201 && $initial->data['folio'] === 'E-000001', 'Folio de entrada inicial');
    check($initial->data['lineas'][0]['valor_resultante'] === '3.03', 'Importe entrada inicial');
    check($initial->data['idproveedor_mrp'] === null && $initial->data['proveedor'] === null, 'Movimiento sin proveedor devuelve ambos campos nulos');
    check($db->events === ['folio', 'lock:1:1', 'document', 'line', 'stock', 'audit'], 'Orden de escritura');
    check($store(payload('inventario_inicial', [line(1, '1', '1')]))->code === 422, 'Inventario inicial único');

    $beforeValidation = [$db->starts, $db->stock, $db->counters, $db->documents, $db->audit, $providers->calls];
    foreach (['compra', 'devolucion_proveedor'] as $type) {
        $header = $type === 'devolucion_proveedor' ? ['idmotivo' => 3] : [];
        foreach ([[], ['proveedor' => 'Texto libre'], ['idproveedor_mrp' => null], ['idproveedor_mrp' => '0'],
            ['idproveedor_mrp' => '18446744073709551616'], ['idproveedor_mrp' => '1e10'], ['idproveedor_mrp' => 1.5]] as $invalidProvider) {
            $failure = $store(payload($type, [line(1, '1', '1.01')], $header + $invalidProvider));
            check($failure->code === 422 && isset($failure->data['idproveedor_mrp']), 'Exige ID MRP unsigned válido: ' . $type);
        }
    }
    foreach (array_diff(array_keys(MovimientoRequest::SERIES), ['compra', 'devolucion_proveedor']) as $type) {
        $failure = $store(payload($type, [line(1, '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID]));
        check($failure->code === 422 && isset($failure->data['idproveedor_mrp']), 'Tipo sin proveedor rechaza ID MRP: ' . $type);
    }
    $failure = $store(payload('ajuste_negativo', [line(1, '1')], ['idmotivo' => 2, 'idproveedor_mrp' => null]));
    check($failure->code === 422 && isset($failure->data['idproveedor_mrp']), 'Tipo sin proveedor rechaza el campo explícito nulo');
    check($beforeValidation === [$db->starts, $db->stock, $db->counters, $db->documents, $db->audit, $providers->calls], 'Validación de forma antes de transacción y consultas al maestro');
    $normalized = new MovimientoRequest(payload('compra', [line(1, '1', '1')], ['idproveedor_mrp' => 1000000001, 'proveedor' => 'Texto ajeno']));
    $normalized->validate();
    check($normalized->all()['idproveedor_mrp'] === '1000000001' && !array_key_exists('proveedor', $normalized->all()), 'Request normaliza ID y omite texto libre');

    $beforeEligibility = [$db->stock, $db->counters, $db->documents, $db->lines, $db->audit];
    $providers->eligible = false;
    $failure = $store(payload('compra', [line(1, '1', '1.01')], ['idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($failure->code === 422 && isset($failure->data['idproveedor_mrp']), 'Compra rechaza proveedor inelegible');
    $failure = $store(payload('devolucion_proveedor', [line(1, '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID, 'idmotivo' => 3]));
    check($failure->code === 422 && isset($failure->data['idproveedor_mrp']), 'Devolución rechaza proveedor inelegible');
    $providers->eligible = true;
    $providers->plants = [2];
    $failure = $store(payload('compra', [line(1, '1', '1.01')], ['idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($failure->code === 422 && isset($failure->data['idproveedor_mrp']) && end($providers->calls) === [PROVIDER_MRP_ID, 1], 'Proveedor sin asignación a planta del almacén');
    $providers->plants = [1, 2];
    $failure = $store(payload('compra', [line(1, '1', '1.01')], ['idproveedor_mrp' => '1000000001']));
    check($failure->code === 422 && isset($failure->data['idproveedor_mrp']), 'Proveedor inexistente');
    check($beforeEligibility === [$db->stock, $db->counters, $db->documents, $db->lines, $db->audit]
        && !$db->inTransaction(), 'Inelegibilidad revierte folio y no cambia existencias, documentos ni auditoría');

    $purchase = payload('compra', [line(1, '2', '2.01')], ['idproveedor_mrp' => PROVIDER_MRP_ID, 'proveedor' => 'Texto ajeno']);
    $alert = $store($purchase);
    check($alert->code === 422 && $alert->data['requiere_confirmacion'] === true, 'Alerta sin confirmación');
    check($alert->data['promedio_anterior'] === '1.0100' && $alert->data['promedio_nuevo'] === '1.4100', 'Promedios de la alerta');
    check($db->counters['1:E'] === 1 && count($db->audit) === 1, 'Alerta revierte folio y auditoría');
    $model->trackCatalogs = true;
    $confirmed = $store($purchase + ['confirmar_variacion' => true]);
    $model->trackCatalogs = false;
    check($confirmed->code === 201 && $confirmed->data['folio'] === 'E-000002', 'Confirmación sin huecos');
    check($confirmed->data['idproveedor_mrp'] === PROVIDER_MRP_ID && $confirmed->data['proveedor'] === $providers->name
        && $db->documents[$confirmed->data['iddocumento']]['idproveedor_mrp'] === PROVIDER_MRP_ID, 'Emisión congela identidad MRP y no acepta el nombre del cliente');
    $unitLock = array_search('catalog:unidad:1', $db->events, true);
    $stockLock = array_search('lock:1:1', $db->events, true);
    check(array_slice($db->events, 0, 4) === ['folio', 'catalog:almacen:1', 'catalog:insumo:1', 'proveedor:1']
        && is_int($unitLock) && is_int($stockLock) && $unitLock < $stockLock,
        'Elegibilidad dentro de transacción después de folio y referencias y antes de existencias');
    check($confirmed->data['lineas'][0]['umbral_variacion_pct'] === '10.00' && $confirmed->data['lineas'][0]['alerta_variacion_confirmada'] === 1, 'Alerta congelada');
    check($store(['operacion_uuid' => $purchase['operacion_uuid']])->code === 200 && count($db->documents) === 2, 'Reintento idempotente');
    $model->missUuidOnce = true;
    $beforeRetry = [$db->stock, $db->counters, $db->audit];
    $retry = $store($purchase + ['confirmar_variacion' => true]);
    check($retry->code === 200 && $retry->data['iddocumento'] === $confirmed->data['iddocumento'], 'Colisión concurrente de UUID devuelve vale existente');
    check($beforeRetry === [$db->stock, $db->counters, $db->audit], 'Colisión de UUID conserva saldo, folio y auditoría');
    $providers->name = 'Razón social MRP modificada';
    $providers->eligible = false;
    $beforeReplay = [$providers->calls, $db->starts, $db->stock, $db->counters, $db->documents, $db->audit];
    $replayed = $store(['operacion_uuid' => $purchase['operacion_uuid']]);
    $detail = $service->show($user, $confirmed->data['iddocumento']);
    $listed = $service->index($user, new ConsultaMovimientoRequest('movements', ['tipo' => 'compra']));
    check($replayed->code === 200 && $replayed->data === $confirmed->data, 'Reintento UUID devuelve vale original tras baja del proveedor');
    check($detail->code === 200 && $detail->data['idproveedor_mrp'] === PROVIDER_MRP_ID
        && $detail->data['proveedor'] === $confirmed->data['proveedor'], 'Detalle conserva identidad emitida');
    check($listed->code === 200 && $listed->data['items'][0]['idproveedor_mrp'] === PROVIDER_MRP_ID
        && $listed->data['items'][0]['proveedor'] === $confirmed->data['proveedor'], 'Listado conserva identidad emitida');
    check($beforeReplay === [$providers->calls, $db->starts, $db->stock, $db->counters, $db->documents, $db->audit], 'Reintento, detalle y listado carecen de nuevas consultas al maestro y escrituras');
    $model->missUuidOnce = true;
    $beforeRetry = [$db->stock, $db->counters, $db->documents, $db->audit];
    $retry = $store($purchase + ['confirmar_variacion' => true]);
    check($retry->code === 200 && $retry->data === $confirmed->data
        && $beforeRetry === [$db->stock, $db->counters, $db->documents, $db->audit], 'Colisión concurrente recupera vale original aun si pierde elegibilidad');
    $providers->eligible = true;

    $negative = $store(payload('ajuste_negativo', [line(1, '6')], ['idmotivo' => 2]));
    check($negative->code === 422 && $db->stock['1:1']['cantidad'] === '5.0000', 'Existencia negativa rechazada');
    $out = $store(payload('salida_centro_consumo', [line(1, '1.5')], ['idcentro' => 1, 'idtecnico' => 2]));
    check($out->code === 201 && $out->data['lineas'][0]['importe'] === '-2.12', 'Salida half-up');
    check($out->data['lineas'][0]['promedio_resultante'] === '1.4086', 'Promedio posterior redondeado');
    $zero = $store(payload('devolucion_proveedor', [line(1, '3.5')], ['idproveedor_mrp' => PROVIDER_MRP_ID, 'idmotivo' => 3]));
    check($zero->code === 201 && $zero->data['lineas'][0]['importe'] === '-4.93', 'Salida a cero toma valor exacto');
    check($zero->data['idproveedor_mrp'] === PROVIDER_MRP_ID && $zero->data['proveedor'] === $providers->name, 'Devolución congela la identidad actual');
    check($db->stock['1:1'] === ['cantidad' => '0.0000', 'valor_total' => '0.00'], 'Saldo y valor en cero');
    check($reverse($out->data['iddocumento'])->code === 409, 'Reverso con líneas posteriores rechazado');
    $providers->eligible = false;
    $providers->name = 'Otra modificación posterior';
    $providerCalls = $providers->calls;
    $reversed = $reverse($zero->data['iddocumento']);
    check($reversed->code === 201 && $reversed->data['folio'] === 'R-000001', 'Reverso permitido');
    check($reversed->data['idproveedor_mrp'] === $zero->data['idproveedor_mrp']
        && $reversed->data['proveedor'] === $zero->data['proveedor'] && $providers->calls === $providerCalls,
        'Reverso conserva ID y razón social originales sin revalidar proveedor');
    checkReverseDocument($db->documents[$reversed->data['iddocumento']], $db->documents[$zero->data['iddocumento']]);
    check($reversed->data['lineas'][0]['importe'] === '4.93' && $reversed->data['lineas'][0]['cantidad_base'] === '3.5000', 'Reverso exacto');
    check($reversed->data['lineas'][0]['idlinea_origen'] === $zero->data['lineas'][0]['idlinea'], 'Vínculo a línea original');
    $originalDetail = $service->show($user, $zero->data['iddocumento']);
    check($zero->data['registrado_por'] === 'Usuario de prueba' && $zero->data['iddocumento_reverso'] === null,
        'Vale emitido incluye registrador y ausencia de reverso');
    check($originalDetail->data['iddocumento_reverso'] === $reversed->data['iddocumento']
        && $reversed->data['iddocumento_revertido'] === $zero->data['iddocumento']
        && $reversed->data['registrado_por'] === 'Usuario de prueba', 'Detalle presenta vínculos en ambas direcciones del reverso');

    check($service->reverse($user, $zero->data['iddocumento'], new ReversoRequest(['operacion_uuid' => $reversed->data['operacion_uuid'], 'motivo_texto' => 'Corrección de prueba']))->code === 200, 'Reintento idempotente de reverso');
    check($providers->calls === $providerCalls, 'Reintento de reverso tampoco consulta proveedores');
    $providers->eligible = true;
    check($reversed->data['motivo_texto'] === 'Corrección de prueba', 'Motivo de reverso persistido');
    check($service->reverse($user, $zero->data['iddocumento'], new ReversoRequest(['operacion_uuid' => uuid()]))->code === 422, 'Reverso exige motivo');
    check($service->reverse($user, $zero->data['iddocumento'], new ReversoRequest(['operacion_uuid' => $reversed->data['operacion_uuid'], 'motivo_texto' => '   ']))->code === 422, 'Reverso exige motivo incluso en reintento');
    check($reverse($zero->data['iddocumento'])->code === 409 && $reverse($reversed->data['iddocumento'])->code === 409, 'Doble reverso y reverso de reverso rechazados');
    check($reverse($out->data['iddocumento'])->code === 409, 'La reversión posterior sigue siendo movimiento histórico');

    $adjustment = $store(payload('ajuste_positivo', [line(1, '1', '100')], ['idmotivo' => 1, 'motivo_texto' => 'Conteo']));
    check($adjustment->code === 201 && $adjustment->data['lineas'][0]['importe'] === '1.41', 'Ajuste positivo a promedio');
    $emptyAdjustment = $store(payload('ajuste_positivo', [line(2, '2', null, 2)], ['idmotivo' => 1, 'motivo_texto' => 'Conteo']));
    check($emptyAdjustment->code === 422, 'Ajuste de saldo cero exige costo');
    $emptyAdjustment = $store(payload('ajuste_positivo', [line(2, '2', '3', 2)], ['idmotivo' => 1, 'motivo_texto' => 'Conteo']));
    check($emptyAdjustment->code === 201 && $emptyAdjustment->data['lineas'][0]['importe'] === '6.00', 'Ajuste de saldo cero a costo capturado');
    $gallon = $store(payload('compra', [line(1, '1', '10', 3)], ['idalmacen' => 2, 'idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($gallon->code === 201 && $gallon->data['lineas'][0]['cantidad_base'] === '3.7854', 'Conversión galón a base');
    check($gallon->data['lineas'][0]['costo_unitario_base'] === '2.6417' && $gallon->data['lineas'][0]['importe'] === '10.00', 'Costo convertido y valor capturado');
    check($gallon->data['lineas'][0]['factor_usado'] === '3.785411', 'Factor congelado');
    $model->catalogs['unidad'][3]['estado'] = 1;
    check($reverse($gallon->data['iddocumento'])->code === 422, 'Reverso con unidad inactiva');
    $model->catalogs['unidad'][3]['estado'] = 2;
    check($store(payload('compra', [line(2, '1', '10', 3)], ['idproveedor_mrp' => PROVIDER_MRP_ID]))->code === 422, 'Unidad base sin decimales');
    check($store(payload('compra', [line(2, '1.5', '10', 2)], ['idproveedor_mrp' => PROVIDER_MRP_ID]))->code === 422, 'Unidad capturada entera rechaza fracciones');
    $model->catalogs['unidad'][3]['decimales'] = 2;
    check($store(payload('compra', [line(1, '1.001', '10', 3)], ['idproveedor_mrp' => PROVIDER_MRP_ID]))->code === 422, 'Unidad alterna respeta decimales de captura');
    $model->catalogs['unidad'][3]['decimales'] = 4;
    $transfer = $store(payload('traspaso', [line(2, '1', null, 2), line(1, '1')], ['idalmacen_destino' => 2]));
    check($transfer->code === 201 && $transfer->data['folio'] === 'T-000001', 'Traspaso registrado');
    check(array_slice($db->events, 0, 5) === ['folio', 'lock:1:1', 'lock:1:2', 'lock:2:1', 'lock:2:2'], 'Bloqueos ascendentes de almacén e insumo');
    foreach ([0, 2] as $i) {
        $a = $transfer->data['lineas'][$i];
        $b = $transfer->data['lineas'][$i + 1];
        check($a['tipo'] === 'traspaso_salida' && $b['tipo'] === 'traspaso_entrada' && bcadd($a['importe'], $b['importe'], 2) === '0.00', 'Traspaso conserva valor');
    }
    $transferReverse = $reverse($transfer->data['iddocumento']);
    check($transferReverse->code === 201 && $db->stock['2:2']['cantidad'] === '0.0000' && $db->stock['1:2']['valor_total'] === '6.00', 'Reverso de traspaso restaura ambos almacenes');
    check(array_slice($db->events, 0, 5) === ['folio', 'lock:1:1', 'lock:1:2', 'lock:2:1', 'lock:2:2'], 'Bloqueos ascendentes en reverso');

    $invalid = [
        payload('compra', [line(1, '1', '1')]),
        payload('traspaso', [line(1, '1')], ['idalmacen_destino' => 1]),
        payload('traspaso', [line(1, '1')], ['idalmacen_destino' => 3]),
        payload('traspaso', [line(1, '1')], ['idalmacen_destino' => 4]),
        payload('salida_centro_consumo', [line(1, '1')], ['idcentro' => 2, 'idtecnico' => 2]),
        payload('salida_centro_consumo', [line(1, '1')], ['idcentro' => 1]),
        payload('salida_centro_consumo', [line(1, '1')], ['idcentro' => 1, 'idtecnico' => 3]),
        payload('ajuste_positivo', [line(1, '1')], ['idmotivo' => 1]),
        payload('ajuste_negativo', [line(1, '1')], ['idmotivo' => 3]),
        payload('compra', [line(3, '1', '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID]),
        payload('compra', [line(1, '1', '1', 4)], ['idproveedor_mrp' => PROVIDER_MRP_ID]),
        payload('compra', [line(1, '1', '1'), line(1, '2', '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID]),
        payload('compra', [line(1, '0', '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID]),
        payload('salida_ot', [line(1, '1')]),
        payload('compra', [line(1, '1', '1')], ['operacion_uuid' => 'malformado']),
    ];
    foreach ($invalid as $index => $data) {
        check($store($data)->code === 422, "Validación de captura $index");
    }
    $threshold = $store(payload('compra', [line(2, '2', '4', 2)], ['idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($threshold->code === 201 && $threshold->data['lineas'][0]['umbral_variacion_pct'] === '20.00', 'Umbral específico del insumo');
    // Movimientos de OT con existencias independientes de las pruebas anteriores.
    $otDb = new MovementPDO();
    $otModel = new MovementMemory($otDb);
    $otService = new Srv_movimientosService($otModel, new InventoryPolicy(), new MovementProviderMemory($otDb));
    $otStore = static fn(array $data) => $otService->store($user, new MovimientoRequest($data));
    $otReverse = static fn(int $id) => $otService->reverse($user, $id, new ReversoRequest(['operacion_uuid' => uuid(), 'motivo_texto' => 'Corrección']));
    $order = ['plantaid' => 1, 'usuarioid' => 1, 'estatus' => Srv_estatusEnum::AUTORIZADA->value, 'materiales_historicos' => 0];
    $otModel->orders = [1 => $order, 2 => ['materiales_historicos' => 1] + $order,
        3 => ['plantaid' => 2] + $order, 4 => $order];
    $otModel->estimated[1] = [['idinsumo' => 1, 'cantidad_estimada' => '30'], ['idinsumo' => 2, 'cantidad_estimada' => '10']];
    $otDb->stock['1:1'] = ['cantidad' => '3.0000', 'valor_total' => '1.00'];
    $outHeader = ['idorden' => 1, 'idtecnico' => 2];
    $otOut = $otStore(payload('salida_ot', [line(1, '3')], $outHeader));
    check($otOut->code === 201 && $otOut->data['serie'] === 'S' && $otOut->data['idorden'] === 1, 'Salida OT vinculada a la orden');
    $original = $otOut->data['lineas'][0];
    check($original['cantidad_base'] === '-3.0000' && $original['costo_unitario_base'] === '0.3333' && $original['importe'] === '-1.00', 'Salida OT usa promedio y toma valor restante exacto');
    $outputs = $otService->orderOutputs($user, 1);
    check($outputs->code === 200 && count($outputs->data) === 1 && $outputs->data[0]['cantidad_salida'] === '3.0000'
        && $outputs->data[0]['cantidad_devuelta'] === '0.0000' && $outputs->data[0]['cantidad_pendiente'] === '3.0000'
        && $outputs->data[0]['idlinea'] === $original['idlinea'], 'Lista de salidas en unidad base y pendiente inicial');
    check($otService->orderOutputs($user, 4)->data === [] && $otService->orderOutputs($user, 2)->data === []
        && $otService->orderOutputs($user, 99)->data === [], 'Aísla por OT y devuelve vacío para históricas o inexistentes');
    check(array_slice($otDb->events, 0, 7) === ['ot:1', 'folio', 'catalog:almacen:1', 'catalog:insumo:1', 'catalog:tecnico:2', 'catalog:unidad:1', 'lock:1:1'], 'Bloqueos de salida OT: orden, folio, catálogos y existencia');
    check($otReverse($otOut->data['iddocumento'])->code === 409, 'Salida OT no admite reverso');
    check($otService->reverse($user, $otOut->data['iddocumento'], new ReversoRequest([
        'operacion_uuid' => $otOut->data['operacion_uuid'], 'motivo_texto' => 'Corrección',
    ]))->code === 409, 'Reusar el UUID de salida OT tampoco admite reverso');
    $otPurchase = $otStore(payload('compra', [line(1, '1', '10')], ['idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($otPurchase->code === 201, 'Compra posterior cambia el promedio');
    $returnLine = static fn(string $quantity, int $origin, int $supply = 1, int $unit = 1) =>
        line($supply, $quantity, null, $unit) + ['idlinea_origen' => $origin];
    $returnHeader = ['idorden' => 1];
    $returnPayload = payload('devolucion_ot', [$returnLine('1', $original['idlinea'])], $returnHeader);
    $partial = $otStore($returnPayload);
    check($partial->code === 201 && $partial->data['serie'] === 'E' && $partial->data['idorden'] === 1, 'Devolución OT parcial registrada');
    check($partial->data['lineas'][0]['importe'] === '0.33' && $partial->data['lineas'][0]['costo_unitario_base'] === '0.3333', 'Devolución parcial usa costo de salida con half-up');
    check($partial->data['lineas'][0]['idlinea_origen'] === $original['idlinea'], 'Persiste vínculo a la salida');
    $outputs = $otService->orderOutputs($user, 1)->data;
    check(count($outputs) === 1 && $outputs[0]['cantidad_devuelta'] === '1.0000' && $outputs[0]['cantidad_pendiente'] === '2.0000'
        && $outputs[0]['costo_unitario_base'] === '0.3333', 'Consulta de devolución parcial conserva costo original');
    check($partial->data['lineas'][0]['umbral_variacion_pct'] === null && $partial->data['lineas'][0]['alerta_variacion_confirmada'] === 0, 'Devolución no genera alerta pese al cambio de promedio');
    check(array_slice($otDb->events, 0, 7) === ['ot:1', 'folio', 'catalog:almacen:1', 'catalog:insumo:1', 'catalog:unidad:1', 'lock:1:1', 'saldo:' . $original['idlinea']], 'Consulta de saldo dentro de la transacción, después del bloqueo de OT y existencias');
    check($otStore($returnPayload)->code === 200, 'Devolución idempotente');
    check($otReverse($partial->data['iddocumento'])->code === 409, 'Devolución OT no admite reverso');
    $beforeOt = [$otDb->stock, $otDb->documents, $otDb->lines, $otDb->counters, $otDb->audit];
    check($otStore(payload('devolucion_ot', [$returnLine('2.0001', $original['idlinea'])], $returnHeader))->code === 422, 'Segunda devolución consulta el saldo actualizado y rechaza exceso');
    check($beforeOt === [$otDb->stock, $otDb->documents, $otDb->lines, $otDb->counters, $otDb->audit], 'Exceso revierte toda la transacción');
    $second = $otStore(payload('devolucion_ot', [$returnLine('1', $original['idlinea'])], $returnHeader));
    $total = $otStore(payload('devolucion_ot', [$returnLine('1', $original['idlinea'])], $returnHeader));
    check($second->code === 201 && $second->data['lineas'][0]['importe'] === '0.33', 'Segunda parcial al costo original');
    check($total->code === 201 && $total->data['lineas'][0]['importe'] === '0.34', 'Devolución final toma el importe restante exacto');
    $outputs = $otService->orderOutputs($user, 1)->data;
    check(count($outputs) === 1 && $outputs[0]['cantidad_devuelta'] === '3.0000' && $outputs[0]['cantidad_pendiente'] === '0.0000', 'Salida totalmente devuelta queda visible con pendiente cero');
    check($otDb->stock['1:1'] === ['cantidad' => '4.0000', 'valor_total' => '11.00'], 'Devolución total conserva cantidad y valor');
    check($otStore(payload('devolucion_ot', [$returnLine('0.0001', $original['idlinea'])], $returnHeader))->code === 422, 'Salida totalmente devuelta');

    // Importes pequeños: el acumulado nunca excede la salida y el último ajuste es exacto.
    foreach ([[3, '0.02', ['0.01', '0.01', '0.00']], [5, '0.03', ['0.01', '0.01', '0.01', '0.00', '0.00']]] as [$pieces, $value, $expected]) {
        $otDb->stock['1:2'] = ['cantidad' => (string)$pieces, 'valor_total' => $value];
        $small = $otStore(payload('salida_ot', [line(2, (string)$pieces, null, 2)], $outHeader));
        check($small->code === 201 && $small->data['lineas'][0]['importe'] === '-' . $value, 'Salida de piezas con importe pequeño');
        $smallLine = $small->data['lineas'][0]['idlinea'];
        $accumulated = '0.00';
        foreach ($expected as $amount) {
            $returned = $otStore(payload('devolucion_ot', [$returnLine('1', $smallLine, 2, 2)], $returnHeader));
            check($returned->code === 201 && $returned->data['lineas'][0]['importe'] === $amount, 'Parcial half-up limitada al importe pendiente');
            $accumulated = bcadd($accumulated, $amount, 2);
            check(bccomp($accumulated, $value, 2) <= 0, 'El acumulado nunca supera el importe de salida');
        }
        check($accumulated === $value && $otDb->stock['1:2'] === ['cantidad' => bcadd((string)$pieces, '0', 4), 'valor_total' => $value], 'Importe y cantidad exactos al devolver todas las piezas');
    }

    $otDb->stock['1:1'] = ['cantidad' => '30.0000', 'valor_total' => '30.00'];
    $source = $otStore(payload('salida_ot', [line(1, '6')], $outHeader));
    $sourceLine = $source->data['lineas'][0]['idlinea'];
    $allowedOut = [Srv_estatusEnum::AUTORIZADA, Srv_estatusEnum::EN_PROCESO, Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR];
    $allowedReturn = [...$allowedOut, Srv_estatusEnum::EN_CALIDAD, Srv_estatusEnum::LIBERADA, Srv_estatusEnum::CANCELADA];
    foreach (Srv_estatusEnum::cases() as $status) {
        $otModel->orders[1]['estatus'] = $status->value;
        $out = $otStore(payload('salida_ot', [line(1, '1')], $outHeader));
        check($out->code === (in_array($status, $allowedOut, true) ? 201 : 409), 'Salida OT en ' . $status->value);
        $returned = $otStore(payload('devolucion_ot', [$returnLine('1', $sourceLine)], $returnHeader));
        check($returned->code === (in_array($status, $allowedReturn, true) ? 201 : 409), 'Devolución OT en ' . $status->value);
    }
    $otModel->orders[1]['estatus'] = Srv_estatusEnum::AUTORIZADA->value;
    $source = $otStore(payload('salida_ot', [line(1, '2')], $outHeader));
    $sourceLine = $source->data['lineas'][0]['idlinea'];
    $invalidOt = [
        payload('salida_ot', [line(1, '1')], ['idorden' => 1]),
        payload('salida_ot', [line(1, '1')], ['idorden' => 1, 'idtecnico' => 3]),
        payload('salida_ot', [line(1, '1')], ['idorden' => 999, 'idtecnico' => 2]),
        payload('salida_ot', [line(1, '1')], ['idorden' => 2, 'idtecnico' => 2]),
        payload('salida_ot', [line(1, '1')], ['idorden' => 3, 'idtecnico' => 2]),
        payload('devolucion_ot', [$returnLine('1', $sourceLine)], ['idorden' => 2]),
        payload('devolucion_ot', [$returnLine('1', $sourceLine)], ['idorden' => 3]),
        payload('devolucion_ot', [$returnLine('1', $sourceLine)], ['idorden' => 4]),
        payload('devolucion_ot', [$returnLine('1', $sourceLine)], ['idalmacen' => 2] + $returnHeader),
        payload('devolucion_ot', [$returnLine('1', $sourceLine, 2, 2)], $returnHeader),
        payload('devolucion_ot', [$returnLine('1', $otPurchase->data['lineas'][0]['idlinea'])], $returnHeader),
        payload('devolucion_ot', [line(1, '1')], $returnHeader),
        payload('devolucion_ot', [$returnLine('1', $sourceLine), $returnLine('1', $sourceLine)], $returnHeader),
        payload('compra', [line(1, '1', '1')], ['idorden' => 1, 'idproveedor_mrp' => PROVIDER_MRP_ID]),
    ];
    foreach ($invalidOt as $index => $data) {
        check($otStore($data)->code === 422, "Validación de movimiento OT $index");
    }
    $otherSource = $otStore(payload('salida_ot', [line(1, '1')], $outHeader));
    $multiple = $otStore(payload('devolucion_ot', [
        $returnLine('1', $sourceLine), $returnLine('1', $otherSource->data['lineas'][0]['idlinea']),
    ], $returnHeader));
    check($multiple->code === 201 && count($multiple->data['lineas']) === 2, 'Devolución de distintas salidas del mismo insumo en un vale');
    check(bcsub($multiple->data['lineas'][1]['existencia_resultante'], $multiple->data['lineas'][0]['existencia_resultante'], 4) === '1.0000'
        && $otDb->stock['1:1']['cantidad'] === $multiple->data['lineas'][1]['existencia_resultante'], 'Saldos acumulados entre líneas del mismo insumo');
    check($otService->store(['id' => 1, 'permissions' => ['r']], new MovimientoRequest($returnPayload))->code === 403, 'Movimiento OT exige permiso w de almacén');

    $sql->queries = [];
    $sql->lockOrder(7);
    check(str_contains($sql->queries[0][0], 'srv_tra_ordenes') && str_contains($sql->queries[0][0], 'FOR UPDATE') && $sql->queries[0][1] === [7], 'SQL bloquea la misma fila de OT que el flujo');
    $sql->returnOrigin(5, 7, 1, 2);
    check(str_contains($sql->queries[1][0], "d.tipo = 'salida_ot'") && str_contains($sql->queries[1][0], "r.tipo = 'devolucion_ot'")
        && str_contains($sql->queries[1][0], 'SUM(r.cantidad_base)') && str_contains($sql->queries[1][0], 'SUM(r.importe)')
        && str_contains($sql->queries[1][0], 'LOCK IN SHARE MODE')
        && $sql->queries[1][1] === [5, 7, 1, 2], 'SQL lee saldo vigente por línea de origen de la misma OT, almacén e insumo');
    $sql->orderOutputs(7);
    [$outputQuery, $outputParams] = $sql->queries[2];
    check($outputParams === [7] && str_contains($outputQuery, 'd.idorden = ?') && str_contains($outputQuery, 'o.materiales_historicos = 0')
        && str_contains($outputQuery, "d.tipo = 'salida_ot' AND l.tipo = 'salida_ot'")
        && str_contains($outputQuery, "r.idlinea_origen = l.idlinea AND r.tipo = 'devolucion_ot'")
        && str_contains($outputQuery, '-l.cantidad_base AS cantidad_salida') && str_contains($outputQuery, 'SUM(r.cantidad_base)')
        && str_contains($outputQuery, 'u.idunidad = s.idunidad') && str_contains($outputQuery, 'l.costo_unitario_base'), 'SQL de salidas por OT, unidad base y devoluciones por origen');
    $unauthorized = ['id' => 1, 'permissions' => []];
    check($service->store($unauthorized, new MovimientoRequest($purchase))->code === 403, 'Permiso de registrar incluso para reintento');
    check($service->reverse($unauthorized, 1, new ReversoRequest(['operacion_uuid' => uuid()]))->code === 403, 'Permiso de revertir');
    check($service->show($unauthorized, 1)->code === 403 && $service->show($user, 1)->code === 200, 'Permiso de consultar');
    $before = [$db->stock, $db->documents, $db->lines, $db->counters, $db->audit];
    $model->failAudit = true;
    check($store(payload('ajuste_negativo', [line(1, '1')], ['idmotivo' => 2]))->code === 500, 'Fallo de auditoría');
    check($before === [$db->stock, $db->documents, $db->lines, $db->counters, $db->audit], 'Rollback de folio, documentos, líneas, existencias y auditoría');
    $model->failAudit = false;

    // Consultas reales del modelo: filtros, parámetros, paginación y niveles sin movimientos.
    $sql->queries = [];
    $sql->resultRows = array_map(static fn($id) => ['iddocumento' => $id], [14, 13, 12, 11, 10, 9]);
    $filters = ['idalmacen' => 2, 'idinsumo' => 1, 'tipo' => 'compra', 'fecha_desde' => '2026-12-01',
        'fecha_hasta' => '2026-12-21', 'limit' => 5, 'cursor' => 15, 'con_total' => true];
    $page = $sql->listDocuments($filters + ['cursor_fecha' => '2026-12-21 10:00:00']);
    check(count($page['items']) === 5 && $page['next_cursor'] === 10 && $page['total'] === 9, 'Cursor de movimientos es el último registro entregado');
    [$dataQuery, $countQuery] = $sql->queries;
    check(str_contains($countQuery[0], 'd.idalmacen_destino = ?') && str_contains($countQuery[0], 'l.idinsumo = ? AND l.idalmacen = ?'), 'Filtro de almacén origen/destino y par almacén/insumo');
    check(str_contains($dataQuery[0], 'd.tipo = ?') && str_contains($dataQuery[0], 'd.created_at >= ?') && str_contains($dataQuery[0], 'DATE_ADD(?, INTERVAL 1 DAY)'), 'Tipo y fechas inclusivas parametrizados');
    check($countQuery[1] === [2, 2, 1, 2, 'compra', '2026-12-01', '2026-12-21'] && $dataQuery[1] === [...$countQuery[1], '2026-12-21 10:00:00', '2026-12-21 10:00:00', 15], 'Conteo de todo el filtro y parámetros de cursor en página');
    check(str_contains($dataQuery[0], '(d.created_at < ? OR (d.created_at = ? AND d.iddocumento < ?))') && !str_contains($countQuery[0], 'd.iddocumento < ?'), 'Cursor por fecha e ID, total independiente');
    check(str_contains($dataQuery[0], 'ORDER BY d.created_at DESC, d.iddocumento DESC LIMIT 6') && !str_contains($dataQuery[0], 'OFFSET'), 'Orden estable y una fila adicional sin offset');
    $sql->queries = [];
    $sql->resultRows = [];
    $page = $sql->listDocuments(['tipo' => 'reverso']);
    check(str_contains($sql->queries[0][0], "d.serie = 'R'"), 'Filtro de reversos por serie');
    check($page === ['items' => [], 'next_cursor' => null] && count($sql->queries) === 1 && str_contains($sql->queries[0][0], 'LIMIT 51'), 'Página vacía, límite por omisión y sin COUNT');
    $sql->queries = [];
    $sql->resultRows = [['iddocumento' => 2], ['iddocumento' => 1]];
    $page = $sql->listDocuments(['limit' => 2, 'con_total' => false]);
    check($page === ['items' => $sql->resultRows, 'next_cursor' => null] && count($sql->queries) === 1, 'Página final exacta y con_total=0');
    $sql->queries = [];
    $sql->resultRows = [];
    $sql->listDocuments(['limit' => 500]);
    check(str_contains($sql->queries[0][0], 'LIMIT 501'), 'Límite máximo con fila adicional');
    $sql->queries = [];
    $sql->stock(2);
    check(str_contains($sql->queries[0][0], 'n.estado = 2') && str_contains($sql->queries[0][0], 'COALESCE(e.cantidad, 0.0000)'), 'Niveles activos sin existencia con saldo cero');
    check(str_contains($sql->queries[0][0], 'u.clave AS unidad, u.decimales AS decimales_unidad'), 'Existencias incluyen precisión de unidad base');
    check($sql->queries[0][1] === [2, 2], 'Stock y nivel del mismo almacén');
    $sql->queries = [];
    $sql->document(2);
    $sql->byUuid('uuid-prueba');
    foreach ($sql->queries as [$query, $params]) {
        check(str_contains($query, 'a.nombre AS almacen') && str_contains($query, 'destino.nombre AS almacen_destino') && str_contains($query, 'LEFT JOIN srv_cat_almacenes destino'), 'Detalle y reintento incluyen almacén y destino opcional');
        check(str_contains($query, "CONCAT(t.nombres, ' ', t.apellidos) AS tecnico") && str_contains($query, 'LEFT JOIN usuarios t ON t.idusuario = d.idtecnico') && !str_contains($query, 't.status'), 'Detalle y reintento incluyen únicamente el nombre del técnico asignado, aun si está inactivo');
    }
    check($sql->queries[0][1] === [2] && $sql->queries[1][1] === ['uuid-prueba'], 'Detalle por ID y UUID parametrizados');
    $sql->queries = [];
    $sql->lines(2);
    check(str_contains($sql->queries[0][0], 's.clave, s.descripcion, u.clave AS unidad') && str_contains($sql->queries[0][0], 'captura.clave AS unidad_capturada') && str_contains($sql->queries[0][0], 'a.nombre AS almacen') && $sql->queries[0][1] === [2], 'Detalle de líneas incluye insumo, unidades y almacén');
    check(str_contains($sql->queries[0][0], 'u.decimales AS decimales_unidad') && str_contains($sql->queries[0][0], 'captura.decimales AS decimales_unidad_capturada'), 'Detalle incluye precisión de unidad base y capturada');
    $sql->queries = [];
    $sql->resultRows = array_map(static fn($id) => ['idlinea' => $id], [9, 8, 7, 6]);
    $page = $sql->kardex(2, 1, ['limit' => 3, 'cursor' => 10, 'con_total' => true]);
    check($page['total'] === 9 && count($page['items']) === 3 && $page['next_cursor'] === 7, 'Cursor de kárdex es la última línea mostrada');
    check(str_contains($sql->queries[0][0], 'd.folio, d.serie') && str_contains($sql->queries[0][0], 'l.idlinea < ?') && str_contains($sql->queries[0][0], 'ORDER BY l.idlinea DESC LIMIT 4') && $sql->queries[0][1] === [2, 1, 10], 'Kárdex histórico con cursor por almacén e insumo');
    check($sql->queries[1][1] === [2, 1] && !str_contains($sql->queries[1][0], 'l.idlinea < ?'), 'Total de kárdex independiente del cursor');
    check(str_contains($sql->queries[0][0], 's.clave, s.descripcion, u.clave AS unidad') && str_contains($sql->queries[0][0], 'captura.clave AS unidad_capturada') && str_contains($sql->queries[0][0], 'a.nombre AS almacen, origen.nombre AS almacen_origen, destino.nombre AS almacen_destino'), 'Kárdex incluye insumo, unidades y nombres de almacenes');
    check(str_contains($sql->queries[0][0], 'u.decimales AS decimales_unidad') && str_contains($sql->queries[0][0], 'captura.decimales AS decimales_unidad_capturada'), 'Kárdex incluye precisión de unidad base y capturada');
    $sql->queries = [];
    $sql->resultRows = [['idlinea' => 1]];
    $page = $sql->kardex(2, 1, ['cursor' => 2]);
    check($page === ['items' => $sql->resultRows, 'next_cursor' => null] && count($sql->queries) === 1 && str_contains($sql->queries[0][0], 'LIMIT 51'), 'Última página de kárdex sin conteo');

    $controller = new MovementControllerFake($service, new InventoryPolicy());
    $controller->request['auth_user'] = $user;
    $_GET = array_diff_key($filters, ['cursor' => true, 'con_total' => true]);
    $response = $controller->index();
    check($response->code === 200 && count($response->data['items']) === 5 && array_diff_key($model->receivedFilters, ['plant_scope' => true, 'order_scope' => true]) === $_GET && !isset($response->data['total']), 'API de movimientos con filtros y sin conteo por omisión');
    $firstCursor = $response->data['next_cursor'];
    check($firstCursor === end($response->data['items'])['iddocumento'], 'API devuelve cursor de la última fila recibida');
    $newerId = count($db->documents) + 1;
    $db->documents[$newerId] = ['iddocumento' => $newerId, 'created_at' => '2026-12-21 11:00:00'];
    $_GET = ['cursor' => $firstCursor, 'limit' => 2, 'con_total' => '1'];
    $response = $controller->index();
    check($response->code === 200 && $response->data['total'] === count($db->documents) && count($response->data['items']) === 2, 'Siguiente página con total solicitado');
    check($model->receivedFilters['cursor_fecha'] === $db->documents[$firstCursor]['created_at'] && $response->data['items'][0]['iddocumento'] < $firstCursor, 'Cursor resuelve fecha y excluye inserciones más recientes');
    unset($db->documents[$newerId]);
    $originalDate = $db->documents[1]['created_at'];
    $db->documents[1]['created_at'] = '2026-12-21 11:00:00';
    $_GET = ['limit' => 1];
    $response = $controller->index();
    check($response->data['items'][0]['iddocumento'] === 1 && $response->data['next_cursor'] === 1, 'La fecha prevalece sobre el ID');
    $_GET = ['cursor' => 1, 'limit' => 1, 'con_total' => '0'];
    $response = $controller->index();
    check($response->data['items'][0]['iddocumento'] > 1 && !array_key_exists('total', $response->data), 'Cursor permite IDs mayores con fecha anterior y omite total con cero');
    $db->documents[1]['created_at'] = $originalDate;
    $_GET = ['cursor' => 999999];
    check($controller->index()->code === 422, 'Cursor de movimiento inexistente');
    $_GET = ['con_total' => '2'];
    check($controller->index()->code === 422, 'con_total inválido');
    $_GET = ['fecha_desde' => '2026-12-22', 'fecha_hasta' => '2026-12-21'];
    check($controller->index()->code === 422, 'Rango de fechas invertido');
    $_GET = ['fecha_desde' => "2026-12-21\0"];
    check($controller->index()->code === 422, 'Fecha malformada produce 422');
    $_GET = ['tipo' => 'desconocido', 'limit' => 501];
    check($controller->index()->code === 422, 'Filtro de tipo y límite inválidos');
    $_GET = ['limit' => 501];
    check($controller->index()->code === 422, 'API limita las páginas a 500');
    $_GET = ['idalmacen' => '1 OR 1=1', 'cursor' => -1];
    check($controller->index()->code === 422, 'IDs y cursor inválidos');
    $_GET = ['idalmacen' => 1, 'idinsumo' => 1, 'limit' => 2];
    $response = $controller->kardex();
    check($response->code === 200 && count($response->data['items']) === 2 && $response->data['next_cursor'] === $response->data['items'][1]['idlinea'] && !isset($response->data['total']), 'API de kárdex paginado');
    check($response->data['items'][0]['idlinea'] > $response->data['items'][1]['idlinea'], 'Kárdex en orden histórico descendente');
    $lineCursor = $response->data['next_cursor'];
    $_GET = ['idalmacen' => 1, 'idinsumo' => 1, 'limit' => 2, 'cursor' => $lineCursor, 'con_total' => '1'];
    $response = $controller->kardex();
    check($response->code === 200 && $response->data['items'][0]['idlinea'] < $lineCursor && $response->data['total'] > count($response->data['items']), 'Kárdex continúa antes del cursor y cuenta todas las líneas');
    $_GET = ['idalmacen' => 1];
    check($controller->kardex()->code === 422, 'Kárdex exige insumo');
    $stockCases = [
        ['0.0000', '0.00', '2.0000', '4.0000', '8.0000', 'sin_existencia'],
        ['1.0000', '2.00', '2.0000', '4.0000', '8.0000', 'bajo_minimo'],
        ['4.0000', '8.00', '2.0000', '4.0000', '8.0000', 'reorden'],
        ['9.0000', '18.00', '2.0000', '4.0000', '8.0000', 'sobre_maximo'],
        ['8.0000', '16.00', '2.0000', '4.0000', '8.0000', 'normal'],
        ['3.0000', '1.00', null, null, null, 'sin_nivel'],
        ['9.0000', '18.00', '2.0000', '4.0000', null, 'normal'],
    ];
    foreach ($stockCases as $index => [$qty, $value, $min, $reorder, $max, $status]) {
        $model->stockRows[] = ['idinsumo' => $index + 1, 'cantidad' => $qty, 'valor_total' => $value,
            'minimo' => $min, 'punto_reorden' => $reorder, 'maximo' => $max];
    }
    $response = $controller->stock();
    check($response->code === 200 && count($response->data) === count($stockCases), 'API de existencias por almacén');
    foreach ($stockCases as $index => $case) {
        check($response->data[$index]['semaforo'] === $case[5] && $response->data[$index]['idalmacen'] === 1, 'Semáforo ' . $case[5]);
    }
    check($response->data[5]['promedio'] === '0.3333', 'Promedio de existencias con BCMath');
    $_GET = [];
    check($controller->stock()->code === 422, 'Stock exige almacén');
    $_GET = ['idalmacen' => 999];
    check($controller->stock()->code === 404, 'Stock de almacén inexistente');
    $_GET = [];
    check($controller->show('1')->code === 200 && $controller->show('mal')->code === 422 && $controller->show('999')->code === 404, 'Detalle de vale y validación de ID');
    $_POST = payload('compra', [line(1, '1', '1')], ['idalmacen' => 3, 'idproveedor_mrp' => PROVIDER_MRP_ID]);
    $created = $controller->store();
    check($created->code === 201, 'API registra vale');
    $_POST = ['operacion_uuid' => uuid(), 'motivo_texto' => 'Reversión de prueba'];
    $response = $controller->reverse((string)$created->data['iddocumento']);
    check($response->code === 201 && $response->data['motivo_texto'] === 'Reversión de prueba', 'API registra reverso con motivo');
    $_POST = ['operacion_uuid' => uuid()];
    check($controller->reverse((string)$created->data['iddocumento'])->code === 422, 'API exige motivo del reverso');
    $_POST = [];
    $controller->request['auth_user'] = $unauthorized;
    foreach (['index' => [], 'store' => [], 'show' => ['1'], 'reverse' => ['1'], 'stock' => [], 'kardex' => [], 'orderOutputs' => ['1']] as $method => $args) {
        check($controller->$method(...$args)->code === 403, "API verifica permiso de $method");
    }
    $controller->request['auth_user'] = ['id' => 1, 'permissions' => ['r']];
    check($controller->index()->code === 200 && $controller->store()->code === 403 && $controller->reverse('1')->code === 403, 'API distingue r, w y u');
    check($controller->orderOutputs('1')->code === 200 && $controller->orderOutputs('0')->code === 422, 'API lista salidas con r y valida identificador de OT');
    check($otService->orderOutputs($unauthorized, 1)->code === 403, 'Servicio de salidas exige permiso r de almacén');

    // D81: el módulo usa la política real, con permisos de módulo simulados.
    $scopeDb = new MovementPDO();
    $scopeModel = new MovementMemory($scopeDb);
    $scopePolicy = new InventoryPolicy();
    $scopeProviders = new MovementProviderMemory($scopeDb);
    $scoped = new Srv_movimientosService($scopeModel, $scopePolicy, $scopeProviders);
    $plantX = array_replace($user, ['rolid' => COMPRAS_JEFE_DEPARTAMENTO, 'plantaid' => 1]);
    $plantY = array_replace($plantX, ['plantaid' => 2]);
    $own = array_replace($plantX, ['rolid' => COMPRAS_SOLICITANTE]);
    check($scopePolicy->plantScopeFilters($user) === [] && $scopePolicy->canViewPlant($user, 2), 'Alcance total: todas las plantas');
    check($scopePolicy->plantScopeFilters($plantX) === ['plantaid' => 1] && $scopePolicy->plantScopeFilters($own) === ['plantaid' => 1], 'Alcance planta y propio: planta del usuario');
    check(!$scopePolicy->canViewPlant($plantX, 2) && !$scopePolicy->canViewPlant(['rolid' => 999], 1), 'Planta ajena o contexto sin planta denegados');
    $scopeModel->orders = [1 => $order, 2 => ['plantaid' => 2] + $order, 3 => ['usuarioid' => 2] + $order];
    foreach ([1, 2, 3] as $id) $scopeModel->estimated[$id] = [['idinsumo' => 1, 'cantidad_estimada' => '10']];
    $scopeStore = static fn(array $actor, array $data) => $scoped->store($actor, new MovimientoRequest($data));
    $scopeReverse = static fn(array $actor, int $id, ?string $uuid = null) => $scoped->reverse($actor, $id,
        new ReversoRequest(['operacion_uuid' => $uuid ?? uuid(), 'motivo_texto' => 'Corrección']));
    $purchaseY = payload('compra', [line(1, '10', '1')], ['idalmacen' => 3, 'idproveedor_mrp' => PROVIDER_MRP_ID]);
    $valeY = $scopeStore($plantY, $purchaseY);
    $valeX = $scopeStore($plantX, payload('compra', [line(1, '10', '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($valeY->code === 201 && $valeX->code === 201, 'Usuarios operan su planta');
    check($scopeProviders->calls === [[PROVIDER_MRP_ID, 2], [PROVIDER_MRP_ID, 1]], 'D81 usa planta real del almacén de cada vale');
    $idY = $valeY->data['iddocumento'];
    $idX = $valeX->data['iddocumento'];
    $list = static fn(array $actor, array $filter = []) => $scoped->index($actor, new ConsultaMovimientoRequest('movements', $filter + ['con_total' => true]));
    check($scoped->show($plantX, $idY)->code === 404 && $scoped->show($user, $idY)->code === 200, 'Detalle ajeno 404; alcance total autorizado');
    check($list($plantX)->data['total'] === 1 && $list($user)->data['total'] === 2, 'Listado y total respetan alcance');
    check($list($plantX, ['idalmacen' => 3])->data === ['items' => [], 'next_cursor' => null, 'total' => 0], 'Filtro explícito ajeno devuelve lista vacía');
    check($list($plantX, ['cursor' => $idY])->code === 422, 'Cursor ajeno se trata como inexistente');
    check($scoped->stock($plantX, new ConsultaMovimientoRequest('stock', ['idalmacen' => 3]))->code === 404
        && $scoped->stock($user, new ConsultaMovimientoRequest('stock', ['idalmacen' => 3]))->code === 200, 'Stock ajeno 404 y alcance total permitido');
    check($scoped->kardex($plantX, new ConsultaMovimientoRequest('kardex', ['idalmacen' => 3, 'idinsumo' => 1]))->code === 404
        && $scoped->kardex($user, new ConsultaMovimientoRequest('kardex', ['idalmacen' => 3, 'idinsumo' => 1]))->code === 200, 'Kárdex ajeno 404 y alcance total permitido');
    $beforeScope = [$scopeDb->stock, $scopeDb->counters, $scopeDb->documents, $scopeDb->audit, $scopeDb->starts];
    $beforeProviderCalls = $scopeProviders->calls;
    $GLOBALS['movementLogs'] = [];
    foreach ([
        $scopeStore($plantX, payload('compra', [line(1, '1', '1')], ['idalmacen' => 3, 'idproveedor_mrp' => PROVIDER_MRP_ID])),
        $scopeStore($plantX, payload('traspaso', [line(1, '1')], ['idalmacen_destino' => 3])),
        $scopeStore($plantX, payload('salida_centro_consumo', [line(1, '1')], ['idcentro' => 2, 'idtecnico' => 2])),
        $scopeReverse($plantX, $idY),
        $scopeStore($plantX, ['operacion_uuid' => $purchaseY['operacion_uuid']]),
    ] as $forbidden) {
        check($forbidden->code === 403 && $forbidden->data === null, 'Escritura o UUID ajeno rechazado sin datos');
    }
    check($beforeScope === [$scopeDb->stock, $scopeDb->counters, $scopeDb->documents, $scopeDb->audit, $scopeDb->starts], 'Alcance inmutable denegado antes de transacción y folio');
    check($scopeProviders->calls === $beforeProviderCalls, 'Alcance ajeno no consulta proveedores');
    check(count($GLOBALS['movementLogs']) === 5 && $GLOBALS['movementLogs'][4] === ['Movimientos store, ID 0, código 403.', LogLevel::WARNING, []], 'WARNING sin datos del vale ajeno');
    $scopeModel->missUuidOnce = true;
    $collision = $scopeStore($plantX, payload('compra', [line(1, '1', '1')], ['operacion_uuid' => $purchaseY['operacion_uuid'], 'idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($collision->code === 403 && $collision->data === null && !$scopeDb->inTransaction(), 'Colisión UUID ajeno también devuelve 403');
    check(array_slice($beforeScope, 0, 4) === [$scopeDb->stock, $scopeDb->counters, $scopeDb->documents, $scopeDb->audit], 'Colisión ajena revierte existencias, folio y auditoría');
    $otY = $scopeStore($plantY, payload('salida_ot', [line(1, '2')], ['idorden' => 2, 'idalmacen' => 3, 'idtecnico' => 2]));
    check($otY->code === 201 && $scoped->orderOutputs($plantX, 2)->data === [] && count($scoped->orderOutputs($user, 2)->data) === 1, 'Salidas de OT ajena filtradas y visibles para alcance total');
    foreach (['salida_ot', 'devolucion_ot'] as $type) {
        $beforeRollback = $scopeDb->rollbacks;
        $beforeFolio = $scopeDb->counters;
        $entry = line(1, '1') + ['idlinea_origen' => $otY->data['lineas'][0]['idlinea']];
        $response = $scopeStore($plantX, payload($type, [$entry], ['idorden' => 2, 'idtecnico' => 2]));
        check($response->code === 403 && $scopeDb->events === ['ot:2'] && $scopeDb->rollbacks === $beforeRollback + 1 && $scopeDb->counters === $beforeFolio, 'OT ajena denegada después de FOR UPDATE, antes del folio');
    }
    $otOther = $scopeStore($plantX, payload('salida_ot', [line(1, '1')], ['idorden' => 3, 'idtecnico' => 2]));
    check($otOther->code === 201 && $scoped->show($own, $otOther->data['iddocumento'])->code === 404 && $scoped->orderOutputs($own, 3)->data === [], 'Alcance propio exige canView de la OT en la misma planta');
    $beforeReplay = [$scopeDb->starts, $scopeDb->rollbacks, $scopeDb->events];
    check($scopeStore($own, ['operacion_uuid' => $otOther->data['operacion_uuid']])->code === 403, 'UUID de OT no visible en planta propia denegado');
    check($beforeReplay === [$scopeDb->starts, $scopeDb->rollbacks, $scopeDb->events], 'Reintento de OT ajena solo comprueba lectura');
    check($scopeStore($own, payload('salida_ot', [line(1, '1')], ['idorden' => 3, 'idtecnico' => 2]))->code === 403 && $scopeDb->events === ['ot:3'], 'Escritura con canView denegado tras bloqueo de OT');
    check($list($own)->data['total'] === 1 && $list($plantX)->data['total'] === 2, 'Listados de alcance propio filtran vales asociados a OT');
    check($scoped->kardex($own, new ConsultaMovimientoRequest('kardex', ['idalmacen' => 1, 'idinsumo' => 1, 'con_total' => true]))->data['total'] === 1, 'Kárdex no expone vales de OT no visibles');
    $otOwn = $scopeStore($own, payload('salida_ot', [line(1, '1')], ['idorden' => 1, 'idtecnico' => 2]));
    check($otOwn->code === 201 && $scopePolicy->canView($own, $scopeModel->order(1)), 'Alcance propio permite operar su OT');
    check($scoped->show($own, $otOwn->data['iddocumento'])->code === 200 && count($scoped->orderOutputs($own, 1)->data) === 1
        && $list($own)->data['total'] === 2, 'Alcance propio permite consultar vale, salidas y listado de su OT');
    $beforeReplay = [$scopeDb->starts, $scopeDb->rollbacks, $scopeDb->events];
    $replayedOwn = $scopeStore($own, ['operacion_uuid' => $otOwn->data['operacion_uuid']]);
    check($replayedOwn->code === 200 && $replayedOwn->data['iddocumento'] === $otOwn->data['iddocumento'], 'Alcance propio permite reintento de su OT');
    check($beforeReplay === [$scopeDb->starts, $scopeDb->rollbacks, $scopeDb->events], 'Reintento autorizado de OT sin transacción ni bloqueo');
    check($scopeReverse($user, $idX)->code === 409, 'Alcance total conserva reglas de reverso');
    $returnY = payload('devolucion_ot', [line(1, '1') + ['idlinea_origen' => $otY->data['lineas'][0]['idlinea']]], ['idorden' => 2, 'idalmacen' => 3]);
    check($scopeStore($plantX, $returnY)->code === 403 && $scopeStore($user, $returnY)->code === 201, 'Devolución de OT ajena denegada y alcance total autorizado');
    $scopeProviders->plants = [1];
    $failure = $scopeStore($user, payload('compra', [line(1, '1', '1')], ['idalmacen' => 3, 'idproveedor_mrp' => PROVIDER_MRP_ID]));
    check($failure->code === 422 && isset($failure->data['idproveedor_mrp']) && end($scopeProviders->calls) === [PROVIDER_MRP_ID, 2],
        'Alcance total también exige asignación a la planta del almacén seleccionado');
    $scopeProviders->plants = [2];
    $latestY = $scopeStore($user, payload('compra', [line(1, '1', '1')], ['idalmacen' => 3, 'idproveedor_mrp' => PROVIDER_MRP_ID]));
    $scopeProviders->eligible = false;
    $scopeProviders->name = 'Cambio posterior a la compra';
    $beforeProviderCalls = $scopeProviders->calls;
    $reversedY = $scopeReverse($user, $latestY->data['iddocumento']);
    check($reversedY->code === 201 && $scopeReverse($plantX, $latestY->data['iddocumento'], $reversedY->data['operacion_uuid'])->code === 403, 'Alcance total revierte Y; UUID del reverso ajeno denegado');
    check($reversedY->data['idproveedor_mrp'] === $latestY->data['idproveedor_mrp']
        && $reversedY->data['proveedor'] === $latestY->data['proveedor'] && $scopeProviders->calls === $beforeProviderCalls,
        'Reverso de compra conserva proveedor aun después de baja y cambio fiscal');
    checkReverseDocument($scopeDb->documents[$reversedY->data['iddocumento']], $scopeDb->documents[$latestY->data['iddocumento']]);
    $scopeProviders->eligible = true;
    $scopeProviders->plants = [1, 2];
    check($scopeReverse($plantX, $idY, $valeX->data['operacion_uuid'])->code === 403, 'UUID propio no autoriza revertir un vale ajeno');
    $initialScope = payload('inventario_inicial', [line(2, '1', '1', 2)], ['idalmacen' => 2]);
    check($scopeStore($plantX, $initialScope)->code === 201, 'Inventario inicial en planta propia');
    $scopeModel->missUuidOnce = true;
    check($scopeStore($plantX, $initialScope)->code === 200, 'Reintento concurrente aun si una regla de negocio detecta el movimiento anterior');
    $GLOBALS['movementLogs'] = [];
    foreach ([['texto'], [null], [true], [line(1, '1', '1'), 'texto']] as $invalidLines) {
        check($scopeStore($plantX, payload('compra', $invalidLines, ['idproveedor_mrp' => PROVIDER_MRP_ID]))->code === 422, 'Líneas no arreglo devuelven 422');
    }
    check($GLOBALS['movementLogs'] === [], '422 sin registros de log');
    $scopeDb->stock['1:1'] = ['cantidad' => '10.0000', 'valor_total' => '10.00'];
    $scopeModel->failAudit = true;
    check($scopeStore($plantX, payload('compra', [line(1, '1', '1')], ['idproveedor_mrp' => PROVIDER_MRP_ID]))->code === 500
        && count($GLOBALS['movementLogs']) === 1 && !$scopeDb->inTransaction(), 'ERROR 500 después del rollback');
    [$message, $level, $context] = $GLOBALS['movementLogs'][0];
    check($message === 'Movimientos store, ID 0, código 500.' && $level === LogLevel::ERROR
        && array_keys($context) === ['excepcion', 'archivo', 'linea'] && $context['excepcion'] === RuntimeException::class
        && basename($context['archivo']) === 'Srv_movimientosService.php' && is_int($context['linea']) && $context['linea'] > 0,
        'Log ERROR con clase, archivo y línea, sin mensaje de excepción ni payload');

    $sql->queries = [];
    $sql->listDocuments(['limit' => 5, 'con_total' => true, 'plant_scope' => ['plantaid' => 1], 'order_scope' => ['usuarioid' => 7]]);
    foreach ($sql->queries as [$query, $params]) {
        check(str_contains($query, 'd.plantaid = ?') && str_contains($query, 'o.usuarioid = ?') && $params === [1, 7], 'Alcance SQL parametrizado en página y conteo');
    }
    $sql->queries = [];
    $sql->kardex(1, 1, ['limit' => 5, 'con_total' => true, 'plant_scope' => ['plantaid' => 1], 'order_scope' => ['usuarioid' => 7]]);
    foreach ($sql->queries as [$query, $params]) {
        check(str_contains($query, 'd.plantaid = ?') && str_contains($query, 'o.usuarioid = ?') && $params === [1, 1, 1, 7], 'Alcance SQL parametrizado en Kárdex y conteo');
    }
    $sql->queries = [];
    $sql->order(7);
    [$query, $params] = $sql->queries[0];
    check(str_contains($query, 'SELECT idorden, plantaid, usuarioid, estatus, materiales_historicos')
        && !str_contains($query, 'FOR UPDATE') && $params === [7], 'Consulta de OT incluye campos de canView sin bloqueo');

    // D85: condiciones de surtido y consulta, independientes de los movimientos previos.
    $fixtureD85 = static function () use ($order, $plantX): array {
        $memory = new MovementPDO();
        $fixture = new MovementMemory($memory);
        $fixture->orders = [1 => $order, 2 => ['plantaid' => 2] + $order, 3 => ['estatus' => 'en_proceso'] + $order,
            4 => ['estatus' => 'adicional_por_autorizar'] + $order, 5 => ['materiales_historicos' => 1] + $order,
            6 => ['estatus' => 'finalizada'] + $order, 7 => ['estatus' => 'por_autorizar'] + $order];
        foreach (array_keys($fixture->orders) as $id) $fixture->estimated[$id] = [['idinsumo' => 1, 'cantidad_estimada' => '10']];
        $memory->stock['1:1'] = ['cantidad' => '100.0000', 'valor_total' => '100.00'];
        $svc = new Srv_movimientosService($fixture, new InventoryPolicy(), new MovementProviderMemory($memory));
        $issue = static fn(string $quantity, array $header = [], ?array $actor = null) => $svc->store($actor ?? $plantX,
            new MovimientoRequest(payload('salida_ot', [line(1, $quantity)], $header + ['idorden' => 1, 'idtecnico' => 2])));
        $query = static fn(array $filter = [], ?array $actor = null) => $svc->pendingSupply($actor ?? $plantX, new ConsultaMovimientoRequest('pending-supply', $filter));
        return [$memory, $fixture, $svc, $issue, $query];
    };
    $d85Failures = [];
    $d85Case = static function (string $label, Closure $test) use (&$d85Failures): void {
        try { $test(); } catch (Throwable $e) { $d85Failures[] = $label . ': ' . $e->getMessage(); }
    };
    $d85Case('D85-1 y 2', static function () use ($fixtureD85, $plantX): void {
        [$memory, $fixture, $svc, $issue, $query] = $fixtureD85();
        $fixture->estimated[1][] = ['idinsumo' => 1, 'cantidad_estimada' => '2', 'origen' => 'adicional', 'estatus_autorizacion' => 'autorizada'];
        $fixture->estimated[1][] = ['idinsumo' => 1, 'cantidad_estimada' => '18', 'origen' => 'adicional', 'estatus_autorizacion' => 'pendiente'];
        check($issue('4')->code === 201, 'D85 salida parcial');
        $origin = end($memory->lines)['idlinea'];
        check($svc->store($plantX, new MovimientoRequest(payload('devolucion_ot', [line(1, '1') + ['idlinea_origen' => $origin]], ['idorden' => 1])))->code === 201, 'D85 devolución parcial');
        $list = $query();
        check($list->code === 200 && array_column($list->data['items'], 'idorden') === [3, 1], 'D85 lista solo autorizada/en_proceso propias, excluye históricas y ajenas');
        check($query(['idorden' => 2])->code === 404 && $query(['idorden' => 5])->code === 404, 'D85 detalle ajeno e histórico 404');
        $detail = $query(['idorden' => 1])->data['items'][0];
        check($detail['cantidad_estimada'] === '12.0000' && $detail['cantidad_real'] === '3.0000' && $detail['cantidad_pendiente'] === '9.0000', 'D85 agregación autorizada menos consumo neto');
        check(array_column($query(['modo' => 'adicional'])->data['items'], 'idorden') === [4] && $issue('1', ['idorden' => 4])->code === 201, 'D85 adicional pendiente permite surtir alcance autorizado');
        check($query(['modo' => 'incorrecto'])->code === 422 && $query(['limit' => 501])->code === 422, 'D85 filtros inválidos');
        check($query(['folio' => 'OT-1'])->data['items'][0]['idorden'] === 1, 'D85 búsqueda por folio');
    });
    $d85Case('D85-3', static function () use ($fixtureD85): void {
        [$memory, $fixture, $svc, $issue] = $fixtureD85();
        check($issue('10')->code === 201, 'D85 surtir exactamente lo pendiente');
        $before = [$memory->stock, $memory->documents, $memory->counters];
        $missing = $issue('0.5');
        check($missing->code === 422 && isset($missing->data['motivo_texto']), 'D85 excedente exige comentario');
        check($before === [$memory->stock, $memory->documents, $memory->counters], 'D85 rollback sin comentario');
        check($issue('0.5', ['motivo_texto' => 'Consumo adicional'])->code === 201, 'D85 excedente dentro de tolerancia');
        $excess = $issue('0.5001', ['motivo_texto' => 'Consumo adicional']);
        check($excess->code === 422 && in_array('Excede lo autorizado; solicita un adicional', (array)$excess->data, true), 'D85 tolerancia acumulada máxima');
        $fixture->catalogs['insumo'][1]['variacion_pct'] = '20.00';
        check($issue('1.5', ['motivo_texto' => 'Umbral específico'])->code === 201, 'D85 porcentaje particular prevalece sobre global');
        $fixture->catalogs['insumo'][1]['variacion_pct'] = null;
        $fixture->globalVariation = null;
        check($issue('0.1', ['motivo_texto' => 'Sin porcentaje'])->code === 422, 'D85 sin porcentaje, tolerancia cero');
        check($issue('10.0001', ['idorden' => 3, 'motivo_texto' => 'Sin porcentaje'])->code === 422, 'D85 sin configuración rechaza incluso el mínimo excedente');
        check($issue('1', ['idorden' => 3])->code === 201, 'D85 otra OT con pendiente conserva surtido');
    });
    $d85Case('D85 salida con insumo duplicado', static function () use ($fixtureD85, $plantX): void {
        [$memory, $fixture, $svc] = $fixtureD85();
        $before = [$memory->stock, $memory->documents, $memory->lines, $memory->counters, $memory->audit, $memory->starts];
        $response = $svc->store($plantX, new MovimientoRequest(payload('salida_ot', [line(1, '10'), line(1, '10')], ['idorden' => 1, 'idtecnico' => 2])));
        check($response->code === 422 && ($response->data['lineas'] ?? null) === 'Cada insumo puede aparecer una sola vez en la salida', 'D85 dos líneas de 10 con pendiente 10 rechazan duplicado en lineas');
        check($before === [$memory->stock, $memory->documents, $memory->lines, $memory->counters, $memory->audit, $memory->starts], 'D85 duplicado rechazado antes de transacción, folio y movimiento');
    });
    $d85Case('D85-4 y 7', static function () use ($fixtureD85, $plantX): void {
        [$memory, $fixture, $svc, $issue, $query] = $fixtureD85();
        $out = $issue('3'); $origin = $out->data['lineas'][0]['idlinea'];
        $fixture->orders[1]['estatus'] = 'cancelada';
        $return = static fn(string $qty, array $header = [], ?array $actor = null) => $svc->store($actor ?? $plantX,
            new MovimientoRequest(payload('devolucion_ot', [line(1, $qty) + ['idlinea_origen' => $origin]], $header + ['idorden' => 1])));
        check($return('1')->code === 201, 'D85 devolución en cancelada');
        check($return('2.0001')->code === 422 && $return('1', ['idalmacen' => 2])->code === 422, 'D85 no excede saldo del almacén de origen');
        $before = [$memory->stock, $memory->documents, $memory->counters];
        $reader = ['permissions' => ['r']] + $plantX;
        check($return('1', [], $reader)->code === 403 && $issue('1', ['idorden' => 3], $reader)->code === 403, 'D85 sin w no opera');
        check($before === [$memory->stock, $memory->documents, $memory->counters], 'D85 permiso denegado sin movimiento');
        check(array_column($query(['modo' => 'devolver'])->data['items'], 'idorden') === [1], 'D85 cancelar conserva OT por devolver');
        check($query([], ['permissions' => []] + $plantX)->code === 403, 'D85 consultar exige r');
    });
    $d85Case('D85-5 y 6', static function () use ($fixtureD85, $plantX): void {
        [$memory, $fixture, $svc, $issue, $query] = $fixtureD85();
        $fixture->globalVariation = null;
        $a = payload('salida_ot', [line(1, '10')], ['idorden' => 1, 'idtecnico' => 2]);
        $b = payload('salida_ot', [line(1, '10')], ['idorden' => 1, 'idtecnico' => 2]);
        $submit = static fn(array $data) => $svc->store($plantX, new MovimientoRequest($data));
        check($query(['idorden' => 1])->data['items'][0]['cantidad_pendiente'] === '10.0000', 'D85 dos solicitudes leen mismo saldo');
        $memory->beforeOrderLock = static function () use ($submit, $a): void {
            check($submit($a)->code === 201, 'D85 primer surtido bajo bloqueo');
        };
        check(in_array($submit($b)->code, [409, 422], true) && $memory->events[0] === 'ot:1', 'D85 segundo surtido tras bloqueo revalida pendiente');
        check($submit($a)->code === 200, 'D85 reintento UUID conserva vale');
        check(count($memory->documents) === 1 && $memory->stock['1:1']['cantidad'] === '90.0000', 'D85 no hay doble movimiento ni saldo negativo');
    });
    check(!$d85Failures, implode("\n", $d85Failures));
    $sql->queries = [];
    $sql->resultRows = [];
    $sql->pendingSupplyOrders(['modo' => 'surtir', 'plant_scope' => ['plantaid' => 1], 'order_scope' => ['usuarioid' => 7], 'folio' => 'OT-123', 'limit' => 10]);
    [$pendingQuery, $pendingParams] = $sql->queries[0];
    check(str_contains($pendingQuery, 'm.estado != 0') && str_contains($pendingQuery, "a.estatus_autorizacion = 'autorizada'")
        && str_contains($pendingQuery, 'o.materiales_historicos = 0') && str_contains($pendingQuery, 'SUM(m.cantidad_estimada)')
        && str_contains($pendingQuery, 'UNION ALL') && str_contains($pendingQuery, 'l.tipo = d.tipo'), 'D85 SQL agrupa dos orígenes y filtra alcance autorizado');
    check(str_contains($pendingQuery, 'o.plantaid = ?') && str_contains($pendingQuery, 'o.usuarioid = ?') && str_contains($pendingQuery, 'o.folio = ?')
        && $pendingParams === ['autorizada', 'en_proceso', 1, 7, 'OT-123'] && str_contains($pendingQuery, 'LIMIT 11'), 'D85 alcance, estados, folio y paginación parametrizados');

    require_once "$root/Libraries/Core/Route.php";
    require "$root/Routes/api.php";
    $expectedRoutes = [
        'providers' => ['GET', 'api/v1/service-inventory/warehouses/{id}/providers'],
        'providerDetail' => ['GET', 'api/v1/service-inventory/warehouses/{id}/providers/{providerId}'],
        'index' => ['GET', 'api/v1/service-inventory/movements'],
        'store' => ['POST', 'api/v1/service-inventory/movements'],
        'show' => ['GET', 'api/v1/service-inventory/movements/{id}'],
        'reverse' => ['POST', 'api/v1/service-inventory/movements/{id}/reverse'],
        'stock' => ['GET', 'api/v1/service-inventory/stock'],
        'kardex' => ['GET', 'api/v1/service-inventory/kardex'],
        'orderOutputs' => ['GET', 'api/v1/service-inventory/orders/{id}/outputs'],
        'pendingSupply' => ['GET', 'api/v1/service-inventory/orders/pending-supply'],
    ];
    $registered = [];
    foreach (Libraries\Core\Route::$routes as $route) {
        if (str_starts_with($route['uri'], 'api/v1/service-inventory/') && $route['action'][0] === Controllers\Api\V1\Srv_movimientosController::class) {
            $method = $route['action'][1];
            $registered[$method] = [$route['method'], $route['uri']];
            check($route['middlewares'] === [Middlewares\AuthMiddleware::class] && is_callable([$controller, $method]), "Ruta protegida de $method");
        }
    }
    check($registered === $expectedRoutes, 'Diez rutas de movimientos, proveedores y surtido con verbos y URI correctos');
    echo "OK: almacén movimientos, $checks comprobaciones; sin BD.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
