<?php

enum Srv_tipoServicioEnum: string
{
    case PINTURA = 'pintura';
    case MECANICA = 'mecanica';

    public function label(): string
    {
        return match ($this) {
            self::PINTURA => 'Pintura',
            self::MECANICA => 'Mecánica',
        };
    }

    public function qualityChecklist(): Srv_checklistEnum
    {
        return match ($this) {
            self::PINTURA => Srv_checklistEnum::CALIDAD_PINTURA,
            self::MECANICA => Srv_checklistEnum::CALIDAD_MECANICA,
        };
    }
}
