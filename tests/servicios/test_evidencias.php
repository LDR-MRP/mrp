<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: archivos temporales y dobles; nunca carga bootstrap, Config, Helpers ni BD.
$project = dirname(__DIR__, 2);
foreach (['LogLevel', 'AuditAction', 'Srv_estatusEnum', 'Srv_accionEnum', 'Srv_checklistEnum', 'Srv_tipoDatoEnum'] as $enum) {
    require_once $project . '/Enums/' . $enum . '.php';
}
require_once $project . '/Libraries/Core/ServiceResponse.php';

trait Loggable
{
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void {}
}

const CONFIG_PINTURA = '{"version":1,"clave":"pintura","nombre":"Pintura","campos":[],"checklist":['
    . '{"clave":"color","descripcion":"Color","obligatorio":true,"requiere_foto":false},'
    . '{"clave":"acabado","descripcion":"Acabado","obligatorio":true,"requiere_foto":true},'
    . '{"clave":"limpieza","descripcion":"Limpieza","obligatorio":false,"requiere_foto":true}]}';

class EvidenciasPDO extends PDO
{
    public array $orders = [1 => ['idorden' => 1, 'plantaid' => 1, 'estatus' => 'registrada', 'tipo_servicio' => 'pintura',
        'config_servicio' => CONFIG_PINTURA]];
    public array $inspections = [];
    public array $evidences = [];
    public array $history = [];
    public array $audit = [];
    public bool $failInsert = false;
    public bool $failCommit = false;
    public bool $failAudit = false;
    public int $begins = 0;
    private ?array $snapshot = null;
    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->inTransaction()) { throw new RuntimeException('Transacción anidada.'); }
        $this->snapshot = [$this->orders, $this->inspections, $this->evidences, $this->history, $this->audit];
        $this->begins++;
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool
    {
        if ($this->failCommit) { throw new RuntimeException('Fallo de commit simulado.'); }
        $this->snapshot = null;
        return true;
    }
    public function rollBack(): bool
    {
        [$this->orders, $this->inspections, $this->evidences, $this->history, $this->audit] = $this->snapshot;
        $this->snapshot = null;
        return true;
    }
}

trait EvidenciasModelFixture
{
    public function __construct(private EvidenciasPDO $db) {}
    public function getConexion(): PDO { return $this->db; }
}

class Srv_ordenModel
{
    use EvidenciasModelFixture;
    public function get(int $id): array|false { return $this->db->orders[$id] ?? false; }
    public function getForUpdate(int $id): array|false { return $this->get($id); }
    public function updateStatus(int $id, Srv_estatusEnum $status, int $uid): bool
    { $this->db->orders[$id]['estatus'] = $status->value; return true; }
    public function addHistory(mixed ...$args): bool { $this->db->history[] = $args; return true; }
    public function logAudit(mixed ...$args): bool
    {
        if ($this->db->failAudit) { throw new RuntimeException('Fallo de auditoría simulado.'); }
        $this->db->audit[] = $args;
        return true;
    }
}

class Srv_inspeccionModel
{
    use EvidenciasModelFixture;
    public function get(int $orderId, int $id): array|false
    {
        $row = $this->db->inspections[$id] ?? false;
        return $row && $row['idorden'] === $orderId ? $row : false;
    }
    public function create(int $orderId, array $data, int $uid): int
    {
        $id = count($this->db->inspections) + 1;
        $this->db->inspections[$id] = $data + ['idorden' => $orderId, 'idinspeccion' => $id];
        return $id;
    }
    public function countQualityAttempts(int $orderId): int
    { return count(array_filter($this->db->inspections, fn(array $i): bool => $i['idorden'] === $orderId && $i['tipo'] === 'calidad')); }
}

class Srv_evidenciaModel
{
    use EvidenciasModelFixture;
    public function get(int $id): array|false { return $this->db->evidences[$id] ?? false; }
    public function create(int $orderId, array $data, int $uid): int
    {
        if ($this->db->failInsert) { throw new RuntimeException('Fallo de inserción simulado.'); }
        $id = count($this->db->evidences) + 1;
        $this->db->evidences[$id] = $data + ['idorden' => $orderId, 'idevidencia' => $id, 'created_at' => '2026-12-14 18:15:00'];
        return $id;
    }
    public function list(int $orderId, array $filters = []): array
    {
        return array_slice(array_values(array_filter($this->db->evidences,
            fn(array $e): bool => $e['idorden'] === $orderId)), $filters['offset'] ?? 0, $filters['limit'] ?? 100);
    }
}

