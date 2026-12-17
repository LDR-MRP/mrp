<?php
namespace Requests\Srv_agenda;

class PlantaRequest extends BaseAgendaRequest
{
    protected array $fields = ['plantaid'];

    public function rules(): void
    {
        $this->optionalId('plantaid');
    }
}
