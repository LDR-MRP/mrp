<?php
namespace Requests\Srv_catalogos;

/** requiere_foto ya no se usa (srv_007): si llega, se descarta sin error. */
class ReactivoRequest extends BaseCatalogoRequest
{
    protected array $fields = ['descripcion', 'obligatorio', 'orden', 'checklist'];

    public function __construct(private bool $create)
    {
        parent::__construct();
    }

    public function rules(): void
    {
        $this->immutable(...($this->create ? ['clave'] : ['clave', 'checklist']));
        $this->label($this->data, 'descripcion', 'descripcion', 150);
        $this->flag('obligatorio');
        $this->order();
        if ($this->create) {
            // Valor interno: 'inicial' (inspección inicial) o 'calidad' (inspección final, por omisión).
            $checklist = $this->data['checklist'] ?? 'calidad';
            if (!in_array($checklist, ['inicial', 'calidad'], true)) {
                $this->addError('checklist', 'Debe ser inicial o calidad.');
            }
            $this->data['checklist'] = $checklist;
        }
    }
}