class Srv_alcanceModel {}
class Srv_permisosService
{
    public function can(array $user, string $permission): bool { return in_array($permission, $user['permissions'], true); }
    public function canView(array $user, array $order): bool { return $user['plantaid'] === $order['plantaid']; }
}

require_once $project . '/Services/Srv_costosService.php';
require_once $project . '/Services/Srv_camposService.php';
require_once $project . '/Services/Srv_flujoService.php';
require_once $project . '/Services/Srv_evidenciasService.php';

class EvidenciasServiceFixture extends Srv_evidenciasService
{
    public array $uploads = [];
    public bool $failMove = false;
    private array $downloadHeaders = [];
    private ?int $bufferLevelAtHeaders = null;
    public function __construct(private string $root, EvidenciasPDO $db)
    { parent::__construct(new Srv_ordenModel($db), new Srv_evidenciaModel($db), new Srv_inspeccionModel($db), new Srv_permisosService()); }
    protected function projectRoot(): string { return $this->root; }
    protected function isUploadedFile(string $path): bool { return in_array($path, $this->uploads, true) && is_file($path); }
    protected function moveUploadedFile(string $source, string $destination): bool
    { return !$this->failMove && rename($source, $destination); }
    protected function sendDownloadHeader(string $header): void
    {
        if ($this->downloadHeaders === []) {
            $this->bufferLevelAtHeaders = ob_get_level();
            // La captura del binario comienza después de la limpieza real del servicio.
            ob_start();
        }
        $this->downloadHeaders[] = $header;
    }
    public function downloadHeaders(): array { return $this->downloadHeaders; }
    public function bufferLevelAtHeaders(): ?int { return $this->bufferLevelAtHeaders; }
}

$root = sys_get_temp_dir() . '/srv-evidencias-' . bin2hex(random_bytes(8));
mkdir($root . '/uploads', 0750, true);
$db = new EvidenciasPDO();
$service = new EvidenciasServiceFixture($root, $db);
$user = ['id' => 1, 'plantaid' => 1, 'permissions' => ['r', 'w', 'u']];
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9S8AAAAASUVORK5CYII=');
$checks = 0;
$assert = function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) { throw new RuntimeException('Falló: ' . $message); }
    $checks++;
};
$upload = function (string $content, string $name = 'foto.jpg') use ($root, $service): array {
    $path = $root . '/uploads/' . bin2hex(random_bytes(8)) . '.jpg';
    file_put_contents($path, $content);
    $service->uploads[] = $path;
    return ['tmp_name' => $path, 'name' => $name, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content), 'type' => 'image/jpeg'];
};
$invalid = function (Closure $call, string $field, string $reason) use ($assert): void {
    try { $call(); throw new RuntimeException('Se aceptó: ' . $reason); }
    catch (InvalidArgumentException $e) {
        $errors = json_decode($e->getMessage(), true, 512, JSON_THROW_ON_ERROR);
        $assert($e->getCode() === 422 && isset($errors[$field]), $reason . ': 422 con índice');
        $assert(str_contains($errors[$field], $reason), 'causa del rechazo: ' . $reason);
    }
};
$notFound = function (Closure $call) use ($assert): void {
    try { $call(); throw new RuntimeException('Se esperaba 404.'); }
    catch (Exception $e) { $assert($e->getCode() === 404, 'descarga sin acceso devuelve 404'); }
};
$answers = static fn(string $tipo): array => array_map(static fn(array $i): array =>
    ['clave' => $i['clave'], 'valor' => $i['opciones'][0]], Srv_checklistEnum::items($tipo));
$verdict = static fn(string $color, string $acabado): array =>
    [['clave' => 'color', 'valor' => $color], ['clave' => 'acabado', 'valor' => $acabado, 'comentario' => 'Nota', 'etiqueta' => 'Falsa']];
