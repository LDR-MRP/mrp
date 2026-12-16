<?php

declare(strict_types=1);

use Requests\Supplier\StoreBankAccountRequest;
use Requests\Supplier\StoreSupplierRequest;
use Psr\Log\LogLevel;

class SupplierService
{
    use \Loggable, \Notifiable;

    private readonly \Prv_proveedorModel $proveedorModel;
    private readonly \Prv_detExpedienteModel $expedienteModel;
    private readonly \Prv_detCuentaBancariaModel $bankModel;
    private readonly \CatBancoModel $catBancoModel;
    private $poModel;
    private $cxpModel;
    private readonly \UsuariosModel $usuarioModel;
    private object $db;

    public function __construct() {
        $this->proveedorModel = new \Prv_proveedorModel();
        $this->expedienteModel = new \Prv_detExpedienteModel();
        $this->bankModel = new \Prv_detCuentaBancariaModel();
        $this->catBancoModel = new \CatBancoModel();
        $this->usuarioModel = new \UsuariosModel();
        $this->poModel = new Com_ordenCompraModel;
        $this->cxpModel = new AccountsPayableInvoiceModel;
        $this->db = $this->proveedorModel->getConexion();
    }

    public function findByCriteria(array $filters = []): ServiceResponse
    {
        $suppliers = $this->proveedorModel->findByCriteria($filters);
        return ServiceResponse::success($suppliers);
    }

