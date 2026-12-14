<?php

enum ServiceOrderStatusEnum: string
{
    case REGISTRADA = 'registrada';
    case INSPECCIONADA = 'inspeccionada';
    case POR_AUTORIZAR = 'por_autorizar';
    case AUTORIZADA = 'autorizada';
    case EN_PROCESO = 'en_proceso';
    case ADICIONAL_POR_AUTORIZAR = 'adicional_por_autorizar';
    case EN_CALIDAD = 'en_calidad';
    case LIBERADA = 'liberada';
    case FINALIZADA = 'finalizada';
    case CANCELADA = 'cancelada';

    public function label(): string
    {
        return match ($this) {
            self::REGISTRADA => 'Registrada',
            self::INSPECCIONADA => 'Inspeccionada',
            self::POR_AUTORIZAR => 'Por autorizar',
            self::AUTORIZADA => 'Autorizada',
            self::EN_PROCESO => 'En proceso',
            self::ADICIONAL_POR_AUTORIZAR => 'Adicional por autorizar',
            self::EN_CALIDAD => 'En calidad',
            self::LIBERADA => 'Liberada',
            self::FINALIZADA => 'Finalizada',
            self::CANCELADA => 'Cancelada',
        };
    }

    public function isFinal(): bool
    {
        return $this === self::FINALIZADA || $this === self::CANCELADA;
    }
}
