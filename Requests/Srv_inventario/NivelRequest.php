<?php
namespace Requests\Srv_inventario;

class NivelRequest extends BaseInventarioRequest
{
    protected array $fields = ['minimo', 'punto_reorden', 'maximo'];

    public function rules(): void
    {
        $this->decimal('minimo', 10, 4);
        $this->decimal('punto_reorden', 10, 4);
        $this->decimal('maximo', 10, 4, false, true);
        if (!$this->errors) {
            if (bccomp($this->data['minimo'], $this->data['punto_reorden'], 4) > 0) {
                $this->addError('punto_reorden', 'Debe ser mayor o igual al mínimo.');
            }
            if ($this->data['maximo'] !== null && bccomp($this->data['punto_reorden'], $this->data['maximo'], 4) > 0) {
                $this->addError('maximo', 'Debe ser mayor o igual al punto de reorden.');
            }
        }
    }
}
