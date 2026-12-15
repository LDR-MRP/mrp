<?php
namespace Requests\Srv_ordenes;

class UpdateOrdenRequest extends BaseOrdenRequest
{
    protected array $fields = ['responsableid', 'ubicacion', 'kilometraje', 'descripcion_solicitud', 'fecha_compromiso'];

    public function rules(): void
    {
        foreach (['vin', 'tipo_servicio'] as $field) {
            if (array_key_exists($field, $this->data)) {
                $this->addError($field, 'Este campo no es editable.');
            }
        }
        $this->headerFields(false);
    }
}
