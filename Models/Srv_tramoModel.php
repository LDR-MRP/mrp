<?php

/**
 * Tramos de tiempo real. inicio y fin son la marca original; los valores vigentes salen de la
 * última corrección. Las fechas llegan del servicio, en hora de México.
 */
class Srv_tramoModel extends Mysql
{
    use Auditable;

    public const VIGENTE = 'LEFT JOIN srv_tra_tramo_correcciones c ON c.idcorreccion =
            (SELECT MAX(x.idcorreccion) FROM srv_tra_tramo_correcciones x WHERE x.idtramo = t.idtramo)';

    public const SEGUNDOS = 'TIMESTAMPDIFF(SECOND, COALESCE(c.inicio_nuevo, t.inicio), COALESCE(c.fin_nuevo, t.fin))';

    public const EXTRA_APROBADA = "t.tipo = 'trabajo' AND t.fin IS NOT NULL
        AND COALESCE(c.es_extra_nuevo, t.es_extra) = 1 AND t.estatus_extra = 'aprobada'
        AND t.factor_extra IS NOT NULL";

    private const EXTRA_PENDIENTE = "t.tipo = 'trabajo' AND t.estatus_extra = 'pendiente'
        AND COALESCE(c.es_extra_nuevo, t.es_extra) = 1";

    private const TRAMO =
        "SELECT t.*, COALESCE(c.inicio_nuevo, t.inicio) AS inicio_vigente, COALESCE(c.fin_nuevo, t.fin) AS fin_vigente,
                COALESCE(c.es_extra_nuevo, t.es_extra) AS es_extra_vigente,
                a.descripcion AS actividad, o.folio, o.estatus, o.plantaid, o.usuarioid,
                CONCAT(u.nombres, ' ', u.apellidos) AS tecnico
         FROM srv_tra_tramos t
         INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad AND a.tipo_ejecutor = 'tecnico'
         INNER JOIN srv_tra_ordenes o ON o.idorden = t.idorden
         LEFT JOIN usuarios u ON u.idusuario = t.tecnicoid " . self::VIGENTE;

    public function __construct()
    {
        parent::__construct();
    }

    public function getTableName(): string
    {
        return 'srv_tra_tramos';
    }

    public function find(int $id): array|false
    {
        return $this->select(self::TRAMO . ' WHERE t.idtramo = ? AND t.estado != 0 LIMIT 1', [$id]);
    }

    /** Pendientes de revisión o de dictamen y trabajos abiertos desde antes de $openSince. */
    public function toReview(string $openSince, array $filters): array
    {
        $where = '';
        $params = [$openSince];
        foreach (['idorden', 'plantaid', 'usuarioid'] as $name) {
            if (isset($filters[$name])) {
                $where .= " AND o.{$name} = ?";
                $params[] = (int)$filters[$name];
            }
        }
        return $this->select_all(
            self::TRAMO . " WHERE t.estado != 0 AND o.estado != 0
                AND (t.revision = 'por_revisar' OR (t.fin IS NULL AND t.tipo = 'trabajo' AND t.inicio < ?)
                    OR (" . self::EXTRA_PENDIENTE . ")){$where}
             ORDER BY t.inicio, t.idtramo LIMIT 500",
            $params
        );
    }

    /** Tramos de la OT con valores vigentes, en orden. */
    public function byOrder(int $orderId): array
    {
        return $this->select_all(
            self::TRAMO . ' WHERE t.idorden = ? AND t.estado != 0 ORDER BY t.idactividad, t.inicio, t.idtramo', [$orderId]
        );
    }

