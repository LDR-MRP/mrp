<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: no carga bootstrap, configuración, modelos ni conexión de BD.
require_once dirname(__DIR__, 2) . '/Services/Srv_costosService.php';

$service = new Srv_costosService();
$cases = [
    'original con materiales y costos reales' => [
        [['idactividad' => 1, 'origen' => 'original', 'horas_estimadas' => 2,
            'costo_estimado' => '800.00', 'costo_real' => '900.00']],
        [['idactividad' => 1, 'cantidad_estimada' => 2, 'costo_unitario_estimado' => 450,
            'cantidad_consumida' => 1.5, 'costo_unitario_real' => 500]],
        ['estimado' => ['mano_obra' => 800.0, 'servicios_externos' => 0.0, 'materiales' => 900.0, 'total' => 1700.0],
            'real' => ['mano_obra' => 900.0, 'servicios_externos' => 0.0, 'materiales' => 750.0, 'total' => 1650.0]],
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
        ['estimado' => ['mano_obra' => 150.0, 'servicios_externos' => 0.0, 'materiales' => 70.0, 'total' => 220.0],
            'real' => ['mano_obra' => 0.0, 'servicios_externos' => 0.0, 'materiales' => 0.0, 'total' => 0.0]],
    ],
    'detalle anidado, decimales, cero capturado y filas eliminadas' => [
        [
            ['origen' => 'original', 'costo_estimado' => '10.10', 'costo_real' => 0,
                'materiales' => [['cantidad_estimada' => '0.125', 'costo_unitario_estimado' => '10.1234',
                    'cantidad_consumida' => '0.250', 'costo_unitario_real' => '12.1234']]],
            ['origen' => 'original', 'estado' => 0, 'costo_estimado' => 999, 'costo_real' => 999],
        ],
        [['cantidad_estimada' => 1, 'costo_unitario_estimado' => 999, 'estado' => 0]],
        ['estimado' => ['mano_obra' => 10.1, 'servicios_externos' => 0.0, 'materiales' => 1.27, 'total' => 11.37],
            'real' => ['mano_obra' => 0.0, 'servicios_externos' => 0.0, 'materiales' => 3.03, 'total' => 3.03]],
    ],
    'OT mixta con adicionales externos y materiales planos' => [
        [
            ['idactividad' => 1, 'costo_estimado' => '100.10', 'costo_real' => '110.20'],
            ['idactividad' => 2, 'tipo_ejecutor' => 'proveedor', 'costo_estimado' => '300.25', 'costo_real' => '350.35'],
            ['idactividad' => 3, 'tipo_ejecutor' => 'proveedor', 'origen' => 'adicional',
                'estatus_autorizacion' => 'autorizada', 'costo_estimado' => '20.15', 'costo_real' => '30.05'],
            ['idactividad' => 4, 'tipo_ejecutor' => 'proveedor', 'origen' => 'adicional',
                'estatus_autorizacion' => 'pendiente', 'costo_estimado' => '90.00'],
            ['idactividad' => 5, 'tipo_ejecutor' => 'proveedor', 'origen' => 'adicional',
                'estatus_autorizacion' => 'no_autorizada', 'costo_estimado' => '99.00', 'costo_real' => '1.00'],
            ['idactividad' => 6, 'tipo_ejecutor' => 'proveedor', 'estado' => 0, 'costo_estimado' => '999.00', 'costo_real' => '999.00'],
        ],
        [
            ['idactividad' => null, 'cantidad_estimada' => 2, 'costo_unitario_estimado' => 5, 'cantidad_consumida' => 1, 'costo_unitario_real' => 6],
            ['idactividad' => 3, 'cantidad_estimada' => 3, 'costo_unitario_estimado' => 4, 'cantidad_consumida' => 2, 'costo_unitario_real' => 5],
            ['idactividad' => 4, 'cantidad_estimada' => 10, 'costo_unitario_estimado' => 8, 'cantidad_consumida' => 1, 'costo_unitario_real' => 7],
        ],
        ['estimado' => ['mano_obra' => 100.10, 'servicios_externos' => 320.40, 'materiales' => 22.0, 'total' => 442.50],
            'real' => ['mano_obra' => 110.20, 'servicios_externos' => 381.40, 'materiales' => 23.0, 'total' => 514.60]],
    ],
    'proveedor exclusivo y materiales anidados' => [
        [['tipo_ejecutor' => 'proveedor', 'costo_estimado' => '50.15', 'costo_real' => '60.25',
            'materiales' => [['cantidad_estimada' => 1, 'costo_unitario_estimado' => '1.20', 'cantidad_consumida' => 1, 'costo_unitario_real' => '1.30']]]],
        [],
        ['estimado' => ['mano_obra' => 0.0, 'servicios_externos' => 50.15, 'materiales' => 1.20, 'total' => 51.35],
            'real' => ['mano_obra' => 0.0, 'servicios_externos' => 60.25, 'materiales' => 1.30, 'total' => 61.55]],
    ],
    'sumas decimales y materiales redondeados al final' => [
        [
            ['costo_estimado' => '999999999999.95', 'costo_real' => '999999999999.95'],
            ['costo_estimado' => '0.01', 'costo_real' => '0.01'],
            ['tipo_ejecutor' => 'proveedor', 'costo_estimado' => '0.02', 'costo_real' => '0.02'],
        ],
        [
            ['cantidad_estimada' => '0.001', 'costo_unitario_estimado' => '3.0000',
                'cantidad_consumida' => '0.001', 'costo_unitario_real' => '3.0000'],
            ['cantidad_estimada' => '0.001', 'costo_unitario_estimado' => '3.0000',
                'cantidad_consumida' => '0.001', 'costo_unitario_real' => '3.0000'],
        ],
        ['estimado' => ['mano_obra' => 999999999999.96, 'servicios_externos' => 0.02, 'materiales' => 0.01, 'total' => 999999999999.99],
            'real' => ['mano_obra' => 999999999999.96, 'servicios_externos' => 0.02, 'materiales' => 0.01, 'total' => 999999999999.99]],
    ],
];

