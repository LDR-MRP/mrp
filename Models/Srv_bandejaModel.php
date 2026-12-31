<?php

/** Actividades de un técnico. Solo lectura y sin costos. */
class Srv_bandejaModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Actividades asignadas al técnico en OT que siguen en el taller. La programación y los tramos
     * son los del ciclo actual de la OT; tramos_total cuenta todos los ciclos.
     */
    public function activities(int $technicianId, ?int $activityId = null, ?int $orderId = null): array
    {
        $filter = ($activityId === null ? '' : ' AND a.idactividad = ?') . ($orderId === null ? '' : ' AND a.idorden = ?');
        $statuses = [Srv_estatusEnum::AUTORIZADA->value, Srv_estatusEnum::EN_PROCESO->value,
            Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR->value];
        if ($activityId !== null) {
            $statuses = [...$statuses, Srv_estatusEnum::REGISTRADA->value, Srv_estatusEnum::INSPECCIONADA->value, Srv_estatusEnum::POR_AUTORIZAR->value];
        }
        $placeholders = implode(', ', array_fill(0, count($statuses), '?'));
        return $this->select_all(
            "SELECT a.idactividad, a.idorden, a.descripcion AS actividad, a.origen, a.horas_estimadas, a.tecnicoid,
                    a.fecha_inicio, a.fecha_fin, a.horas_reales, o.folio, o.vin, o.vin_modelo, o.estatus, o.ciclo,
                    p.inicio AS programado_inicio, p.fin AS programado_fin, l.nombre AS lugar,
                    t.idtramo, t.tipo, t.motivo, t.motivo_detalle, t.inicio, t.es_extra,
                    (SELECT COUNT(*) FROM srv_tra_tramos x WHERE x.idactividad = a.idactividad AND x.estado != 0) AS tramos_total,
                    (SELECT COUNT(*) FROM srv_tra_tramos x
                      WHERE x.idactividad = a.idactividad AND x.ciclo = o.ciclo AND x.estado != 0) AS tramos_ciclo
             FROM srv_tra_actividades a
             INNER JOIN (SELECT q.idorden, q.folio, q.vin, q.vin_modelo, q.estatus,
                                1 + (SELECT COUNT(*) FROM srv_tra_historial h
                                      WHERE h.idorden = q.idorden AND h.accion = ? AND h.estado != 0) AS ciclo
                           FROM srv_tra_ordenes q WHERE q.estado != 0 AND q.estatus IN ({$placeholders})
                            AND q.idorden IN (SELECT y.idorden FROM srv_tra_actividades y WHERE y.tecnicoid = ?)) o
                     ON o.idorden = a.idorden
             LEFT JOIN srv_tra_programacion p ON p.actividad_vigente = a.idactividad AND p.ciclo = o.ciclo
             LEFT JOIN srv_cat_lugares l ON l.idlugar = p.idlugar
             LEFT JOIN srv_tra_tramos t ON t.actividad_abierta = a.idactividad
             WHERE a.tecnicoid = ? AND a.estado != 0 AND a.tipo_ejecutor = 'tecnico'
               AND (a.origen = 'original' OR a.estatus_autorizacion = 'autorizada'){$filter}
             ORDER BY p.inicio IS NULL, p.inicio, a.idactividad LIMIT 500",
            [Srv_accionEnum::RECHAZAR_CALIDAD->value, ...$statuses, $technicianId, $technicianId,
                ...($activityId === null ? [] : [$activityId]), ...($orderId === null ? [] : [$orderId])]
        );
    }

    public static function currentReprocess(array $row): bool
    {
        return in_array($row['estatus'], ['en_proceso', 'adicional_por_autorizar'], true)
            && (int)$row['ciclo'] > 1 && (int)$row['tramos_total'] > (int)$row['tramos_ciclo']
            && ((int)$row['tramos_ciclo'] === 0 || ($row['fecha_fin'] ?? null) === null);
    }

    public function latestQualityRejection(int $orderId): array|false
    {
        $row = $this->select("SELECT i.idinspeccion, i.intento, i.resultado, i.respuestas, i.observaciones, i.created_at,
                CONCAT(u.nombres, ' ', u.apellidos) AS usuario
            FROM srv_tra_inspecciones i LEFT JOIN usuarios u ON u.idusuario = i.created_by
            WHERE i.idorden = ? AND i.tipo = 'calidad' AND i.estado != 0
            ORDER BY i.intento DESC, i.idinspeccion DESC LIMIT 1", [$orderId]);
        return $row && $row['resultado'] === 'rechazada' ? $row : false;
    }

    public function rejectionEvidence(int $orderId, int $inspectionId): array
    {
        return $this->select_all("SELECT idevidencia, nombre_original, mime, created_at
            FROM srv_tra_evidencias WHERE idorden = ? AND idinspeccion = ? AND etapa = 'calidad'
                AND idactividad IS NULL AND tipo_documento IS NULL AND estado != 0 ORDER BY idevidencia LIMIT 500",
            [$orderId, $inspectionId]);
    }
}
