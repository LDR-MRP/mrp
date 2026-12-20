<?php
namespace Requests\Srv_tarifas;

class HorasPeriodoRequest extends \Requests\Srv_ordenes\BaseOrdenRequest
{
    protected array $fields = ['horas'];

    public function rules(): void
    {
        $hours = $this->input('horas');
        if ((!is_string($hours) && !is_int($hours)) || !preg_match('/^[0-9]{1,6}(\.[0-9]{1,2})?$/D', (string)$hours)
            || bccomp((string)$hours, '0', 2) <= 0) {
            $this->addError('horas', 'Indica horas positivas con máximo dos decimales.');
        }
    }
}
