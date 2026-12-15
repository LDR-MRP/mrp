<?php
class Inv_recepcionModel extends Mysql
{
    /**
     * Estatus de OC que pueden recibirse en almacén.
     * - en_transito: Compras la marcó en tránsito.
     * - recibida_parcial: ya tiene al menos una recepción parcial.
     * Al completar la recepción la OC pasa a 'recibida'; el cierre ('cerrada')
     * lo hace Compras desde su módulo.
     */
    const OC_RECIBIBLES = ['en_transito', 'recibida_parcial'];

    public function __construct()
    {
        parent::__construct();
    }

    /* =========================================================
       LISTADO DE ÓRDENES PARA RECEPCIÓN
       grupo: pendiente (por recibir) | parcial | cerrada
    ========================================================= */
    public function selectOrdenesRecepcion()
    {
        $sql = "SELECT
                    oc.idcompra,
                    CONCAT('OC-', oc.idcompra) AS folio,
                    IFNULL(p.razon_social, 'Sin proveedor') AS proveedor,
                    IFNULL(a.descripcion, 'Sin almacén') AS almacen,
                    oc.estatus AS estatus_oc,
                    DATE_FORMAT(oc.created_at, '%d/%m/%Y') AS fecha_oc,
                    r.idrecepcion,
                    r.folio AS folio_recepcion,
                    r.estatus AS estatus_recepcion,
                    DATE_FORMAT(COALESCE(r.updated_at, r.created_at), '%d/%m/%Y %H:%i') AS fecha_recepcion,
                    COALESCE(s.solicitado, 0) AS solicitado,
                    COALESCE(rc.recibido, 0) AS recibido,
                    COALESCE(s.partidas, 0) AS partidas,
                    CASE
                        WHEN r.estatus = 'cerrada' THEN 'cerrada'
                        WHEN oc.estatus = 'recibida_parcial' THEN 'parcial'
                        ELSE 'pendiente'
                    END AS grupo
                FROM com_ordenes_compra oc
                LEFT JOIN prv_cat_proveedores p ON p.id_proveedor = oc.proveedorid
                LEFT JOIN wms_almacenes a ON a.idalmacen = oc.almacenid
                LEFT JOIN wms_recepcion r ON r.compraid = oc.idcompra
                LEFT JOIN (
                    SELECT compraid, SUM(cantidad) AS solicitado, COUNT(*) AS partidas
                    FROM com_ordenes_compra_detalle
                    WHERE deleted_at IS NULL
                    GROUP BY compraid
                ) s ON s.compraid = oc.idcompra
                LEFT JOIN (
                    SELECT r2.compraid, SUM(rd2.cantidad_recibida) AS recibido
                    FROM wms_recepcion r2
                    INNER JOIN wms_recepcion_detalle rd2 ON rd2.recepcionid = r2.idrecepcion
                    GROUP BY r2.compraid
                ) rc ON rc.compraid = oc.idcompra
                WHERE oc.deleted_at IS NULL
                AND (
                    oc.estatus IN ('en_transito', 'recibida_parcial')
                    -- Recepciones cerradas: la OC queda 'recibida' (o 'cerrada' si Compras ya la cerró)
                    OR (oc.estatus IN ('recibida', 'cerrada') AND r.estatus = 'cerrada')
                )
                ORDER BY oc.created_at DESC";

        return $this->select_all($sql);
    }

    public function getOrdenCompra($idCompra)
    {
        $sql = "SELECT idcompra, estatus, almacenid
                FROM com_ordenes_compra
                WHERE idcompra = ?
                AND deleted_at IS NULL";

        return $this->select($sql, [$idCompra]);
    }

    public function updateOrdenCompraEstatus($idCompra, $estatus, $usuarioId)
    {
        $sql = "UPDATE com_ordenes_compra
                SET estatus = ?, updated_by = ?
                WHERE idcompra = ?
                AND deleted_at IS NULL";

        return $this->update($sql, [$estatus, $usuarioId, $idCompra]);
    }

