<?php
namespace Requests\Srv_inventario;

class AlmacenRequest extends BaseInventarioRequest
{
    protected array $fields = ['plantaid', 'clave', 'nombre', 'responsableid'];

    public function rules(): void
    {
        $this->integer($this->input('plantaid'), 'plantaid');
        $this->integer($this->input('responsableid'), 'responsableid');
        $this->label($this->data, 'clave', 'clave', 30);
        $this->label($this->data, 'nombre', 'nombre', 120);
    }
}
