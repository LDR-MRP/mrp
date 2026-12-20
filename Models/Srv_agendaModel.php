<?php

/** Programación de actividades. Las fechas llegan del servicio, en hora de México. */
class Srv_agendaModel extends Mysql
{
    use Auditable;

    public const MAX_EVENTOS = 2000;

    /**
     * Sin terminar en su ciclo. En un reproceso, fecha_fin puede ser la del ciclo anterior:
     * solo cuenta si es posterior a la programación.
     */
    private const SIN_TERMINAR = '(a.fecha_fin IS NULL OR (p.ciclo > 1 AND a.fecha_fin < p.created_at))';

    private const EVENTO =
        "SELECT p.*, NOT " . self::SIN_TERMINAR . " AS terminada, a.descripcion AS actividad, a.origen,
                o.folio, o.vin, o.estatus, o.plantaid, o.usuarioid, o.fecha_compromiso, l.nombre AS lugar,
                CONCAT(u.nombres, ' ', u.apellidos) AS tecnico
         FROM srv_tra_programacion p
         INNER JOIN srv_tra_actividades a ON a.idactividad = p.idactividad
         INNER JOIN srv_tra_ordenes o ON o.idorden = p.idorden
         LEFT JOIN srv_cat_lugares l ON l.idlugar = p.idlugar
         LEFT JOIN usuarios u ON u.idusuario = p.tecnicoid";

    public function __construct()
    {
        parent::__construct();
    }

    public function getTableName(): string
    {
        return 'srv_tra_programacion';
    }

    /** Candado de la conexión: hay que liberarlo siempre con unlockPlant. */
    public function lockPlant(int $plantId, int $seconds): bool
    {
        $row = $this->select("SELECT GET_LOCK(CONCAT(DATABASE(), '.srv_agenda.', ?), ?) AS obtenido", [$plantId, $seconds]);
        return (int)($row['obtenido'] ?? 0) === 1;
    }

    public function unlockPlant(int $plantId): void
    {
        $this->select("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.srv_agenda.', ?)) AS liberado", [$plantId]);
    }

