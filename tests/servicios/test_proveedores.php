<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
foreach (['AuditAction', 'LogLevel'] as $file) { require_once "$root/Enums/$file.php"; }
foreach (['Auditable', 'ServiceResponse', 'ApiResponser', 'Requests'] as $file) { require_once "$root/Libraries/Core/$file.php"; }
const SRV_CATALOGOS = 210;
trait Loggable {}
class Mysql {}
class Srv_permisosService {
    public function can(array $user, string $permission, ?int $module = null): bool { return $module === SRV_CATALOGOS; }
}
require_once "$root/Models/Srv_proveedorModel.php";
require_once "$root/Services/Srv_proveedoresService.php";
require_once "$root/Controllers/Api/V1/Srv_catalogosController.php";

class ProviderPDO extends PDO
{
    public array $rows = [];
    public array $audit = [];
    private ?array $snapshot = null;
    public function __construct() {}
    public function beginTransaction(): bool { $this->snapshot = [$this->rows, $this->audit]; return true; }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; return true; }
    public function rollBack(): bool { [$this->rows, $this->audit] = $this->snapshot; $this->snapshot = null; return true; }
}
class ProviderFake extends Srv_proveedorModel
{
    public bool $available = true;
    public bool $locked = false;
    public bool $failAudit = false;
    public function __construct(private ProviderPDO $db) {}
    public function getConexion(): PDO { return $this->db; }
    public function lockCatalog(): bool { return $this->locked = $this->available; }
    public function unlockCatalog(): void {
        if ($this->db->inTransaction()) { throw new LogicException('Liberación antes del commit.'); }
        $this->locked = false;
    }
    public function rows(string $table): array { return array_values($this->db->rows[$table] ?? []); }
    public function find(string $table, int $id, bool $lock = false): array|false { return $this->db->rows[$table][$id] ?? false; }
    public function duplicateRfc(string $rfc, int $except): bool {
        if (!$this->locked || !$this->db->inTransaction()) { throw new LogicException('RFC sin bloqueo.'); }
        foreach ($this->rows(self::PROVEEDOR) as $row) {
            if ($row['rfc'] === $rfc && $row['idproveedor'] !== $except) { return true; }
        }
        return false;
    }
    public function hasActiveProviders(int $type): bool {
        foreach ($this->rows(self::PROVEEDOR) as $row) {
            if ($row['idtipo_proveedor'] === $type && $row['estado'] === 2) { return true; }
        }
        return false;
    }
    public function typeNameExists(string $name, int $except): bool { return false; }
    public function keyExists(string $key): bool { return false; }
    public function nextOrder(): int { return 1; }
    public function save(string $table, int $id, array $data, int $actor): int {
        $id = $id ?: count($this->rows($table)) + 1;
        $pk = $table === self::TIPO ? 'idtipo_proveedor' : 'idproveedor';
        $this->db->rows[$table][$id] = array_replace($this->find($table, $id) ?: ['estado' => 2], $data, [$pk => $id]);
        return $id;
    }
    public function setActive(string $table, int $id, bool $active, int $actor): bool { $this->db->rows[$table][$id]['estado'] = $active ? 2 : 1; return true; }
    public function audit(string $table, int $id, AuditAction $action, int $actor): bool {
        if ($this->failAudit) { throw new RuntimeException('Detalle interno ficticio ABC990101AA1'); }
        $this->db->audit[] = [$table, $id, $action, $actor];
        return true;
    }
}
class ProviderServiceTest extends Srv_proveedoresService
{
    public array $messages = [];
    public function __construct(private ProviderPDO $testDb, ProviderFake $model) { parent::__construct($model); }
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void {
        $this->messages[] = ['message' => $message, 'level' => $level, 'context' => $context, 'transaction' => $this->testDb->inTransaction()];
    }
}
class ProviderControllerTest extends Controllers\Api\V1\Srv_catalogosController
{
    public function apiResponse(ServiceResponse $response) { return $response; }
}

$checks = 0;
function check(bool $ok, string $message): void {
    global $checks;
    $checks++;
    if (!$ok) { throw new RuntimeException($message); }
}
try {
    $db = new ProviderPDO();
    $model = new ProviderFake($db);
    $service = new ProviderServiceTest($db, $model);
    $user = ['id' => 7];
    $type = Srv_proveedorModel::TIPO;
    $provider = Srv_proveedorModel::PROVEEDOR;
    check($service->save($type, 0, ['nombre' => 'Pintura'], $user)->code === 201, 'Alta tipo');
    $save = fn($rfc) => $service->save($provider, 0, ['idtipo_proveedor' => 1, 'razon_social' => 'Ejemplo', 'rfc' => $rfc], $user);
    check($save('xaxx010101000')->code === 201 && $save('XAXX010101000')->code === 201, 'RFC genérico nacional');
    check($save('XEXX010101000')->code === 201 && $save('XEXX010101000')->code === 201, 'RFC genérico extranjero');
    check($save('ABC990101AA1')->code === 201, 'RFC normal');
    check($save('abc990101aa1')->code === 409, 'RFC repetido');
    check(end($service->messages) === ['message' => 'Proveedores save, ID 0, código 409.', 'level' => LogLevel::WARNING,
        'context' => [], 'transaction' => false], 'Conflicto registrado después del rollback sin RFC ni payload');
    check($service->show($provider, 99, $user)->code === 404 && end($service->messages) === [
        'message' => 'Proveedores show, ID 99, código 404.', 'level' => LogLevel::WARNING,
        'context' => [], 'transaction' => false], 'Consulta inexistente registra operación e ID');
    $logs = count($service->messages);
    check($save('')->code === 422 && $save('ABC991332AA1')->code === 422, 'RFC inválido');
    check(count($service->messages) === $logs, '422 no genera log');
    $before = [$db->rows, $db->audit];
    $model->failAudit = true;
    check($save('DEF990101AA1')->code === 500 && [$db->rows, $db->audit] === $before, 'Falla de auditoría revierte el alta');
    check(end($service->messages) === ['message' => 'Proveedores save, ID 0, código 500.', 'level' => LogLevel::ERROR,
        'context' => [], 'transaction' => false], 'Error registrado sin detalle de excepción ni datos sensibles');
    $model->failAudit = false;
    check($service->status($type, 1, false, $user)->code === 409, 'Tipo con proveedores activos');
    check(!$model->locked && !$db->inTransaction(), 'Libera bloqueo y transacción');
    $model->available = false;
    check($save('DEF990101AA1')->code === 409, 'Timeout de bloqueo');
    $model->available = true;
    foreach (range(1, 5) as $id) { check($service->status($provider, $id, false, $user)->success, 'Baja proveedor'); }
    check($service->status($type, 1, false, $user)->success, 'Baja tipo sin activos');
    check($service->status($provider, 1, true, $user)->code === 422, 'Tipo inactivo');
    $controller = new ProviderControllerTest();
    $controller->request = ['auth_user' => $user];
    (new ReflectionProperty(Controllers\Api\V1\Srv_catalogosController::class, 'proveedoresService'))->setValue($controller, $service);
    foreach ([$controller->providerTypes(), $controller->providers()] as $response) {
        check($response->success && !preg_match('/"(salario_neto|tarifa_hora)"\s*:/', json_encode($response->data)), 'Catálogo sin salarios ni tarifas');
    }
    echo "OK: proveedores, $checks comprobaciones; sin BD.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
