<?php
namespace Requests\Srv_inventario;

class MovimientoRequest extends ReversoRequest
{
    public const SERIES = [
        'inventario_inicial' => 'E', 'compra' => 'E', 'ajuste_positivo' => 'A',
        'ajuste_negativo' => 'A', 'traspaso' => 'T', 'salida_centro_consumo' => 'S',
        'devolucion_proveedor' => 'S',
    ];

    protected array $fields = ['operacion_uuid', 'tipo', 'idalmacen', 'idalmacen_destino',
        'idcentro', 'idtecnico', 'proveedor', 'referencia', 'idmotivo', 'motivo_texto',
        'confirmar_variacion', 'lineas'];

    public function rules(): void
    {
        $this->validateUuid();
        $this->optionalText('motivo_texto', 500);
        $type = $this->input('tipo');
        if (!is_string($type) || !isset(self::SERIES[$type])) {
            $this->addError('tipo', 'Tipo de movimiento no válido.');
        }
        $this->integer($this->input('idalmacen'), 'idalmacen');
        foreach (['idalmacen_destino', 'idcentro', 'idtecnico', 'idmotivo'] as $key) {
            if ($this->input($key) !== null) {
                $this->integer($this->input($key), $key);
            }
        }
        if ($type === 'salida_centro_consumo' && $this->input('idtecnico') === null) {
            $this->addError('idtecnico', 'Selecciona el técnico que recibe.');
        }
        $this->optionalText('proveedor', 255);
        $this->optionalText('referencia', 255);
        if ($this->input('confirmar_variacion') !== null) {
            $this->flag('confirmar_variacion');
        }
        $lines = $this->input('lineas');
        if (!is_array($lines) || !array_is_list($lines) || !$lines) {
            $this->addError('lineas', 'Captura al menos un insumo.');
            return;
        }
        $seen = [];
        foreach ($lines as $i => $line) {
            if (!is_array($line)) {
                $this->addError("lineas.$i", 'Línea no válida.');
                continue;
            }
            foreach (['idinsumo', 'idunidad_capturada'] as $key) {
                $this->integer($line[$key] ?? null, "lineas.$i.$key");
            }
            $id = $line['idinsumo'] ?? null;
            if (is_scalar($id) && isset($seen[(int)$id])) {
                $this->addError("lineas.$i.idinsumo", 'El insumo está repetido en el vale.');
            }
            if (is_scalar($id)) {
                $seen[(int)$id] = true;
            }
            // Reutiliza la validación decimal del catálogo sobre cada línea.
            $header = $this->data;
            $this->data = $line;
            $this->decimal('cantidad_capturada', 10, 4, true);
            $this->decimal('costo_capturado', 10, 4, false, true);
            foreach (['cantidad_capturada', 'costo_capturado'] as $key) {
                if (isset($this->errors[$key])) {
                    $this->addError("lineas.$i.$key", $this->errors[$key]);
                    unset($this->errors[$key]);
                }
            }
            $lines[$i] = array_intersect_key($this->data, array_flip([
                'idinsumo', 'idunidad_capturada', 'cantidad_capturada', 'costo_capturado',
            ]));
            $this->data = $header;
        }
        $this->data['lineas'] = $lines;
    }
}
