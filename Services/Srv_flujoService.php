<?php

class Srv_flujoService
{
    use Loggable;

    private PDO $db;
    private Srv_ordenModel $ordenModel;
    private Srv_alcanceModel $alcanceModel;
    private Srv_inspeccionModel $inspeccionModel;
    private Srv_evidenciaModel $evidenciaModel;
    private Srv_permisosService $policy;
    private Srv_costosService $costService;
    private Srv_camposService $camposService;
    private ?Srv_agendaModel $agendaModel;
    private ?Srv_tramoModel $tramoModel;
    private ?Srv_relojService $reloj;

    public function __construct(
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_alcanceModel $alcanceModel = null,
        ?Srv_inspeccionModel $inspeccionModel = null,
        ?Srv_evidenciaModel $evidenciaModel = null,
        ?Srv_permisosService $policy = null,
        ?Srv_costosService $costService = null,
        ?Srv_camposService $camposService = null,
        ?Srv_agendaModel $agendaModel = null,
        ?Srv_tramoModel $tramoModel = null,
        ?Srv_relojService $reloj = null,
        private ?Srv_tarifasService $tarifas = null,
        private ?Srv_proveedorMrpModel $proveedorModel = null
    ) {
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->db = $this->ordenModel->getConexion();
        $this->alcanceModel = $alcanceModel ?? new Srv_alcanceModel();
        $this->inspeccionModel = $inspeccionModel ?? new Srv_inspeccionModel();
        $this->evidenciaModel = $evidenciaModel ?? new Srv_evidenciaModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->costService = $costService ?? new Srv_costosService();
        $this->camposService = $camposService ?? new Srv_camposService();
        // Solo se crean en las acciones que los usan: iniciar, enviar a calidad y cancelar.
        $this->agendaModel = $agendaModel;
        $this->tramoModel = $tramoModel;
        $this->reloj = $reloj;
    }

    /**
     * Único punto de escritura de estatus para una OT existente.
     * El Request valida antes de invocarlo; se mantienen defensas de entrada aquí.
     * Para inspecciones, payload['guardar_archivos'] es un callback interno, nunca del cliente.
     */
    public function transition(
        int $idorden,
        Srv_accionEnum $accion,
        array $user,
        array $payload = []
    ): ServiceResponse {
        if ($accion === Srv_accionEnum::INICIAR) {
            return ServiceResponse::error('La OT inicia al registrar el inicio de una actividad.', 409);
        }
        if (!(($payload['guardar_archivos'] ?? null) instanceof Closure)) {
            unset($payload['guardar_archivos']);
        }
        $rutas = [];
        try {
            $comentario = $this->validateInput($accion, $payload);
            $this->persisted($this->db->beginTransaction());
            $orden = $this->ordenModel->getForUpdate($idorden);
            if (!$orden || !$this->policy->canView($user, $orden)) {
                throw new Exception('Orden no encontrada.', 404);
            }
            if (!$this->policy->can($user, $accion->permission())) {
                throw new Exception('No tienes permiso para esta acción.', 403);
            }
            $anterior = Srv_estatusEnum::tryFrom((string)$orden['estatus']);
            if ($anterior === null || !in_array($anterior, $accion->fromStatuses(), true)) {
                throw new Exception('La acción no está permitida en el estatus actual.', 409);
            }
            $data = $this->applyAction($orden, $accion, $user, $payload, $rutas);
            $nuevo = $accion->to();
            $userId = (int)$user['id'];
            $this->persisted($this->ordenModel->updateStatus($idorden, $nuevo, $userId));
            $this->persisted($this->ordenModel->addHistory(
                $idorden, $accion, $anterior, $nuevo, $comentario, $userId
            ));
            $this->persisted($this->ordenModel->logAudit(
                $idorden, $accion->auditAction(), $comentario, (int)$user['id']
            ));
            if ((array_key_exists('total_estimado', $data) || array_key_exists('total_real', $data))
                && !$this->policy->can($user, 'r')) {
                foreach (['total_estimado', 'total_real'] as $key) {
                    if (array_key_exists($key, $data)) {
                        $data[$key] = null;
                    }
                }
            }
            $this->persisted($this->db->commit());
            return ServiceResponse::success(array_merge($data, ['estatus' => $nuevo->value]));
        } catch (InvalidArgumentException $e) {
            $this->revert($rutas);
            return ServiceResponse::validation($e->getMessage());
        } catch (PDOException | Error $e) {
            $this->revert($rutas);
            $this->logMessage($e, LogLevel::CRITICAL, ['idorden' => $idorden, 'accion' => $accion->value]);
            return $e instanceof PDOException && $e->errorInfo !== null && Srv_tallerService::missingAgenda($e)
                ? ServiceResponse::error(Srv_tallerService::SIN_AGENDA, 503)
                : ServiceResponse::error('Falla crítica de persistencia. Operación revertida.', 500);
        } catch (Exception $e) {
            $this->revert($rutas);
            $negocio = ($e->getCode() >= 400 && $e->getCode() <= 409 || $e->getCode() === 422);
            $this->logMessage($e, $negocio ? LogLevel::WARNING : LogLevel::CRITICAL, [
                'idorden' => $idorden, 'accion' => $accion->value,
            ]);
            return ServiceResponse::error(
                $negocio ? $e->getMessage() : 'Falla crítica de persistencia. Operación revertida.',
                $negocio ? (int)$e->getCode() : 500
            );
        }
    }

