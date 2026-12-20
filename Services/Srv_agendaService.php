<?php

/**
 * Programación de actividades del taller. Programar no cambia el estatus de la OT: asigna al
 * técnico y reserva su horario. Los payload llegan validados por Requests/Srv_agenda.
 */
class Srv_agendaService extends Srv_tallerService
{
    private Srv_agendaModel $agendaModel;
    private Srv_ordenModel $ordenModel;
    private Srv_alcanceModel $alcanceModel;
    private Srv_lugarModel $lugarModel;
    private Srv_tramoModel $tramoModel;

    public function __construct(
        ?Srv_agendaModel $agendaModel = null,
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_alcanceModel $alcanceModel = null,
        ?Srv_lugarModel $lugarModel = null,
        ?Srv_tramoModel $tramoModel = null,
        ?Srv_permisosService $policy = null,
        ?Srv_relojService $reloj = null,
        private ?Srv_tarifasService $tarifas = null
    ) {
        $this->agendaModel = $agendaModel ?? new Srv_agendaModel();
        $this->db = $this->agendaModel->getConexion();
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->alcanceModel = $alcanceModel ?? new Srv_alcanceModel();
        $this->lugarModel = $lugarModel ?? new Srv_lugarModel();
        $this->tramoModel = $tramoModel ?? new Srv_tramoModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->reloj = $reloj ?? new Srv_relojService();
    }

    /** Programación vigente del periodo; hasta es inclusivo. */
    public function index(array $filters, array $user): ServiceResponse
    {
        return $this->run(function () use ($filters, $user): array {
            $this->permission($user, 'r', SRV_AGENDA);
            $to = (new DateTimeImmutable($filters['hasta']))->modify('+1 day')->format('Y-m-d 00:00:00');
            // El alcance va al final: un filtro del cliente nunca lo sustituye.
            $rows = $this->agendaModel->events($filters['desde'] . ' 00:00:00', $to, array_merge(
                array_intersect_key($filters, ['tecnicoid' => 1, 'idlugar' => 1]), $this->policy->scopeFilters($user)
            ));
            return $this->page($rows, 'eventos', $this->event(...));
        });
    }

    public function pending(array $user): ServiceResponse
    {
        return $this->run(function () use ($user): array {
            $this->permission($user, 'r', SRV_AGENDA);
            $rows = $this->agendaModel->unscheduled(
                array_map(static fn(Srv_estatusEnum $s): string => $s->value, self::PROGRAMABLES),
                $this->policy->scopeFilters($user)
            );
            return $this->page($rows, 'actividades', static fn(array $row): array => [
                'idactividad' => (int)$row['idactividad'], 'actividad' => $row['actividad'], 'origen' => $row['origen'],
                'idorden' => (int)$row['idorden'], 'folio' => $row['folio'], 'vin' => $row['vin'],
                'estatus' => $row['estatus'], 'plantaid' => (int)$row['plantaid'],
                'horas_estimadas' => (float)$row['horas_estimadas'], 'fecha_compromiso' => $row['fecha_compromiso'],
                'tecnicoid' => $row['tecnicoid'] === null ? null : (int)$row['tecnicoid'], 'tecnico' => $row['tecnico'],
                'ciclo' => (int)$row['ciclo'], 'reproceso' => (bool)$row['reproceso'],
            ]);
        });
    }

    public function catalogs(array $filters, array $user): ServiceResponse
    {
        return $this->run(function () use ($filters, $user): array {
            $this->permission($user, 'r', SRV_AGENDA);
            $plantId = $this->plant($user, $filters['plantaid'] ?? null);
            return [
                'plantaid' => $plantId,
                'tecnicos' => array_map(static fn(array $row): array =>
                    ['idusuario' => (int)$row['idusuario'], 'nombre' => $row['nombre']],
                    $this->agendaModel->technicians($plantId, SRV_BANDEJA)),
                'lugares' => array_map(static fn(array $row): array =>
                    ['idlugar' => (int)$row['idlugar'], 'nombre' => $row['nombre']],
                    $this->lugarModel->byPlant($plantId, true)),
            ];
        });
    }

