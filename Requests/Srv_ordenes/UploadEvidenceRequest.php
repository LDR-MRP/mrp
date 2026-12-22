<?php
namespace Requests\Srv_ordenes;

class UploadEvidenceRequest extends BaseOrdenRequest
{
    protected array $fields = ['etapa', 'tipo_documento', 'idactividad'];

    public function rules(): void
    {
        if (!in_array($this->input('etapa'), ['inspeccion', 'avance', 'calidad', 'cierre'], true)) {
            $this->addError('etapa', 'Etapa no válida.');
        }
        if ($this->input('tipo_documento') !== null || $this->input('idactividad') !== null) {
            if (!in_array($this->input('tipo_documento'), ['cotizacion', 'factura'], true)) {
                $this->addError('tipo_documento', 'Selecciona cotización o factura.');
            }
            $this->integer($this->input('idactividad'), 'idactividad');
        }
        $this->uploads('archivos', true);
    }
}
