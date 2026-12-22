<?php
namespace Requests\Srv_tarifas;

class TarifaRequest extends \Requests\Srv_ordenes\BaseOrdenRequest
{
    protected array $fields = ['tecnicoid', 'idperiodo', 'salario_neto'];

    public function __construct(private bool $create)
    {
        parent::__construct();
    }

    public function rules(): void
    {
        if ($this->create) {
            $this->integer($this->input('tecnicoid'), 'tecnicoid');
        } elseif (array_key_exists('tecnicoid', $this->data)) {
            $this->addError('tecnicoid', 'El técnico se identifica por la ruta.');
        }
        $this->integer($this->input('idperiodo'), 'idperiodo');
        $salary = $this->input('salario_neto');
        if ((!is_string($salary) && !is_int($salary)) || !preg_match('/^[0-9]{1,12}(\.[0-9]{1,2})?$/D', (string)$salary)) {
            $this->addError('salario_neto', 'Indica un decimal no negativo con máximo dos decimales.');
        }
    }
}
