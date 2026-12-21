<?php
namespace Requests\Srv_inventario;

class CentroConsumoRequest extends BaseInventarioRequest
{
    protected array $fields = ['plantaid', 'clave', 'nombre'];

    public function rules(): void
    {
        $this->integer($this->input('plantaid'), 'plantaid');
        $this->label($this->data, 'clave', 'clave', 30);
        $this->label($this->data, 'nombre', 'nombre', 120);
    }
}
