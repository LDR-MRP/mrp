<?php
namespace Requests\Srv_inventario;

class ParametroRequest extends BaseInventarioRequest
{
    protected array $fields = ['valor'];

    public function rules(): void
    {
        $this->immutable('clave');
        $this->decimal('valor', 5, 2, true);
    }
}
