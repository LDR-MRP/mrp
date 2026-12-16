<?php
namespace Requests\Srv_ordenes;

class StoreOrdenRequest extends BaseOrdenRequest
{
    protected array $fields = ['vin', 'tipo_servicio', 'responsableid', 'ubicacion', 'kilometraje', 'descripcion_solicitud', 'fecha_compromiso'];

    public function rules(): void
    {
        $this->headerFields(true);
    }
}
