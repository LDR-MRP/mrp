<?php

class Srv_ordenesService
{
    use Loggable;

    private PDO $db;
    private Srv_ordenModel $ordenModel;
    private Srv_alcanceModel $alcanceModel;
    private Srv_inspeccionModel $inspeccionModel;
    private Srv_evidenciaModel $evidenciaModel;
    private Srv_permisosService $policy;
    private Srv_costosService $costService;
    private Srv_vinService $vinService;
    private Srv_catalogosService $catalogosService;
    private Srv_camposService $camposService;
    private ?Srv_agendaModel $agendaModel;
    private ?Srv_tramoModel $tramoModel;

    public function __construct(
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_alcanceModel $alcanceModel = null,
        ?Srv_inspeccionModel $inspeccionModel = null,
        ?Srv_evidenciaModel $evidenciaModel = null,
        ?Srv_permisosService $policy = null,
        ?Srv_costosService $costService = null,
        ?Srv_vinService $vinService = null,
        ?Srv_catalogosService $catalogosService = null,
        ?Srv_camposService $camposService = null,
        ?Srv_agendaModel $agendaModel = null,
        ?Srv_tramoModel $tramoModel = null,
        private ?Srv_proveedorMrpModel $proveedorModel = null,
        private ?Srv_tarifasService $tarifas = null,
        private ?Srv_flujoService $flujo = null,
        private ?Srv_relojService $reloj = null
    ) {
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->db = $this->ordenModel->getConexion();
        $this->alcanceModel = $alcanceModel ?? new Srv_alcanceModel();
        $this->inspeccionModel = $inspeccionModel ?? new Srv_inspeccionModel();
        $this->evidenciaModel = $evidenciaModel ?? new Srv_evidenciaModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->costService = $costService ?? new Srv_costosService();
        $this->vinService = $vinService ?? new Srv_vinService();
        $this->catalogosService = $catalogosService ?? new Srv_catalogosService();
        $this->camposService = $camposService ?? new Srv_camposService();
        $this->agendaModel = $agendaModel;
        $this->tramoModel = $tramoModel;
    }

    public function index(array $filters, array $user): ServiceResponse
    {
        return $this->run(function () use ($filters, $user): array {
            $this->permission($user, 'r');
            return $this->summaries($filters, $user);
        });
    }

    public function kpis(array $user): ServiceResponse
    {
        return $this->run(function () use ($user): array {
            $this->permission($user, 'r');
            return $this->ordenModel->kpis($this->policy->scopeFilters($user));
        });
    }

    public function catalogs(array $user, mixed $orderId = null): ServiceResponse
    {
        return $this->run(function () use ($user, $orderId): array {
            $this->permission($user, 'r');
            $order = null;
            if ($orderId !== null) {
                if (filter_var($orderId, FILTER_VALIDATE_INT) === false || (int)$orderId < 1) {
                    $this->invalid(['idorden' => 'Selecciona una orden válida.']);
                }
                $order = $this->order((int)$orderId, $user);
            }
            $users = $this->pages(fn(int $offset): array =>
                $this->ordenModel->users((int)$user['plantaid'], 500, $offset));
            $data = [
                'tipos_servicio' => $this->catalogosService->typeOptions(),
                'estatus' => array_map(static fn($e): array =>
                    ['valor' => $e->value, 'etiqueta' => $e->label()], Srv_estatusEnum::cases()),
                'usuarios' => array_map(static fn(array $u): array =>
                    ['idusuario' => (int)$u['idusuario'], 'nombre' => $u['nombre']], $users),
            ];
            if ($order !== null) {
                $canReadRates = defined('SRV_TARIFAS') && $this->policy->can($user, 'r', SRV_TARIFAS);
                $data['tecnicos_alcance'] = ($this->tarifas ??= new Srv_tarifasService())->estimateOptions((int)$order['plantaid'], $canReadRates);
                $data['puede_ver_tarifas'] = $canReadRates;
            }
            return $data;
        });
    }

    public function supplies(string $query, array $user, ?int $orderId = null): ServiceResponse
    {
        return $this->run(function () use ($query, $user, $orderId): array {
            $this->permission($user, 'r');
            $order = $orderId === null ? null : $this->order($orderId, $user);
            return array_map(function (array $row) use ($order): array {
                $item = ['idinsumo' => (int)$row['idinsumo'], 'clave' => $row['clave'],
                    'descripcion' => $row['descripcion'], 'unidad' => $row['unidad']];
                if ($order !== null) {
                    $estimate = $this->alcanceModel->inventoryEstimate((int)$row['idinsumo'], (int)$order['plantaid']);
                    if ($estimate) $item += $this->costService->plantEstimate($estimate);
                }
                return $item;
            }, $this->ordenModel->supplies($query));
        });
    }

    public function checklists(string $tipo, array $user): ServiceResponse
    {
        return $this->run(function () use ($tipo, $user): array {
            $this->permission($user, 'r');
            if (Srv_checklistEnum::tryFrom($tipo) === null) {
                $this->invalid(['tipo' => 'Tipo de checklist no válido.']);
            }
            return Srv_checklistEnum::items($tipo);
        });
    }

    public function vinLookup(string $vin, array $user): ServiceResponse
    {
        return $this->run(function () use ($vin, $user): array {
            $this->permission($user, 'r');
            $vehicle = $this->vinService->lookup($vin);
            if ($vehicle === null) {
                throw new Exception('VIN no encontrado en WMS.', 404);
            }
            return $this->fields($vehicle, 'vin marca modelo anio color') + [
                'ot_abiertas' => array_values(array_filter($this->summaries(['vin' => $vin], $user),
                    static fn(array $o): bool => !Srv_estatusEnum::from($o['estatus'])->isFinal())),
            ];
        });
    }

    public function byVin(string $vin, array $user): ServiceResponse
    {
        return $this->run(function () use ($vin, $user): array {
            $this->permission($user, 'r');
            $vehicle = $this->vinService->lookup($vin);
            return ['vin' => $vin, 'vehiculo' => $vehicle === null ? null :
                $this->fields($vehicle, 'marca modelo anio color'),
                'ordenes' => $this->summaries(['vin' => $vin], $user)];
        });
    }

    public function show(int $idorden, array $user): ServiceResponse
    {
        return $this->run(function () use ($idorden, $user): array {
            $order = $this->order($idorden, $user);
            $this->permission($user, 'r');
            return $this->detail($order, $user);
        });
    }

