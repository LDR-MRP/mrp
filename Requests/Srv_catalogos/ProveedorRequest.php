<?php
namespace Requests\Srv_catalogos;

class ProveedorRequest extends BaseCatalogoRequest
{
    protected array $fields = ['idtipo_proveedor', 'razon_social', 'rfc', 'contacto', 'telefono', 'correo'];

    public function rules(): void
    {
        $this->integer($this->input('idtipo_proveedor'), 'idtipo_proveedor');
        $this->label($this->data, 'razon_social', 'razon_social', 200);
        $this->label($this->data, 'rfc', 'rfc', 13);
        foreach (['contacto' => 150, 'telefono' => 30, 'correo' => 150] as $key => $max) {
            $this->text($this->data, $key, $key);
            if (is_string($this->input($key))) {
                $this->data[$key] = trim($this->data[$key]) ?: null;
                if (mb_strlen($this->data[$key] ?? '') > $max) {
                    $this->addError($key, "Máximo $max caracteres.");
                }
            }
        }
        if ($this->input('correo') !== null && !filter_var($this->input('correo'), FILTER_VALIDATE_EMAIL)) {
            $this->addError('correo', 'Correo no válido.');
        }
    }
}