    public function selectDetalleOC($idCompra)
    {
        $idCompra = intval($idCompra);

        $sql = "SELECT
                    d.iddetalle,
                    d.inventarioid,
                    i.cve_articulo AS codigo,
                    i.descripcion,
                    i.unidad_entrada AS unidad,
                    '' AS lote,
                    d.cantidad AS cantidad_solicitada,
                    COALESCE(rc.recibido, 0) AS cantidad_recibida,
                    GREATEST(d.cantidad - COALESCE(rc.recibido, 0), 0) AS cantidad_pendiente,
                    COALESCE(ev.total, 0) AS total_evidencias
                FROM com_ordenes_compra_detalle d
                INNER JOIN wms_inventario i ON i.idinventario = d.inventarioid
                LEFT JOIN (
                    SELECT rd.inventarioid, SUM(rd.cantidad_recibida) AS recibido
                    FROM wms_recepcion r
                    INNER JOIN wms_recepcion_detalle rd ON rd.recepcionid = r.idrecepcion
                    WHERE r.compraid = ?
                    GROUP BY rd.inventarioid
                ) rc ON rc.inventarioid = d.inventarioid
                LEFT JOIN (
                    SELECT e.inventarioid, COUNT(*) AS total
                    FROM wms_recepcion_evidencias e
                    INNER JOIN wms_recepcion r ON r.idrecepcion = e.recepcionid
                    WHERE r.compraid = ?
                    GROUP BY e.inventarioid
                ) ev ON ev.inventarioid = d.inventarioid
                WHERE d.compraid = ?
                AND d.deleted_at IS NULL
                ORDER BY i.descripcion ASC";

        return $this->select_all($sql, [$idCompra, $idCompra, $idCompra]);
    }

    public function selectHistorialRecepcion($idCompra)
    {
        $sql = "SELECT
                    rd.iddetalle,
                    DATE_FORMAT(rd.created_at, '%d/%m/%Y %H:%i') AS fecha,
                    i.cve_articulo AS codigo,
                    i.descripcion,
                    i.unidad_entrada AS unidad,
                    rd.lote,
                    rd.cantidad_recibida,
                    rd.observaciones
                FROM wms_recepcion r
                INNER JOIN wms_recepcion_detalle rd ON rd.recepcionid = r.idrecepcion
                INNER JOIN wms_inventario i ON i.idinventario = rd.inventarioid
                WHERE r.compraid = ?
                ORDER BY rd.created_at DESC, rd.iddetalle DESC";

        return $this->select_all($sql, [intval($idCompra)]);
    }

    public function getRecepcionByCompra($idCompra)
    {
        $sql = "SELECT * FROM wms_recepcion WHERE compraid = ? LIMIT 1";
        return $this->select($sql, [intval($idCompra)]);
    }

    public function insertRecepcion($idCompra, $observaciones, $usuarioId)
    {
        $folio = 'RC-' . str_pad($idCompra, 6, "0", STR_PAD_LEFT);

        $sql = "INSERT INTO wms_recepcion
                (compraid, folio, fecha_recepcion, usuarioid, estatus, observaciones)
                VALUES (?, ?, NOW(), ?, 'abierta', ?)";

        return $this->insert($sql, [$idCompra, $folio, $usuarioId, $observaciones]);
    }

    public function insertDetalleRecepcion($recepcionid, $inventarioid, $codigo, $lote, $esperada, $recibida, $obs)
    {
        $sql = "INSERT INTO wms_recepcion_detalle
                (recepcionid, inventarioid, codigo_barras, lote, cantidad_esperada, cantidad_recibida, escaneado, observaciones)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?)";

