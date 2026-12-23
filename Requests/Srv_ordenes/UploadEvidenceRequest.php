<?php
namespace Requests\Srv_ordenes;

class UploadEvidenceRequest extends BaseOrdenRequest
{
    protected array $fields = ['etapa', 'tipo_documento', 'idactividad', 'importe_cotizacion'];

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
        if ($this->input('tipo_documento') === 'cotizacion') {
            $amount = $this->input('importe_cotizacion');
            if (!is_numeric($amount) || !is_finite((float)$amount) || (float)$amount <= 0
                || !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', (string)$amount)) {
                $this->addError('importe_cotizacion', 'Captura un importe de cotización mayor que cero, con hasta dos decimales.');
            }
        }
        $this->uploads('archivos', true);
    }
}
