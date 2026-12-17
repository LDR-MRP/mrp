<?php
namespace Requests\Srv_catalogos;

class TipoRequest extends BaseCatalogoRequest
{
    protected array $fields = ['nombre', 'descripcion', 'orden'];

    public function rules(): void
    {
        $this->immutable('clave');
        $this->label($this->data, 'nombre', 'nombre', 100);
        $this->text($this->data, 'descripcion', 'descripcion');
        if (is_string($this->input('descripcion'))) {
            $this->data['descripcion'] = trim($this->data['descripcion']);
            if (mb_strlen($this->data['descripcion'], 'UTF-8') > 255) {
                $this->addError('descripcion', 'Máximo 255 caracteres.');
            }
        }
        $this->order();
    }
}
