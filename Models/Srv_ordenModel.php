<?php

class Srv_ordenModel extends Mysql
{
    use Auditable;

    protected string $table = 'srv_tra_ordenes';
    protected string $historyTable = 'srv_tra_historial';

    public function __construct()
    {
        parent::__construct();
    }

    public function getTableName(): string
    {
        return $this->table;
    }

    public function users(int $plantId, int $limit = 500, int $offset = 0): array
    {
        $statement = $this->getConexion()->prepare(
            "SELECT idusuario, CONCAT(nombres, ' ', apellidos) AS nombre FROM usuarios
             WHERE plantaid = ? AND status = ? ORDER BY idusuario LIMIT ? OFFSET ?"
        );
        $statement->bindValue(1, $plantId, PDO::PARAM_INT);
        $statement->bindValue(2, 1, PDO::PARAM_INT);
        $statement->bindValue(3, $limit, PDO::PARAM_INT);
        $statement->bindValue(4, $offset, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function supplies(string $query): array
    {
        $pattern = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        return $this->select_all("SELECT s.idinsumo, s.clave, s.descripcion, u.clave AS unidad
            FROM srv_cat_insumos s JOIN srv_cat_unidades u ON u.idunidad = s.idunidad
            WHERE s.estado = 2 AND (s.clave LIKE ? ESCAPE '!' OR s.descripcion LIKE ? ESCAPE '!')
            ORDER BY s.descripcion, s.idinsumo LIMIT 20", [$pattern, $pattern]);
    }

    public function supplyDecimals(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        return $this->select_all("SELECT s.idinsumo, u.decimales AS decimales_unidad
            FROM srv_cat_insumos s JOIN srv_cat_unidades u ON u.idunidad = s.idunidad
            WHERE s.idinsumo IN ($marks)", $ids);
    }

    public function updateHeader(int $id, array $data, int $userId): bool
    {
        $values = array_intersect_key($data, array_flip([
            'responsableid', 'ubicacion', 'kilometraje', 'descripcion_solicitud', 'fecha_compromiso',
        ]));
        $values['updated_by'] = $userId;
        $assignments = implode(', ', array_map(static fn(string $key): string => "$key = ?", array_keys($values)));
        return (bool)$this->update(
            "UPDATE {$this->table} SET {$assignments}, updated_at = NOW() WHERE idorden = ? AND estado != 0",
            array_merge(array_values($values), [$id])
        );
    }

    public function get(int $id): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->table} WHERE idorden = ? AND estado != 0 LIMIT 1"
        );
        $statement->execute([(int)$id]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /** El servicio debe abrir la transacción antes de invocarlo. */
    public function getForUpdate(int $id): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->table} WHERE idorden = ? AND estado != 0 LIMIT 1 FOR UPDATE"
        );
        $statement->execute([(int)$id]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /** Acepta la cabecera como arreglo y conserva la firma SQL heredada de Mysql. */
    public function insert(string|array $query, array $arrValues = [])
    {
        if (is_string($query)) {
            return parent::insert($query, $arrValues);
        }
        $status = $query['estatus'] ?? Srv_estatusEnum::REGISTRADA;
        return parent::insert(
            "INSERT INTO {$this->table}
                (folio, vin, vin_modelo, tipo_servicio, config_servicio, estatus, plantaid, usuarioid, responsableid,
                 ubicacion, kilometraje, descripcion_solicitud, fecha_compromiso, created_by)
             VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $query['vin'], $query['vin_modelo'] ?? null,
                $query['tipo_servicio'], $query['config_servicio'],
                $status instanceof Srv_estatusEnum ? $status->value : $status,
                (int)$query['plantaid'], (int)$query['usuarioid'],
                isset($query['responsableid']) ? (int)$query['responsableid'] : null,
                $query['ubicacion'] ?? null, isset($query['kilometraje']) ? (int)$query['kilometraje'] : null,
                $query['descripcion_solicitud'] ?? null, $query['fecha_compromiso'] ?? null,
                (int)$query['created_by'],
            ]
        );
    }

    public function setFolio(int $id, string $folio, int $userId): bool
    {
        return (bool)$this->update(
            "UPDATE {$this->table} SET folio = ?, updated_by = ?, updated_at = NOW() WHERE idorden = ?",
            [$folio, (int)$userId, (int)$id]
        );
    }

    /** Reservado para Srv_flujoService: no valida ni decide transiciones. */
    public function updateStatus(int $id, Srv_estatusEnum $status, int $userId): bool
    {
        return (bool)$this->update(
            "UPDATE {$this->table} SET estatus = ?, updated_by = ?, updated_at = NOW() WHERE idorden = ?",
            [$status->value, (int)$userId, (int)$id]
        );
    }

    public function updateTotals(int $id, float $estimated, ?float $actual, int $userId): bool
    {
        return (bool)$this->update(
            "UPDATE {$this->table} SET total_estimado = ?, total_real = ?, updated_by = ?, updated_at = NOW()
             WHERE idorden = ?",
            [$estimated, $actual, (int)$userId, (int)$id]
        );
    }

    public function confirmZeroConsumption(int $id, int $userId): bool
    {
        return (bool)$this->update(
            "UPDATE {$this->table} SET consumo_cero_por = ?, consumo_cero_fecha = NOW() WHERE idorden = ?",
            [$userId, $id]
        );
    }

    /** Sin config_servicio: el JSON solo se lee en get() y getForUpdate(). */
    public function list(array $filters = []): array
    {
        [$where, $params] = $this->buildFilters($filters);
        $limit = max(1, min(500, (int)($filters['limit'] ?? 100)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $statement = $this->getConexion()->prepare(
            "SELECT o.idorden, o.folio, o.vin, o.vin_modelo, o.tipo_servicio, t.nombre AS tipo_servicio_label,
                    o.estatus, o.plantaid, o.usuarioid, o.responsableid, o.ubicacion, o.kilometraje,
                    o.descripcion_solicitud, o.fecha_compromiso, o.total_estimado, o.total_real, o.created_at,
                    CONCAT(r.nombres, ' ', r.apellidos) AS responsable,
                    CONCAT(u.nombres, ' ', u.apellidos) AS solicitante
             FROM {$this->table} o
             LEFT JOIN srv_cat_tipos_servicio t ON t.clave = o.tipo_servicio
             LEFT JOIN usuarios r ON r.idusuario = o.responsableid
             LEFT JOIN usuarios u ON u.idusuario = o.usuarioid
             WHERE {$where} ORDER BY o.created_at DESC, o.idorden DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Las fechas de cierre se consultan en historial, no en updated_at. */
    public function kpis(array $filters = []): array
    {
        [$where, $params] = $this->buildFilters($filters);
        $statement = $this->getConexion()->prepare(
            "SELECT o.estatus, COUNT(*) AS total FROM {$this->table} o
             WHERE {$where} GROUP BY o.estatus LIMIT 10"
        );
        $statement->execute($params);
        $counts = array_fill_keys(array_map(
            static fn(Srv_estatusEnum $s): string => $s->value,
            Srv_estatusEnum::cases()
        ), 0);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[$row['estatus']] = (int)$row['total'];
        }
        $statement = $this->getConexion()->prepare(
            "SELECT COUNT(*) AS total FROM {$this->table} o WHERE {$where} AND o.estatus = ?
             AND EXISTS (SELECT 1 FROM {$this->historyTable} h WHERE h.idorden = o.idorden
                 AND h.estado != 0 AND h.accion = ?
                 AND h.created_at >= DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')
                 AND h.created_at < DATE_FORMAT(CURRENT_DATE() + INTERVAL 1 MONTH, '%Y-%m-01')) LIMIT 1"
        );
        $statement->execute(array_merge($params, [
            Srv_estatusEnum::FINALIZADA->value, Srv_accionEnum::CERRAR->value,
        ]));
        $closed = $statement->fetch(PDO::FETCH_ASSOC);
        return [
            'por_estatus' => $counts,
            'abiertas' => array_sum($counts) - $counts[Srv_estatusEnum::FINALIZADA->value]
                - $counts[Srv_estatusEnum::CANCELADA->value],
            'finalizadas_mes' => (int)$closed['total'],
        ];
    }

    public function addHistory(
        int $id,
        Srv_accionEnum $action,
        ?Srv_estatusEnum $previous,
        Srv_estatusEnum $next,
        ?string $comment,
        int $userId
    ): int {
        return (int)parent::insert(
            "INSERT INTO {$this->historyTable}
                (idorden, accion, estatus_anterior, estatus_nuevo, comentario, created_by)
             VALUES (?, ?, ?, ?, ?, ?)",
            [(int)$id, $action->value, $previous?->value, $next->value, $comment, (int)$userId]
        );
    }

    public function captureAuthor(int $userId): string
    {
        $row = $this->select("SELECT CONCAT(nombres, ' ', apellidos) AS nombre FROM usuarios WHERE idusuario = ? LIMIT 1", [$userId]);
        return $row['nombre'] ?? (string)$userId;
    }

    public function getHistory(int $id, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min(500, (int)$limit));
        $offset = max(0, (int)$offset);
        $statement = $this->getConexion()->prepare(
            "SELECT h.*, CONCAT(u.nombres, ' ', u.apellidos) AS usuario FROM {$this->historyTable} h
             LEFT JOIN usuarios u ON u.idusuario = h.created_by
             WHERE h.idorden = ? AND h.estado != 0
             ORDER BY h.created_at, h.idhistorial LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute([(int)$id]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Columnas y operadores fijos; los valores de filtros siempre son parámetros. */
    private function buildFilters(array $filters): array
    {
        $conditions = ['o.estado != 0'];
        $params = [];
        foreach (['idorden', 'usuarioid', 'plantaid', 'responsableid'] as $column) {
            if (array_key_exists($column, $filters)) {
                $conditions[] = "o.{$column} = ?";
                $params[] = (int)$filters[$column];
            }
        }
        foreach (['estatus', 'tipo_servicio', 'vin', 'folio'] as $column) {
            if (isset($filters[$column]) && $filters[$column] !== '') {
                $conditions[] = "o.{$column} = ?";
                $value = $filters[$column];
                $params[] = $value instanceof BackedEnum ? $value->value : $value;
            }
        }
        foreach (['fecha_desde' => '>=', 'fecha_hasta' => '<'] as $key => $operator) {
            if (isset($filters[$key]) && $filters[$key] !== '') {
                $conditions[] = $key === 'fecha_hasta'
                    ? "o.created_at {$operator} DATE_ADD(?, INTERVAL 1 DAY)" : "o.created_at {$operator} ?";
                $params[] = $filters[$key];
            }
        }
        return [implode(' AND ', $conditions), $params];
    }
}
