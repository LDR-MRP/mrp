<?php

class Srv_proveedoresService
{
    use Loggable;

    private Srv_proveedorModel $model;
    private Srv_permisosService $policy;
    private PDO $db;

    public function __construct(?Srv_proveedorModel $model = null, ?Srv_permisosService $policy = null)
    {
        $this->model = $model ?? new Srv_proveedorModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->db = $this->model->getConexion();
    }

    public function index(string $table, array $user): ServiceResponse
    {
        return $this->run($user, 'r', fn() => array_map([$this, 'present'], $this->model->rows($table)));
    }

    public function show(string $table, int $id, array $user): ServiceResponse
    {
        return $this->run($user, 'r', fn() => $this->present($this->find($table, $id)));
    }

    public function save(string $table, int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, $id === 0 ? 'w' : 'u', function () use ($table, $id, $payload, $user) {
            $previous = $id ? $this->find($table, $id, true) : null;
            if ($table === Srv_proveedorModel::TIPO) {
                if ($this->model->typeNameExists($payload['nombre'], $id)) {
                    throw new Exception('Ya existe un tipo de proveedor con ese nombre.', 409);
                }
                if (!$id) {
                    $payload['clave'] = $this->newKey($payload['nombre']);
                    $payload['orden'] ??= $this->model->nextOrder();
                }
            } else {
                $payload['rfc'] = $this->rfc($payload['rfc'] ?? null, $id);
                $this->activeType((int)$payload['idtipo_proveedor']);
            }
            $saved = $this->model->save($table, $id, $payload, (int)$user['id']);
            $this->persisted($saved);
            $this->persisted($this->model->audit($table, $saved, $previous ? AuditAction::UPDATED : AuditAction::CREATED, (int)$user['id']));
            return $this->present($this->find($table, $saved));
        }, true, $id === 0 ? 201 : 200);
    }

    public function status(string $table, int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run($user, 'd', function () use ($table, $id, $active, $user) {
            $row = $this->find($table, $id, true);
            if ($table === Srv_proveedorModel::TIPO && !$active && $this->model->hasActiveProviders($id)) {
                throw new Exception('El tipo tiene proveedores activos.', 409);
            }
            if ($table === Srv_proveedorModel::PROVEEDOR && $active) {
                $this->activeType((int)$row['idtipo_proveedor']);
                $this->rfc($row['rfc'], $id);
            }
            if ((int)$row['estado'] !== ($active ? 2 : 1)) {
                $this->persisted($this->model->setActive($table, $id, $active, (int)$user['id']));
                $this->persisted($this->model->audit($table, $id, $active ? AuditAction::REACTIVATED : AuditAction::DELETED, (int)$user['id']));
            }
            return $this->present($this->find($table, $id));
        }, true);
    }

    private function rfc(mixed $value, int $id): string
    {
        $rfc = is_string($value) ? mb_strtoupper(trim($value), 'UTF-8') : '';
        if (!preg_match('/^[A-ZÑ&]{3,4}([0-9]{2})([0-9]{2})([0-9]{2})[A-Z0-9]{3}$/uD', $rfc, $date)
            || !checkdate((int)$date[2], (int)$date[3], 2000 + (int)$date[1])) {
            throw new InvalidArgumentException(json_encode(['rfc' => 'RFC obligatorio con formato válido.']));
        }
        if (!in_array($rfc, ['XAXX010101000', 'XEXX010101000'], true) && $this->model->duplicateRfc($rfc, $id)) {
            throw new Exception('El RFC ya está registrado.', 409);
        }
        return $rfc;
    }

    private function newKey(string $name): string
    {
        $base = strtr(mb_strtolower($name), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u']);
        $base = trim(preg_replace('/[^a-z0-9]+/', '_', $base), '_');
        if ($base === '') {
            throw new InvalidArgumentException(json_encode(['nombre' => 'Debe incluir letras o números.']));
        }
        $base = substr($base, 0, 20);
        $key = $base;
        for ($n = 2; $this->model->keyExists($key); $n++) {
            $suffix = "_$n";
            $key = substr($base, 0, 20 - strlen($suffix)) . $suffix;
        }
        return $key;
    }

    private function activeType(int $id): void
    {
        if ((int)($this->model->find(Srv_proveedorModel::TIPO, $id, true)['estado'] ?? 0) !== 2) {
            throw new InvalidArgumentException(json_encode(['idtipo_proveedor' => 'Selecciona un tipo de proveedor activo.']));
        }
    }

    private function find(string $table, int $id, bool $lock = false): array
    {
        $row = $this->model->find($table, $id, $lock);
        if (!$row) {
            throw new Exception('Registro no encontrado.', 404);
        }
        return $row;
    }

    private function present(array $row): array
    {
        $data = array_intersect_key($row, array_flip(['idtipo_proveedor', 'idproveedor', 'clave', 'nombre', 'descripcion', 'orden', 'razon_social', 'rfc', 'contacto', 'telefono', 'correo']));
        return $data + ['activo' => (int)$row['estado'] === 2];
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir el registro.');
        }
    }

    private function run(array $user, string $permission, Closure $operation, bool $write = false, int $code = 200): ServiceResponse
    {
        $locked = false;
        try {
            if (!$this->policy->can($user, $permission, SRV_CATALOGOS)) {
                throw new Exception('No tienes permiso para esta acción.', 403);
            }
            if ($write) {
                $locked = $this->model->lockCatalog();
                if (!$locked) {
                    throw new Exception('El catálogo de proveedores está ocupado. Intenta nuevamente.', 409);
                }
                $this->persisted($this->db->beginTransaction());
            }
            $data = $operation();
            if ($write) {
                $this->persisted($this->db->commit());
            }
            return ServiceResponse::success($data, 'Operación exitosa', $code);
        } catch (Throwable $e) {
            if ($write && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                return ServiceResponse::validation($e->getMessage());
            }
            $business = !$e instanceof PDOException && in_array($e->getCode(), [403, 404, 409], true);
            return ServiceResponse::error($business ? $e->getMessage() : 'No se pudo completar la operación.', $business ? $e->getCode() : 500);
        } finally {
            if ($locked) {
                $this->model->unlockCatalog();
            }
        }
    }
}
