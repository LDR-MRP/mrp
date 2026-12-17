<?php
namespace Requests\Srv_agenda;

/** La planta solo se indica en el alta: después no cambia. */
class LugarRequest extends BaseAgendaRequest
{
    public function __construct(private bool $create)
    {
        parent::__construct();
        $this->fields = $create ? ['nombre', 'plantaid'] : ['nombre'];
    }

    public function rules(): void
    {
        $this->label($this->data, 'nombre', 'nombre', 100);
        if ($this->create) {
            $this->optionalId('plantaid');
        } else {
            $this->immutable('plantaid');
        }
    }
}
