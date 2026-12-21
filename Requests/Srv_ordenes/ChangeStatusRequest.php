<?php
namespace Requests\Srv_ordenes;

class ChangeStatusRequest extends BaseOrdenRequest
{
    protected array $fields = ['comentario'];
    private \Srv_accionEnum $action;

    public function __construct(\Srv_accionEnum $action)
    {
        parent::__construct();
        $this->action = $action;
        if ($action === \Srv_accionEnum::CERRAR) {
            $this->fields[] = 'confirmar_consumo_cero';
        }
    }

    public function rules(): void
    {
        // La acción procede del endpoint, nunca del payload del cliente.
        $this->comment($this->action->requiresComment());
        if ($this->action === \Srv_accionEnum::CERRAR
            && in_array($this->input('confirmar_consumo_cero'), [true, 'true', 1, '1'], true)) {
            $this->data['confirmar_consumo_cero'] = true;
        }
    }
}
