<?php
namespace Requests\Srv_ordenes;

class StoreScopeRequest extends BaseOrdenRequest
{
    protected array $fields = ['fecha_compromiso', 'actividades', 'materiales_generales'];

    public function rules(): void
    {
        $this->dateValue($this->input('fecha_compromiso'), 'fecha_compromiso');
        foreach ($this->rows($this->input('actividades'), 'actividades') as $i => $row) {
            $path = 'actividades.' . $i;
            $this->estimate($row, $path);
            $this->materials($row['materiales'] ?? null, $path . '.materiales');
            $this->technicalFields($row, $path . '.campos');
        }
        $this->materials($this->input('materiales_generales'), 'materiales_generales');
    }
}
