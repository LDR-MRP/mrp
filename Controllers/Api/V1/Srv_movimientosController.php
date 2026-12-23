<?php
namespace Controllers\Api\V1;

use Requests\Srv_inventario\ConsultaMovimientoRequest;
use Requests\Srv_inventario\MovimientoRequest;
use Requests\Srv_inventario\ReversoRequest;

class Srv_movimientosController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];
    private ?\Srv_proveedorMrpService $proveedorMrpService = null;

    public function __construct(private ?\Srv_movimientosService $service = null, private ?\Srv_permisosService $policy = null) {}

    public function index()
    {
        return $this->respond('r', fn($service, $user) => $service->index($user, new ConsultaMovimientoRequest('movements', $_GET)));
    }

    public function store()
    {
        return $this->respond('w', fn($service, $user) => $service->store($user, new MovimientoRequest()));
    }

    public function show(int|string $id)
    {
        return $this->respond('r', fn($service, $user) => $service->show($user, $this->positiveId($id)));
    }

    public function reverse(int|string $id)
    {
        return $this->respond('u', fn($service, $user) => $service->reverse($user, $this->positiveId($id), new ReversoRequest()));
    }

    public function stock()
    {
        return $this->respond('r', fn($service, $user) => $service->stock($user, new ConsultaMovimientoRequest('stock', $_GET)));
    }

    public function kardex()
    {
        return $this->respond('r', fn($service, $user) => $service->kardex($user, new ConsultaMovimientoRequest('kardex', $_GET)));
    }

    public function orderOutputs(int|string $id)
    {
        return $this->respond('r', fn($service, $user) => $service->orderOutputs($user, $this->positiveId($id, 'idorden')));
    }

    public function pendingSupply()
    {
        return $this->respond('r', fn($service, $user) => $service->pendingSupply($user, new ConsultaMovimientoRequest('pending-supply', $_GET)));
    }

    public function providers(int|string $id)
    {
        return $this->apiResponse(($this->proveedorMrpService ??= new \Srv_proveedorMrpService(null, $this->policy))
            ->forWarehouse($id, $this->request['auth_user'], ['q' => $_GET['q'] ?? '']));
    }

    public function providerDetail(int|string $id, string $providerId)
    {
        return $this->apiResponse(($this->proveedorMrpService ??= new \Srv_proveedorMrpService(null, $this->policy))
            ->forWarehouse($id, $this->request['auth_user'], [], $providerId));
    }

    private function positiveId(int|string $id, string $field = 'iddocumento'): int
    {
        $validated = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validated === false) {
            throw new \InvalidArgumentException(json_encode([$field => 'Identificador no válido.']));
        }
        return $validated;
    }

    private function respond(string $permission, callable $callback)
    {
        try {
            $user = $this->request['auth_user'];
            $policy = $this->policy ??= new \Srv_permisosService();
            if (!$policy->can($user, $permission, SRV_ALMACEN)) {
                $response = \ServiceResponse::error('No tienes permiso para esta acción.', 403);
            } else {
                $service = $this->service ??= new \Srv_movimientosService(null, $policy);
                $response = $callback($service, $user);
            }
        } catch (\InvalidArgumentException $e) {
            $errors = json_decode($e->getMessage(), true);
            $response = \ServiceResponse::validation($errors['errors'] ?? $errors);
        } catch (\Throwable $e) {
            $this->logMessage('Excepción en API de movimientos de almacén', \LogLevel::CRITICAL, [
                'accion' => 'api_movimientos_almacen', 'excepcion' => get_class($e),
                'codigo' => $e->getCode(), 'archivo' => $e->getFile(), 'linea' => $e->getLine(),
            ]);
            $response = \ServiceResponse::error('Error interno al procesar la solicitud.', 500);
        }
        return $this->apiResponse($response);
    }
}
