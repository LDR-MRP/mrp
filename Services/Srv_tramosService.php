<?php

/**
 * Revisión de tramos de tiempo: cerrar los olvidados, darlos por buenos o corregirlos.
 * Requiere SRV_AGENDA u, y nadie interviene sus propios tramos.
 */
class Srv_tramosService extends Srv_tallerService
{
    public const MAX_HORAS = 10.0;

    private Srv_tramoModel $tramoModel;
    private Srv_agendaModel $agendaModel;
    private Srv_ordenModel $ordenModel;
    private Srv_tiemposService $tiempos;

    public function __construct(
        ?Srv_tramoModel $tramoModel = null,
        ?Srv_agendaModel $agendaModel = null,
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_permisosService $policy = null,
        ?Srv_relojService $reloj = null,
        ?Srv_tiemposService $tiempos = null
    ) {
        $this->tramoModel = $tramoModel ?? new Srv_tramoModel();
        $this->db = $this->tramoModel->getConexion();
        $this->agendaModel = $agendaModel ?? new Srv_agendaModel();
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->reloj = $reloj ?? new Srv_relojService();
        $this->tiempos = $tiempos ?? new Srv_tiemposService($this->tramoModel);
    }

    /** Máximo de horas de un tramo de trabajo antes de pedir revisión. SRV_TRAMO_MAX_HORAS es opcional. */
    public static function maxHours(): float
    {
        $value = defined('SRV_TRAMO_MAX_HORAS') ? constant('SRV_TRAMO_MAX_HORAS') : null;
        return is_numeric($value) && (float)$value > 0 ? (float)$value : self::MAX_HORAS;
    }

    public function review(array $user): ServiceResponse
    {
        return $this->run(function () use ($user): array {
            $this->permission($user, 'r', SRV_AGENDA);
            $now = $this->reloj->now();
            $openSince = (new DateTimeImmutable($now))
                ->modify('-' . (int)round(self::maxHours() * 3600) . ' seconds')->format(Srv_relojService::FORMATO);
            return array_map(fn(array $row): array => $this->data($row, $now, $user),
                $this->tramoModel->toReview($openSince, $this->policy->scopeFilters($user)));
        });
    }

    /** Da por bueno un tramo marcado, sin cambiar sus horas. */
    public function approve(int $id, array $user): ServiceResponse
    {
        return $this->change($id, $user, function (array $segment, string $now) use ($id, $user): void {
            if ($segment['fin'] === null || $segment['revision'] !== 'por_revisar') {
                throw new Exception('El tramo no está por revisar.', 409);
            }
            $this->persisted($this->tramoModel->setReview($id, 'revisado', $now, (int)$user['id']));
            $this->audit($id, AuditAction::APPROVED, 'Tramo revisado sin cambios.', $user);
        });
    }

    /** Cierra un tramo de trabajo olvidado con la hora del servidor. La actividad queda en pausa. */
    public function close(int $id, string $reason, array $user): ServiceResponse
    {
        return $this->change($id, $user, function (array $segment, string $now) use ($id, $reason, $user): void {
            if ($segment['tipo'] !== 'trabajo' || $segment['fin'] !== null) {
                throw new Exception('Solo se puede cerrar un tramo de trabajo abierto.', 409);
            }
            $userId = (int)$user['id'];
            $this->tiempos->close($segment, $now, $reason, $userId, 'por_revisar');
            // El tiempo de la actividad sigue corriendo: la pausa empieza donde terminó el trabajo.
            $this->tiempos->open([
                'idorden' => (int)$segment['idorden'], 'idactividad' => (int)$segment['idactividad'],
                'ciclo' => (int)$segment['ciclo'], 'tecnicoid' => (int)$segment['tecnicoid'],
                'tipo' => Srv_tiemposService::PAUSA,
            ], $now, $userId);
            $this->audit($id, AuditAction::UPDATED, 'Cierre de un tramo ajeno. Motivo: ' . $reason, $user);
        });
    }

