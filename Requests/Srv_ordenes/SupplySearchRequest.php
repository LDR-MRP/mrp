<?php
namespace Requests\Srv_ordenes;

class SupplySearchRequest extends BaseOrdenRequest
{
    protected array $fields = ['q', 'idorden'];

    public function __construct(array $payload)
    {
        $this->data = $payload;
    }

    public function rules(): void
    {
        $query = $this->input('q');
        if (!is_string($query) || mb_strlen(trim($query), 'UTF-8') < 2) {
            $this->addError('q', 'Escribe al menos 2 caracteres.');
            return;
        }
        if (mb_strlen(trim($query), 'UTF-8') > 100) {
            $this->addError('q', 'La búsqueda admite hasta 100 caracteres.');
            return;
        }
        $this->data['q'] = trim($query);
        if ($this->input('idorden') !== null) {
            $this->integer($this->input('idorden'), 'idorden');
        }
    }
}