    /**
     * Callback: fn(int $idinspeccion, array &$rutas): array.
     * Devuelve ['ids_evidencia' => int[], 'rutas' => string[]] tras insertar evidencias
     * en la conexión compartida. Debe anexar cada ruta NUEVA al segundo argumento
     * apenas la escribe, incluso si después lanza una excepción. No abre ni cierra transacciones.
     */
    public function inspect(
        int $idorden, array $user, array $payload = [], ?callable $guardarArchivos = null
    ): ServiceResponse {
        $payload['guardar_archivos'] = $guardarArchivos;
        return $this->transition($idorden, Srv_accionEnum::INSPECCIONAR, $user, $payload);
    }

    public function submit(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::ENVIAR_AUTORIZACION, $user, $payload);
    }

    public function approve(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::AUTORIZAR, $user, $payload);
    }

    public function reject(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::NO_AUTORIZAR, $user, $payload);
    }

    public function start(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::INICIAR, $user, $payload);
    }

    /** D84: el llamador valida el ejecutor y bloquea la OT en su propia transacción. */
    public function startActivity(array $order, int $activityId, array $user, bool $manual = false): void
    {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Se requiere una transacción abierta.');
        }
        if ($order['estatus'] === Srv_estatusEnum::EN_PROCESO->value) return;
        if ($order['estatus'] !== Srv_estatusEnum::AUTORIZADA->value) {
            throw new Exception('La OT aún no está autorizada.', 409);
        }
        $id = (int)$order['idorden'];
        $uid = (int)$user['id'];
        $routes = [];
        try {
            $this->applyAction($order, Srv_accionEnum::INICIAR, $user, [], $routes);
        } catch (Exception $e) {
            if ($e->getCode() !== 422 || !str_contains($e->getMessage(), 'salario activo')) throw $e;
            throw new Exception('El técnico no tiene tarifa vigente; solicita al coordinador que la registre en Tarifas', 409, $e);
        }
        foreach ($this->allRows('getActivities', $id) as $activity) {
            if ($activity['origen'] !== 'original' || ($activity['tipo_ejecutor'] ?? 'tecnico') !== 'tecnico'
                || isset($activity['tarifa_hora'])) continue;
            try {
                $values = ($this->tarifas ??= new Srv_tarifasService())->lockActiveRate((int)$activity['tecnicoid']);
            } catch (Exception $e) {
                if ($e->getCode() !== 422) throw $e;
                throw new Exception('El técnico no tiene tarifa vigente; solicita al coordinador que la registre en Tarifas', 409, $e);
            }
            $values['tarifa_asignada_at'] = ($this->reloj ?? new Srv_relojService())->now();
            $this->persisted($this->alcanceModel->updateActivity($id, (int)$activity['idactividad'], $values, $uid));
        }
        $activity = $this->alcanceModel->getActivity($id, $activityId);
        if (!$activity || !$this->authorized($activity)) {
            throw new Exception('Actividad no encontrada.', 404);
        }
        $actor = $manual || ($activity['tipo_ejecutor'] ?? 'tecnico') === 'proveedor' ? 'coordinador' : 'técnico';
        $comment = "Iniciada por inicio de actividad {$activityId} del {$actor} {$uid}";
        $this->persisted($this->ordenModel->updateStatus($id, Srv_estatusEnum::EN_PROCESO, $uid));
        $this->persisted($this->ordenModel->addHistory($id, Srv_accionEnum::INICIAR, Srv_estatusEnum::AUTORIZADA, Srv_estatusEnum::EN_PROCESO, $comment, $uid));
        $this->persisted($this->ordenModel->logAudit($id, AuditAction::UPDATED, $comment, $uid));
    }

    public function requestExtra(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::SOLICITAR_ADICIONAL, $user, $payload);
    }

    public function approveExtra(
        int $idorden, int $idactividad, array $user, array $payload = []
    ): ServiceResponse {
        $payload['idactividad'] = $idactividad;
        return $this->transition($idorden, Srv_accionEnum::AUTORIZAR_ADICIONAL, $user, $payload);
    }

    public function rejectExtra(
        int $idorden, int $idactividad, array $user, array $payload = []
    ): ServiceResponse {
        $payload['idactividad'] = $idactividad;
        return $this->transition($idorden, Srv_accionEnum::RECHAZAR_ADICIONAL, $user, $payload);
    }

    public function sendToQuality(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::ENVIAR_CALIDAD, $user, $payload);
    }

    /** Mismo contrato de callback que inspect(); respuestas ya decodificadas y validadas. */
    public function qualityVerdict(
        int $idorden, array $user, array $payload = [], ?callable $guardarArchivos = null
    ): ServiceResponse {
        $accion = ($payload['resultado'] ?? null) === 'rechazada'
            ? Srv_accionEnum::RECHAZAR_CALIDAD : Srv_accionEnum::APROBAR_CALIDAD;
        $payload['guardar_archivos'] = $guardarArchivos;
        return $this->transition($idorden, $accion, $user, $payload);
    }

    public function close(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::CERRAR, $user, $payload);
    }

    public function cancel(int $idorden, array $user, array $payload = []): ServiceResponse
    {
        return $this->transition($idorden, Srv_accionEnum::CANCELAR, $user, $payload);
    }

    private function validateInput(Srv_accionEnum $accion, array $payload): ?string
    {
        $calidad = in_array($accion, [
            Srv_accionEnum::APROBAR_CALIDAD, Srv_accionEnum::RECHAZAR_CALIDAD,
        ], true);
        $comentario = $calidad ? ($payload['observaciones'] ?? null) : ($payload['comentario'] ?? null);
        if ($comentario !== null && !is_string($comentario)) {
            $this->invalid([$calidad ? 'observaciones' : 'comentario' => 'Debe ser texto.']);
        }
        $comentario = $comentario === null ? null : trim($comentario);
        if ($accion->requiresComment() && mb_strlen($comentario ?? '', 'UTF-8') < 10) {
            $this->invalid([$calidad ? 'observaciones' : 'comentario' => 'Debe tener al menos 10 caracteres.']);
        }
        // El checklist concreto depende de la OT; se valida en applyAction con la OT bloqueada.
        if ($accion === Srv_accionEnum::INSPECCIONAR && !is_array($payload['respuestas'] ?? null)) {
            $this->invalid(['respuestas' => 'Se requiere un arreglo de respuestas.']);
        }
        if ($calidad) {
            $resultado = $accion === Srv_accionEnum::APROBAR_CALIDAD ? 'aprobada' : 'rechazada';
            if (($payload['resultado'] ?? null) !== $resultado) {
                $this->invalid(['resultado' => 'El resultado no corresponde a la acción.']);
            }
            if (!is_array($payload['respuestas'] ?? null)) {
                $this->invalid(['respuestas' => 'Se requiere un arreglo de respuestas.']);
            }
        }
        return $comentario;
    }

    private function applyAction(
        array $orden, Srv_accionEnum $accion, array $user, array $payload, array &$rutas
    ): array {
        $idorden = (int)$orden['idorden'];
        $userId = (int)$user['id'];
        if ($accion === Srv_accionEnum::INSPECCIONAR) {
            [$checklist, $negativa] = $this->initialChecklist($orden);
            $errores = Srv_checklistEnum::validateItems($checklist, $payload['respuestas']);
            if ($errores) {
                $this->invalid($errores);
            }
            if ($negativa !== null) {
                $payload['respuestas'] = $this->labeled($checklist, $payload['respuestas']);
            }
            $id = $this->createInspection($idorden, 'inicial', 0, $payload, $userId);
            $this->saveFiles($idorden, $id, 'inspeccion', 'foto', $payload, $rutas, $checklist, $negativa);
            return ['idinspeccion' => $id];
        }
        if (in_array($accion, [Srv_accionEnum::APROBAR_CALIDAD, Srv_accionEnum::RECHAZAR_CALIDAD], true)) {
            $checklist = $this->qualityChecklist($orden);
            $payload['respuestas'] = $this->qualityAnswers($checklist, $accion, $payload['respuestas']);
            $intento = $this->inspeccionModel->countQualityAttempts($idorden) + 1;
            $id = $this->createInspection($idorden, 'calidad', $intento, $payload, $userId);
            $this->saveFiles($idorden, $id, 'calidad',
                $accion === Srv_accionEnum::APROBAR_CALIDAD ? 'pdi' : null, $payload, $rutas, $checklist, 'rechazado');
            return ['idinspeccion' => $id, 'intento' => $intento];
        }
        if (in_array($accion, [Srv_accionEnum::CANCELAR, Srv_accionEnum::NO_AUTORIZAR], true)) {
            Srv_agendaService::releaseOrder($this->agenda(), $idorden, $accion->value,
                ($this->reloj ?? new Srv_relojService())->now(), $userId);
        }
        if ($accion === Srv_accionEnum::CANCELAR) {
            // Un tramo abierto en una OT cancelada dejaría al técnico sin poder trabajar en otra.
            (new Srv_tiemposService($this->tramos(), $this->alcanceModel))
                ->closeOrder($idorden, 'OT cancelada', ($this->reloj ?? new Srv_relojService())->now(), $userId);
            return [];
        }
        if ($accion === Srv_accionEnum::NO_AUTORIZAR) {
            return [];
        }
        if ($accion === Srv_accionEnum::AUTORIZAR) {
            foreach ($this->allRows('getActivities', $idorden) as $activity) {
                if ($activity['origen'] === 'original') {
                    $this->freezeProvider($orden, $activity, $userId);
                }
            }
            return [];
        }

        $actividades = $this->allRows('getActivities', $idorden);
        $originales = array_filter($actividades, static fn(array $a): bool => $a['origen'] === 'original');
        $pendientes = array_filter($actividades, static fn(array $a): bool =>
            $a['origen'] === 'adicional' && $a['estatus_autorizacion'] === 'pendiente');
        switch ($accion) {
            case Srv_accionEnum::ENVIAR_AUTORIZACION:
                $errores = [];
                if (!$originales) {
                    $errores['actividades'] = 'Se requiere al menos una actividad original.';
                }
                if (empty($orden['fecha_compromiso'])) {
                    $errores['fecha_compromiso'] = 'La fecha de compromiso es obligatoria.';
                }
                if ($errores) {
                    $this->invalid($errores);
                }
                foreach ($originales as $activity) {
                    if (($activity['tipo_ejecutor'] ?? 'tecnico') === 'tecnico' && empty($activity['tecnicoid'])) {
                        $this->invalid(['tecnicoid' => 'Asigna un técnico a cada actividad de técnico antes de enviar a autorización.']);
                    }
                    $this->validateProvider($orden, $activity);
                }
                if ((float)$orden['total_estimado'] <= 0) {
                    $this->invalid(['total_estimado' => 'El total estimado debe ser mayor que cero.']);
                }
                return [];
            case Srv_accionEnum::INICIAR:
                $porId = array_column(array_filter($originales,
                    static fn(array $activity): bool => ($activity['tipo_ejecutor'] ?? 'tecnico') === 'tecnico'), null, 'idactividad');
                // Una actividad programada conserva el técnico de la agenda.
                $programados = array_intersect_key(
                    array_column($this->agenda()->activeByOrder($idorden), 'tecnicoid', 'idactividad'), $porId);
                foreach ($programados as $id => $tecnico) {
                    if ((int)($porId[$id]['tecnicoid'] ?? 0) !== (int)$tecnico) {
                        $values = ($this->tarifas ??= new Srv_tarifasService())->assignment(
                            $porId[$id], (int)$tecnico, $orden, $this->tramos(),
                            ($this->reloj ?? new Srv_relojService())->now());
                        $this->persisted($this->alcanceModel->updateActivity($idorden, $id, $values, $userId));
                        $porId[$id] = $values + $porId[$id];
                    }
                }
                foreach ($porId as $id => $actividad) {
                    if ((int)($actividad['tecnicoid'] ?? 0) < 1) {
                        $this->invalid(['actividades.' . $id . '.tecnicoid' => 'Asigna un técnico a cada actividad original.']);
                    }
                }
                return [];
            case Srv_accionEnum::SOLICITAR_ADICIONAL:
                if ($pendientes) {
                    throw new Exception('Ya existe un adicional pendiente de autorización.', 409);
                }
                return $this->createExtra($orden, $payload, $userId);
            case Srv_accionEnum::AUTORIZAR_ADICIONAL:
            case Srv_accionEnum::RECHAZAR_ADICIONAL:
                $id = (int)($payload['idactividad'] ?? 0);
                $extra = $this->alcanceModel->getActivity($idorden, $id);
                if (!$extra) {
                    throw new Exception('Adicional no encontrado.', 404);
                }
                if ($extra['origen'] !== 'adicional' || $extra['estatus_autorizacion'] !== 'pendiente'
                    || count($pendientes) !== 1) {
                    throw new Exception('El adicional no está pendiente de resolución.', 409);
                }
                $aprobado = $accion === Srv_accionEnum::AUTORIZAR_ADICIONAL;
                if ($aprobado) {
                    $this->freezeProvider($orden, $extra, $userId);
                }
                $this->persisted($this->alcanceModel->resolveExtra($idorden, $id, $aprobado, $userId));
                return $aprobado ? $this->updateTotals($orden, $userId, false) : [];
            case Srv_accionEnum::ENVIAR_CALIDAD:
                if ($pendientes) {
                    throw new Exception('Hay adicionales pendientes de autorización.', 409);
                }
                if ($this->tramos()->openByOrder($idorden)) {
                    throw new Exception('Hay actividades con tiempo corriendo. Termínalas antes de enviar a calidad.', 409);
                }
                foreach ($actividades as $actividad) {
                    if (!$this->authorized($actividad)) {
                        continue;
                    }
                    if (($actividad['tipo_ejecutor'] ?? 'tecnico') === 'proveedor') {
                        if (empty($actividad['fecha_inicio']) || empty($actividad['fecha_fin'])) {
                            $this->invalid(['actividades.' . $actividad['idactividad'] => 'Registra inicio y fin del proveedor.']);
                        }
                    } elseif (empty($actividad['fecha_fin']) || !$this->captured($actividad['horas_reales'] ?? null)) {
                        $this->invalid(['actividades.' . $actividad['idactividad'] => 'Captura fecha de fin y horas reales.']);
                    }
                }
                return [];
            case Srv_accionEnum::CERRAR:
                if ($this->tramos()->hasPendingOvertime($idorden)) {
                    throw new Exception('Resuelve las horas extra pendientes antes de cerrar la OT.', 409);
                }
                $autorizadas = [];
                foreach ($actividades as $actividad) {
                    if ($this->authorized($actividad)) {
                        $autorizadas[(int)$actividad['idactividad']] = true;
                        if (!$this->captured($actividad['costo_real'] ?? null)) {
                            $this->invalid(['actividades.' . $actividad['idactividad'] . '.costo_real' => 'Captura el costo real.']);
                        }
                        if (($actividad['tipo_ejecutor'] ?? 'tecnico') === 'proveedor') {
                            $this->requireDocument($idorden, $actividad, 'factura');
                        }
                    }
                }
                if (!$autorizadas) {
                    $this->invalid(['actividades' => 'Se requieren actividades con costos reales capturados.']);
                }
                $consumo = null;
                if ($this->costService->isHistorical($orden)) {
                    foreach ($this->allRows('getMaterials', $idorden) as $material) {
                        if (($material['idactividad'] === null || isset($autorizadas[(int)$material['idactividad']]))
                            && (!$this->captured($material['cantidad_consumida'] ?? null)
                                || !$this->captured($material['costo_unitario_real'] ?? null))) {
                            $this->invalid(['materiales.' . $material['idmaterial'] => 'Captura consumo y costo unitario real.']);
                        }
                    }
                } else {
                    // La OT ya está bloqueada; almacén no puede registrar movimientos hasta terminar el cierre.
                    $consumo = $this->allRows('getConsumption', $idorden, true);
                    $hasConsumption = (bool)array_filter($consumo, static fn(array $row): bool =>
                        bccomp((string)$row['cantidad_real'], '0', 4) > 0);
                    if (!$hasConsumption) {
                        if (($payload['confirmar_consumo_cero'] ?? false) !== true) {
                            $this->invalid(['confirmar_consumo_cero' => 'Confirma que la OT no tiene consumo real de almacén.']);
                        }
                        $this->persisted($this->ordenModel->confirmZeroConsumption($idorden, $userId));
                    }
                }
                if (!$this->evidenciaModel->list($idorden, ['etapa' => 'cierre', 'tipo_archivo' => 'foto', 'limit' => 1])) {
                    $this->invalid(['evidencias' => 'Se requiere al menos una foto de cierre.']);
                }
                return $this->updateTotals($orden, $userId, true, $consumo);
            default:
                throw new Exception('Acción no disponible para una OT existente.', 409);
        }
    }

    /**
     * Inspección inicial de la OT y su respuesta negativa. Las OT de versión 1 siguen con los
     * 9 puntos fijos, sin fotos por reactivo (negativa null).
     */
    private function initialChecklist(array $orden): array
    {
        $config = $this->camposService->configOf($orden);
        if (is_array($config['checklist_inicial'] ?? null)) {
            return [Srv_checklistEnum::initialItems($config['checklist_inicial']), 'con_observacion'];
        }
        return [Srv_checklistEnum::items(Srv_checklistEnum::INSPECCION_INICIAL->value), null];
    }

    /** Reactivos congelados al abrir la OT, con sus opciones. */
    private function qualityChecklist(array $orden): array
    {
        $config = $this->camposService->configOf($orden);
        if (empty($config['checklist'])) {
            throw new Exception('Esta orden no tiene checklist de calidad configurado. Contacta a Sistemas.', 409);
        }
        return Srv_checklistEnum::qualityItems($config['checklist']);
    }

    /** Valida las respuestas y les agrega la etiqueta vigente en la OT, que nunca se toma del cliente. */
    private function qualityAnswers(array $checklist, Srv_accionEnum $accion, array $respuestas): array
    {
        $errores = Srv_checklistEnum::validateItems($checklist, $respuestas);
        if (!$errores && $accion === Srv_accionEnum::APROBAR_CALIDAD) {
            foreach ($respuestas as $respuesta) {
                if ($respuesta['valor'] === 'rechazado') {
                    $errores[$respuesta['clave']] = 'No se puede aprobar la calidad con este reactivo rechazado.';
                }
            }
        }
        // D42: el resultado se deriva del checklist; un rechazo necesita al menos un reactivo rechazado.
        if (!$errores && $accion === Srv_accionEnum::RECHAZAR_CALIDAD
            && !in_array('rechazado', array_column($respuestas, 'valor'), true)) {
            $errores['resultado'] = 'Para rechazar la calidad marca al menos un reactivo como rechazado.';
        }
        if ($errores) {
            $this->invalid($errores);
        }
        return $this->labeled($checklist, $respuestas);
    }

    /** Respuestas ya validadas con la etiqueta vigente en la OT, que nunca se toma del cliente. */
    private function labeled(array $checklist, array $respuestas): array
    {
        $etiquetas = array_column($checklist, 'descripcion', 'clave');
        return array_map(static fn(array $r): array => ['clave' => $r['clave'], 'etiqueta' => $etiquetas[$r['clave']]]
            + array_intersect_key($r, ['valor' => true, 'comentario' => true]), array_values($respuestas));
    }

    private function requireDocument(int $orderId, array $activity, string $document): void
    {
        $id = (int)$activity['idactividad'];
        if (!$this->evidenciaModel->list($orderId, [
            'idactividad' => $id, 'tipo_documento' => $document, 'tipo_archivo' => 'documento', 'estado' => 2, 'limit' => 1,
        ])) {
            $this->invalid(['actividades.' . $id . '.' . $document => 'Se requiere el documento de ' . $document . '.']);
        }
    }

    private function validateProvider(array $order, array $activity): ?array
    {
        if (($activity['tipo_ejecutor'] ?? 'tecnico') !== 'proveedor') {
            return null;
        }
        $provider = Srv_proveedorMrpService::requireEligible($activity['idproveedor_mrp'] ?? null,
            (int)$order['plantaid'], $this->proveedorModel);
        $this->requireDocument((int)$order['idorden'], $activity, 'cotizacion');
        if ((float)($activity['costo_estimado'] ?? 0) <= 0) {
            $this->invalid(['importe_cotizacion' => 'Registra un importe de cotización mayor que cero.']);
        }
        return $provider;
    }

    private function freezeProvider(array $order, array $activity, int $userId): void
    {
        $provider = $this->validateProvider($order, $activity);
        if ($provider === null) {
            return;
        }
        $this->persisted($this->alcanceModel->updateActivity((int)$order['idorden'], (int)$activity['idactividad'],
            ['proveedor_razon_social' => $provider['razon_social'], 'proveedor_rfc' => $provider['rfc']], $userId));
    }

    private function createExtra(array $orden, array $payload, int $userId): array
    {
        $idorden = (int)$orden['idorden'];
        if (!is_string($payload['descripcion'] ?? null) || trim($payload['descripcion']) === ''
            || mb_strlen($payload['descripcion'], 'UTF-8') > 500) {
            $this->invalid(['descripcion' => 'Se requiere una descripción de hasta 500 caracteres.']);
        }
        $executor = Srv_proveedorMrpService::executorFields($payload, (int)$orden['plantaid'], true, $this->proveedorModel);
        if (array_key_exists('costo_estimado', $payload)) {
            $this->invalid(['costo_estimado' => 'El importe se calcula con la tarifa o se registra al cargar la cotización.']);
        }
        foreach ($executor['tipo_ejecutor'] === 'proveedor' ? [] : ['horas_estimadas'] as $campo) {
            if (!$this->captured($payload[$campo] ?? null)) {
                $this->invalid([$campo => 'Se requiere un número mayor o igual a cero.']);
            }
        }
        if (!is_array($payload['materiales'] ?? [])) {
            $this->invalid(['materiales' => 'Debe ser un arreglo.']);
        }
        $campos = $this->camposService->rows($this->camposService->configOf($orden), $payload['campos'] ?? null);
        $estimate = ['costo_estimado' => '0.00'];
        if ($executor['tipo_ejecutor'] === 'tecnico') {
            if (!isset($payload['tecnicoid'])) $this->invalid(['tecnicoid' => 'Asigna un técnico al adicional.']);
            $estimate = ($this->tarifas ??= new Srv_tarifasService())->estimateAssignment($payload, $orden,
                ($this->reloj ?? new Srv_relojService())->now());
        }
        $id = $this->alcanceModel->insertActivity($idorden, $executor + $estimate + [
            'origen' => 'adicional', 'estatus_autorizacion' => 'pendiente',
            'descripcion' => trim($payload['descripcion']), 'horas_estimadas' => $payload['horas_estimadas'] ?? 0,
        ], $userId);
        $this->persisted($id);
        foreach ($campos as $campo) {
            $this->persisted($this->alcanceModel->insertFieldValue($id, $campo, $userId));
        }
        foreach ($payload['materiales'] ?? [] as $index => $material) {
            $historical = $this->costService->isHistorical($orden);
            if (!$historical) {
                $material = $this->costService->inventoryMaterial($orden, $material, $this->alcanceModel);
            }
            if (!is_array($material) || !is_string($material['descripcion'] ?? null)
                || trim($material['descripcion']) === '' || mb_strlen($material['descripcion'], 'UTF-8') > 255
                || !$this->captured($material['cantidad_estimada'] ?? null)
                || !$this->captured($material['costo_unitario_estimado'] ?? null)) {
                $this->invalid(['materiales.' . $index => 'Descripción, cantidad y costo estimados válidos requeridos.']);
            }
            $fields = [
                'idactividad' => $id, 'descripcion' => trim($material['descripcion']),
                'unidad' => $material['unidad'] ?? null, 'cantidad_estimada' => $material['cantidad_estimada'],
                'costo_unitario_estimado' => $material['costo_unitario_estimado'],
            ];
            if (!$historical) {
                $fields['idinsumo'] = $material['idinsumo'];
            }
            $this->persisted($this->alcanceModel->insertMaterial($idorden, $fields, $userId));
        }
        return ['idactividad' => $id];
    }

    private function createInspection(int $idorden, string $tipo, int $intento, array $payload, int $userId): int
    {
        $id = $this->inspeccionModel->create($idorden, [
            'tipo' => $tipo, 'intento' => $intento, 'resultado' => $tipo === 'calidad' ? $payload['resultado'] : null,
            'respuestas' => json_encode($payload['respuestas'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'observaciones' => $payload['observaciones'] ?? null,
        ], $userId);
        $this->persisted($id);
        return $id;
    }

    /** $negativa: respuesta que exige fotos del reactivo; null si la inspección no admite fotos por reactivo. */
    private function saveFiles(
        int $idorden, int $idinspeccion, string $etapa, ?string $tipoRequerido, array $payload, array &$rutas,
        array $checklist = [], ?string $negativa = null
    ): void {
        $guardar = $payload['guardar_archivos'] ?? null;
        $ids = [];
        if ($guardar !== null) {
            if (!($guardar instanceof Closure)) {
                throw new UnexpectedValueException('Callback de evidencias inválido.');
            }
            $guardados = $guardar($idinspeccion, $rutas);
            if (is_array($guardados) && is_array($guardados['rutas'] ?? null)) {
                $rutas = array_merge($rutas, $guardados['rutas']);
            }
            if (!is_array($guardados) || !is_array($guardados['ids_evidencia'] ?? null)
                || !is_array($guardados['rutas'] ?? null)) {
                throw new UnexpectedValueException('Resultado del callback de evidencias inválido.');
            }
            $ids = $guardados['ids_evidencia'];
        }
        $encontrado = false;
        $fotos = [];
        foreach ($ids as $id) {
            $evidencia = $this->evidenciaModel->get((int)$id);
            if (!$evidencia || (int)$evidencia['idorden'] !== $idorden
                || (int)$evidencia['idinspeccion'] !== $idinspeccion || $evidencia['etapa'] !== $etapa) {
                throw new UnexpectedValueException('La evidencia no pertenece al dictamen actual.');
            }
            $encontrado = $encontrado || $evidencia['tipo_archivo'] === $tipoRequerido;
            $reactivo = $evidencia['reactivo_clave'] ?? null;
            if ($reactivo !== null) {
                $fotos[$reactivo] = ($fotos[$reactivo] ?? 0) + 1;
            }
        }
        $this->requireItemPhotos($checklist, $payload['respuestas'], $fotos, $negativa);
        if ($tipoRequerido !== null && !$encontrado) {
            $this->invalid([$tipoRequerido === 'pdi' ? 'pdi' : 'fotos' =>
                $tipoRequerido === 'pdi' ? 'Debes cargar un PDI en este dictamen.' : 'Debes guardar al menos una foto.']);
        }
    }

    /**
     * Fotos por reactivo ($fotos: clave => cantidad), en la misma inspección o dictamen: solo en
     * reactivos del checklist con respuesta negativa, y de 1 a 3 en cada respuesta negativa.
     */
    private function requireItemPhotos(array $checklist, array $respuestas, array $fotos, ?string $negativa): void
    {
        $reactivos = array_column($checklist, null, 'clave');
        $valores = array_column($respuestas, 'valor', 'clave');
        $maximo = Srv_checklistEnum::MAX_FOTOS_REACTIVO;
        $errores = [];
        foreach ($fotos as $clave => $total) {
            $campo = 'foto_reactivo.' . $clave;
            if (!isset($reactivos[$clave])) {
                $errores[$campo] = 'El reactivo no pertenece al checklist.';
            } elseif ($negativa === null) {
                $errores[$campo] = 'Esta inspección no admite fotos por reactivo.';
            } elseif (($valores[$clave] ?? null) !== $negativa) {
                $errores[$campo] = 'Solo se adjuntan fotos a reactivos marcados como '
                    . Srv_checklistEnum::NEGATIVAS[$negativa] . '.';
            } elseif ($total > $maximo) {
                $errores[$campo] = "Máximo {$maximo} fotos por reactivo.";
            }
        }
        foreach ($negativa === null ? [] : $respuestas as $respuesta) {
            if ($respuesta['valor'] === $negativa && !isset($fotos[$respuesta['clave']])) {
                $errores['foto_reactivo.' . $respuesta['clave']] = 'Adjunta al menos una foto de: '
                    . $reactivos[$respuesta['clave']]['descripcion'] . '.';
            }
        }
        if ($errores) {
            $this->invalid($errores);
        }
    }

    private function agenda(): Srv_agendaModel
    {
        return $this->agendaModel ??= new Srv_agendaModel();
    }

    private function tramos(): Srv_tramoModel
    {
        return $this->tramoModel ??= new Srv_tramoModel();
    }

    /** Recorre todas las páginas: una OT con más de 500 filas no se calcula parcialmente. */
    private function allRows(string $method, int $idorden, bool ...$options): array
    {
        $rows = [];
        $offset = 0;
        do {
            $page = $this->alcanceModel->$method($idorden, 500, $offset, ...$options);
            $rows = array_merge($rows, $page);
            $offset += 500;
        } while (count($page) === 500);
        return $rows;
    }

    private function updateTotals(array $orden, int $userId, bool $cerrar, ?array $consumo = null): array
    {
        $id = (int)$orden['idorden'];
        if (!$this->costService->isHistorical($orden)) {
            $consumo ??= $this->allRows('getConsumption', $id);
        }
        $costos = $this->costService->calculate($this->allRows('getActivities', $id), $this->allRows('getMaterials', $id), $consumo);
        $real = $cerrar ? $costos['real']['total'] : (isset($orden['total_real']) ? (float)$orden['total_real'] : null);
        $this->persisted($this->ordenModel->updateTotals($id, $costos['estimado']['total'], $real, $userId));
        return $cerrar ? ['total_real' => $real, 'total_estimado' => $costos['estimado']['total']]
            : ['total_estimado' => $costos['estimado']['total']];
    }

    private function authorized(array $actividad): bool
    {
        return $actividad['origen'] === 'original' || $actividad['estatus_autorizacion'] === 'autorizada';
    }

    private function captured(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float)$value) && (float)$value >= 0;
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir la operación.', 500);
        }
    }

    private function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function revert(array $rutas): void
    {
        try {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        } catch (Throwable $e) {
            $this->logMessage($e, LogLevel::CRITICAL, ['action' => 'rollback_service_order']);
        } finally {
            foreach (array_unique(array_filter($rutas, 'is_string')) as $ruta) {
                if (is_file($ruta) && !unlink($ruta)) {
                    $this->logMessage('No se pudo limpiar una evidencia revertida.', LogLevel::CRITICAL);
                }
            }
        }
    }
}
