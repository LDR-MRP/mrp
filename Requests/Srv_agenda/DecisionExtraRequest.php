<?php
namespace Requests\Srv_agenda;

class DecisionExtraRequest extends BaseAgendaRequest
{
    protected array $fields = ['decision', 'comentario'];

    public function rules(): void
    {
        if (!in_array($this->input('decision'), ['aprobar', 'rechazar'], true)) {
            $this->addError('decision', 'Indica aprobar o rechazar.');
        }
        $this->comment(false);
        if (is_string($this->input('comentario')) && mb_strlen($this->data['comentario']) > 500) {
            $this->addError('comentario', 'Máximo 500 caracteres.');
        }
    }
}
