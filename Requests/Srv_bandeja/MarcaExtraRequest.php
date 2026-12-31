<?php
namespace Requests\Srv_bandeja;

class MarcaExtraRequest extends AvanceRequest
{
    protected array $fields = ['es_extra', 'observaciones'];

    public function rules(): void
    {
        parent::rules();
        if (array_key_exists('es_extra', $this->data) && !is_bool($this->data['es_extra'])) {
            $this->addError('es_extra', 'Debe ser verdadero o falso.');
        }
    }
}
