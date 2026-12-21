<?php
namespace Requests\Srv_inventario;

class MotivoRequest extends BaseInventarioRequest
{
    protected array $fields = ['clave', 'nombre', 'aplica_a', 'requiere_texto'];

    public function rules(): void
    {
        $this->label($this->data, 'clave', 'clave', 40);
        $this->label($this->data, 'nombre', 'nombre', 120);
        if (!in_array($this->input('aplica_a'), ['ajuste_positivo', 'ajuste_negativo', 'devolucion_proveedor'], true)) {
            $this->addError('aplica_a', 'Tipo de movimiento no válido.');
        }
        $this->data['requiere_texto'] ??= false;
        $this->flag('requiere_texto');
        if (!isset($this->errors['requiere_texto'])) {
            $this->data['requiere_texto'] = (int)$this->data['requiere_texto'];
        }
    }
}
