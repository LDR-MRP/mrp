<?php
namespace Requests\Srv_ordenes;

class UploadEvidenceRequest extends BaseOrdenRequest
{
    protected array $fields = ['etapa'];

    public function rules(): void
    {
        if (!in_array($this->input('etapa'), ['inspeccion', 'avance', 'calidad', 'cierre'], true)) {
            $this->addError('etapa', 'Etapa no válida.');
        }
        $this->uploads('archivos', true);
    }
}
