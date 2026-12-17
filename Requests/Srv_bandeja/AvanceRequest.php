<?php
namespace Requests\Srv_bandeja;

/** Pausar, reanudar y terminar. Las horas nunca se aceptan del cliente: las marca el servidor. */
class AvanceRequest extends \Requests\Srv_ordenes\BaseOrdenRequest
{
    protected array $fields = ['observaciones'];

    public function rules(): void
    {
        $this->note('observaciones', 500);
    }

    protected function note(string $key, int $max, bool $required = false): void
    {
        $this->text($this->data, $key, $key, $required);
        $value = $this->input($key);
        if (!is_string($value)) {
            return;
        }
        $this->data[$key] = trim($value) === '' ? null : trim($value);
        if (mb_strlen(trim($value), 'UTF-8') > $max) {
            $this->addError($key, 'Máximo ' . $max . ' caracteres.');
        }
    }
}
