<?php
namespace Controllers\Api\V1;

use Requests\Srv_ordenes as OrdenRequests;

class Srv_ordenesController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];
    private ?\Srv_ordenesService $ordenesService = null;
    private ?\Srv_flujoService $flujoService = null;
    private ?\Srv_evidenciasService $evidenciasService = null;
    private ?\Srv_proveedorMrpService $proveedorMrpService = null;

    public function index()
    {
        return $this->respond(function () {
            return $this->orders()->index(array_intersect_key($_GET, array_flip([
                'estatus', 'tipo_servicio', 'vin', 'folio', 'fecha_desde', 'fecha_hasta',
            ])), $this->request['auth_user']);
        });
    }

    public function kpis()
    {
        return $this->respond(function () {
            return $this->orders()->kpis($this->request['auth_user']);
        });
    }

    public function catalogs()
    {
        return $this->respond(function () {
            return $this->orders()->catalogs($this->request['auth_user'], $_GET['idorden'] ?? null);
        });
    }

    public function supplies()
    {
        return $this->respond(
            fn(array $payload) => $this->orders()->supplies($payload['q'], $this->request['auth_user'], isset($payload['idorden']) ? (int)$payload['idorden'] : null),
            new OrdenRequests\SupplySearchRequest(['q' => $_GET['q'] ?? null, 'idorden' => $_GET['idorden'] ?? null])
        );
    }

    public function providers(int|string $id)
    {
        return $this->respond(fn() => ($this->proveedorMrpService ??= new \Srv_proveedorMrpService())
            ->forOrder($id, $this->request['auth_user'], ['q' => $_GET['q'] ?? '']));
    }

    public function providerDetail(int|string $id, string $providerId)
    {
        return $this->respond(fn() => ($this->proveedorMrpService ??= new \Srv_proveedorMrpService())
            ->forOrder($id, $this->request['auth_user'], [], $providerId));
    }

    public function vinLookup(string $vin)
    {
        return $this->respond(function () use ($vin) {
            return $this->orders()->vinLookup($vin, $this->request['auth_user']);
        });
    }

    public function byVin(string $vin)
    {
        return $this->respond(function () use ($vin) {
            return $this->orders()->byVin($vin, $this->request['auth_user']);
        });
    }

    public function checklists(string $tipo)
    {
        return $this->respond(function () use ($tipo) {
            return $this->orders()->checklists($tipo, $this->request['auth_user']);
        });
    }

    public function show(int $id)
    {
        return $this->respond(function () use ($id) {
            return $this->orders()->show($id, $this->request['auth_user']);
        });
    }

    public function consumption(int $id)
    {
        return $this->respond(function () use ($id) {
            return $this->orders()->consumption($id, $this->request['auth_user']);
        });
    }

    public function store()
    {
        return $this->respond(
            fn(array $payload) => $this->orders()->store($payload, $this->request['auth_user']),
            new OrdenRequests\StoreOrdenRequest()
        );
    }

    public function update(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->orders()->update($id, $payload, $this->request['auth_user']),
            new OrdenRequests\UpdateOrdenRequest()
        );
    }

    public function inspect(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->evidences()->inspect($id, $this->request['auth_user'], $payload, $_FILES),
            new OrdenRequests\StoreInspectionRequest()
        );
    }

    public function saveScope(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->orders()->saveScope($id, $payload, $this->request['auth_user']),
            new OrdenRequests\StoreScopeRequest()
        );
    }

    public function start(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->start($id, $this->request['auth_user'], $payload),
            new OrdenRequests\StartWorkRequest()
        );
    }

    public function saveExecution(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->orders()->saveExecution($id, $payload, $this->request['auth_user']),
            new OrdenRequests\StoreExecutionRequest()
        );
    }

    public function requestExtra(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->requestExtra($id, $this->request['auth_user'], $payload),
            new OrdenRequests\StoreExtraWorkRequest()
        );
    }

    public function qualityVerdict(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->evidences()->qualityVerdict($id, $this->request['auth_user'], $payload, $_FILES),
            new OrdenRequests\QualityVerdictRequest()
        );
    }

    public function submit(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->submit($id, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::ENVIAR_AUTORIZACION)
        );
    }

    public function approve(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->approve($id, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::AUTORIZAR)
        );
    }

    public function reject(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->reject($id, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::NO_AUTORIZAR)
        );
    }

    public function approveExtra(int $id, int $extraId)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->approveExtra($id, $extraId, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::AUTORIZAR_ADICIONAL)
        );
    }

    public function rejectExtra(int $id, int $extraId)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->rejectExtra($id, $extraId, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::RECHAZAR_ADICIONAL)
        );
    }

    public function sendToQuality(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->sendToQuality($id, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::ENVIAR_CALIDAD)
        );
    }

    public function close(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->close($id, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::CERRAR)
        );
    }

    public function cancel(int $id)
    {
        return $this->respond(
            fn(array $payload) => $this->flow()->cancel($id, $this->request['auth_user'], $payload),
            new OrdenRequests\ChangeStatusRequest(\Srv_accionEnum::CANCELAR)
        );
    }

    public function storeEvidence(int $id)
    {
        return $this->respond(function (array $payload) use ($id) {
            $result = $this->evidences()->store(
                $id, $payload['etapa'], $_FILES['archivos'], $this->request['auth_user'], null,
                isset($payload['tipo_documento']) ? 'documento' : 'foto',
                isset($payload['idactividad']) ? (int)$payload['idactividad'] : null, $payload['tipo_documento'] ?? null, $payload['importe_cotizacion'] ?? null
            );
            return \ServiceResponse::success($result['evidencias']);
        }, new OrdenRequests\UploadEvidenceRequest());
    }

    public function listEvidence(int $id)
    {
        return $this->respond(fn() => \ServiceResponse::success(
            $this->evidences()->list($id, $this->request['auth_user'])
        ));
    }

    public function downloadEvidence(int $evId)
    {
        try {
            $this->evidences()->download($evId, $this->request['auth_user']);
            exit;
        } catch (\Throwable $e) {
            return $this->apiResponse($this->exceptionResponse($e));
        }
    }

    private function respond(callable $callback, ?\Requests $request = null)
    {
        try {
            if ($request !== null) {
                $request->validate();
            }
            $response = $callback($request?->all() ?? []);
        } catch (\Throwable $e) {
            $response = $this->exceptionResponse($e);
        }
        return $this->apiResponse($response);
    }

    private function exceptionResponse(\Throwable $e): \ServiceResponse
    {
        if ($e instanceof \InvalidArgumentException) {
            $errors = json_decode($e->getMessage(), true);
            // Requests envuelve errors; el servicio de evidencias entrega el mapa directamente.
            return \ServiceResponse::validation($errors['errors'] ?? $errors);
        }
        if ($e instanceof \Exception && in_array($e->getCode(), [403, 404, 409], true)) {
            return \ServiceResponse::error($e->getMessage(), (int)$e->getCode());
        }
        $this->logMessage($e, \LogLevel::CRITICAL);
        return \ServiceResponse::error('Error interno al procesar la solicitud.', 500);
    }

    private function orders(): \Srv_ordenesService
    {
        return $this->ordenesService ??= new \Srv_ordenesService();
    }

    private function flow(): \Srv_flujoService
    {
        return $this->flujoService ??= new \Srv_flujoService();
    }

    private function evidences(): \Srv_evidenciasService
    {
        return $this->evidenciasService ??= new \Srv_evidenciasService();
    }
}
