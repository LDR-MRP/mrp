<?php
namespace Requests\Srv_ordenes;

class StartWorkRequest extends BaseOrdenRequest
{
    protected array $fields = ['asignaciones'];

    public function rules(): void
    {
        $seen = [];
        foreach ($this->rows($this->input('asignaciones'), 'asignaciones') as $i => $row) {
            foreach (['idactividad', 'tecnicoid'] as $key) {
                $this->integer($row[$key] ?? null, 'asignaciones.' . $i . '.' . $key);
            }
            if (is_scalar($row['idactividad'] ?? null)) {
                $id = (int)$row['idactividad'];
                if (isset($seen[$id])) {
                    $this->addError('asignaciones.' . $i . '.idactividad', 'La actividad está repetida.');
                }
                $seen[$id] = true;
            }
        }
    }
}
