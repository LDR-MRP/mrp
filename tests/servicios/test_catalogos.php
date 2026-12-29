<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: dobles en memoria; nunca carga bootstrap, Config, Helpers ni BD.
$project = dirname(__DIR__, 2);
foreach (['LogLevel', 'AuditAction', 'Srv_tipoDatoEnum'] as $enum) {
    require_once $project . '/Enums/' . $enum . '.php';
}
foreach (['ServiceResponse', 'ApiResponser', 'Requests', 'Auditable'] as $core) {
    require_once $project . '/Libraries/Core/' . $core . '.php';
}
const SRV_ORDENES = 209;
const SRV_CATALOGOS = 210;

trait Loggable
{
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void {}
}

/** Registra el SQL y comprueba que cada marcador tenga su parámetro. */
class Mysql
{
    public static array $queries = [];
    public static array $params = [];
    public function __construct() {}
    private function record(string $sql, array $params): void
    {
        self::$queries[] = $sql;
        self::$params[] = $params;
        if (substr_count($sql, '?') !== count($params)) {
            throw new LogicException('Marcadores y parámetros no coinciden: ' . $sql);
        }
    }
    public function insert(string $query, array $arrValues) { $this->record($query, $arrValues); return '1'; }
    public function select(string $query, array $arrValues = []) { $this->record($query, $arrValues); return ['siguiente' => 1, 'checklist' => 'calidad']; }
    public function select_all(string $query, array $arrValues = []) { $this->record($query, $arrValues); return []; }
    public function update(string $query, array $arrValues) { $this->record($query, $arrValues); return true; }
}

class LogAuditModel
{
    public static array $rows = [];
    public function register(array $data): bool { self::$rows[] = $data; return true; }
}

class PermisosModel
{
    public function permisosModulo(int $rol): array
    {
        $all = ['r' => 1, 'w' => 1, 'u' => 1, 'd' => 1];
        return match ($rol) {
            1 => [SRV_CATALOGOS => $all],
            2 => [SRV_ORDENES => $all],
            3 => [SRV_CATALOGOS => ['r' => 1, 'w' => 0, 'u' => 0, 'd' => 0]],
            default => [],
        };
    }
}

require_once $project . '/Models/Srv_catalogoModel.php';
require_once $project . '/Services/Srv_permisosService.php';
require_once $project . '/Services/Srv_catalogosService.php';
require_once $project . '/Requests/Srv_ordenes/BaseOrdenRequest.php';
foreach (['BaseCatalogoRequest', 'TipoRequest', 'CampoRequest', 'ReactivoRequest', 'EstadoRequest'] as $class) {
    require_once $project . '/Requests/Srv_catalogos/' . $class . '.php';
}

require_once $project . '/Controllers/Api/V1/Srv_catalogosController.php';

/** Controlador real: solo sustituye la salida HTTP (header, echo y exit) por una excepción. */
class SalidaHttp extends Exception {}
class CatalogosControllerFixture extends Controllers\Api\V1\Srv_catalogosController
{
    public function successResponse(mixed $data, string $message = '', int $code = 200)
    { throw new SalidaHttp(json_encode(['code' => $code, 'data' => $data]), $code); }
    public function errorResponse(string $message, int $code = 500, mixed $data = null)
    { throw new SalidaHttp(json_encode(['code' => $code, 'message' => $message] + ($data ? ['errors' => $data] : [])), $code); }
}

class CatalogoPDO extends PDO
{
    public array $rows = [];
    public array $audit = [];
    private ?array $snapshot = null;
    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->inTransaction()) { throw new RuntimeException('Transacción anidada.'); }
        $this->snapshot = [$this->rows, $this->audit];
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; return true; }
    public function rollBack(): bool { [$this->rows, $this->audit] = $this->snapshot; $this->snapshot = null; return true; }
}

