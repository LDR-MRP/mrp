<?php

class Srv_vinConsultaModel extends Mysql
{
    protected string $table = 'wms_numeros_series';

    public function __construct()
    {
        parent::__construct();
    }

    /** Solo lectura de unidades físicas; estados 2 o 3, supuesto P-02. */
    public function findByVin(string $vin): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT ns.numero_serie, ns.id_numeros_serie, ns.estado AS estado_wms,
                    i.descripcion,
                    (SELECT d.marca FROM ing_modelo_detalle d
                     WHERE d.id_sublineaproducto = sl.idsublineaproducto AND d.deleted_at IS NULL
                     ORDER BY d.id_modelo_detalle DESC LIMIT 1) AS marca,
                    COALESCE(sl.descripcion, i.descripcion) AS modelo,
                    an.anio, NULLIF(TRIM(va.color), ?) AS color
             FROM {$this->table} ns
             INNER JOIN wms_inventario i ON i.idinventario = ns.inventarioid
             LEFT JOIN wms_vin_asociaciones va ON va.id_numeros_serie = ns.id_numeros_serie
             LEFT JOIN cat_anio_vin an
                 ON an.codigo = SUBSTRING(ns.numero_serie, 10, 1) COLLATE utf8mb4_general_ci
             LEFT JOIN wms_sublinea_producto sl ON sl.idsublineaproducto = COALESCE(
                 (SELECT MIN(mc.id_sublineaproducto) FROM ing_modelo_configuracion mc
                  WHERE mc.id_inventario = i.idinventario AND mc.deleted_at IS NULL LIMIT 1),
                 (SELECT MIN(il.sublineaproductoid) FROM wms_inventario_linea il
                  WHERE il.inventarioid = i.idinventario AND il.estado = ? LIMIT 1)
             )
             WHERE ns.numero_serie = ? AND ns.estado IN (?, ?) LIMIT 1"
        );
        $statement->execute(['', 2, $vin, '2', '3']);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }
}
