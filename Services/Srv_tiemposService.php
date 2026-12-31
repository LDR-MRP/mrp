<?php

/**
 * Abre y cierra tramos, y pasa sus totales a la actividad. No valida permisos ni abre
 * transacciones: lo hace quien la usa, con la OT ya bloqueada.
 */
class Srv_tiemposService
{
    public const TRABAJO = 'trabajo';
    public const EN_PROCESO = 'en_proceso';
    public const PAUSA = 'pausa';
    public const MOTIVOS = ['secado', 'curado', 'otro'];

    private Srv_tramoModel $tramoModel;
    private Srv_alcanceModel $alcanceModel;

    public function __construct(?Srv_tramoModel $tramoModel = null, ?Srv_alcanceModel $alcanceModel = null)
    {
        $this->tramoModel = $tramoModel ?? new Srv_tramoModel();
        $this->alcanceModel = $alcanceModel ?? new Srv_alcanceModel();
    }

    public static function seconds(string $start, string $end): int
    {
        return (new DateTimeImmutable($end))->getTimestamp() - (new DateTimeImmutable($start))->getTimestamp();
    }

    /** $data: idorden, idactividad, ciclo, tecnicoid, tipo y, en una espera, motivo y motivo_detalle. */
    public function open(array $data, string $now, int $userId): int
    {
        $activity = $this->alcanceModel->getActivity((int)$data['idorden'], (int)$data['idactividad']);
        if (($activity['tipo_ejecutor'] ?? 'tecnico') === 'proveedor') {
            throw new Exception('Las actividades de proveedor no registran tramos.', 409);
        }
        $id = $this->tramoModel->create($data + ['inicio' => $now], $now, $userId);
        $this->persisted($id);
        return $id;
    }

    /** D87: intervalo cerrado; la OT y la tarifa vigente ya están bloqueadas. */
    public function captureClosed(int $orderId, int $activityId, int $cycle, int $technician, string $start,
        string $end, string $reason, string $now, int $userId): void
    {
        if ($this->tramoModel->overlapsWork($technician, $start, $end, 0)) {
            throw new Exception('El intervalo se traslapa con otro tramo del técnico.', 409);
        }
        $id = $this->tramoModel->createClosed([
            'idorden' => $orderId, 'idactividad' => $activityId, 'ciclo' => $cycle,
            'tecnicoid' => $technician, 'inicio' => $start, 'fin' => $end, 'observaciones' => $reason,
            'revision' => self::seconds($start, $end) > Srv_tramosService::maxHours() * 3600 ? 'por_revisar' : 'no_requiere',
        ], $now, $userId);
        $this->persisted($id);
        $this->refresh($orderId, $activityId, $userId);
    }

    /** Sin $review, un tramo de trabajo que supera el máximo de horas queda por revisar. */
    public function close(array $segment, string $now, ?string $note, int $userId, ?string $review = null): void
    {
        $review ??= $segment['tipo'] === self::TRABAJO
            && self::seconds($segment['inicio'], $now) > Srv_tramosService::maxHours() * 3600 ? 'por_revisar' : 'no_requiere';
        $this->persisted($this->tramoModel->close((int)$segment['idtramo'], $now, $note, $review, $userId));
    }

    /** Cierra todo lo abierto de una OT, con $reason en el tramo y en log_audit, y actualiza sus actividades. */
    public function closeOrder(int $orderId, string $reason, string $now, int $userId): void
    {
        foreach ($this->tramoModel->openByOrder($orderId) as $segment) {
            $this->close($segment, $now, $reason, $userId);
            $this->persisted($this->tramoModel->logAudit(
                (int)$segment['idtramo'], AuditAction::UPDATED, "Tramo cerrado. Motivo: {$reason}", $userId));
            $this->refresh($orderId, (int)$segment['idactividad'], $userId);
        }
    }

    /**
     * inicio, fin y horas de la actividad salen de sus tramos, con las correcciones aplicadas.
     * Las horas reales son horas hombre: solo tramos de trabajo cerrados. Sin terminar, no hay fin.
     */
    public function refresh(int $orderId, int $activityId, int $userId): void
    {
        $totals = $this->tramoModel->totals($activityId);
        if ((int)$totals['tramos'] === 0) {
            return;
        }
        $activity = $this->alcanceModel->getActivity($orderId, $activityId);
        $overtime = !empty($totals['tiene_extra_aprobada']) ? $this->tramoModel->approvedOvertime($activityId) : [];
        $values = [
            'fecha_inicio' => $totals['inicio'],
            'fecha_fin' => (int)$totals['abiertos'] > 0 ? null : $totals['fin'],
        ] + self::activityCost($activity, (int)$totals['segundos_trabajo'], $overtime);
        $this->persisted($this->alcanceModel->updateActivity($orderId, $activityId, $values, $userId));
    }

    /** D89. El total incluye todos los tramos de trabajo. Solo los extras aprobados llevan factor. */
    public static function activityCost(array $activity, int $seconds, array $overtime = []): array
    {
        $values = ['horas_reales' => round($seconds / 3600, 2)];
        if (!isset($activity['tarifa_hora'])) {
            return $values;
        }
        if (!$overtime) {
            $values['costo_real'] = Srv_tarifasService::calculateActivityCost(
                (string)$values['horas_reales'], (string)$activity['tarifa_hora']);
            return $values;
        }

        // Cada grupo ya está incluido una vez en el total. Se añade solo su recargo.
        $weightedSeconds = (string)$seconds;
        foreach ($overtime as $group) {
            $surcharge = bcsub($group['factor_extra'], '1', 2);
            $weightedSeconds = bcadd($weightedSeconds, bcmul((string)$group['segundos'], $surcharge, 2), 2);
        }
        $amount = bcmul($weightedSeconds, (string)$activity['tarifa_hora'], 6);
        $values['costo_real'] = Srv_tarifasService::halfUp(bcdiv($amount, '3600', 3), 2);
        return $values;
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir el tramo.');
        }
    }
}
