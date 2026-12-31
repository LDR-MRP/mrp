<?php
namespace Requests\Srv_tarifas;

class FactorExtraRequest extends \Requests\Srv_ordenes\BaseOrdenRequest
{
    protected array $fields = ['factor'];

    public function rules(): void
    {
        if (!\Srv_tarifasService::validOvertimeFactor($this->input('factor'))) {
            $this->addError('factor', \Srv_tarifasService::FACTOR_ERROR);
        }
    }
}