/** Mismas firmas que el modelo real, en memoria. */
class CatalogoModelFake extends Srv_catalogoModel
{
    private const PK = ['tipo' => 'idtipo_servicio', 'campo' => 'idcampo', 'opcion' => 'idopcion', 'reactivo' => 'idreactivo',
        'reactivo_inicial' => 'idreactivo'];
    private const PARENT = ['campo' => 'idtipo_servicio', 'opcion' => 'idcampo', 'reactivo' => 'idtipo_servicio',
        'reactivo_inicial' => 'idtipo_servicio'];
    private const LABEL = ['tipo' => 'nombre', 'campo' => 'etiqueta', 'opcion' => 'etiqueta', 'reactivo' => 'descripcion',
        'reactivo_inicial' => 'descripcion'];
    /** Los dos checklists comparten tabla (e identificadores), como en srv_cat_checklist. */
    private const CHECKLIST = ['reactivo' => 'calidad', 'reactivo_inicial' => 'inicial'];
    public bool $failAudit = false;
    public bool $failUnique = false;
    public function __construct(public CatalogoPDO $pdo) {}
    public function getConexion(): PDO { return $this->pdo; }
    public function audit(string $section, int $id, AuditAction $action, string $comment, int $userId): bool
    {
        if ($this->failAudit) { return false; }
        $this->pdo->audit[] = [$section, $id, $action, $comment, $userId];
        return true;
    }
    public function types(): array
    {
        return array_values(array_map(fn(array $t): array => $t + [
            'campos_activos' => count($this->children('campo', $t['idtipo_servicio'], true)),
            'reactivos_activos' => count($this->children('reactivo', $t['idtipo_servicio'], true)),
            'reactivos_obligatorios' => count(array_filter($this->children('reactivo', $t['idtipo_servicio'], true),
                fn(array $r): bool => $r['obligatorio'] === 1)),
            'reactivos_inicial_activos' => count($this->children('reactivo_inicial', $t['idtipo_servicio'], true)),
            'reactivos_inicial_obligatorios' => count(array_filter($this->children('reactivo_inicial', $t['idtipo_servicio'], true),
                fn(array $r): bool => $r['obligatorio'] === 1)),
        ], $this->pdo->rows['tipo'] ?? []));
    }
    private function table(string $section): string { return isset(self::CHECKLIST[$section]) ? 'reactivo' : $section; }
    private function rowsOf(string $section): array
    {
        return array_filter($this->pdo->rows[$this->table($section)] ?? [],
            fn(array $r): bool => !isset(self::CHECKLIST[$section]) || $r['checklist'] === self::CHECKLIST[$section]);
    }
    public function find(string $section, int $id): array|false { return $this->rowsOf($section)[$id] ?? false; }
    public function checklistOf(int $id): ?string
    {
        $row = $this->pdo->rows['reactivo'][$id] ?? null;
        return $row === null || $row['estado'] === 0 ? null : $row['checklist'];
    }
    public function lockType(int $id): array|false
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('Bloqueo fuera de transacción.'); }
        return $this->find('tipo', $id);
    }
    public function typeByClaveForShare(string $clave): array|false
    { return current(array_filter($this->pdo->rows['tipo'] ?? [], fn(array $r): bool => $r['clave'] === $clave)); }
    public function children(string $section, int $parentId, bool $onlyActive = false, bool $share = false): array
    {
        $rows = array_values(array_filter($this->rowsOf($section), fn(array $r): bool =>
            $r[self::PARENT[$section]] === $parentId && (!$onlyActive || $r['estado'] === 2)));
        usort($rows, fn(array $a, array $b): int => [$a['orden'], $a[self::PK[$section]]] <=> [$b['orden'], $b[self::PK[$section]]]);
        return $rows;
    }
    private function siblings(string $section, ?int $parentId): array
    { return $parentId === null ? $this->rowsOf($section) : $this->children($section, $parentId); }
    public function findByLabel(string $section, ?int $parentId, string $label, int $exceptId = 0): array|false
    {
        $fold = fn(string $v): string => strtr(mb_strtolower($v), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        return current(array_filter($this->siblings($section, $parentId), fn(array $r): bool =>
            $fold($r[self::LABEL[$section]]) === $fold($label) && $r[self::PK[$section]] !== $exceptId));
    }
    public function claveExists(string $section, ?int $parentId, string $clave): bool
    { return in_array($clave, array_column($this->siblings($section, $parentId), 'clave'), true); }
    public function nextOrder(string $section, ?int $parentId): int
    { return max([0, ...array_column($this->siblings($section, $parentId), 'orden')]) + 1; }
    public function createRow(string $section, array $data, int $userId): int
    {
        if ($this->failUnique) {
            $e = new PDOException('Duplicado simulado.');
            $e->errorInfo = ['23000', 1062, 'Duplicate entry'];
            throw $e;
        }
        $table = $this->table($section);
        $id = count($this->pdo->rows[$table] ?? []) + 1;
        $fixed = isset(self::CHECKLIST[$section]) ? ['checklist' => self::CHECKLIST[$section]] : [];
        $this->pdo->rows[$table][$id] = [self::PK[$section] => $id, 'estado' => 2] + $fixed + $data;
        return $id;
    }
    public function updateRow(string $section, int $id, array $data, int $userId): bool
    {
        unset($data['clave'], $data['tipo_dato'], $data['checklist']);
        $table = $this->table($section);
        $this->pdo->rows[$table][$id] = array_replace($this->pdo->rows[$table][$id], $data);
        return true;
    }
    public function setActive(string $section, int $id, bool $active, int $userId): bool
    { $this->pdo->rows[$this->table($section)][$id]['estado'] = $active ? 2 : 1; return true; }
}

$checks = 0;
function verify(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
}

/** Errores del Request, o [] si es válido. Deja el payload limpio en $clean. */
function requestErrors(callable $make, array $input, ?array &$clean = null): array
{
    $_POST = $input;
    $request = $make();
    try {
        $request->validate();
        $clean = $request->all();
        return [];
    } catch (InvalidArgumentException $e) {
        return json_decode($e->getMessage(), true)['errors'];
    }
}

