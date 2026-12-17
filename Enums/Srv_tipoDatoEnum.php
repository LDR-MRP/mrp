<?php

/** Tipo de dato de un campo técnico (srv_cat_campos.tipo_dato). */
enum Srv_tipoDatoEnum: string
{
    case TEXTO = 'texto';
    case NUMERO = 'numero';
    case LISTA = 'lista';

    public function label(): string
    {
        return match ($this) {
            self::TEXTO => 'Texto',
            self::NUMERO => 'Número',
            self::LISTA => 'Lista de opciones',
        };
    }
}
