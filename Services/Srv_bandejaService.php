<?php

/**
 * Bandeja del técnico: solo sus actividades, sin costos. El técnico es siempre el usuario de la
 * sesión. El primer inicio de actividad arranca la OT (D84).
 */
class Srv_bandejaService extends Srv_tallerService
{
    private const SIN_INICIAR = 'sin_iniciar';
    private const TERMINADA = 'terminada';
    /** Con horas capturadas a mano en Ejecución: se sigue llevando ahí para no perderlas. */
    private const MANUAL = 'manual';

    private Srv_bandejaModel $bandejaModel;
    private Srv_tramoModel $tramoModel;
    private Srv_ordenModel $ordenModel;
    private Srv_tiemposService $tiempos;

    public function __construct(
        ?Srv_bandejaModel $bandejaModel = null,
        ?Srv_tramoModel $tramoModel = null,
        ?Srv_ordenModel $ordenModel = null,
        ?Srv_tiemposService $tiempos = null,
        ?Srv_permisosService $policy = null,
        ?Srv_relojService $reloj = null,
        private ?Srv_flujoService $flujo = null
    ) {
        $this->bandejaModel = $bandejaModel ?? new Srv_bandejaModel();
        $this->db = $this->bandejaModel->getConexion();
        $this->tramoModel = $tramoModel ?? new Srv_tramoModel();
        $this->ordenModel = $ordenModel ?? new Srv_ordenModel();
        $this->tiempos = $tiempos ?? new Srv_tiemposService($this->tramoModel);
        $this->policy = $policy ?? new Srv_permisosService();
        $this->reloj = $reloj ?? new Srv_relojService();
    }

    /** Hoy incluye lo atrasado y lo ya iniciado, sin importar su fecha. */
    public function index(array $user): ServiceResponse
    {
        return $this->run(function () use ($user): array {
            $this->permission($user, 'r', SRV_BANDEJA);
            $now = $this->reloj->now();
            $groups = ['hoy' => [], 'proximas' => [], 'sin_fecha' => []];
            foreach ($this->bandejaModel->activities((int)$user['id']) as $row) {
                $state = $this->state($row);
                if ($state === self::TERMINADA) {
                    continue;
                }
                $group = match (true) {
                    $row['idtramo'] !== null => 'hoy',
                    $row['programado_inicio'] === null => 'sin_fecha',
                    substr($row['programado_inicio'], 0, 10) <= substr($now, 0, 10) => 'hoy',
                    default => 'proximas',
                };
                $groups[$group][] = $this->item($row, $now);
            }
            return $groups;
        });
    }

    public function start(int $activityId, array $user): ServiceResponse
    {
        return $this->change($activityId, $user, 'iniciar', Srv_tiemposService::TRABAJO);
    }

    public function pause(int $activityId, array $payload, array $user): ServiceResponse
    {
        return $this->change($activityId, $user, 'pausar', Srv_tiemposService::PAUSA, $payload);
    }

    /** Secado, curado u otra espera: la actividad sigue y el técnico queda libre. */
    public function hold(int $activityId, array $payload, array $user): ServiceResponse
    {
        return $this->change($activityId, $user, 'en_proceso', Srv_tiemposService::EN_PROCESO, $payload);
    }

    public function resume(int $activityId, array $payload, array $user): ServiceResponse
    {
        return $this->change($activityId, $user, 'reanudar', Srv_tiemposService::TRABAJO, $payload);
    }

    public function finish(int $activityId, array $payload, array $user): ServiceResponse
    {
        return $this->change($activityId, $user, 'terminar', null, $payload);
    }

