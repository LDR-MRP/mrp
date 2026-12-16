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
    }

    public function rules(): void
    {
        // La acción procede del endpoint, nunca del payload del cliente.
        $this->comment($this->action->requiresComment());
    }
}
