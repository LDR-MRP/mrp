<?php
namespace Requests\Srv_agenda;

class CorreccionRequest extends BaseAgendaRequest
{
    protected array $fields = ['inicio', 'fin', 'motivo'];

    public function rules(): void
    {
        $this->period();
        $this->reason('motivo');
    }
}
