<?php
namespace Controllers\Api\V1;

class SupplierController
{
    use \ApiResponser;

    private readonly \SupplierService $supplierService;
    private readonly \Prv_proveedorModel $proveedorModel;

    public array $request = [];

    public function __construct()
    {
        $this->supplierService = new \SupplierService;
        $this->proveedorModel = new \Prv_proveedorModel;
    }

    public function index()
    {
        return $this->apiResponse($this->supplierService->findByCriteria());
    }

    public function show(string $id)
    {
        return $this->apiResponse($this->supplierService->findByCriteria(['id_proveedor' => $id]));
    }

    /**
     * Procesa el registro o actualización integral del proveedor.
     * POST /api/v1/suppliers
     */
    public function store(): string
    {
        // Enviamos el payload y el contexto del usuario (Stateless)
        $response = $this->supplierService->store($this->request['auth_user']);
        
        return $this->apiResponse($response);
    }

    /**
     * Endpoint para subida física de documentos.
     * POST /api/v1/suppliers/documents
     */
    public function uploadDocument(): string
    {
        // Log de entrada: permite verificar si la petición llegó al controlador
        // y qué identidad trae el JWT (AuthMiddleware).
        $logFile = 'Logs/mrp-' . date('Y-m-d') . '.log';
        $authUser = $this->request['auth_user'] ?? null;
        $authSummary = $authUser ? [
            'id'        => $authUser['id'] ?? null,
            'rol'       => $authUser['rol'] ?? null,
            'rolid'     => $authUser['rolid'] ?? null,
            'role'      => $authUser['role'] ?? null,
            'vendor_id' => $authUser['vendor_id'] ?? null,
        ] : null;
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::uploadDocument] ENTRY | Method: {$_SERVER['REQUEST_METHOD']} | auth_user: "
            . json_encode($authSummary) . " | POST: " . json_encode(array_keys($_POST))
            . " | FILES: " . json_encode(array_map(fn($f) => $f['name'] ?? null, $_FILES)) . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);

        // Validar que el usuario esté autenticado
        if (!isset($this->request['auth_user']) || empty($this->request['auth_user'])) {
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::uploadDocument] EXIT 401 - auth_user vacío\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);
            return $this->apiResponse([
                'status' => false,
                'error' => 'No autorizado: Token de autenticación no proporcionado o inválido'
            ], 401);
        }

        try {
            $response = $this->supplierService->uploadDocument($this->request['auth_user']);

            // Log de salida: código HTTP y mensaje que se devolverá al cliente.
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::uploadDocument] EXIT | success: "
                . var_export($response->success, true) . " | code: {$response->code} | message: {$response->message}\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);

            return $this->apiResponse($response);
        } catch (\Exception $e) {
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::uploadDocument] EXIT 500 - Exception: "
                . $e->getMessage() . " | Code: {$e->getCode()} | File: {$e->getFile()}:{$e->getLine()}\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);
            return $this->apiResponse([
                'status' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Endpoint para obtener el estatus del expediente.
     * GET /api/v1/suppliers/{id}/documents
     */
    public function getDocuments(int $id): string
    {
        $logFile = 'Logs/mrp-' . date('Y-m-d') . '.log';
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::getDocuments] ENTRY | supplier_id: {$id}\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);

        try {
            $response = $this->supplierService->documents($id);

            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::getDocuments] EXIT | success: "
                . var_export($response->success, true) . " | code: {$response->code}\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);

            return $this->apiResponse($response);
        } catch (\Throwable $t) {
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::getDocuments] EXIT 500 - "
                . get_class($t) . ": " . $t->getMessage() . " | Code: {$t->getCode()} | File: {$t->getFile()}:{$t->getLine()}\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND | LOCK_EX);
            return $this->errorResponse('Error al obtener el expediente del proveedor.', 500);
        }
    }

    /**
     * Procesa la aprobación o rechazo de un documento del expediente.
     * POST /api/v1/suppliers/audit-document
     *
     * @return string Respuesta JSON estandarizada.
     */
    public function auditDocument(): string
    {
        // El Service ya tiene la lógica de activar al proveedor automáticamente
        $response = $this->supplierService->auditDocument($this->request['auth_user']);        
        return $this->apiResponse($response);
    }

    /**
     * Procesa la autorización o rechazo de una cuenta bancaria.
     * Acción restringida a perfiles de Tesorería/Gerencia (Compliance L2).
     * 
     * POST /api/v1/suppliers/audit-bank
     *
     * @return string Respuesta JSON estandarizada.
     */
    public function auditBankAccount(): string
    {
        // El AuthMiddleware ya validó el JWT y cargó al usuario en $this->request
        $response = $this->supplierService->auditBankAccount(
            $this->request, 
            $this->request['auth_user']
        );
        
        return $this->apiResponse($response);
    }

    /**
     * Obtiene el listado de cuentas bancarias asociadas a un proveedor.
     * GET /api/v1/suppliers/{id}/banks
     */
    public function getBanks(int $id): string
    {
        $response = $this->supplierService->banks($id);
        return $this->apiResponse($response);
    }

    /**
     * Registra una nueva cuenta bancaria en estado 'PENDIENTE'.
     * POST /api/v1/suppliers/store-bank
     */
    public function storeBank(): string
    {
        // El Service se encarga de la validación y el registro
        $response = $this->supplierService->storeBank($this->request['auth_user']);
        return $this->apiResponse($response);
    }

    /**
     * Realiza el borrado lógico de una cuenta bancaria.
     * DELETE /api/v1/suppliers/banks/{id}
     */
    public function deleteBank(int $id): string
    {
        // Pasamos el ID del recurso y quién lo elimina para la auditoría
        $response = $this->supplierService->deleteBank(
            $id, 
            $this->request['auth_user']
        );
        return $this->apiResponse($response);
    }

    /**
     * Verifica el estado de una CLABE para detección de reactivación.
     * GET /api/v1/suppliers/check-clabe/{clabe}
     */
    public function checkClabe($clabeString): string
    {
        $clabe = $clabeString;
        if (empty($clabe)) {
            return $this->apiResponse([
                'status' => false,
                'error' => 'CLABE no proporcionada'
            ], 400);
        }
        
        return $this->apiResponse(
            $this->supplierService->checkClabeStatus($clabe)
        );
    }

    /**
     * Reactiva una cuenta bancaria dada de baja.
     * POST /api/v1/suppliers/reactivate-bank
     */
    public function reactivateBank(): string
    {
        $logFile = 'Logs/mrp-' . date('Y-m-d') . '.log';
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierController::reactivateBank] Request recibida: " . json_encode($this->request) . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);

        return $this->apiResponse(
            $this->supplierService->reactivateBankAccount($this->request, $this->request['auth_user'])
        );
    }

    public function getOnboardingTimeline(int $id): string
    {
        return $this->apiResponse($this->supplierService->getOnboardingTimeline($id));
    }

    // GET /api/v1/suppliers/kpis
    public function kpis()
    {
        return $this->apiResponse($this->supplierService->getKpis($this->request['auth_user']));
    }

    /**
     * Obtiene el reporte analítico del progreso de onboarding para el CEO.
     * GET /api/v1/suppliers/reports/onboarding
     */
    public function getOnboardingReport()
    {
        $userContext = $this->request['auth_user'] ?? null;

        if (!$userContext) {
            return $this->errorResponse('Acceso no autorizado.', 401);
        }

        // Capturamos el filtro opcional de la URL
        $filters = [
            'plantaid' => $_GET['plantaid'] ?? null
        ];

        $response = $this->supplierService->getOnboardingReport($filters, $userContext);
        return $this->apiResponse($response);
    }
    /**
     * Obtiene las plantas asignadas a un proveedor
     * GET /api/v1/suppliers/{id}/plantas
     */
    public function getPlantas(int $id): void
    {
        try {
            $plantas = $this->proveedorModel->getPlantasByProveedor($id);
            $this->successResponse($plantas);
        } catch (Throwable $t) {
            $this->errorResponse($t->getMessage(), 500);
        }
    }
}