    public function consumption(int $idorden, array $user): ServiceResponse
    {
        return $this->run(function () use ($idorden, $user): array {
            $order = $this->order($idorden, $user);
            $this->permission($user, 'r');
            $historical = $this->costService->isHistorical($order);
            $items = $historical ? [] : $this->costService->consumption(
                $this->activities($idorden), $this->materials($idorden), $this->inventoryConsumption($order)
            );
            $decimals = array_column($this->ordenModel->supplyDecimals(array_column($items, 'idinsumo')), 'decimales_unidad', 'idinsumo');
            foreach ($items as &$item) {
                $item['decimales_unidad'] = (int)($decimals[$item['idinsumo']] ?? 4);
            }
            unset($item);
            return [
                'materiales_historicos' => $historical,
                'items' => $items,
            ];
        });
    }

    /** Payload previamente validado por Requests/Srv_ordenes; defensas de negocio aquí. */
    public function store(array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($payload, $user): array {
            $this->permission($user, Srv_accionEnum::ABRIR->permission());
            $this->validateHeader($payload, $user, true);
            $vehicle = $this->vinService->lookup($payload['vin']);
            if ($vehicle === null) {
                $this->invalid(['vin' => 'El VIN no existe como unidad tatuada o facturada en WMS.']);
            }
            // Congela campos y checklist: los cambios posteriores al catálogo no afectan a esta OT.
            $config = $this->catalogosService->configFor((string)($payload['tipo_servicio'] ?? ''));
            $uid = (int)$user['id'];
            $id = (int)$this->ordenModel->insert([
                ...$this->fields($payload, 'vin responsableid ubicacion kilometraje descripcion_solicitud fecha_compromiso'),
                'tipo_servicio' => $config['clave'],
                'config_servicio' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'vin_modelo' => $vehicle['modelo'], 'estatus' => Srv_estatusEnum::REGISTRADA,
                'plantaid' => (int)$user['plantaid'], 'usuarioid' => $uid, 'created_by' => $uid,
            ]);
            $this->persisted($id);
            $folio = sprintf('OT-%s-%06d', date('Y'), $id);
            $this->persisted($this->ordenModel->setFolio($id, $folio, $uid));
            $this->persisted($this->ordenModel->addHistory($id, Srv_accionEnum::ABRIR,
                null, Srv_estatusEnum::REGISTRADA, null, $uid));
            $this->audit($id, $uid, AuditAction::CREATED, 'Apertura de OT.');
            return ['idorden' => $id, 'folio' => $folio, 'estatus' => Srv_estatusEnum::REGISTRADA->value];
        }, true, 201);
    }

    public function update(int $idorden, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($idorden, $payload, $user): array {
            $order = $this->editable($idorden, $user, [Srv_estatusEnum::REGISTRADA, Srv_estatusEnum::INSPECCIONADA]);
            $this->validateHeader($payload, $user);
            $this->persisted($this->ordenModel->updateHeader($idorden, $payload, (int)$user['id']));
            $this->audit($idorden, (int)$user['id'], AuditAction::UPDATED, 'Actualización de datos generales.');
            return $this->detail(array_replace($order, $this->fields($payload,
                'responsableid ubicacion kilometraje descripcion_solicitud fecha_compromiso')), $user);
        }, true);
    }

    public function saveScope(int $idorden, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($idorden, $payload, $user): array {
            $order = $this->editable($idorden, $user, [Srv_estatusEnum::INSPECCIONADA]);
            $this->validateHeader($this->fields($payload, 'fecha_compromiso'), $user);
            if (!is_array($payload['actividades'] ?? null) || !is_array($payload['materiales_generales'] ?? null)) {
                $this->invalid(['alcance' => 'Se requieren actividades y materiales_generales como arreglos.']);
            }
            $uid = (int)$user['id'];
            $activities = $this->activities($idorden);
            $originals = array_filter($activities, static fn(array $a): bool => $a['origen'] === 'original');
            $ids = array_column($originals, 'idactividad');
            $previous = array_column($originals, null, 'idactividad');
            $referenced = [];
            // Se liberan las reservas de las versiones que van a quedar históricas.
            if ($originals) {
                Srv_agendaService::releaseOrder($this->agendaModel ??= new Srv_agendaModel(), $idorden,
                    'Reemplazo de alcance original.', (new Srv_relojService())->now(), $uid);
            }
            // Reemplazo lógico: conserva los registros previos para auditoría.
            foreach ($this->materials($idorden) as $material) {
                if ($material['idactividad'] === null || in_array($material['idactividad'], $ids)) {
                    $this->persisted($this->alcanceModel->updateMaterial($idorden, (int)$material['idmaterial'], ['estado' => 0], $uid));
                }
            }
            foreach ($originals as $activity) {
                $this->persisted($this->alcanceModel->updateActivity($idorden, (int)$activity['idactividad'], ['estado' => 0], $uid));
            }
            $config = $this->camposService->configOf($order);
            foreach ($payload['actividades'] as $index => $activity) {
                $this->validateEstimate($activity, false);
                $executor = Srv_proveedorMrpService::executorFields($activity, (int)$order['plantaid'], false, $this->proveedorModel);
                $priorId = (int)($activity['idactividad'] ?? 0);
                if ($priorId && (!isset($previous[$priorId]) || isset($referenced[$priorId]))) {
                    $this->invalid(['idactividad' => 'La versión anterior debe ser una actividad original única de esta OT.']);
                }
                $referenced[$priorId] = true;
                $values = $this->camposService->rows($config, $activity['campos'] ?? null, "actividades.{$index}.");
                $estimate = $executor['tipo_ejecutor'] === 'tecnico' && isset($activity['tecnicoid'])
                    ? ($this->tarifas ??= new Srv_tarifasService())->estimateAssignment($activity, $order, (new Srv_relojService())->now())
                    : ['costo_estimado' => '0.00'];
                $id = $this->alcanceModel->insertActivity($idorden,
                    $executor + $estimate + $this->fields($activity, 'descripcion horas_estimadas') + ['origen' => 'original'], $uid);
                $this->persisted($id);
                if ($priorId && $executor['tipo_ejecutor'] === 'proveedor'
                    && ($previous[$priorId]['tipo_ejecutor'] ?? 'tecnico') === 'proveedor'
                    && $executor['idproveedor_mrp'] !== null
                    && (string)($previous[$priorId]['idproveedor_mrp'] ?? '') === $executor['idproveedor_mrp']) {
                    foreach ($this->pages(fn(int $offset): array => $this->evidenciaModel->list($idorden,
                        ['idactividad' => $priorId, 'limit' => 500, 'offset' => $offset])) as $document) {
                        if (in_array($document['tipo_documento'] ?? null, ['cotizacion', 'factura'], true)
                            && (int)($document['estado'] ?? 2) === 2) {
                            $this->persisted($this->evidenciaModel->create($idorden, ['idactividad' => $id] + $document, $uid));
                            if ($document['tipo_documento'] === 'cotizacion') {
                                $this->persisted($this->alcanceModel->updateActivity($idorden, $id,
                                    ['costo_estimado' => $previous[$priorId]['costo_estimado']], $uid));
                            }
                        }
                    }
                }
                foreach ($values as $value) {
                    $this->persisted($this->alcanceModel->insertFieldValue($id, $value, $uid));
                }
                if (!is_array($activity['materiales'] ?? null)) {
                    $this->invalid(['materiales' => 'Debe ser un arreglo.']);
                }
                foreach ($activity['materiales'] as $material) {
                    $this->insertMaterial($order, $id, $material, $uid);
                }
            }
            foreach ($payload['materiales_generales'] as $material) {
                $this->insertMaterial($order, null, $material, $uid);
            }
            $this->persisted($this->ordenModel->updateHeader($idorden, $this->fields($payload, 'fecha_compromiso'), $uid));
            $costs = $this->costs($order);
            $this->persisted($this->ordenModel->updateTotals($idorden, $costs['estimado']['total'],
                $order['total_real'] === null ? null : (float)$order['total_real'], $uid));
            $this->audit($idorden, $uid, AuditAction::UPDATED, 'Reemplazo de alcance original.');
            return ['total_estimado' => $this->policy->can($user, 'r') ? $costs['estimado']['total'] : null];
        }, true);
    }

    public function saveExecution(int $idorden, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($idorden, $payload, $user): array {
            $rows = $payload['actividades'] ?? null;
            if (!is_array($rows) || !is_array($payload['materiales'] ?? null)) {
                $this->invalid(['ejecucion' => 'Se requieren actividades y materiales como arreglos.']);
            }
            $overtime = array_filter($rows, static fn($row): bool => is_array($row)
                && (array_key_exists('es_extra', $row) || array_key_exists('extra_desde', $row)));
            $order = $this->order($idorden, $user, true, (bool)$overtime);
            if (!in_array(Srv_estatusEnum::from($order['estatus']), [Srv_estatusEnum::AUTORIZADA, Srv_estatusEnum::EN_PROCESO,
                Srv_estatusEnum::EN_CALIDAD, Srv_estatusEnum::LIBERADA], true)) {
                throw new Exception('La acción no está permitida en el estatus actual.', 409);
            }
            $starting = $order['estatus'] === Srv_estatusEnum::AUTORIZADA->value;
            $invoiceOnly = !$starting && $order['estatus'] !== Srv_estatusEnum::EN_PROCESO->value;
            // O6 usa Agenda u. Una solicitud mixta conserva el permiso de escritura de Ejecución.
            if ($payload['materiales'] || !$overtime || count($overtime) !== count($rows)) {
                $this->permission($user, 'w');
            }
            if ($invoiceOnly && $payload['materiales']) {
                throw new Exception('En Calidad o Liberada solo se permite capturar la factura de proveedor.', 409);
            }
            if ($starting && (!$payload['actividades'] || $payload['materiales'])) {
                throw new Exception('Registra el inicio de una actividad de proveedor para iniciar la OT.', 409);
            }
            if (!$this->costService->isHistorical($order) && $payload['materiales']) {
                $this->invalid(['materiales' => 'El consumo real se registra mediante vales de almacén.']);
            }
            $activities = array_column($this->activities($idorden), null, 'idactividad');
            $materials = array_column($this->materials($idorden), null, 'idmaterial');
            $measured = $this->tramos()->measuredActivities($idorden);
            $uid = (int)$user['id'];
            foreach ($rows as $index => $activity) {
                if (!is_array($activity)) {
                    $this->invalid(['actividades' => 'Cada actividad debe ser un objeto.']);
                }
                $id = (int)($activity['idactividad'] ?? 0);
                if (!isset($activities[$id]) || !$this->executable($activities[$id])) {
                    $this->invalid(['idactividad' => 'La actividad no pertenece al alcance autorizado de la OT.']);
                }
                $external = ($activities[$id]['tipo_ejecutor'] ?? 'tecnico') === 'proveedor';
                if (isset($overtime[$index]) && !isset($activity['captura_manual']) && !isset($activity['motivo_captura'])) {
                    $this->invalid(['captura_manual' => 'Usa la captura manual para registrar horas extra.']);
                }
                foreach (['captura_manual', 'iniciar_proveedor'] as $action) {
                    if (array_key_exists($action, $activity) && $activity[$action] !== true) {
                        $this->invalid([$action => 'Debe ser verdadero.']);
                    }
                }
                if (array_key_exists('captura_manual', $activity) || array_key_exists('motivo_captura', $activity)) {
                    if ($invoiceOnly && !isset($overtime[$index])) {
                        throw new Exception('La captura manual requiere una OT autorizada o en proceso.', 409);
                    }
                    $this->captureManual($order, $activities[$id], $activity, $user);
                    if ($starting) {
                        $order['estatus'] = Srv_estatusEnum::EN_PROCESO->value;
                    }
                    $starting = false;
                    $activities[$id] = $this->alcanceModel->getActivity($idorden, $id);
                    continue;
                }
                if (!empty($activity['iniciar_proveedor'])) {
                    if ($invoiceOnly || !$external || !empty($activities[$id]['fecha_inicio'])) {
                        throw new Exception('La actividad de proveedor no puede iniciarse en su estado actual.', 409);
                    }
                    $activity = ['idactividad' => $id, 'fecha_inicio' => ($this->reloj ??= new Srv_relojService())->now()];
                } elseif (!$invoiceOnly && !in_array($id, $measured, true)) {
                    foreach (['fecha_inicio', 'fecha_fin', 'horas_reales'] as $key) {
                        $old = $activities[$id][$key] ?? null;
                        $same = $key === 'horas_reales' && isset($activity[$key], $old)
                            ? (float)$activity[$key] === (float)$old : ($activity[$key] ?? null) === $old;
                        if (array_key_exists($key, $activity) && !$same) {
                            $this->invalid(['motivo_captura' => $external ? 'Usa Capturar tiempos con inicio y fin.'
                                : 'Usa Capturar tiempos con inicio, fin y motivo.']);
                        }
                    }
                }
                if ($starting && (!$external || empty($activity['fecha_inicio']))) {
                    throw new Exception('Registra el inicio de una actividad de proveedor para iniciar la OT.', 409);
                }
                if ($invoiceOnly && (!$external || !isset($activity['costo_real'])
                    || array_diff(array_keys($activity), ['idactividad', 'costo_real']))) {
                    throw new Exception('En Calidad o Liberada solo se permite capturar la factura de proveedor.', 409);
                }
                if ($external && (isset($activity['horas_reales']) || isset($activity['tecnicoid']) || isset($activity['tarifa_hora']))) {
                    $this->invalid(['horas_reales' => 'El proveedor no registra horas hombre.']);
                }
                $values = $this->fields($activity, 'fecha_inicio fecha_fin horas_reales costo_real observaciones');
                if ($external) {
                    unset($values['horas_reales']);
                }
                foreach (['horas_reales', 'costo_real'] as $key) {
                    if (isset($values[$key])) {
                        $this->nonnegative($values[$key], $key);
                    }
                }
                if (in_array($id, $measured, true)) {
                    $values = $this->withoutMeasured($values, $activities[$id]);
                    if (isset($activities[$id]['tarifa_hora'])) {
                        unset($values['costo_real']);
                    }
                }
                $merged = array_replace($activities[$id], $values);
                if (isset($merged['tarifa_hora']) && !in_array($id, $measured, true)) {
                    $values['costo_real'] = isset($merged['horas_reales'])
                        ? Srv_tarifasService::calculateActivityCost(
                            number_format((float)$merged['horas_reales'], 2, '.', ''), (string)$merged['tarifa_hora'])
                        : null;
                }
                if (!$invoiceOnly) {
                    if (empty($merged['fecha_inicio'])) {
                        $this->invalid(['fecha_inicio' => 'Se requiere una fecha de inicio registrada o incluida en la solicitud.']);
                    }
                    foreach (['fecha_inicio', 'fecha_fin'] as $key) {
                        if (isset($merged[$key])) {
                            $this->dateValue($merged[$key], 'Y-m-d H:i:s', $key);
                        }
                    }
                    if (!empty($merged['fecha_fin']) && $merged['fecha_fin'] < $merged['fecha_inicio']) {
                        $this->invalid(['fecha_inicio' => 'Se requiere inicio y el fin no puede ser anterior.']);
                    }
                }
                if ($order['estatus'] === Srv_estatusEnum::AUTORIZADA->value) {
                    ($this->flujo ??= new Srv_flujoService($this->ordenModel, $this->alcanceModel, $this->inspeccionModel,
                        $this->evidenciaModel, $this->policy, $this->costService, $this->camposService,
                        $this->agendaModel, $this->tramoModel, tarifas: $this->tarifas))->startActivity($order, $id, $user);
                    $order['estatus'] = Srv_estatusEnum::EN_PROCESO->value;
                    $starting = false;
                }
                $this->persisted($this->alcanceModel->updateActivity($idorden, $id, $values, $uid));
                $activities[$id] = $merged;
            }
            foreach ($payload['materiales'] as $material) {
                if (!is_array($material)) {
                    $this->invalid(['materiales' => 'Cada material debe ser un objeto.']);
                }
                $id = (int)($material['idmaterial'] ?? 0);
                $existing = $materials[$id] ?? null;
                if (!$existing || ($existing['idactividad'] !== null &&
                    (!isset($activities[$existing['idactividad']]) || !$this->executable($activities[$existing['idactividad']])))) {
                    $this->invalid(['idmaterial' => 'El material no pertenece al alcance autorizado de la OT.']);
                }
                foreach (['cantidad_consumida', 'costo_unitario_real'] as $key) {
                    $this->nonnegative($material[$key] ?? null, $key);
                }
                $this->persisted($this->alcanceModel->updateMaterial($idorden, $id,
                    $this->fields($material, 'cantidad_consumida costo_unitario_real'), $uid));
            }
            $this->audit($idorden, $uid, AuditAction::UPDATED, $invoiceOnly ? 'Registro de importe de factura de proveedor.' : 'Registro de ejecución.');
            return ['costos' => $this->visibleCosts($this->costs($order), $this->policy->can($user, 'r'))];
        }, true);
    }

    /** D87: el servicio de ejecución ya bloqueó la OT. */
    private function captureManual(array $order, array $activity, array $payload, array $user): void
    {
        $id = (int)$activity['idactividad'];
        $orderId = (int)$order['idorden'];
        $uid = (int)$user['id'];
        $start = $payload['fecha_inicio'] ?? null;
        $end = $payload['fecha_fin'] ?? null;
        $reason = $payload['motivo_captura'] ?? '';
        $external = ($activity['tipo_ejecutor'] ?? 'tecnico') === 'proveedor';
        $options = array_intersect_key($payload, ['es_extra' => true, 'extra_desde' => true]);
        if ($options) {
            if ($external) {
                $this->invalid(['es_extra' => 'Solo un tramo de trabajo de técnico puede ser extra.']);
            }
            Srv_tiemposService::checkCoordinator($this->policy, $user, $order, (int)$activity['tecnicoid']);
        }
        $this->dateValue($start, 'Y-m-d H:i:s', 'fecha_inicio');
        $this->dateValue($end, 'Y-m-d H:i:s', 'fecha_fin');
        $now = ($this->reloj ??= new Srv_relojService())->now();
        if ($start >= $end || $end > $now) {
            $this->invalid(['fecha_fin' => 'El fin debe ser posterior al inicio y no posterior a ahora.']);
        }
        if (!is_string($reason) || mb_strlen($reason) > 400 || (!$external && trim($reason) === '')) {
            $this->invalid(['motivo_captura' => $external ? 'El motivo debe ser texto de máximo 400 caracteres.'
                : 'Indica el motivo de la captura (máximo 400 caracteres).']);
        }
        $reason = trim($reason);
        $history = $this->pages(fn(int $offset): array => $this->ordenModel->getHistory($orderId, 500, $offset));
        $authorized = null;
        $cycle = 1;
        $rejected = null;
        foreach ($history as $entry) {
            if ($entry['accion'] === Srv_accionEnum::AUTORIZAR->value) $authorized = $entry['created_at'];
            if ($entry['accion'] === Srv_accionEnum::RECHAZAR_CALIDAD->value) {
                ++$cycle;
                $rejected = $entry['created_at'];
            }
        }
        $local = static fn(string $date): string => (new DateTimeImmutable($date, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('America/Mexico_City'))->format('Y-m-d H:i:s');
        if ($activity['origen'] === 'adicional' && !empty($activity['fecha_resolucion'])
            && $start < $local($activity['fecha_resolucion'])) {
            $this->invalid(['fecha_inicio' => 'El inicio no puede ser anterior a la autorización del adicional.']);
        }
        if ($authorized === null || $start < $local($authorized) || ($rejected !== null && $start < $local($rejected))) {
            $this->invalid(['fecha_inicio' => 'El inicio no puede ser anterior a la autorización o al reproceso vigente.']);
        }
        if ($external && (isset($payload['horas_reales']) || isset($payload['tecnicoid']) || isset($payload['tarifa_hora']))) {
            $this->invalid(['horas_reales' => 'El proveedor no registra horas hombre.']);
        }
        $totals = $external ? ['tramos' => 0, 'abiertos' => 0] : $this->tramos()->totals($id);
        $current = $external ? 0 : (int)$this->tramos()->totals($id, $cycle)['tramos'];
        $previousCycle = $cycle > 1 && ($current < (int)$totals['tramos']
            || ($rejected !== null && !empty($activity['fecha_fin']) && $activity['fecha_fin'] <= $local($rejected)));
        $append = $options && $current > 0;
        if ((int)$totals['abiertos'] > 0 || (!$append && !empty($activity['fecha_fin']) && (!$previousCycle || $current > 0))) {
            throw new Exception('La actividad tiene un tramo abierto o ya está terminada.', 409);
        }
        if ($order['estatus'] === Srv_estatusEnum::AUTORIZADA->value) {
            ($this->flujo ??= new Srv_flujoService($this->ordenModel, $this->alcanceModel, $this->inspeccionModel,
                $this->evidenciaModel, $this->policy, $this->costService, $this->camposService,
                $this->agendaModel, $this->tramoModel, tarifas: $this->tarifas))->startActivity($order, $id, $user, true);
            $activity = $this->alcanceModel->getActivity($orderId, $id);
        }
        $author = $this->ordenModel->captureAuthor($uid);
        $reasonNote = $reason === '' ? '' : ". Motivo: {$reason}";
        $note = "Capturado manualmente por {$author}" . $reasonNote;
        if (!empty($activity['observaciones'])) $note .= "\n" . $activity['observaciones'];
        if ($external) {
            $this->persisted($this->alcanceModel->updateActivity($orderId, $id,
                ['fecha_inicio' => $start, 'fecha_fin' => $end, 'observaciones' => $note], $uid));
        } else {
            $tech = (int)($activity['tecnicoid'] ?? 0);
            if (!$tech) throw new Exception('Asigna un técnico antes de capturar tiempos.', 409);
            // La tarifa vigente serializa capturas del mismo técnico, incluso si ya tiene tarifa congelada.
            try {
                $rate = ($this->tarifas ??= new Srv_tarifasService())->lockActiveRate($tech);
            } catch (Exception $e) {
                if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                    throw new Exception('Otro registro de tiempo está en curso. Vuelve a intentar.', 409, $e);
                }
                if ($e->getCode() !== 422) throw $e;
                throw new Exception('El técnico no tiene tarifa vigente; solicita al coordinador que la registre en Tarifas', 409, $e);
            }
            if (!isset($activity['tarifa_hora'])) {
                $this->persisted($this->alcanceModel->updateActivity($orderId, $id, $rate + ['tarifa_asignada_at' => $now], $uid));
            }
            try {
                (new Srv_tiemposService($this->tramos(), $this->alcanceModel, $this->tarifas))->captureClosed(
                    $orderId, $id, $cycle, $tech, $start, $end, $reason, $now, $uid, $options);
            } catch (PDOException $e) {
                if (!in_array((int)($e->errorInfo[1] ?? 0), [1205, 1213], true)) throw $e;
                throw new Exception('Otro registro de tiempo está en curso. Vuelve a intentar.', 409, $e);
            }
            $this->persisted($this->alcanceModel->updateActivity($orderId, $id, ['observaciones' => $note], $uid));
        }
        $this->audit($orderId, $uid, AuditAction::UPDATED,
            "Actividad {$id}: captura manual por {$author} ({$uid}). Inicio: {$start}. Fin: {$end}" . $reasonNote . '.');
    }

    private function visibleCosts(array $costs, bool $canRead): array
    {
        return $canRead ? $costs : array_map(
            static fn(array $row): array => array_fill_keys(array_keys($row), null), $costs
        );
    }

    private function summaries(array $filters, array $user): array
    {
        $filters = $this->fields($filters, 'estatus tipo_servicio vin folio fecha_desde fecha_hasta');
        $filters = array_replace($filters, $this->policy->scopeFilters($user));
        $rows = $this->pages(fn(int $offset): array =>
            $this->ordenModel->list($filters + ['limit' => 500, 'offset' => $offset]));
        return array_map(fn(array $row): array => $this->summary($row), $rows);
    }

    private function summary(array $row): array
    {
        $data = $this->fields($row, 'idorden folio vin vin_modelo tipo_servicio estatus responsable fecha_compromiso total_estimado total_real created_at');
        $data['idorden'] = (int)$row['idorden'];
        $data['tipo_servicio_label'] = $row['tipo_servicio_label'] ?? $row['tipo_servicio'];
        $data['responsable'] = $row['responsable'] ?? null;
        $data['estatus_label'] = Srv_estatusEnum::from($row['estatus'])->label();
        $data['total_estimado'] = (float)$row['total_estimado'];
        $data['total_real'] = $row['total_real'] === null ? null : (float)$row['total_real'];
        return $data;
    }

    private function detail(array $order, array $user): array
    {
        $id = (int)$order['idorden'];
        $header = $this->ordenModel->list(['idorden' => $id, 'limit' => 1])[0] ?? $order;
        $data = $this->summary($header) + $this->fields($header,
            'plantaid usuarioid solicitante responsableid ubicacion kilometraje descripcion_solicitud');
        foreach (['plantaid', 'usuarioid', 'responsableid', 'kilometraje'] as $key) {
            $data[$key] = isset($data[$key]) ? (int)$data[$key] : null;
        }
        try {
            $vehicle = $this->vinService->lookup($order['vin']);
            $data['vehiculo'] = $vehicle === null ? null : $this->fields($vehicle, 'marca modelo anio color');
        } catch (PDOException $e) {
            $this->logMessage($e, LogLevel::CRITICAL, ['accion' => 'consulta_vehiculo']);
            $data['vehiculo'] = null;
        }
        $config = $this->camposService->configOf($order);
        $data['config_servicio'] = $config;
        $data['acciones_permitidas'] = $this->policy->allowedActions($user, $order);
        $canReadCosts = $this->policy->can($user, 'r');
        $canReadRates = $canReadCosts && defined('SRV_TARIFAS') && $this->policy->can($user, 'r', SRV_TARIFAS);
        $activities = $this->activities($id);
        $materials = $this->materials($id);
        $historical = $this->costService->isHistorical($order);
        $data['materiales_historicos'] = (int)$historical;
        if (!$historical) {
            $data['consumo_cero_por'] = isset($order['consumo_cero_por']) ? (int)$order['consumo_cero_por'] : null;
            $data['consumo_cero_fecha'] = $order['consumo_cero_fecha'] ?? null;
        }
        // Los totales se calculan con los registros originales antes de proteger importes individuales.
        $costs = $this->costService->calculate($activities, $materials, $this->inventoryConsumption($order));
        if (!$canReadCosts) {
            $data['total_estimado'] = $data['total_real'] = null;
        }
        $data['actividades'] = [];
        $data['materiales_generales'] = [];
        $grouped = [];
        foreach ($materials as $material) {
            $item = $this->fields($material, 'idmaterial descripcion unidad cantidad_estimada cantidad_consumida costo_unitario_estimado costo_unitario_real');
            $item = $this->numbers($item, ['idmaterial'], ['cantidad_estimada', 'cantidad_consumida', 'costo_unitario_estimado', 'costo_unitario_real']);
            if (!$historical) {
                $item['idinsumo'] = isset($material['idinsumo']) ? (int)$material['idinsumo'] : null;
                $item['cantidad_consumida'] = $item['costo_unitario_real'] = null;
                if ($canReadCosts && $order['estatus'] === 'inspeccionada' && $item['idinsumo'] !== null) {
                    $estimate = $this->alcanceModel->inventoryEstimate($item['idinsumo'], (int)$order['plantaid']);
                    if ($estimate) {
                        $plant = $this->costService->plantEstimate($estimate);
                        $item['costo_en_planta'] = $plant['costo_en_planta'];
                        $item['costo_unitario_planta'] = $plant['costo_unitario_estimado'];
                    }
                }
            }
            if (!$canReadCosts) {
                $item['costo_unitario_estimado'] = $item['costo_unitario_real'] = null;
            }
            if ($material['idactividad'] === null) {
                $data['materiales_generales'][] = $item;
            } else {
                $grouped[(int)$material['idactividad']][] = $item;
            }
        }
        $values = [];
        foreach ($this->pages(fn(int $offset): array => $this->alcanceModel->getFieldValues($id, 500, $offset)) as $value) {
            $values[(int)$value['idactividad']][] = $this->numbers(
                $this->fields($value, 'clave etiqueta tipo_dato valor idopcion'), ['idopcion']);
        }
        $pendingProviderIds = [];
        foreach ($activities as $activity) {
            if (($activity['tipo_ejecutor'] ?? 'tecnico') === 'proveedor' && isset($activity['idproveedor_mrp'])
                && !$this->providerFrozen($activity)) {
                $pendingProviderIds[] = (string)$activity['idproveedor_mrp'];
            }
        }
        $providers = $pendingProviderIds === [] ? [] : array_column(
            ($this->proveedorModel ??= new Srv_proveedorMrpModel())->identities($pendingProviderIds, (int)$order['plantaid']), null, 'id');
        foreach ($activities as $activity) {
            $item = $this->fields($activity, 'idactividad origen descripcion horas_estimadas costo_estimado tecnicoid tecnico fecha_inicio fecha_fin horas_reales costo_real observaciones estatus_autorizacion tipo_ejecutor idproveedor_mrp proveedor_razon_social proveedor_rfc');
            $item = $this->numbers($item, ['idactividad', 'tecnicoid'], ['horas_estimadas', 'costo_estimado', 'horas_reales', 'costo_real']);
            $item['tipo_ejecutor'] ??= 'tecnico';
            if (!$canReadCosts || ($item['tipo_ejecutor'] === 'tecnico' && isset($activity['tarifa_hora']) && !$canReadRates)) {
                $item['costo_estimado'] = $item['costo_real'] = null;
            }
            if ($item['tipo_ejecutor'] === 'tecnico' && $canReadRates) {
                $item['tarifa_hora'] = isset($activity['tarifa_hora']) ? (string)$activity['tarifa_hora'] : null;
                $item['idhistorial_tarifa'] = isset($activity['idhistorial_tarifa']) ? (int)$activity['idhistorial_tarifa'] : null;
                $item['tarifa_asignada_at'] = $activity['tarifa_asignada_at'] ?? null;
            }
            $item['idproveedor_mrp'] = isset($item['idproveedor_mrp']) ? (string)$item['idproveedor_mrp'] : null;
            $item['proveedor_elegible'] = null;
            if ($item['tipo_ejecutor'] === 'proveedor' && !$this->providerFrozen($activity)) {
                $provider = $providers[$item['idproveedor_mrp']] ?? [];
                $item['proveedor_razon_social'] = $provider['razon_social'] ?? null;
                $item['proveedor_rfc'] = $provider['rfc'] ?? null;
                $item['proveedor_elegible'] = (int)($provider['elegible'] ?? 0) === 1;
            }
            $item['campos'] = $values[(int)$activity['idactividad']] ?? [];
            $item['materiales'] = $grouped[(int)$activity['idactividad']] ?? [];
            $item['propio'] = (int)$item['tecnicoid'] === (int)$user['id'];
            $data['actividades'][] = $item;
        }
        $approved = [];
        $data['actividades'] = $this->withWorkshop($id, $data['actividades'], $approved, (int)$user['id']);
        $data['horas_extra_pendientes'] = [];
        $canDecide = defined('SRV_AGENDA') && $this->policy->can($user, 'u', SRV_AGENDA)
            && (int)($user['plantaid'] ?? 0) > 0 && (int)$user['plantaid'] === (int)$order['plantaid']
            && !in_array($order['estatus'], [Srv_estatusEnum::FINALIZADA->value, Srv_estatusEnum::CANCELADA->value], true);
        foreach ($data['actividades'] as $item) {
            $pending = array_filter($item['tramos'] ?? [], static fn(array $t): bool => $t['es_extra'] && $t['estatus_extra'] === 'pendiente');
            if (!$pending) {
                continue;
            }
            $allowed = $canDecide && !$item['propio'];
            foreach ($pending as $segment) {
                $allowed = $allowed && $segment['fin'] !== null && !$segment['propio'];
            }
            $data['horas_extra_pendientes'][] = ['idactividad' => $item['idactividad'], 'actividad' => $item['descripcion'],
                'horas' => round(array_sum(array_column($pending, 'horas')), 2), 'tramos' => count($pending), 'puede_dictaminar' => $allowed];
        }
        // Las respuestas anteriores no guardaron etiqueta: se resuelve con el checklist de la OT
        // (los 9 puntos fijos en las OT de versión 1).
        $labels = [
            'inicial' => array_column($config['checklist_inicial']
                ?? Srv_checklistEnum::items(Srv_checklistEnum::INSPECCION_INICIAL->value), 'descripcion', 'clave'),
            'calidad' => array_column($config['checklist'] ?? [], 'descripcion', 'clave'),
        ];
        $data['inspecciones'] = array_map(function (array $i) use ($labels): array {
            $item = $this->fields($i, 'idinspeccion tipo intento resultado respuestas observaciones usuario created_at');
            $item['respuestas'] = array_map(static fn(array $r): array =>
                $r + ['etiqueta' => $labels[$i['tipo']][$r['clave']] ?? $r['clave']],
                json_decode($item['respuestas'], true, 512, JSON_THROW_ON_ERROR));
            return $this->numbers($item, ['idinspeccion', 'intento']);
        }, $this->pages(fn(int $offset): array => $this->inspeccionModel->list($id, 500, $offset)));
        $data['evidencias'] = array_map(function (array $e): array {
            $item = $this->fields($e, 'idevidencia etapa tipo_archivo idinspeccion reactivo_clave nombre_original mime tamano created_at idactividad tipo_documento');
            $item['url'] = 'api/v1/service-orders/evidences/' . (int)$e['idevidencia'] . '/file';
            return $this->numbers($item, ['idevidencia', 'idinspeccion', 'tamano', 'idactividad']);
        }, $this->pages(fn(int $offset): array => $this->evidenciaModel->list($id, ['limit' => 500, 'offset' => $offset])));
        $data['historial'] = array_map(fn(array $h): array => $this->fields($h,
            'accion estatus_anterior estatus_nuevo comentario usuario created_at'),
            $this->pages(fn(int $offset): array => $this->ordenModel->getHistory($id, 500, $offset)));
        $lastRejection = null;
        $cycle = 1;
        foreach ($data['historial'] as $entry) {
            if ($entry['accion'] === Srv_accionEnum::RECHAZAR_CALIDAD->value) {
                $lastRejection = $entry['created_at'];
                ++$cycle;
            }
        }
        $rejectionLocal = $lastRejection === null ? null : (new DateTimeImmutable($lastRejection, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('America/Mexico_City'))->format('Y-m-d H:i:s');
        foreach ($data['actividades'] as &$item) {
            $segments = $item['tramos'] ?? [];
            $currentSegments = array_filter($segments, fn(array $segment): bool => (int)$segment['ciclo'] === $cycle);
            $item['captura_tiempos_pendiente'] = empty($item['fecha_fin']) || ($cycle > 1 && !$currentSegments
                && ($segments || ($rejectionLocal !== null && $item['fecha_fin'] <= $rejectionLocal)));
        }
        unset($item);
        $data['costos'] = $this->visibleCosts($costs, $canReadCosts);
        if ($approved || $data['horas_extra_pendientes']) {
            $data['costos']['real'] += Srv_tiemposService::overtimeSummary($approved, $canReadRates);
        }
        return $data;
    }

    /**
     * Agrega programación y tramos a cada actividad. Son informativos: si no se pueden leer, la OT
     * se devuelve sin esa sección.
     */
    private function withWorkshop(int $id, array $activities, array &$approved, int $userId): array
    {
        $sections = [
            'programacion' => function () use ($id): array {
                $rows = array_column(($this->agendaModel ??= new Srv_agendaModel())->activeByOrder($id), null, 'idactividad');
                return array_map(fn(array $row): array => ['terminada' => (bool)$row['terminada']] + $this->numbers(
                    $this->fields($row, 'idprogramacion ciclo tecnicoid tecnico idlugar lugar inicio fin'),
                    ['idprogramacion', 'ciclo', 'tecnicoid', 'idlugar']), $rows);
            },
            'tramos' => function () use ($id, $activities, &$approved, $userId): array {
                $grouped = [];
                $rates = array_column($activities, 'tarifa_hora', 'idactividad');
                foreach ($this->tramos()->byOrder($id) as $row) {
                    $seconds = $row['fin'] === null ? null : Srv_tiemposService::seconds($row['inicio_vigente'], $row['fin_vigente']);
                    $extra = $row['tipo'] === 'trabajo' && !empty($row['es_extra_vigente']);
                    if ($extra && $seconds !== null && $row['estatus_extra'] === 'aprobada' && isset($row['factor_extra'])) {
                        $approved[] = ['idactividad' => $row['idactividad'], 'tarifa_hora' => $rates[$row['idactividad']] ?? null,
                            'segundos' => $seconds, 'factor_extra' => $row['factor_extra']];
                    }
                    $grouped[(int)$row['idactividad']][] = $this->numbers($this->fields($row,
                        'idtramo ciclo tipo motivo motivo_detalle tecnicoid tecnico revision observaciones'), ['idtramo', 'ciclo', 'tecnicoid'])
                        + ['inicio' => $row['inicio_vigente'], 'fin' => $row['fin_vigente'],
                            'propio' => (int)$row['tecnicoid'] === $userId,
                            'inicio_original' => $row['inicio'], 'fin_original' => $row['fin'],
                            'es_extra' => $extra, 'estatus_extra' => $extra ? ($row['estatus_extra'] ?? null) : null,
                            'origen_extra' => $extra ? ($row['origen_extra'] ?? null) : null,
                            'horas' => $seconds === null ? null : round($seconds / 3600, 2)];
                }
                return $grouped;
            },
        ];
        foreach ($sections as $key => $read) {
            try {
                $rows = $read();
            } catch (Throwable $e) {
                $this->logMessage($e, LogLevel::CRITICAL, ['accion' => 'detalle_' . $key, 'idorden' => $id]);
                continue;
            }
            foreach ($activities as $i => $activity) {
                $empty = $key === 'tramos' ? [] : null;
                $activities[$i][$key] = ($activity['tipo_ejecutor'] ?? 'tecnico') === 'proveedor'
                    ? $empty : ($rows[$activity['idactividad']] ?? $empty);
            }
        }
        return $activities;
    }

    /** Los tiempos medidos solo cambian al corregir un tramo. Reenviar el mismo valor no es un cambio. */
    private function withoutMeasured(array $values, array $activity): array
    {
        foreach (['fecha_inicio', 'fecha_fin', 'horas_reales'] as $key) {
            $same = $key === 'horas_reales' && isset($values[$key], $activity[$key])
                ? (float)$values[$key] === (float)$activity[$key] : ($values[$key] ?? null) === ($activity[$key] ?? null);
            if (array_key_exists($key, $values) && !$same) {
                $this->invalid([$key => 'Esta actividad se mide con tramos de tiempo. Para cambiarla, corrige el tramo en la agenda del taller.']);
            }
            unset($values[$key]);
        }
        return $values;
    }

    private function tramos(): Srv_tramoModel
    {
        return $this->tramoModel ??= new Srv_tramoModel();
    }

    private function order(int $id, array $user, bool $lock = false, bool $overtime = false): array
    {
        $order = $lock ? $this->ordenModel->getForUpdate($id) : $this->ordenModel->get($id);
        if ($order && $overtime) {
            Srv_tiemposService::checkCoordinatorAccess($this->policy, $user, $order);
            return $order;
        }
        if (!$order || !$this->policy->canView($user, $order)) {
            throw new Exception('Orden no encontrada.', 404);
        }
        return $order;
    }

    private function editable(int $id, array $user, array $statuses): array
    {
        $order = $this->order($id, $user, true);
        $this->permission($user, 'w');
        if (!in_array(Srv_estatusEnum::from($order['estatus']), $statuses, true)) {
            throw new Exception('La acción no está permitida en el estatus actual.', 409);
        }
        return $order;
    }

    private function permission(array $user, string $permission): void
    {
        if (!$this->policy->can($user, $permission)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    private function validateHeader(array $payload, array $user, bool $create = false): void
    {
        if ($create && (!is_string($payload['vin'] ?? null) || strlen($payload['vin']) !== 17)) {
            $this->invalid(['vin' => 'Debe tener 17 caracteres.']);
        }
        if (($create || array_key_exists('descripcion_solicitud', $payload)) &&
            (!is_string($payload['descripcion_solicitud'] ?? null) || trim($payload['descripcion_solicitud']) === '')) {
            $this->invalid(['descripcion_solicitud' => 'La descripción es obligatoria.']);
        }
        if (isset($payload['kilometraje']) && (filter_var($payload['kilometraje'], FILTER_VALIDATE_INT) === false || (int)$payload['kilometraje'] < 0)) {
            $this->invalid(['kilometraje' => 'Debe ser un entero no negativo.']);
        }
        if (isset($payload['fecha_compromiso'])) {
            $this->dateValue($payload['fecha_compromiso'], 'Y-m-d', 'fecha_compromiso');
        }
        if (isset($payload['responsableid'])) {
            $users = $this->pages(fn(int $offset): array => $this->ordenModel->users((int)$user['plantaid'], 500, $offset));
            if (filter_var($payload['responsableid'], FILTER_VALIDATE_INT) === false ||
                !in_array((int)$payload['responsableid'], array_map('intval', array_column($users, 'idusuario')), true)) {
                $this->invalid(['responsableid' => 'Debe ser un usuario activo de la planta.']);
            }
        }
    }

    private function validateEstimate(mixed $row, bool $material): void
    {
        if (!is_array($row) || !is_string($row['descripcion'] ?? null) || trim($row['descripcion']) === '') {
            $this->invalid(['descripcion' => 'La descripción es obligatoria.']);
        }
        if ($material && (!is_string($row['unidad'] ?? null) || trim($row['unidad']) === '')) {
            $this->invalid(['unidad' => 'La unidad es obligatoria.']);
        }
        $provider = !$material && ($row['tipo_ejecutor'] ?? 'tecnico') === 'proveedor';
        if (!$material && array_key_exists('costo_estimado', $row)) {
            $this->invalid(['costo_estimado' => 'El importe se calcula con la tarifa o se registra al cargar la cotización.']);
        }
        foreach ($material ? ['cantidad_estimada', 'costo_unitario_estimado'] : ($provider ? [] : ['horas_estimadas']) as $key) {
            $this->nonnegative($row[$key] ?? null, $key);
        }
    }

    private function insertMaterial(array $order, ?int $activityId, mixed $material, int $uid): void
    {
        $historical = $this->costService->isHistorical($order);
        if (!$historical) {
            $material = $this->costService->inventoryMaterial($order, $material, $this->alcanceModel);
        }
        $this->validateEstimate($material, true);
        $fields = $this->fields($material, 'descripcion unidad cantidad_estimada costo_unitario_estimado');
        if (!$historical) {
            $fields['idinsumo'] = $material['idinsumo'];
        }
        $this->persisted($this->alcanceModel->insertMaterial((int)$order['idorden'],
            $fields + ['idactividad' => $activityId], $uid));
    }

    private function nonnegative(mixed $value, string $field): void
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) {
            $this->invalid([$field => 'Debe ser un número no negativo.']);
        }
    }

    private function dateValue(mixed $value, string $format, string $field): void
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!' . $format, $value) : false;
        if (!$date || $date->format($format) !== $value) {
            $this->invalid([$field => 'Fecha no válida.']);
        }
    }

    private function providerFrozen(array $activity): bool
    {
        return isset($activity['proveedor_razon_social'], $activity['proveedor_rfc']);
    }

    private function executable(array $activity): bool
    {
        return $activity['origen'] === 'original' || $activity['estatus_autorizacion'] === 'autorizada';
    }

    private function activities(int $id): array
    {
        return $this->pages(fn(int $offset): array => $this->alcanceModel->getActivities($id, 500, $offset));
    }

    private function materials(int $id): array
    {
        return $this->pages(fn(int $offset): array => $this->alcanceModel->getMaterials($id, 500, $offset));
    }

    private function inventoryConsumption(array $order): ?array
    {
        if ($this->costService->isHistorical($order)) {
            return null;
        }
        return $this->pages(fn(int $offset): array => $this->alcanceModel->getConsumption((int)$order['idorden'], 500, $offset));
    }

    private function costs(array $order): array
    {
        $id = (int)$order['idorden'];
        return $this->costService->calculate($this->activities($id), $this->materials($id), $this->inventoryConsumption($order));
    }

    private function pages(Closure $fetch): array
    {
        $rows = [];
        $offset = 0;
        do {
            $page = $fetch($offset);
            array_push($rows, ...$page);
            $offset += 500;
        } while (count($page) === 500);
        return $rows;
    }

    private function fields(array $row, string $keys): array
    {
        return array_intersect_key($row, array_flip(explode(' ', $keys)));
    }

    private function numbers(array $row, array $integers, array $decimals = []): array
    {
        foreach ($integers as $key) {
            $row[$key] = isset($row[$key]) ? (int)$row[$key] : null;
        }
        foreach ($decimals as $key) {
            $row[$key] = isset($row[$key]) ? (float)$row[$key] : null;
        }
        return $row;
    }

    private function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir la operación.');
        }
    }

    private function audit(int $id, int $uid, AuditAction $action, string $comment): void
    {
        $this->persisted($this->ordenModel->logAudit($id, $action, $comment, $uid));
    }

    private function run(Closure $operation, bool $write = false, int $code = 200): ServiceResponse
    {
        $started = false;
        try {
            if ($write) {
                $this->persisted($this->db->beginTransaction());
                $started = true;
            }
            $data = $operation();
            if ($write) {
                $this->persisted($this->db->commit());
                $started = false;
            }
            return ServiceResponse::success($data, 'Operación exitosa', $code);
        } catch (Throwable $e) {
            if ($started && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                return ServiceResponse::validation($e->getMessage());
            }
            if ($e instanceof PDOException && $e->errorInfo !== null && Srv_tallerService::missingAgenda($e)) {
                $this->logMessage($e, LogLevel::CRITICAL, ['accion' => 'ordenes_servicio']);
                return ServiceResponse::error(Srv_tallerService::SIN_AGENDA, 503);
            }
            $business = !($e instanceof PDOException) && $e->getCode() >= 400 && $e->getCode() <= 409;
            $this->logMessage($e, $business ? LogLevel::WARNING : LogLevel::CRITICAL, ['accion' => 'ordenes_servicio']);
            return ServiceResponse::error($business ? $e->getMessage() : 'No se pudo completar la operación.',
                $business ? (int)$e->getCode() : 500);
        }
    }
}
