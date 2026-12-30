<?php

class Srv_costosService
{
    // Las cantidades tienen tres decimales y los costos unitarios cuatro.
    private const MATERIAL_SCALE = 7;
    /**
     * Materiales planos de getMaterials(); también admite actividades con materiales
     * anidados y materiales generales como segundo argumento (Detalle de OT).
     * costo_estimado/costo_real son importes de mano de obra interna o servicios externos según el ejecutor.
     */
    public function calculate(array $actividades, array $materiales = [], ?array $consumo = null, bool $decimal = false): array
    {
        $costos = [
            'estimado' => ['mano_obra' => '0.00', 'servicios_externos' => '0.00', 'materiales' => '0', 'total' => '0.00'],
            'real' => ['mano_obra' => '0.00', 'servicios_externos' => '0.00', 'materiales' => '0', 'total' => '0.00'],
        ];
        $incluidas = [];
        foreach ($actividades as $actividad) {
            $activa = !isset($actividad['estado']) || (int)$actividad['estado'] !== 0;
            $presupuestada = $this->budgeted($actividad);
            if (isset($actividad['idactividad'])) {
                $incluidas[(int)$actividad['idactividad']] = $presupuestada;
            }
            if (!$activa) {
                continue;
            }
            $concepto = ($actividad['tipo_ejecutor'] ?? 'tecnico') === 'proveedor' ? 'servicios_externos' : 'mano_obra';
            if ($presupuestada) {
                $costos['estimado'][$concepto] = bcadd(
                    $costos['estimado'][$concepto], (string)($actividad['costo_estimado'] ?? 0), 2
                );
            }
            // El real refleja los costos capturados, independientemente de su presupuesto.
            $costos['real'][$concepto] = bcadd(
                $costos['real'][$concepto], (string)($actividad['costo_real'] ?? 0), 2
            );
            foreach ($actividad['materiales'] ?? [] as $material) {
                $this->addMaterial($costos, $material, $presupuestada, $consumo === null);
            }
        }
        foreach ($materiales as $material) {
            $id = $material['idactividad'] ?? null;
            $this->addMaterial($costos, $material, $id === null || ($incluidas[(int)$id] ?? false), $consumo === null);
        }
        foreach ($consumo ?? [] as $row) {
            $costos['real']['materiales'] = bcadd($costos['real']['materiales'], (string)$row['importe_real'], 2);
        }
        foreach (['estimado', 'real'] as $tipo) {
            // Redondear los materiales solo después de sumar todos los productos.
            $costos[$tipo]['materiales'] = $this->roundMoney($costos[$tipo]['materiales']);
            $costos[$tipo]['total'] = bcadd(
                bcadd($costos[$tipo]['mano_obra'], $costos[$tipo]['servicios_externos'], 2),
                $costos[$tipo]['materiales'],
                2
            );
            // La API conserva sus importes numéricos; todas las operaciones anteriores son decimales.
            if (!$decimal) {
                $costos[$tipo] = array_map(static fn(string $value): float => (float)$value, $costos[$tipo]);
            }
        }
        return $costos;
    }

    public function isHistorical(array $order): bool
    {
        return (int)($order['materiales_historicos'] ?? 1) === 1;
    }

    public function plantEstimate(array $row): array
    {
        $quantity = (string)$row['cantidad_planta'];
        $hasStock = bccomp($quantity, '0', 4) > 0;
        return [
            'costo_en_planta' => $hasStock,
            'costo_unitario_estimado' => $hasStock
                ? bcadd(bcdiv((string)$row['valor_planta'], $quantity, 5), '0.00005', 4) : '0.0000',
        ];
    }

    public function estimatedOrder(int $id, Srv_alcanceModel $model): float
    {
        $rows = [];
        foreach (['getActivities', 'getMaterials'] as $method) {
            $rows[$method] = [];
            for ($offset = 0; ; $offset += 500) {
                $page = $model->$method($id, 500, $offset);
                $rows[$method] = array_merge($rows[$method], $page);
                if (count($page) < 500) break;
            }
        }
        return $this->calculate($rows['getActivities'], $rows['getMaterials'])['estimado']['total'];
    }

