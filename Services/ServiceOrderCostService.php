<?php

class ServiceOrderCostService
{
    /**
     * Materiales planos de getMaterials(); también admite actividades con materiales
     * anidados y materiales generales como segundo argumento (Detalle de OT).
     * costo_estimado/costo_real son importes de mano de obra, no tarifas por hora.
     */
    public function calculate(array $actividades, array $materiales = []): array
    {
        $costos = [
            'estimado' => ['mano_obra' => 0.0, 'materiales' => 0.0, 'total' => 0.0],
            'real' => ['mano_obra' => 0.0, 'materiales' => 0.0, 'total' => 0.0],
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
            if ($presupuestada) {
                $costos['estimado']['mano_obra'] += (float)($actividad['costo_estimado'] ?? 0);
            }
            // El real refleja los costos capturados, independientemente de su presupuesto.
            $costos['real']['mano_obra'] += (float)($actividad['costo_real'] ?? 0);
            foreach ($actividad['materiales'] ?? [] as $material) {
                $this->addMaterial($costos, $material, $presupuestada);
            }
        }
        foreach ($materiales as $material) {
            $id = $material['idactividad'] ?? null;
            $this->addMaterial($costos, $material, $id === null || ($incluidas[(int)$id] ?? false));
        }
        foreach (['estimado', 'real'] as $tipo) {
            $costos[$tipo]['mano_obra'] = round($costos[$tipo]['mano_obra'], 2);
            $costos[$tipo]['materiales'] = round($costos[$tipo]['materiales'], 2);
            $costos[$tipo]['total'] = round($costos[$tipo]['mano_obra'] + $costos[$tipo]['materiales'], 2);
        }
        return $costos;
    }

    private function addMaterial(array &$costos, array $material, bool $presupuestado): void
    {
        if (isset($material['estado']) && (int)$material['estado'] === 0) {
            return;
        }
        if ($presupuestado) {
            $costos['estimado']['materiales'] += (float)($material['cantidad_estimada'] ?? 0)
                * (float)($material['costo_unitario_estimado'] ?? 0);
        }
        $costos['real']['materiales'] += (float)($material['cantidad_consumida'] ?? 0)
            * (float)($material['costo_unitario_real'] ?? 0);
    }
}
