<?php
namespace Requests\Srv_inventario;

class InsumoRequest extends BaseInventarioRequest
{
    protected array $fields = ['clave', 'descripcion', 'idunidad', 'variacion_pct'];

    public function rules(): void
    {
        $this->label($this->data, 'clave', 'clave', 40);
        $this->label($this->data, 'descripcion', 'descripcion', 255);
        $this->integer($this->input('idunidad'), 'idunidad');
        $this->decimal('variacion_pct', 5, 2, true, true);
    }
}
