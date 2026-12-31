<?php
namespace Requests\Srv_ordenes;

abstract class BaseOrdenRequest extends \Requests
{
    protected array $fields = [];
    /** Bytes de los archivos recibidos por uploads() en esta petición. */
    protected int $uploadBytes = 0;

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

    protected function overtimeFields(array $row, string $path = ''): void
    {
        if (array_key_exists('es_extra', $row) && !is_bool($row['es_extra'])) {
            $this->addError($path . 'es_extra', 'Debe ser verdadero o falso.');
        }
        if (!array_key_exists('extra_desde', $row)) {
            return;
        }
        if (array_key_exists('es_extra', $row)) {
            $this->addError($path . 'extra_desde', 'Indica la marca o la hora de corte.');
        }
        $cut = $row['extra_desde'];
        if (is_string($cut) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/D', $cut)) {
            $this->dateValue($cut, $path . 'extra_desde', strlen($cut) === 5 ? 'H:i' : 'H:i:s');
        } else {
            $this->dateValue($cut, $path . 'extra_desde', 'Y-m-d H:i:s');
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

    protected function estimate(array $row, string $path, bool $material = false, bool $requireProvider = false): void
    {
        $catalogMaterial = $material && isset($row['idinsumo']);
        $this->text($row, 'descripcion', $path . '.descripcion', !$catalogMaterial);
        if ($material) {
            $this->text($row, 'unidad', $path . '.unidad', !$catalogMaterial);
            if ($catalogMaterial) {
                $this->integer($row['idinsumo'], $path . '.idinsumo');
            }
        }
        $provider = !$material && ($row['tipo_ejecutor'] ?? 'tecnico') === 'proveedor';
        if (!$material) {
            if (!in_array($row['tipo_ejecutor'] ?? 'tecnico', ['tecnico', 'proveedor'], true)) {
                $this->addError($path . '.tipo_ejecutor', 'Selecciona técnico o proveedor.');
            }
            if ($provider) {
                if (($requireProvider || isset($row['idproveedor_mrp']))
                    && \Srv_proveedorMrpModel::normalizeId($row['idproveedor_mrp'] ?? null) === null) {
                    $this->addError($path . '.idproveedor_mrp', 'Selecciona un proveedor válido.');
                }
                if (isset($row['horas_estimadas']) && (!is_numeric($row['horas_estimadas']) || (float)$row['horas_estimadas'] !== 0.0)) {
                    $this->addError($path . '.horas_estimadas', 'El proveedor no registra horas.');
                }
            } elseif (isset($row['idproveedor_mrp'])) {
                $this->addError($path . '.idproveedor_mrp', 'Una actividad interna no tiene proveedor.');
            }
        }
        if (!$material && array_key_exists('costo_estimado', $row)) {
            $this->addError($path . '.costo_estimado', 'El importe se calcula con la tarifa o se registra al cargar la cotización.');
        }
        if ($catalogMaterial && array_key_exists('costo_unitario_estimado', $row)) {
            $this->addError($path . '.costo_unitario_estimado', 'El costo se calcula con el promedio de la planta.');
        }
        if (!$material && !$provider && isset($row['tecnicoid'])) {
            $this->integer($row['tecnicoid'], $path . '.tecnicoid');
        }
        foreach ($material ? ($catalogMaterial ? ['cantidad_estimada'] : ['cantidad_estimada', 'costo_unitario_estimado']) : ($provider ? [] : ['horas_estimadas']) as $key) {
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

    /** Cuenta los archivos del campo, también anidados (foto_reactivo[clave][]); $max es por campo. */
    protected function uploads(string $field, bool $required = false, int $max = 10): int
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
        $errors = $this->flatten(is_array($file['error']) ? $file['error'] : [$file['error']], $field);
        $sizes = $this->flatten(is_array($file['size'] ?? null) ? $file['size'] : [$file['size'] ?? null], $field);
        $count = 0;
        foreach ($errors as $path => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $count++;
            if ($error !== UPLOAD_ERR_OK) {
                $this->addError($path, 'No se pudo recibir el archivo.');
            } elseif (!is_int($sizes[$path] ?? null) || $sizes[$path] <= 0 || $sizes[$path] > 10 * 1024 * 1024) {
                $this->addError($path, 'El archivo debe pesar entre 1 byte y 10 MB.');
            } else {
                $this->uploadBytes += $sizes[$path];
            }
        }
        if ($required && $count === 0) {
            $this->addError($field, 'Se requiere al menos un archivo.');
        }
        if ($count > $max) {
            $this->addError($field, $max === 10 ? 'Máximo 10 archivos por petición.' : "Máximo {$max} archivos por envío.");
        }
        return $count;
    }

    /** Límites de un envío de inspección o dictamen, con todos sus archivos. */
    protected function sendLimits(int $count): void
    {
        $max = \Srv_evidenciasService::MAX_ARCHIVOS_ENVIO;
        if ($count > $max) {
            $this->addError('archivos', "Máximo {$max} archivos por envío, contando fotos generales, fotos por reactivo y PDI.");
        }
        if ($this->uploadBytes > \Srv_evidenciasService::MAX_BYTES_ENVIO) {
            $this->addError('archivos', 'Los archivos suman más de 100 MB, el máximo por envío.');
        }
    }

    /**
     * Si el cuerpo supera post_max_size (100M), PHP lo descarta y $_POST y $_FILES llegan vacíos:
     * sin este aviso, el error parecería un formulario incompleto.
     */
    protected function bodyTooLarge(): bool
    {
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) <= \Srv_evidenciasService::MAX_BYTES_ENVIO) {
            return false;
        }
        $this->addError('archivos', 'El envío pesa más de 100 MB y el servidor lo descartó. Reduce el número o el tamaño de los archivos.');
        return true;
    }

    /** [ruta => valor] de un arreglo anidado de $_FILES, p. ej. foto_reactivo.color.0. */
    private function flatten(array $values, string $path): array
    {
        $flat = [];
        foreach ($values as $key => $value) {
            $flat += is_array($value) ? $this->flatten($value, $path . '.' . $key) : [$path . '.' . $key => $value];
        }
        return $flat;
    }
}
