<?php
namespace Requests\Srv_agenda;

class CorreccionRequest extends BaseAgendaRequest
{
    protected array $fields = ['inicio', 'fin', 'motivo', 'es_extra', 'extra_desde'];

    public function rules(): void
    {
        $this->period();
        $this->overtimeFields($this->data);
        $this->reason('motivo');
    }
}
