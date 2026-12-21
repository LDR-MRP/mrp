<?php

class Srv_insumoModel extends Srv_inventarioCatalogoBaseModel
{
    public const INSUMO = 'srv_cat_insumos';
    public const UNIDAD = 'srv_cat_unidades';
    public const CONVERSION = 'srv_cat_insumo_conversiones';
    protected const TABLES = [
        self::INSUMO => [['idinsumo'], ['clave', 'descripcion', 'idunidad', 'variacion_pct'], ['clave']],
        self::UNIDAD => [['idunidad'], ['clave', 'nombre', 'decimales'], ['clave']],
        self::CONVERSION => [['idinsumo', 'idunidad'], ['factor']],
    ];

    public function hasMovements(int $id): bool
    {
        return (bool)$this->select('SELECT idlinea FROM srv_tra_alm_lineas WHERE idinsumo = ? LIMIT 1 FOR UPDATE', [$id]);
    }

    public function hasConversionsOrLevels(int $id): bool
    {
        return (bool)$this->select('SELECT idunidad FROM srv_cat_insumo_conversiones WHERE idinsumo = ? LIMIT 1 FOR UPDATE', [$id])
            || (bool)$this->select('SELECT idalmacen FROM srv_cat_niveles_inventario WHERE idinsumo = ? LIMIT 1 FOR UPDATE', [$id]);
    }

    public function hasStock(int $id): bool
    {
        return (bool)$this->select('SELECT idalmacen FROM srv_tra_existencias WHERE idinsumo = ? AND cantidad > 0 LIMIT 1 FOR UPDATE', [$id]);
    }

    public function unitInUse(int $id): bool
    {
        return (bool)$this->select('SELECT idinsumo FROM srv_cat_insumos WHERE idunidad = ? AND estado != 0 LIMIT 1 FOR UPDATE', [$id])
            || (bool)$this->select('SELECT idinsumo FROM srv_cat_insumo_conversiones WHERE idunidad = ? AND estado = 2 LIMIT 1 FOR UPDATE', [$id]);
    }

    public function conversionExists(int $supply, int $unit): bool
    {
        return (bool)$this->select('SELECT idunidad FROM srv_cat_insumo_conversiones WHERE idinsumo = ? AND idunidad = ? LIMIT 1 FOR UPDATE', [$supply, $unit]);
    }
}