    /** Técnicos: usuarios activos de la planta cuyo rol puede ver la bandeja. */
    public function technicians(int $plantId, int $moduleId): array
    {
        return $this->select_all(
            "SELECT u.idusuario, CONCAT(u.nombres, ' ', u.apellidos) AS nombre FROM usuarios u
             WHERE u.plantaid = ? AND u.status = 1
               AND EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = u.rolid AND p.moduloid = ? AND p.r = 1)
             ORDER BY nombre, u.idusuario",
            [$plantId, $moduleId]
        );
    }

    /** Programación vigente que toca el rango [$from, $to). Pide una fila de más para saber si hay más. */
    public function events(string $from, string $to, array $filters): array
    {
        [$where, $params] = $this->filters($filters, ['p' => ['tecnicoid', 'idlugar'], 'o' => ['idorden', 'plantaid', 'usuarioid']]);
        return $this->select_all(
            self::EVENTO . " WHERE p.estado = 2 AND p.inicio < ? AND p.fin > ? AND a.estado != 0 AND a.tipo_ejecutor = 'tecnico'
                AND o.estado != 0 AND o.estatus != ?{$where}
             ORDER BY p.inicio, p.idprogramacion LIMIT " . (self::MAX_EVENTOS + 1),
            [$to, $from, Srv_estatusEnum::CANCELADA->value, ...$params]
        );
    }

    public function find(int $id): array|false
    {
        return $this->select(self::EVENTO . ' WHERE p.idprogramacion = ? AND p.estado != 0 LIMIT 1', [$id]);
    }

    public function activeByActivity(int $activityId): array|false
    {
        return $this->select(self::EVENTO . ' WHERE p.actividad_vigente = ? LIMIT 1', [$activityId]);
    }

    /** Programación vigente de las actividades de una OT. */
    public function activeByOrder(int $orderId): array
    {
        return $this->select_all(self::EVENTO . ' WHERE p.idorden = ? AND p.estado = 2 ORDER BY p.idactividad', [$orderId]);
    }

    /** Todas las programaciones de una actividad, de la más reciente a la más antigua. */
    public function history(int $activityId): array
    {
        return $this->select_all(
            "SELECT h.*, CONCAT(c.nombres, ' ', c.apellidos) AS creado_por, CONCAT(b.nombres, ' ', b.apellidos) AS baja_por
             FROM (" . self::EVENTO . " WHERE p.idactividad = ? AND p.estado != 0) h
             LEFT JOIN usuarios c ON c.idusuario = h.created_by
             LEFT JOIN usuarios b ON b.idusuario = h.updated_by AND h.estado = 1
             ORDER BY h.idprogramacion DESC LIMIT 200",
            [$activityId]
        );
    }

    public function activity(int $activityId): array|false
    {
        return $this->select(
            'SELECT * FROM srv_tra_actividades WHERE idactividad = ? AND estado != 0 LIMIT 1', [$activityId]
        );
    }

    /** Ciclo de trabajo de la OT: 1 más los rechazos de calidad. */
    public function cycle(int $orderId): int
    {
        return 1 + (int)$this->select(
            'SELECT COUNT(*) AS rechazos FROM srv_tra_historial WHERE idorden = ? AND accion = ? AND estado != 0',
            [$orderId, Srv_accionEnum::RECHAZAR_CALIDAD->value]
        )['rechazos'];
    }

    /**
     * Actividades autorizadas sin programación en el ciclo actual. Después de un rechazo de calidad
     * incluye las ya terminadas, por si requieren reproceso.
     */
    public function unscheduled(array $statuses, array $filters): array
    {
        [$where, $params] = $this->filters($filters, ['o' => ['idorden', 'plantaid', 'usuarioid']]);
        $marks = implode(', ', array_fill(0, count($statuses), '?'));
        return $this->select_all(
            "SELECT a.idactividad, a.idorden, a.descripcion AS actividad, a.origen, a.horas_estimadas, a.tecnicoid,
                    (a.fecha_fin IS NOT NULL) AS reproceso, 1 + o.rechazos AS ciclo,
                    o.folio, o.vin, o.estatus, o.plantaid, o.fecha_compromiso,
                    CONCAT(u.nombres, ' ', u.apellidos) AS tecnico
             FROM (SELECT o.idorden, o.folio, o.vin, o.estatus, o.plantaid, o.fecha_compromiso,
                          (SELECT COUNT(*) FROM srv_tra_historial h
                            WHERE h.idorden = o.idorden AND h.accion = ? AND h.estado != 0) AS rechazos
                     FROM srv_tra_ordenes o
                    WHERE o.estado != 0 AND o.estatus IN ({$marks}){$where}) o
             INNER JOIN srv_tra_actividades a ON a.idorden = o.idorden
             LEFT JOIN usuarios u ON u.idusuario = a.tecnicoid
             WHERE a.estado != 0 AND a.tipo_ejecutor = 'tecnico' AND (a.origen = 'original' OR a.estatus_autorizacion = 'autorizada')
               AND (a.fecha_fin IS NULL OR o.rechazos > 0)
               AND NOT EXISTS (SELECT 1 FROM srv_tra_programacion p
                                WHERE p.actividad_vigente = a.idactividad AND p.ciclo = 1 + o.rechazos)
             ORDER BY o.fecha_compromiso IS NULL, o.fecha_compromiso, a.idactividad LIMIT " . (self::MAX_EVENTOS + 1),
            [Srv_accionEnum::RECHAZAR_CALIDAD->value, ...$statuses, ...$params]
        );
    }

    /** Otras actividades sin terminar del técnico que se cruzan con el horario. Los bloques contiguos no chocan. */
    public function conflicts(int $technicianId, string $start, string $end, int $exceptActivityId): array
    {
        return $this->select_all(
            self::EVENTO . ' WHERE p.estado = 2 AND p.tecnicoid = ? AND p.idactividad != ? AND p.inicio < ? AND p.fin > ?
                AND a.estado != 0 AND a.tipo_ejecutor = \'tecnico\' AND o.estado != 0 AND o.estatus IN (?, ?, ?, ?) AND ' . self::SIN_TERMINAR . '
             ORDER BY p.inicio, p.idprogramacion',
            [$technicianId, $exceptActivityId, $end, $start, Srv_estatusEnum::AUTORIZADA->value,
                Srv_estatusEnum::EN_PROCESO->value, Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR->value, Srv_estatusEnum::POR_AUTORIZAR->value]
        );
    }

    public function create(array $data, string $now, int $userId): int
    {
        return (int)$this->insert(
            'INSERT INTO srv_tra_programacion
                (idorden, idactividad, ciclo, tecnicoid, idlugar, inicio, fin, motivo, motivo_empalme, created_at, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$data['idorden'], $data['idactividad'], $data['ciclo'], $data['tecnicoid'], $data['idlugar'],
                $data['inicio'], $data['fin'], $data['motivo'], $data['motivo_empalme'], $now, $userId]
        );
    }

    /** Pasa la programación vigente al historial. Devuelve false si ya no era la vigente. */
    public function archive(int $id, string $reason, string $now, int $userId): bool
    {
        return $this->updateAffected(
            'UPDATE srv_tra_programacion SET estado = 1, motivo_baja = ?, updated_at = ?, updated_by = ?
             WHERE idprogramacion = ? AND estado = 2',
            [$reason, $now, $userId, $id]
        ) === 1;
    }

    /** Solo admite las columnas indicadas por alias; cualquier otra llave se ignora. */
    private function filters(array $filters, array $columns): array
    {
        $where = '';
        $params = [];
        foreach ($columns as $alias => $names) {
            foreach ($names as $name) {
                if (isset($filters[$name])) {
                    $where .= " AND {$alias}.{$name} = ?";
                    $params[] = (int)$filters[$name];
                }
            }
        }
        return [$where, $params];
    }
}
