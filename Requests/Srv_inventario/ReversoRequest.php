<?php
namespace Requests\Srv_inventario;

class ReversoRequest extends BaseInventarioRequest
{
    protected array $fields = ['operacion_uuid', 'motivo_texto'];

    public function rules(): void
    {
        $this->validateUuid();
        $this->optionalText('motivo_texto', 500);
        if ($this->input('motivo_texto') === null) {
            $this->addError('motivo_texto', 'Captura el motivo del reverso.');
        }
    }

    protected function validateUuid(): void
    {
        $uuid = $this->uuid();
        if ($uuid === null) {
            $this->addError('operacion_uuid', 'UUID obligatorio y válido.');
        } else {
            $this->data['operacion_uuid'] = $uuid;
        }
    }

    public function uuid(): ?string
    {
        $uuid = $this->input('operacion_uuid');
        return is_string($uuid) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid)
            ? strtolower($uuid) : null;
    }

    protected function optionalText(string $key, int $max): void
    {
        $value = $this->input($key);
        if ($value === null) {
            return;
        }
        if (!is_string($value) || mb_strlen(trim($value), 'UTF-8') > $max) {
            $this->addError($key, 'Texto de máximo ' . $max . ' caracteres.');
            return;
        }
        $this->data[$key] = trim($value) !== '' ? trim($value) : null;
    }
}
