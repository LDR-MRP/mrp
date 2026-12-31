<?php

class Srv_costoRealModel extends Mysql
{
    public function filters(array $scope): array
    {
        $where = '';
        $params = [];
        foreach (['plantaid', 'usuarioid', 'responsableid'] as $column) {
            if (isset($scope[$column])) {
                $where .= " AND $column = ?";
                $params[] = (int)$scope[$column];
            }
        }
        $plantSql = 'SELECT p.idplanta AS id, p.nombre_planta AS nombre FROM mrp_planta p WHERE p.estado != 0';
        if (isset($scope['plantaid'])) {
            $plantSql .= ' AND p.idplanta = ?';
        } elseif ($scope !== []) {
            $plantSql .= " AND p.idplanta IN (SELECT plantaid FROM srv_tra_ordenes WHERE estado != 0 $where)";
        }
        $plants = $this->select_all($plantSql . ' ORDER BY p.nombre_planta, p.idplanta', $params);
        $models = $this->select_all("SELECT DISTINCT vin_modelo FROM srv_tra_ordenes
            WHERE estado != 0 AND vin_modelo IS NOT NULL $where ORDER BY vin_modelo", $params);
        return [
            'plantas' => array_map(static fn(array $plant) => [
                'id' => (int)$plant['id'], 'nombre' => $plant['nombre'],
            ], $plants),
            'modelos' => array_column($models, 'vin_modelo'),
            'tipos' => $this->select_all('SELECT idtipo_servicio AS id, clave, nombre
                FROM srv_cat_tipos_servicio WHERE estado != 0 ORDER BY nombre', []),
        ];
    }

    public function hasType(string $key): bool
    {
        return (bool)$this->select('SELECT idtipo_servicio FROM srv_cat_tipos_servicio
            WHERE clave = ? AND estado != 0 LIMIT 1', [$key]);
    }

    public function databaseZone(): DateTimeZone
    {
        $row = $this->select('SELECT TIMEDIFF(NOW(), UTC_TIMESTAMP()) AS desfase', []);
        if (!preg_match('/^(-?)(\d{2}:\d{2}):00$/D', $row['desfase'] ?? '', $match)) {
            throw new RuntimeException('Desfase de la base de datos inválido.');
        }
        return new DateTimeZone(($match[1] ?: '+') . $match[2]);
    }

    public function orders(array $filters, int $after, int $limit): array
    {
        $closed = Srv_estatusEnum::FINALIZADA->value;
        $cancelled = Srv_estatusEnum::CANCELADA->value;
        $conditions = ['o.estado != 0', 'o.idorden > ?', 'o.estatus IN (?, ?)',
            'h.created_at >= ?', 'h.created_at < ?'];
        $params = [Srv_accionEnum::CERRAR->value, Srv_accionEnum::CANCELAR->value,
            $after, $closed, $cancelled, $filters['desde'], $filters['hasta']];
        if (!$filters['incluir_canceladas']) {
            $conditions[] = 'o.estatus = ?';
            $params[] = $closed;
        }
        foreach (['plantaid' => 'plantaid', 'usuarioid' => 'usuarioid', 'responsableid' => 'responsableid',
            'tipo_servicio' => 'tipo_servicio', 'modelo' => 'vin_modelo'] as $key => $column) {
            if (isset($filters[$key])) {
                $conditions[] = "o.$column = ?";
                $params[] = $filters[$key];
            }
        }
        if ($filters['sin_modelo']) {
            $conditions[] = 'o.vin_modelo IS NULL';
        }
        $where = implode(' AND ', $conditions);
        // La última acción terminal se elige antes del filtro de fechas, incluso si hubo un cierre anterior.
        return $this->select_all("SELECT o.idorden, o.folio, o.vin, o.estatus, o.materiales_historicos,
                o.vin_modelo, o.tipo_servicio, s.idtipo_servicio, s.nombre AS tipo_nombre, h.created_at AS fecha
            FROM srv_tra_ordenes o
            JOIN (
                SELECT idorden, estatus_nuevo, MAX(created_at) AS created_at
                FROM srv_tra_historial
                WHERE estado != 0 AND accion IN (?, ?)
                GROUP BY idorden, estatus_nuevo
            ) h ON h.idorden = o.idorden AND h.estatus_nuevo = o.estatus
            LEFT JOIN srv_cat_tipos_servicio s ON s.clave = o.tipo_servicio
            WHERE $where ORDER BY o.idorden LIMIT " . (int)$limit, $params);
    }

    public function consumption(array $ids): array
    {
        $marks = $this->marks($ids);
        return $this->select_all("SELECT d.idorden, SUM(-l.importe) AS importe_real
            FROM srv_tra_alm_documentos d
            JOIN srv_tra_alm_lineas l ON l.iddocumento = d.iddocumento AND l.tipo = d.tipo
            WHERE d.idorden IN ($marks) AND d.tipo IN ('salida_ot', 'devolucion_ot')
            GROUP BY d.idorden", $ids);
    }

    public function historicalMaterials(array $ids): array
    {
        $marks = $this->marks($ids);
        // calculate() conserva la escala de cada producto y redondea al final de la OT.
        return $this->select_all("SELECT idorden, cantidad_consumida, costo_unitario_real
            FROM srv_tra_materiales WHERE estado != 0 AND idorden IN ($marks) ORDER BY idorden", $ids);
    }

    public function suppliers(array $ids): array
    {
        $marks = $this->marks($ids);
        return $this->select_all("SELECT idorden, tipo_ejecutor, SUM(costo_real) AS costo_real
            FROM srv_tra_actividades WHERE estado != 0 AND tipo_ejecutor = 'proveedor'
                AND idorden IN ($marks) GROUP BY idorden, tipo_ejecutor", $ids);
    }

    public function labor(array $ids): array
    {
        $marks = $this->marks($ids);
        return $this->select_all("SELECT a.idorden, a.idactividad, a.tipo_ejecutor,
                a.costo_real, a.horas_reales, COUNT(t.idtramo) AS tramos
            FROM srv_tra_actividades a
            LEFT JOIN srv_tra_tramos t ON t.idactividad = a.idactividad AND t.estado != 0
            WHERE a.idorden IN ($marks) AND a.estado != 0 AND a.tipo_ejecutor = 'tecnico'
            GROUP BY a.idorden, a.idactividad, a.tipo_ejecutor, a.costo_real, a.horas_reales
            ORDER BY a.idorden, a.idactividad", $ids);
    }

    public function approvedOvertime(array $ids): array
    {
        $marks = $this->marks($ids);
        return $this->select_all('SELECT a.idorden, a.idactividad, a.tarifa_hora, t.factor_extra,
                SUM(' . Srv_tramoModel::SEGUNDOS . ') AS segundos
            FROM srv_tra_tramos t
            INNER JOIN srv_tra_actividades a ON a.idactividad = t.idactividad AND a.idorden = t.idorden
            ' . Srv_tramoModel::VIGENTE . "
            WHERE a.idorden IN ($marks) AND a.estado != 0 AND a.tipo_ejecutor = 'tecnico' AND t.estado != 0
              AND " . Srv_tramoModel::EXTRA_APROBADA . '
            GROUP BY a.idorden, a.idactividad, a.tarifa_hora, t.factor_extra', $ids);
    }

    private function marks(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
