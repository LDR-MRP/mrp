<?php
namespace Requests\Srv_inventario;

class UnidadRequest extends BaseInventarioRequest
{
    protected array $fields = ['clave', 'nombre', 'decimales'];

    public function rules(): void
    {
        $this->label($this->data, 'clave', 'clave', 20);
        $this->label($this->data, 'nombre', 'nombre', 80);
        $this->integer($this->input('decimales'), 'decimales', 0);
        if (is_numeric($this->input('decimales')) && $this->input('decimales') > 4) {
            $this->addError('decimales', 'Máximo cuatro decimales.');
        }
    }
}
