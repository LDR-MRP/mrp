<?php

class Srv_almacenCatalogoModel extends Srv_inventarioCatalogoBaseModel
{
    public const CENTRO = 'srv_cat_centros_consumo';
    public const MOTIVO = 'srv_cat_motivos_movimiento';
    public const PARAMETRO = 'srv_cat_parametros';
    protected const TABLES = [
        self::CENTRO => [['idcentro'], ['plantaid', 'clave', 'nombre'], ['plantaid', 'clave']],
        self::MOTIVO => [['idmotivo'], ['clave', 'nombre', 'aplica_a', 'requiere_texto'], ['aplica_a', 'clave']],
        self::PARAMETRO => [['clave'], ['valor']],
    ];
}
