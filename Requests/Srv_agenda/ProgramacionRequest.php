<?php
namespace Requests\Srv_agenda;

/** Programar una actividad o, con $create en falso, reprogramarla con motivo. */
class ProgramacionRequest extends BaseAgendaRequest
{
    public function __construct(private bool $create)
    {
        parent::__construct();
        $this->fields = [$create ? 'idactividad' : 'motivo',
            'tecnicoid', 'idlugar', 'inicio', 'fin', 'empalmes_aceptados', 'motivo_empalme'];
    }

    public function rules(): void
    {
        if ($this->create) {
            $this->integer($this->input('idactividad'), 'idactividad');
        } else {
            $this->reason('motivo');
        }
        $this->integer($this->input('tecnicoid'), 'tecnicoid');
        $this->optionalId('idlugar');
        $this->period();
        $accepted = $this->input('empalmes_aceptados', []);
        if (!is_array($accepted) || !array_is_list($accepted)) {
            $this->addError('empalmes_aceptados', 'Debe ser un arreglo.');
            return;
        }
        foreach ($accepted as $i => $id) {
            $this->integer($id, 'empalmes_aceptados.' . $i);
        }
        if ($accepted) {
            $this->reason('motivo_empalme');
        }
    }
}
