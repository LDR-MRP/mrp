<?php

enum ServiceChecklistEnum: string
{
    case INSPECCION_INICIAL = 'inspeccion_inicial';
    case CALIDAD_PINTURA = 'calidad_pintura';
    case CALIDAD_MECANICA = 'calidad_mecanica';

    public static function items(string $tipo): array
    {
        $checklist = self::tryFrom($tipo);
        if ($checklist === null) {
            throw new InvalidArgumentException('Tipo de checklist no válido.');
        }

        $descriptions = match ($checklist) {
            self::INSPECCION_INICIAL => [
                'carroceria' => 'Carrocería', 'danos_visibles' => 'Daños visibles',
                'pintura' => 'Pintura', 'cristales_faros_espejos' => 'Cristales, faros y espejos',
                'accesorios' => 'Accesorios', 'fluidos' => 'Fluidos', 'llaves' => 'Llaves',
                'interior' => 'Interior', 'combustible' => 'Combustible',
            ],
            self::CALIDAD_PINTURA => [
                'color' => 'Color', 'acabado' => 'Acabado', 'uniformidad' => 'Uniformidad',
                'sin_defectos' => 'Sin defectos', 'limpieza' => 'Limpieza',
            ],
            self::CALIDAD_MECANICA => [
                'funcionamiento' => 'Funcionamiento', 'reparaciones' => 'Reparaciones',
                'pruebas' => 'Pruebas', 'sin_fallas' => 'Sin fallas',
            ],
        };
        $options = $checklist === self::INSPECCION_INICIAL
            ? ['ok', 'con_observacion', 'no_aplica'] : ['aprobado', 'rechazado'];
        $items = [];
        foreach ($descriptions as $key => $description) {
            $items[] = [
                'clave' => $key, 'descripcion' => $description, 'obligatorio' => true,
                'opciones' => $key === 'combustible' ? ['vacio', '1/4', '1/2', '3/4', 'lleno'] : $options,
            ];
        }
        return $items;
    }

    /** Devuelve errores indexados por clave del reactivo (o respuestas.<índice>). */
    public static function validate(string $tipo, array $respuestas): array
    {
        if (self::tryFrom($tipo) === null) {
            return ['tipo' => 'Tipo de checklist no válido.'];
        }
        $items = array_column(self::items($tipo), null, 'clave');
        $seen = [];
        $errors = [];
        foreach ($respuestas as $index => $answer) {
            if (!is_array($answer) || !isset($answer['clave']) || !is_string($answer['clave'])) {
                $errors['respuestas.' . $index] = 'La respuesta debe incluir una clave válida.';
                continue;
            }
            $key = $answer['clave'];
            if (!isset($items[$key])) {
                $errors[$key] = 'La clave no pertenece al checklist.';
                continue;
            }
            if (isset($seen[$key])) {
                $errors[$key] = 'La clave está repetida.';
                continue;
            }
            $seen[$key] = true;
            if (!in_array($answer['valor'] ?? null, $items[$key]['opciones'], true)) {
                $errors[$key] = 'El valor no es una opción válida.';
            } elseif (isset($answer['comentario']) && !is_string($answer['comentario'])) {
                $errors[$key] = 'El comentario debe ser texto.';
            }
        }
        foreach ($items as $key => $item) {
            if ($item['obligatorio'] && !isset($seen[$key])) {
                $errors[$key] = 'La respuesta es obligatoria.';
            }
        }
        return $errors;
    }
}
