<?php

enum ServiceTypeEnum: string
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

    public function qualityChecklist(): ServiceChecklistEnum
    {
        return match ($this) {
            self::PINTURA => ServiceChecklistEnum::CALIDAD_PINTURA,
            self::MECANICA => ServiceChecklistEnum::CALIDAD_MECANICA,
        };
    }
}