    /** Completa el estimado de una OT vinculada a almacén con su unidad base y promedio de planta. */
    public function inventoryMaterial(array $order, mixed $material, Srv_alcanceModel $model): array
    {
        $id = is_array($material) ? ($material['idinsumo'] ?? null) : null;
        if (is_bool($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int)$id < 1) {
            throw new InvalidArgumentException(json_encode(['idinsumo' => 'Selecciona un insumo activo.']));
        }
        $row = $model->inventoryEstimate((int)$id, (int)$order['plantaid']);
        if (!$row) {
            throw new InvalidArgumentException(json_encode(['idinsumo' => 'Selecciona un insumo activo.']));
        }
        $material['idinsumo'] = (int)$id;
        $material['unidad'] = $row['unidad'];
        $material['descripcion'] ??= $row['descripcion'];
        if (array_key_exists('costo_unitario_estimado', $material)) {
            throw new InvalidArgumentException(json_encode(['costo_unitario_estimado' => 'El costo del insumo se calcula con el promedio de la planta.']));
        }
        return $material + $this->plantEstimate($row);
    }

    /** Estimado vigente y consumo neto de kárdex, agrupados por insumo. */
    public function consumption(array $activities, array $materials, array $actual): array
    {
        $budgeted = [];
        foreach ($activities as $activity) {
            $budgeted[(int)$activity['idactividad']] = $this->budgeted($activity);
        }
        $rows = [];
        foreach ($actual as $row) {
            $rows[(int)$row['idinsumo']] = $row + ['cantidad_estimada' => '0', 'importe_estimado' => '0'];
        }
        foreach ($materials as $material) {
            $activityId = $material['idactividad'] ?? null;
            if ((int)($material['estado'] ?? 2) === 0 || !isset($material['idinsumo'])
                || ($activityId !== null && !($budgeted[(int)$activityId] ?? false))) {
                continue;
            }
            $id = (int)$material['idinsumo'];
            $rows[$id] ??= [
                'idinsumo' => $id, 'descripcion' => $material['descripcion'], 'unidad' => $material['unidad'],
                'cantidad_estimada' => '0', 'importe_estimado' => '0', 'cantidad_real' => '0', 'importe_real' => '0',
            ];
            $rows[$id]['cantidad_estimada'] = bcadd($rows[$id]['cantidad_estimada'], (string)$material['cantidad_estimada'], 4);
            $rows[$id]['importe_estimado'] = bcadd($rows[$id]['importe_estimado'], $this->materialEstimate($material), self::MATERIAL_SCALE);
        }
        ksort($rows, SORT_NUMERIC);
        foreach ($rows as &$row) {
            $row['idinsumo'] = (int)$row['idinsumo'];
            $estimate = $this->roundMoney($row['importe_estimado']);
            $row['desviacion_cantidad'] = (float)bcsub((string)$row['cantidad_real'], $row['cantidad_estimada'], 4);
            $row['desviacion_importe'] = (float)bcsub((string)$row['importe_real'], $estimate, 2);
            $row['cantidad_estimada'] = (float)$row['cantidad_estimada'];
            $row['cantidad_real'] = (float)$row['cantidad_real'];
            $row['importe_estimado'] = (float)$estimate;
            $row['importe_real'] = (float)$row['importe_real'];
        }
        unset($row);
        return array_values($rows);
    }

    private function budgeted(array $activity): bool
    {
        return (int)($activity['estado'] ?? 2) !== 0 && (($activity['origen'] ?? 'original') === 'original'
            || ($activity['estatus_autorizacion'] ?? null) === 'autorizada');
    }

    private function materialEstimate(array $material): string
    {
        return bcmul((string)($material['cantidad_estimada'] ?? 0), (string)($material['costo_unitario_estimado'] ?? 0), self::MATERIAL_SCALE);
    }

    private function roundMoney(string $value): string
    {
        return bcadd($value, bccomp($value, '0', self::MATERIAL_SCALE) < 0 ? '-0.005' : '0.005', 2);
    }

    private function addMaterial(array &$costos, array $material, bool $presupuestado, bool $manual): void
    {
        if (isset($material['estado']) && (int)$material['estado'] === 0) {
            return;
        }
        if ($presupuestado) {
            $estimated = $this->materialEstimate($material);
            $costos['estimado']['materiales'] = bcadd($costos['estimado']['materiales'], $estimated, self::MATERIAL_SCALE);
        }
        if (!$manual) {
            return;
        }
        $actual = bcmul(
            (string)($material['cantidad_consumida'] ?? 0),
            (string)($material['costo_unitario_real'] ?? 0),
            self::MATERIAL_SCALE
        );
        $costos['real']['materiales'] = bcadd($costos['real']['materiales'], $actual, self::MATERIAL_SCALE);
    }
}
