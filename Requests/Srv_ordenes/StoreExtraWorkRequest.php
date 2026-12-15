<?php
namespace Requests\Srv_ordenes;

class StoreExtraWorkRequest extends BaseOrdenRequest
{
    protected array $fields = ['descripcion', 'horas_estimadas', 'costo_estimado', 'materiales', 'comentario'];

    public function rules(): void
    {
        $this->estimate($this->data, 'adicional');
        $this->materials($this->input('materiales'), 'materiales');
        $this->comment(false);
    }
}
