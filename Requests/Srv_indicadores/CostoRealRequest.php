<?php
namespace Requests\Srv_indicadores;

class CostoRealRequest extends \Requests
{
    public const RUBROS = ['materiales', 'mano_obra', 'servicios_externos'];

    public function __construct(array $query, private bool $excel = false)
    {
        $this->data = $query;
    }

    public function rules(): void
    {
        $dates = [];
        foreach (['desde', 'hasta'] as $key) {
            $value = $this->input($key);
            $date = is_string($value) && preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $value)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $date->format('Y-m-d') !== $value) {
                $this->addError($key, 'Fecha obligatoria en formato AAAA-MM-DD.');
                continue;
            }
            $dates[$key] = $date;
        }
        if (count($dates) === 2) {
            if ($dates['desde'] > $dates['hasta']) {
                $this->addError('hasta', 'La fecha final debe ser igual o posterior a la inicial.');
            } elseif ($dates['hasta'] >= $dates['desde']->modify('+12 months')) {
                $this->addError('hasta', 'El periodo inclusivo admite máximo 12 meses.');
            }
        }

        $rubros = $this->input('rubros');
        if (!is_array($rubros) || !array_is_list($rubros) || !$rubros || count($rubros) > 3
            || array_filter($rubros, static fn($item) => !in_array($item, self::RUBROS, true))
            || count(array_unique($rubros)) !== count($rubros)) {
            $this->addError('rubros', 'Elige al menos un rubro válido, sin repetir.');
        }
        foreach (['sin_modelo' => false, 'incluir_canceladas' => true] as $key => $default) {
            $value = $this->input($key, $default);
            if (!in_array($value, [0, 1, '0', '1', true, false], true)) {
                $this->addError($key, 'Indica 0 o 1.');
            }
            $this->data[$key] = (bool)$value;
        }
        foreach (['modelo' => 100, 'tipo_servicio' => 20] as $key => $max) {
            if (!isset($this->data[$key])) {
                continue;
            }
            $value = $this->data[$key];
            if (!is_string($value) || trim($value) === '' || !mb_check_encoding($value, 'UTF-8')
                || mb_strlen($value, 'UTF-8') > $max) {
                $this->addError($key, 'Texto inválido.');
            }
        }
        if ($this->data['sin_modelo'] && isset($this->data['modelo'])) {
            $this->addError('modelo', 'Elige un modelo o Sin modelo.');
        }
        if (isset($this->data['plantaid'])) {
            $this->positive('plantaid', PHP_INT_MAX);
        }
        if ($this->excel) {
            foreach (['pagina', 'limite', 'agrupar'] as $key) {
                if (isset($this->data[$key])) {
                    $this->addError($key, 'La exportación incluye todas las OT.');
                }
            }
            return;
        }
        $this->data += ['agrupar' => 'ot', 'pagina' => 1, 'limite' => 50];
        if (!in_array($this->data['agrupar'], ['ot', 'tipo_servicio', 'modelo'], true)) {
            $this->addError('agrupar', 'Agrupación no válida.');
        }
        $this->positive('pagina', intdiv(PHP_INT_MAX, 200));
        $this->positive('limite', 200);
    }

    private function positive(string $key, int $max): void
    {
        $value = $this->data[$key];
        $number = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]])
            : false;
        if ($number === false) {
            $this->addError($key, "Se requiere un entero entre 1 y $max.");
            return;
        }
        $this->data[$key] = $number;
    }
}
