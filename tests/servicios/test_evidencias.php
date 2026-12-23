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

// Configuración de versión 2 (srv_007): los dos checklists congelados, sin requiere_foto.
const CONFIG_V2 = '{"version":2,"clave":"pintura","nombre":"Pintura","campos":[],'
    . '"checklist":[{"clave":"color","descripcion":"Color","obligatorio":true}],'
    . '"checklist_inicial":[{"clave":"carroceria","descripcion":"Carrocería","obligatorio":true},'
    . '{"clave":"llantas","descripcion":"Llantas","obligatorio":false}]}';

class EvidenciasPDO extends PDO
{
    public array $orders = [1 => ['idorden' => 1, 'plantaid' => 1, 'estatus' => 'registrada', 'tipo_servicio' => 'pintura',
        'config_servicio' => CONFIG_PINTURA],
        2 => ['idorden' => 2, 'plantaid' => 1, 'estatus' => 'registrada', 'tipo_servicio' => 'pintura', 'config_servicio' => CONFIG_V2]];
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
const SRV_BANDEJA = 212;
class Mysql {}
require_once $project . '/Models/Srv_bandejaModel.php';
class RejectionBandejaFixture extends Srv_bandejaModel
{
    use EvidenciasModelFixture;
    public function activities(int $technicianId, ?int $activityId = null, ?int $orderId = null): array
    {
        if ($orderId !== 1 || $this->db->orders[1]['estatus'] !== 'en_proceso') return [];
        if ($technicianId === 22) return [['estatus' => 'en_proceso', 'ciclo' => 2, 'tramos_total' => 0, 'tramos_ciclo' => 0, 'idtramo' => null]];
        if ($technicianId !== 21) return [];
        return [['estatus' => 'en_proceso', 'ciclo' => 2, 'tramos_total' => 1 + ($this->db->orders[1]['tramos_ciclo'] ?? 0), 'tramos_ciclo' => $this->db->orders[1]['tramos_ciclo'] ?? 0, 'idtramo' => null, 'fecha_fin' => $this->db->orders[1]['fecha_fin'] ?? null]];
    }
    public function latestQualityRejection(int $orderId): array|false { return ['idinspeccion' => 50]; }
}
class Srv_permisosService
{
    public function can(array $user, string $permission, ?int $module = null): bool { return in_array($permission, $module === SRV_BANDEJA ? ($user['bandeja'] ?? []) : $user['permissions'], true); }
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
    { parent::__construct(new Srv_ordenModel($db), new Srv_evidenciaModel($db), new Srv_inspeccionModel($db), new Srv_permisosService(), bandejaModel: new RejectionBandejaFixture($db)); }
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
$upload = function (string $content, string $name = 'foto.png') use ($root, $service): array {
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
    $invalid(fn() => $service->store(1, 'avance', [$upload($png, 'foto.txt')], $user), 'archivos.0', 'extensión del archivo no está permitida');
    $invalid(fn() => $service->store(1, 'avance', [$upload($png, 'foto')], $user), 'archivos.0', 'extensión del archivo no está permitida');
    $invalid(fn() => $service->store(1, 'avance', [$upload($png, 'foto.jpg')], $user), 'archivos.0', 'no coincide con su extensión');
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

    $image = $upload($png, '../carpeta\\' . str_repeat('é', 270) . "\r\n\".png");
    $saved = $service->store(1, 'avance', $image, $user);
    $path = $saved['rutas'][0];
    $row = $db->evidences[$saved['ids_evidencia'][0]];
    $assert(preg_match('/^[a-f0-9]{32}\.png$/D', basename($path)) === 1, 'PNG con 32 hex y extensión real');
    $assert(file_get_contents($path) === $png && $row['mime'] === 'image/png', 'acepta PNG con extensión válida ignorando el MIME declarado por el cliente');
    $assert((fileperms($path) & 0777) === 0640, 'archivo 0640');
    $assert((fileperms(dirname($path)) & 0777) === 0750, 'carpeta 0750');
    $assert(mb_strlen($row['nombre_original'], 'UTF-8') === 255 && !preg_match('/[\r\n"\/\\\\]/', $row['nombre_original']), 'nombre original saneado y máximo 255');
    $assert(!str_contains($row['ruta'], $row['nombre_original']), 'nombre original ausente de ruta física');

    $pdfContent = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n";
    $invalid(fn() => $service->store(1, 'avance', [$upload($pdfContent, 'factura.pdf.php')], $user, null, 'documento'), 'archivos.0', 'extensión del archivo no está permitida');
    $invalid(fn() => $service->store(1, 'avance', [$upload($pdfContent, 'factura.png')], $user, null, 'documento'), 'archivos.0', 'no coincide con su extensión');
    $pdf = $upload($pdfContent, 'FACTURA.PDF');
    $invalid(fn() => $service->store(1, 'avance', [$pdf], $user), 'archivos.0', 'tipo real');
    $document = $service->store(1, 'avance', [$pdf], $user, null, 'documento');
    $assert(str_ends_with($document['rutas'][0], '.pdf'), 'documento acepta extensión PDF en mayúsculas y conserva sufijo derivado del MIME');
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

    // Permiso limitado a las evidencias del rechazo vigente, no al resto de la OT.
    $oldStatus = $db->orders[1]['estatus'];
    $db->orders[1]['estatus'] = 'en_proceso';
    $db->evidences[90] = ['etapa' => 'calidad', 'idinspeccion' => 50, 'idactividad' => null, 'tipo_documento' => null] + $row;
    $db->evidences[91] = ['idinspeccion' => 49] + $db->evidences[90];
    $db->evidences[92] = ['etapa' => 'cierre'] + $db->evidences[90];
    $db->evidences[93] = ['etapa' => 'inspeccion'] + $db->evidences[90];
    $db->evidences[94] = ['idorden' => 2] + $db->evidences[90];
    $db->evidences[95] = ['idactividad' => 7, 'tipo_documento' => 'cotizacion'] + $db->evidences[90];
    $tech = ['id' => 21, 'permissions' => [], 'bandeja' => ['r'], 'plantaid' => 1];
    $download = new EvidenciasServiceFixture($root, $db);
    $download->download(90, $tech);
    $assert(ob_get_clean() === $png, 'Bandeja r descarga rechazo vigente propio');
    $db->orders[1]['tramos_ciclo'] = 1;
    $download = new EvidenciasServiceFixture($root, $db);
    $download->download(90, $tech);
    $assert(ob_get_clean() === $png, 'Reproceso iniciado y pausado sin tramo abierto descarga rechazo');
    $db->orders[1]['fecha_fin'] = '2026-12-21 09:00:00';
    $notFound(fn() => $service->download(90, $tech));
    unset($db->orders[1]['tramos_ciclo'], $db->orders[1]['fecha_fin']);
    foreach ([91, 92, 93, 94, 95] as $id) $notFound(fn() => $service->download($id, $tech));
    $notFound(fn() => $service->download(90, ['id' => 22] + $tech));
    $notFound(fn() => $service->download(90, ['id' => 23] + $tech));
    foreach (['liberada', 'finalizada'] as $status) {
        $db->orders[1]['estatus'] = $status;
        $notFound(fn() => $service->download(90, $tech));
    }
    $download = new EvidenciasServiceFixture($root, $db);
    $download->download(91, $user);
    $assert(ob_get_clean() === $png, 'OT r conserva acceso al rechazo anterior');
    $db->orders[1]['estatus'] = $oldStatus;
    foreach (range(90, 95) as $id) unset($db->evidences[$id]);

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
    $assert(json_decode($db->inspections[$success->data['idinspeccion']]['respuestas'], true) === $payload['respuestas'],
        'versión 1: la inspección de 9 puntos se guarda igual que antes');
    $assert($db->begins === $begins + 1 && count($db->history) === 1 && count($db->audit) === 1, 'una transacción con historial y auditoría');
    $last = end($db->evidences);
    $assert($last['idinspeccion'] === $success->data['idinspeccion'], 'foto ligada a inspección');

    $db->orders[1]['estatus'] = 'en_calidad';
    $qualityUser = array_replace($user, ['permissions' => ['r', 'u']]);
    $quality = ['resultado' => 'aprobada', 'respuestas' => $verdict('aprobado', 'aprobado')];
    $before = count($diskFiles());
    $missing = $service->qualityVerdict(1, $qualityUser, $quality, ['fotos' => [$upload($png)]]);
    $assert($missing->code === 422 && count($diskFiles()) === $before, 'sin PDI revierte también fotos');
    $limit = $service->qualityVerdict(1, $qualityUser, $quality, ['fotos' => array_fill(0, 20, $temp), 'pdi' => $temp]);
    $assert($limit->code === 422 && isset($limit->data->{'pdi.0'}) && str_contains($limit->data->{'pdi.0'}, 'Máximo 20 archivos'),
        'límite conjunto de 20: fotos más PDI');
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
    // Versión 1: el reactivo rechazado exige foto aunque su requiere_foto congelado sea false.
    $rejected = $service->qualityVerdict(1, $qualityUser, $reject, []);
    $assert($rejected->code === 422 && isset($rejected->data->{'foto_reactivo.color'}) && $db->orders[1]['estatus'] === 'en_calidad',
        'versión 1: rechazado sin foto aunque requiere_foto sea false');
    $colorPhoto = array_map(static fn(mixed $v): array => ['color' => $v], $upload($png));
    $rejected = $service->qualityVerdict(1, $qualityUser, $reject, ['foto_reactivo' => $colorPhoto]);
    $assert($rejected->success && $rejected->data['estatus'] === 'en_proceso', 'rechazo sin PDI ni fotos generales permitido');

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
    $fails(422, $reject, ['foto_reactivo' => $item('acabado', '<?php')], 'foto_reactivo.acabado.0', 'CAT-11 archivo que no es imagen');

    // foto_reactivo[clave][]: de 1 a 3 fotos por reactivo rechazado, solo en reactivos rechazados.
    $photos = function (array $counts) use ($upload, $png): array {
        $files = [];
        foreach ($counts as $clave => $n) {
            for ($i = 0; $i < $n; $i++) {
                foreach ($upload($png) as $key => $value) { $files[$key][$clave][$i] = $value; }
            }
        }
        return $files;
    };
    $fails(422, $reject, ['foto_reactivo' => $photos(['color' => 1, 'acabado' => 4])], 'foto_reactivo.acabado', 'Máximo 3 fotos por reactivo');
    $mixed = array_replace($reject, ['respuestas' => $verdict('rechazado', 'aprobado')]);
    $fails(422, $mixed, ['foto_reactivo' => $photos(['color' => 1, 'acabado' => 1])], 'foto_reactivo.acabado', 'Solo se adjuntan fotos a reactivos marcados como Rechazado');
    $fails(422, $quality, ['pdi' => $pdiFile(), 'foto_reactivo' => $photos(['color' => 1])], 'foto_reactivo.color', 'foto en un dictamen aprobado');
    // D42: el resultado debe corresponder al checklist.
    $fails(422, array_replace($reject, ['respuestas' => $verdict('aprobado', 'aprobado')]), ['fotos' => [$upload($png)]], 'resultado', 'D42 rechazo sin ningún reactivo rechazado');
    $optionalOnly = array_replace($reject, ['respuestas' => [...$verdict('aprobado', 'aprobado'), ['clave' => 'limpieza', 'valor' => 'rechazado']]]);
    $fails(422, $optionalOnly, [], 'foto_reactivo.limpieza', 'D42 opcional rechazado exige foto');
    $r = $service->qualityVerdict(1, $qualityUser, $reject, ['foto_reactivo' => $photos(['color' => 1, 'acabado' => 3])]);
    $last = end($db->evidences);
    $byItem = array_count_values(array_column(array_filter($db->evidences, fn(array $e): bool =>
        $e['idinspeccion'] === $r->data['idinspeccion']), 'reactivo_clave'));
    $assert($r->success && $r->data['estatus'] === 'en_proceso' && $last['reactivo_clave'] === 'acabado'
        && $last['idinspeccion'] === $r->data['idinspeccion'] && $byItem === ['color' => 1, 'acabado' => 3],
        'CAT-11 fotos ligadas al reactivo y al dictamen');

    // D42: observaciones opcionales y sin mínimo al rechazar.
    foreach ([['sin observaciones', []], ['observación corta', ['observaciones' => 'ok']]] as [$case, $extra]) {
        $db->orders[1]['estatus'] = 'en_calidad';
        $payloadD42 = ['resultado' => 'rechazada', 'respuestas' => $verdict('rechazado', 'aprobado')] + $extra;
        $r = $service->qualityVerdict(1, $qualityUser, $payloadD42, ['foto_reactivo' => $photos(['color' => 2])]);
        $assert($r->success && $r->data['estatus'] === 'en_proceso', 'D42 rechazo válido ' . $case);
        $assert(end($db->history)[4] === ($extra['observaciones'] ?? null), 'D42 historial ' . $case);
    }
    $db->orders[1]['estatus'] = 'en_calidad';
    $optionalPhoto = array_replace($optionalOnly, ['observaciones' => '']);
    $r = $service->qualityVerdict(1, $qualityUser, $optionalPhoto, ['foto_reactivo' => $photos(['limpieza' => 1])]);
    $assert($r->success && $r->data['estatus'] === 'en_proceso', 'D42 opcional rechazado basta para rechazar');

    // 100 MB por envío: el undécimo archivo de 10 MB ya no cabe.
    $db->orders[1]['estatus'] = 'en_calidad';
    $heavy = [];
    for ($i = 0; $i < 11; $i++) {
        $heavy[] = $upload($png);
        $handle = fopen(end($heavy)['tmp_name'], 'ab');
        ftruncate($handle, 10 * 1024 * 1024);
        fclose($handle);
    }
    $fails(422, $reject, ['fotos' => $heavy, 'foto_reactivo' => $photos(['color' => 1, 'acabado' => 1])], 'fotos.10', '100 MB');
    foreach ($heavy as $file) { unlink($file['tmp_name']); }

    // Inspección inicial de versión 1: 9 puntos sin fotos por reactivo.
    $db->orders[1]['estatus'] = 'registrada';
    $legacy = $service->inspect(1, $user, $payload, ['fotos' => [$upload($png)], 'foto_reactivo' => $photos(['carroceria' => 1])]);
    $assert($legacy->code === 422 && isset($legacy->data->{'foto_reactivo.carroceria'})
        && str_contains($legacy->data->{'foto_reactivo.carroceria'}, 'no admite'), 'versión 1: sin fotos por reactivo');
    // Regresión: la validación de los 9 puntos pasó del Request al flujo; mismas claves y mensajes que el enum.
    $legacyFails = function (array $answers, array $expected, string $reason) use ($service, $user, $payload, $upload, $png, $db, $diskFiles, $assert): void {
        $before = [$db->orders, $db->inspections, $db->evidences, count($db->history), count($diskFiles())];
        $r = $service->inspect(1, $user, ['respuestas' => $answers] + $payload, ['fotos' => [$upload($png)]]);
        $assert($r->code === 422 && (array)$r->data === $expected, $reason . ': ' . json_encode($r->data, JSON_UNESCAPED_UNICODE));
        $assert((array)$r->data === Srv_checklistEnum::validate('inspeccion_inicial', $answers), $reason . ': distinto al enum');
        $assert([$db->orders, $db->inspections, $db->evidences, count($db->history), count($diskFiles())] === $before, $reason . ': sin rastro');
    };
    $nine = $payload['respuestas'];
    $legacyFails(array_slice($nine, 0, 8), ['combustible' => 'La respuesta es obligatoria.'], 'versión 1: punto faltante');
    $legacyFails([], array_fill_keys(array_column($nine, 'clave'), 'La respuesta es obligatoria.'), 'versión 1: sin respuestas');
    $invalidValue = $nine;
    $invalidValue[8]['valor'] = 'medio';
    $invalidValue[0]['valor'] = 'con_observacion_x';
    $legacyFails($invalidValue, ['carroceria' => 'El valor no es una opción válida.', 'combustible' => 'El valor no es una opción válida.'],
        'versión 1: valor inválido');
    $legacyFails([...$nine, $nine[0]], ['carroceria' => 'La clave está repetida.'], 'versión 1: clave repetida');

    // Inspección inicial de versión 2: checklist congelado, OK o Con observación, fotos del reactivo.
    $inspects = function (int $code, array $answers, array $files, string $field, string $reason) use ($service, $user, $db, $diskFiles, $assert): ServiceResponse {
        $before = [$db->orders, $db->inspections, $db->evidences, count($db->history), count($diskFiles())];
        $r = $service->inspect(2, $user, ['respuestas' => $answers, 'observaciones' => ''], $files);
        $assert($r->code === $code && ($field === '' || isset($r->data->{$field})), $reason . ' (' . $r->code . ' ' . json_encode($r->data) . ')');
        $assert($field === '' || str_contains($r->data->{$field}, $reason), 'causa del rechazo: ' . $reason);
        $assert($code < 400 || [$db->orders, $db->inspections, $db->evidences, count($db->history), count($diskFiles())] === $before, $reason . ': sin rastro');
        return $r;
    };
    $ok = [['clave' => 'carroceria', 'valor' => 'ok']];
    $observed = [['clave' => 'carroceria', 'valor' => 'con_observacion', 'comentario' => 'Rayón']];
    $general = fn(): array => ['fotos' => [$upload($png)]];
    $inspects(422, [['clave' => 'carroceria', 'valor' => 'no_aplica']], $general(), 'carroceria', 'opción válida');
    $inspects(422, $answers('inspeccion_inicial'), $general(), 'combustible', 'no pertenece al checklist');
    $inspects(422, [['clave' => 'llantas', 'valor' => 'ok']], $general(), 'carroceria', 'obligatoria');
    $inspects(422, $observed, $general(), 'foto_reactivo.carroceria', 'Adjunta al menos una foto de: Carrocería');
    $inspects(422, $observed, ['foto_reactivo' => $photos(['carroceria' => 4])], 'foto_reactivo.carroceria', 'Máximo 3 fotos por reactivo');
    $inspects(422, $ok, $general() + ['foto_reactivo' => $photos(['carroceria' => 1])], 'foto_reactivo.carroceria', 'marcados como Con observación');
    $inspects(422, $observed, ['foto_reactivo' => $photos(['carroceria' => 1, 'llantas' => 1])], 'foto_reactivo.llantas', 'marcados como Con observación');
    $inspects(422, $observed, ['foto_reactivo' => $photos(['carroceria' => 1, 'ajeno' => 1])], 'foto_reactivo.ajeno', 'no pertenece al checklist');
    $inspects(422, $ok, [], 'archivos.0', 'al menos un archivo');
    $r = $inspects(200, [...$observed, ['clave' => 'llantas', 'valor' => 'ok', 'etiqueta' => 'Falsa']],
        ['foto_reactivo' => $photos(['carroceria' => 3])], '', 'inspección con fotos del reactivo');
    $saved = json_decode($db->inspections[$r->data['idinspeccion']]['respuestas'], true);
    $assert($r->data['estatus'] === 'inspeccionada' && $saved === [
        ['clave' => 'carroceria', 'etiqueta' => 'Carrocería', 'valor' => 'con_observacion', 'comentario' => 'Rayón'],
        ['clave' => 'llantas', 'etiqueta' => 'Llantas', 'valor' => 'ok']], 'versión 2: respuestas con la etiqueta de la OT');
    $own = array_filter($db->evidences, fn(array $e): bool => $e['idinspeccion'] === $r->data['idinspeccion']);
    $assert(count($own) === 3 && array_unique(array_column($own, 'reactivo_clave')) === ['carroceria']
        && array_unique(array_column($own, 'etapa')) === ['inspeccion'], 'versión 2: fotos del reactivo en la inspección');
    $db->orders[2]['estatus'] = 'registrada';
    $inspects(200, $ok, $general(), '', 'inspección sin observaciones');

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
