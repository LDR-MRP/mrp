<?php
namespace Requests\Srv_catalogos;

class CampoRequest extends BaseCatalogoRequest
{
    protected array $fields = ['etiqueta', 'tipo_dato', 'obligatorio', 'orden', 'opciones'];

    public function __construct(private bool $create)
    {
        parent::__construct();
    }

    public function rules(): void
    {
        $this->immutable(...($this->create ? ['clave'] : ['clave', 'tipo_dato']));
        $this->label($this->data, 'etiqueta', 'etiqueta', 150);
        $this->flag('obligatorio');
        $this->order();
        if ($this->create) {
            $type = $this->input('tipo_dato');
            if (!is_string($type) || \Srv_tipoDatoEnum::tryFrom($type) === null) {
                $this->addError('tipo_dato', 'Debe ser texto, numero o lista.');
            }
        }
        // Si el campo es o no de tipo lista lo resuelve el servicio: en la edición depende de la BD.
        if (isset($this->data['opciones'])) {
            foreach ($this->rows($this->data['opciones'], 'opciones') as $i => $row) {
                $path = 'opciones.' . $i;
                if (isset($row['idopcion'])) {
                    $this->integer($row['idopcion'], $path . '.idopcion');
                }
                $this->label($row, 'etiqueta', $path . '.etiqueta', 150);
                $this->data['opciones'][$i] = $row;
            }
        }
    }
}
