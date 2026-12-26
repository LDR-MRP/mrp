<?php

use Requests\Srv_ordenes\ProveedorBusquedaRequest;

class Srv_proveedorMrpService
{
    use Loggable;

    public function __construct(
        private ?Srv_proveedorMrpModel $model = null,
        private ?Srv_permisosService $policy = null,
        private ?Srv_ordenModel $orders = null,
        private ?Srv_movimientoModel $movements = null
    ) {
        $this->policy ??= new Srv_permisosService();
    }

    /** Campos de originales y adicionales; solo el alcance original admite proveedor pendiente. */
    public static function executorFields(array $row, int $plantId, bool $required, ?Srv_proveedorMrpModel $model = null): array
    {
        $type = $row['tipo_ejecutor'] ?? 'tecnico';
        if (!in_array($type, ['tecnico', 'proveedor'], true)) {
            throw new InvalidArgumentException(json_encode(['tipo_ejecutor' => 'Selecciona técnico o proveedor.']));
        }
        $value = $row['idproveedor_mrp'] ?? null;
        if ($type === 'tecnico') {
            if ($value !== null) {
                throw new InvalidArgumentException(json_encode(['idproveedor_mrp' => 'Una actividad interna no tiene proveedor.']));
            }
            return ['tipo_ejecutor' => 'tecnico'];
        }
        if (isset($row['tecnicoid']) || isset($row['tarifa_hora']) || isset($row['idhistorial_tarifa'])
            || isset($row['tarifa_asignada_at']) || isset($row['horas_reales'])
            || (isset($row['horas_estimadas']) && (!is_numeric($row['horas_estimadas']) || (float)$row['horas_estimadas'] !== 0.0))) {
            throw new InvalidArgumentException(json_encode(['idproveedor_mrp' => 'Una actividad de proveedor no tiene técnico, tarifa ni horas.']));
        }
        $id = null;
        if ($required || $value !== null) {
            $provider = self::requireEligible($value, $plantId, $model);
            $id = (string)$provider['id'];
        }
        return ['tipo_ejecutor' => 'proveedor', 'idproveedor_mrp' => $id, 'horas_estimadas' => '0.00'];
    }

    public static function requireEligible(mixed $value, int $plantId, ?Srv_proveedorMrpModel $model = null): array
    {
        $id = Srv_proveedorMrpModel::normalizeId($value);
        if ($id === null) {
            throw new InvalidArgumentException(json_encode(['idproveedor_mrp' => 'Selecciona un proveedor.']));
        }
        $provider = ($model ?? new Srv_proveedorMrpModel())->findEligible($id, $plantId);
        if (!$provider) {
            throw new InvalidArgumentException(json_encode(['idproveedor_mrp' => 'El proveedor no es elegible para la planta.']));
        }
        return $provider;
    }

    public function forOrder(int|string $orderId, array $user, array $query, int|string|null $providerId = null): ServiceResponse
    {
        return $this->run($user, SRV_ORDENES, $orderId, function (int $id) use ($user, $query, $providerId): array {
            $order = ($this->orders ??= new Srv_ordenModel())->get($id);
            if (!$order || !$this->policy->canView($user, $order)) {
                throw new Exception('Orden no encontrada.', 404);
            }
            return $this->lookup((int)$order['plantaid'], $query, $providerId);
        });
    }

    public function forWarehouse(int|string $warehouseId, array $user, array $query, int|string|null $providerId = null): ServiceResponse
    {
        return $this->run($user, SRV_ALMACEN, $warehouseId, function (int $id) use ($user, $query, $providerId): array {
            $warehouse = ($this->movements ??= new Srv_movimientoModel())->catalog('almacen', $id);
            if (!$warehouse || (int)$warehouse['estado'] === 0 || !$this->policy->canViewPlant($user, (int)$warehouse['plantaid'])) {
                throw new Exception('Almacén no encontrado.', 404);
            }
            return $this->lookup((int)$warehouse['plantaid'], $query, $providerId);
        });
    }

    private function lookup(int $plantId, array $query, int|string|null $providerId): array
    {
        if ($plantId < 1) {
            throw new Exception('Planta no encontrada.', 404);
        }
        if ($providerId !== null) {
            $id = Srv_proveedorMrpModel::normalizeId($providerId);
            if ($id === null) {
                throw new InvalidArgumentException(json_encode(['idproveedor_mrp' => 'Identificador de proveedor no válido.']));
            }
            $detail = ($this->model ??= new Srv_proveedorMrpModel())->detail($id, $plantId);
            if (!$detail) {
                throw new Exception('Proveedor no encontrado.', 404);
            }
            return $detail;
        }
        $request = new ProveedorBusquedaRequest($query);
        $request->validate();
        $search = $request->all()['q'];
        $model = $this->model ??= new Srv_proveedorMrpModel();
        return $search === '' ? $model->frequent($plantId) : $model->search($search, $plantId);
    }

    private function run(array $user, int $module, int|string $contextId, Closure $operation): ServiceResponse
    {
        try {
            if (!$this->policy->can($user, 'r', $module)) {
                throw new Exception('No tienes permiso para esta acción.', 403);
            }
            $id = filter_var($contextId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new InvalidArgumentException(json_encode(['id' => 'Identificador no válido.']));
            }
            return ServiceResponse::success($operation($id));
        } catch (InvalidArgumentException $e) {
            $errors = json_decode($e->getMessage(), true);
            return ServiceResponse::validation($errors['errors'] ?? $errors);
        } catch (PDOException | Error $e) {
            return $this->technicalError($module, $e);
        } catch (Exception $e) {
            $code = $e->getCode();
            if ($code < 400 || $code > 409) {
                return $this->technicalError($module, $e);
            }
            $this->logMessage(sprintf('Consulta de proveedores MRP, módulo %d, código %d.', $module, $code), LogLevel::WARNING);
            return ServiceResponse::error($e->getMessage(), $code);
        }
    }

    private function technicalError(int $module, Throwable $e): ServiceResponse
    {
        $this->logMessage(sprintf('Consulta de proveedores MRP, módulo %d, código 500.', $module), LogLevel::ERROR, [
            'excepcion' => get_class($e), 'archivo' => $e->getFile(), 'linea' => $e->getLine(),
        ]);
        return ServiceResponse::error('No se pudo completar la consulta de proveedores.', 500);
    }
}