    /** Cierra el tramo abierto, si hay, y abre el siguiente con la misma marca de tiempo. */
    private function change(int $activityId, array $user, string $action, ?string $next, array $payload = []): ServiceResponse
    {
        return $this->run(function () use ($activityId, $user, $action, $next, $payload): array {
            $this->permission($user, 'u', SRV_BANDEJA);
            $orderId = (int)$this->mine($activityId, $user)['idorden'];
            return $this->transaction(function () use ($orderId, $activityId, $user, $action, $next, $payload): array {
                $order = $this->ordenModel->getForUpdate($orderId);
                $this->persisted($order);
                $row = $this->mine($activityId, $user);
                if (!in_array($action, $this->actions($row), true)) {
                    throw new Exception($this->reason($row), 409);
                }
                $userId = (int)$user['id'];
                if ($next === Srv_tiemposService::TRABAJO && ($busy = $this->tramoModel->openWork($userId))) {
                    throw new Exception("Ya tienes un trabajo abierto en la OT {$busy['folio']}: {$busy['actividad']}. "
                        . 'Páusalo, ponlo en proceso o termínalo antes de continuar.', 409);
                }
                $now = $this->reloj->now();
                if ($action === 'iniciar' && $order['estatus'] === Srv_estatusEnum::AUTORIZADA->value) {
                    ($this->flujo ??= new Srv_flujoService(ordenModel: $this->ordenModel))->startActivity($order, $activityId, $user);
                    $this->mine($activityId, $user);
                }
                $segmentId = (int)$row['idtramo'];
                if ($segmentId > 0) {
                    $this->tiempos->close($row, $now, $payload['observaciones'] ?? null, $userId);
                }
                if ($next !== null) {
                    $segmentId = $this->tiempos->open([
                        'idorden' => $orderId, 'idactividad' => $activityId, 'ciclo' => (int)$row['ciclo'],
                        'tecnicoid' => $userId, 'tipo' => $next,
                        'motivo' => $payload['motivo'] ?? null, 'motivo_detalle' => $payload['motivo_detalle'] ?? null,
                    ], $now, $userId);
                }
                $this->tiempos->refresh($orderId, $activityId, $userId);
                $this->persisted($this->tramoModel->logAudit($segmentId, AuditAction::UPDATED,
                    "Avance de la actividad {$activityId}: {$action}.", $userId));
                $updated = $this->mine($activityId, $user);
                return ['actividad' => $this->item($updated, $now), 'avisos' => $this->warnings($row, $updated, $next, $now)];
            });
        });
    }

    private function mine(int $activityId, array $user): array
    {
        $row = $this->bandejaModel->activities((int)$user['id'], $activityId)[0] ?? null;
        if ($row === null) {
            throw new Exception('Actividad no encontrada.', 404);
        }
        return $row;
    }

    private function state(array $row): string
    {
        return match (true) {
            $row['idtramo'] !== null => $row['tipo'],
            (int)$row['tramos_ciclo'] > 0 && !Srv_bandejaModel::currentReprocess($row) => self::TERMINADA,
            (int)$row['tramos_total'] > 0 => self::SIN_INICIAR,
            $row['fecha_fin'] !== null => self::TERMINADA,
            $row['fecha_inicio'] !== null || $row['horas_reales'] !== null => self::MANUAL,
            default => self::SIN_INICIAR,
        };
    }

    /** Con un adicional por autorizar no se puede trabajar más, pero sí detener lo que está abierto. */
    private function actions(array $row): array
    {
        if ($row['estatus'] === Srv_estatusEnum::AUTORIZADA->value) {
            return $this->state($row) === self::SIN_INICIAR ? ['iniciar'] : [];
        }
        $working = $row['estatus'] === Srv_estatusEnum::EN_PROCESO->value;
        if (!$working && $row['estatus'] !== Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR->value) {
            return [];
        }
        return match ($this->state($row)) {
            self::SIN_INICIAR => $working ? ['iniciar'] : [],
            Srv_tiemposService::TRABAJO => ['pausar', 'en_proceso', 'terminar'],
            Srv_tiemposService::PAUSA, Srv_tiemposService::EN_PROCESO => $working ? ['reanudar', 'terminar'] : ['terminar'],
            default => [],
        };
    }

    private function reason(array $row): string
    {
        return match (true) {
            in_array($row['estatus'], ['registrada', 'inspeccionada', 'por_autorizar'], true) => 'La OT aún no está autorizada',
            $this->state($row) === self::MANUAL => 'Esta actividad ya tiene tiempos capturados a mano. Continúa su registro en Ejecución.',
            $this->state($row) === self::TERMINADA => 'La actividad ya está terminada.',
            default => 'La acción no está disponible en el estado actual de la actividad. Recarga tu bandeja.',
        };
    }

