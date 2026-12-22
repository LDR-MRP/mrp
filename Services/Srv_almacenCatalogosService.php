<?php

use Requests\Srv_inventario\CentroConsumoRequest;
use Requests\Srv_inventario\MotivoRequest;
use Requests\Srv_inventario\ParametroRequest;

class Srv_almacenCatalogosService extends Srv_inventarioCatalogoBaseService
{
    public const VARIACION = 'SRV_ALMACEN_VARIACION_PCT';

    public function __construct(?Srv_almacenCatalogoModel $model = null, ?Srv_permisosService $policy = null)
    {
        parent::__construct($model ?? new Srv_almacenCatalogoModel(), $policy ?? new Srv_permisosService());
    }

    public function index(string $table, array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, 0, fn() => $this->listing($table,
            $table === Srv_almacenCatalogoModel::CENTRO ? $this->policy->plantScopeFilters($user) : []));
    }

    public function save(string $table, int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, $id === 0 ? 'w' : 'u', __FUNCTION__, $id, function (array $data) use ($table, $id, $user) {
            $identity = $id === 0 ? [] : ['idcentro' => $id];
            if ($id !== 0) {
                $previous = $this->find($table, $identity, true);
                if ((int)$previous['plantaid'] !== (int)$data['plantaid']) {
                    $this->invalid('plantaid', 'La planta es inmutable.');
                }
            }
            $this->unique($table, $data, $id);
            return $this->saveRow($table, $identity, $data, (int)$user['id'], $id === 0);
        }, $id === 0 ? 201 : 200, function () use ($table, $id, $payload, $user) {
            if ($table === Srv_almacenCatalogoModel::MOTIVO && $id !== 0) {
                $this->invalid('clave', 'Los motivos no son editables.');
            }
            if ($table === Srv_almacenCatalogoModel::CENTRO && $id !== 0) {
                $this->scopedRow($table, ['idcentro' => $id], $user, true);
            }
            $data = $this->request(match ($table) {
                Srv_almacenCatalogoModel::CENTRO => new CentroConsumoRequest($payload),
                Srv_almacenCatalogoModel::MOTIVO => new MotivoRequest($payload),
            });
            if ($table === Srv_almacenCatalogoModel::CENTRO) {
                $this->checkPlant($user, (int)$data['plantaid']);
            }
            return $data;
        });
    }

    public function status(string $table, int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run($user, 'd', __FUNCTION__, $id, function () use ($table, $id, $active, $user) {
            $identity = match ($table) {
                Srv_almacenCatalogoModel::CENTRO => ['idcentro' => $id],
                Srv_almacenCatalogoModel::MOTIVO => ['idmotivo' => $id],
            };
            $row = $this->find($table, $identity, true);
            return $this->setStatus($table, $identity, $row, $active, (int)$user['id']);
        }, 200, $table === Srv_almacenCatalogoModel::CENTRO
            ? fn() => $this->scopedRow($table, ['idcentro' => $id], $user, true) : null);
    }

    public function updateParameter(string $key, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, 'u', __FUNCTION__, 0, function () use ($key, $payload, $user) {
            if ($key !== self::VARIACION) {
                throw new Exception('Parámetro no encontrado.', 404);
            }
            $data = $this->request(new ParametroRequest($payload));
            $table = Srv_almacenCatalogoModel::PARAMETRO;
            $identity = ['clave' => $key];
            $this->find($table, $identity, true);
            return $this->saveRow($table, $identity, $data, (int)$user['id'], false);
        });
    }
}