$diskFiles = static fn(): array => glob($root . '/storage/srv_evidencias/1/*') ?: [];
$removeTemporary = function (string $path) use (&$removeTemporary): void {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    foreach (scandir($path) as $name) {
        if ($name !== '.' && $name !== '..') { $removeTemporary($path . '/' . $name); }
    }
    rmdir($path);
};

$exitCode = 0;
try {
    $php = $upload('<?php echo "no ejecutar";', 'renombrado.jpg');
    $invalid(fn() => $service->store(1, 'avance', [$php], $user), 'archivos.0', 'tipo real');
    $large = $upload($png);
    $handle = fopen($large['tmp_name'], 'ab');
    ftruncate($handle, 10 * 1024 * 1024 + 1);
    fclose($handle);
    // El tamaño declarado por el cliente es pequeño: manda el tamaño real.
    $invalid(fn() => $service->store(1, 'avance', [$large], $user), 'archivos.0', '10 MB');
    $badError = $upload($png);
    $badError['error'] = UPLOAD_ERR_PARTIAL;
    $invalid(fn() => $service->store(1, 'avance', [$badError], $user), 'archivos.0', 'carga HTTP');
    $native = new Srv_evidenciasService(new Srv_ordenModel($db), new Srv_evidenciaModel($db), new Srv_inspeccionModel($db), new Srv_permisosService());
    $temp = $upload($png);
    $invalid(fn() => $native->store(1, 'avance', [$temp], $user), 'archivos.0', 'carga HTTP');
    $invalid(fn() => $service->store(1, 'avance', array_fill(0, 11, $temp), $user), 'archivos.10', '10 archivos');
    $invalid(fn() => $service->store(1, 'avance', [$temp, $php], $user), 'archivos.1', 'tipo real');
    $assert(!$diskFiles() && !$db->evidences && !$db->inTransaction(), 'validar todo antes de escribir');

    $image = $upload($png, '../carpeta\\' . str_repeat('é', 270) . "\r\n\".php");
    $saved = $service->store(1, 'avance', $image, $user);
    $path = $saved['rutas'][0];
    $row = $db->evidences[$saved['ids_evidencia'][0]];
    $assert(preg_match('/^[a-f0-9]{32}\.png$/D', basename($path)) === 1, 'PNG con 32 hex y extensión real');
    $assert(file_get_contents($path) === $png && $row['mime'] === 'image/png', 'acepta PNG ignorando MIME y extensión del cliente');
    $assert((fileperms($path) & 0777) === 0640, 'archivo 0640');
    $assert((fileperms(dirname($path)) & 0777) === 0750, 'carpeta 0750');
    $assert(mb_strlen($row['nombre_original'], 'UTF-8') === 255 && !preg_match('/[\r\n"\/\\\\]/', $row['nombre_original']), 'nombre original saneado y máximo 255');
    $assert(!str_contains($row['ruta'], $row['nombre_original']), 'nombre original ausente de ruta física');

    $pdf = $upload("%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n", 'dictamen.png');
    $invalid(fn() => $service->store(1, 'avance', [$pdf], $user), 'archivos.0', 'tipo real');
    $document = $service->store(1, 'avance', [$pdf], $user, null, 'documento');
    $assert(str_ends_with($document['rutas'][0], '.pdf'), 'documento acepta PDF');
    $invalid(fn() => $service->store(1, 'calidad', [$temp], $user, null, 'pdi'), 'idinspeccion', 'PDI');

    $list = $service->list(1, $user);
    $assert(count($list) === 2 && !isset($list[0]['ruta']) && isset($list[0]['url']), 'listado omite rutas internas');
    ob_start();
    echo 'bytes previos del bootstrap';
    ob_start();
    echo 'bytes de una dependencia cargada';
    $service->download($row['idevidencia'], $user);
    $assert(ob_get_clean() === $png, 'descarga reproduce el contenido');
    $assert($service->bufferLevelAtHeaders() === 0, 'descarga limpia todos los búferes antes de las cabeceras');
    $headers = $service->downloadHeaders();
    $assert(count($headers) === 5, 'descarga emite las cinco cabeceras');
    $assert(in_array('Content-Type: ' . $row['mime'], $headers, true), 'Content-Type usa el MIME de BD');
    $assert(in_array('X-Content-Type-Options: nosniff', $headers, true), 'descarga incluye nosniff');
    $assert(in_array('Content-Length: ' . strlen($png), $headers, true), 'Content-Length coincide con el binario');
    $assert(in_array('Cache-Control: private, no-store', $headers, true), 'descarga impide caché compartida y almacenamiento');
    $disposition = array_values(array_filter($headers, static fn(string $header): bool => str_starts_with($header, 'Content-Disposition:')))[0] ?? '';
    $assert(str_starts_with($disposition, 'Content-Disposition: inline; filename="')
        && str_contains($disposition, 'filename*=UTF-8\'\'' . rawurlencode($row['nombre_original']))
        && !preg_match('/[\r\n]/', $disposition), 'disposición inline con filename saneado y filename* UTF-8');
    $notFound(fn() => $service->download($row['idevidencia'], array_replace($user, ['plantaid' => 2])));
    $notFound(fn() => $service->download(999, $user));
    $db->evidences[99] = $row;
    $db->evidences[99]['ruta'] = 'uploads/' . basename($temp['tmp_name']);
    $notFound(fn() => $service->download(99, $user));
    symlink($temp['tmp_name'], dirname($path) . '/escape.png');
    $db->evidences[99]['ruta'] = 'storage/srv_evidencias/1/escape.png';
    $notFound(fn() => $service->download(99, $user));
    unlink(dirname($path) . '/escape.png');
    unset($db->evidences[99]);

    $payload = ['respuestas' => $answers('inspeccion_inicial'), 'observaciones' => ''];
    $bad = $service->inspect(1, $user, $payload, ['fotos' => [$php]]);
    $assert($bad->code === 422 && isset($bad->data->{'fotos.0'}), 'Workflow convierte MIME inválido a 422 indexado');
    $assert(!$db->inspections && $db->orders[1]['estatus'] === 'registrada', 'inspección inválida revierte BD');
    $before = count($diskFiles());
    $db->failInsert = true;
    $failed = $service->inspect(1, $user, $payload, ['fotos' => [$upload($png)]]);
    $assert($failed->code === 500 && count($diskFiles()) === $before && !$db->inspections, 'limpieza al fallar inserción después de mover');
    $db->failInsert = false;
    $db->failAudit = true;
    $failed = $service->inspect(1, $user, $payload, ['fotos' => [$upload($png)]]);
    $assert($failed->code === 500 && count($diskFiles()) === $before && !$db->inspections, 'auditoría fallida revierte archivo, inspección y estatus');
    $db->failAudit = false;
    $db->failCommit = true;
    $failed = $service->inspect(1, $user, $payload, ['fotos' => [$upload($png)]]);
    $assert($failed->code === 500 && count($diskFiles()) === $before && !$db->inspections, 'commit fallido limpia archivos');
    $db->failCommit = false;
    $begins = $db->begins;
    $photo = $upload($png);
    $multi = [];
    foreach (['name', 'tmp_name', 'error', 'size', 'type'] as $key) { $multi[$key] = [$photo[$key]]; }
    $success = $service->inspect(1, $user, $payload, ['fotos' => $multi]);
    $assert($success->success && $success->data['estatus'] === 'inspeccionada', 'inspección integrada con $_FILES múltiple');
    $assert($db->begins === $begins + 1 && count($db->history) === 1 && count($db->audit) === 1, 'una transacción con historial y auditoría');
    $last = end($db->evidences);
    $assert($last['idinspeccion'] === $success->data['idinspeccion'], 'foto ligada a inspección');

    $db->orders[1]['estatus'] = 'en_calidad';
    $qualityUser = array_replace($user, ['permissions' => ['r', 'u']]);
    $quality = ['resultado' => 'aprobada', 'respuestas' => $verdict('aprobado', 'aprobado')];
    $before = count($diskFiles());
    $missing = $service->qualityVerdict(1, $qualityUser, $quality, ['fotos' => [$upload($png)]]);
    $assert($missing->code === 422 && count($diskFiles()) === $before, 'sin PDI revierte también fotos');
    $limit = $service->qualityVerdict(1, $qualityUser, $quality, ['fotos' => array_fill(0, 10, $temp), 'pdi' => $temp]);
    $assert($limit->code === 422 && isset($limit->data->{'pdi.0'}), 'límite conjunto fotos más PDI');
    $pdi = $upload("%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n", 'PDI.pdf');
    $success = $service->qualityVerdict(1, $qualityUser, $quality, ['pdi' => $pdi, 'fotos' => [$upload($png)]]);
    $assert($success->success && $success->data['estatus'] === 'liberada', 'dictamen con permiso u sin exigir w');
    $pdis = array_values(array_filter($db->evidences, fn(array $e): bool => $e['tipo_archivo'] === 'pdi'));
    $assert(count($pdis) === 1 && $pdis[0]['idinspeccion'] === $success->data['idinspeccion'], 'PDI ligado al dictamen actual');
    $assert($pdis[0]['mime'] === 'application/pdf' && str_ends_with($pdis[0]['ruta'], '.pdf'), 'PDI conserva MIME y extensión real');

    $db->orders[1]['estatus'] = 'en_calidad';
    $malformed = $service->qualityVerdict(1, $qualityUser, $quality, ['pdi' => 'inválido']);
    $assert($malformed->code === 422 && isset($malformed->data->{'pdi.0'}), 'carga mal formada devuelve 422 indexado');
    $reject = ['resultado' => 'rechazada', 'respuestas' => $verdict('rechazado', 'aprobado'), 'observaciones' => 'Requiere corregir acabado'];
    $rejected = $service->qualityVerdict(1, $qualityUser, $reject, []);
    $assert($rejected->success && $rejected->data['estatus'] === 'en_proceso', 'rechazo sin archivos permitido');

    // Campos de archivo vacíos del navegador: no son una carga, pero la inspección sigue exigiendo foto.
    $empty = ['name' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0], 'type' => ['']];
    $emptyItem = ['name' => ['acabado' => ''], 'tmp_name' => ['acabado' => ''], 'error' => ['acabado' => UPLOAD_ERR_NO_FILE], 'size' => ['acabado' => 0]];
    $db->orders[1]['estatus'] = 'en_calidad';
    $r = $service->qualityVerdict(1, $qualityUser, $quality,
        ['pdi' => $upload("%PDF-1.4\n%%EOF\n", 'PDI.pdf'), 'fotos' => $empty, 'foto_reactivo' => $emptyItem]);
    $assert($r->success && $r->data['estatus'] === 'liberada', 'aprobar con fotos vacías');
    $saved = json_decode(end($db->inspections)['respuestas'], true);
    $assert($saved === [['clave' => 'color', 'etiqueta' => 'Color', 'valor' => 'aprobado'],
        ['clave' => 'acabado', 'etiqueta' => 'Acabado', 'valor' => 'aprobado', 'comentario' => 'Nota']],
        'dictamen guarda la etiqueta de la OT y no la del cliente');
    $db->orders[1]['estatus'] = 'registrada';
    $r = $service->inspect(1, $user, $payload, ['fotos' => $empty]);
    $assert($r->code === 422 && !$db->inTransaction(), 'inspección inicial exige foto aunque el campo llegue vacío');

    // Ejecuta un dictamen que debe fallar sin dejar rastro.
    $db->orders[1]['estatus'] = 'en_calidad';
    $fails = function (int $code, array $payload, array $files, string $field, string $reason) use ($service, $qualityUser, $db, $diskFiles, $assert): void {
        $before = [$db->orders, $db->inspections, $db->evidences, count($db->history), count($diskFiles())];
        $r = $service->qualityVerdict(1, $qualityUser, $payload, $files);
        $assert($r->code === $code && ($field === '' || isset($r->data->{$field})), $reason . ' (' . $r->code . ')');
        $assert([$db->orders, $db->inspections, $db->evidences, count($db->history), count($diskFiles())] === $before, $reason . ': sin rastro');
    };
    $pdiFile = fn(): array => $upload("%PDF-1.4\n%%EOF\n", 'PDI.pdf');
    $item = fn(string $clave, ?string $content = null): array =>
        array_map(static fn(mixed $v): array => [$clave => $v], $upload($content ?? $png));

    // CAT-16: aprobar con reactivos rechazados, aun con PDI y foto.
    $fails(422, ['resultado' => 'aprobada', 'respuestas' => $verdict('rechazado', 'aprobado')], ['pdi' => $pdiFile()], 'color', 'CAT-16 obligatorio rechazado');
    $optional = [...$verdict('aprobado', 'aprobado'), ['clave' => 'limpieza', 'valor' => 'rechazado']];
    $fails(422, ['resultado' => 'aprobada', 'respuestas' => $optional],
        ['pdi' => $pdiFile(), 'foto_reactivo' => $item('limpieza')], 'limpieza', 'CAT-16 opcional rechazado');

    // CAT-11: foto por reactivo rechazado.
    $reject['respuestas'] = $verdict('rechazado', 'rechazado');
    $fails(422, $reject, [], 'foto_reactivo.acabado', 'CAT-11 sin foto');
    $fails(422, $reject, ['fotos' => [$upload($png)]], 'foto_reactivo.acabado', 'CAT-11 foto general no cuenta');
    $fails(422, $reject, ['foto_reactivo' => $item('color')], 'foto_reactivo.acabado', 'CAT-11 foto de otro reactivo');
    $fails(422, $reject, ['foto_reactivo' => $item('ajeno')], 'foto_reactivo.ajeno', 'CAT-11 reactivo ajeno');
    $fails(422, $reject, ['foto_reactivo' => $item(str_repeat('x', 61))], 'foto_reactivo', 'CAT-11 clave demasiado larga');
    $fails(422, $reject, ['foto_reactivo' => $item('acabado', '<?php')], 'foto_reactivo.acabado', 'CAT-11 archivo que no es imagen');
    $r = $service->qualityVerdict(1, $qualityUser, $reject, ['foto_reactivo' => $item('acabado')]);
    $last = end($db->evidences);
    $assert($r->success && $r->data['estatus'] === 'en_proceso' && $last['reactivo_clave'] === 'acabado'
        && $last['idinspeccion'] === $r->data['idinspeccion'], 'CAT-11 foto ligada al reactivo y al dictamen');

    // OT abierta con el código anterior: 409 hasta completar su configuración.
    $db->orders[1] = array_replace($db->orders[1], ['estatus' => 'en_calidad', 'config_servicio' => null]);
    $fails(409, $quality, ['pdi' => $pdiFile()], '', 'OT sin configuración');
    $db->orders[1]['config_servicio'] = CONFIG_PINTURA;
    $assert($service->qualityVerdict(1, $qualityUser, $quality, ['pdi' => $pdiFile()])->success, 'continúa al completar su configuración');

    $boundary = $upload($png);
    $handle = fopen($boundary['tmp_name'], 'ab');
    ftruncate($handle, 10 * 1024 * 1024);
    fclose($handle);
    $savedBoundary = $service->store(1, 'avance', [$boundary], $user);
    $assert(filesize($savedBoundary['rutas'][0]) === 10 * 1024 * 1024, 'límite inclusivo de 10 MB');
    $ten = [];
    for ($i = 0; $i < 10; $i++) { $ten[] = $upload($png); }
    $savedTen = $service->store(1, 'avance', $ten, $user);
    $assert(count($savedTen['rutas']) === 10 && count(array_unique(array_map('basename', $savedTen['rutas']))) === 10, 'acepta diez archivos con nombres únicos');
    $db->orders[1]['estatus'] = 'finalizada';
    try { $service->store(1, 'cierre', [$temp], $user); throw new RuntimeException('Se escribió en OT finalizada.'); }
    catch (Exception $e) { $assert($e->getCode() === 409, 'bloqueo de evidencias en OT finalizada'); }

    echo 'OK: ' . $checks . ' comprobaciones de evidencias y Workflow, sin BD ni HTTP; cargas y persistencia con dobles, MIME y archivos reales.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    $removeTemporary($root);
}
exit($exitCode);
