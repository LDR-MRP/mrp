<?php
namespace Requests\Srv_inventario;

class ConversionRequest extends BaseInventarioRequest
{
    protected array $fields = ['idunidad', 'factor'];

    public function __construct(private bool $create = true, ?array $payload = null)
    {
        parent::__construct($payload);
    }

    public function rules(): void
    {
        if ($this->create) {
            $this->integer($this->input('idunidad'), 'idunidad');
        } else {
            $this->immutable('idunidad');
        }
        $this->decimal('factor', 12, 6, true);
    }
}
