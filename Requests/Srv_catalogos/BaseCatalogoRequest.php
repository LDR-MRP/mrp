<?php
namespace Requests\Srv_catalogos;

abstract class BaseCatalogoRequest extends \Requests\Srv_ordenes\BaseOrdenRequest
{
    /** Texto obligatorio: lo guarda sin espacios sobrantes y valida su longitud. */
    protected function label(array &$row, string $key, string $path, int $max): void
    {
        $value = is_string($row[$key] ?? null) ? trim(preg_replace('/\s+/u', ' ', $row[$key]) ?? '') : '';
        if ($value === '') {
            $this->addError($path, 'Se requiere texto no vacío.');
            return;
        }
        if (mb_strlen($value, 'UTF-8') > $max) {
            $this->addError($path, 'Máximo ' . $max . ' caracteres.');
        }
        $row[$key] = $value;
    }

    protected function flag(string $key): void
    {
        $value = $this->input($key);
        if (!in_array($value, [true, false, 0, 1, '0', '1'], true)) {
            $this->addError($key, 'Debe ser verdadero o falso.');
            return;
        }
        $this->data[$key] = (bool)$value;
    }

    protected function order(): void
    {
        if (isset($this->data['orden'])) {
            $this->integer($this->data['orden'], 'orden', 0);
        }
    }

    protected function immutable(string ...$keys): void
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->data)) {
                $this->addError($key, 'Este campo no es editable.');
            }
        }
    }
}
