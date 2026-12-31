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

    public function __construct(?Srv_tramoModel $tramoModel = null, ?Srv_alcanceModel $alcanceModel = null,
        private ?Srv_tarifasService $tarifas = null)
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
        if (!empty($data['es_extra']) && $data['tipo'] !== self::TRABAJO) {
            throw new Exception('Solo un tramo de trabajo puede ser extra.', 422);
        }
        $id = $this->tramoModel->create($data + ['inicio' => $now], $now, $userId);
        $this->persisted($id);
        if (!empty($data['es_extra'])) {
            $this->markOvertime($id, true, false, $now, $userId);
        }
        return $id;
    }

    public static function checkCoordinatorAccess(Srv_permisosService $policy, array $user, ?array $order = null): void
    {
        if (!$policy->can($user, 'u', SRV_AGENDA)) {
            throw new Exception('Necesitas permiso de Agenda para registrar o aprobar horas extra.', 403);
        }
        if ($order !== null && (!$policy->canView($user, $order) || (int)($user['plantaid'] ?? 0) <= 0
            || (int)$user['plantaid'] !== (int)$order['plantaid'])) {
            throw new Exception('La OT pertenece a otra planta.', 403);
        }
    }

    public static function checkCoordinator(Srv_permisosService $policy, array $user, array $order, int $technician): void
    {
        self::checkCoordinatorAccess($policy, $user, $order);
        if ((int)$user['id'] === $technician) {
            throw new Exception('No puedes registrar ni aprobar horas extra de tus propios tramos.', 403);
        }
    }

    private function markOvertime(int $id, bool $extra, bool $coordinator, string $now, int $actor,
        ?string $frozenFactor = null): void
    {
        $status = $extra ? ($coordinator ? 'aprobada' : 'pendiente') : null;
        $origin = $extra ? ($coordinator ? 'coordinador' : 'tecnico') : null;
        $factor = $extra && $coordinator
            ? ($frozenFactor ?? ($this->tarifas ??= new Srv_tarifasService())->lockOvertimeFactor()) : null;
        $this->persisted($this->tramoModel->setOvertime($id, $status, $origin, $factor, $now, $actor));
        $message = $extra ? "Hora extra {$status} por {$origin}" . ($factor ? ", factor {$factor}" : '') : 'Marca de hora extra retirada';
        $this->persisted($this->tramoModel->logAudit($id, AuditAction::UPDATED, $message, $actor));
    }

    public function resolveOvertime(array $pending, string $status, string $comment, string $now, int $actor): void
    {
        $factor = $status === 'aprobada' ? ($this->tarifas ??= new Srv_tarifasService())->lockOvertimeFactor() : null;
        foreach ($pending as $row) {
            $id = (int)$row['idtramo'];
            $this->persisted($this->tramoModel->setOvertime($id, $status, $row['origen_extra'], $factor, $now, $actor));
            $message = "Hora extra {$status}" . ($factor ? ", factor {$factor}" : '') . ($comment !== '' ? ". {$comment}" : '');
            $this->persisted($this->tramoModel->logAudit($id, AuditAction::UPDATED, $message, $actor));
        }
    }

    /** D87: intervalo cerrado; la OT y la tarifa vigente ya están bloqueadas. */
    public function captureClosed(int $orderId, int $activityId, int $cycle, int $technician, string $start,
        string $end, string $reason, string $now, int $userId, array $options = []): void
    {
        $this->coordinatorInterval([
            'idorden' => $orderId, 'idactividad' => $activityId, 'ciclo' => $cycle,
            'tecnicoid' => $technician, 'tipo' => self::TRABAJO,
        ], $start, $end, $reason, $now, $userId, $options);
        $this->refresh($orderId, $activityId, $userId);
    }

    /** O4 y O6. Validar el intervalo completo antes de corregir o insertar cualquiera de sus partes. */
    public function coordinatorInterval(array $segment, string $start, string $end, string $reason,
        string $now, int $actor, array $options): void
    {
        $id = (int)($segment['idtramo'] ?? 0);
        $wasExtra = (bool)($segment['es_extra_vigente'] ?? false);
        $extra = $options['es_extra'] ?? $wasExtra;
        $cut = $options['extra_desde'] ?? null;
        $defined = array_key_exists('es_extra', $options) || array_key_exists('extra_desde', $options);
        if ($defined && ($segment['tipo'] !== self::TRABAJO || !is_bool($extra)
            || (array_key_exists('es_extra', $options) && !is_bool($options['es_extra']))
            || (array_key_exists('es_extra', $options) && array_key_exists('extra_desde', $options))
            || (array_key_exists('extra_desde', $options) && !is_string($cut)))) {
            throw new InvalidArgumentException(json_encode(['es_extra' => 'Indica una marca o un corte para un tramo de trabajo.']));
        }
        if ($start >= $end || $end > $now) {
            throw new InvalidArgumentException(json_encode(['fin' => 'El intervalo debe ser positivo y haber terminado.']));
        }
        if ($cut !== null) {
            if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/D', $cut)) {
                $cut = substr($start, 0, 11) . $cut . (strlen($cut) === 5 ? ':00' : '');
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $cut);
            if (!$date || $date->format('Y-m-d H:i:s') !== $cut || $cut <= $start || $cut >= $end) {
                throw new InvalidArgumentException(json_encode(['extra_desde' => 'El corte debe estar entre el inicio y el fin.']));
            }
            $extra = false;
        }
        if ($segment['tipo'] === self::TRABAJO
            && $this->tramoModel->overlapsWork((int)$segment['tecnicoid'], $start, $end, $id)) {
            $message = 'El intervalo se traslapa con otro tramo del técnico.';
            if ($defined) {
                throw new InvalidArgumentException(json_encode(['inicio' => $message]));
            }
            throw new Exception($message, 409);
        }
        if ($id) {
            $this->correctInterval($segment, $start, $cut ?? $end, $extra, $reason, $now, $actor, true);
        } else {
            $this->insertClosed($segment, $start, $cut ?? $end, $extra, $reason, $now, $actor);
        }
        if ($cut !== null) {
            $this->insertClosed($segment, $cut, $end, true, $reason, $now, $actor);
        }
    }

    private function insertClosed(array $segment, string $start, string $end, bool $extra, string $reason,
        string $now, int $actor): void
    {
        $id = $this->tramoModel->createClosed([
            'idorden' => $segment['idorden'], 'idactividad' => $segment['idactividad'], 'ciclo' => $segment['ciclo'],
            'tecnicoid' => $segment['tecnicoid'], 'inicio' => $start, 'fin' => $end, 'observaciones' => $reason,
            'es_extra' => $extra, 'revision' => self::seconds($start, $end) > Srv_tramosService::maxHours() * 3600
                ? 'por_revisar' : 'no_requiere',
        ], $now, $actor);
        $this->persisted($id);
        if ($extra) {
            $this->markOvertime($id, true, true, $now, $actor);
        }
    }

    public function correctInterval(array $segment, string $start, string $end, bool $extra, string $reason,
        string $now, int $actor, bool $coordinator): void
    {
        $id = (int)$segment['idtramo'];
        $previous = ['inicio' => $segment['inicio_vigente'], 'fin' => $segment['fin_vigente'],
            'es_extra' => (bool)$segment['es_extra_vigente']];
        $new = ['inicio' => $start, 'fin' => $end, 'es_extra' => $extra];
        $this->persisted($this->tramoModel->addCorrection($id, $previous, $new, $reason, $now, $actor));
        if ($extra || $previous['es_extra']) {
            $frozenFactor = $coordinator && $extra && $previous['es_extra'] && $segment['estatus_extra'] === 'aprobada'
                ? $segment['factor_extra'] : null;
            $this->markOvertime($id, $extra, $coordinator, $now, $actor, $frozenFactor);
        }
        $this->persisted($this->tramoModel->logAudit($id, AuditAction::UPDATED,
            "Corrección de tramo: de {$previous['inicio']} - {$previous['fin']} a {$start} - {$end}. Motivo: {$reason}", $actor));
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
        unset($values['importe_horas_extra']);
        $this->persisted($this->alcanceModel->updateActivity($orderId, $activityId, $values, $userId));
    }

    /** D89. Con segundos nulos solo se consulta el desglose, sin recalcular el costo registrado. */
    public static function activityCost(array $activity, ?int $seconds, array $overtime = []): array
    {
        $values = $seconds === null ? [] : ['horas_reales' => round($seconds / 3600, 2)];
        if (!isset($activity['tarifa_hora'])) {
            return $values;
        }
        if (!$overtime && $seconds !== null) {
            $values['costo_real'] = Srv_tarifasService::calculateActivityCost(
                (string)$values['horas_reales'], (string)$activity['tarifa_hora']);
            return $values;
        }

        $extraSeconds = 0;
        $weightedExtra = '0';
        foreach ($overtime as $group) {
            $extraSeconds += (int)$group['segundos'];
            $weightedExtra = bcadd($weightedExtra, bcmul((string)$group['segundos'], $group['factor_extra'], 2), 2);
        }
        $rate = (string)$activity['tarifa_hora'];
        $extraAmount = bcmul($weightedExtra, $rate, 6);
        $values['importe_horas_extra'] = Srv_tarifasService::halfUp(bcdiv($extraAmount, '3600', 3), 2);
        if ($seconds !== null) {
            $normalAmount = bcmul((string)($seconds - $extraSeconds), $rate, 6);
            $amount = bcadd($normalAmount, $extraAmount, 6);
            $values['costo_real'] = Srv_tarifasService::halfUp(bcdiv($amount, '3600', 3), 2);
        }
        return $values;
    }

    /** Suma los importes redondeados por actividad y las horas aprobadas de la OT. */
    public static function overtimeSummary(array $rows, bool $canReadAmounts): array
    {
        $groups = [];
        $seconds = 0;
        foreach ($rows as $row) {
            $seconds += (int)$row['segundos'];
            $groups[$row['idactividad']][] = $row;
        }
        $summary = ['horas_extra' => round($seconds / 3600, 2)];
        if ($canReadAmounts) {
            $summary['importe_horas_extra'] = '0.00';
            foreach ($groups as $activity) {
                $amount = self::activityCost($activity[0], null, $activity);
                $summary['importe_horas_extra'] = bcadd($summary['importe_horas_extra'], $amount['importe_horas_extra'] ?? '0', 2);
            }
        }
        return $summary;
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir el tramo.');
        }
    }
}
