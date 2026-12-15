<?php
/** Importaciones > Recepción de contenedores (antes en Inv_recepcionModel) */
class Imp_contenedoresModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    /* ---------- Existencias (mismo criterio que la recepción de OC) ---------- */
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
                       IFNULL(hz.abiertos, 0) AS banderas,
                       IFNULL(av.embarque, '') AS embarque
                FROM wms_recepcion_contenedores c
                LEFT JOIN imp_avisos_llegada_contenedores ac ON ac.idavisocont = c.id_aviso_contenedor
                LEFT JOIN imp_avisos_llegada av ON av.idaviso = ac.avisoid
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
                       ns.numero_serie AS vin_nacional, va.numero_motor,
                       av.idaviso, av.embarque, av.consolidado, ac.tipo AS tipo_contenedor, ac.carga AS carga_aviso,
                       ac.peso AS peso_aviso, ac.volumen AS volumen_aviso, ac.bultos AS bultos_aviso,
                       ac.sello AS sello_aviso
                FROM wms_recepcion_contenedores c
                LEFT JOIN imp_avisos_llegada_contenedores ac ON ac.idavisocont = c.id_aviso_contenedor
                LEFT JOIN imp_avisos_llegada av ON av.idaviso = ac.avisoid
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
                (id_aviso_contenedor, numero_contenedor, vin_origen, id_asociacion, tipo_carga, sello, estado_sello, referencia, id_proveedor, almacenid,
                 fecha_llegada, observaciones, estatus, usuarioid, etapa1_usuario, etapa1_fecha)
                VALUES (?, ?, NULL, NULL, ?, ?, ?, ?, ?, ?, NOW(), ?, 'abierta', ?, ?, NOW())";
        // La fecha de llegada la pone el sistema; el VIN origen se captura en la revisión
        $id = $this->insert($sql, [
            $c['id_aviso_contenedor'] ?? null, $c['numero_contenedor'], $c['tipo_carga'], $c['sello'], $c['estado_sello'], $c['referencia'],
            $c['id_proveedor'], $c['almacenid'], $c['observaciones'], $usuarioId, $usuarioId,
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
                SET numero_contenedor = ?, tipo_carga = ?, sello = ?, estado_sello = ?, referencia = ?,
                    id_proveedor = ?, almacenid = ?, observaciones = ?,
                    etapa1_usuario = IFNULL(etapa1_usuario, ?), etapa1_fecha = IFNULL(etapa1_fecha, NOW())
                WHERE idcontenedor = ? AND estatus = 'abierta'";
        return $this->update($sql, [
            $c['numero_contenedor'], $c['tipo_carga'], $c['sello'], $c['estado_sello'], $c['referencia'],
            $c['id_proveedor'], $c['almacenid'], $c['observaciones'], $c['usuarioid'], $id,
        ]);
    }

    /** VIN origen de la pieza: se captura en la revisión (etapa 2) */
    public function updateVinContenedor($id, $vin, $idAsociacion)
    {
        return $this->update(
            "UPDATE wms_recepcion_contenedores SET vin_origen = ?, id_asociacion = ? WHERE idcontenedor = ? AND estatus = 'abierta'",
            [$vin, $idAsociacion, $id]
        );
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

    /* =========================================================
       AVISOS DE LLEGADA (se registran antes de recibir el contenedor)
       imp_avisos_llegada, _rutas, _contenedores
    ========================================================= */
    public function selectAvisos()
    {
        $sql = "SELECT av.idaviso, av.embarque, av.consolidado, av.transportista, av.nombre_transportista,
                       av.numeros_referencia, av.bultos,
                       DATE_FORMAT(av.fecha_aviso, '%d/%m/%Y %H:%i') AS fecha_aviso_fmt,
                       (SELECT GROUP_CONCAT(DATE_FORMAT(r.eta, '%d/%m/%Y') ORDER BY r.orden DESC SEPARATOR ',')
                          FROM imp_avisos_llegada_rutas r WHERE r.avisoid = av.idaviso AND r.eta IS NOT NULL) AS etas,
                       COUNT(ac.idavisocont) AS total,
                       SUM(c.idcontenedor IS NOT NULL AND c.estatus = 'abierta') AS en_proceso,
                       SUM(c.idcontenedor IS NOT NULL AND c.estatus <> 'abierta') AS recibidos,
                       GROUP_CONCAT(ac.numero_contenedor ORDER BY ac.idavisocont SEPARATOR ' ') AS contenedores,
                       SUM(ac.carga = 'cabina') AS cabinas, SUM(ac.carga = 'chasis') AS chasis
                FROM imp_avisos_llegada av
                LEFT JOIN imp_avisos_llegada_contenedores ac ON ac.avisoid = av.idaviso
                LEFT JOIN wms_recepcion_contenedores c ON c.id_aviso_contenedor = ac.idavisocont
                WHERE av.deleted_at IS NULL
                GROUP BY av.idaviso
                ORDER BY av.fecha_aviso DESC, av.idaviso DESC";
        return $this->select_all($sql);
    }

    public function getAviso($id)
    {
        return $this->select(
            "SELECT av.*, DATE_FORMAT(av.fecha_aviso, '%Y-%m-%dT%H:%i') AS fecha_aviso_input,
                    DATE_FORMAT(av.fecha_aviso, '%d/%m/%Y %H:%i') AS fecha_aviso_fmt,
                    TRIM(CONCAT(IFNULL(u.nombres, ''), ' ', IFNULL(u.apellidos, ''))) AS usuario_nombre
             FROM imp_avisos_llegada av
             LEFT JOIN usuarios u ON u.idusuario = av.usuarioid
             WHERE av.idaviso = ? AND av.deleted_at IS NULL",
            [$id]
        );
    }

    public function selectRutasAviso($id)
    {
        return $this->select_all(
            "SELECT idruta, orden, modo, buque, viaje, imo, transportista, puerto_carga, puerto_descarga,
                    etd, eta, atd, ata
             FROM imp_avisos_llegada_rutas WHERE avisoid = ? ORDER BY orden, idruta",
            [$id]
        );
    }

    /** Contenedores del aviso con el estado de su recepción física (si ya se recibió) */
    public function selectContenedoresAviso($id)
    {
        return $this->select_all(
            "SELECT ac.idavisocont, ac.numero_contenedor, ac.carga, ac.sello, ac.tipo, ac.peso, ac.volumen, ac.bultos,
                    c.idcontenedor, c.folio, c.estatus AS estatus_recepcion, c.vin_origen, c.tipo_carga
             FROM imp_avisos_llegada_contenedores ac
             LEFT JOIN wms_recepcion_contenedores c ON c.id_aviso_contenedor = ac.idavisocont
             WHERE ac.avisoid = ? ORDER BY ac.idavisocont",
            [$id]
        );
    }

    public function getAvisoPorEmbarque($embarque, $excluirId = 0)
    {
        return $this->select(
            "SELECT idaviso FROM imp_avisos_llegada WHERE embarque = ? AND idaviso <> ? AND deleted_at IS NULL LIMIT 1",
            [$embarque, $excluirId]
        );
    }

    /** El mismo contenedor ya está en otro aviso vigente y todavía no se recibe */
    public function getContenedorPendienteOtroAviso($numero, $avisoId)
    {
        return $this->select(
            "SELECT av.embarque FROM imp_avisos_llegada_contenedores ac
             INNER JOIN imp_avisos_llegada av ON av.idaviso = ac.avisoid AND av.deleted_at IS NULL
             LEFT JOIN wms_recepcion_contenedores c ON c.id_aviso_contenedor = ac.idavisocont
             WHERE ac.numero_contenedor = ? AND ac.avisoid <> ? AND c.idcontenedor IS NULL LIMIT 1",
            [$numero, $avisoId]
        );
    }

    public function insertAviso(array $a, $usuarioId)
    {
        return $this->insert(
            "INSERT INTO imp_avisos_llegada
             (embarque, consolidado, fecha_aviso, transportista, nombre_transportista, identificacion_oficial,
              numeros_referencia, bultos, observaciones, usuarioid)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$a['embarque'], $a['consolidado'], $a['fecha_aviso'], $a['transportista'], $a['nombre_transportista'],
             $a['identificacion_oficial'], $a['numeros_referencia'], $a['bultos'], $a['observaciones'], $usuarioId]
        );
    }

    public function updateAviso($id, array $a)
    {
        return $this->update(
            "UPDATE imp_avisos_llegada SET embarque = ?, consolidado = ?, fecha_aviso = ?, transportista = ?,
                    nombre_transportista = ?, identificacion_oficial = ?, numeros_referencia = ?, bultos = ?, observaciones = ?
             WHERE idaviso = ? AND deleted_at IS NULL",
            [$a['embarque'], $a['consolidado'], $a['fecha_aviso'], $a['transportista'], $a['nombre_transportista'],
             $a['identificacion_oficial'], $a['numeros_referencia'], $a['bultos'], $a['observaciones'], $id]
        );
    }

    /** $campo: aviso | identificacion */
    public function updateArchivoAviso($id, $campo, $ruta, $nombre)
    {
        $col = $campo === 'identificacion' ? 'archivo_identificacion' : 'archivo_aviso';
        return $this->update(
            "UPDATE imp_avisos_llegada SET {$col} = ?, {$col}_nombre = ? WHERE idaviso = ?",
            [$ruta, $nombre, $id]
        );
    }

    public function reemplazarRutas($id, array $rutas)
    {
        $this->update("DELETE FROM imp_avisos_llegada_rutas WHERE avisoid = ?", [$id]);
        foreach ($rutas as $k => $r) {
            $this->insert(
                "INSERT INTO imp_avisos_llegada_rutas
                 (avisoid, orden, modo, buque, viaje, imo, transportista, puerto_carga, puerto_descarga, etd, eta, atd, ata)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$id, $k + 1, $r['modo'], $r['buque'], $r['viaje'], $r['imo'], $r['transportista'],
                 $r['puerto_carga'], $r['puerto_descarga'], $r['etd'], $r['eta'], $r['atd'], $r['ata']]
            );
        }
    }

    public function getContenedorAviso($idAvisoCont)
    {
        return $this->select(
            "SELECT ac.*, c.idcontenedor FROM imp_avisos_llegada_contenedores ac
             LEFT JOIN wms_recepcion_contenedores c ON c.id_aviso_contenedor = ac.idavisocont
             WHERE ac.idavisocont = ?",
            [$idAvisoCont]
        );
    }

    public function insertContenedorAviso($avisoId, array $c)
    {
        return $this->insert(
            "INSERT INTO imp_avisos_llegada_contenedores (avisoid, numero_contenedor, carga, sello, tipo, peso, volumen, bultos)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$avisoId, $c['numero_contenedor'], $c['carga'], $c['sello'], $c['tipo'], $c['peso'], $c['volumen'], $c['bultos']]
        );
    }

    public function updateContenedorAviso($idAvisoCont, array $c)
    {
        return $this->update(
            "UPDATE imp_avisos_llegada_contenedores
             SET numero_contenedor = ?, carga = ?, sello = ?, tipo = ?, peso = ?, volumen = ?, bultos = ?
             WHERE idavisocont = ?",
            [$c['numero_contenedor'], $c['carga'], $c['sello'], $c['tipo'], $c['peso'], $c['volumen'], $c['bultos'], $idAvisoCont]
        );
    }

    public function deleteContenedorAviso($idAvisoCont)
    {
        return $this->update("DELETE FROM imp_avisos_llegada_contenedores WHERE idavisocont = ?", [$idAvisoCont]);
    }

    public function eliminarAviso($id)
    {
        return $this->update("UPDATE imp_avisos_llegada SET deleted_at = NOW() WHERE idaviso = ?", [$id]);
    }

    /** Contenedores de avisos vigentes que todavía no tienen recepción física */
    public function selectContenedoresPorRecibir()
    {
        return $this->select_all(
            "SELECT ac.idavisocont, ac.numero_contenedor, ac.carga, ac.sello, ac.tipo, ac.peso, ac.volumen, ac.bultos,
                    av.idaviso, av.embarque, av.consolidado, av.numeros_referencia,
                    DATE_FORMAT(av.fecha_aviso, '%d/%m/%Y') AS fecha_aviso_fmt
             FROM imp_avisos_llegada_contenedores ac
             INNER JOIN imp_avisos_llegada av ON av.idaviso = ac.avisoid AND av.deleted_at IS NULL
             LEFT JOIN wms_recepcion_contenedores c ON c.id_aviso_contenedor = ac.idavisocont
             WHERE c.idcontenedor IS NULL
             ORDER BY av.fecha_aviso DESC, ac.idavisocont"
        );
    }
}
