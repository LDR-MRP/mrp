<?php
namespace Controllers\Api\V1;

use Requests\Srv_catalogos\EstadoRequest;
use Requests\Srv_inventario\AlmacenRequest;
use Requests\Srv_inventario\CentroConsumoRequest;
use Requests\Srv_inventario\ConversionRequest;
use Requests\Srv_inventario\InsumoRequest;
use Requests\Srv_inventario\MotivoRequest;
use Requests\Srv_inventario\NivelRequest;
use Requests\Srv_inventario\ParametroRequest;
use Requests\Srv_inventario\UnidadRequest;
use Requests\Srv_inventario\UsuarioRequest;
use Srv_almacenCatalogoModel;
use Srv_insumoModel;

class Srv_inventarioController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];
    private ?\Srv_almacenesService $warehousesService = null;
    private ?\Srv_insumosService $suppliesService = null;
    private ?\Srv_almacenCatalogosService $catalogsService = null;
    private ?\Srv_permisosService $policy = null;

    public function users()
    {
        return $this->respond('r', fn($data, $user) => $this->warehouseService()->users($data, $user), fn() => new UsuarioRequest($_GET));
    }

    public function warehouses()
    {
        return $this->respond('r', fn($data, $user) => $this->warehouseService()->index($user));
    }

    public function storeWarehouse()
    {
        return $this->respond('w', fn($data, $user) => $this->warehouseService()->save(0, $data, $user), fn() => new AlmacenRequest());
    }

    public function showWarehouse(int|string $id)
    {
        return $this->respond('r', fn($data, $user) => $this->warehouseService()->show($this->positiveId($id, 'idalmacen'), $user));
    }

    public function updateWarehouse(int|string $id)
    {
        return $this->respond('u', fn($data, $user) => $this->warehouseService()->save($this->positiveId($id, 'idalmacen'), $data, $user), fn() => new AlmacenRequest());
    }

    public function warehouseStatus(int|string $id)
    {
        return $this->respond('d', fn($data, $user) => $this->warehouseService()->status($this->positiveId($id, 'idalmacen'), $data['activo'], $user), fn() => new EstadoRequest());
    }

    public function levels(int|string $id)
    {
        return $this->respond('r', fn($data, $user) => $this->warehouseService()->levels($this->positiveId($id, 'idalmacen'), $user));
    }

    public function updateLevel(int|string $id, int|string $insumoid)
    {
        return $this->respond('u', fn($data, $user) => $this->warehouseService()->saveLevel(
            $this->positiveId($id, 'idalmacen'), $this->positiveId($insumoid, 'idinsumo'), $data, $user
        ), fn() => new NivelRequest());
    }

    public function units()
    {
        return $this->respond('r', fn($data, $user) => $this->supplyService()->index(Srv_insumoModel::UNIDAD, $user));
    }

    public function storeUnit()
    {
        return $this->respond('w', fn($data, $user) => $this->supplyService()->save(Srv_insumoModel::UNIDAD, 0, $data, $user), fn() => new UnidadRequest());
    }

    public function updateUnit(int|string $id)
    {
        return $this->respond('u', fn($data, $user) => $this->supplyService()->save(Srv_insumoModel::UNIDAD, $this->positiveId($id, 'idunidad'), $data, $user), fn() => new UnidadRequest());
    }

    public function unitStatus(int|string $id)
    {
        return $this->respond('d', fn($data, $user) => $this->supplyService()->status(Srv_insumoModel::UNIDAD, $this->positiveId($id, 'idunidad'), $data['activo'], $user), fn() => new EstadoRequest());
    }

    public function supplies()
    {
        return $this->respond('r', fn($data, $user) => $this->supplyService()->index(Srv_insumoModel::INSUMO, $user));
    }

    public function storeSupply()
    {
        return $this->respond('w', fn($data, $user) => $this->supplyService()->save(Srv_insumoModel::INSUMO, 0, $data, $user), fn() => new InsumoRequest());
    }

    public function showSupply(int|string $id)
    {
        return $this->respond('r', fn($data, $user) => $this->supplyService()->show($this->positiveId($id, 'idinsumo'), $user));
    }

    public function updateSupply(int|string $id)
    {
        return $this->respond('u', fn($data, $user) => $this->supplyService()->save(Srv_insumoModel::INSUMO, $this->positiveId($id, 'idinsumo'), $data, $user), fn() => new InsumoRequest());
    }

    public function supplyStatus(int|string $id)
    {
        return $this->respond('d', fn($data, $user) => $this->supplyService()->status(Srv_insumoModel::INSUMO, $this->positiveId($id, 'idinsumo'), $data['activo'], $user), fn() => new EstadoRequest());
    }

    public function conversions(int|string $id)
    {
        return $this->respond('r', fn($data, $user) => $this->supplyService()->conversions($this->positiveId($id, 'idinsumo'), $user));
    }

    public function storeConversion(int|string $id)
    {
        return $this->respond('w', fn($data, $user) => $this->supplyService()->saveConversion(
            $this->positiveId($id, 'idinsumo'), 0, $data, $user, true
        ), fn() => new ConversionRequest(true));
    }

    public function updateConversion(int|string $id, int|string $unidadid)
    {
        return $this->respond('u', fn($data, $user) => $this->supplyService()->saveConversion(
            $this->positiveId($id, 'idinsumo'), $this->positiveId($unidadid, 'idunidad'), $data, $user, false
        ), fn() => new ConversionRequest(false));
    }

    public function conversionStatus(int|string $id, int|string $unidadid)
    {
        return $this->respond('d', fn($data, $user) => $this->supplyService()->conversionStatus(
            $this->positiveId($id, 'idinsumo'), $this->positiveId($unidadid, 'idunidad'), $data['activo'], $user
        ), fn() => new EstadoRequest());
    }

    public function consumptionCenters()
    {
        return $this->respond('r', fn($data, $user) => $this->catalogService()->index(Srv_almacenCatalogoModel::CENTRO, $user));
    }

    public function storeConsumptionCenter()
    {
        return $this->respond('w', fn($data, $user) => $this->catalogService()->save(Srv_almacenCatalogoModel::CENTRO, 0, $data, $user), fn() => new CentroConsumoRequest());
    }

    public function updateConsumptionCenter(int|string $id)
    {
        return $this->respond('u', fn($data, $user) => $this->catalogService()->save(Srv_almacenCatalogoModel::CENTRO, $this->positiveId($id, 'idcentro'), $data, $user), fn() => new CentroConsumoRequest());
    }

    public function consumptionCenterStatus(int|string $id)
    {
        return $this->respond('d', fn($data, $user) => $this->catalogService()->status(Srv_almacenCatalogoModel::CENTRO, $this->positiveId($id, 'idcentro'), $data['activo'], $user), fn() => new EstadoRequest());
    }

    public function reasons()
    {
        return $this->respond('r', fn($data, $user) => $this->catalogService()->index(Srv_almacenCatalogoModel::MOTIVO, $user));
    }

    public function storeReason()
    {
        return $this->respond('w', fn($data, $user) => $this->catalogService()->save(Srv_almacenCatalogoModel::MOTIVO, 0, $data, $user), fn() => new MotivoRequest());
    }

    public function reasonStatus(int|string $id)
    {
        return $this->respond('d', fn($data, $user) => $this->catalogService()->status(Srv_almacenCatalogoModel::MOTIVO, $this->positiveId($id, 'idmotivo'), $data['activo'], $user), fn() => new EstadoRequest());
    }

    public function parameters()
    {
        return $this->respond('r', fn($data, $user) => $this->catalogService()->index(Srv_almacenCatalogoModel::PARAMETRO, $user));
    }

    public function updateParameter(string $clave)
    {
        return $this->respond('u', fn($data, $user) => $this->catalogService()->updateParameter($clave, $data, $user), fn() => new ParametroRequest());
    }

    private function warehouseService(): \Srv_almacenesService
    {
        return $this->warehousesService ??= new \Srv_almacenesService();
    }

    private function supplyService(): \Srv_insumosService
    {
        return $this->suppliesService ??= new \Srv_insumosService();
    }

    private function catalogService(): \Srv_almacenCatalogosService
    {
        return $this->catalogsService ??= new \Srv_almacenCatalogosService();
    }

    private function positiveId(int|string $id, string $field): int
    {
        $validated = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validated === false) {
            throw new \InvalidArgumentException(json_encode([$field => 'Identificador no válido.']));
        }
        return $validated;
    }

    private function respond(string $permission, callable $callback, ?callable $makeRequest = null)
    {
        try {
            $user = $this->request['auth_user'];
            $policy = $this->policy ??= new \Srv_permisosService();
            if (!$policy->can($user, $permission, SRV_ALMACEN)) {
                $response = \ServiceResponse::error('No tienes permiso para esta acción.', 403);
            } else {
                $request = $makeRequest === null ? null : $makeRequest();
                $request?->validate();
                $response = $callback($request?->all() ?? [], $user);
            }
        } catch (\InvalidArgumentException $e) {
            $errors = json_decode($e->getMessage(), true);
            $response = \ServiceResponse::validation($errors['errors'] ?? $errors);
        } catch (\Throwable $e) {
            $this->logMessage('Excepción en API de almacén', \LogLevel::CRITICAL, [
                'accion' => 'api_almacen',
                'excepcion' => get_class($e),
                'codigo' => $e->getCode(),
                'archivo' => $e->getFile(),
                'linea' => $e->getLine(),
            ]);
            $response = \ServiceResponse::error('Error interno al procesar la solicitud.', 500);
        }
        return $this->apiResponse($response);
    }
}
