<?php
namespace Requests\Srv_ordenes;

abstract class BaseOrdenRequest extends \Requests
{
    protected array $fields = [];

    public function all(): array
    {
        return array_intersect_key($this->data, array_flip($this->fields));
    }

    protected function text(array $row, string $key, string $path, bool $required = false): void
    {
        $value = $row[$key] ?? null;
        if ($value === null && !$required) {
            return;
        }
        if (!is_string($value) || ($required && trim($value) === '')) {
            $this->addError($path, $required ? 'Se requiere texto no vacío.' : 'Debe ser texto.');
        }
    }

    protected function integer(mixed $value, string $path, int $minimum = 1): void
    {
        if (is_bool($value) || !is_scalar($value)
            || filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < $minimum) {
            $this->addError($path, 'Debe ser un entero mayor o igual a ' . $minimum . '.');
        }
    }

    protected function number(mixed $value, string $path): void
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) {
            $this->addError($path, 'Debe ser un número no negativo.');
        }
    }

    protected function dateValue(mixed $value, string $path, string $format = 'Y-m-d'): void
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!' . $format, $value) : false;
        if (!$date || $date->format($format) !== $value) {
            $this->addError($path, 'Fecha no válida; formato esperado: ' . $format . '.');
        }
    }

    protected function headerFields(bool $create): void
    {
        if ($create) {
            if (is_string($this->input('vin'))) {
                $this->data['vin'] = strtoupper(trim($this->data['vin']));
            }
            if (!is_string($this->input('vin')) || strlen($this->data['vin']) !== 17) {
                $this->addError('vin', 'Debe tener 17 caracteres.');
            }
            $type = $this->input('tipo_servicio');
            // Solo formato: si existe y está disponible lo valida el servicio contra el catálogo.
            if (!is_string($type) || !preg_match('/^[a-z0-9_]{1,20}$/D', $type)) {
                $this->addError('tipo_servicio', 'Tipo de servicio no válido.');
            }
        }
        if ($create || array_key_exists('descripcion_solicitud', $this->data)) {
            $this->text($this->data, 'descripcion_solicitud', 'descripcion_solicitud', true);
        }
        $this->text($this->data, 'ubicacion', 'ubicacion');
        foreach (['responsableid' => 1, 'kilometraje' => 0] as $key => $minimum) {
            if (isset($this->data[$key])) {
                $this->integer($this->data[$key], $key, $minimum);
            }
        }
        if (isset($this->data['fecha_compromiso'])) {
            $this->dateValue($this->data['fecha_compromiso'], 'fecha_compromiso');
        }
    }

    protected function comment(bool $required, string $field = 'comentario'): void
    {
        $this->text($this->data, $field, $field, $required);
        $value = $this->input($field);
        if (is_string($value)) {
            $this->data[$field] = trim($value);
            if ($required && mb_strlen($this->data[$field], 'UTF-8') < 10) {
                $this->addError($field, 'Debe tener al menos 10 caracteres.');
            }
        }
    }

    protected function rows(mixed $value, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->addError($path, 'Debe ser un arreglo.');
            return [];
        }
        $rows = [];
        foreach ($value as $i => $row) {
            if (!is_array($row)) {
                $this->addError($path . '.' . $i, 'Debe ser un objeto.');
            } else {
                $rows[$i] = $row;
            }
        }
        return $rows;
    }

    protected function estimate(array $row, string $path, bool $material = false): void
    {
        $this->text($row, 'descripcion', $path . '.descripcion', true);
        if ($material) {
            $this->text($row, 'unidad', $path . '.unidad', true);
        }
        foreach ($material ? ['cantidad_estimada', 'costo_unitario_estimado'] : ['horas_estimadas', 'costo_estimado'] as $key) {
            $this->number($row[$key] ?? null, $path . '.' . $key);
        }
        $id = $material ? 'idmaterial' : 'idactividad';
        if (array_key_exists($id, $row)) {
            $this->integer($row[$id], $path . '.' . $id);
        }
    }

    protected function materials(mixed $value, string $path): void
    {
        foreach ($this->rows($value, $path) as $i => $row) {
            $this->estimate($row, $path . '.' . $i, true);
        }
    }

    /** Solo estructura: obligatorios y tipos de dato dependen de la configuración de la OT. */
    protected function technicalFields(array $row, string $path): void
    {
        if (!isset($row['campos'])) {
            return;
        }
        foreach ($this->rows($row['campos'], $path) as $i => $field) {
            $this->text($field, 'clave', $path . '.' . $i . '.clave', true);
            if (isset($field['valor']) && !is_scalar($field['valor'])) {
                $this->addError($path . '.' . $i . '.valor', 'Debe ser texto o número.');
            }
        }
    }

    protected function answers(): array
    {
        $value = $this->input('respuestas');
        if (is_string($value)) {
            // Sin associative para distinguir un arreglo JSON de un objeto JSON.
            $decoded = json_decode($value);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                $this->addError('respuestas', 'Debe ser un arreglo JSON válido.');
                return [];
            }
            $value = json_decode($value, true);
            $this->data['respuestas'] = $value;
        }
        return $this->rows($value, 'respuestas');
    }

    protected function uploads(string $field, bool $required = false): int
    {
        $file = $_FILES[$field] ?? null;
        if ($file === null) {
            if ($required) {
                $this->addError($field, 'Se requiere al menos un archivo.');
            }
            return 0;
        }
        if (!is_array($file) || !array_key_exists('error', $file)) {
            $this->addError($field, 'Carga HTTP no válida.');
            return 0;
        }
        $errors = is_array($file['error']) ? $file['error'] : [$file['error']];
        $sizes = is_array($file['size'] ?? null) ? $file['size'] : [$file['size'] ?? null];
        $count = 0;
        foreach ($errors as $i => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $count++;
            if ($error !== UPLOAD_ERR_OK) {
                $this->addError($field . '.' . $i, 'No se pudo recibir el archivo.');
            } elseif (!is_int($sizes[$i] ?? null) || $sizes[$i] <= 0 || $sizes[$i] > 10 * 1024 * 1024) {
                $this->addError($field . '.' . $i, 'El archivo debe pesar entre 1 byte y 10 MB.');
            }
        }
        if ($required && $count === 0) {
            $this->addError($field, 'Se requiere al menos un archivo.');
        }
        if ($count > 10) {
            $this->addError($field, 'Máximo 10 archivos por petición.');
        }
        return $count;
    }
}