try {
    $pdo = new CatalogoPDO();
    $model = new CatalogoModelFake($pdo);
    $service = new Srv_catalogosService($model, new Srv_permisosService());
    $admin = ['id' => 7, 'rolid' => 1];
    $operator = ['id' => 8, 'rolid' => 2];
    $reader = ['id' => 9, 'rolid' => 3];

    // Ejecuta, exige el código y, si es error, comprueba que no cambió nada.
    $expect = function (int $code, callable $call, string $case) use ($pdo): ServiceResponse {
        $before = [$pdo->rows, $pdo->audit];
        $response = $call();
        verify($response->code === $code, "{$case}: se esperaba {$code} y llegó {$response->code} ({$response->message}).");
        verify(!$pdo->inTransaction(), "{$case}: dejó la transacción abierta.");
        if ($code >= 400) {
            verify([$pdo->rows, $pdo->audit] === $before, "{$case}: cambió datos pese al error.");
        }
        return $response;
    };
    $config = static function (string $clave) use ($service): array|string {
        try {
            return $service->configFor($clave);
        } catch (InvalidArgumentException $e) {
            return json_decode($e->getMessage(), true)['tipo_servicio'];
        }
    };

    // CAT-01 y CAT-02: alta de un tipo nuevo; no se ofrece hasta tener reactivos obligatorios.
    $type = $expect(201, fn() => $service->storeType(['nombre' => 'Herrería'], $admin), 'CAT-01 tipo')->data;
    $tid = $type['idtipo_servicio'];
    verify($type['clave'] === 'herreria' && $type['activo'] && !$type['disponible'], 'CAT-02: tipo incompleto disponible.');
    verify($config('herreria') === 'Falta configurar el Checklist de inspección inicial y el Checklist de inspección final de este tipo de servicio.',
        'CAT-02: se pudo abrir una OT sin checklists.');
    verify($type['checklists_faltantes'] === ['inicial', 'calidad'], 'CAT-02: faltantes de un tipo nuevo.');
    $item = ['descripcion' => 'Soldadura uniforme', 'obligatorio' => true];
    $expect(201, fn() => $service->storeChecklistItem($tid, ['obligatorio' => false, 'descripcion' => 'Opcional'], $admin), 'CAT-02');
    verify(is_string($config('herreria')), 'CAT-02: basta un reactivo opcional.');
    $type = $expect(201, fn() => $service->storeChecklistItem($tid, $item, $admin), 'CAT-01 reactivo')->data;
    verify(!$type['disponible'] && $type['checklists_faltantes'] === ['inicial'] && $type['checklist_inicial'] === []
        && $type['checklist'][1]['clave'] === 'soldadura_uniforme', 'CHK: disponible sin inspección inicial.');
    verify(!array_key_exists('requiere_foto', $type['checklist'][1]), 'CHK: el detalle aún devuelve requiere_foto.');
    verify($config('herreria') === 'Falta configurar el Checklist de inspección inicial de este tipo de servicio.',
        'CHK: se pudo abrir una OT sin inspección inicial.');
    $list = $service->index($admin)->data;
    verify(!$list[0]['disponible'] && $list[0]['checklists_faltantes'] === ['inicial'] && $list[0]['reactivos_inicial_activos'] === 0
        && !$service->typeOptions()[0]['disponible'], 'CHK: el listado ofrece un tipo sin inspección inicial.');
    // La misma descripción (y clave) puede estar en los dos checklists del tipo.
    $type = $expect(201, fn() => $service->storeChecklistItem($tid, ['checklist' => 'inicial'] + $item, $admin), 'CHK inicial')->data;
    verify($type['disponible'] && $type['checklists_faltantes'] === [] && count($type['checklist']) === 2
        && $type['checklist_inicial'][0]['clave'] === 'soldadura_uniforme' && $pdo->rows['reactivo'][3]['checklist'] === 'inicial',
        'CAT-01: no quedó disponible con los dos checklists.');
    $field = ['etiqueta' => 'Tipo de unión', 'tipo_dato' => 'lista', 'obligatorio' => true,
        'opciones' => [['etiqueta' => 'Soldada'], ['etiqueta' => 'Atornillada']]];
    $type = $expect(201, fn() => $service->storeField($tid, $field, $admin), 'CAT-01 campo')->data;
    $fid = $type['campos'][0]['idcampo'];
    verify($type['campos'][0]['clave'] === 'tipo_de_union' && count($type['campos'][0]['opciones']) === 2, 'CAT-01: campo incorrecto.');
    $list = $service->index($admin)->data;
    verify($list[0]['disponible'] && $list[0]['campos_activos'] === 1 && $list[0]['reactivos_activos'] === 2
        && $list[0]['reactivos_inicial_activos'] === 1 && $list[0]['checklists_faltantes'] === [], 'CAT-01: listado incorrecto.');
    verify(str_contains($pdo->audit[3][3], 'reactivo de inspección inicial'), 'CHK: auditoría sin el checklist.');
    verify(count($pdo->audit) === 7 && $pdo->audit[0][2] === AuditAction::CREATED && $pdo->audit[0][4] === 7, 'Cada alta debe auditarse.');

    // CAT-03: permisos separados de operar OT.
    foreach ([
        fn() => $service->index($operator), fn() => $service->show($tid, $operator),
        fn() => $service->storeType(['nombre' => 'X'], $operator), fn() => $service->storeType(['nombre' => 'X'], $reader),
        fn() => $service->updateType($tid, ['nombre' => 'X'], $reader), fn() => $service->typeStatus($tid, false, $reader),
        fn() => $service->storeField($tid, $field, $reader), fn() => $service->updateField($fid, $field, $reader),
        fn() => $service->fieldStatus($fid, false, $reader), fn() => $service->storeChecklistItem($tid, $item, $reader),
        fn() => $service->updateChecklistItem(2, $item, $reader), fn() => $service->checklistStatus(2, false, $reader),
    ] as $n => $call) {
        $expect(403, $call, "CAT-03.{$n}");
    }
    $expect(200, fn() => $service->show($tid, $reader), 'CAT-03 lectura');
    $policy = new Srv_permisosService();
    verify($policy->can($operator, 'w') && !$policy->can($operator, 'r', SRV_CATALOGOS)
        && !$policy->can($admin, 'r') && $policy->can($admin, 'd', SRV_CATALOGOS), 'CAT-03: módulos mezclados.');

    // CAT-04
    foreach ([
        fn() => $service->show(99, $admin), fn() => $service->updateType(99, ['nombre' => 'X'], $admin),
        fn() => $service->typeStatus(99, false, $admin), fn() => $service->storeField(99, $field, $admin),
        fn() => $service->updateField(99, $field, $admin), fn() => $service->fieldStatus(99, false, $admin),
        fn() => $service->storeChecklistItem(99, $item, $admin), fn() => $service->updateChecklistItem(99, $item, $admin),
        fn() => $service->checklistStatus(99, false, $admin),
    ] as $n => $call) {
        $expect(404, $call, "CAT-04.{$n}");
    }

    // CAT-05: duplicados (sin distinguir acentos ni mayúsculas), inactivos y último obligatorio.
    $r = $expect(409, fn() => $service->storeType(['nombre' => 'HERRERIA'], $admin), 'CAT-05 tipo activo');
    verify(!str_contains($r->message, 'inactivo'), 'CAT-05: mensaje de inactivo en un registro activo.');
    $expect(409, fn() => $service->storeField($tid, $field, $admin), 'CAT-05 campo');
    $expect(409, fn() => $service->updateChecklistItem(1, $item, $admin), 'CAT-05 reactivo al editar');
    $expect(200, fn() => $service->updateChecklistItem(2, $item, $admin), 'CAT-05 conservar su propia etiqueta');
    $expect(409, fn() => $service->checklistStatus(2, false, $admin), 'CAT-05 inactivar último obligatorio');
    $expect(409, fn() => $service->updateChecklistItem(2, ['obligatorio' => false] + $item, $admin), 'CAT-05 quitar último obligatorio');
    // Cada checklist conserva su propio reactivo obligatorio.
    $r = $expect(409, fn() => $service->checklistStatus(3, false, $admin), 'CHK inactivar último obligatorio inicial');
    verify(str_contains($r->message, 'inspección inicial'), 'CHK: el mensaje no nombra el checklist.');
    $expect(409, fn() => $service->updateChecklistItem(3, ['obligatorio' => false] + $item, $admin), 'CHK quitar obligatorio inicial');
    $expect(409, fn() => $service->storeChecklistItem($tid, ['checklist' => 'inicial', 'descripcion' => 'SOLDADURA UNIFORME'] + $item, $admin), 'CHK duplicado inicial');
    $expect(201, fn() => $service->storeChecklistItem($tid, ['checklist' => 'inicial', 'descripcion' => 'Opcional', 'obligatorio' => false], $admin), 'CHK opcional inicial');
    $expect(200, fn() => $service->checklistStatus(4, false, $admin), 'CHK inactivar opcional inicial');
    $data = $expect(200, fn() => $service->updateChecklistItem(3, ['descripcion' => 'Soldadura pareja'] + $item, $admin), 'CHK editar inicial')->data;
    verify($data['checklist_inicial'][0]['descripcion'] === 'Soldadura pareja' && $data['checklist'][1]['descripcion'] === 'Soldadura uniforme',
        'CHK: la edición tocó el otro checklist.');
    $expect(409, fn() => $service->typeStatus($tid, true, $admin), 'CAT-05 ya activo');
    $expect(200, fn() => $service->fieldStatus($fid, false, $admin), 'Inactivar campo');
    $expect(409, fn() => $service->fieldStatus($fid, false, $admin), 'CAT-05 ya inactivo');
    $expect(409, fn() => $service->updateField($fid, $field, $admin), 'CAT-05 editar inactivo');
    $r = $expect(409, fn() => $service->storeField($tid, ['etiqueta' => 'tipo de union'] + $field, $admin), 'CAT-05 choque con inactivo');
    verify(str_contains($r->message, 'inactivo') && str_contains($r->message, 'reactivar'), 'CAT-05: no ofrece reactivar.');
    $expect(200, fn() => $service->fieldStatus($fid, true, $admin), 'Reactivar campo');
    verify(end($pdo->audit)[2] === AuditAction::REACTIVATED, 'La reactivación debe auditarse.');
    $expect(200, fn() => $service->checklistStatus(1, false, $admin), 'Inactivar opcional');
    $r = $expect(409, fn() => $service->storeChecklistItem($tid, ['descripcion' => 'OPCIONAL'] + $item, $admin), 'CAT-05 reactivo inactivo');
    verify(str_contains($r->message, 'reactivar'), 'CAT-05: reactivo no ofrece reactivar.');
    $model->failUnique = true;
    $expect(409, fn() => $service->storeType(['nombre' => 'Simultáneo'], $admin), 'CAT-05 alta simultánea');
    $model->failUnique = false;

    // CAT-06: reglas del servicio sobre opciones.
    foreach ([
        'sin opciones' => ['opciones' => null], 'vacía' => ['opciones' => []],
        'repetida' => ['opciones' => [['etiqueta' => 'Única'], ['etiqueta' => 'unica']]],
        'ajena' => ['opciones' => [['idopcion' => 99, 'etiqueta' => 'Otra']]],
        'id repetido' => ['opciones' => [['idopcion' => 1, 'etiqueta' => 'A'], ['idopcion' => 1, 'etiqueta' => 'B']]],
    ] as $name => $change) {
        $expect(422, fn() => $service->updateField($fid, $change + $field, $admin), "CAT-06 {$name}");
    }
    $text = ['etiqueta' => 'Material', 'tipo_dato' => 'texto', 'obligatorio' => false];
    $expect(422, fn() => $service->storeField($tid, $text + ['opciones' => [['etiqueta' => 'A']]], $admin), 'CAT-06 opciones en texto');
    $expect(422, fn() => $service->storeType(['nombre' => '¿?'], $admin), 'CAT-06 nombre sin letras');

    // Opciones: la lista recibida es el estado final.
    $options = $pdo->rows['opcion'];
    $data = $expect(200, fn() => $service->updateField($fid, ['opciones' => [
        ['idopcion' => 2, 'etiqueta' => 'Atornillada'], ['etiqueta' => 'Remachada']]] + $field, $admin), 'Opciones')->data;
    $byId = array_column($data['campos'][0]['opciones'], null, 'idopcion');
    verify(!$byId[1]['activo'] && $byId[2]['activo'] && $byId[3]['activo'] && count($options) === 2, 'Opciones mal sincronizadas.');
    $r = $expect(409, fn() => $service->updateField($fid, ['opciones' => [
        ['idopcion' => 2, 'etiqueta' => 'Atornillada'], ['etiqueta' => 'SOLDADA']]] + $field, $admin), 'Opción inactiva');
    verify(str_contains($r->message, 'reactivar'), 'La opción inactiva no ofrece reactivar.');
    $expect(200, fn() => $service->updateField($fid, ['opciones' => [
        ['idopcion' => 1, 'etiqueta' => 'Soldada'], ['idopcion' => 2, 'etiqueta' => 'Atornillada']]] + $field, $admin), 'Reactivar opción');

    // Auditoría de opciones: una fila por alta, renombre, inactivación y reactivación.
    $optionAudit = function (array $options) use ($service, $pdo, $fid, $field, $admin, $expect): array {
        $from = count($pdo->audit);
        $expect(200, fn() => $service->updateField($fid, ['opciones' => $options] + $field, $admin), 'Auditoría de opciones');
        return array_map(fn(array $a): array => [$a[1], $a[2], $a[3]],
            array_values(array_filter(array_slice($pdo->audit, $from), fn(array $a): bool => $a[0] === 'opcion')));
    };
    $s1 = ['idopcion' => 1, 'etiqueta' => 'Soldada'];
    $s2 = ['idopcion' => 2, 'etiqueta' => 'Atornillada'];
    verify($optionAudit([$s1, $s2]) === [], 'Sin cambios en opciones no debe haber filas de opción.');
    verify($optionAudit([$s1, ['idopcion' => 2, 'etiqueta' => 'Con tornillo']])
        === [[2, AuditAction::UPDATED, "Renombre de opción «Atornillada» a «Con tornillo» (campo {$fid})."]], 'Renombre sin auditar.');
    verify($optionAudit([$s1]) === [[2, AuditAction::UPDATED, "Inactivación de opción «Con tornillo» (campo {$fid})."]], 'Inactivación sin auditar.');
    verify(array_column($optionAudit([$s1, $s2]), 1) === [AuditAction::UPDATED, AuditAction::REACTIVATED], 'Reactivación sin auditar.');
    $new = $optionAudit([$s1, $s2, ['etiqueta' => 'Pegada']]);
    verify($new === [[4, AuditAction::CREATED, "Alta de opción «Pegada» (campo {$fid})."]], 'Alta sin auditar.');
    verify(count($optionAudit([$s1, $s2])) === 1, 'Inactivación final sin auditar.');

    // Formato del 422: mismo cuerpo si lo detecta el Request o el servicio, pasando por el controlador real.
    $http = function (string $method, array $post, int ...$ids) use ($service, $admin): array {
        $_POST = $post;
        $controller = new CatalogosControllerFixture();
        $controller->request = ['auth_user' => $admin];
        (new ReflectionProperty(Controllers\Api\V1\Srv_catalogosController::class, 'catalogosService'))->setValue($controller, $service);
        ob_start();
        try {
            $controller->$method(...$ids);
        } catch (SalidaHttp $e) {
            return json_decode($e->getMessage(), true);
        } finally {
            ob_end_clean();
        }
        throw new RuntimeException('El controlador no respondió.');
    };
    $lista = ['etiqueta' => 'Acabado', 'tipo_dato' => 'lista', 'obligatorio' => true];
    $before = [$pdo->rows, $pdo->audit];
    $fromService = $http('storeField', $lista, $tid);
    $fromRequest = $http('storeField', ['etiqueta' => ' '] + $lista, $tid);
    verify($fromService === ['code' => 422, 'message' => 'Errores de validación',
        'errors' => ['opciones' => 'Se requiere al menos una opción.']], 'Formato 422 del servicio: ' . json_encode($fromService));
    verify($fromRequest === ['code' => 422, 'message' => 'Errores de validación',
        'errors' => ['etiqueta' => 'Se requiere texto no vacío.']], 'Formato 422 del Request: ' . json_encode($fromRequest));
    $nested = $http('updateField', ['etiqueta' => 'Tipo de unión', 'obligatorio' => true,
        'opciones' => [['etiqueta' => 'A'], ['etiqueta' => 'a']]], $fid);
    verify($nested['errors'] === ['opciones.1.etiqueta' => 'La opción está repetida.'], 'Formato 422 con ruta anidada.');
    verify([$pdo->rows, $pdo->audit] === $before, 'Un 422 por controlador cambió datos.');
    verify($http('show', [], 99)['code'] === 404 && $http('fieldStatus', ['activo' => true], $fid)['code'] === 409
        && $http('show', [], $tid)['data']['clave'] === 'herreria', 'El controlador altera los demás códigos.');
    echo '422 servicio: ' . json_encode($fromService, JSON_UNESCAPED_UNICODE) . "\n";
    echo '422 Request:  ' . json_encode($fromRequest, JSON_UNESCAPED_UNICODE) . "\n";

    // CAT-07 y CAT-08: la configuración entregada es una copia; lo inactivo deja de ofrecerse.
    $frozen = $config('herreria');
    verify(array_column($frozen['campos'][0]['opciones'], 'etiqueta') === ['Soldada', 'Atornillada']
        && $frozen['version'] === 2
        && $frozen['checklist'] === [['clave' => 'soldadura_uniforme', 'descripcion' => 'Soldadura uniforme', 'obligatorio' => true]]
        && $frozen['checklist_inicial'] === [['clave' => 'soldadura_uniforme', 'descripcion' => 'Soldadura pareja', 'obligatorio' => true]],
        'CAT-07: configuración incorrecta.');
    $copy = json_encode($frozen);
    $data = $expect(200, fn() => $service->updateField($fid, ['etiqueta' => 'Unión', 'opciones' => [
        ['idopcion' => 1, 'etiqueta' => 'Soldada'], ['idopcion' => 2, 'etiqueta' => 'Atornillada']]] + $field, $admin), 'CAT-08 renombrar')->data;
    verify($data['campos'][0]['etiqueta'] === 'Unión' && $data['campos'][0]['clave'] === 'tipo_de_union', 'CAT-08: renombrado incorrecto.');
    $expect(200, fn() => $service->fieldStatus($fid, false, $admin), 'CAT-07 inactivar');
    verify($config('herreria')['campos'] === [] && json_encode($frozen) === $copy, 'CAT-07: el campo inactivo se sigue ofreciendo.');
    $expect(200, fn() => $service->typeStatus($tid, false, $admin), 'CAT-07 inactivar tipo');
    verify(is_string($config('herreria')) && is_string($config('inexistente')), 'CAT-07: tipo inactivo disponible.');
    $expect(409, fn() => $service->storeField($tid, $text, $admin), 'Tipo inactivo no editable');
    $r = $expect(409, fn() => $service->storeType(['nombre' => 'Herreria'], $admin), 'CAT-05 tipo inactivo');
    verify(str_contains($r->message, 'reactivar'), 'CAT-05: tipo inactivo no ofrece reactivar.');
    $expect(200, fn() => $service->typeStatus($tid, true, $admin), 'Reactivar tipo');

    // La clave no cambia al renombrar y siempre cabe en su columna.
    $data = $expect(200, fn() => $service->updateType($tid, ['nombre' => 'Herrería y soldadura'], $admin), 'Renombrar tipo')->data;
    verify($data['clave'] === 'herreria' && $data['nombre'] === 'Herrería y soldadura', 'La clave debe ser inmutable.');
    $data = $expect(201, fn() => $service->storeType(['nombre' => 'Herrería'], $admin), 'Reutilizar nombre')->data;
    verify($data['clave'] === 'herreria_2', 'La clave debe ser única.');
    $data = $expect(201, fn() => $service->storeType(['nombre' => '3M ' . str_repeat('largo ', 10)], $admin), 'Clave larga')->data;
    verify(strlen($data['clave']) <= 20 && str_starts_with($data['clave'], 'c_3m_'), 'Clave fuera de límite.');

    // Máximo de 15 reactivos activos por checklist; cuenta cada checklist por separado.
    for ($i = 2; $i <= 15; $i++) {
        $expect(201, fn() => $service->storeChecklistItem($tid, ['descripcion' => "Final {$i}"] + $item, $admin), "Reactivo final {$i}");
    }
    $r = $expect(409, fn() => $service->storeChecklistItem($tid, ['descripcion' => 'Final 16'] + $item, $admin), 'Máximo de reactivos');
    verify(str_contains($r->message, '15') && str_contains($r->message, 'inspección final'), 'Mensaje del máximo de reactivos.');
    $expect(409, fn() => $service->checklistStatus(1, true, $admin), 'Reactivar por encima del máximo');
    $expect(201, fn() => $service->storeChecklistItem($tid, ['checklist' => 'inicial', 'descripcion' => 'Final 16'] + $item, $admin), 'El máximo es por checklist');
    $expect(200, fn() => $service->updateChecklistItem(2, $item, $admin), 'Editar con el checklist lleno');
    $last = max(array_keys($pdo->rows['reactivo'])) - 1;
    $expect(200, fn() => $service->checklistStatus($last, false, $admin), 'Inactivar uno de los quince');
    $expect(200, fn() => $service->checklistStatus(1, true, $admin), 'Reactivar bajo el máximo');

    // Atomicidad: si la auditoría falla no queda nada.
    $model->failAudit = true;
    $expect(500, fn() => $service->storeType(['nombre' => 'Sin auditoría'], $admin), 'Auditoría fallida');
    $expect(500, fn() => $service->typeStatus($tid, false, $admin), 'Auditoría fallida en estado');
    $model->failAudit = false;

    // CAT-06: Requests.
    $tipo = fn() => new Requests\Srv_catalogos\TipoRequest();
    $alta = fn() => new Requests\Srv_catalogos\CampoRequest(true);
    $edicion = fn() => new Requests\Srv_catalogos\CampoRequest(false);
    $reactivo = fn() => new Requests\Srv_catalogos\ReactivoRequest(true);
    $reactivoEdicion = fn() => new Requests\Srv_catalogos\ReactivoRequest(false);
    $estado = fn() => new Requests\Srv_catalogos\EstadoRequest();
    verify(requestErrors($tipo, ['nombre' => '  Hojalatería   fina ', 'extra' => 1], $clean) === []
        && $clean === ['nombre' => 'Hojalatería fina'], 'TipoRequest no limpia el payload.');
    foreach ([
        [$tipo, ['nombre' => '  '], 'nombre'], [$tipo, ['nombre' => ['x']], 'nombre'],
        [$tipo, ['nombre' => str_repeat('a', 101)], 'nombre'], [$tipo, ['nombre' => 'A', 'clave' => 'x'], 'clave'],
        [$tipo, ['nombre' => 'A', 'orden' => -1], 'orden'], [$tipo, ['nombre' => 'A', 'descripcion' => str_repeat('a', 256)], 'descripcion'],
        [$alta, ['etiqueta' => 'A', 'obligatorio' => true, 'tipo_dato' => 'fecha'], 'tipo_dato'],
        [$alta, ['etiqueta' => 'A', 'tipo_dato' => 'texto'], 'obligatorio'],
        [$alta, ['etiqueta' => 'A', 'tipo_dato' => 'texto', 'obligatorio' => 'si'], 'obligatorio'],
        [$alta, ['etiqueta' => 'A', 'tipo_dato' => 'lista', 'obligatorio' => true, 'opciones' => [['etiqueta' => '']]], 'opciones.0.etiqueta'],
        [$alta, ['etiqueta' => 'A', 'tipo_dato' => 'lista', 'obligatorio' => true, 'opciones' => 'x'], 'opciones'],
        [$edicion, ['etiqueta' => 'A', 'obligatorio' => true, 'tipo_dato' => 'texto'], 'tipo_dato'],
        [$edicion, ['etiqueta' => 'A', 'obligatorio' => true, 'clave' => 'x'], 'clave'],
        [$reactivo, ['descripcion' => 'A'], 'obligatorio'],
        [$reactivo, ['descripcion' => 'A', 'obligatorio' => true, 'checklist' => 'final'], 'checklist'],
        [$reactivo, ['descripcion' => 'A', 'obligatorio' => true, 'checklist' => ['inicial']], 'checklist'],
        [$reactivoEdicion, ['descripcion' => 'A', 'obligatorio' => true, 'checklist' => 'inicial'], 'checklist'],
        [$estado, [], 'activo'], [$estado, ['activo' => 'no'], 'activo'],
    ] as $n => [$make, $input, $key]) {
        verify(isset(requestErrors($make, $input)[$key]), "CAT-06 Request {$n}: falta el error de {$key}.");
    }
    verify(requestErrors($alta, ['etiqueta' => 'A', 'tipo_dato' => 'lista', 'obligatorio' => '0',
        'opciones' => [['etiqueta' => ' Uno ']]], $clean) === [] && $clean['obligatorio'] === false
        && $clean['opciones'][0]['etiqueta'] === 'Uno', 'CampoRequest no limpia el payload.');
    verify(requestErrors($reactivo, ['descripcion' => ' A ', 'obligatorio' => 1, 'requiere_foto' => true], $clean) === []
        && $clean === ['descripcion' => 'A', 'obligatorio' => true, 'checklist' => 'calidad'], 'ReactivoRequest: requiere_foto o checklist por omisión.');
    verify(requestErrors($reactivo, ['descripcion' => 'A', 'obligatorio' => false, 'checklist' => 'inicial'], $clean) === []
        && $clean['checklist'] === 'inicial', 'ReactivoRequest: checklist inicial.');
    verify(requestErrors($reactivoEdicion, ['descripcion' => 'A', 'obligatorio' => true, 'requiere_foto' => 'x'], $clean) === []
        && !isset($clean['requiere_foto']) && !isset($clean['checklist']), 'ReactivoRequest de edición.');

    // Modelo real: marcadores completos, bloqueos y columnas inmutables. No ejecuta SQL.
    $real = new Srv_catalogoModel();
    $typesAt = count(Mysql::$queries);
    $real->types();
    $real->lockType(1);
    $real->typeByClaveForShare('pintura');
    foreach (['tipo', 'campo', 'opcion', 'reactivo', 'reactivo_inicial'] as $section) {
        $from = count(Mysql::$queries);
        $real->find($section, 1);
        $real->findByLabel($section, $section === 'tipo' ? null : 1, 'x', 2);
        $real->nextOrder($section, $section === 'tipo' ? null : 1);
        $real->setActive($section, 1, false, 7);
        $real->createRow($section, ['clave' => 'x', 'orden' => 1, 'ajena' => 1], 7);
        $real->updateRow($section, 1, ['clave' => 'x', 'tipo_dato' => 'texto', 'idtipo_servicio' => 5, 'idcampo' => 5, 'orden' => 1], 7);
        $sql = end(Mysql::$queries);
        verify(!preg_match('/SET.*(clave|tipo_dato|idtipo_servicio|idcampo) = \?.*WHERE/', $sql), "Columna inmutable en {$section}.");
        if ($section !== 'tipo') { $real->children($section, 1, true, true); }
        if ($section !== 'opcion') { $real->claveExists($section, $section === 'tipo' ? null : 1, 'x'); }
        verify($real->audit($section, 1, AuditAction::UPDATED, 'Prueba', 7), 'Auditoría del modelo.');
        if (str_starts_with($section, 'reactivo')) {
            // Toda consulta del reactivo filtra por su checklist; ninguna escribe requiere_foto.
            $value = $section === 'reactivo' ? 'calidad' : 'inicial';
            foreach (array_slice(Mysql::$queries, $from, null, true) as $n => $sql) {
                verify(str_contains($sql, 'checklist') && in_array($value, Mysql::$params[$n], true) && !str_contains($sql, 'requiere_foto'),
                    "El {$section} no filtra por checklist: {$sql}");
            }
        }
    }
    $real->checklistOf(1);
    verify(str_contains(end(Mysql::$queries), 'SELECT checklist FROM srv_cat_checklist'), 'checklistOf sin consulta.');
    $types = Mysql::$queries[$typesAt];
    verify(substr_count($types, "r.checklist = 'calidad'") === 2 && substr_count($types, "r.checklist = 'inicial'") === 2, 'types() no separa los checklists.');
    verify(!str_contains(implode(' ', Mysql::$queries), 'ajena'), 'El modelo aceptó una columna desconocida.');
    verify(count(preg_grep('/FOR UPDATE$/', Mysql::$queries)) === 1 && count(preg_grep('/LOCK IN SHARE MODE$/', Mysql::$queries)) === 5, 'Faltan bloqueos.');
    verify(array_column(LogAuditModel::$rows, 'table_name') === ['srv_cat_tipos_servicio', 'srv_cat_campos',
        'srv_cat_campo_opciones', 'srv_cat_checklist', 'srv_cat_checklist'], 'La auditoría no apunta a la tabla afectada.');

    echo "OK: catálogos de servicio, {$checks} comprobaciones; sin BD.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . ' (' . basename($exception->getFile()) . ':' . $exception->getLine() . ")\n");
    exit(1);
}
