<?php
namespace Requests\Srv_agenda;

abstract class BaseAgendaRequest extends \Requests\Srv_catalogos\BaseCatalogoRequest
{
    private const FECHA_HORA = 'Y-m-d H:i:s';

    /** Hora local de México, sin zona horaria. Las dos cadenas se pueden comparar directamente. */
    protected function period(): void
    {
        foreach (['inicio', 'fin'] as $key) {
            $this->dateValue($this->input($key), $key, self::FECHA_HORA);
        }
        if (!isset($this->errors['inicio']) && !isset($this->errors['fin']) && $this->data['fin'] <= $this->data['inicio']) {
            $this->addError('fin', 'Debe ser posterior al inicio.');
        }
    }

    protected function reason(string $key): void
    {
        $this->comment(true, $key);
        if (is_string($this->input($key)) && mb_strlen($this->data[$key], 'UTF-8') > 500) {
            $this->addError($key, 'Máximo 500 caracteres.');
        }
    }

    protected function optionalId(string ...$keys): void
    {
        foreach ($keys as $key) {
            if (($this->data[$key] ?? '') === '') {
                unset($this->data[$key]);
                continue;
            }
            $this->integer($this->data[$key], $key);
        }
    }
}
