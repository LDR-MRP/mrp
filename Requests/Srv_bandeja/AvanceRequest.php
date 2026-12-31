<?php
namespace Requests\Srv_bandeja;

/** Al terminar solo se admiten ajustes de marca y del corte entre tramos contiguos. */
class AvanceRequest extends \Requests\Srv_ordenes\BaseOrdenRequest
{
    protected array $fields = ['observaciones'];

    public function __construct(private bool $finish = false)
    {
        parent::__construct();
        if ($finish) {
            $this->fields = ['observaciones', 'marcas', 'cortes'];
        }
    }

    public function rules(): void
    {
        $this->note('observaciones', 500);
        if (!$this->finish) {
            return;
        }
        foreach ($this->rows($this->data['marcas'] ?? [], 'marcas') as $i => $row) {
            $this->integer($row['idtramo'] ?? null, "marcas.{$i}.idtramo");
            if (!is_bool($row['es_extra'] ?? null)) {
                $this->addError("marcas.{$i}.es_extra", 'Debe ser verdadero o falso.');
            }
        }
        foreach ($this->rows($this->data['cortes'] ?? [], 'cortes') as $i => $row) {
            $this->integer($row['id_normal'] ?? null, "cortes.{$i}.id_normal");
            $this->integer($row['id_extra'] ?? null, "cortes.{$i}.id_extra");
            $this->dateValue($row['corte'] ?? null, "cortes.{$i}.corte", 'Y-m-d H:i:s');
        }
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
