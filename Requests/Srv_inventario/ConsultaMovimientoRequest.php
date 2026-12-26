<?php
namespace Requests\Srv_inventario;

class ConsultaMovimientoRequest extends BaseInventarioRequest
{
    protected array $fields = ['idalmacen', 'idinsumo', 'tipo', 'fecha_desde', 'fecha_hasta', 'limit', 'cursor', 'con_total'];

    public function __construct(private string $query, ?array $payload = null)
    {
        parent::__construct($payload);
    }

    public function rules(): void
    {
        if ($this->query === 'pending-supply') {
            $this->fields = ['idorden', 'plantaid', 'folio', 'modo', 'limit', 'cursor'];
            foreach (['idorden', 'plantaid', 'cursor'] as $field) {
                if ($this->input($field) !== null) $this->integer($this->input($field), $field);
            }
            $this->text($this->data, 'folio', 'folio');
            if (is_string($this->input('folio'))) {
                $this->data['folio'] = trim($this->data['folio']);
                if (mb_strlen($this->data['folio']) > 60) $this->addError('folio', 'Máximo 60 caracteres.');
                if ($this->data['folio'] === '') unset($this->data['folio']);
            }
            $this->data['modo'] = $this->input('modo', 'surtir');
            if (!in_array($this->data['modo'], ['surtir', 'adicional', 'devolver'], true)) {
                $this->addError('modo', 'Modo de surtido no válido.');
            }
            $this->data['limit'] = $this->input('limit', 50);
            $this->integer($this->data['limit'], 'limit');
            if (is_scalar($this->data['limit']) && (int)$this->data['limit'] > 500) {
                $this->addError('limit', 'Máximo 500 registros por página.');
            }
            return;
        }
        if ($this->query !== 'movements' || $this->input('idalmacen') !== null) {
            $this->integer($this->input('idalmacen'), 'idalmacen');
        }
        if ($this->query === 'stock') {
            $this->fields = ['idalmacen'];
            return;
        }
        if ($this->query === 'kardex' || $this->input('idinsumo') !== null) {
            $this->integer($this->input('idinsumo'), 'idinsumo');
        }
        if ($this->query === 'movements') {
            $type = $this->input('tipo');
            if ($type !== null && (!is_string($type) || !in_array($type, [...array_keys(MovimientoRequest::SERIES), 'reverso', 'salida_ot', 'devolucion_ot'], true))) {
                $this->addError('tipo', 'Tipo de movimiento no válido.');
            }
            foreach (['fecha_desde', 'fecha_hasta'] as $field) {
                $date = $this->input($field);
                if ($date !== null) {
                    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
                        $this->addError($field, 'Fecha no válida; formato esperado: Y-m-d.');
                    } else {
                        $this->dateValue($date, $field);
                    }
                }
            }
            $from = $this->input('fecha_desde');
            $to = $this->input('fecha_hasta');
            if (is_string($from) && is_string($to) && $from > $to) {
                $this->addError('fecha_hasta', 'Debe ser igual o posterior a la fecha inicial.');
            }
        } else {
            $this->fields = ['idalmacen', 'idinsumo', 'limit', 'cursor', 'con_total'];
        }
        $this->data['limit'] = $this->input('limit', 50);
        $this->integer($this->data['limit'], 'limit');
        if (is_scalar($this->data['limit']) && (int)$this->data['limit'] > 500) {
            $this->addError('limit', 'Máximo 500 registros por página.');
        }
        if ($this->input('cursor') !== null) {
            $this->integer($this->input('cursor'), 'cursor');
        }
        if ($this->input('con_total') !== null) {
            $this->flag('con_total');
        }
    }
}
