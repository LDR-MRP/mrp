<?php
namespace Requests\Srv_ordenes;

class QualityVerdictRequest extends BaseOrdenRequest
{
    protected array $fields = ['resultado', 'respuestas', 'observaciones'];

    public function rules(): void
    {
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
        $this->comment($result === 'rechazada', 'observaciones');
        $count = $this->uploads('pdi', $result === 'aprobada');
        if (isset($_FILES['pdi']['error']) && is_array($_FILES['pdi']['error'])) {
            $this->addError('pdi', 'Debe ser un único archivo.');
        }
        $count += $this->uploads('fotos');
        $count += $this->uploads('foto_reactivo');
        if ($count > 10) {
            $this->addError('fotos', 'Máximo 10 archivos por petición, incluyendo el PDI y las fotos por reactivo.');
        }
    }
}
