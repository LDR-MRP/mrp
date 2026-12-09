<?php

class Inv_kardexModel extends Mysql
{

    public function __construct()
    {
        parent::__construct();
    }

    public function selectProductos()
    {
        $sql = "SELECT idinventario, cve_articulo, descripcion, tipo_elemento
            FROM wms_inventario
            WHERE estado = 2 AND tipo_elemento IN ('P', 'H', 'C', 'R', 'I')";
        return $this->select_all($sql);
    }

    public function selectProductoKardex(int $inventarioid)
    {
        $sql = "SELECT 
            i.idinventario,
            i.cve_articulo,
            i.descripcion,
            i.unidad_salida,
            i.unidad_entrada,
            i.ubicacion,
            i.ultimo_costo,
            i.tipo_elemento,
            f.foto
        FROM wms_inventario i
        LEFT JOIN wms_fotos_inventario f 
            ON f.inventarioid = i.idinventario
        WHERE i.idinventario = $inventarioid
        AND i.estado = 2
        AND i.tipo_elemento IN ('P', 'H', 'C', 'R', 'I')
        LIMIT 1";

        return $this->select($sql);
    }

    public function selectResumenKardex(int $inventarioid)
    {
        $sql = "SELECT 
                MAX(CASE WHEN signo = 1 THEN fecha_movimiento END) AS fecha_ultima_compra,
                SUM(cantidad * signo) AS existencia,
                AVG(CASE WHEN signo = 1 THEN costo_cantidad END) AS costo_promedio
            FROM wms_movimientos_inventario
            WHERE inventarioid = $inventarioid
            AND estado = 2";

        return $this->select($sql);
    }



    /**
     * Movimientos del kardex.
     * El saldo (existencia) se calcula sobre TODOS los movimientos del producto
     * (o del almacén, si se filtra por almacén) y DESPUÉS se aplican los filtros
     * de concepto y fechas. Así el saldo de cada renglón es el real aunque se
     * filtre un periodo (antes arrancaba en 0 al filtrar por fecha).
     */
    public function selectKardex(
        int $inventarioid,
        int $almacen = 0,
        int $concepto = 0,
        string $fechaInicio = '',
        string $fechaFin = ''
    ) {
        $params = [$inventarioid];
        $whereBase = "m.inventarioid = ? AND m.estado = 2";
        if ($almacen > 0) {
            $whereBase .= " AND m.almacenid = ?";
            $params[] = $almacen;
        }

        $whereExt = [];
        if ($concepto > 0) {
            $whereExt[] = "k.concepmovid = ?";
            $params[] = $concepto;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio)) {
            $whereExt[] = "DATE(k.fecha_movimiento) >= ?";
            $params[] = $fechaInicio;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
            $whereExt[] = "DATE(k.fecha_movimiento) <= ?";
            $params[] = $fechaFin;
        }

        $sql = "SELECT k.*
            FROM (
                SELECT
                    m.idmovinventario,
                    m.numero_movimiento,
                    m.cantidad,
                    m.costo_cantidad,
                    m.signo,
                    m.fecha_movimiento,
                    m.concepmovid,
                    c.descripcion AS concepto,
                    a.descripcion AS almacen,
                    SUM(m.cantidad * m.signo)
                        OVER (ORDER BY m.fecha_movimiento, m.idmovinventario) AS existencia
                FROM wms_movimientos_inventario m
                INNER JOIN wms_conceptos_mov c ON c.idconcepmov = m.concepmovid
                INNER JOIN wms_almacenes a     ON a.idalmacen = m.almacenid
                WHERE $whereBase
            ) k"
            . (empty($whereExt) ? "" : " WHERE " . implode(" AND ", $whereExt))
            . " ORDER BY k.fecha_movimiento, k.idmovinventario";

        return $this->select_all($sql, $params);
    }

    public function selectAlmacenes()
    {
        $sql = "SELECT idalmacen, descripcion FROM wms_almacenes WHERE estado = 2";
        return $this->select_all($sql);
    }

    public function selectConceptos()
    {
        $sql = "SELECT idconcepmov, descripcion FROM wms_conceptos_mov WHERE estado = 2";
        return $this->select_all($sql);
    }

    public function selectTotalesKardex(int $inventarioid)
    {
        $sql = "SELECT
                SUM(cantidad * signo) AS total_existencia,
                SUM(CASE WHEN signo = 1 THEN cantidad ELSE 0 END) AS total_entradas,
                SUM(CASE WHEN signo = -1 THEN cantidad ELSE 0 END) AS total_salidas,
                SUM(CASE WHEN signo = 1 THEN costo_cantidad ELSE 0 END) AS total_compras
            FROM wms_movimientos_inventario
            WHERE inventarioid = $inventarioid
            AND estado = 2";

        return $this->select($sql);
    }

    public function selectFotosProducto(int $inventarioid)
    {
        $sql = "SELECT foto 
            FROM wms_fotos_inventario 
            WHERE inventarioid = $inventarioid";

        return $this->select_all($sql);
    }
}
