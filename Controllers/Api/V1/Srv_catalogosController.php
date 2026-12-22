<?php
namespace Controllers\Api\V1;

use Requests\Srv_catalogos as CatalogoRequests;

class Srv_catalogosController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];
    private ?\Srv_catalogosService $catalogosService = null;
    private ?\Srv_proveedoresService $proveedoresService = null;

    public function index()
    {
        return $this->respond(fn() => $this->catalogs()->index($this->request['auth_user']));
    }

    public function show(int $id)
    {
        return $this->respond(fn() => $this->catalogs()->show($id, $this->request['auth_user']));
    }

    public function storeType()
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->storeType($payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\TipoRequest()
        );
    }

    public function updateType(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->updateType($id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\TipoRequest()
        );
    }

    public function typeStatus(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->typeStatus($id, $payload['activo'], $this->request['auth_user']),
            fn() => new CatalogoRequests\EstadoRequest()
        );
    }

    public function storeField(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->storeField($id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\CampoRequest(true)
        );
    }

    public function updateField(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->updateField($id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\CampoRequest(false)
        );
    }

    public function fieldStatus(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->fieldStatus($id, $payload['activo'], $this->request['auth_user']),
            fn() => new CatalogoRequests\EstadoRequest()
        );
    }

    public function storeChecklistItem(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->storeChecklistItem($id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\ReactivoRequest(true)
        );
    }

    public function updateChecklistItem(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->updateChecklistItem($id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\ReactivoRequest(false)
        );
    }

    public function checklistStatus(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->catalogs()->checklistStatus($id, $payload['activo'], $this->request['auth_user']),
            fn() => new CatalogoRequests\EstadoRequest()
        );
    }

    public function providerTypes()
    {
        return $this->respond(fn() => $this->suppliers()->index(\Srv_proveedorModel::TIPO, $this->request['auth_user']));
    }

    public function showProviderType(int $id)
    {
        return $this->respond(fn() => $this->suppliers()->show(\Srv_proveedorModel::TIPO, $id, $this->request['auth_user']));
    }

    public function storeProviderType()
    {
        return $this->respond(fn(array $payload) => $this->suppliers()->save(\Srv_proveedorModel::TIPO, 0, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\TipoRequest());
    }

    public function updateProviderType(int $id)
    {
        return $this->respond(fn(array $payload) => $this->suppliers()->save(\Srv_proveedorModel::TIPO, $id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\TipoRequest());
    }

    public function providerTypeStatus(int $id)
    {
        return $this->respond(fn(array $payload) => $this->suppliers()->status(\Srv_proveedorModel::TIPO, $id, $payload['activo'], $this->request['auth_user']),
            fn() => new CatalogoRequests\EstadoRequest());
    }

    public function providers()
    {
        return $this->respond(fn() => $this->suppliers()->index(\Srv_proveedorModel::PROVEEDOR, $this->request['auth_user']));
    }

    public function showProvider(int $id)
    {
        return $this->respond(fn() => $this->suppliers()->show(\Srv_proveedorModel::PROVEEDOR, $id, $this->request['auth_user']));
    }

    public function storeProvider()
    {
        return $this->respond(fn(array $payload) => $this->suppliers()->save(\Srv_proveedorModel::PROVEEDOR, 0, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\ProveedorRequest());
    }

    public function updateProvider(int $id)
    {
        return $this->respond(fn(array $payload) => $this->suppliers()->save(\Srv_proveedorModel::PROVEEDOR, $id, $payload, $this->request['auth_user']),
            fn() => new CatalogoRequests\ProveedorRequest());
    }

    public function providerStatus(int $id)
    {
        return $this->respond(fn(array $payload) => $this->suppliers()->status(\Srv_proveedorModel::PROVEEDOR, $id, $payload['activo'], $this->request['auth_user']),
            fn() => new CatalogoRequests\EstadoRequest());
    }

    private function suppliers(): \Srv_proveedoresService
    {
        return $this->proveedoresService ??= new \Srv_proveedoresService();
    }

    private function respond(callable $callback, ?callable $makeRequest = null)
    {
        try {
            $request = $makeRequest === null ? null : $makeRequest();
            $request?->validate();
            $response = $callback($request?->all() ?? []);
        } catch (\InvalidArgumentException $e) {
            // Requests envuelve los errores en 'errors'; los servicios entregan el mapa directamente.
            $errors = json_decode($e->getMessage(), true);
            $response = \ServiceResponse::validation($errors['errors'] ?? $errors);
        } catch (\Throwable $e) {
            $this->logMessage($e, \LogLevel::CRITICAL);
            $response = \ServiceResponse::error('Error interno al procesar la solicitud.', 500);
        }
        return $this->apiResponse($response);
    }

    private function catalogs(): \Srv_catalogosService
    {
        return $this->catalogosService ??= new \Srv_catalogosService();
    }
}
