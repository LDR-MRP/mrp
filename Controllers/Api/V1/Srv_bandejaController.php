<?php
namespace Controllers\Api\V1;

use Requests\Srv_bandeja as BandejaRequests;

class Srv_bandejaController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];
    private ?\Srv_bandejaService $bandejaService = null;

    public function index()
    {
        return $this->respond(fn() => $this->bandeja()->index($this->request['auth_user']));
    }

    public function start(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->bandeja()->start($id, $this->request['auth_user'], $payload),
            fn() => new BandejaRequests\MarcaExtraRequest()
        );
    }

    public function switchToOvertime(int $id)
    {
        return $this->respond(fn() => $this->bandeja()->switchToOvertime($id, $this->request['auth_user']));
    }

    public function pause(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->bandeja()->pause($id, $payload, $this->request['auth_user']),
            fn() => new BandejaRequests\AvanceRequest()
        );
    }

    public function hold(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->bandeja()->hold($id, $payload, $this->request['auth_user']),
            fn() => new BandejaRequests\EsperaRequest()
        );
    }

    public function resume(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->bandeja()->resume($id, $payload, $this->request['auth_user']),
            fn() => new BandejaRequests\MarcaExtraRequest()
        );
    }

    public function finish(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->bandeja()->finish($id, $payload, $this->request['auth_user']),
            fn() => new BandejaRequests\AvanceRequest(true)
        );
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

    private function bandeja(): \Srv_bandejaService
    {
        return $this->bandejaService ??= new \Srv_bandejaService();
    }
}
