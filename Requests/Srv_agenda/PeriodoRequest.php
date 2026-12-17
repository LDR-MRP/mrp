<?php
namespace Requests\Srv_agenda;

class PeriodoRequest extends BaseAgendaRequest
{
    private const MAX_DIAS = 62;

    protected array $fields = ['desde', 'hasta', 'tecnicoid', 'idlugar'];

    public function rules(): void
    {
        $this->dateValue($this->input('desde'), 'desde');
        $this->dateValue($this->input('hasta'), 'hasta');
        $this->optionalId('tecnicoid', 'idlugar');
        if (isset($this->errors['desde']) || isset($this->errors['hasta'])) {
            return;
        }
        $days = (int)(new \DateTimeImmutable($this->data['desde']))->diff(new \DateTimeImmutable($this->data['hasta']))->format('%r%a');
        if ($days < 0) {
            $this->addError('hasta', 'No puede ser anterior a la fecha inicial.');
        } elseif ($days + 1 > self::MAX_DIAS) {
            $this->addError('hasta', 'El periodo máximo es de ' . self::MAX_DIAS . ' días.');
        }
    }
}
