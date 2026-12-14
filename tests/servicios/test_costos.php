<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: no carga bootstrap, configuración, modelos ni conexión de BD.
require_once dirname(__DIR__, 2) . '/Services/ServiceOrderCostService.php';

$service = new ServiceOrderCostService();
$cases = [
    'original con materiales y costos reales' => [
        [['idactividad' => 1, 'origen' => 'original', 'horas_estimadas' => 2,
            'costo_estimado' => '800.00', 'costo_real' => '900.00']],
        [['idactividad' => 1, 'cantidad_estimada' => 2, 'costo_unitario_estimado' => 450,
            'cantidad_consumida' => 1.5, 'costo_unitario_real' => 500]],
        ['estimado' => ['mano_obra' => 800.0, 'materiales' => 900.0, 'total' => 1700.0],
            'real' => ['mano_obra' => 900.0, 'materiales' => 750.0, 'total' => 1650.0]],
    ],
    'adicionales autorizada, pendiente y no_autorizada' => [
        [
            ['idactividad' => 1, 'origen' => 'original', 'costo_estimado' => 100],
            ['idactividad' => 2, 'origen' => 'adicional', 'estatus_autorizacion' => 'autorizada', 'costo_estimado' => 50],
            ['idactividad' => 3, 'origen' => 'adicional', 'estatus_autorizacion' => 'pendiente', 'costo_estimado' => 900],
            ['idactividad' => 4, 'origen' => 'adicional', 'estatus_autorizacion' => 'no_autorizada', 'costo_estimado' => 800],
        ],
        [
            ['idactividad' => 2, 'cantidad_estimada' => 2, 'costo_unitario_estimado' => 25],
            ['idactividad' => 3, 'cantidad_estimada' => 10, 'costo_unitario_estimado' => 100],
            ['idactividad' => 4, 'cantidad_estimada' => 10, 'costo_unitario_estimado' => 200],
            ['idactividad' => null, 'cantidad_estimada' => 1, 'costo_unitario_estimado' => 20],
        ],
        ['estimado' => ['mano_obra' => 150.0, 'materiales' => 70.0, 'total' => 220.0],
            'real' => ['mano_obra' => 0.0, 'materiales' => 0.0, 'total' => 0.0]],
    ],
    'detalle anidado, decimales, cero capturado y filas eliminadas' => [
        [
            ['origen' => 'original', 'costo_estimado' => '10.10', 'costo_real' => 0,
                'materiales' => [['cantidad_estimada' => '0.125', 'costo_unitario_estimado' => '10.1234',
                    'cantidad_consumida' => '0.250', 'costo_unitario_real' => '12.1234']]],
            ['origen' => 'original', 'estado' => 0, 'costo_estimado' => 999, 'costo_real' => 999],
        ],
        [['cantidad_estimada' => 1, 'costo_unitario_estimado' => 999, 'estado' => 0]],
        ['estimado' => ['mano_obra' => 10.1, 'materiales' => 1.27, 'total' => 11.37],
            'real' => ['mano_obra' => 0.0, 'materiales' => 3.03, 'total' => 3.03]],
    ],
];

try {
    foreach ($cases as $name => [$activities, $materials, $expected]) {
        if ($service->calculate($activities, $materials) !== $expected) {
            throw new RuntimeException('Falló: ' . $name);
        }
        echo 'OK: ' . $name . PHP_EOL;
    }
    echo 'OK: 3 casos de costos, sin base de datos.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
