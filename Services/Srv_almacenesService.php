<?php

use Requests\Srv_inventario\AlmacenRequest;
use Requests\Srv_inventario\NivelRequest;
use Requests\Srv_inventario\UsuarioRequest;

class Srv_almacenesService extends Srv_inventarioCatalogoBaseService
{
    public function __construct(?Srv_almacenModel $model = null, ?Srv_permisosService $policy = null)
    {
        parent::__construct($model ?? new Srv_almacenModel(), $policy ?? new Srv_permisosService());
    }

    public function index(array $user): ServiceResponse
    {
        return $this->run($user, 'r', fn() => $this->listing(Srv_almacenModel::ALMACEN));
    }

    public function users(array $payload, array $user): ServiceResponse
    {
        return $this->run($user, 'r', function () use ($payload): array {
            $data = $this->request(new UsuarioRequest($payload));
            return array_map(static fn(array $row): array => [
                'id' => (int)$row['id'], 'nombre' => $row['nombre'],
            ], $this->model->users($data['q']));
        });
    }

    public function show(int $id, array $user): ServiceResponse
    {
        return $this->run($user, 'r', fn() => $this->present($this->find(Srv_almacenModel::ALMACEN, ['idalmacen' => $id])));
    }

    public function save(int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, $id === 0 ? 'w' : 'u', function () use ($id, $payload, $user) {
            $table = Srv_almacenModel::ALMACEN;
            $data = $this->request(new AlmacenRequest($payload));
            $identity = $id === 0 ? [] : ['idalmacen' => $id];
            if ($id !== 0) {
                $previous = $this->find($table, $identity, true);
                if ((int)$previous['plantaid'] !== (int)$data['plantaid']) {
                    $this->invalid('plantaid', 'La planta es inmutable.');
                }
            }
            if (!$this->model->activeResponsible((int)$data['responsableid'])) {
                $this->invalid('responsableid', 'Selecciona un usuario activo.');
            }
            $this->unique($table, $data, $id);
            return $this->saveRow($table, $identity, $data, (int)$user['id'], $id === 0);
        }, $id === 0 ? 201 : 200);
    }

    public function status(int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run($user, 'd', function () use ($id, $active, $user) {
            $table = Srv_almacenModel::ALMACEN;
            $identity = ['idalmacen' => $id];
            $row = $this->find($table, $identity, true);
            if (!$active && $this->model->hasStock($id)) {
                throw new Exception('El almacén tiene existencias positivas.', 409);
            }
            return $this->setStatus($table, $identity, $row, $active, (int)$user['id']);
        });
    }

    public function levels(int $id, array $user): ServiceResponse
    {
        return $this->run($user, 'r', function () use ($id) {
            $identity = ['idalmacen' => $id];
            $this->find(Srv_almacenModel::ALMACEN, $identity);
            return $this->listing(Srv_almacenModel::NIVEL, $identity);
        });
    }

    public function saveLevel(int $id, int $supply, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, 'u', function () use ($id, $supply, $payload, $user) {
            $data = $this->request(new NivelRequest($payload));
            $this->active(Srv_almacenModel::ALMACEN, ['idalmacen' => $id], 'idalmacen');
            if (!$this->model->activeSupply($supply)) {
                $this->invalid('idinsumo', 'Selecciona un insumo activo.');
            }
            $identity = ['idalmacen' => $id, 'idinsumo' => $supply];
            $table = Srv_almacenModel::NIVEL;
            $previous = $this->model->find($table, $identity, true);
            return $this->saveRow($table, $identity, $data, (int)$user['id'], !$previous);
        });
    }
}