    /**
     * Orquestador Stateless para la persistencia del proveedor.
     * 
     * @param array $userContext Identidad del usuario (JWT).
     */
    public function store(array $userContext): ServiceResponse
    {
        $validated = []; // Inicializar para evitar undefined variable en catch
        
        try {
            $this->db->beginTransaction();

            // 1. VALIDACIÓN DE FORMA Y NEGOCIO
            $storeRequest = new \Requests\Supplier\StoreSupplierRequest();
            $storeRequest->validate();
            $validated = $storeRequest->all();
            
            $userId = (int)$userContext['id'];
            $supplierId = !empty($validated['id']) ? (int)$validated['id'] : null;

            if ($supplierId) {
                // --- RUTA A: ACTUALIZACIÓN INTELIGENTE ---
                $response = $this->processUpdate($supplierId, $validated, $storeRequest, $userId);
            } else {
                // --- RUTA B: CREACIÓN ATÓMICA ---
                $response = $this->processCreation($validated, $userId);
            }

            $this->db->commit();
            return $response;

        } catch (\InvalidArgumentException $i) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return \ServiceResponse::validation(errors: $i->getMessage());
        } catch (\PDOException $e) {
            
            if ($this->db->inTransaction()) $this->db->rollBack();
            
            // Logging detallado del error PDO
            $this->logMessage("[store] PDO ERROR: " . $e->getMessage() . " | Code: " . $e->getCode() . " | File: " . $e->getFile() . ":" . $e->getLine());
            $this->logMessage("[store] Datos recibidos: " . json_encode($validated));
            
            // Manejo de duplicados (RFC / Razón Social / Email)
            if ($e->getCode() == 23000) {
                $errorMsg = $e->getMessage();
                if (str_contains($errorMsg, 'prv_cat_usuarios.email')) {
                    return ServiceResponse::validation(['email' => "El correo electrónico ya está registrado en el sistema."]);
                }
                return ServiceResponse::validation(['db' => "El RFC o Razón Social ya están registrados. " . $e->getMessage()]);
            }
            return ServiceResponse::error("Error de integridad en base de datos.");
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->logMessage("[store] Exception ERROR: " . $e->getMessage() . " | Code: " . $e->getCode() . " | File: " . $e->getFile() . ":" . $e->getLine());
            return ServiceResponse::error($e->getMessage(), (int)$e->getCode() ?: 500);
        }
    }

    /**
     * Lógica de creación: Maestro + 4 tablas satélites.
     */
    private function processCreation(array $data, int $userId): ServiceResponse
    {
        // Validar que el email no esté duplicado antes de crear el proveedor
        try {
            if ($this->proveedorModel->emailExists($data['email'])) {
                throw new \InvalidArgumentException("El correo electrónico ya está registrado en el sistema.");
            }
        } catch (\Exception $e) {
            // Si falla la verificación, permitir continuar (podría ser error en la tabla)
            error_log("Error verificando email duplicado: " . $e->getMessage());
        }

        // Si es extranjero, remover campos fiscales que no se insertan
        if (($data['origen'] ?? 'Nacional') === 'Extranjero') {
            $this->logMessage("[processCreation] Removiendo campos fiscales para extranjero");
            unset($data['id_tipo_persona']);
            unset($data['id_regimen_fiscal']);
            $this->logMessage("[processCreation] Datos después de unset: " . json_encode($data));
        }

        $this->logMessage("[processCreation] Llamando insertSupplier");
        $id = $this->proveedorModel->insertSupplier($data, $userId);
        if (!$id) throw new \Exception("No se pudo crear el maestro.");
        $this->logMessage("[processCreation] insertSupplier exitoso, ID: " . $id);

        $data['limite_credito'] = (float)$data['limite_credito'] ?? null;
        $this->proveedorModel->insertAddress($data, $id, $userId);
        $this->proveedorModel->insertFinancialConfig($data, $id, $userId);
        $this->proveedorModel->insertContact($data, $id, $userId);
        $this->proveedorModel->insertOnboarding($id, $userId);
        $pass = $this->proveedorModel->store_prv_cat_usuario($data, $id, $userId);
        $this->proveedorModel->logAudit($id, AuditAction::CREATED, "Alta de proveedor RFC: {$data['rfc']}", $userId);

        // El método sendNotification buscará en 'sys_notification_distribution'
        // a quién avisarle según el evento y la planta del proveedor.
        $emailData = [
            'supplier_name' => $data['razon_social'],
            'email' => $data['email'],
            'nombre' => $data['nombre'],
            'password' => $pass
        ];
        $recipients = [$data['email']];

        // $this->sendNotification(
        //     'supplier_new_user',
        //     $emailData,
        //     $recipients
        // );
        if (!empty($data['plantas']) && is_array($data['plantas'])) {
            $plantasIds = array_map('intval', $data['plantas']);
            $plantaPrincipalId = !empty($data['planta_principal']) ? (int)$data['planta_principal'] : $plantasIds[0];
            
            $this->proveedorModel->assignPlantas(
                $id, 
                $plantasIds, 
                $plantaPrincipalId, 
                $userId
            );
        } else {
            throw new \InvalidArgumentException("Debe seleccionar al menos una planta");
        }
        return ServiceResponse::success(['id' => $id], "Proveedor registrado exitosamente.", 201);
    }

    /**
     * Lógica de actualización: Dirty Checking sobre el esquema.
     * @param int $id
     * @param array $data
     * @param StoreSupplierRequest $request
     * @param int $userId
     */
    private function processUpdate(int $id, array $data, StoreSupplierRequest $request, int $userId): ServiceResponse
    {
        $current = $request->getCurrentSupplier();
        $dirtyData = [];

        // Identificamos solo los campos que realmente cambiaron
        foreach ($data as $column => $newValue) {
            if (array_key_exists($column, $current) && $current[$column] != $newValue) {
                $dirtyData[$column] = $newValue;
            }
        }

        // Procesar asignación de plantas siempre en edición (independientemente de cambios)
        if (!empty($data['plantas']) && is_array($data['plantas'])) {
            $plantasIds = array_map('intval', $data['plantas']);
            $plantaPrincipalId = !empty($data['planta_principal']) ? (int)$data['planta_principal'] : $plantasIds[0];
            
            $this->proveedorModel->assignPlantas(
                $id,
                $plantasIds,
                $plantaPrincipalId,
                $userId
            );
        }

        if (empty($dirtyData)) {
            return ServiceResponse::success(['id' => $id], "Asignación de plantas actualizada correctamente.");
        }

        // Repartimos los cambios en las tablas correspondientes según el SCHEMA del modelo
        foreach ($this->proveedorModel::SCHEMA as $table => $allowedColumns) {
            $tableData = array_intersect_key($dirtyData, array_flip($allowedColumns));
            if (!empty($tableData)) {
                $this->proveedorModel->updateDynamic($table, $tableData, (int)$id);
            }
        }

        $this->proveedorModel->logAudit($id, AuditAction::UPDATED, "Actualización de datos maestros.", $userId);

        return ServiceResponse::success(['id' => $id], "Información actualizada correctamente.");
    }

    /**
     * Procesa la subida física de documentos y actualiza el expediente.
     */
    public function uploadDocument(array $userContext): ServiceResponse
    {
        $this->logMessage("[uploadDocument] Iniciando carga de documento");
        
        $request = new \Requests\Supplier\UploadDocumentRequest();
        
        try {
            $this->logMessage("[uploadDocument] Validando request");
            $request->validate();
            $this->logMessage("[uploadDocument] Request validado exitosamente");
            $validated = $request->all();
            $file = $request->files()['archivo'];
            
            $this->logMessage("[uploadDocument] Request validado. Datos: " . json_encode($validated));
            $this->logMessage("[uploadDocument] Archivo recibido: " . json_encode([
                'name' => $file['name'] ?? 'N/A',
                'type' => $file['type'] ?? 'N/A',
                'size' => $file['size'] ?? 'N/A',
                'error' => $file['error'] ?? 'N/A'
            ]));
            
            // --- INICIO DE CIRUGÍA: Prevención de IDOR ---
            $isVendor = ($userContext['role'] ?? '') === 'VENDOR' || !empty($userContext['vendor_id']);

            // Contexto completo del usuario para auditoría del flujo de subida.
            $this->logMessage("[uploadDocument] auth_user context: " . json_encode([
                'id'        => $userContext['id'] ?? null,
                'rol'       => $userContext['rol'] ?? null,
                'rolid'     => $userContext['rolid'] ?? null,
                'role'      => $userContext['role'] ?? null,
                'vendor_id' => $userContext['vendor_id'] ?? null,
                'isVendor'  => $isVendor,
            ]));

            if ($isVendor) {
                // Si es proveedor, forzamos que sea su propio ID (Seguridad SRM)
                $supplierId = (int)$userContext['vendor_id'];
                $this->logMessage("[uploadDocument] Usuario VENDOR, usando ID: {$supplierId}");
            } else {
                // Si es administrador interno, tomamos el del Request validado
                $supplierId = (int)$validated['id_proveedor'];
                $this->logMessage("[uploadDocument] Usuario ADMIN, usando ID: {$supplierId}");
            }
            // --- FIN DE CIRUGÍA ---
            
            $docType    = $validated['tipo_documento'];
            $userId     = (int)$userContext['id'];
            
            $this->logMessage("[uploadDocument] supplierId: {$supplierId}, docType: {$docType}, userId: {$userId}");

            // --- LÓGICA DE REEMPLAZO ---
            // 1. Verificar si ya existe un documento previo para obtener la ruta y borrarlo
            $existingDoc = $this->expedienteModel->getDocumentByType($supplierId, $docType);
            $oldFilePath = $existingDoc ? $existingDoc['url_archivo'] : null;

            // 2. Preparar nueva ruta
            // Usamos una ruta fuera del alcance público directo por seguridad
            $uploadPath = $this->expedienteModel::SUPPLIER_RECORD_PATH . "prov_{$supplierId}/";
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $fileName = "{$docType}_" . bin2hex(random_bytes(4)) . ".pdf";
            $fullPath = $uploadPath . $fileName;

            // --- VALIDACIÓN DE PESO Y COMPRESIÓN ZIP ---
            $fileSize = filesize($file['tmp_name']);
            $fileSizeMB = $fileSize / (1024 * 1024); // Convertir a MB
            
            $this->logMessage("[uploadDocument] Tamaño archivo: {$fileSizeMB}MB, MAX_FILE_SIZE_MB: " . (defined('MAX_FILE_SIZE_MB') ? MAX_FILE_SIZE_MB : 'NO DEFINIDO'));
            
            if (defined('MAX_FILE_SIZE_MB') && $fileSizeMB >= MAX_FILE_SIZE_MB) {
                // Si el archivo es mayor a 5MB, comprimir en ZIP
                $zipFileName = "{$docType}_" . bin2hex(random_bytes(4)) . ".zip";
                $zipFullPath = $uploadPath . $zipFileName;
                
                $this->logMessage("[uploadDocument] Creando ZIP: {$zipFullPath}");
                
                $zip = new \ZipArchive();
                if ($zip->open($zipFullPath, \ZipArchive::CREATE) === TRUE) {
                    $zip->addFile($file['tmp_name'], $fileName);
                    $zip->close();
                    
                    // Actualizar la ruta para usar el archivo ZIP
                    $fullPath = $zipFullPath;
                    $fileName = $zipFileName;
                    
                    $this->logMessage("[uploadDocument] ZIP creado exitosamente");
                } else {
                    $this->logMessage("[uploadDocument] Error al crear ZIP");
                    throw new Exception("Error al crear el archivo ZIP.", 500);
                }
            }
            // --- FIN DE VALIDACIÓN DE PESO Y COMPRESIÓN ZIP ---

            $this->db->beginTransaction();

            // 3. Mover archivo al almacenamiento (si no fue comprimido, ya está en su lugar)
            if ($fileSizeMB <= 5) {
                if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
                    throw new Exception("Error técnico al mover el archivo al servidor.", 500);
                }
            }

            // 4. Registro en Base de Datos (Upsert)
            $dbData = [
                'id_proveedor'    => $supplierId,
                'tipo_documento'  => $docType,
                'url_archivo'     => $fullPath,
                'created_by'      => $userId
            ];
            
            $this->logMessage("[uploadDocument] Guardando en DB: " . json_encode($dbData));
            
            $this->expedienteModel->upsertDocument($dbData);
            
            $this->logMessage("[uploadDocument] Documento guardado en DB exitosamente");

            // 5. Auditoría
            $this->expedienteModel->logAudit($supplierId, AuditAction::UPLOAD_FILE, "Subida de documento: {$docType}", $userId);

            $this->db->commit();

            // 6. LIMPIEZA FÍSICA: Si todo salió bien en la DB, borramos el archivo viejo del disco
            if ($oldFilePath && file_exists($oldFilePath)) {
                unlink($oldFilePath);
            }

            // 7. Recalcular Progreso de Onboarding
            $newProgress = $this->calculateOnboardingProgress($supplierId);

            // --- INICIO DE INTEGRACIÓN DE NOTIFICACIÓN ---
            /**
             * Lógica de Disparo: Solo notificamos si el expediente llegó al 100%.
             * Usamos el motor dinámico de distribución para no hardcodear correos.
             */
            if ($newProgress === 100) {
                $supplier = $this->proveedorModel->getById($supplierId);

                // Resolvemos quiénes deben recibir el correo usando supplier_onboarding_complete
                try {
                    $recipients = $this->usuarioModel->resolveRecipients('supplier_onboarding_complete', $supplier['id_planta'] ?? 0);
                } catch (\PDOException $e) {
                    $this->logMessage("[resolveRecipients] Tabla sys_notification_distribution no existe, usando fallback");
                    $recipients = [];
                }
                
                // Extraer emails del array de arrays
                $recipientEmails = [];
                if (!empty($recipients)) {
                    foreach ($recipients as $recipient) {
                        if (isset($recipient['email_user'])) {
                            $recipientEmails[] = $recipient['email_user'];
                        }
                    }
                }
                
                if (empty($recipientEmails)) {
                    $recipientEmails = [MAIL_WEBMASTER];
                }
                
                // Preparamos los datos para el template
                $emailData = [
                    'razon_social'    => $supplier['razon_social'],
                    'rfc'             => $supplier['rfc'],
                    'origen'          => $supplier['origen'],
                    'tipo'            => $supplier['tipo'],
                    'created_at'      => date('d/m/Y', strtotime($supplier['created_at'])),
                    'link_expediente' => base_url() . "/prv_proveedor/edit?id=" . $supplierId,
                    'destinatario'    => 'COLABORADOR'
                ];

                // Notificar a COLABORADORES que el proveedor está listo para validación
                $this->sendNotification(
                    'supplier_onboarding_complete', 
                    $emailData, 
                    $recipientEmails,
                    'colaborador'
                );
            }
            // --- FIN DE INTEGRACIÓN ---

            return ServiceResponse::success(
                ['progress' => $newProgress], 
                "Documento '{$docType}' guardado correctamente."
            );

        } catch (\InvalidArgumentException $i) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->logMessage("[uploadDocument] InvalidArgumentException: " . $i->getMessage());
            return \ServiceResponse::validation(errors: $i->getMessage());
        } catch (\PDOException $p) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logMessage("[uploadDocument] PDOException: " . $p->getMessage() . " | Code: " . $p->getCode() . " | File: " . $p->getFile() . ":" . $p->getLine());
            return ServiceResponse::error(message: "Ocurrió un error de integridad en la base de datos.");
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logMessage("[uploadDocument] Exception: " . $e->getMessage() . " | Code: " . $e->getCode() . " | File: " . $e->getFile() . ":" . $e->getLine());
            return ServiceResponse::error(message: $e->getMessage(), code: (int)$e->getCode() ?: 500);
        }
    }

    /**
     * Calcula qué porcentaje de los documentos obligatorios ya fueron subidos.
     */
    private function calculateOnboardingProgress(int $supplierId): int
    {
        // Obtener el perfil del proveedor
        $supplier = $this->proveedorModel->getById($supplierId);
        if (!$supplier) return 0;
    
        // Usar el sistema dinámico de documentos
        $requiredDocs = DocumentTypeEnum::getRequiredList($supplier['id_tipo_persona'] ?? 'F', $supplier['origen'] ?? 'Nacional');
        // contar documentos obligatorios
        $requiredCount = 0;
        foreach ($requiredDocs as $config){
            if ($config['required']) {
                $requiredCount++;
            }
        }
        // Obtener documentos cargados
        $uploaded = $this->expedienteModel->uploadedDocuments($supplierId);
        $uploadedIndexed = array_column($uploaded, null, 'tipo_documento');
        // 1. Contar documentos obligatorios aprobados
        $approvedRequired = 0;
        foreach ($requiredDocs as $key => $config) {
            if ($config['required']) {
                $fileInfo = $uploadedIndexed[$key] ?? null;
                if (isset($fileInfo['estatus_validacion']) && (int)$fileInfo['estatus_validacion'] === 1) {
                    $approvedRequired++;
                }
            }
        }
        // 2. Contar documentos opcionales cargados (para el denominador)
        $uploadedOptional = 0;
        foreach ($requiredDocs as $key => $config) {
            if (!$config['required']) {
                $fileInfo = $uploadedIndexed[$key] ?? null;
                if ($fileInfo !== null) { // Cargado (independientemente del estatus)
                    $uploadedOptional++;
                }
            }
        }
        // 3. Contar documentos opcionales aprobados (para el numerador)
        $approvedOptional = 0;
        foreach ($requiredDocs as $key => $config) {
            if (!$config['required']) {
                $fileInfo = $uploadedIndexed[$key] ?? null;
                if (isset($fileInfo['estatus_validacion']) && (int)$fileInfo['estatus_validacion'] === 1) {
                    $approvedOptional++;
                }
            }
        }
        // 4. Calcular progreso dinámico
        $totalForCalculation = $requiredCount + $uploadedOptional;
        $totalApproved = $approvedRequired + $approvedOptional;
        
        // Si no hay documentos cargados, progreso es 0
        if ($totalForCalculation === 0) {
            return 0;
        }
        
        $progress = (int)(($totalApproved / $totalForCalculation) * 100);
        return $progress > 100 ? 100 : $progress;
    
    }

    /**
     * 
     */
    public function documents(int $supplierId): ServiceResponse
    {
        // 1. Obtener el perfil del proveedor para saber qué exigirle
        $supplier = $this->proveedorModel->getById($supplierId);
        if (!$supplier) throw new Exception("Proveedor inexistente.");

        // 2. Obtener lista dinámica basada en el Enum
        $requiredDocs = DocumentTypeEnum::getRequiredList(
            $supplier['id_tipo_persona'] ?? 'F',
            $supplier['origen'] ?? 'Nacional'
        );

        // 3. Obtener lo que ya subió
        $uploaded = $this->expedienteModel->uploadedDocuments($supplierId);
        $uploadedIndexed = array_column($uploaded, null, 'tipo_documento');

        // 4. Cruzar información
        $finalList = [];
        $approvedRequired = 0;
        $approvedOptional = 0;
        $uploadedOptional = 0;
        $requiredCount = 0;

        foreach ($requiredDocs as $key => $config) {
            $fileInfo = $uploadedIndexed[$key] ?? null;
            $finalList[$key] = array_merge($config, [
                'uploaded'  => (bool)$fileInfo,
                'file_data' => $fileInfo,
            ]);

            // Contar documentos obligatorios
            if ($config['required']) {
                $requiredCount++;
            }

            // Contar aprobados (obligatorios y opcionales)
            if (isset($fileInfo['estatus_validacion']) && (int)$fileInfo['estatus_validacion'] === 1) {
                if ($config['required']) {
                    $approvedRequired++;
                } else {
                    $approvedOptional++;
                }
            }

            // Contar opcionales cargados (para el denominador)
            if (!$config['required'] && $fileInfo !== null) {
                $uploadedOptional++;
            }
        }

        // 5. Calcular progreso dinámico (misma lógica que calculateOnboardingProgress)
        $totalForCalculation = $requiredCount + $uploadedOptional;
        $totalApproved = $approvedRequired + $approvedOptional;

        if ($totalForCalculation === 0) {
            $progress = 0;
        } else {
            $progress = round(($totalApproved / $totalForCalculation) * 100);
        }

        return ServiceResponse::success([
            'documents' => $finalList,
            'progress' => $progress
        ]);
    }

    /**
     * Procesa el dictamen de validación de un documento (Aprobación o Rechazo).
     * Si todos los documentos obligatorios son aprobados, el proveedor cambia a estatus 'Aprobado'.
     *
     * @param array $userContext Contexto del usuario autenticado (JWT).
     * @return ServiceResponse
     */
    public function auditDocument(array $userContext): ServiceResponse
    {
        $request = new \Requests\Supplier\AuditDocumentRequest();

        try {
            $request->validate(); // Lanza Exception 422 si las reglas fallan
            $data = $request->all();

            $this->db->beginTransaction();

            $idDoc = (int)$data['id_documento'];
            $status = (int)$data['estatus_validacion'];
            $motivo = $data['motivo_rechazo'] ?? null;
            $supplierId = (int)$data['id_proveedor'];
            $userId = (int)$userContext['id'];

            $supplierData  = $this->proveedorModel->getById($supplierId);
            if (!$supplierData) throw new \Exception("No se encontró el proveedor.", 404);

            // 1. Actualizar el estatus del documento
            $updated = $this->expedienteModel->updateDocumentStatus($idDoc, $status, $motivo, $userId);
            if (!$updated) throw new \Exception("No se encontró el documento para auditar.", 404);

            // 2. Determinar acción de auditoría para el log
            $auditAction = ($status === 1) ? \AuditAction::APPROVE_L1 : \AuditAction::REJECTED;
            $logMsg = ($status === 1) ? "Documento verificado correctamente." : "Documento rechazado: " . $motivo;

            $this->expedienteModel->logAudit($supplierId, $auditAction, $logMsg, $userId);

            // 2.5. NOTIFICACIÓN AL PROVEEDOR cuando se rechaza un documento
            if ($status === 2) {
                $contactEmail = $this->proveedorModel->getContactEmail($supplierId);
                $this->logMessage("[supplier_document_rejected] Supplier ID: {$supplierId}, Contact Email: " . ($contactEmail ?? 'NULL') . ", Motivo: " . ($motivo ?? 'NULL'));
                
                if (!empty($contactEmail)) {
                    try {
                        $this->sendNotification(
                            'supplier_document_rejected',
                            [
                                'razon_social'    => $supplierData['razon_social'],
                                'rfc'             => $supplierData['rfc'],
                                'motivo_rechazo' => $motivo,
                                'link_expediente' => base_url() . "/prv_proveedor/edit?id=" . $supplierId,
                                'destinatario'    => 'PROVEEDOR'
                            ],
                            [$contactEmail],
                            'proveedor'
                        );
                        $this->logMessage("[supplier_document_rejected] Correo enviado exitosamente a: {$contactEmail}");
                    } catch (\Exception $e) {
                        $this->logMessage("[supplier_document_rejected] Error enviando correo: " . $e->getMessage());
                    }
                } else {
                    $this->logMessage("[supplier_document_rejected] No se envió correo: proveedor sin email de contacto");
                }
            }

            // 3. LÓGICA PRO: Verificar si el Onboarding se completó con esta aprobación
            $onboardingComplete = false;
            if ($status === 1) {
                $onboardingComplete = $this->checkAndActivateSupplier($supplierId, $userId);
                
                if ($onboardingComplete) {
                    // NOTIFICACIÓN AL PROVEEDOR (expediente aprobado)
                    $contactEmail = $this->proveedorModel->getContactEmail($supplierId);
                    if (!empty($contactEmail)) {
                        $this->sendNotification(
                            'supplier_ready_for_approval',
                            [
                                'razon_social'    => $supplierData['razon_social'],
                                'rfc'             => $supplierData['rfc'],
                                'origen'          => $supplierData['origen'],
                                'tipo'            => $supplierData['tipo'],
                                'created_at'      => date('d/m/Y', strtotime($supplierData['created_at'])),
                                'link_expediente' => base_url() . "/prv_proveedor/edit?id=" . $supplierId,
                                'destinatario'    => 'PROVEEDOR'
                            ],
                            [$contactEmail],
                            'proveedor'
                        );
                    }
                }
            }

            $this->db->commit();

            return ServiceResponse::success(
                ['proveedor_activado' => $onboardingComplete], 
                "Dictamen registrado exitosamente."
            );

        } catch (\InvalidArgumentException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ServiceResponse::validation(errors: $e->getMessage());

        } catch (\PDOException $p) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("[auditDocument PDO ERROR] " . $p->getMessage() . " | Code: " . $p->getCode() . " | File: " . $p->getFile() . ":" . $p->getLine());
            $this->logMessage($p, \LogLevel::CRITICAL, [
                'action' => 'auditDocument',
                'id_user' => $userContext['id']
            ]);
            return ServiceResponse::error(message: "Ocurrió un error de integridad en la base de datos. ". $p->getMessage() );
            
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("[auditDocument ERROR] " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            return ServiceResponse::error(message: "Error al auditar documento: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        }
    }

    /**
     * Verifica si el proveedor ya cuenta con todos sus documentos aprobados 
     * basándose en su perfil dinámico (Física/Moral/Origen).
     * Si el expediente está completo, realiza la transición a estatus 'Aprobado'.
     * 
     * @param int $supplierId ID del proveedor a validar.
     * @param int $adminId    ID del administrador que realiza la acción.
     * @return bool True si el proveedor fue activado en este paso.
     */
    private function checkAndActivateSupplier(int $supplierId, int $adminId): bool
    {
        // 1. Obtener datos del proveedor
        $supplier = $this->proveedorModel->getById($supplierId);
        if (!$supplier) return false;

        $tipoPersona = $supplier['id_tipo_persona'] ?? 'F';
        $origen = $supplier['origen'] ?? 'Nacional';

        // 2. Obtener configuración de documentos según perfil
        $requiredDocsList = DocumentTypeEnum::getRequiredList($tipoPersona, $origen);
        
        // 3. Obtener documentos cargados del proveedor
        $uploaded = $this->expedienteModel->uploadedDocuments($supplierId);
        $uploadedIndexed = array_column($uploaded, null, 'tipo_documento');

        // 4. Contar documentos REQUERIDOS aprobados
        $approvedRequired = 0;
        $totalRequired = 0;
        
        foreach ($requiredDocsList as $docType => $config) {
            if ($config['required']) {
                $totalRequired++;
                $fileInfo = $uploadedIndexed[$docType] ?? null;
                if (isset($fileInfo['estatus_validacion']) && (int)$fileInfo['estatus_validacion'] === 1) {
                    $approvedRequired++;
                }
            }
        }

        // 5. Verificar si todos los requeridos están aprobados (opcionales no bloquean)
        if ($totalRequired > 0 && $approvedRequired >= $totalRequired) {
            // CRITERIO: Solo requeridos aprobados, ignorar opcionales
            $this->proveedorModel->updateOnboardingStatus($supplierId, 'Aprobado', $adminId);
            
            $this->proveedorModel->logAudit(
                $supplierId, 
                AuditAction::FINALIZED, 
                "Onboarding completado. Requeridos aprobados: {$approvedRequired}/{$totalRequired}. Opcionales cargados no bloquean finalización.", 
                $adminId
            );

            return true;
        }

        return false;
    }

    /**
     * Obtiene el estado detallado de cada hito del onboarding.
     * HU: Visualización de Progreso en Timeline.
     */
    public function getOnboardingTimeline(int $supplierId): ServiceResponse
    {
        $supplier = $this->proveedorModel->getById($supplierId);
        if (!$supplier) return ServiceResponse::error("Proveedor no encontrado", 404);

        // 1. Cálculos de Documentación (Uso del Enum dinámico)
        $requiredDocs = DocumentTypeEnum::getRequiredList(
            $supplier['id_tipo_persona'] ?? 'F',
            $supplier['origen'] ?? 'Nacional'
        );
        
        // Contar documentos obligatorios del perfil
        $totalRequired = 0;
        foreach ($requiredDocs as $config) {
            if ($config['required']) {
                $totalRequired++;
            }
        }
        
        // Obtener documentos cargados
        $uploaded = $this->expedienteModel->uploadedDocuments($supplierId);
        $uploadedIndexed = array_column($uploaded, null, 'tipo_documento');
        
        // Contar documentos obligatorios aprobados
        $approvedRequired = 0;
        foreach ($requiredDocs as $key => $config) {
            if ($config['required']) {
                $fileInfo = $uploadedIndexed[$key] ?? null;
                if (isset($fileInfo['estatus_validacion']) && (int)$fileInfo['estatus_validacion'] === 1) {
                    $approvedRequired++;
                }
            }
        }
        
        // Contar documentos opcionales cargados
        $uploadedOptional = 0;
        $approvedOptional = 0;
        foreach ($requiredDocs as $key => $config) {
            if (!$config['required']) {
                $fileInfo = $uploadedIndexed[$key] ?? null;
                if ($fileInfo !== null) {
                    $uploadedOptional++;
                }
                if (isset($fileInfo['estatus_validacion']) && (int)$fileInfo['estatus_validacion'] === 1) {
                    $approvedOptional++;
                }
            }
        }

        // 2. Calcular progreso dinámico (misma lógica que calculateOnboardingProgress)
        $totalForCalculation = $totalRequired + $uploadedOptional;
        $totalApproved = $approvedRequired + $approvedOptional;
        
        if ($totalForCalculation === 0) {
            $progress = 0;
        } else {
            $progress = round(($totalApproved / $totalForCalculation) * 100);
        }

        // 3. Definición de la lógica de cada paso
        $steps = [
            'step1' => [ // Registro Inicial
                'status' => 'completed', 
                'date' => date('d M, Y', strtotime($supplier['created_at'])),
                'badge' => 'Completado'
            ],
            'step2' => [ // Expediente Digital
                'status' => ($progress >= 100) ? 'completed' : 'active',
                'date' => ($totalApproved > 0) ? 'En proceso' : 'Pendiente',
                'badge' => "{$totalApproved} de {$totalForCalculation} ({$progress}%)"
            ],
            'step3' => [ // Validación (Mesa de Control)
                'status' => ($approvedRequired >= $totalRequired) ? 'completed' : (($approvedRequired > 0) ? 'active' : 'pending'),
                'badge' => ($approvedRequired >= $totalRequired) ? 'Verificado' : 'Esperando Aprobación'
            ],
            'step4' => [ // Alta en ERP
                'status' => ($supplier['estatus_onboarding'] === 'Aprobado') ? 'completed' : 'pending',
                'badge' => ($supplier['estatus_onboarding'] === 'Aprobado') ? 'Activo' : 'Esperando Alta'
            ]
        ];

        return ServiceResponse::success([
            'current_status_text' => $supplier['estatus_onboarding'],
            'steps' => $steps
        ]);
    }

    /**
     * Registro de Cuenta Bancaria con soporte internacional y anti-fraude.
     * HU: Gestión Bancaria Premium.
     */
    public function storeBank(array $userContext): ServiceResponse
    {
        // 1. Instanciar tu validador con los datos recibidos
        $request = new StoreBankAccountRequest();

        try {
            $request->validate(); // Ejecuta Fase 1 y Fase 2 de FormRequest
            $validated = $request->all();
            
            $userId = (int)$userContext['id'];
            $supplierId = (int)$validated['id_proveedor']; // Validado en el request

            // Obtenemos el archivo ya validado de forma segura del request
            $file = $request->files()['caratula_pdf'];

            // 2. Mover archivo al almacenamiento físico (Hostinger)
            $relativeDir = "Assets/uploads/expedientes/prov_{$supplierId}/";
            $uploadPath  = __DIR__ . '/../' . $relativeDir; // Ajustar según estructura de carpetas de tu WSL

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $fileName = "caratula_bancaria_" . bin2hex(random_bytes(4)) . ".pdf";
            $fullPath = $uploadPath . $fileName;

            if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
                throw new \Exception("Error técnico al mover el archivo de carátula al servidor.", 500);
            }

            $urlPdf = $relativeDir . $fileName;

            $this->db->beginTransaction();

            // 2. Lógica de Cuenta Principal
            // En tu request se llama 'banco_es_principal'
            $esPrincipal = (int)($validated['banco_es_principal'] ?? 0);
            if ($esPrincipal === 1) {
                $this->bankModel->resetPrincipalAccounts($supplierId);
            }

            // NUEVA VALIDACIÓN: Verificar si la CLABE existe en registro inactivo
            if (!empty($validated['clabe'])) {
                $cuentaInactiva = $this->bankModel->findByClabeIncludingDeleted($validated['clabe']);
                
                if ($cuentaInactiva && !is_null($cuentaInactiva['deleted_at'])) {
                    // CLABE existe en registro dado de baja
                    return ServiceResponse::error(
                        'Esta CLABE ya existe en un registro dado de baja. Por favor, use la opción de reactivación al perder el foco del campo CLABE.',
                        409,
                        ['requires_reactivation' => true, 'id_cuenta' => $cuentaInactiva['id_cuenta_bancaria']]
                    );
                }
            }

            // 3. Preparar data para el Modelo (Mapeo de UI a DB)
            // Función de utilidad rápida para convertir '' en NULL
            $nullify = fn($value) => (trim((string)$value) === '') ? null : trim((string)$value);

            $bankData = [
                'id_proveedor'       => $supplierId,
                'id_banco'           => $validated['id_banco'],
                'id_moneda'          => $validated['id_moneda_banco'],
                'cuenta'             => $nullify($validated['cuenta'] ?? null),
                'clabe'              => $nullify($validated['clabe'] ?? null), // <--- AQUÍ ESTÁ EL FIX
                'swift_bic'          => $nullify($validated['swift_bic'] ?? null),
                'iban'               => $nullify($validated['iban'] ?? null),
                'url_pdf'            => $urlPdf,
                'es_principal'       => (int)($validated['banco_es_principal'] ?? 0),
                'estatus_aprobacion' => 'PENDIENTE',
                'created_by'         => $userId
            ];

            $idCuenta = $this->bankModel->save($bankData);

            // 4. Auditoría
            $this->proveedorModel->logAudit(
                $supplierId, 
                AuditAction::CREATED, 
                "Nueva cuenta bancaria registrada ({$validated['id_moneda_banco']}). Pendiente de validación L2.", 
                $userId
            );

            $this->db->commit();

            return ServiceResponse::success(
                ['id' => $idCuenta], 
                "Datos bancarios registrados correctamente.", 
                201
            );

        } catch (\InvalidArgumentException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ServiceResponse::validation(errors: $e->getMessage());

        } catch (\PDOException $p) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logMessage($p, \LogLevel::CRITICAL, [
                'action' => 'storeBank',
                'id_user' => $userContext['id']
            ]);
            return ServiceResponse::error(message: "Ocurrió un error de integridad en la base de datos.");
            
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ServiceResponse::error($e->getMessage(), (int)$e->getCode() ?: 500);
        }
    }

    /**
     * Verifica el estado de una CLABE para detección de reactivación.
     */
    public function checkClabeStatus(string $clabe): ServiceResponse
    {
        $logFile = 'Logs/mrp-' . date('Y-m-d') . '.log';
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] Buscando CLABE: {$clabe}\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);

        $cuenta = $this->bankModel->findByClabeIncludingDeleted($clabe);

        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] Cuenta encontrada: " . json_encode($cuenta) . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);

        if (!$cuenta) {
            // CLABE no existe
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] CLABE no existe\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);
            return ServiceResponse::success([
                'exists' => false,
                'inactive' => false
            ]);
        }

        // CLABE existe
        $isInactive = !is_null($cuenta['deleted_at']);

        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] deleted_at: " . ($cuenta['deleted_at'] ?? 'NULL') . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] isInactive: " . ($isInactive ? 'TRUE' : 'FALSE') . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);

        // Si está inactiva, incluir datos completos para precarga
        if ($isInactive) {
            // Obtener nombre del banco
            $banco = $this->catBancoModel->findById($cuenta['id_banco']);

            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] Banco encontrado: " . json_encode($banco) . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            return ServiceResponse::success([
                'exists' => true,
                'inactive' => true,
                'data' => [
                    'id_cuenta_bancaria' => $cuenta['id_cuenta_bancaria'],
                    'id_proveedor' => $cuenta['id_proveedor'],
                    'id_banco' => $cuenta['id_banco'],
                    'nombre_banco' => $banco['nombre_corto'] ?? '',
                    'id_moneda' => $cuenta['id_moneda'],
                    'cuenta' => $cuenta['cuenta'],
                    'clabe' => $cuenta['clabe'],
                    'swift_bic' => $cuenta['swift_bic'],
                    'iban' => $cuenta['iban'],
                    'url_pdf' => $cuenta['url_pdf'],
                    'es_principal' => $cuenta['es_principal'],
                    'deleted_at' => $cuenta['deleted_at'],
                    'created_at' => $cuenta['created_at']
                ]
            ]);
        }

        // CLABE existe y está activa
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::checkClabeStatus] CLABE está activa\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);
        return ServiceResponse::success([
            'exists' => true,
            'inactive' => false,
            'message' => 'Esta CLABE ya está registrada en el sistema'
        ]);
    }

    /**
     * Reactiva una cuenta bancaria dada de baja.
     */
    public function reactivateBankAccount(array $data, array $userContext): ServiceResponse
    {
        $logFile = 'Logs/mrp-' . date('Y-m-d') . '.log';
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Iniciando reactivación\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Data recibida: " . json_encode($data) . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);
        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] UserContext: " . json_encode($userContext) . "\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);

        $idCuenta = (int)$data['id_cuenta_bancaria'];
        $userId = (int)$userContext['id'];

        $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] ID Cuenta: {$idCuenta}, UserID: {$userId}\n";
        file_put_contents($logFile, $logMsg, FILE_APPEND);

        try {
            $this->db->beginTransaction();
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Transacción iniciada\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            // 1. Verificar que la cuenta exista y esté dada de baja
            $cuenta = $this->bankModel->findById($idCuenta);
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Cuenta encontrada: " . json_encode($cuenta) . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            if (!$cuenta) {
                throw new \Exception('Cuenta bancaria no encontrada', 404);
            }

            if (is_null($cuenta['deleted_at'])) {
                throw new \Exception('Esta cuenta ya está activa', 400);
            }

            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Cuenta está dada de baja, procediendo a reactivar\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            // 2. Procesar nuevo PDF si se proporcionó
            $urlPdf = $cuenta['url_pdf']; // Mantener el original por defecto
            if (!empty($data['caratula_pdf']) && $data['caratula_pdf']['error'] === UPLOAD_ERR_OK) {
                $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Procesando nuevo PDF\n";
                file_put_contents($logFile, $logMsg, FILE_APPEND);
                $supplierId = (int)$data['id_proveedor'];
                $relativeDir = "Assets/uploads/expedientes/prov_{$supplierId}/";
                $uploadPath = __DIR__ . '/../' . $relativeDir;

                if (!is_dir($uploadPath)) {
                    mkdir($uploadPath, 0755, true);
                }

                $fileName = "caratula_bancaria_reactivada_" . bin2hex(random_bytes(4)) . ".pdf";
                $fullPath = $uploadPath . $fileName;

                if (!move_uploaded_file($data['caratula_pdf']['tmp_name'], $fullPath)) {
                    throw new \Exception("Error al mover el archivo de carátula.", 500);
                }

                $urlPdf = $relativeDir . $fileName;
                $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Nuevo PDF guardado: {$urlPdf}\n";
                file_put_contents($logFile, $logMsg, FILE_APPEND);
            }

            // 3. Reactivar cuenta
            $updateData = [
                'url_pdf' => $urlPdf
            ];

            if (!empty($data['swift_bic'])) {
                $updateData['swift_bic'] = $data['swift_bic'];
            }

            if (!empty($data['iban'])) {
                $updateData['iban'] = $data['iban'];
            }

            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Llamando a bankModel->reactivate con updateData: " . json_encode($updateData) . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            $result = $this->bankModel->reactivate($idCuenta, $updateData, $userId);

            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Resultado de reactivate: " . ($result ? 'EXITOSO' : 'FALLIDO') . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            // 4. Auditoría
            $this->proveedorModel->logAudit(
                (int)$data['id_proveedor'],
                AuditAction::REACTIVATED,
                "Cuenta bancaria reactivada (CLABE: {$cuenta['clabe']}).",
                $userId
            );

            $this->db->commit();
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Transacción commit exitosa\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            return ServiceResponse::success(
                ['id' => $idCuenta],
                "Cuenta bancaria reactivada correctamente.",
                200
            );

        } catch (\Exception $e) {
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] EXCEPCIÓN: " . $e->getMessage() . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] EXCEPCIÓN Código: " . $e->getCode() . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);
            $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] EXCEPCIÓN Trace: " . $e->getTraceAsString() . "\n";
            file_put_contents($logFile, $logMsg, FILE_APPEND);

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
                $logMsg = "[" . date('Y-m-d H:i:s') . "] [SupplierService::reactivateBankAccount] Transacción rollback ejecutada\n";
                file_put_contents($logFile, $logMsg, FILE_APPEND);
            }
            return ServiceResponse::error($e->getMessage(), (int)$e->getCode() ?: 500);
        }
    }

    /**
     * Procesa la aprobación o rechazo de una cuenta bancaria (Compliance L2).
     * 
     * @param array $data { id_cuenta_bancaria, estatus_aprobacion }
     */
    public function auditBankAccount(array $data, array $userContext): ServiceResponse
    {
        $request = new \Requests\Supplier\AuditBankAccountRequest();

        try {
            $request->validate(); // Lanza Exception 422 si falla
            $data = $request->all();

            // 1. Solo ciertos roles pueden aprobar bancos (Seguridad RBAC)
            $role = RoleEnum::tryFrom((int)$userContext['rolid']);
            if ($role !== RoleEnum::SYS_ADMIN && $role !== RoleEnum::ADMINISTRADOR && $role !== RoleEnum::GERENTE) {
                return ServiceResponse::error("Solo el área de Finanzas/Tesoreria puede autorizar cuentas bancarias.", 403);
            }

            $idCuenta = (int)$data['id_cuenta_bancaria'];
            $nuevoEstatus = $data['estatus_aprobacion']; // 'APROBADO' o 'RECHAZADO'

            $this->db->beginTransaction();

            // 2. Actualizar estatus en la tabla prv_det_cuentas_bancarias
            $success = $this->bankModel->updateApprovalStatus($idCuenta, $nuevoEstatus, $userContext['id']);
            if (!$success) throw new \Exception("No se pudo actualizar la cuenta.");

            // 3. Auditoría (Crítico para Antifraude)
            $auditAction = ($nuevoEstatus === 'APROBADO') ? AuditAction::APPROVE_L2 : AuditAction::REJECTED;
            $this->proveedorModel->logAudit($idCuenta, $auditAction, "Dictamen bancario: {$nuevoEstatus}", $userContext['id']);

            $this->db->commit();
            return ServiceResponse::success(null, "Cuenta bancaria marcada como {$nuevoEstatus}.");

        } catch (\InvalidArgumentException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ServiceResponse::validation(errors: $e->getMessage());

        } catch (\Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ServiceResponse::error($e->getMessage());
        }
    }

    /**
     * Realiza el borrado lógico de una cuenta bancaria.
     * 
     * @param int $id ID de la cuenta a eliminar.
     * @param array $userContext Contexto del usuario autenticado.
     * @return ServiceResponse
     */
    public function deleteBank(int $id, array $userContext): ServiceResponse
    {
        try {
            $this->db->beginTransaction();

            // 1. Borrado Lógico (Soft Delete)
            $success = $this->bankModel->softDelete($id, $userContext['id']);
            if (!$success) throw new \Exception("No se pudo eliminar la cuenta seleccionada.");

            // 2. Auditoría
            $this->proveedorModel->logAudit($id, AuditAction::DELETED, "Baja de cuenta bancaria.", $userContext['id']);

            $this->db->commit();
            return ServiceResponse::success(null, "Cuenta bancaria eliminada con éxito.");

        } catch (\Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ServiceResponse::error($e->getMessage());
        }
    }

    /**
     * 
     */
    public function banks(int $supplierId): ServiceResponse
    {
        $data = $this->bankModel->findBySupplierId($supplierId);
        return ServiceResponse::success($data);
    }

    /**
     * 
     */
    public function getKpis(array $userContext): ServiceResponse
    {
        $filters = [];
        $role = RoleEnum::tryFrom((int)$userContext['rolid']);
        $scope = $role?->getScope() ?? 'propio';

        // APLICACIÓN DE LA MATRIZ DE VISIBILIDAD
        $scopeFilters = match($scope) {
            'propio' => ['usuarioid' => (int)$userContext['id']],
            'planta'  => ['plantaid' => (int)$userContext['plantaid']],
            'total'  => true,
            default  => false
        };

        if(!empty($scopeFilters) && is_array($scopeFilters)) {
            $filters = $scopeFilters;
        }
        
        return ServiceResponse::success(
            $this->proveedorModel->getKpi($filters),
            'Datos obtenidos correctamente.',
            200
        );
    }

    /**
     * Obtiene el reporte analítico del progreso del onboarding de todos los proveedores.
     * Diseñado para la visualización y auditoría del CEO.
     */
    public function getOnboardingReport(array $filters, array $userContext): ServiceResponse
    {
        try {
            // Protección de privilegios: Excluir proveedores del reporte
            if (($userContext['rol'] ?? '') === 'VENDOR') {
                return ServiceResponse::error("Acceso denegado. Rol insuficiente.", 403);
            }

            $this->logMessage("[getOnboardingReport] Iniciando reporte con filtros: " . json_encode($filters));

            $rawReport = $this->proveedorModel->getOnboardingReportData($filters);
            
            $this->logMessage("[getOnboardingReport] Registros obtenidos: " . count($rawReport));
            
            $processedReport = [];

            foreach ($rawReport as $index => $row) {
                try {
                    $processedReport[] = $this->mapOnboardingRow($row);
                } catch (\Exception $e) {
                    $this->logMessage("[getOnboardingReport] ERROR procesando registro {$index}: " . $e->getMessage() . " - Data: " . json_encode($row));
                    throw $e; // Re-lanzar para capturar en el catch principal
                }
            }

            $this->logMessage("[getOnboardingReport] Reporte procesado exitosamente");

            return ServiceResponse::success($processedReport, "Reporte de onboarding compilado con éxito.");

        } catch (\Exception $e) {
            $this->logMessage("[getOnboardingReport] ERROR: " . $e->getMessage() . " en " . $e->getFile() . ":" . $e->getLine());
            return ServiceResponse::error("Error al compilar el reporte: " . $e->getMessage(), 500);
        }
    }

    public function getSummary(int $supplierId): ServiceResponse
    {
        try {
            // 1. Procesar Órdenes de Compra (Viene como array de grupos por estatus)
            $rawPOs = $this->poModel->getDashboardKpis(['proveedorid' => $supplierId]);
            $ordenesActivas = 0;
            
            // Definimos qué estatus consideramos "Activos" para el Dashboard
            $estatusActivos = ['emitida', 'en_transito', 'recibida_parcial'];
            foreach ($rawPOs as $row) {
                if (in_array($row['estatus'], $estatusActivos)) {
                    $ordenesActivas += (int)$row['cantidad'];
                }
            }

            // 2. Procesar Facturas y Montos
            $metricsInvoices = $this->cxpModel->getDashboardKpis(['proveedorid' => $supplierId]);
            
            // 3. REUTILIZACIÓN: Obtener Onboarding (Compliance)
            // Pedimos los datos del reporte pero filtrados solo para este proveedor
            $onboardingDataRaw = $this->proveedorModel->getOnboardingReportData(['id_proveedor' => $supplierId]);
            $complianceData = !empty($onboardingDataRaw) 
                ? $this->mapOnboardingRow($onboardingDataRaw[0]) 
                : null;
            
            // // 4. Actividad Reciente
            $recentActivity = $this->proveedorModel->getRecentActivity($supplierId);

            // Armamos el payload final estandarizado para la UI
            $data = [
                'ordenes_activas'  => $ordenesActivas,
                'facturas_proceso' => (int)($metricsInvoices['congeladas'] + $metricsInvoices['aprobadas']),
                'monto_pendiente'  => (float)$metricsInvoices['monto_pendiente'],
                'compliance'       => $complianceData,
                'recientes'        => $recentActivity
            ];

            return ServiceResponse::success($data, "Métricas sincronizadas.");
            
        } catch (\PDOException $p) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logMessage($p, \LogLevel::CRITICAL, [
                'action' => 'storeBank',
                'id_proveedor' => $supplierId
            ]);
            return ServiceResponse::error(message: "Ocurrió un error de integridad en la base de datos.");
            
        } catch (\Exception $e) {
            return ServiceResponse::error("Error al compilar el dashboard: " . $e->getMessage());
        }
    }

    /**
     * Procesa una fila de la base de datos para convertirla en el objeto de negocio de Onboarding.
     * REUTILIZABLE: CEO Report y Supplier Dashboard.
     */
    private function mapOnboardingRow(array $row): array
    {
        $this->logMessage("[mapOnboardingRow] Procesando fila: " . json_encode($row));
        // $this->logMessage("[mapOnboardingRow] id_tipo_persona: " . $row['id_tipo_persona']);
        // $this->logMessage("[mapOnboardingRow] origen: " . $row['origen']);
        
        // Manejar caso donde id_tipo_persona es null - usar 'F' como valor por defecto
        $tipoPersona = $row['id_tipo_persona'] ?? 'F';
        $origen = $row['origen'] ?? 'Nacional';
        
        $requiredDocs = \DocumentTypeEnum::getRequiredList(
            $tipoPersona,
            $origen
        );
        
        $requiredCount = count($requiredDocs);
        $approvedCount = (int)$row['approved_docs_count'];

        // 2. Calcular el porcentaje matemático real de progreso del expediente
        $progressPercent = $requiredCount > 0 
            ? (int)round(($approvedCount / $requiredCount) * 100) 
            : 0;

        return [
            'id_proveedor'      => (int)$row['id_proveedor'],
            'razon_social'      => $row['razon_social'],
            'nombre_comercial'  => $row['nombre_comercial'] ?: $row['razon_social'],
            'rfc'               => $row['rfc'],
            'origen'            => $row['origen'],
            'estatus_onboarding'=> $row['estatus_onboarding'],
            'estatus_operativo' => (int)$row['estatus_operativo'],
            'created_at'        => $row['created_at'],
            
            // Métricas de Progreso de Expediente
            'expediente' => [
                'aprobados'  => $approvedCount,
                'requeridos' => $requiredCount,
                'porcentaje' => $progressPercent
            ],
            
            // Datos Satélite (Booleans y Enums para UI badges)
            'satelites' => [
                'bancos'             => $row['estatus_bancario'], // 'SIN_REGISTRAR', 'PENDIENTE', 'APROBADO'
                'direccion'          => (int)$row['tiene_direccion'] === 1,
                'contacto'           => (int)$row['tiene_contacto'] === 1,
                'config_financiera'  => (int)$row['tiene_config_financiera'] === 1
            ]
        ];
    }
}