try {
    foreach ($cases as $name => [$activities, $materials, $expected]) {
        if ($service->calculate($activities, $materials) !== $expected) {
            throw new RuntimeException('Falló: ' . $name);
        }
        echo 'OK: ' . $name . PHP_EOL;
    }
    $activities = [
        ['idactividad' => 1, 'origen' => 'original', 'costo_estimado' => '100.00', 'costo_real' => '110.00'],
        ['idactividad' => 2, 'origen' => 'adicional', 'estatus_autorizacion' => 'autorizada', 'costo_estimado' => '10.00', 'costo_real' => '12.00'],
        ['idactividad' => 3, 'origen' => 'adicional', 'estatus_autorizacion' => 'pendiente', 'costo_estimado' => '99.00'],
        ['idactividad' => 4, 'origen' => 'adicional', 'estatus_autorizacion' => 'no_autorizada', 'costo_estimado' => '99.00'],
        ['idactividad' => 5, 'origen' => 'original', 'estado' => 0, 'costo_estimado' => '99.00'],
    ];
    $material = static fn(int $id, ?int $activity, string $quantity, string $cost): array => [
        'idinsumo' => $id, 'idactividad' => $activity, 'descripcion' => 'Prueba', 'unidad' => 'PZ',
        'cantidad_estimada' => $quantity, 'costo_unitario_estimado' => $cost,
        'cantidad_consumida' => '99.000', 'costo_unitario_real' => '99.0000',
    ];
    $materials = [
        $material(1, 1, '2', '4'), $material(1, 2, '1', '3'), $material(2, null, '1', '2'),
        $material(4, 3, '99', '99'), $material(4, 4, '99', '99'), $material(4, 5, '99', '99'),
        ['estado' => 0] + $material(1, null, '99', '99'),
    ];
    $actual = [
        ['idinsumo' => 1, 'descripcion' => 'Prueba', 'unidad' => 'PZ', 'cantidad_real' => '2.5000', 'importe_real' => '7.01'],
        ['idinsumo' => 3, 'descripcion' => 'No presupuestado', 'unidad' => 'PZ', 'cantidad_real' => '0.5000', 'importe_real' => '0.03'],
    ];
    $expected = ['estimado' => ['mano_obra' => 110.0, 'servicios_externos' => 0.0, 'materiales' => 13.0, 'total' => 123.0],
        'real' => ['mano_obra' => 122.0, 'servicios_externos' => 0.0, 'materiales' => 7.04, 'total' => 129.04]];
    if ($service->calculate($activities, $materials, $actual) !== $expected
        || $service->calculate($activities, $materials, [])['real']['materiales'] !== 0.0) {
        throw new RuntimeException('Falló: costo de materiales de almacén, incluido consumo cero.');
    }
    echo "OK: costo real neto de almacén e importes manuales ignorados\n";
    $rows = array_column($service->consumption($activities, $materials, $actual), null, 'idinsumo');
    if (array_keys($rows) !== [1, 2, 3]
        || $rows[1]['cantidad_estimada'] !== 3.0 || $rows[1]['cantidad_real'] !== 2.5
        || $rows[1]['importe_estimado'] !== 11.0 || $rows[1]['importe_real'] !== 7.01
        || $rows[1]['desviacion_cantidad'] !== -0.5 || $rows[1]['desviacion_importe'] !== -3.99
        || $rows[2]['desviacion_importe'] !== -2.0 || $rows[3]['desviacion_importe'] !== 0.03) {
        throw new RuntimeException('Falló: estimado vigente, consumo por insumo y desviación.');
    }
    echo "OK: estimado vigente y consumo por insumo, incluidos fuera de presupuesto\n";
    echo 'OK: ' . (count($cases) + 2) . ' casos de costos, sin base de datos.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
