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
    public function calculate(array $actividades, array $materiales = []): array
    {
        $costos = [
            'estimado' => ['mano_obra' => '0.00', 'servicios_externos' => '0.00', 'materiales' => '0', 'total' => '0.00'],
            'real' => ['mano_obra' => '0.00', 'servicios_externos' => '0.00', 'materiales' => '0', 'total' => '0.00'],
        ];
        $incluidas = [];
        foreach ($actividades as $actividad) {
            $activa = !isset($actividad['estado']) || (int)$actividad['estado'] !== 0;
            $presupuestada = $activa && (($actividad['origen'] ?? 'original') === 'original'
                || ($actividad['estatus_autorizacion'] ?? null) === 'autorizada');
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
                $this->addMaterial($costos, $material, $presupuestada);
            }
        }
        foreach ($materiales as $material) {
            $id = $material['idactividad'] ?? null;
            $this->addMaterial($costos, $material, $id === null || ($incluidas[(int)$id] ?? false));
        }
        foreach (['estimado', 'real'] as $tipo) {
            // Redondear los materiales solo después de sumar todos los productos.
            $materials = $costos[$tipo]['materiales'];
            $half = bccomp($materials, '0', self::MATERIAL_SCALE) < 0 ? '-0.005' : '0.005';
            $costos[$tipo]['materiales'] = bcadd($materials, $half, 2);
            $costos[$tipo]['total'] = bcadd(
                bcadd($costos[$tipo]['mano_obra'], $costos[$tipo]['servicios_externos'], 2),
                $costos[$tipo]['materiales'],
                2
            );
            // La API conserva sus importes numéricos; todas las operaciones anteriores son decimales.
            $costos[$tipo] = array_map(static fn(string $value): float => (float)$value, $costos[$tipo]);
        }
        return $costos;
    }

    private function addMaterial(array &$costos, array $material, bool $presupuestado): void
    {
        if (isset($material['estado']) && (int)$material['estado'] === 0) {
            return;
        }
        if ($presupuestado) {
            $estimated = bcmul(
                (string)($material['cantidad_estimada'] ?? 0),
                (string)($material['costo_unitario_estimado'] ?? 0),
                self::MATERIAL_SCALE
            );
            $costos['estimado']['materiales'] = bcadd($costos['estimado']['materiales'], $estimated, self::MATERIAL_SCALE);
        }
        $actual = bcmul(
            (string)($material['cantidad_consumida'] ?? 0),
            (string)($material['costo_unitario_real'] ?? 0),
            self::MATERIAL_SCALE
        );
        $costos['real']['materiales'] = bcadd($costos['real']['materiales'], $actual, self::MATERIAL_SCALE);
    }
}
