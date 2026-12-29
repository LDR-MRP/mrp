<?php

class Srv_alcanceModel extends Mysql
{
    protected string $activityTable = 'srv_tra_actividades';
    protected string $materialTable = 'srv_tra_materiales';
    protected string $fieldTable = 'srv_tra_actividad_campos';
    private const ACTIVITY_FIELDS = [
        'origen', 'descripcion', 'horas_estimadas', 'costo_estimado', 'tecnicoid',
        'fecha_inicio', 'fecha_fin', 'horas_reales', 'costo_real', 'observaciones',
        'estatus_autorizacion', 'resuelto_por', 'fecha_resolucion', 'estado',
        'tarifa_hora', 'idhistorial_tarifa', 'tarifa_asignada_at',
        'tipo_ejecutor', 'idproveedor_mrp', 'proveedor_razon_social', 'proveedor_rfc',
    ];
    private const MATERIAL_FIELDS = [
        'idactividad', 'idinsumo', 'descripcion', 'unidad', 'cantidad_estimada', 'cantidad_consumida',
        'costo_unitario_estimado', 'costo_unitario_real', 'estado',
    ];

    public function __construct()
    {
        parent::__construct();
    }

    public function getActivities(int $orderId, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min(500, (int)$limit));
        $offset = max(0, (int)$offset);
        $statement = $this->getConexion()->prepare(
            "SELECT a.*, CONCAT(u.nombres, ' ', u.apellidos) AS tecnico FROM {$this->activityTable} a
             LEFT JOIN usuarios u ON u.idusuario = a.tecnicoid
             WHERE a.idorden = ? AND a.estado != 0 ORDER BY a.idactividad LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute([(int)$orderId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getActivity(int $orderId, int $activityId): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->activityTable} WHERE idorden = ? AND idactividad = ? AND estado != 0 LIMIT 1"
        );
        $statement->execute([(int)$orderId, (int)$activityId]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    public function getMaterials(int $orderId, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min(500, (int)$limit));
        $offset = max(0, (int)$offset);
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->materialTable} WHERE idorden = ? AND estado != 0
             ORDER BY idmaterial LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute([(int)$orderId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function inventoryEstimate(int $supply, int $plant): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT i.idinsumo, i.descripcion, u.clave AS unidad
             FROM srv_cat_insumos i JOIN srv_cat_unidades u ON u.idunidad = i.idunidad
             WHERE i.idinsumo = ? AND i.estado = 2 LIMIT 1 LOCK IN SHARE MODE"
        );
        $statement->execute([$supply]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }
        $statement = $this->getConexion()->prepare(
            "SELECT COALESCE(SUM(e.cantidad), 0) AS cantidad_planta,
                    COALESCE(SUM(e.valor_total), 0) AS valor_planta
             FROM srv_tra_existencias e
             JOIN srv_cat_almacenes a ON a.idalmacen = e.idalmacen
             WHERE e.idinsumo = ? AND a.plantaid = ? LIMIT 1"
        );
        $statement->execute([$supply, $plant]);
        return $row + $statement->fetch(PDO::FETCH_ASSOC);
    }

    public function getConsumption(int $orderId, int $limit = 100, int $offset = 0, bool $lock = false): array
    {
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);
        $query = "SELECT l.idinsumo, i.descripcion, u.clave AS unidad,
                    SUM(-l.cantidad_base) AS cantidad_real, SUM(-l.importe) AS importe_real
             FROM srv_tra_alm_documentos d
             JOIN srv_tra_alm_lineas l ON l.iddocumento = d.iddocumento AND l.tipo = d.tipo
             JOIN srv_cat_insumos i ON i.idinsumo = l.idinsumo
             JOIN srv_cat_unidades u ON u.idunidad = i.idunidad
             WHERE d.idorden = ? AND d.tipo IN ('salida_ot', 'devolucion_ot')
             GROUP BY l.idinsumo, i.descripcion, u.clave";
        // Bloqueo en el bloque que lee el kárdex; la paginación se aplica al resultado agrupado.
        if ($lock) {
            $query = "SELECT * FROM ({$query} LOCK IN SHARE MODE) AS consumo";
        }
        $statement = $this->getConexion()->prepare(
            "{$query} ORDER BY idinsumo LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute([$orderId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Solo de actividades vigentes: las reemplazadas por otro alcance conservan los suyos como historial. */
    public function getFieldValues(int $orderId, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min(500, (int)$limit));
        $offset = max(0, (int)$offset);
        $statement = $this->getConexion()->prepare(
            "SELECT v.idactividad, v.clave, v.etiqueta, v.tipo_dato, v.valor, v.idopcion FROM {$this->fieldTable} v
             INNER JOIN {$this->activityTable} a ON a.idactividad = v.idactividad
             WHERE a.idorden = ? AND a.estado != 0 AND v.estado != 0
             ORDER BY v.idvalor LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute([(int)$orderId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** $row proviene de Srv_camposService::rows(). */
    public function insertFieldValue(int $activityId, array $row, int $userId): int
    {
        return (int)parent::insert(
            "INSERT INTO {$this->fieldTable}
                (idactividad, idcampo, idopcion, clave, etiqueta, tipo_dato, valor, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [(int)$activityId, (int)$row['idcampo'], isset($row['idopcion']) ? (int)$row['idopcion'] : null,
                $row['clave'], $row['etiqueta'], $row['tipo_dato'], $row['valor'], (int)$userId]
        );
    }

    public function insertActivity(int $orderId, array $data, int $userId): int
    {
        return $this->insertRow($this->activityTable, self::ACTIVITY_FIELDS, $orderId, $data, $userId);
    }

    public function insertMaterial(int $orderId, array $data, int $userId): int
    {
        return $this->insertRow($this->materialTable, self::MATERIAL_FIELDS, $orderId, $data, $userId);
    }

    public function updateActivity(int $orderId, int $activityId, array $data, int $userId): bool
    {
        return $this->updateRow(
            $this->activityTable, 'idactividad', self::ACTIVITY_FIELDS, $orderId, $activityId, $data, $userId
        );
    }

    public function updateMaterial(int $orderId, int $materialId, array $data, int $userId): bool
    {
        return $this->updateRow(
            $this->materialTable, 'idmaterial', self::MATERIAL_FIELDS, $orderId, $materialId, $data, $userId
        );
    }

    public function resolveExtra(int $orderId, int $activityId, bool $approved, int $userId): bool
    {
        return (bool)$this->update(
            "UPDATE {$this->activityTable}
             SET estatus_autorizacion = ?, resuelto_por = ?, fecha_resolucion = NOW(),
                 updated_by = ?, updated_at = NOW()
             WHERE idorden = ? AND idactividad = ? AND origen = 'adicional'
                 AND estatus_autorizacion = 'pendiente' AND estado != 0",
            [$approved ? 'autorizada' : 'no_autorizada', $userId, $userId, $orderId, $activityId]
        );
    }

    /** Lista fija de columnas, compartida por inserción y actualización. */
    private function rowData(array $fields, array $data): array
    {
        $values = array_intersect_key($data, array_flip($fields));
        foreach (['tecnicoid', 'resuelto_por', 'idactividad', 'idinsumo', 'estado'] as $key) {
            if (isset($values[$key])) {
                $values[$key] = (int)$values[$key];
            }
        }
        return $values;
    }

    private function insertRow(string $table, array $fields, int $orderId, array $data, int $userId): int
    {
        $values = $this->rowData($fields, $data);
        $values['idorden'] = (int)$orderId;
        $values['created_by'] = (int)$userId;
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        return (int)parent::insert("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})", array_values($values));
    }

    private function updateRow(
        string $table, string $primaryKey, array $fields, int $orderId, int $id, array $data, int $userId
    ): bool {
        $values = $this->rowData($fields, $data);
        $values['updated_by'] = (int)$userId;
        $assignments = implode(', ', array_map(static fn(string $key): string => "{$key} = ?", array_keys($values)));
        return (bool)$this->update(
            "UPDATE {$table} SET {$assignments}, updated_at = NOW() WHERE idorden = ? AND {$primaryKey} = ? AND estado != 0",
            array_merge(array_values($values), [(int)$orderId, (int)$id])
        );
    }
}
