<?php
namespace Requests\Srv_bandeja;

/** En proceso: secado, curado u otro, que exige detalle. */
class EsperaRequest extends AvanceRequest
{
    protected array $fields = ['motivo', 'motivo_detalle', 'observaciones'];

    public function rules(): void
    {
        parent::rules();
        $reason = $this->input('motivo');
        if (!in_array($reason, \Srv_tiemposService::MOTIVOS, true)) {
            $this->addError('motivo', 'Elige secado, curado u otro.');
        }
        $this->note('motivo_detalle', 255, $reason === 'otro');
    }
}
