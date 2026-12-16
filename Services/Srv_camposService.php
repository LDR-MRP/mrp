<?php

/**
 * Configuración congelada de la OT (srv_tra_ordenes.config_servicio) y validación de los
 * campos técnicos contra ella. Sin BD: lo comparten el alcance y el trabajo adicional.
 */
class Srv_camposService
{
    private const MAX_TEXTO = 500;

    /** null si la OT se abrió con el código anterior y aún no tiene configuración. */
    public function configOf(array $orden): ?array
    {
        $config = $orden['config_servicio'] ?? null;
        return $config === null ? null : json_decode($config, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Filas listas para srv_tra_actividad_campos, en el orden de la configuración.
     * Del cliente solo se toman clave y valor; lo demás sale de la configuración.
     * $path antecede a las llaves de error, p. ej. 'actividades.0.'.
     */
    public function rows(?array $config, mixed $values, string $path = ''): array
    {
        $fields = array_column($config['campos'] ?? [], null, 'clave');
        $errors = [];
        $received = [];
        if (!is_array($values ?? [])) {
            $this->invalid([$path . 'campos' => 'Debe ser un arreglo.']);
        }
        foreach ($values ?? [] as $i => $row) {
            $key = is_array($row) ? ($row['clave'] ?? null) : null;
            if (!is_string($key) || !isset($fields[$key])) {
                $errors["{$path}campos.{$i}"] = 'El campo no pertenece al tipo de servicio de la OT.';
            } elseif (array_key_exists($key, $received)) {
                $errors["{$path}campos.{$key}"] = 'El campo está repetido.';
            } else {
                $value = $row['valor'] ?? null;
                $received[$key] = is_string($value) ? trim($value) : $value;
            }
        }
        $rows = [];
        foreach ($fields as $key => $field) {
            $value = $received[$key] ?? null;
            if ($value === null || $value === '') {
                if ($field['obligatorio'] && !isset($errors["{$path}campos.{$key}"])) {
                    $errors["{$path}campos.{$key}"] = "{$field['etiqueta']} es obligatorio.";
                }
                continue;
            }
            $row = $this->value($field, $value);
            if (is_string($row)) {
                $errors["{$path}campos.{$key}"] = $row;
                continue;
            }
            $rows[] = $row + [
                'idcampo' => $field['idcampo'], 'clave' => $field['clave'],
                'etiqueta' => $field['etiqueta'], 'tipo_dato' => $field['tipo_dato'],
            ];
        }
        if ($errors) {
            $this->invalid($errors);
        }
        return $rows;
    }

    /** Arreglo con valor e idopcion, o el mensaje de error. */
    private function value(array $field, mixed $value): array|string
    {
        switch (Srv_tipoDatoEnum::from($field['tipo_dato'])) {
            case Srv_tipoDatoEnum::TEXTO:
                if (!is_string($value)) {
                    return 'Debe ser texto.';
                }
                return mb_strlen($value, 'UTF-8') > self::MAX_TEXTO
                    ? 'Máximo ' . self::MAX_TEXTO . ' caracteres.' : ['valor' => $value, 'idopcion' => null];
            case Srv_tipoDatoEnum::NUMERO:
                return is_numeric($value) && is_finite((float)$value)
                    ? ['valor' => (string)$value, 'idopcion' => null] : 'Debe ser un número.';
            case Srv_tipoDatoEnum::LISTA:
                $id = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);
                foreach ($field['opciones'] as $option) {
                    if ($option['idopcion'] === $id) {
                        return ['valor' => $option['etiqueta'], 'idopcion' => $id];
                    }
                }
                return 'Selecciona una opción de la lista.';
        }
    }

    private function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
