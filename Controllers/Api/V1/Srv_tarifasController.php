<?php
namespace Controllers\Api\V1;

use Requests\Srv_tarifas\TarifaRequest;
use Requests\Srv_tarifas\HorasPeriodoRequest;
use Requests\Srv_tarifas\FactorExtraRequest;
use Requests\Srv_catalogos\EstadoRequest;

class Srv_tarifasController
{
    use \ApiResponser;

    public array $request = [];
    private ?\Srv_tarifasService $service = null;
    private ?\Srv_permisosService $policy = null;

    public function index()
    {
        return $this->respond('r', fn() => $this->rates()->index($this->request['auth_user']));
    }

    public function history(int $id)
    {
        return $this->respond('r', fn() => $this->rates()->history($id, $this->request['auth_user']));
    }

    public function store()
    {
        return $this->respond('w', fn(array $data) => $this->rates()->save((int)$data['tecnicoid'], $data, $this->request['auth_user'], true), fn() => new TarifaRequest(true));
    }

    public function update(int $id)
    {
        return $this->respond('u', fn(array $data) => $this->rates()->save($id, $data, $this->request['auth_user'], false), fn() => new TarifaRequest(false));
    }

    public function status(int $id)
    {
        return $this->respond('d', fn(array $data) => $this->rates()->status($id, $data['activo'], $this->request['auth_user']), fn() => new EstadoRequest());
    }

    public function periods()
    {
        return $this->respond('r', fn() => $this->rates()->periods($this->request['auth_user']));
    }

    public function preview(int $id)
    {
        return $this->respond('r', fn(array $data) => $this->rates()->preview($id, $data, $this->request['auth_user']), fn() => new HorasPeriodoRequest());
    }

    public function updatePeriod(int $id)
    {
        return $this->respond('u', fn(array $data) => $this->rates()->updatePeriod($id, $data, $this->request['auth_user']), fn() => new HorasPeriodoRequest());
    }

    public function overtimeFactor()
    {
        return $this->respond('r', fn() => $this->rates()->overtimeFactor($this->request['auth_user']));
    }

    public function updateOvertimeFactor()
    {
        return $this->respond('u',
            fn(array $data) => $this->rates()->updateOvertimeFactor($data, $this->request['auth_user']),
            fn() => new FactorExtraRequest());
    }

    private function rates(): \Srv_tarifasService
    {
        return $this->service ??= new \Srv_tarifasService();
    }

    private function respond(string $permission, callable $callback, ?callable $makeRequest = null)
    {
        try {
            $policy = $this->policy ??= new \Srv_permisosService();
            if (!$policy->can($this->request['auth_user'], $permission, SRV_TARIFAS)) {
                $response = \ServiceResponse::error('No tienes permiso para esta acción.', 403);
            } else {
                $request = $makeRequest === null ? null : $makeRequest();
                $request?->validate();
                $response = $callback($request?->all() ?? []);
            }
        } catch (\InvalidArgumentException $e) {
            $errors = json_decode($e->getMessage(), true);
            $response = \ServiceResponse::validation($errors['errors'] ?? $errors);
        } catch (\Throwable $e) {
            $response = \ServiceResponse::error('Error interno al procesar la solicitud.', 500);
        }
        return $this->apiResponse($response);
    }
}
