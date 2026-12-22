<?php

abstract class Srv_inventarioCatalogoBaseService
{
    use Loggable;

    private PDO $db;

    protected function __construct(protected Srv_inventarioCatalogoBaseModel $model, protected Srv_permisosService $policy)
    {
        $this->db = $model->getConexion();
    }

    protected function run(array $user, string $permission, string $name, int $id, Closure $operation, int $code = 200, ?Closure $preflight = null): ServiceResponse
    {
        $write = $permission !== 'r';
        $locked = false;
        try {
            if (!$this->policy->can($user, $permission, SRV_ALMACEN)) {
                throw new Exception('No tienes permiso para esta acción.', 403);
            }
            $prepared = $preflight === null ? null : $preflight();
            if ($write) {
                $locked = $this->model->lockCatalog();
                if (!$locked) {
                    throw new Exception('El catálogo está ocupado. Intenta nuevamente.', 409);
                }
                $this->persisted($this->db->beginTransaction());
            }
            $data = $operation($prepared);
            if ($write) {
                $this->persisted($this->db->commit());
            }
            return ServiceResponse::success($data, 'Operación exitosa', $code);
        } catch (Throwable $e) {
            if ($locked && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                $errors = json_decode($e->getMessage(), true);
                return ServiceResponse::validation($errors['errors'] ?? $errors);
            }
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                return ServiceResponse::validation(['clave' => 'Ya existe un registro con esta clave.']);
            }
            $business = $e instanceof Exception && !$e instanceof PDOException && $e->getCode() >= 400 && $e->getCode() <= 409;
            $errorCode = $business ? (int)$e->getCode() : 500;
            $context = $errorCode === 500 ? ['excepcion' => get_class($e), 'archivo' => $e->getFile(), 'linea' => $e->getLine()] : [];
            $this->logMessage(sprintf('Catálogos de almacén %s %s, ID %d, código %d.', static::class, $name, $id, $errorCode),
                $business ? LogLevel::WARNING : LogLevel::ERROR, $context);
            return ServiceResponse::error($business ? $e->getMessage() : 'No se pudo completar la operación.', $errorCode);
        } finally {
            if ($locked) {
                $this->model->unlockCatalog();
            }
        }
    }

    protected function checkPlant(array $user, int $plant): void
    {
        if (!$this->policy->canViewPlant($user, $plant)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    protected function scopedRow(string $table, array $identity, array $user, bool $write = false): array
    {
        // La planta es inmutable. Para escritura se comprueba antes de la transacción;
        // la operación conserva su bloqueo y las comprobaciones de estado existentes.
        $row = $this->find($table, $identity);
        if ($write) {
            $this->checkPlant($user, (int)$row['plantaid']);
        } elseif (!$this->policy->canViewPlant($user, (int)$row['plantaid'])) {
            throw new Exception('Registro no encontrado.', 404);
        }
        return $row;
    }

    protected function request(\Requests $request): array
    {
        $request->validate();
        return $request->all();
    }

    protected function find(string $table, array $identity, bool $lock = false): array
    {
        $row = $this->model->find($table, $identity, $lock);
        if (!$row) {
            throw new Exception('Registro no encontrado.', 404);
        }
        return $row;
    }

    protected function active(string $table, array $identity, string $field): array
    {
        $row = $this->model->find($table, $identity, true);
        if ((int)($row['estado'] ?? 0) !== 2) {
            $this->invalid($field, 'Selecciona un registro activo.');
        }
        return $row;
    }

    protected function unique(string $table, array $data, int $except): void
    {
        if ($this->model->duplicate($table, $data, $except)) {
            $this->invalid('clave', 'La clave ya está registrada.');
        }
    }

    protected function saveRow(string $table, array $identity, array $data, int $actor, bool $create): array
    {
        if ($create) {
            $identity = $this->model->create($table, $identity, $data, $actor);
            $this->persisted($identity);
        } else {
            $this->persisted($this->model->change($table, $identity, $data, $actor));
        }
        $this->persisted($this->model->audit($table, $identity, $create ? AuditAction::CREATED : AuditAction::UPDATED, $actor));
        return $this->present($this->find($table, $identity));
    }

    protected function setStatus(string $table, array $identity, array $row, bool $active, int $actor): array
    {
        $state = $active ? 2 : 1;
        if ((int)$row['estado'] !== $state) {
            $this->persisted($this->model->change($table, $identity, ['estado' => $state], $actor));
            $this->persisted($this->model->audit($table, $identity, $active ? AuditAction::REACTIVATED : AuditAction::DELETED, $actor));
        }
        return $this->present($this->find($table, $identity));
    }

    protected function present(array $row): array
    {
        unset($row['created_by'], $row['created_at'], $row['updated_by'], $row['updated_at']);
        if (isset($row['estado'])) {
            $row['activo'] = (int)$row['estado'] === 2;
        }
        return $row;
    }

    protected function listing(string $table, array $parent = []): array
    {
        return array_map([$this, 'present'], $this->model->rows($table, $parent));
    }

    protected function invalid(string $field, string $message): never
    {
        throw new InvalidArgumentException(json_encode([$field => $message]));
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir el registro.');
        }
    }
}
