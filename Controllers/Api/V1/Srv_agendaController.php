<?php
namespace Controllers\Api\V1;

use Requests\Srv_agenda as AgendaRequests;
use Requests\Srv_catalogos\EstadoRequest;

class Srv_agendaController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];
    private ?\Srv_agendaService $agendaService = null;
    private ?\Srv_lugaresService $lugaresService = null;
    private ?\Srv_tramosService $tramosService = null;

    public function index()
    {
        return $this->respond(
            fn(array $payload) => $this->agenda()->index($payload, $this->request['auth_user']),
            fn() => new AgendaRequests\PeriodoRequest()
        );
    }

    public function pending()
    {
        return $this->respond(fn() => $this->agenda()->pending($this->request['auth_user']));
    }

    public function catalogs()
    {
        return $this->respond(
            fn(array $payload) => $this->agenda()->catalogs($payload, $this->request['auth_user']),
            fn() => new AgendaRequests\PlantaRequest()
        );
    }

    public function history(int $id)
    {
        return $this->respond(fn() => $this->agenda()->history($id, $this->request['auth_user']));
    }

    public function store()
    {
        return $this->respond(
            fn(array $payload) => $this->agenda()->store($payload, $this->request['auth_user']),
            fn() => new AgendaRequests\ProgramacionRequest(true)
        );
    }

    public function update(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->agenda()->update($id, $payload, $this->request['auth_user']),
            fn() => new AgendaRequests\ProgramacionRequest(false)
        );
    }

    public function remove(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->agenda()->remove($id, $payload['motivo'], $this->request['auth_user']),
            fn() => new AgendaRequests\MotivoRequest()
        );
    }

    public function places()
    {
        return $this->respond(
            fn(array $payload) => $this->lugares()->index($payload, $this->request['auth_user']),
            fn() => new AgendaRequests\PlantaRequest()
        );
    }

    public function storePlace()
    {
        return $this->respond(
            fn(array $payload) => $this->lugares()->store($payload, $this->request['auth_user']),
            fn() => new AgendaRequests\LugarRequest(true)
        );
    }

    public function updatePlace(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->lugares()->update($id, $payload, $this->request['auth_user']),
            fn() => new AgendaRequests\LugarRequest(false)
        );
    }

    public function placeStatus(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->lugares()->status($id, $payload['activo'], $this->request['auth_user']),
            fn() => new EstadoRequest()
        );
    }

    public function segments()
    {
        return $this->respond(fn() => $this->tramos()->review($this->request['auth_user']));
    }

    public function approveSegment(int $id)
    {
        return $this->respond(fn() => $this->tramos()->approve($id, $this->request['auth_user']));
    }

    public function closeSegment(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->tramos()->close($id, $payload['motivo'], $this->request['auth_user']),
            fn() => new AgendaRequests\MotivoRequest()
        );
    }

    public function decideOvertime(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->tramos()->decideOvertime($id, $payload, $this->request['auth_user']),
            fn() => new AgendaRequests\DecisionExtraRequest()
        );
    }

    public function correctSegment(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->tramos()->correct($id, $payload, $this->request['auth_user']),
            fn() => new AgendaRequests\CorreccionRequest()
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

    private function agenda(): \Srv_agendaService
    {
        return $this->agendaService ??= new \Srv_agendaService();
    }

    private function lugares(): \Srv_lugaresService
    {
        return $this->lugaresService ??= new \Srv_lugaresService();
    }

    private function tramos(): \Srv_tramosService
    {
        return $this->tramosService ??= new \Srv_tramosService();
    }
}