        return $this->insert($sql, [$recepcionid, $inventarioid, $codigo, $lote, $esperada, $recibida, $obs]);
    }

    public function updateRecepcionStatus($recepcionid, $estatus)
    {
        $sql = "UPDATE wms_recepcion SET estatus = ?, updated_at = NOW() WHERE idrecepcion = ?";
        return $this->update($sql, [$estatus, $recepcionid]);
    }

    public function selectHeaderOC($idCompra)
    {
        $sql = "SELECT
                    oc.idcompra,
                    CONCAT('OC-', oc.idcompra) AS orden_origen,
                    COALESCE(r.folio, CONCAT('RC-', LPAD(oc.idcompra, 6, '0'))) AS orden_destino,
                    DATE_FORMAT(oc.created_at, '%d/%m/%Y') AS fecha,
                    IFNULL(a.descripcion, 'Sin almacén') AS almacen_destino,
                    IFNULL(p.razon_social, 'Sin proveedor') AS proveedor,
                    oc.estatus AS estatus_oc,
                    r.idrecepcion,
                    r.estatus AS estatus_recepcion,
                    r.observaciones
                FROM com_ordenes_compra oc
                LEFT JOIN wms_almacenes a ON a.idalmacen = oc.almacenid
                LEFT JOIN prv_cat_proveedores p ON p.id_proveedor = oc.proveedorid
                LEFT JOIN wms_recepcion r ON r.compraid = oc.idcompra
                WHERE oc.idcompra = ?";

        return $this->select($sql, [intval($idCompra)]);
    }

    public function updateRecepcionHeader($recepcionid, $observaciones)
    {
        $sql = "UPDATE wms_recepcion
                SET observaciones = ?, updated_at = NOW()
                WHERE idrecepcion = ?";

        return $this->update($sql, [$observaciones, $recepcionid]);
    }

    public function recepcionCompleta($idCompra)
    {
        $sql = "SELECT COUNT(*) AS pendientes
            FROM (
                SELECT
                    d.inventarioid,
                    d.cantidad AS solicitado,
                    COALESCE(SUM(rd.cantidad_recibida), 0) AS recibido
                FROM com_ordenes_compra_detalle d
                LEFT JOIN wms_recepcion r
                    ON r.compraid = d.compraid
                LEFT JOIN wms_recepcion_detalle rd
                    ON rd.recepcionid = r.idrecepcion
                    AND rd.inventarioid = d.inventarioid
                WHERE d.compraid = ?
                AND d.deleted_at IS NULL
                GROUP BY d.inventarioid, d.cantidad
                HAVING recibido < solicitado
            ) t";

        $result = $this->select($sql, [$idCompra]);
        return intval($result['pendientes']) === 0;
    }

    /* =========================================================
       Compatibilidad: endpoints anteriores por pestaña
    ========================================================= */
    private function filtrarGrupo($grupo)
    {
        return array_values(array_filter(
            $this->selectOrdenesRecepcion(),
            fn($o) => $o['grupo'] === $grupo
        ));
    }

    public function selectOrdenesCompraPendientes() { return $this->filtrarGrupo('pendiente'); }
    public function selectOrdenesAbiertas()         { return $this->filtrarGrupo('pendiente'); }
    public function selectOrdenesParciales()        { return $this->filtrarGrupo('parcial'); }
    public function selectOrdenesCerradas()         { return $this->filtrarGrupo('cerrada'); }

    public function selectOrdenesActivas()
    {
        return array_values(array_filter(
            $this->selectOrdenesRecepcion(),
            fn($o) => $o['grupo'] !== 'cerrada'
        ));
    }

    /* =========================================================
       DOCUMENTOS Y EVIDENCIAS
    ========================================================= */
    public function insertDocumentoRecepcion($recepcionid, $nombre, $ruta)
    {
        $sql = "INSERT INTO wms_recepcion_documentos
            (recepcionid, nombre, ruta)
            VALUES (?, ?, ?)";

        return $this->insert($sql, [$recepcionid, $nombre, $ruta]);
    }

    public function insertEvidenciaRecepcion($recepcionid, $inventarioid, $detalleid, $nombre, $tipo, $ruta)
    {
        $sql = "INSERT INTO wms_recepcion_evidencias
            (recepcionid, inventarioid, detalleid, nombre, tipo, ruta)
            VALUES (?, ?, ?, ?, ?, ?)";

        return $this->insert($sql, [$recepcionid, $inventarioid, $detalleid, $nombre, $tipo, $ruta]);
    }

    public function getEvidenciasProducto($recepcionid, $inventarioid)
    {
        $sql = "SELECT idevidencia, nombre, ruta, tipo,
                       DATE_FORMAT(created_at, '%d/%m/%Y %H:%i') AS fecha
            FROM wms_recepcion_evidencias
            WHERE recepcionid = ?
            AND inventarioid = ?
            ORDER BY idevidencia DESC";

        return $this->select_all($sql, [$recepcionid, $inventarioid]);
    }

    public function getDocumentosRecepcion($recepcionid)
    {
        $sql = "SELECT iddocumento, nombre, ruta,
                       DATE_FORMAT(created_at, '%d/%m/%Y %H:%i') AS fecha
            FROM wms_recepcion_documentos
            WHERE recepcionid = ?
            ORDER BY iddocumento DESC";

        return $this->select_all($sql, [$recepcionid]);
    }

    /* =========================================================
       AFECTACIÓN DE INVENTARIO
    ========================================================= */
    public function getDetalleCompraProducto($idCompra, $inventarioid)
    {
        $sql = "SELECT costo_unitario
            FROM com_ordenes_compra_detalle
            WHERE compraid = ?
            AND inventarioid = ?
            AND deleted_at IS NULL
            LIMIT 1";

        return $this->select($sql, [$idCompra, $inventarioid]);
    }

    public function getAlmacenCompra($idCompra)
    {
        $sql = "SELECT almacenid FROM com_ordenes_compra WHERE idcompra = ?";
        return $this->select($sql, [$idCompra]);
    }

    public function getMultiAlmacen($inventarioid, $almacenid)
    {
        $sql = "SELECT * FROM wms_multialmacen WHERE inventarioid = ? AND almacenid = ?";
        return $this->select($sql, [$inventarioid, $almacenid]);
    }

    public function updateExistenciaMultiAlmacen($idmultialmacen, $cantidad)
    {
        $sql = "UPDATE wms_multialmacen
            SET existencia = existencia + ?
            WHERE idmultialmacen = ?";

        return $this->update($sql, [$cantidad, $idmultialmacen]);
    }

    public function insertMultiAlmacen($inventarioid, $almacenid, $cantidad)
    {
        $producto = $this->select(
            "SELECT stock_minimo, stock_maximo FROM wms_inventario WHERE idinventario = ?",
            [$inventarioid]
        );

        $sql = "INSERT INTO wms_multialmacen
            (inventarioid, almacenid, existencia, stock_minimo, stock_maximo)
            VALUES (?, ?, ?, ?, ?)";

        return $this->insert($sql, [
            $inventarioid,
            $almacenid,
            $cantidad,
            $producto['stock_minimo'] ?? 0,
            $producto['stock_maximo'] ?? 0
        ]);
    }

    public function getExistenciaActual($inventarioid, $almacenid)
    {
        $sql = "SELECT existencia FROM wms_multialmacen WHERE inventarioid = ? AND almacenid = ?";
        return $this->select($sql, [$inventarioid, $almacenid]);
    }

    public function insertMovimientoInventario(
        $inventarioid,
        $almacenid,
        $numeroMovimiento,
        $referencia,
        $cantidad,
        $costoUnitario,
        $existencia
    ) {
        $sql = "INSERT INTO wms_movimientos_inventario
            (
                inventarioid, almacenid, numero_movimiento, concepmovid, referencia,
                cantidad, costo_cantidad, precio, costo, existencia, signo,
                fecha_movimiento, estado
            )
            VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?, 1, NOW(), 2)";

        return $this->insert($sql, [
            $inventarioid,
            $almacenid,
            $numeroMovimiento,
            $referencia,
            $cantidad,
            $cantidad * $costoUnitario,
            $costoUnitario,
            $costoUnitario,
            $existencia
        ]);
    }

    /* =========================================================
       RECEPCIÓN DE CONTENEDORES (sin OC) — 3 etapas
       Un contenedor trae CABINA o CHASIS (tipo_carga), con su VIN origen.
       1) Recepción del contenedor: alta + inspección exterior + apertura
       2) Revisión de la cabina o del chasis
       Tablas: wms_recepcion_contenedores, _detalle (el componente),
               _archivos, _hallazgos (banderas ligadas al VIN origen)
    ========================================================= */
    public function selectContenedores()
    {
        $sql = "SELECT c.idcontenedor, c.folio, c.numero_contenedor, c.vin_origen, c.tipo_carga, c.estado_sello,
                       c.estatus, c.etapa1_fecha, c.apertura_fecha,
                       IFNULL(a.descripcion, 'Sin almacén') AS almacen,
                       IFNULL(af.descripcion, '') AS almacen_final,
                       DATE_FORMAT(c.fecha_llegada, '%d/%m/%Y %H:%i') AS fecha_llegada,
                       IFNULL(d.resultado, 'pendiente') AS revision,
                       IFNULL(hz.abiertos, 0) AS banderas
                FROM wms_recepcion_contenedores c
                LEFT JOIN wms_almacenes a  ON a.idalmacen  = c.almacenid
                LEFT JOIN wms_almacenes af ON af.idalmacen = c.almacen_final
                LEFT JOIN wms_recepcion_contenedores_detalle d ON d.contenedorid = c.idcontenedor AND d.componente = c.tipo_carga
                LEFT JOIN (
                    SELECT contenedorid, COUNT(*) AS abiertos
                    FROM wms_recepcion_contenedores_hallazgos
                    WHERE estatus = 'abierto'
                    GROUP BY contenedorid
                ) hz ON hz.contenedorid = c.idcontenedor
                ORDER BY (c.estatus = 'abierta') DESC, c.fecha_llegada DESC, c.idcontenedor DESC";
        return $this->select_all($sql);
    }

    public function getContenedor($id)
    {
        $sql = "SELECT c.*, IFNULL(a.descripcion, 'Sin almacén') AS almacen,
                       IFNULL(af.descripcion, '') AS almacen_final_desc,
                       IFNULL(p.razon_social, '') AS proveedor,
                       DATE_FORMAT(c.fecha_llegada, '%Y-%m-%dT%H:%i') AS fecha_llegada_input,
                       DATE_FORMAT(c.fecha_llegada, '%d/%m/%Y %H:%i') AS fecha_llegada_fmt,
                       DATE_FORMAT(c.fecha_cierre, '%d/%m/%Y %H:%i') AS fecha_cierre_fmt,
                       DATE_FORMAT(c.etapa1_fecha, '%d/%m/%Y %H:%i') AS etapa1_fecha_fmt,
                       DATE_FORMAT(c.apertura_fecha, '%d/%m/%Y %H:%i') AS apertura_fecha_fmt,
                       TRIM(CONCAT(IFNULL(u1.nombres, ''), ' ', IFNULL(u1.apellidos, ''))) AS etapa1_usuario_nombre,
                       TRIM(CONCAT(IFNULL(ua.nombres, ''), ' ', IFNULL(ua.apellidos, ''))) AS apertura_usuario_nombre,
                       TRIM(CONCAT(IFNULL(uc.nombres, ''), ' ', IFNULL(uc.apellidos, ''))) AS cierre_usuario_nombre,
                       ns.numero_serie AS vin_nacional, va.numero_motor
                FROM wms_recepcion_contenedores c
                LEFT JOIN wms_vin_asociaciones va ON va.id_asociacion = c.id_asociacion
                LEFT JOIN wms_numeros_series ns ON ns.id_numeros_serie = va.id_numeros_serie
                LEFT JOIN wms_almacenes a  ON a.idalmacen  = c.almacenid
                LEFT JOIN wms_almacenes af ON af.idalmacen = c.almacen_final
                LEFT JOIN prv_cat_proveedores p ON p.id_proveedor = c.id_proveedor
                LEFT JOIN usuarios u1 ON u1.idusuario = c.etapa1_usuario
                LEFT JOIN usuarios ua ON ua.idusuario = c.apertura_usuario
                LEFT JOIN usuarios uc ON uc.idusuario = c.usuario_cierre
                WHERE c.idcontenedor = ?";
        return $this->select($sql, [$id]);
    }

    public function getContenedorAbiertoPorNumero($numero, $excluirId = 0)
    {
        $sql = "SELECT idcontenedor, folio FROM wms_recepcion_contenedores
                WHERE numero_contenedor = ? AND estatus = 'abierta' AND idcontenedor <> ? LIMIT 1";
        return $this->select($sql, [$numero, $excluirId]);
    }

    /** Otro contenedor con el mismo VIN origen y la misma carga (cabina o chasis) */
    public function getContenedorPorVin($vin, $tipoCarga, $excluirId = 0)
    {
        $sql = "SELECT idcontenedor, folio, numero_contenedor FROM wms_recepcion_contenedores
                WHERE vin_origen = ? AND tipo_carga = ? AND idcontenedor <> ? LIMIT 1";
        return $this->select($sql, [$vin, $tipoCarga, $excluirId]);
    }

    public function insertContenedor(array $c, $usuarioId)
    {
        $sql = "INSERT INTO wms_recepcion_contenedores
                (numero_contenedor, vin_origen, id_asociacion, tipo_carga, sello, estado_sello, referencia, id_proveedor, almacenid,
                 fecha_llegada, observaciones, estatus, usuarioid, etapa1_usuario, etapa1_fecha)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'abierta', ?, ?, NOW())";
        $id = $this->insert($sql, [
            $c['numero_contenedor'], $c['vin_origen'], $c['id_asociacion'], $c['tipo_carga'], $c['sello'], $c['estado_sello'], $c['referencia'],
            $c['id_proveedor'], $c['almacenid'], $c['fecha_llegada'], $c['observaciones'], $usuarioId, $usuarioId,
        ]);
        if ($id) {
            $this->update(
                "UPDATE wms_recepcion_contenedores SET folio = ? WHERE idcontenedor = ?",
                ['RCT-' . str_pad($id, 6, '0', STR_PAD_LEFT), $id]
            );
        }
        return $id;
    }

    public function updateContenedor($id, array $c)
    {
        $sql = "UPDATE wms_recepcion_contenedores
                SET numero_contenedor = ?, vin_origen = ?, id_asociacion = ?, tipo_carga = ?, sello = ?, estado_sello = ?, referencia = ?,
                    id_proveedor = ?, almacenid = ?, fecha_llegada = ?, observaciones = ?,
                    etapa1_usuario = IFNULL(etapa1_usuario, ?), etapa1_fecha = IFNULL(etapa1_fecha, NOW())
                WHERE idcontenedor = ? AND estatus = 'abierta'";
        return $this->update($sql, [
            $c['numero_contenedor'], $c['vin_origen'], $c['id_asociacion'], $c['tipo_carga'], $c['sello'], $c['estado_sello'], $c['referencia'],
            $c['id_proveedor'], $c['almacenid'], $c['fecha_llegada'], $c['observaciones'], $c['usuarioid'], $id,
        ]);
    }

    /** Apertura del contenedor: cómo viene la carga (la primera vez guarda quién y cuándo) */
    public function registrarApertura($id, $observaciones, $usuarioId)
    {
        return $this->update(
            "UPDATE wms_recepcion_contenedores
             SET obs_apertura = ?, apertura_usuario = IFNULL(apertura_usuario, ?), apertura_fecha = IFNULL(apertura_fecha, NOW())
             WHERE idcontenedor = ? AND estatus = 'abierta'",
            [$observaciones, $usuarioId, $id]
        );
    }

    /** Cierra (cerrada) o manda a no conforme; solo si sigue abierta */
    public function finalizarContenedor($id, $estatus, $almacenFinal, $motivo, $usuarioId)
    {
        return $this->updateAffected(
            "UPDATE wms_recepcion_contenedores
             SET estatus = ?, almacen_final = ?, motivo_no_conforme = ?, usuario_cierre = ?, fecha_cierre = NOW()
             WHERE idcontenedor = ? AND estatus = 'abierta'",
            [$estatus, $almacenFinal, $motivo, $usuarioId, $id]
        );
    }

    /* ---------- Componentes (cabina / chasis) ---------- */
    public function selectComponentes($id)
    {
        $sql = "SELECT d.iddetalle, d.componente, d.inventarioid, d.codigo, d.numero_serie, d.cantidad,
                       d.resultado, d.observaciones,
                       DATE_FORMAT(d.fecha_revision, '%d/%m/%Y %H:%i') AS fecha_revision,
                       TRIM(CONCAT(IFNULL(u.nombres, ''), ' ', IFNULL(u.apellidos, ''))) AS revisor,
                       i.cve_articulo, i.descripcion
                FROM wms_recepcion_contenedores_detalle d
                LEFT JOIN wms_inventario i ON i.idinventario = d.inventarioid
                LEFT JOIN usuarios u ON u.idusuario = d.revisado_por
                WHERE d.contenedorid = ? AND d.componente IS NOT NULL
                ORDER BY FIELD(d.componente, 'cabina', 'chasis')";
        return $this->select_all($sql, [$id]);
    }

    public function getComponente($id, $componente)
    {
        return $this->select(
            "SELECT * FROM wms_recepcion_contenedores_detalle WHERE contenedorid = ? AND componente = ? LIMIT 1",
            [$id, $componente]
        );
    }

    public function upsertComponente($id, $componente, $inventarioid, $codigo, $vin)
    {
        $actual = $this->getComponente($id, $componente);
        if ($actual) {
            return $this->update(
                "UPDATE wms_recepcion_contenedores_detalle
                 SET inventarioid = ?, codigo = ?, numero_serie = ?, cantidad = 1
                 WHERE iddetalle = ?",
                [$inventarioid, $codigo, $vin, $actual['iddetalle']]
            );
        }
        return $this->insert(
            "INSERT INTO wms_recepcion_contenedores_detalle
             (contenedorid, componente, inventarioid, codigo, numero_serie, cantidad, condicion, resultado)
             VALUES (?, ?, ?, ?, ?, 1, 'bueno', 'pendiente')",
            [$id, $componente, $inventarioid, $codigo, $vin]
        );
    }

    /** Si cambió el tipo de carga, quita el componente anterior y sus banderas */
    public function eliminarOtrosComponentes($id, $componente)
    {
        $this->update(
            "DELETE h FROM wms_recepcion_contenedores_hallazgos h
             INNER JOIN wms_recepcion_contenedores_detalle d ON d.iddetalle = h.detalleid
             WHERE d.contenedorid = ? AND (d.componente IS NULL OR d.componente <> ?)",
            [$id, $componente]
        );
        return $this->update(
            "DELETE FROM wms_recepcion_contenedores_detalle WHERE contenedorid = ? AND (componente IS NULL OR componente <> ?)",
            [$id, $componente]
        );
    }

    public function guardarRevisionComponente($iddetalle, $resultado, $observaciones, $usuarioId)
    {
        return $this->update(
            "UPDATE wms_recepcion_contenedores_detalle
             SET resultado = ?, condicion = ?, observaciones = ?, revisado_por = ?, fecha_revision = NOW()
             WHERE iddetalle = ?",
            [$resultado, $resultado === 'con_detalle' ? 'danado' : 'bueno', $observaciones, $usuarioId, $iddetalle]
        );
    }

    /* ---------- Banderas / hallazgos ---------- */
    public function reemplazarHallazgos($id, $iddetalle, $vin, $componente, array $hallazgos, $usuarioId)
    {
        $this->update("DELETE FROM wms_recepcion_contenedores_hallazgos WHERE detalleid = ?", [$iddetalle]);
        $sql = "INSERT INTO wms_recepcion_contenedores_hallazgos
                (contenedorid, detalleid, vin_origen, componente, tipo, descripcion, estatus, usuarioid)
                VALUES (?, ?, ?, ?, ?, ?, 'abierto', ?)";
        foreach ($hallazgos as $h) {
            $this->insert($sql, [$id, $iddetalle, $vin, $componente, $h['tipo'], $h['descripcion'], $usuarioId]);
        }
    }

    public function selectHallazgos($id)
    {
        $sql = "SELECT idhallazgo, componente, tipo, descripcion, estatus,
                       DATE_FORMAT(created_at, '%d/%m/%Y %H:%i') AS fecha
                FROM wms_recepcion_contenedores_hallazgos
                WHERE contenedorid = ?
                ORDER BY FIELD(componente, 'cabina', 'chasis'), idhallazgo";
        return $this->select_all($sql, [$id]);
    }

    /* ---------- Archivos ---------- */
    public function insertArchivoContenedor($id, $etapa, $tipo, $nombre, $ruta, $usuarioId)
    {
        $sql = "INSERT INTO wms_recepcion_contenedores_archivos (contenedorid, etapa, tipo, nombre, ruta, usuarioid)
                VALUES (?, ?, ?, ?, ?, ?)";
        return $this->insert($sql, [$id, $etapa, $tipo, $nombre, $ruta, $usuarioId]);
    }

    public function selectArchivosContenedor($id)
    {
        $sql = "SELECT idarchivo, etapa, tipo, nombre, ruta, DATE_FORMAT(created_at, '%d/%m/%Y %H:%i') AS fecha
                FROM wms_recepcion_contenedores_archivos
                WHERE contenedorid = ? ORDER BY idarchivo ASC";
        return $this->select_all($sql, [$id]);
    }

    /* ---------- VIN origen (desde el módulo de VIN: VIN nacional + motor + VIN origen) ---------- */
    private const SQL_VIN_ORIGEN = "SELECT va.id_asociacion, va.vin_origen, va.numero_motor, va.color,
                       ns.numero_serie AS vin_nacional, IFNULL(i.descripcion, '') AS producto
                FROM wms_vin_asociaciones va
                INNER JOIN wms_numeros_series ns ON ns.id_numeros_serie = va.id_numeros_serie AND ns.estado <> 0
                LEFT JOIN wms_inventario i ON i.idinventario = ns.inventarioid
                WHERE va.vin_origen IS NOT NULL AND va.vin_origen <> ''";

    /** Fuera los VIN ya Tatuados (estado 2). Los facturados sí se pueden elegir. */
    private const SQL_VIN_DISPONIBLE = " AND ns.estado <> '2'";

    /**
     * Busca VIN origen asociados. La cabina y el chasis llegan en contenedores distintos,
     * así que un VIN sale mientras le falte recibir alguna de las dos.
     * 'recibido' = cargas que ya tienen contenedor (ej. "cabina").
     */
    public function buscarVinesOrigen($q, $excluirContenedor = 0)
    {
        $like = '%' . $q . '%';
        $sql = "SELECT x.*, (SELECT GROUP_CONCAT(DISTINCT c.tipo_carga) FROM wms_recepcion_contenedores c
                             WHERE c.vin_origen COLLATE utf8mb4_unicode_ci = x.vin_origen COLLATE utf8mb4_unicode_ci
                               AND c.idcontenedor <> ?) AS recibido
                FROM (" . self::SQL_VIN_ORIGEN . self::SQL_VIN_DISPONIBLE . "
                      AND (va.vin_origen LIKE ? OR ns.numero_serie LIKE ? OR va.numero_motor LIKE ?)) x
                WHERE (SELECT COUNT(DISTINCT c.tipo_carga) FROM wms_recepcion_contenedores c
                       WHERE c.vin_origen COLLATE utf8mb4_unicode_ci = x.vin_origen COLLATE utf8mb4_unicode_ci
                         AND c.tipo_carga IS NOT NULL AND c.idcontenedor <> ?) < 2
                ORDER BY (x.vin_origen = ?) DESC, x.vin_origen ASC
                LIMIT 30";
        $ex = intval($excluirContenedor);
        return $this->select_all($sql, [$ex, $like, $like, $like, $ex, $q]);
    }

    /** $soloDisponibles = false al conservar el VIN que el contenedor ya tenía */
    public function getVinOrigen($idAsociacion, $soloDisponibles = true)
    {
        $sql = self::SQL_VIN_ORIGEN . ($soloDisponibles ? self::SQL_VIN_DISPONIBLE : "") . " AND va.id_asociacion = ? LIMIT 1";
        return $this->select($sql, [$idAsociacion]);
    }

    /* ---------- Catálogos ---------- */
    public function buscarProductosRecepcion($q)
    {
        $like = '%' . $q . '%';
        $sql = "SELECT idinventario, cve_articulo, descripcion, tipo_elemento,
                       IFNULL(unidad_entrada, '') AS unidad, serie
                FROM wms_inventario
                WHERE estado = '2' AND tipo_elemento <> 'S'
                  AND (cve_articulo LIKE ? OR descripcion LIKE ?)
                ORDER BY (cve_articulo = ?) DESC, cve_articulo ASC
                LIMIT 25";
        return $this->select_all($sql, [$like, $like, $q]);
    }

    public function getProductoActivo($inventarioid)
    {
        return $this->select(
            "SELECT idinventario, cve_articulo, descripcion FROM wms_inventario WHERE idinventario = ? AND estado = '2'",
            [$inventarioid]
        );
    }

    public function selectAlmacenesActivos()
    {
        return $this->select_all(
            "SELECT idalmacen, cve_almacen, descripcion FROM wms_almacenes WHERE estado = 2 ORDER BY descripcion ASC"
        );
    }

    public function getAlmacenActivo($idalmacen)
    {
        return $this->select(
            "SELECT idalmacen, cve_almacen, descripcion FROM wms_almacenes WHERE idalmacen = ? AND estado = 2",
            [$idalmacen]
        );
    }

    public function selectProveedoresActivos()
    {
        return $this->select_all(
            "SELECT id_proveedor, razon_social FROM prv_cat_proveedores WHERE deleted_at IS NULL ORDER BY razon_social ASC"
        );
    }

    /* ---------- Inventario ---------- */
    public function getConceptoContenedor()
    {
        $row = $this->select("SELECT idconcepmov FROM wms_conceptos_mov WHERE cve_concep_mov = 'RCT' LIMIT 1");
        return intval($row['idconcepmov'] ?? 0);
    }

    public function getUltimoCosto($inventarioid)
    {
        $row = $this->select("SELECT ultimo_costo FROM wms_inventario WHERE idinventario = ?", [$inventarioid]);
        return floatval($row['ultimo_costo'] ?? 0);
    }

    public function insertMovimientoContenedor($inventarioid, $almacenid, $numeroMovimiento, $concepto, $referencia, $lote, $cantidad, $costoUnitario, $existencia)
    {
        $sql = "INSERT INTO wms_movimientos_inventario
                (inventarioid, almacenid, numero_movimiento, concepmovid, referencia, lote,
                 cantidad, costo_cantidad, precio, costo, existencia, signo, fecha_movimiento, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), 2)";
        return $this->insert($sql, [
            $inventarioid, $almacenid, $numeroMovimiento, $concepto, substr($referencia, 0, 20),
            $lote !== '' ? $lote : null,
            $cantidad, $cantidad * $costoUnitario, $costoUnitario, $costoUnitario, $existencia,
        ]);
    }
}
