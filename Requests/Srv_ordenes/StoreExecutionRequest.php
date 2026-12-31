<?php
namespace Requests\Srv_ordenes;

class StoreExecutionRequest extends BaseOrdenRequest
{
    protected array $fields = ['actividades', 'materiales'];

    public function rules(): void
    {
        foreach ($this->rows($this->input('actividades'), 'actividades') as $i => $row) {
            $path = 'actividades.' . $i;
            $this->integer($row['idactividad'] ?? null, $path . '.idactividad');
            $this->overtimeFields($row, $path . '.');
            if ((array_key_exists('es_extra', $row) || array_key_exists('extra_desde', $row))
                && !isset($row['captura_manual']) && !isset($row['motivo_captura'])) {
                $this->addError($path . '.captura_manual', 'Usa la captura manual para registrar horas extra.');
            }
            foreach (['captura_manual', 'iniciar_proveedor'] as $action) {
                if (array_key_exists($action, $row) && $row[$action] !== true) {
                    $this->addError($path . '.' . $action, 'Debe ser verdadero.');
                }
            }
            if (array_key_exists('captura_manual', $row) || array_key_exists('motivo_captura', $row)) {
                $this->dateValue($row['fecha_inicio'] ?? null, $path . '.fecha_inicio', 'Y-m-d H:i:s');
                $this->dateValue($row['fecha_fin'] ?? null, $path . '.fecha_fin', 'Y-m-d H:i:s');
                // El servicio conoce el ejecutor de la actividad y exige motivo al técnico.
                $this->text($row, 'motivo_captura', $path . '.motivo_captura');
                if (is_string($row['motivo_captura'] ?? null) && mb_strlen($row['motivo_captura']) > 400) {
                    $this->addError($path . '.motivo_captura', 'Máximo 400 caracteres.');
                }
            }
            // La actividad y su inicio guardado se comprueban en el servicio, con la OT bloqueada.
            if (array_key_exists('fecha_inicio', $row)) {
                $this->dateValue($row['fecha_inicio'], $path . '.fecha_inicio', 'Y-m-d H:i:s');
            }
            if (isset($row['fecha_fin'])) {
                $this->dateValue($row['fecha_fin'], $path . '.fecha_fin', 'Y-m-d H:i:s');
                if (is_string($row['fecha_inicio'] ?? null) && is_string($row['fecha_fin'])
                    && $row['fecha_fin'] < $row['fecha_inicio']) {
                    $this->addError($path . '.fecha_fin', 'No puede ser anterior al inicio.');
                }
            }
            foreach (['horas_reales', 'costo_real'] as $key) {
                if (isset($row[$key])) {
                    $this->number($row[$key], $path . '.' . $key);
                }
            }
            $this->text($row, 'observaciones', $path . '.observaciones');
        }
        foreach ($this->rows($this->input('materiales'), 'materiales') as $i => $row) {
            $path = 'materiales.' . $i;
            $this->integer($row['idmaterial'] ?? null, $path . '.idmaterial');
            foreach (['cantidad_consumida', 'costo_unitario_real'] as $key) {
                $this->number($row[$key] ?? null, $path . '.' . $key);
            }
        }
    }
}
