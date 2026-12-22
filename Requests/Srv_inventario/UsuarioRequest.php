<?php
namespace Requests\Srv_inventario;

class UsuarioRequest extends BaseInventarioRequest
{
    protected array $fields = ['q'];

    public function rules(): void
    {
        $query = $this->input('q');
        if (!is_string($query) || mb_strlen(trim($query), 'UTF-8') < 2) {
            $this->addError('q', 'Escribe al menos 2 caracteres.');
            return;
        }
        $this->data['q'] = trim($query);
    }
}
