<?php
namespace Requests\Srv_agenda;

class MotivoRequest extends BaseAgendaRequest
{
    protected array $fields = ['motivo'];

    public function rules(): void
    {
        $this->reason('motivo');
    }
}
