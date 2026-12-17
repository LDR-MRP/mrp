<?php
namespace Requests\Srv_catalogos;

class ReactivoRequest extends BaseCatalogoRequest
{
    protected array $fields = ['descripcion', 'obligatorio', 'requiere_foto', 'orden'];

    public function rules(): void
    {
        $this->immutable('clave');
        $this->label($this->data, 'descripcion', 'descripcion', 150);
        $this->flag('obligatorio');
        $this->flag('requiere_foto');
        $this->order();
    }
}
