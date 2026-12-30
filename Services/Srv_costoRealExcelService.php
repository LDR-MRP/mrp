<?php

class Srv_costoRealExcelService
{
    private const LABELS = [
        'materiales' => 'Materiales', 'mano_obra' => 'Mano de obra interna',
        'servicios_externos' => 'Servicios externos', 'total' => 'Total',
    ];

    public function build(Generator $rows, array $rubros)
    {
        return (new Srv_xlsxWriter())->build($this->sheets($rows, $rubros), count($rubros) + 1);
    }

    /** El detalle se consume por lotes. El resumen conserva solo los acumulados por grupo. */
    public function sheets(Generator $rows, array $rubros): Generator
    {
        $amounts = array_merge($rubros, ['total']);
        $labels = array_map(static fn(string $key): string => self::LABELS[$key], $amounts);
        $groups = ['tipo_servicio' => [], 'modelo' => []];
        yield 'Detalle' => $this->detail($rows, $groups, $amounts, $labels);
        yield 'Resumen' => $this->summary($groups, $amounts, $labels);
    }

    private function detail(Generator $rows, array &$groups, array $amounts, array $labels): Generator
    {
        yield array_merge(['Folio', 'VIN', 'Tipo de servicio', 'Modelo', 'Fecha', 'Estatus', 'Marcas'], $labels);
        foreach ($rows as $row) {
            $marks = [];
            if ($row['cancelada']) {
                $marks[] = 'Cancelada';
            }
            if ($row['historica']) {
                $marks[] = 'Materiales de captura manual';
            }
            if ($row['mano_obra_manual'] ?? false) {
                $marks[] = 'Mano de obra manual';
            }
            foreach (['tipo_servicio', 'modelo'] as $field) {
                Srv_costoRealService::group($groups[$field], $row, $field, array_slice($amounts, 0, -1));
            }
            $values = [$row['folio'], $row['vin'], $row['tipo_servicio']['nombre'], $row['modelo'],
                $row['fecha'], Srv_estatusEnum::from($row['estatus'])->label(), implode(', ', $marks)];
            foreach ($amounts as $key) {
                $values[] = $row[$key];
            }
            yield $values;
        }
    }

    private function summary(array $groups, array $amounts, array $labels): Generator
    {
        yield array_merge(['Agrupación', 'Nombre', 'OT'], $labels);
        foreach ($groups as $field => $items) {
            foreach ($items as $item) {
                $type = $field === 'tipo_servicio';
                $values = [$type ? 'Tipo de servicio' : 'Modelo',
                    $type ? $item[$field]['nombre'] : $item[$field], $item['ot']];
                foreach ($amounts as $key) {
                    $values[] = $item[$key];
                }
                yield $values;
            }
        }
    }
}
