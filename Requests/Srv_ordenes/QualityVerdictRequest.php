<?php
namespace Requests\Srv_ordenes;

class QualityVerdictRequest extends BaseOrdenRequest
{
    protected array $fields = ['resultado', 'respuestas', 'observaciones'];

    public function rules(): void
    {
        if ($this->bodyTooLarge()) {
            return;
        }
        $result = $this->input('resultado');
        if (!in_array($result, ['aprobada', 'rechazada'], true)) {
            $this->addError('resultado', 'Debe ser aprobada o rechazada.');
        }
        // El servicio valida el checklist concreto congelado en la OT bloqueada.
        foreach ($this->answers() as $i => $row) {
            $this->text($row, 'clave', 'respuestas.' . $i . '.clave', true);
            if (!in_array($row['valor'] ?? null, ['aprobado', 'rechazado'], true)) {
                $this->addError('respuestas.' . $i . '.valor', 'Debe ser aprobado o rechazado.');
            }
            $this->text($row, 'comentario', 'respuestas.' . $i . '.comentario');
        }
        // Observaciones opcionales en ambos resultados y sin mínimo de caracteres (D42).
        $this->comment(false, 'observaciones');
        $count = $this->uploads('pdi', $result === 'aprobada');
        if (isset($_FILES['pdi']['error']) && is_array($_FILES['pdi']['error'])) {
            $this->addError('pdi', 'Debe ser un único archivo.');
        }
        $max = \Srv_evidenciasService::MAX_ARCHIVOS_ENVIO;
        $count += $this->uploads('fotos', false, $max);
        $count += $this->uploads('foto_reactivo', false, $max);
        $this->sendLimits($count);
    }
}
