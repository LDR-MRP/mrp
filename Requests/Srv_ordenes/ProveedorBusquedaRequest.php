<?php
namespace Requests\Srv_ordenes;

class ProveedorBusquedaRequest extends BaseOrdenRequest
{
    protected array $fields = ['q'];

    public function __construct(array $payload)
    {
        $this->data = $payload;
    }

    public function rules(): void
    {
        $query = $this->input('q', '');
        if (!is_string($query) || !mb_check_encoding($query, 'UTF-8')) {
            $this->addError('q', 'La búsqueda debe ser texto válido.');
            return;
        }
        if (mb_strlen($query, 'UTF-8') > 100) {
            $this->addError('q', 'Escribe como máximo 100 caracteres.');
            return;
        }
        $query = trim($query);
        if ($query !== '' && mb_strlen($query, 'UTF-8') < 2) {
            $this->addError('q', 'Escribe al menos 2 caracteres.');
            return;
        }
        $this->data['q'] = $query;
    }
}