    public function decideOvertime(int $activityId, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($activityId, $payload, $user): array {
            Srv_tiemposService::checkCoordinatorAccess($this->policy, $user);
            $activity = $this->tramoModel->activityOrder($activityId);
            $orderId = (int)($activity['idorden'] ?? 0);
            $order = $orderId ? $this->ordenModel->get($orderId) : false;
            if (!$order) {
                throw new Exception('Actividad no encontrada.', 404);
            }
            Srv_tiemposService::checkCoordinator($this->policy, $user, $order, (int)$activity['tecnicoid']);
            return $this->withPlant($this->agendaModel, (int)$order['plantaid'],
                function () use ($activityId, $orderId, $payload, $user): array {
                    $order = $this->ordenModel->getForUpdate($orderId);
                    if (!$order) {
                        throw new Exception('OT no encontrada.', 404);
                    }
                    if (in_array($order['estatus'], [Srv_estatusEnum::FINALIZADA->value, Srv_estatusEnum::CANCELADA->value], true)) {
                        throw new Exception('La OT ya está cerrada o cancelada.', 409);
                    }
                    $pending = $this->tramoModel->pendingOvertime($activityId);
                    if (!$pending) {
                        throw new Exception('No hay horas extra pendientes en la actividad.', 409);
                    }
                    foreach ($pending as $row) {
                        Srv_tiemposService::checkCoordinator($this->policy, $user, $order, (int)$row['tecnicoid']);
                        if ($row['fin'] === null) {
                            throw new Exception('El tramo extra sigue abierto.', 409);
                        }
                    }
                    $status = match ($payload['decision'] ?? null) {
                        'aprobar' => 'aprobada',
                        'rechazar' => 'rechazada',
                        default => throw new Exception('Indica aprobar o rechazar.', 422),
                    };
                    $now = $this->reloj->now();
                    $this->tiempos->resolveOvertime($pending, $status, $payload['comentario'] ?? '', $now, (int)$user['id']);
                    $this->tiempos->refresh($orderId, $activityId, (int)$user['id']);
                    return ['idactividad' => $activityId, 'estatus_extra' => $status, 'tramos' => count($pending)];
                });
        });
    }

    /** Agrega una corrección. La marca original del tramo no cambia. */
    public function correct(int $id, array $payload, array $user): ServiceResponse
    {
        $defined = array_key_exists('es_extra', $payload) || array_key_exists('extra_desde', $payload);
        return $this->change($id, $user, function (array $segment, string $now) use ($id, $payload, $user, $defined): void {
            if ($segment['fin'] === null) {
                throw new Exception('El tramo sigue abierto. Ciérralo antes de corregirlo.', 409);
            }
            if (in_array($segment['estatus'], [Srv_estatusEnum::FINALIZADA->value, Srv_estatusEnum::CANCELADA->value], true)) {
                throw new Exception('La OT ya está cerrada: sus tiempos no se pueden corregir.', 409);
            }
            if ($payload['fin'] > $now) {
                $this->invalid(['fin' => 'No puede ser posterior a la hora actual.']);
            }
            if ($defined || $segment['es_extra_vigente']) {
                Srv_tiemposService::checkCoordinator($this->policy, $user, $segment, (int)$segment['tecnicoid']);
            }
            if (!$defined && $segment['inicio_vigente'] === $payload['inicio'] && $segment['fin_vigente'] === $payload['fin']) {
                $this->invalid(['inicio' => 'La corrección no cambia el horario del tramo.']);
            }
            $userId = (int)$user['id'];
            $this->tiempos->coordinatorInterval($segment, $payload['inicio'], $payload['fin'], $payload['motivo'], $now, $userId, $payload);
            $this->persisted($this->tramoModel->setReview($id, 'corregido', $now, $userId));
        }, $defined);
    }

    private function change(int $id, array $user, Closure $operation, bool $overtime = false): ServiceResponse
    {
        return $this->run(function () use ($id, $user, $operation, $overtime): array {
            if ($overtime) {
                Srv_tiemposService::checkCoordinatorAccess($this->policy, $user);
            } else {
                $this->permission($user, 'u', SRV_AGENDA);
            }
            $segment = $this->segment($id, $user, $overtime);
            if ((int)$segment['tecnicoid'] === (int)$user['id']) {
                throw new Exception('No puedes revisar ni corregir tus propios tramos.', 403);
            }
            return $this->withPlant($this->agendaModel, (int)$segment['plantaid'],
                function () use ($id, $user, $segment, $operation): array {
                    $this->persisted($this->ordenModel->getForUpdate((int)$segment['idorden']));
                    $now = $this->reloj->now();
                    $operation($this->segment($id, $user), $now);
                    $this->tiempos->refresh((int)$segment['idorden'], (int)$segment['idactividad'], (int)$user['id']);
                    return $this->data($this->segment($id, $user), $now, $user);
                });
        });
    }

    private function segment(int $id, array $user, bool $overtime = false): array
    {
        $segment = $this->tramoModel->find($id);
        if ($segment && $overtime) {
            Srv_tiemposService::checkCoordinator($this->policy, $user, $segment, (int)$segment['tecnicoid']);
        }
        if (!$segment || !$this->policy->canView($user, $segment)) {
            throw new Exception('Tramo no encontrado.', 404);
        }
        return $segment;
    }

    private function audit(int $id, AuditAction $action, string $comment, array $user): void
    {
        $this->persisted($this->tramoModel->logAudit($id, $action, $comment, (int)$user['id']));
    }

    private function data(array $row, string $now, array $user): array
    {
        $seconds = (new DateTimeImmutable($row['fin_vigente'] ?? $now))->getTimestamp()
            - (new DateTimeImmutable($row['inicio_vigente']))->getTimestamp();
        return [
            'idtramo' => (int)$row['idtramo'], 'idorden' => (int)$row['idorden'], 'folio' => $row['folio'],
            'idactividad' => (int)$row['idactividad'], 'actividad' => $row['actividad'], 'ciclo' => (int)$row['ciclo'],
            'tecnicoid' => (int)$row['tecnicoid'], 'tecnico' => $row['tecnico'], 'propio' => (int)$row['tecnicoid'] === (int)$user['id'],
            'tipo' => $row['tipo'], 'motivo' => $row['motivo'], 'motivo_detalle' => $row['motivo_detalle'],
            'es_extra' => (bool)$row['es_extra_vigente'], 'estatus_extra' => $row['estatus_extra'] ?? null,
            'inicio' => $row['inicio_vigente'], 'fin' => $row['fin_vigente'],
            'inicio_original' => $row['inicio'], 'fin_original' => $row['fin'],
            'abierto' => $row['fin'] === null, 'horas' => round($seconds / 3600, 2),
            'excede_maximo' => $row['tipo'] === 'trabajo' && $seconds > self::maxHours() * 3600,
            'cerrado_por_otro' => $row['cerrado_por'] !== null && (int)$row['cerrado_por'] !== (int)$row['tecnicoid'],
            'revision' => $row['revision'], 'observaciones' => $row['observaciones'],
        ];
    }
}
