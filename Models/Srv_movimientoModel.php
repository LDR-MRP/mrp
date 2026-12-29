<?php

class Srv_movimientoModel extends Mysql
{
    use Auditable;

    public function getTableName(): string { return 'srv_tra_alm_documentos'; }

    public function catalog(string $name, int $id, bool $lock = false): array|false
    {
        [$table, $key] = match ($name) {
            'almacen' => ['srv_cat_almacenes', 'idalmacen'],
            'insumo' => ['srv_cat_insumos', 'idinsumo'],
            'unidad' => ['srv_cat_unidades', 'idunidad'],
            'centro' => ['srv_cat_centros_consumo', 'idcentro'],
            'motivo' => ['srv_cat_motivos_movimiento', 'idmotivo'],
        };
        return $this->select("SELECT * FROM $table WHERE $key = ? LIMIT 1" . ($lock ? ' LOCK IN SHARE MODE' : ''), [$id]);
    }

    public function activeReceiver(int $id): bool
    {
        return (bool)$this->select('SELECT idusuario FROM usuarios WHERE idusuario = ? AND status = 1 LIMIT 1 LOCK IN SHARE MODE', [$id]);
    }

    public function lockOrder(int $id): array|false
    {
        return $this->order($id, true);
    }

    public function order(int $id, bool $lock = false): array|false
    {
        return $this->select('SELECT idorden, plantaid, usuarioid, estatus, materiales_historicos, folio FROM srv_tra_ordenes WHERE idorden = ? AND estado != 0 LIMIT 1'
            . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    /** Se agregan los dos orígenes por separado para que las partidas no multipliquen los movimientos. */
    private function supplyBalanceSql(string $where): string
    {
        return "WITH orders_in_scope AS (
            SELECT o.idorden, o.plantaid, o.folio, o.estatus, o.fecha_compromiso
            FROM srv_tra_ordenes o WHERE o.estado != 0 AND o.materiales_historicos = 0 $where
        ), quantities AS (
            SELECT m.idorden, m.idinsumo, SUM(m.cantidad_estimada) AS estimated, 0 AS delivered, 0 AS returned
            FROM srv_tra_materiales m JOIN orders_in_scope o ON o.idorden = m.idorden
            LEFT JOIN srv_tra_actividades a ON a.idactividad = m.idactividad AND a.idorden = m.idorden
            WHERE m.estado != 0 AND m.idinsumo IS NOT NULL AND (m.idactividad IS NULL OR
                (a.estado != 0 AND (a.origen = 'original' OR a.estatus_autorizacion = 'autorizada')))
            GROUP BY m.idorden, m.idinsumo
            UNION ALL
            SELECT d.idorden, l.idinsumo, 0, SUM(CASE WHEN l.tipo = 'salida_ot' THEN -l.cantidad_base ELSE 0 END),
                SUM(CASE WHEN l.tipo = 'devolucion_ot' THEN l.cantidad_base ELSE 0 END)
            FROM srv_tra_alm_documentos d JOIN orders_in_scope o ON o.idorden = d.idorden
            JOIN srv_tra_alm_lineas l ON l.iddocumento = d.iddocumento AND l.tipo = d.tipo
            WHERE d.tipo IN ('salida_ot', 'devolucion_ot')
            GROUP BY d.idorden, l.idinsumo
        ), balances AS (
            SELECT idorden, idinsumo, SUM(estimated) AS cantidad_estimada, SUM(delivered) AS cantidad_entregada,
                SUM(returned) AS cantidad_devuelta FROM quantities GROUP BY idorden, idinsumo
        )";
    }

    public function supplyBalance(int $order): array
    {
        return $this->select_all($this->supplyBalanceSql('AND o.idorden = ?') . "
            SELECT b.*, s.clave, s.descripcion, s.idunidad, s.variacion_pct, s.estado,
                u.clave AS unidad, u.decimales AS decimales_unidad
            FROM balances b JOIN srv_cat_insumos s ON s.idinsumo = b.idinsumo
            JOIN srv_cat_unidades u ON u.idunidad = s.idunidad ORDER BY b.idinsumo", [$order]);
    }

    public function pendingSupplyOrders(array $filters): array
    {
        $statuses = match ($filters['modo']) {
            'surtir' => ['autorizada', 'en_proceso'],
            'adicional' => ['adicional_por_autorizar'],
            'devolver' => ['autorizada', 'en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'cancelada'],
        };
        $params = $statuses;
        $where = ' AND o.estatus IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')';
        foreach ([$filters['plant_scope'], $filters['order_scope'], $filters] as $scope) {
            foreach (['plantaid', 'idorden', 'usuarioid'] as $field) {
                if (isset($scope[$field])) {
                    $where .= " AND o.$field = ?";
                    $params[] = (int)$scope[$field];
                }
            }
        }
        if (isset($filters['folio'])) {
            $where .= ' AND o.folio = ?';
            $params[] = $filters['folio'];
        }
        if (isset($filters['cursor'])) {
            $where .= ' AND o.idorden < ?';
            $params[] = (int)$filters['cursor'];
        }
        $condition = $filters['modo'] === 'devolver' ? 'b.cantidad_entregada > b.cantidad_devuelta'
            : 'b.cantidad_estimada > b.cantidad_entregada - b.cantidad_devuelta';
        $limit = max(1, min(500, (int)($filters['limit'] ?? 50)));
        $fetch = $limit + 1;
        $items = $this->select_all($this->supplyBalanceSql($where) . "
            SELECT o.* FROM orders_in_scope o WHERE EXISTS (SELECT 1 FROM balances b WHERE b.idorden = o.idorden AND $condition)
            ORDER BY o.idorden DESC LIMIT $fetch", $params);
        $next = null;
        if (count($items) > $limit) {
            array_pop($items);
            $next = (int)end($items)['idorden'];
        }
        return ['items' => $items, 'next_cursor' => $next];
    }

    // Consultar después de bloquear la OT, dentro de la misma transacción.
    public function returnOrigin(int $line, int $order, int $warehouse, int $supply): array|false
    {
        return $this->select(
            "SELECT l.cantidad_base, l.costo_unitario_base, l.importe,
                    COALESCE(SUM(r.cantidad_base), 0) AS cantidad_devuelta,
                    COALESCE(SUM(r.importe), 0) AS importe_devuelto
             FROM srv_tra_alm_lineas l
             JOIN srv_tra_alm_documentos d ON d.iddocumento = l.iddocumento
             LEFT JOIN srv_tra_alm_lineas r ON r.idlinea_origen = l.idlinea AND r.tipo = 'devolucion_ot'
             WHERE l.idlinea = ? AND d.idorden = ? AND l.idalmacen = ? AND l.idinsumo = ?
               AND d.tipo = 'salida_ot' AND l.tipo = 'salida_ot'
             GROUP BY l.idlinea, l.cantidad_base, l.costo_unitario_base, l.importe
             LIMIT 1 LOCK IN SHARE MODE",
            [$line, $order, $warehouse, $supply]
        );
    }

    public function orderOutputs(int $order): array
    {
        return $this->select_all("SELECT l.idlinea, d.iddocumento, d.folio, l.idalmacen, a.nombre AS almacen,
                   l.idinsumo, s.clave, s.descripcion, s.idunidad, u.clave AS unidad,
                   u.decimales AS decimales_unidad, -l.cantidad_base AS cantidad_salida,
                   COALESCE((SELECT SUM(r.cantidad_base) FROM srv_tra_alm_lineas r
                             WHERE r.idlinea_origen = l.idlinea AND r.tipo = 'devolucion_ot'), 0) AS cantidad_devuelta,
                   l.costo_unitario_base
            FROM srv_tra_alm_lineas l
            JOIN srv_tra_alm_documentos d ON d.iddocumento = l.iddocumento
            JOIN srv_tra_ordenes o ON o.idorden = d.idorden
            JOIN srv_cat_almacenes a ON a.idalmacen = l.idalmacen
            JOIN srv_cat_insumos s ON s.idinsumo = l.idinsumo
            JOIN srv_cat_unidades u ON u.idunidad = s.idunidad
            WHERE d.idorden = ? AND o.estado != 0 AND o.materiales_historicos = 0
              AND d.plantaid = o.plantaid AND a.plantaid = o.plantaid
              AND d.tipo = 'salida_ot' AND l.tipo = 'salida_ot'
            ORDER BY l.idlinea DESC", [$order]);
    }

    public function conversion(int $supply, int $unit): array|false
    {
        return $this->select('SELECT factor, estado FROM srv_cat_insumo_conversiones WHERE idinsumo = ? AND idunidad = ? LIMIT 1 LOCK IN SHARE MODE', [$supply, $unit]);
    }

    public function variationThreshold(?string $fallback = null, bool $lock = true): string
    {
        $row = $this->select('SELECT valor FROM srv_cat_parametros WHERE clave = ? LIMIT 1' . ($lock ? ' LOCK IN SHARE MODE' : ''), ['SRV_ALMACEN_VARIACION_PCT']);
        if (!$row) {
            if ($fallback !== null) return $fallback;
            throw new RuntimeException('Falta parámetro de variación.');
        }
        return $row['valor'];
    }

    public function byUuid(string $uuid): array|false
    {
        return $this->select("SELECT d.*, a.nombre AS almacen, destino.nombre AS almacen_destino,
                   CONCAT(t.nombres, ' ', t.apellidos) AS tecnico,
                   CONCAT(u.nombres, ' ', u.apellidos) AS registrado_por,
                   rev.iddocumento AS iddocumento_reverso
            FROM srv_tra_alm_documentos d
            JOIN srv_cat_almacenes a ON a.idalmacen = d.idalmacen
            LEFT JOIN srv_cat_almacenes destino ON destino.idalmacen = d.idalmacen_destino
            LEFT JOIN usuarios t ON t.idusuario = d.idtecnico
            LEFT JOIN usuarios u ON u.idusuario = d.created_by
            LEFT JOIN srv_tra_alm_documentos rev ON rev.iddocumento_revertido = d.iddocumento
            WHERE d.operacion_uuid = ? LIMIT 1", [$uuid]);
    }

    public function document(int $id): array|false
    {
        return $this->select("SELECT d.*, a.nombre AS almacen, destino.nombre AS almacen_destino,
                   CONCAT(t.nombres, ' ', t.apellidos) AS tecnico,
                   CONCAT(u.nombres, ' ', u.apellidos) AS registrado_por,
                   rev.iddocumento AS iddocumento_reverso
            FROM srv_tra_alm_documentos d
            JOIN srv_cat_almacenes a ON a.idalmacen = d.idalmacen
            LEFT JOIN srv_cat_almacenes destino ON destino.idalmacen = d.idalmacen_destino
            LEFT JOIN usuarios t ON t.idusuario = d.idtecnico
            LEFT JOIN usuarios u ON u.idusuario = d.created_by
            LEFT JOIN srv_tra_alm_documentos rev ON rev.iddocumento_revertido = d.iddocumento
            WHERE d.iddocumento = ? LIMIT 1", [$id]);
    }

    public function lines(int $id): array
    {
        return $this->select_all('SELECT l.*, s.clave, s.descripcion, u.clave AS unidad,
                   captura.clave AS unidad_capturada, u.decimales AS decimales_unidad,
                   captura.decimales AS decimales_unidad_capturada, a.nombre AS almacen
            FROM srv_tra_alm_lineas l
            JOIN srv_cat_insumos s ON s.idinsumo = l.idinsumo
            JOIN srv_cat_unidades u ON u.idunidad = s.idunidad
            JOIN srv_cat_unidades captura ON captura.idunidad = l.idunidad_capturada
            JOIN srv_cat_almacenes a ON a.idalmacen = l.idalmacen
            WHERE l.iddocumento = ? ORDER BY l.idlinea', [$id]);
    }

    public function listDocuments(array $filters): array
    {
        $conditions = ['1 = 1'];
        $params = [];
        if (isset($filters['idalmacen'])) {
            $conditions[] = '(d.idalmacen = ? OR d.idalmacen_destino = ?)';
            $params[] = (int)$filters['idalmacen'];
            $params[] = (int)$filters['idalmacen'];
        }
        if (isset($filters['idinsumo'])) {
            $condition = 'EXISTS (SELECT 1 FROM srv_tra_alm_lineas l WHERE l.iddocumento = d.iddocumento AND l.idinsumo = ?';
            $params[] = (int)$filters['idinsumo'];
            if (isset($filters['idalmacen'])) {
                $condition .= ' AND l.idalmacen = ?';
                $params[] = (int)$filters['idalmacen'];
            }
            $conditions[] = $condition . ')';
        }
        if (isset($filters['tipo'])) {
            if ($filters['tipo'] === 'reverso') {
                $conditions[] = "d.serie = 'R'";
            } else {
                $conditions[] = 'd.tipo = ?';
                $params[] = $filters['tipo'];
            }
        }
        if (isset($filters['fecha_desde'])) {
            $conditions[] = 'd.created_at >= ?';
            $params[] = $filters['fecha_desde'];
        }
        if (isset($filters['fecha_hasta'])) {
            $conditions[] = 'd.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
            $params[] = $filters['fecha_hasta'];
        }
        $from = 'FROM srv_tra_alm_documentos d WHERE ' . implode(' AND ', $conditions)
            . $this->documentScope($filters, $params);
        $after = '';
        $afterParams = [];
        if (isset($filters['cursor'])) {
            $after = ' AND (d.created_at < ? OR (d.created_at = ? AND d.iddocumento < ?))';
            $afterParams = [$filters['cursor_fecha'], $filters['cursor_fecha'], (int)$filters['cursor']];
        }
        return $this->page('d.*', $from, $params, 'd.created_at DESC, d.iddocumento DESC', 'iddocumento', $filters, $after, $afterParams);
    }

    public function stock(int $warehouse): array
    {
        return $this->select_all('SELECT s.idinsumo, s.clave, s.descripcion, s.estado AS estado_insumo,
                   s.idunidad, u.clave AS unidad, u.decimales AS decimales_unidad, COALESCE(e.cantidad, 0.0000) AS cantidad,
                   COALESCE(e.valor_total, 0.00) AS valor_total, n.minimo, n.punto_reorden, n.maximo
            FROM srv_cat_insumos s
            JOIN srv_cat_unidades u ON u.idunidad = s.idunidad
            LEFT JOIN srv_tra_existencias e ON e.idinsumo = s.idinsumo AND e.idalmacen = ?
            LEFT JOIN srv_cat_niveles_inventario n ON n.idinsumo = s.idinsumo AND n.idalmacen = ? AND n.estado = 2
            WHERE e.idinsumo IS NOT NULL OR n.idinsumo IS NOT NULL
            ORDER BY s.descripcion, s.idinsumo', [$warehouse, $warehouse]);
    }

    public function kardex(int $warehouse, int $supply, array $filters): array
    {
        $from = 'FROM srv_tra_alm_lineas l JOIN srv_tra_alm_documentos d ON d.iddocumento = l.iddocumento
                 JOIN srv_cat_insumos s ON s.idinsumo = l.idinsumo
                 JOIN srv_cat_unidades u ON u.idunidad = s.idunidad
                 JOIN srv_cat_unidades captura ON captura.idunidad = l.idunidad_capturada
                 JOIN srv_cat_almacenes a ON a.idalmacen = l.idalmacen
                 JOIN srv_cat_almacenes origen ON origen.idalmacen = d.idalmacen
                 LEFT JOIN srv_cat_almacenes destino ON destino.idalmacen = d.idalmacen_destino
                 WHERE l.idalmacen = ? AND l.idinsumo = ?';
        $params = [$warehouse, $supply];
        $from .= $this->documentScope($filters, $params);
        $after = isset($filters['cursor']) ? ' AND l.idlinea < ?' : '';
        $afterParams = isset($filters['cursor']) ? [(int)$filters['cursor']] : [];
        return $this->page('l.*, d.folio, d.serie, d.tipo AS tipo_documento, d.created_at, d.iddocumento_revertido,
            s.clave, s.descripcion, u.clave AS unidad, captura.clave AS unidad_capturada,
            u.decimales AS decimales_unidad, captura.decimales AS decimales_unidad_capturada,
            a.nombre AS almacen, origen.nombre AS almacen_origen, destino.nombre AS almacen_destino',
            $from, $params, 'l.idlinea DESC', 'idlinea', $filters, $after, $afterParams);
    }

    /** Mismos filtros de OT que Srv_ordenesService, antes del cursor y del conteo. */
    private function documentScope(array $filters, array &$params): string
    {
        $where = '';
        if (isset($filters['plant_scope']['plantaid'])) {
            $where .= ' AND d.plantaid = ?';
            $params[] = $filters['plant_scope']['plantaid'];
        }
        if (isset($filters['order_scope'])) {
            $where .= ' AND (d.idorden IS NULL OR EXISTS (SELECT 1 FROM srv_tra_ordenes o'
                . ' WHERE o.idorden = d.idorden AND o.estado != 0 AND o.plantaid = d.plantaid';
            foreach (['idorden', 'plantaid', 'usuarioid'] as $field) {
                if (isset($filters['order_scope'][$field])) {
                    $where .= " AND o.$field = ?";
                    $params[] = $filters['order_scope'][$field];
                }
            }
            $where .= '))';
        }
        return $where;
    }

    private function page(string $columns, string $from, array $params, string $order, string $key, array $filters, string $after, array $afterParams): array
    {
        $limit = max(1, min(500, (int)($filters['limit'] ?? 50)));
        $fetch = $limit + 1;
        $items = $this->select_all("SELECT $columns $from$after ORDER BY $order LIMIT $fetch", [...$params, ...$afterParams]);
        $next = null;
        if (count($items) > $limit) {
            array_pop($items);
            $next = (int)end($items)[$key];
        }
        $result = ['items' => $items, 'next_cursor' => $next];
        if ($filters['con_total'] ?? false) {
            $total = $this->select("SELECT COUNT(*) AS total $from LIMIT 1", $params);
            $result['total'] = (int)$total['total'];
        }
        return $result;
    }

    public function nextFolio(int $plant, string $series, int $actor): int
    {
        if ($this->update('INSERT INTO srv_tra_alm_folios (plantaid, serie, created_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE consecutivo = consecutivo', [$plant, $series, $actor]) === false) {
            throw new RuntimeException('No se pudo crear contador.');
        }
        $row = $this->select('SELECT consecutivo FROM srv_tra_alm_folios WHERE plantaid = ? AND serie = ? LIMIT 1 FOR UPDATE', [$plant, $series]);
        if (!$row) {
            throw new RuntimeException('No se pudo bloquear contador.');
        }
        $next = (int)$row['consecutivo'] + 1;
        if (!$this->update('UPDATE srv_tra_alm_folios SET consecutivo = ?, updated_by = ?, updated_at = NOW() WHERE plantaid = ? AND serie = ?', [$next, $actor, $plant, $series])) {
            throw new RuntimeException('No se pudo incrementar contador.');
        }
        return $next;
    }

    public function lockStock(int $warehouse, int $supply, int $actor): array
    {
        if ($this->update('INSERT INTO srv_tra_existencias (idalmacen, idinsumo, created_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE cantidad = cantidad', [$warehouse, $supply, $actor]) === false) {
            throw new RuntimeException('No se pudo crear existencia.');
        }
        $row = $this->select('SELECT cantidad, valor_total FROM srv_tra_existencias WHERE idalmacen = ? AND idinsumo = ? LIMIT 1 FOR UPDATE', [$warehouse, $supply]);
        if (!$row) {
            throw new RuntimeException('No se pudo bloquear existencia.');
        }
        return $row;
    }

    public function hasLaterLines(int $warehouse, int $supply, int $after = 0): bool
    {
        return (bool)$this->select('SELECT idlinea FROM srv_tra_alm_lineas WHERE idalmacen = ? AND idinsumo = ? AND idlinea > ? LIMIT 1 FOR UPDATE', [$warehouse, $supply, $after]);
    }

    public function createDocument(array $row): int
    {
        return $this->insertRow('srv_tra_alm_documentos', $row, ['plantaid', 'serie', 'consecutivo', 'folio', 'operacion_uuid', 'tipo', 'idalmacen', 'idalmacen_destino', 'idorden', 'idcentro', 'idtecnico', 'idproveedor_mrp', 'proveedor', 'referencia', 'idmotivo', 'motivo_texto', 'iddocumento_revertido', 'created_by']);
    }

    public function createLine(int $document, array $row): int
    {
        return $this->insertRow('srv_tra_alm_lineas', ['iddocumento' => $document] + $row, ['iddocumento', 'idalmacen', 'idinsumo', 'tipo', 'cantidad_base', 'costo_unitario_base', 'importe', 'cantidad_capturada', 'idunidad_capturada', 'factor_usado', 'idlinea_origen', 'existencia_resultante', 'valor_resultante', 'promedio_resultante', 'umbral_variacion_pct', 'alerta_variacion_confirmada']);
    }

    public function updateStock(array $line, int $actor): bool
    {
        return $this->update('UPDATE srv_tra_existencias SET cantidad = ?, valor_total = ?, updated_by = ?, updated_at = NOW() WHERE idalmacen = ? AND idinsumo = ?', [$line['existencia_resultante'], $line['valor_resultante'], $actor, $line['idalmacen'], $line['idinsumo']]);
    }

    public function audit(int $id, int $actor, string $folio): bool
    {
        return $this->logAudit($id, AuditAction::CREATED, $folio, $actor);
    }

    private function insertRow(string $table, array $row, array $columns): int
    {
        $values = array_map(static fn($key) => $row[$key] ?? null, $columns);
        return (int)$this->insert('INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', $values);
    }
}