    /** Avisos informativos: nunca impiden la acción. */
    private function warnings(array $row, array $updated, ?string $next, string $now): array
    {
        $warnings = [];
        $starts = $next === Srv_tiemposService::TRABAJO;
        $worked = $row['tipo'] === Srv_tiemposService::TRABAJO;
        if ($row['programado_inicio'] !== null && ($starts || $worked)) {
            $from = $starts ? $now : $row['inicio'];
            if ($from < $row['programado_inicio'] || $now > $row['programado_fin']) {
                $warnings[] = 'El trabajo está fuera del horario programado.';
            }
        }
        // horas_reales ya suma los tramos de todos los ciclos.
        if ($worked && (float)$row['horas_estimadas'] > 0 && (float)$updated['horas_reales'] > (float)$row['horas_estimadas']) {
            $warnings[] = 'Las horas hombre ya superan lo estimado.';
        }
        return $warnings;
    }

    private function item(array $row, string $now): array
    {
        $totals = (int)$row['tramos_total'] > 0 ? $this->tramoModel->totals((int)$row['idactividad'], (int)$row['ciclo']) : null;
        $measured = $totals && (int)$totals['tramos'] > 0;
        $work = $measured ? (int)$totals['segundos_trabajo'] : 0;
        if ($row['tipo'] === Srv_tiemposService::TRABAJO) {
            $work += Srv_tiemposService::seconds($row['inicio'], $now);
        }
        $end = $measured && (int)$totals['abiertos'] === 0 ? $totals['fin'] : $now;
        $item = [
            'idactividad' => (int)$row['idactividad'], 'actividad' => $row['actividad'], 'origen' => $row['origen'],
            'folio' => $row['folio'], 'vin' => $row['vin'], 'vin_modelo' => $row['vin_modelo'], 'estatus' => $row['estatus'],
            'ciclo' => (int)$row['ciclo'], 'reproceso' => (int)$row['ciclo'] > 1 && (int)$row['tramos_total'] > (int)$row['tramos_ciclo'],
            'programado_inicio' => $row['programado_inicio'], 'programado_fin' => $row['programado_fin'], 'lugar' => $row['lugar'],
            'atrasada' => $row['idtramo'] === null && $row['programado_fin'] !== null && $row['programado_fin'] < $now,
            'estado' => $this->state($row), 'motivo' => $row['motivo'], 'motivo_detalle' => $row['motivo_detalle'],
            'desde' => $row['inicio'], 'horas_estimadas' => (float)$row['horas_estimadas'],
            // Del ciclo actual. La actividad corre de Iniciar a Terminar; las horas hombre, solo al trabajar.
            'horas_hombre' => round($work / 3600, 2),
            'horas_actividad' => $measured ? round(Srv_tiemposService::seconds($totals['inicio'], $end) / 3600, 2) : 0.0,
            'acciones' => $this->actions($row),
        ];
        if (Srv_bandejaModel::currentReprocess($row)) {
            $rejection = $this->bandejaModel->latestQualityRejection((int)$row['idorden']);
            if ($rejection) {
                $points = json_decode((string)$rejection['respuestas'], true);
                $failed = [];
                foreach (is_array($points) ? $points : [] as $point) {
                    if (!is_array($point) || ($point['valor'] ?? null) !== 'rechazado' || !is_string($point['etiqueta'] ?? null)) continue;
                    $failed[] = ['etiqueta' => $point['etiqueta'], 'valor' => 'rechazado',
                        'comentario' => is_string($point['comentario'] ?? null) ? $point['comentario'] : null];
                }
                $item['rechazo_calidad'] = ['intento' => (int)$rejection['intento'], 'puntos' => $failed,
                    'observaciones' => $rejection['observaciones'], 'usuario' => $rejection['usuario'], 'created_at' => $rejection['created_at'],
                    'evidencias' => $this->bandejaModel->rejectionEvidence((int)$row['idorden'], (int)$rejection['idinspeccion'])];
            }
        }
        return $item;
    }
}
