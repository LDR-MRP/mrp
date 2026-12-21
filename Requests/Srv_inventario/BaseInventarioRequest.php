<?php
namespace Requests\Srv_inventario;

abstract class BaseInventarioRequest extends \Requests\Srv_catalogos\BaseCatalogoRequest
{
    public function __construct(?array $payload = null)
    {
        if ($payload === null) {
            parent::__construct();
        } else {
            $this->data = $payload;
        }
    }

    protected function decimal(string $key, int $integerDigits, int $scale, bool $positive = false, bool $nullable = false): void
    {
        $value = $this->input($key);
        if ($value === null && $nullable) {
            $this->data[$key] = null;
            return;
        }
        if (is_float($value) && is_finite($value)) {
            $decimal = sprintf('%.' . $scale . 'F', $value);
            if ((float)$decimal !== $value) {
                $this->addError($key, 'Decimal fuera del rango permitido.');
                return;
            }
            $value = $decimal;
        }
        $pattern = '/^[0-9]{1,' . $integerDigits . '}(\.[0-9]{1,' . $scale . '})?$/D';
        if ((!is_int($value) && !is_float($value) && !is_string($value))
            || !preg_match($pattern, (string)$value) || ($positive && (float)$value <= 0)) {
            $this->addError($key, 'Decimal fuera del rango permitido.');
            return;
        }
        $this->data[$key] = (string)$value;
    }
}
