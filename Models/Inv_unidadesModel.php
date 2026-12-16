<?php
/**
 * Inventario de unidades (productos tipo P): existencia por almacen, sublinea
 * (segmento), modelo, anio modelo (posicion 10 del VIN -> cat_anio_vin) y color.
 *
 * Unidad = VIN de un producto activo en estado 2 (Tatuado: unidad fisica), mas
 * los VIN en estado 1 (Disponible) del almacen de transito (ALM-TRANSITO) o
 * cuyo ultimo movimiento con VIN fue una entrada (devolucion de venta), que
 * tienen existencia y se pueden facturar aunque no esten fisicamente; se
 * agrupan aparte como planta 'TRANSITO' ("En transito"). Los demas VIN en
 * estado 1 son generados que aun no se usan.
 * Sublinea: la de Ingenieria (ing_modelo_configuracion); si el producto no
 * tiene configuracion, la de wms_inventario_linea.
 * Planta: la del almacen (wms_almacenes.plantaid -> mrp_planta). Mientras un
 * almacen no tenga planta capturada se usa el prefijo de su clave (PL01-...)
 * como respaldo; si tampoco lo tiene queda como 'SIN' (Sin planta asignada).
 */
class Inv_unidadesModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    /** Clave de planta: FK primero, prefijo de la clave como respaldo, 'SIN' si no hay ninguno. */
    private const PLANTA_SQL = "COALESCE(pl.cve_planta, CASE WHEN UPPER(TRIM(a.cve_almacen)) LIKE 'ALM-XIAN%' THEN 'XIAN' WHEN UPPER(TRIM(a.cve_almacen)) LIKE 'ALM-VELCEN%' THEN 'VELCEN' WHEN a.cve_almacen REGEXP '^PL[0-9]{2}-' THEN LEFT(a.cve_almacen, 4) ELSE 'SIN' END)";
    /** Almacén de tránsito (clave ALM-TRANSITO): sus VINs se muestran aunque no estén tatuados. */
    private const TRANSITO_SQL = "(UPPER(TRIM(a.cve_almacen)) = 'ALM-TRANSITO' OR UPPER(TRIM(a.descripcion)) IN ('ALMACEN DE TRANSITO', 'ALMACÉN DE TRANSITO', 'ALMACÉN DE TRÁNSITO'))";
    private const PLANTA_NOMBRE_SQL = "COALESCE(pl.nombre_planta, CASE WHEN UPPER(TRIM(a.cve_almacen)) LIKE 'ALM-XIAN%' THEN 'XIAN' WHEN UPPER(TRIM(a.cve_almacen)) LIKE 'ALM-VELCEN%' THEN 'VELCEN' WHEN a.cve_almacen REGEXP '^PL[0-9]{2}-' THEN CONCAT('Planta ', CAST(SUBSTRING(a.cve_almacen, 3, 2) AS UNSIGNED)) ELSE 'Sin planta asignada' END)";

    /**
     * Catálogo de almacenes activos para el filtro multi-almacén de la pantalla y los reportes:
     * planta (misma regla que las unidades), y banderas pt (producto terminado) y facturable.
     * Si alguna columna aún no existe en la BD, se regresa sin ella (vale 0).
     */
    public function selectAlmacenes(): array
    {
        $base = "SELECT a.idalmacen AS almacenid, a.cve_almacen, a.descripcion AS almacen,
                        CASE WHEN " . self::TRANSITO_SQL . " THEN 'TRANSITO' ELSE " . self::PLANTA_SQL . " END AS planta,
                        CASE WHEN " . self::TRANSITO_SQL . " THEN 'En tránsito' ELSE " . self::PLANTA_NOMBRE_SQL . " END AS planta_nombre,
                        {BANDERAS}
                 FROM wms_almacenes a
                 LEFT JOIN mrp_planta pl ON pl.idplanta = a.plantaid
                 WHERE a.estado = 2
                 ORDER BY a.cve_almacen";
        try {
            return $this->select_all(str_replace('{BANDERAS}', "COALESCE(a.pt, 0) AS pt, COALESCE(a.facturable, 0) AS facturable", $base));
        } catch (\Throwable $e) {
            error_log('Inv_unidadesModel::selectAlmacenes: ' . $e->getMessage());
            return $this->select_all(str_replace('{BANDERAS}', "0 AS pt, 0 AS facturable", $base));
        }
    }

    /** Un renglon por VIN (unidad fisica). */
    /**
     * @param bool $conDisponibles true (Reporte Finanzas): agrega también los VIN Disponibles (1)
     *        que ya tienen almacén asignado, sea facturable o no, aunque no estén tatuados.
     */
    public function selectUnidades(bool $conDisponibles = false): array
    {
        $disponibles = $conDisponibles ? " OR (ns.estado = '1' AND a.idalmacen IS NOT NULL)" : '';
        $sql = "SELECT ns.id_numeros_serie,
                       ns.numero_serie,
                       NULLIF(TRIM(va.color), '') AS color,
                       ns.inventarioid,
                       i.cve_articulo,
                       i.descripcion,
                       COALESCE(sl.cve_sublinea_producto, 'SIN SUBLINEA') AS sublinea,
                       COALESCE(sl.descripcion, 'Sin sublínea') AS sublinea_desc,
                       ns.almacenid,
                       COALESCE(a.cve_almacen, 'SIN ALMACEN') AS cve_almacen,
                       COALESCE(a.descripcion, 'Sin almacén asignado') AS almacen,
                       CASE WHEN " . self::TRANSITO_SQL . " THEN 'TRANSITO' ELSE " . self::PLANTA_SQL . " END AS planta,
                       CASE WHEN " . self::TRANSITO_SQL . " THEN 'En tránsito' ELSE " . self::PLANTA_NOMBRE_SQL . " END AS planta_nombre,
                       CASE WHEN " . self::TRANSITO_SQL . " THEN 1 ELSE 0 END AS en_transito,
                       ns.estado,
                       an.anio,
                       ns.referencia,
                       va.numero_motor,
                       va.vin_origen,
                       DATE_FORMAT(ns.fecha, '%Y-%m-%d') AS fecha
                FROM wms_numeros_series ns
                INNER JOIN wms_inventario i ON i.idinventario = ns.inventarioid
                LEFT JOIN wms_almacenes a  ON a.idalmacen = ns.almacenid
                LEFT JOIN mrp_planta pl    ON pl.idplanta = a.plantaid
                LEFT JOIN cat_anio_vin an  ON an.codigo = SUBSTRING(ns.numero_serie, 10, 1) COLLATE utf8mb4_general_ci
                LEFT JOIN wms_vin_asociaciones va ON va.id_numeros_serie = ns.id_numeros_serie
                LEFT JOIN (SELECT id_inventario, MIN(id_sublineaproducto) AS idsub
                           FROM ing_modelo_configuracion
                           WHERE deleted_at IS NULL AND id_inventario IS NOT NULL
                           GROUP BY id_inventario) cfg ON cfg.id_inventario = i.idinventario
                LEFT JOIN (SELECT inventarioid, MIN(sublineaproductoid) AS idsub
                           FROM wms_inventario_linea WHERE estado = 2
                           GROUP BY inventarioid) il ON il.inventarioid = i.idinventario
                LEFT JOIN wms_sublinea_producto sl ON sl.idsublineaproducto = COALESCE(cfg.idsub, il.idsub)
                WHERE i.tipo_elemento = 'P'
                  AND i.estado = '2'
                  -- Tatuados (2) en cualquier almacén + Disponibles (1) del almacén de tránsito
                  -- o cuyo último movimiento con VIN fue una entrada (p. ej. una devolución)
                  AND (ns.estado = '2'
                       OR (ns.estado = '1' AND (" . self::TRANSITO_SQL . "
                           OR EXISTS (SELECT 1 FROM wms_movimientos_inventario_series ms
                                      WHERE ms.id_numeros_serie = ns.id_numeros_serie
                                        AND ms.signo > 0
                                        AND ms.idmovserie = (SELECT MAX(ms2.idmovserie)
                                                             FROM wms_movimientos_inventario_series ms2
                                                             WHERE ms2.id_numeros_serie = ns.id_numeros_serie)))){$disponibles})
                ORDER BY i.descripcion, a.cve_almacen, ns.numero_serie";
        return array_merge($this->select_all($sql), $this->selectUnidadesSinVin($conDisponibles));
    }

    /**
     * Almacenes cuyas unidades se controlan por existencia y no por VIN (XIAN y VELCEN):
     * entran con movimientos de compra sin lote ni VIN generado.
     */
    public const ALMACENES_SIN_VIN = ['ALM-XIAN', 'ALM-VELCEN'];

    /**
     * Unidades sin VIN de los almacenes de ALMACENES_SIN_VIN: existencia del último
     * movimiento vigente por producto y almacén, menos los VIN tatuados que ya tenga
     * ahí (para no contarlos dos veces si después se les generan VINs). Se devuelve un
     * renglón por unidad, con la misma forma que selectUnidades() y numero_serie
     * 'SIN VIN', para que la pantalla y el reporte ejecutivo las cuenten igual.
     */
    public function selectUnidadesSinVin(bool $conDisponibles = false): array
    {
        // Si también se cuentan los VIN Disponibles, se descuentan para no contarlos dos veces
        $estadosVin = $conDisponibles ? "('1','2')" : "('2')";
        // Por prefijo: ALM-XIAN-PT, ALM-XIAN-CUAREN, ALM-VELCEN-PT, ALM-VELCEN-CUAREN...
        $claves = implode(' OR ', array_map(fn($c) => "UPPER(TRIM(a.cve_almacen)) LIKE '" . $c . "%'", self::ALMACENES_SIN_VIN));
        $sql = "SELECT i.idinventario AS inventarioid,
                       i.cve_articulo,
                       i.descripcion,
                       COALESCE(sl.cve_sublinea_producto, 'SIN SUBLINEA') AS sublinea,
                       COALESCE(sl.descripcion, 'Sin sublínea') AS sublinea_desc,
                       a.idalmacen AS almacenid,
                       a.cve_almacen,
                       a.descripcion AS almacen,
                       " . self::PLANTA_SQL . " AS planta,
                       " . self::PLANTA_NOMBRE_SQL . " AS planta_nombre,
                       m.existencia - COALESCE(v.vins, 0) AS cantidad,
                       DATE_FORMAT(m.fecha_movimiento, '%Y-%m-%d') AS fecha
                FROM (SELECT inventarioid, almacenid, MAX(idmovinventario) AS idmov
                      FROM wms_movimientos_inventario
                      WHERE estado = 2
                      GROUP BY inventarioid, almacenid) u
                INNER JOIN wms_movimientos_inventario m ON m.idmovinventario = u.idmov
                INNER JOIN wms_almacenes a ON a.idalmacen = u.almacenid
                INNER JOIN wms_inventario i ON i.idinventario = u.inventarioid
                LEFT JOIN mrp_planta pl ON pl.idplanta = a.plantaid
                LEFT JOIN (SELECT inventarioid, almacenid, COUNT(*) AS vins
                           FROM wms_numeros_series WHERE estado IN $estadosVin
                           GROUP BY inventarioid, almacenid) v
                       ON v.inventarioid = u.inventarioid AND v.almacenid = u.almacenid
                " . self::SUBLINEA_JOIN . "
                WHERE ($claves)
                  AND i.tipo_elemento = 'P'
                  AND i.estado = '2'
                  AND m.existencia - COALESCE(v.vins, 0) > 0
                ORDER BY i.descripcion, a.cve_almacen";
        $out = [];
        foreach ($this->select_all($sql) as $r) {
            $n = (int) $r['cantidad'];
            for ($k = 1; $k <= $n; $k++) {
                $out[] = [
                    'id_numeros_serie' => 'SV-' . $r['almacenid'] . '-' . $r['inventarioid'] . '-' . $k,
                    'numero_serie'  => 'SIN VIN',
                    'sin_vin'       => 1,
                    'color'         => null,
                    'inventarioid'  => $r['inventarioid'],
                    'cve_articulo'  => $r['cve_articulo'],
                    'descripcion'   => $r['descripcion'],
                    'sublinea'      => $r['sublinea'],
                    'sublinea_desc' => $r['sublinea_desc'],
                    'almacenid'     => $r['almacenid'],
                    'cve_almacen'   => $r['cve_almacen'],
                    'almacen'       => $r['almacen'],
                    'planta'        => $r['planta'],
                    'planta_nombre' => $r['planta_nombre'],
                    'en_transito'   => 0,
                    'estado'        => '2',
                    'anio'          => null,
                    'referencia'    => null,
                    'numero_motor'  => null,
                    'vin_origen'    => null,
                    'fecha'         => $r['fecha'],
                ];
            }
        }
        return $out;
    }

    /** JOIN de sublínea (Ingeniería primero, luego wms_inventario_linea) para el alias i = wms_inventario. */
    private const SUBLINEA_JOIN = "LEFT JOIN (SELECT id_inventario, MIN(id_sublineaproducto) AS idsub
                           FROM ing_modelo_configuracion
                           WHERE deleted_at IS NULL AND id_inventario IS NOT NULL
                           GROUP BY id_inventario) cfg ON cfg.id_inventario = i.idinventario
                LEFT JOIN (SELECT inventarioid, MIN(sublineaproductoid) AS idsub
                           FROM wms_inventario_linea WHERE estado = 2
                           GROUP BY inventarioid) il ON il.inventarioid = i.idinventario
                LEFT JOIN wms_sublinea_producto sl ON sl.idsublineaproducto = COALESCE(cfg.idsub, il.idsub)";

    /**
     * Unidades en tránsito del Order delivery plan (wms_odp) por producto y mes de carga.
     * No tienen entrada al inventario; regresa [] si el módulo aún no tiene tablas.
     */
    public function selectTransitoODP(): array
    {
        $t = $this->select("SELECT COUNT(*) AS n FROM information_schema.tables
                            WHERE table_schema = DATABASE() AND table_name = 'wms_odp'");
        if ((int) ($t['n'] ?? 0) === 0) {
            return [];
        }
        return $this->select_all(
            "SELECT o.inventarioid,
                    i.cve_articulo,
                    i.descripcion,
                    COALESCE(sl.cve_sublinea_producto, 'SIN SUBLINEA') AS sublinea,
                    COALESCE(sl.descripcion, 'Sin sublínea') AS sublinea_desc,
                    DATE_FORMAT(o.mes_carga, '%Y-%m') AS mes,
                    SUM(o.qty) AS qty
             FROM wms_odp o
             INNER JOIN wms_inventario i ON i.idinventario = o.inventarioid
             " . self::SUBLINEA_JOIN . "
             GROUP BY o.inventarioid, i.cve_articulo, i.descripcion, sublinea, sublinea_desc, mes"
        );
    }

    /** Renglones del Order delivery plan agrupados por contrato (detalle de la vista En tránsito). */
    public function selectTransitoContratos(): array
    {
        $t = $this->select("SELECT COUNT(*) AS n FROM information_schema.tables
                            WHERE table_schema = DATABASE() AND table_name = 'wms_odp'");
        if ((int) ($t['n'] ?? 0) === 0) {
            return [];
        }
        return $this->select_all(
            "SELECT o.inventarioid,
                    COALESCE(o.contrato, '') AS contrato,
                    COALESCE(o.modelo, '') AS modelo,
                    COALESCE(DATE_FORMAT(o.eta_pod, '%Y-%m-%d'), o.eta_pod_txt, '') AS eta,
                    COALESCE(o.status, '') AS status,
                    DATE_FORMAT(o.mes_carga, '%Y-%m') AS mes,
                    SUM(o.qty) AS qty
             FROM wms_odp o
             GROUP BY o.inventarioid, contrato, modelo, eta, status, mes
             ORDER BY mes, contrato"
        );
    }

    /** [inventarioid => nombre comercial de Ingeniería] de los productos tipo P. */
    public function selectNombresComerciales(): array
    {
        $out = [];
        foreach ($this->select_all(
            "SELECT id_inventario, MIN(nombre_comercial) AS nombre
             FROM ing_modelo_configuracion
             WHERE deleted_at IS NULL AND id_inventario IS NOT NULL
               AND nombre_comercial IS NOT NULL AND TRIM(nombre_comercial) <> ''
             GROUP BY id_inventario"
        ) as $r) {
            $out[(int) $r['id_inventario']] = trim($r['nombre']);
        }
        return $out;
    }

    /**
     * Unidades que ya salieron: un renglón por VIN con factura activa
     * (wms_vin_facturacion, estatus 1/2) o con una salida en el kárdex (Ventas,
     * Salida a fábrica, Devol. compras, Pérdidas, Mermas, Baja depuración...).
     * No cuentan como salida los traspasos (58) ni los ajustes (6).
     * El kárdex del VIN junta los movimientos ligados por wms_movimientos_inventario_series
     * y los que solo traen el VIN en la referencia (cargas anteriores).
     * situacion: SALIO (su último movimiento es una salida), EN_ALMACEN (su último
     * movimiento es una entrada: sigue físicamente aunque esté vendido) o PENDIENTE
     * (facturado sin ningún movimiento de inventario).
     * El distribuidor capturado como fórmula de Excel (=...) se trata como vacío.
     */
    public function selectSalidas(): array
    {
        $sql = "SELECT ns.id_numeros_serie,
                       ns.numero_serie,
                       i.cve_articulo,
                       i.descripcion,
                       an.anio,
                       NULLIF(TRIM(va.color), '') AS color,
                       COALESCE(sl.cve_sublinea_producto, 'SIN SUBLINEA') AS sublinea,
                       COALESCE(cs.descripcion, CASE WHEN f.idfacturacion IS NOT NULL THEN 'Ventas' END) AS tipo_salida,
                       COALESCE(CASE WHEN TRIM(f.distribuidor) LIKE '=%' THEN NULL ELSE NULLIF(TRIM(f.distribuidor), '') END,
                                CASE WHEN TRIM(ms.distribuidor) LIKE '=%' THEN NULL ELSE NULLIF(TRIM(ms.distribuidor), '') END,
                                pv.razon_social, cl.razon_social) AS destinatario,
                       CASE WHEN pv.id_proveedor IS NOT NULL THEN 'Proveedor'
                            WHEN f.idfacturacion IS NOT NULL OR cl.idcliente IS NOT NULL THEN 'Cliente' END AS tipo_destinatario,
                       f.factura,
                       DATE_FORMAT(f.fecha_factura, '%Y-%m-%d') AS fecha_factura,
                       DATE_FORMAT(COALESCE(ms.fecha_movimiento, f.fecha_salida), '%Y-%m-%d') AS fecha_salida,
                       COALESCE(asal.cve_almacen, af.cve_almacen) AS almacen_salida,
                       ms.numero_movimiento,
                       COALESCE(aact.cve_almacen, '') AS almacen_actual,
                       CASE WHEN ult.signo > 0 THEN 'EN_ALMACEN' WHEN ult.signo < 0 THEN 'SALIO' ELSE 'PENDIENTE' END AS situacion
                       FROM wms_numeros_series ns
                       INNER JOIN wms_inventario i ON i.idinventario = ns.inventarioid
                       LEFT JOIN cat_anio_vin an ON an.codigo = SUBSTRING(ns.numero_serie, 10, 1) COLLATE utf8mb4_general_ci
                       LEFT JOIN wms_vin_asociaciones va ON va.id_numeros_serie = ns.id_numeros_serie
                       LEFT JOIN (SELECT id_inventario, MIN(id_sublineaproducto) AS idsub
                           FROM ing_modelo_configuracion
                           WHERE deleted_at IS NULL AND id_inventario IS NOT NULL
                           GROUP BY id_inventario) cfg ON cfg.id_inventario = i.idinventario
                       LEFT JOIN (SELECT inventarioid, MIN(sublineaproductoid) AS idsub
                           FROM wms_inventario_linea WHERE estado = 2
                           GROUP BY inventarioid) il ON il.inventarioid = i.idinventario
                       LEFT JOIN wms_sublinea_producto sl ON sl.idsublineaproducto = COALESCE(cfg.idsub, il.idsub)
                       LEFT JOIN wms_vin_facturacion f ON f.id_numeros_serie = ns.id_numeros_serie AND f.estatus IN (1, 2)
                       LEFT JOIN wms_almacenes af ON af.idalmacen = f.almacenid_salida
                       LEFT JOIN (SELECT k.id_numeros_serie,
                                  MAX(CASE WHEN k.signo < 0 AND cm.cve_concep_mov NOT IN ('6', '58') THEN k.idmov END) AS idmov_salida,
                                  MAX(k.idmov) AS idmov_ultimo
                           FROM (SELECT x.id_numeros_serie, m.idmovinventario AS idmov, m.signo, m.concepmovid
                                 FROM wms_movimientos_inventario_series x
                                 INNER JOIN wms_movimientos_inventario m ON m.idmovinventario = x.idmovinventario
                                 UNION
                                 SELECT s2.id_numeros_serie, m.idmovinventario, m.signo, m.concepmovid
                                 FROM wms_movimientos_inventario m
                                 INNER JOIN wms_numeros_series s2 ON s2.numero_serie = m.referencia
                                 WHERE m.estado <> 0
                                   AND NOT EXISTS (SELECT 1 FROM wms_movimientos_inventario_series x2
                                                   WHERE x2.idmovinventario = m.idmovinventario)) k
                           LEFT JOIN wms_conceptos_mov cm ON cm.idconcepmov = k.concepmovid
                           GROUP BY k.id_numeros_serie) kd ON kd.id_numeros_serie = ns.id_numeros_serie
                       LEFT JOIN wms_movimientos_inventario ms ON ms.idmovinventario = kd.idmov_salida
                       LEFT JOIN wms_conceptos_mov cs ON cs.idconcepmov = ms.concepmovid
                       LEFT JOIN wms_almacenes asal ON asal.idalmacen = ms.almacenid
                       LEFT JOIN wms_movimientos_inventario ult ON ult.idmovinventario = kd.idmov_ultimo
                       LEFT JOIN prv_cat_proveedores pv ON pv.id_proveedor = ms.id_proveedor
                       LEFT JOIN cli_clientes cl ON cl.idcliente = ms.id_cliente
                       LEFT JOIN wms_almacenes aact ON aact.idalmacen = ns.almacenid
                       WHERE i.tipo_elemento = 'P'
                         AND ns.estado <> '0'
                         AND (f.idfacturacion IS NOT NULL OR kd.idmov_salida IS NOT NULL)
                       ORDER BY COALESCE(ms.fecha_movimiento, f.fecha_factura) DESC, ns.numero_serie";
        return $this->select_all($sql);
    }
}
