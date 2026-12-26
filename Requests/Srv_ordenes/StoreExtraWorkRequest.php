<?php
namespace Requests\Srv_ordenes;

class StoreExtraWorkRequest extends BaseOrdenRequest
{
    protected array $fields = ['descripcion', 'horas_estimadas', 'tecnicoid', 'costo_estimado', 'materiales', 'campos', 'comentario', 'tipo_ejecutor', 'idproveedor_mrp'];

    public function rules(): void
    {
        $this->estimate($this->data, 'adicional', requireProvider: true);
        $this->materials($this->input('materiales'), 'materiales');
        $this->technicalFields($this->data, 'campos');
        $this->comment(false);
    }
}
