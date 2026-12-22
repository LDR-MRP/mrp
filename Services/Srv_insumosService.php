<?php

use Requests\Srv_inventario\UnidadRequest;
use Requests\Srv_inventario\InsumoRequest;
use Requests\Srv_inventario\ConversionRequest;

class Srv_insumosService extends Srv_inventarioCatalogoBaseService
{
    public function __construct(?Srv_insumoModel $model = null, ?Srv_permisosService $policy = null)
    {
        parent::__construct($model ?? new Srv_insumoModel(), $policy ?? new Srv_permisosService());
    }

    public function index(string $table, array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, 0, fn() => $this->listing($table));
    }

    public function show(int $id, array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, $id, fn() => $this->present($this->find(Srv_insumoModel::INSUMO, ['idinsumo' => $id])));
    }

    public function save(string $table, int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, $id === 0 ? 'w' : 'u', __FUNCTION__, $id, function () use ($table, $id, $payload, $user) {
            $isSupply = $table === Srv_insumoModel::INSUMO;
            $request = match ($table) {
                Srv_insumoModel::INSUMO => new InsumoRequest($payload),
                Srv_insumoModel::UNIDAD => new UnidadRequest($payload),
            };
            $data = $this->request($request);
            $identity = $id === 0 ? [] : [$isSupply ? 'idinsumo' : 'idunidad' => $id];
            $previous = $id === 0 ? null : $this->find($table, $identity, true);
            $this->unique($table, $data, $id);
            if ($isSupply) {
                $unit = (int)$data['idunidad'];
                if ($previous && (int)$previous['idunidad'] !== $unit) {
                    if ($this->model->hasConversionsOrLevels($id)) {
                        throw new Exception('Elimina sus conversiones y niveles antes de cambiar la unidad base', 409);
                    }
                    if ($this->model->hasMovements($id)) {
                        throw new Exception('El insumo tiene movimientos y su unidad base no puede cambiar.', 409);
                    }
                }
                $this->active(Srv_insumoModel::UNIDAD, ['idunidad' => $unit], 'idunidad');
            }
            return $this->saveRow($table, $identity, $data, (int)$user['id'], $id === 0);
        }, $id === 0 ? 201 : 200);
    }

    public function status(string $table, int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run($user, 'd', __FUNCTION__, $id, function () use ($table, $id, $active, $user) {
            $identity = match ($table) {
                Srv_insumoModel::UNIDAD => ['idunidad' => $id],
                Srv_insumoModel::INSUMO => ['idinsumo' => $id],
            };
            $row = $this->find($table, $identity, true);
            if ($table === Srv_insumoModel::UNIDAD && !$active && $this->model->unitInUse($id)) {
                throw new Exception('La unidad está en uso por insumos o conversiones activas.', 409);
            }
            if ($table === Srv_insumoModel::INSUMO && !$active && $this->model->hasStock($id)) {
                throw new Exception('El insumo tiene existencias positivas.', 409);
            }
            if ($table === Srv_insumoModel::INSUMO && $active) {
                $this->active(Srv_insumoModel::UNIDAD, ['idunidad' => (int)$row['idunidad']], 'idunidad');
            }
            return $this->setStatus($table, $identity, $row, $active, (int)$user['id']);
        });
    }

    public function conversions(int $id, array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, $id, function () use ($id) {
            $identity = ['idinsumo' => $id];
            $this->find(Srv_insumoModel::INSUMO, $identity);
            return $this->listing(Srv_insumoModel::CONVERSION, $identity);
        });
    }

    public function saveConversion(int $id, int $unit, array $payload, array $user, bool $create): ServiceResponse
    {
        return $this->run($user, $create ? 'w' : 'u', __FUNCTION__, $id, function () use ($id, $unit, $payload, $user, $create) {
            $data = $this->request(new ConversionRequest($create, $payload));
            $unit = $create ? (int)$data['idunidad'] : $unit;
            $this->validateConversion($id, $unit);
            $identity = ['idinsumo' => $id, 'idunidad' => $unit];
            $table = Srv_insumoModel::CONVERSION;
            if ($create) {
                if ($this->model->conversionExists($id, $unit)) {
                    $this->invalid('idunidad', 'La conversión ya está registrada.');
                }
            } else {
                $this->find($table, $identity, true);
            }
            return $this->saveRow($table, $identity, ['factor' => $data['factor']], (int)$user['id'], $create);
        }, $create ? 201 : 200);
    }

    public function conversionStatus(int $id, int $unit, bool $active, array $user): ServiceResponse
    {
        return $this->run($user, 'd', __FUNCTION__, $id, function () use ($id, $unit, $active, $user) {
            $identity = ['idinsumo' => $id, 'idunidad' => $unit];
            $table = Srv_insumoModel::CONVERSION;
            if ($active) {
                $this->validateConversion($id, $unit);
            }
            return $this->setStatus($table, $identity, $this->find($table, $identity, true), $active, (int)$user['id']);
        });
    }

    private function validateConversion(int $id, int $unit): void
    {
        $supply = $this->active(Srv_insumoModel::INSUMO, ['idinsumo' => $id], 'idinsumo');
        if ((int)$supply['idunidad'] === $unit) {
            $this->invalid('idunidad', 'La unidad alterna debe ser distinta de la base.');
        }
        $this->active(Srv_insumoModel::UNIDAD, ['idunidad' => $unit], 'idunidad');
    }
}