    public function activityOrder(int $activityId): array|false
    {
        return $this->select("SELECT idorden, tecnicoid FROM srv_tra_actividades
            WHERE idactividad = ? AND estado != 0 AND tipo_ejecutor = 'tecnico' LIMIT 1", [$activityId]);
    }

    public function pendingOvertime(int $activityId): array
    {
        return $this->select_all('SELECT t.idtramo, t.tecnicoid, t.fin, t.origen_extra
            FROM srv_tra_tramos t ' . self::VIGENTE . '
            WHERE t.idactividad = ? AND t.estado != 0 AND ' . self::EXTRA_PENDIENTE . '
            ORDER BY t.idtramo FOR UPDATE', [$activityId]);
    }

    public function hasPendingOvertime(int $orderId): bool
    {
        return (bool)$this->select_all('SELECT t.idtramo FROM srv_tra_tramos t ' . self::VIGENTE . '
            WHERE t.idorden = ? AND t.estado != 0 AND ' . self::EXTRA_PENDIENTE . ' LIMIT 1 FOR UPDATE', [$orderId]);
    }

    public function forActivity(int $activityId, ?int $cycle = null): array
    {
        return $this->select_all(self::TRAMO . ' WHERE t.idactividad = ? AND t.estado != 0'
            . ($cycle === null ? '' : ' AND t.ciclo = ?') . ' ORDER BY inicio_vigente, t.idtramo',
            $cycle === null ? [$activityId] : [$activityId, $cycle]);
    }

    public function openByOrder(int $orderId): array
    {
        return $this->select_all(
            "SELECT t.* FROM srv_tra_tramos t INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad AND a.tipo_ejecutor = 'tecnico'
             WHERE t.idorden = ? AND t.fin IS NULL AND t.estado != 0 ORDER BY t.idtramo", [$orderId]
        );
    }

    /** Actividades de la OT que se miden con tramos. */
    public function measuredActivities(int $orderId): array
    {
        return array_map('intval', array_column($this->select_all(
            "SELECT DISTINCT t.idactividad FROM srv_tra_tramos t INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad AND a.tipo_ejecutor = 'tecnico'
             WHERE t.idorden = ? AND t.estado != 0", [$orderId]
        ), 'idactividad'));
    }

    /** Trabajo abierto del técnico en cualquier OT. */
    public function openWork(int $technicianId): array|false
    {
        return $this->select(self::TRAMO . ' WHERE t.tecnico_ocupado = ? LIMIT 1', [$technicianId]);
    }

    /** Totales de una actividad con las correcciones aplicadas; sin $cycle, de todos sus ciclos. */
    public function totals(int $activityId, ?int $cycle = null): array
    {
        return $this->select(
            "SELECT COUNT(*) AS tramos, COALESCE(SUM(t.fin IS NULL), 0) AS abiertos,
                    MIN(COALESCE(c.inicio_nuevo, t.inicio)) AS inicio, MAX(COALESCE(c.fin_nuevo, t.fin)) AS fin,
                    MAX(IF(" . self::EXTRA_APROBADA . ", 1, 0)) AS tiene_extra_aprobada,
                    COALESCE(SUM(IF(t.tipo = 'trabajo' AND t.fin IS NOT NULL, " . self::SEGUNDOS . ", 0)), 0) AS segundos_trabajo
             FROM srv_tra_tramos t INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad AND a.tipo_ejecutor = 'tecnico' " . self::VIGENTE . '
             WHERE t.idactividad = ? AND t.estado != 0' . ($cycle === null ? '' : ' AND t.ciclo = ?'),
            $cycle === null ? [$activityId] : [$activityId, $cycle]
        );
    }

    public function approvedOvertime(int $activityId): array
    {
        return $this->select_all(
            'SELECT t.factor_extra, SUM(' . self::SEGUNDOS . ') AS segundos
             FROM srv_tra_tramos t ' . self::VIGENTE . '
             WHERE t.idactividad = ? AND t.estado != 0 AND ' . self::EXTRA_APROBADA . '
             GROUP BY t.factor_extra', [$activityId]
        );
    }

    public function hasOpenWork(int $activityId): bool
    {
        return (bool)$this->select(
            "SELECT t.idtramo FROM srv_tra_tramos t INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad
             WHERE t.actividad_abierta = ? AND t.tipo = 'trabajo' AND a.tipo_ejecutor = 'tecnico' LIMIT 1", [$activityId]
        );
    }

    /** Otro tramo de trabajo del técnico que se cruza, con valores vigentes. Un tramo abierto no tiene fin. */
    public function overlapsWork(int $technicianId, string $start, string $end, int $exceptId): bool
    {
        return (bool)$this->select(
            "SELECT t.idtramo FROM srv_tra_tramos t INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad AND a.tipo_ejecutor = 'tecnico' " . self::VIGENTE . "
             WHERE t.estado != 0 AND t.tipo = 'trabajo' AND t.tecnicoid = ? AND t.idtramo != ?
               AND COALESCE(c.inicio_nuevo, t.inicio) < ?
               AND (t.fin IS NULL OR COALESCE(c.fin_nuevo, t.fin) > ?) LIMIT 1 FOR UPDATE",
            [$technicianId, $exceptId, $end, $start]
        );
    }

    public function createClosed(array $data, string $now, int $userId): int
    {
        return (int)$this->insert(
            "INSERT INTO srv_tra_tramos (idorden, idactividad, ciclo, tecnicoid, tipo, inicio, fin,
                cerrado_por, observaciones, revision, created_at, created_by, es_extra) VALUES (?, ?, ?, ?, 'trabajo', ?, ?, ?, ?, ?, ?, ?, ?)",
            [$data['idorden'], $data['idactividad'], $data['ciclo'], $data['tecnicoid'], $data['inicio'], $data['fin'],
                $userId, $data['observaciones'], $data['revision'], $now, $userId, (int)($data['es_extra'] ?? false)]
        );
    }

    public function create(array $data, string $now, int $userId): int
    {
        return (int)$this->insert(
            'INSERT INTO srv_tra_tramos (idorden, idactividad, ciclo, tecnicoid, tipo, motivo, motivo_detalle, inicio, created_at, created_by, es_extra)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$data['idorden'], $data['idactividad'], $data['ciclo'], $data['tecnicoid'], $data['tipo'],
                $data['motivo'] ?? null, $data['motivo_detalle'] ?? null, $data['inicio'], $now, $userId, (int)($data['es_extra'] ?? false)]
        );
    }

    public function setOvertime(int $id, ?string $status, ?string $origin, ?string $factor, string $now, int $actor): bool
    {
        $resolved = in_array($status, ['aprobada', 'rechazada'], true);
        return (bool)$this->update(
            'UPDATE srv_tra_tramos SET estatus_extra = ?, origen_extra = ?, factor_extra = ?,
                extra_resuelto_por = ?, extra_resuelto_at = ?, updated_at = ?, updated_by = ?
             WHERE idtramo = ? AND estado != 0',
            [$status, $origin, $factor, $resolved ? $actor : null, $resolved ? $now : null, $now, $actor, $id]);
    }

    /** Devuelve false si el tramo ya estaba cerrado. */
    public function close(int $id, string $end, ?string $note, string $review, int $userId): bool
    {
        return $this->updateAffected(
            'UPDATE srv_tra_tramos SET fin = ?, cerrado_por = ?, observaciones = ?, revision = ?, updated_at = ?, updated_by = ?
             WHERE idtramo = ? AND fin IS NULL AND estado != 0',
            [$end, $userId, $note, $review, $end, $userId, $id]
        ) === 1;
    }

    /** Solo cambia el estado de la revisión: nunca inicio ni fin. */
    public function setReview(int $id, string $review, string $now, int $userId): bool
    {
        return (bool)$this->update(
            'UPDATE srv_tra_tramos SET revision = ?, revisado_por = ?, fecha_revision = ?, updated_at = ?, updated_by = ?
             WHERE idtramo = ? AND fin IS NOT NULL AND estado != 0',
            [$review, $userId, $now, $now, $userId, $id]
        );
    }

    public function addCorrection(int $id, array $previous, array $new, string $reason, string $now, int $userId): int
    {
        return (int)$this->insert(
            'INSERT INTO srv_tra_tramo_correcciones
                (idtramo, inicio_anterior, fin_anterior, inicio_nuevo, fin_nuevo, es_extra_anterior, es_extra_nuevo, motivo, created_at, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $previous['inicio'], $previous['fin'], $new['inicio'], $new['fin'],
                $previous['es_extra'] ?? null, $new['es_extra'] ?? null, $reason, $now, $userId]
        );
    }
}
