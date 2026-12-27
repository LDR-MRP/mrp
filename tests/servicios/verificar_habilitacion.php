<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$modules = [
    'SRV_SERVICIOS' => [208, '<strong>Servicios - </strong> Menú'],
    'SRV_ORDENES' => [209, '<strong>Servicios - </strong> Órdenes de servicio'],
    'SRV_CATALOGOS' => [210, '<strong>Servicios - </strong> Catálogos'],
    'SRV_AGENDA' => [211, '<strong>Servicios - </strong> Agenda del taller'],
    'SRV_BANDEJA' => [212, '<strong>Servicios - </strong> Bandeja del técnico'],
    'SRV_TARIFAS' => [213, '<strong>Servicios - </strong> Tarifas'],
    'SRV_ALMACEN' => [214, '<strong>Servicios - </strong> Almacén'],
];

$failed = false;
function reportCheck(string $label, bool $ok): void
{
    global $failed;
    echo ($ok ? 'OK ' : 'FALLA ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}

reportCheck('bcmath', extension_loaded('bcmath'));
foreach (['upload_max_filesize' => 10, 'post_max_size' => 100] as $setting => $minimum) {
    $bytes = ini_parse_quantity((string) ini_get($setting));
    reportCheck("$setting >= {$minimum}M", $bytes >= $minimum * 1024 * 1024);
}
reportCheck('max_file_uploads >= 20', (int) ini_get('max_file_uploads') >= 20);
foreach (['storage/srv_evidencias', 'Logs'] as $directory) {
    $path = $root . '/' . $directory;
    reportCheck("$directory con escritura", is_dir($path) && is_writable($path));
}

foreach ($modules as $name => [$id]) {
    reportCheck("$name = $id", defined($name) && constant($name) === $id);
}

try {
    // El servidor carga su configuración mediante auto_prepend_file.
    require_once $root . '/Libraries/Core/Conexion.php';
    ob_start();
    try {
        $db = Conexion::getInstance()->conect();
    } finally {
        ob_end_clean();
    }
    if (!$db instanceof PDO) {
        throw new RuntimeException();
    }
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('SET TRANSACTION READ ONLY');
    $db->beginTransaction();
    $titles = $db->query(
        'SELECT idmodulo, titulo FROM modulo WHERE idmodulo BETWEEN 208 AND 214 LIMIT 7'
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($modules as [$id, $title]) {
        reportCheck("Módulo $id con título exacto", ($titles[$id] ?? null) === $title);
    }

    $roles = $db->prepare(
        'SELECT p.moduloid, r.idrol, r.nombrerol, p.r, p.w, p.u, p.d
         FROM permisos p JOIN rol r ON r.idrol = p.rolid
         WHERE p.moduloid BETWEEN 208 AND 214 AND (p.r = 1 OR p.w = 1 OR p.u = 1 OR p.d = 1)
         ORDER BY p.moduloid, r.idrol LIMIT 100 OFFSET ?'
    );
    $assigned = [];
    $offset = 0;
    do {
        $roles->bindValue(1, $offset, PDO::PARAM_INT);
        $roles->execute();
        $rows = $roles->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $flags = '';
            foreach (['r', 'w', 'u', 'd'] as $flag) {
                if ((int) $row[$flag] === 1) {
                    $flags .= $flag;
                }
            }
            $assigned[$row['moduloid']][] = $row['idrol'] . ' ' . $row['nombrerol'] . " ($flags)";
        }
        $offset += count($rows);
    } while (count($rows) === 100);
    $db->rollBack();
    foreach ($modules as [$id]) {
        echo "Roles $id " . implode(', ', $assigned[$id] ?? ['sin permisos asignados']) . PHP_EOL;
    }
} catch (Throwable $error) {
    reportCheck('Conexión o consulta de solo lectura', false);
}

exit($failed ? 1 : 0);
