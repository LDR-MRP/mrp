<?php
namespace Controllers\Api\V1;

class Srv_indicadoresController
{
    use \ApiResponser;
    use \Loggable;

    public array $request = [];

    public function realCost()
    {
        return $this->respond(fn($service, $user) => $service->query($user, $_GET));
    }

    public function realCostFilters()
    {
        return $this->respond(fn($service, $user) => $service->filters($user));
    }

    public function realCostExcel()
    {
        return $this->respond(fn($service, $user) => $service->excel($user, $_GET), true);
    }

    private function respond(callable $action, bool $download = false)
    {
        try {
            $response = $action(new \Srv_costoRealService(), $this->request['auth_user']);
        } catch (\Throwable $e) {
            $this->logMessage('Error al iniciar el indicador de costo real.', \LogLevel::ERROR);
            $response = \ServiceResponse::error('Error interno al procesar la solicitud.', 500);
        }
        if (!$download || !$response->success) {
            return $this->apiResponse($response);
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="costo-real.xlsx"');
        header('Cache-Control: private, no-store');
        fpassthru($response->data);
        fclose($response->data);
        exit;
    }
}
