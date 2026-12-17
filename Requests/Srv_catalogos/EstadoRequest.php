<?php
namespace Requests\Srv_catalogos;

class EstadoRequest extends BaseCatalogoRequest
{
    protected array $fields = ['activo'];

    public function rules(): void
    {
        $this->flag('activo');
    }
}
