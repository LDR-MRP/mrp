<?php
namespace Requests\Srv_ordenes;

class StoreInspectionRequest extends BaseOrdenRequest
{
    protected array $fields = ['respuestas', 'observaciones'];

    public function rules(): void
    {
        if ($this->bodyTooLarge()) {
            return;
        }
        // El servicio valida el checklist concreto de la OT bloqueada: el congelado (versión 2)
        // o los 9 puntos fijos (versión 1).
        foreach ($this->answers() as $i => $row) {
            $this->text($row, 'clave', 'respuestas.' . $i . '.clave', true);
            $this->text($row, 'valor', 'respuestas.' . $i . '.valor', true);
            $this->text($row, 'comentario', 'respuestas.' . $i . '.comentario');
        }
        $this->text($this->data, 'observaciones', 'observaciones');
        $max = \Srv_evidenciasService::MAX_ARCHIVOS_ENVIO;
        $count = $this->uploads('fotos', false, $max) + $this->uploads('foto_reactivo', false, $max);
        if ($count === 0) {
            $this->addError('fotos', 'Se requiere al menos una foto.');
        }
        $this->sendLimits($count);
    }
}