    public function history(int $activityId, array $user): ServiceResponse
    {
        return $this->run(function () use ($activityId, $user): array {
            $this->permission($user, 'r', SRV_AGENDA);
            $this->orderOf($activityId, $user);
            return array_map(fn(array $row): array => $this->event($row) + [
                'vigente' => (int)$row['estado'] === 2,
                'motivo' => $row['motivo'], 'motivo_empalme' => $row['motivo_empalme'], 'motivo_baja' => $row['motivo_baja'],
                'creado_por' => $row['creado_por'], 'fecha' => $row['created_at'],
                'baja_por' => $row['baja_por'], 'fecha_baja' => $row['updated_at'],
            ], $this->agendaModel->history($activityId));
        });
    }

    public function store(array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($payload, $user): ServiceResponse|array {
            $this->permission($user, 'w', SRV_AGENDA);
            $activityId = (int)$payload['idactividad'];
            $order = $this->orderOf($activityId, $user);
            return $this->withPlant($this->agendaModel, (int)$order['plantaid'], function () use ($payload, $user, $order, $activityId) {
                $order = $this->lockOrder((int)$order['idorden'], $user);
                $activity = $this->activity($order, $activityId);
                $cycle = $this->agendaModel->cycle((int)$order['idorden']);
                $current = $this->agendaModel->activeByActivity($activityId) ?: null;
                if ($current && (int)$current['ciclo'] === $cycle) {
                    throw new Exception('La actividad ya está programada. Reprográmala para cambiarla.', 409);
                }
                if ($activity['fecha_fin'] !== null && $cycle === 1) {
                    throw new Exception('La actividad ya está terminada.', 409);
                }
                // Reproceso: la programación del ciclo anterior pasa al historial.
                return $this->save($order, $activity, $payload, $current, $cycle, 'Reproceso por rechazo de calidad.', $user);
            });
        }, 201);
    }

    public function update(int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $payload, $user): ServiceResponse|array {
            $this->permission($user, 'u', SRV_AGENDA);
            return $this->withCurrent($id, $user, fn(array $order, array $activity, array $current) =>
                $this->save($order, $activity, $payload, $current, (int)$current['ciclo'], $payload['motivo'], $user));
        });
    }

    public function remove(int $id, string $reason, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $reason, $user): array {
            $this->permission($user, 'd', SRV_AGENDA);
            return $this->withCurrent($id, $user, function (array $order, array $activity, array $current) use ($id, $reason, $user): array {
                $this->persisted($this->agendaModel->archive($id, $reason, $this->reloj->now(), (int)$user['id']));
                $this->audit($id, AuditAction::DELETED, 'Programación quitada. Motivo: ' . $reason, $user);
                return ['idprogramacion' => $id, 'idactividad' => (int)$activity['idactividad']];
            });
        });
    }

    /** Ejecuta con la programación vigente y su OT bloqueada. */
    private function withCurrent(int $id, array $user, Closure $operation): mixed
    {
        $row = $this->agendaModel->find($id);
        if (!$row || !$this->policy->canView($user, $row)) {
            throw new Exception('Programación no encontrada.', 404);
        }
        return $this->withPlant($this->agendaModel, (int)$row['plantaid'], function () use ($id, $row, $user, $operation): mixed {
            $order = $this->lockOrder((int)$row['idorden'], $user);
            $current = $this->agendaModel->find($id);
            if (!$current || (int)$current['estado'] !== 2) {
                throw new Exception('Esta programación ya fue reemplazada o quitada. Recarga la agenda.', 409);
            }
            $activity = $this->activity($order, (int)$current['idactividad']);
            if ((int)$current['ciclo'] !== $this->agendaModel->cycle((int)$order['idorden'])) {
                throw new Exception('Es la programación de un ciclo anterior. Programa el reproceso como actividad nueva en la agenda.', 409);
            }
            if ($current['terminada']) {
                throw new Exception('La actividad ya está terminada.', 409);
            }
            return $operation($order, $activity, $current);
        });
    }

    /** Todas las validaciones van antes de la primera escritura: el aviso de empalme no deja cambios. */
    private function save(
        array $order, array $activity, array $payload, ?array $previous, int $cycle, string $reason, array $user
    ): ServiceResponse|array {
        $plantId = (int)$order['plantaid'];
        $activityId = (int)$activity['idactividad'];
        $technicianId = (int)$payload['tecnicoid'];
        $placeId = isset($payload['idlugar']) ? (int)$payload['idlugar'] : null;
        $technicians = array_map('intval', array_column($this->agendaModel->technicians($plantId, SRV_BANDEJA), 'idusuario'));
        if (!in_array($technicianId, $technicians, true)) {
            $this->invalid(['tecnicoid' => 'El técnico no está activo en la planta de la OT.']);
        }
        $samePlace = $previous && $placeId !== null && (int)$previous['idlugar'] === $placeId;
        if ($placeId !== null && !$samePlace) {
            $place = $this->lugarModel->find($placeId);
            if (!$place || (int)$place['estado'] !== 2 || (int)$place['plantaid'] !== $plantId) {
                $this->invalid(['idlugar' => 'El lugar no está activo en la planta de la OT.']);
            }
        }
        $now = $this->reloj->now();
        $values = [];
        if ((int)($activity['tecnicoid'] ?? 0) !== $technicianId) {
            $values = ($this->tarifas ??= new Srv_tarifasService())->assignment(
                $activity, $technicianId, $order, $this->tramoModel, $now);
        }
        $conflicts = $this->agendaModel->conflicts($technicianId, $payload['inicio'], $payload['fin'], $activityId);
        $accepted = array_map('intval', $payload['empalmes_aceptados'] ?? []);
        if (array_diff(array_map('intval', array_column($conflicts, 'idprogramacion')), $accepted)) {
            return new ServiceResponse(false, ['empalmes' => array_map(fn(array $row): array => [
                'idprogramacion' => (int)$row['idprogramacion'],
                // Sin acceso a la otra OT solo se informa el horario.
                'folio' => $this->policy->canView($user, $row) ? $row['folio'] : null,
                'inicio' => $row['inicio'], 'fin' => $row['fin'],
            ], $conflicts)], 'El técnico ya tiene otra actividad en ese horario.', 409);
        }

        $userId = (int)$user['id'];
        if ($previous) {
            $this->persisted($this->agendaModel->archive((int)$previous['idprogramacion'], $reason, $now, $userId));
        }
        $id = $this->agendaModel->create([
            'idorden' => (int)$order['idorden'], 'idactividad' => $activityId, 'ciclo' => $cycle,
            'tecnicoid' => $technicianId, 'idlugar' => $placeId,
            'inicio' => $payload['inicio'], 'fin' => $payload['fin'],
            'motivo' => $previous ? $reason : null,
            'motivo_empalme' => $conflicts ? $payload['motivo_empalme'] : null,
        ], $now, $userId);
        $this->persisted($id);
        if ($values) {
            $this->persisted($this->alcanceModel->updateActivity((int)$order['idorden'], $activityId, $values, $userId));
            if (isset($values['costo_estimado'])) {
                $idorden = (int)$order['idorden'];
                $cost = new Srv_costosService();
                $rows = [];
                foreach (['getActivities', 'getMaterials'] as $method) {
                    $rows[$method] = [];
                    for ($offset = 0; ; $offset += 500) {
                        $page = $this->alcanceModel->$method($idorden, 500, $offset);
                        $rows[$method] = array_merge($rows[$method], $page);
                        if (count($page) < 500) {
                            break;
                        }
                    }
                }
                $totals = $cost->calculate($rows['getActivities'], $rows['getMaterials']);
                $this->persisted($this->ordenModel->updateTotals($idorden, $totals['estimado']['total'],
                    isset($order['total_real']) ? (float)$order['total_real'] : null, $userId));
            }
        }
        $comment = $previous
            ? "Reprogramación de la actividad {$activityId}; reemplaza a {$previous['idprogramacion']}. Motivo: {$reason}"
            : "Programación de la actividad {$activityId}.";
        if ($conflicts) {
            $comment .= ' Empalme aceptado con ' . implode(', ', array_column($conflicts, 'idprogramacion'))
                . ". Motivo: {$payload['motivo_empalme']}";
        }
        $this->audit($id, $previous ? AuditAction::UPDATED : AuditAction::CREATED, $comment, $user);

        $late = !empty($order['fecha_compromiso']) && substr($payload['fin'], 0, 10) > $order['fecha_compromiso'];
        return [
            'programacion' => $this->event($this->agendaModel->find($id)),
            'avisos' => $late ? ['La programación termina después de la fecha compromiso de la OT.'] : [],
        ];
    }

    /** Libera reservas vigentes con la OT bloqueada, conservando el historial. */
    public static function releaseOrder(Srv_agendaModel $agenda, int $orderId, string $reason, string $now, int $userId): void
    {
        foreach ($agenda->activeByOrder($orderId) as $row) {
            $id = (int)$row['idprogramacion'];
            if (!$agenda->archive($id, $reason, $now, $userId)
                || !$agenda->logAudit($id, AuditAction::DELETED, $reason, $userId)) {
                throw new RuntimeException('No se pudo liberar la programación.');
            }
        }
    }

    private function orderOf(int $activityId, array $user): array
    {
        $activity = $this->agendaModel->activity($activityId);
        $order = $activity ? $this->ordenModel->get((int)$activity['idorden']) : false;
        if (!$order || !$this->policy->canView($user, $order)) {
            throw new Exception('Actividad no encontrada.', 404);
        }
        return $order;
    }

    private function lockOrder(int $orderId, array $user): array
    {
        $order = $this->ordenModel->getForUpdate($orderId);
        if (!$order || !$this->policy->canView($user, $order)) {
            throw new Exception('Orden no encontrada.', 404);
        }
        if (!in_array(Srv_estatusEnum::tryFrom((string)$order['estatus']), self::PROGRAMABLES, true)) {
            throw new Exception('Solo se puede cambiar la agenda de una OT por autorizar, autorizada o en proceso.', 409);
        }
        return $order;
    }

    private function activity(array $order, int $activityId): array
    {
        $activity = $this->alcanceModel->getActivity((int)$order['idorden'], $activityId);
        if (!$activity) {
            throw new Exception('Actividad no encontrada.', 404);
        }
        if (($activity['tipo_ejecutor'] ?? 'tecnico') === 'proveedor') {
            throw new Exception('Las actividades de proveedor no se programan en la agenda.', 409);
        }
        if ($activity['origen'] !== 'original' && $activity['estatus_autorizacion'] !== 'autorizada') {
            throw new Exception('El trabajo adicional no está autorizado.', 409);
        }
        return $activity;
    }

    private function audit(int $id, AuditAction $action, string $comment, array $user): void
    {
        $this->persisted($this->agendaModel->logAudit($id, $action, $comment, (int)$user['id']));
    }

    /** El modelo pide una fila de más para saber si la lista quedó incompleta. */
    private function page(array $rows, string $key, Closure $map): array
    {
        return [
            $key => array_map($map, array_slice($rows, 0, Srv_agendaModel::MAX_EVENTOS)),
            'incompleto' => count($rows) > Srv_agendaModel::MAX_EVENTOS,
        ];
    }

    private function event(array $row): array
    {
        return [
            'idprogramacion' => (int)$row['idprogramacion'], 'idorden' => (int)$row['idorden'],
            'folio' => $row['folio'], 'vin' => $row['vin'], 'estatus' => $row['estatus'], 'plantaid' => (int)$row['plantaid'],
            'idactividad' => (int)$row['idactividad'], 'actividad' => $row['actividad'], 'origen' => $row['origen'],
            'ciclo' => (int)$row['ciclo'], 'terminada' => (bool)$row['terminada'],
            'tecnicoid' => (int)$row['tecnicoid'], 'tecnico' => $row['tecnico'],
            'idlugar' => $row['idlugar'] === null ? null : (int)$row['idlugar'], 'lugar' => $row['lugar'],
            'inicio' => $row['inicio'], 'fin' => $row['fin'], 'fecha_compromiso' => $row['fecha_compromiso'],
            'empalme_aceptado' => $row['motivo_empalme'] !== null,
        ];
    }
}
