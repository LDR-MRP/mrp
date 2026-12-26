<?php
namespace Requests\Srv_inventario;

class MovimientoRequest extends ReversoRequest
{
    public const SERIES = [
        'inventario_inicial' => 'E', 'compra' => 'E', 'ajuste_positivo' => 'A',
        'ajuste_negativo' => 'A', 'traspaso' => 'T', 'salida_centro_consumo' => 'S',
        'devolucion_proveedor' => 'S', 'salida_ot' => 'S', 'devolucion_ot' => 'E',
    ];

    protected array $fields = ['operacion_uuid', 'tipo', 'idalmacen', 'idalmacen_destino',
        'idorden', 'idcentro', 'idtecnico', 'idproveedor_mrp', 'referencia', 'idmotivo', 'motivo_texto',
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
        if (in_array($type, ['salida_ot', 'devolucion_ot'], true)) {
            $this->integer($this->input('idorden'), 'idorden');
        } elseif ($this->input('idorden') !== null) {
            $this->addError('idorden', 'La orden corresponde únicamente a movimientos de OT.');
        }
        if (in_array($type, ['salida_centro_consumo', 'salida_ot'], true) && $this->input('idtecnico') === null) {
            $this->addError('idtecnico', 'Selecciona el técnico que recibe.');
        }
        if (in_array($type, ['compra', 'devolucion_proveedor'], true)) {
            $providerId = \Srv_proveedorMrpModel::normalizeId($this->input('idproveedor_mrp'));
            if ($providerId === null) {
                $this->addError('idproveedor_mrp', 'Selecciona un proveedor válido.');
            } else {
                $this->data['idproveedor_mrp'] = $providerId;
            }
        } elseif (array_key_exists('idproveedor_mrp', $this->data)) {
            $this->addError('idproveedor_mrp', 'El proveedor corresponde únicamente a compras y devoluciones a proveedor.');
        }
        $this->optionalText('referencia', 255);
        if ($this->input('confirmar_variacion') !== null) {
            $this->flag('confirmar_variacion');
        }
        $inputLines = $this->input('lineas');
        if (!is_array($inputLines) || !array_is_list($inputLines) || !$inputLines) {
            $this->addError('lineas', 'Captura al menos un insumo.');
            return;
        }
        $lines = [];
        $seen = [];
        foreach ($inputLines as $i => $line) {
            if (!is_array($line)) {
                $this->addError("lineas.$i", 'Línea no válida.');
                continue;
            }
            foreach (['idinsumo', 'idunidad_capturada'] as $key) {
                $this->integer($line[$key] ?? null, "lineas.$i.$key");
            }
            $uniqueField = $type === 'devolucion_ot' ? 'idlinea_origen' : 'idinsumo';
            if ($type === 'devolucion_ot') {
                $this->integer($line['idlinea_origen'] ?? null, "lineas.$i.idlinea_origen");
            }
            $id = $line[$uniqueField] ?? null;
            if (is_scalar($id) && isset($seen[(int)$id])) {
                if ($type === 'salida_ot') {
                    $this->addError('lineas', 'Cada insumo puede aparecer una sola vez en la salida');
                } else {
                    $this->addError("lineas.$i.$uniqueField", $type === 'devolucion_ot'
                        ? 'La línea de origen está repetida en el vale.' : 'El insumo está repetido en el vale.');
                }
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
            if ($type === 'devolucion_ot') {
                $lines[$i]['idlinea_origen'] = $line['idlinea_origen'] ?? null;
            }
            $this->data = $header;
        }
        $this->data['lineas'] = $lines;
    }
}
