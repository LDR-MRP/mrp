<?php
namespace Requests\Srv_ordenes;

class StoreInspectionRequest extends BaseOrdenRequest
{
    protected array $fields = ['respuestas', 'observaciones'];

    public function rules(): void
    {
        $answers = $this->answers();
        foreach (\Srv_checklistEnum::validate(\Srv_checklistEnum::INSPECCION_INICIAL->value, $answers) as $field => $message) {
            $this->addError($field, $message);
        }
        $this->text($this->data, 'observaciones', 'observaciones');
        $this->uploads('fotos', true);
    }
}
