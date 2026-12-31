<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: servicios y requests reales con modelos en memoria; nunca carga bootstrap, Config, Helpers ni BD.
$project = dirname(__DIR__, 2);
foreach (['LogLevel', 'AuditAction', 'Srv_estatusEnum', 'Srv_accionEnum'] as $enum) {
    require_once $project . '/Enums/' . $enum . '.php';
}
foreach (['ServiceResponse', 'ApiResponser', 'Requests', 'Auditable'] as $core) {
    require_once $project . '/Libraries/Core/' . $core . '.php';
}
const SRV_ORDENES = 1;
const SRV_CATALOGOS = 2;
const SRV_AGENDA = 3;
const SRV_BANDEJA = 4;

trait Loggable
{
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void {}
}

/** Conexión con transacciones sobre arreglos. $log guarda el orden de candado y transacción. */
class AgendaPDO extends PDO
{
    public array $t = ['ordenes' => [], 'actividades' => [], 'programacion' => [], 'tramos' => [], 'correcciones' => [],
        'lugares' => [], 'audit' => []];
    public array $log = [];
    public bool $locked = false;
    public bool $lockAvailable = true;
    public bool $failAudit = false;
    public bool $failUnique = false;
    private ?array $snapshot = null;
    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->inTransaction()) { throw new RuntimeException('Transacción anidada.'); }
        $this->snapshot = $this->t;
        $this->log[] = 'begin';
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; $this->log[] = 'commit'; return true; }
    public function rollBack(): bool { $this->t = $this->snapshot; $this->snapshot = null; $this->log[] = 'rollback'; return true; }
    public function add(string $table, string $pk, array $row): int
    {
        $id = max([0, ...array_keys($this->t[$table])]) + 1;
        $this->t[$table][$id] = [$pk => $id] + $row;
        return $id;
    }
}

/** Para los modelos reales: registra el SQL y comprueba que cada marcador tenga su parámetro. */
class Mysql
{
    public static array $queries = [];
    public function __construct() {}
    private function record(string $sql, array $params): void
    {
        self::$queries[] = [$sql, $params];
        if (substr_count($sql, '?') !== count($params)) {
            throw new LogicException('Marcadores y parámetros no coinciden: ' . $sql);
        }
    }
    public function insert(string $query, array $arrValues) { $this->record($query, $arrValues); return '1'; }
    public function select(string $query, array $arrValues = []) { $this->record($query, $arrValues); return ['obtenido' => 1, 'rechazos' => 2]; }
    public function select_all(string $query, array $arrValues = []) { $this->record($query, $arrValues); return []; }
    public function update(string $query, array $arrValues) { $this->record($query, $arrValues); return true; }
    public function updateAffected(string $query, array $arrValues): int { $this->record($query, $arrValues); return 1; }
}
class LogAuditModel { public function register(array $data): bool { return true; } }

/** Rol 1 todo con alcance de planta; 2 solo ver; 3 nada; 4 todo con alcance total; 5 programa, pero no reprograma ni quita;
 *  6 solo SRV_AGENDA; 'r', 'w', 'u' o 'd' = solo ese permiso de SRV_CATALOGOS. */
class Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool
    {
        return match ($user['rolid']) {
            1, 4 => in_array($modulo, [SRV_AGENDA, SRV_CATALOGOS], true),
            2 => $permiso === 'r',
            5 => in_array($permiso, ['r', 'w'], true),
            6 => $modulo === SRV_AGENDA,
            'r', 'w', 'u', 'd' => $modulo === SRV_CATALOGOS && $permiso === $user['rolid'],
            default => false,
        };
    }
    public function canView(array $user, array $orden): bool { return $user['rolid'] === 4 || $user['plantaid'] === $orden['plantaid']; }
    public function scopeFilters(array $user): array { return $user['rolid'] === 4 ? [] : ['plantaid' => $user['plantaid']]; }
}

foreach (['Srv_agendaModel', 'Srv_lugarModel', 'Srv_tramoModel', 'Srv_ordenModel', 'Srv_alcanceModel'] as $model) {
    require_once $project . '/Models/' . $model . '.php';
}
foreach (['Srv_tarifasService', 'Srv_relojService', 'Srv_tallerService', 'Srv_agendaService', 'Srv_lugaresService', 'Srv_tiemposService', 'Srv_tramosService', 'Srv_costosService'] as $service) {
    require_once $project . '/Services/' . $service . '.php';
}
require_once $project . '/Requests/Srv_ordenes/BaseOrdenRequest.php';
require_once $project . '/Requests/Srv_catalogos/BaseCatalogoRequest.php';
require_once $project . '/Requests/Srv_catalogos/EstadoRequest.php';
foreach (['BaseAgendaRequest', 'PeriodoRequest', 'PlantaRequest', 'ProgramacionRequest', 'MotivoRequest', 'CorreccionRequest', 'LugarRequest'] as $request) {
    require_once $project . '/Requests/Srv_agenda/' . $request . '.php';
}
require_once $project . '/Controllers/Api/V1/Srv_agendaController.php';

class RelojFijo extends Srv_relojService
{
    public string $hora = '2026-12-17 10:00:00';
    public function now(): string { return $this->hora; }
}

trait EnMemoria
{
    public function __construct(private AgendaPDO $pdo) {}
    public function getConexion(): PDO { return $this->pdo; }
    public function logAudit(int $resourceId, AuditAction $action, ?string $comment = '', ?int $userId = null): bool
    {
        if ($this->pdo->failAudit) { return false; }
        $this->pdo->t['audit'][] = [$this->getTableName(), $resourceId, $action, $comment, $userId];
        return true;
    }
    private function requireTransaction(): void
    { if (!$this->pdo->inTransaction()) { throw new LogicException('Escritura o bloqueo fuera de transacción.'); } }
}
class RateFake extends Srv_tarifasService
{
    public string $rate21 = '10.1250';
    public function __construct(private PDO $pdo) {}
    public function lockActiveRate(int $technician): array
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('Tarifa fuera de transacción.'); }
        if ($technician === 31) { throw new Exception('El técnico no tiene salario activo configurado.', 422); }
        return ['tarifa_hora' => $technician === 21 ? $this->rate21 : '20.1250', 'idhistorial_tarifa' => $technician];
    }
}
class OrdenFake extends Srv_ordenModel
{
    use EnMemoria;
    public function get(int $id): array|false { return $this->pdo->t['ordenes'][$id] ?? false; }
    public function getForUpdate(int $id): array|false { $this->requireTransaction(); return $this->get($id); }
    public function updateTotals(int $id, float $estimated, ?float $actual, int $userId): bool
    { $this->requireTransaction(); $this->pdo->t['ordenes'][$id]['total_estimado'] = $estimated; return true; }
}
class AlcanceFake extends Srv_alcanceModel
{
    use EnMemoria;
    public function getTableName(): string { return 'srv_tra_actividades'; }
    public function getActivities(int $orderId, int $limit = 100, int $offset = 0): array
    { return array_slice(array_values(array_filter($this->pdo->t['actividades'], fn($a) => $a['idorden'] === $orderId && ($a['estado'] ?? 2) !== 0)), $offset, $limit); }
    public function getMaterials(int $orderId, int $limit = 100, int $offset = 0): array { return []; }
    public function getActivity(int $orderId, int $activityId): array|false
    { $a = $this->pdo->t['actividades'][$activityId] ?? false; return $a && $a['idorden'] === $orderId ? $a : false; }
    public function updateActivity(int $orderId, int $activityId, array $data, int $userId): bool
    { $this->requireTransaction(); $this->pdo->t['actividades'][$activityId] = $data + $this->pdo->t['actividades'][$activityId]; return true; }
}
class LugarFake extends Srv_lugarModel
{
    use EnMemoria;
    public function byPlant(int $plantId, bool $onlyActive = false): array
    { return array_values(array_filter($this->pdo->t['lugares'], fn(array $l): bool => $l['plantaid'] === $plantId && (!$onlyActive || $l['estado'] === 2))); }
    public function find(int $id): array|false { return $this->pdo->t['lugares'][$id] ?? false; }
    public function lock(int $id): array|false { $this->requireTransaction(); return $this->find($id); }
    public function findByName(int $plantId, string $name, int $exceptId = 0): array|false
    { return current(array_filter($this->byPlant($plantId), fn(array $l): bool => mb_strtolower($l['nombre']) === mb_strtolower($name) && $l['idlugar'] !== $exceptId)); }
    public function create(int $plantId, string $name, string $now, int $userId): int
    {
        $this->requireTransaction();
        if ($this->pdo->failUnique) { $e = new PDOException('Duplicado'); $e->errorInfo = ['23000', 1062, '']; throw $e; }
        return $this->pdo->add('lugares', 'idlugar', ['plantaid' => $plantId, 'nombre' => $name, 'estado' => 2, 'created_at' => $now]);
    }
    public function rename(int $id, string $name, string $now, int $userId): bool
    { $this->requireTransaction(); $this->pdo->t['lugares'][$id] = ['nombre' => $name, 'updated_at' => $now] + $this->pdo->t['lugares'][$id]; return true; }
    public function setActive(int $id, bool $active, string $now, int $userId): bool
    { $this->requireTransaction(); $this->pdo->t['lugares'][$id] = ['estado' => $active ? 2 : 1] + $this->pdo->t['lugares'][$id]; return true; }
}
class AgendaFake extends Srv_agendaModel
{
    use EnMemoria;
    public array $filters = [];
    public int $extraRows = 0;
    public function lockPlant(int $plantId, int $seconds): bool
    {
        if ($this->pdo->inTransaction()) { throw new LogicException('El candado va antes de la transacción.'); }
        $this->pdo->log[] = "lock {$plantId}";
        return $this->pdo->locked = $this->pdo->lockAvailable;
    }
    public function unlockPlant(int $plantId): void
    {
        if ($this->pdo->inTransaction()) { throw new LogicException('Candado liberado con la transacción abierta.'); }
        $this->pdo->log[] = "unlock {$plantId}";
        $this->pdo->locked = false;
    }
    public function technicians(int $plantId, int $moduleId): array
    {
        if ($moduleId !== SRV_BANDEJA) { throw new LogicException('Módulo de técnicos incorrecto.'); }
        return match ($plantId) {
            10 => [['idusuario' => '21', 'nombre' => 'Técnico A'], ['idusuario' => '22', 'nombre' => 'Técnico B']],
            20 => [['idusuario' => '31', 'nombre' => 'Técnico C']],
            default => [],
        };
    }
    private function pending(array $p): bool
    {
        $end = $this->pdo->t['actividades'][$p['idactividad']]['fecha_fin'];
        return $end === null || ($p['ciclo'] > 1 && $end < $p['created_at']);
    }
    private function joined(array $p): array
    {
        $a = $this->pdo->t['actividades'][$p['idactividad']];
        $o = $this->pdo->t['ordenes'][$p['idorden']];
        return $p + ['terminada' => $this->pending($p) ? '0' : '1', 'actividad' => $a['descripcion'], 'origen' => $a['origen'],
            'lugar' => $this->pdo->t['lugares'][$p['idlugar']]['nombre'] ?? null, 'tecnico' => 'Técnico ' . $p['tecnicoid']]
            + array_intersect_key($o, array_flip(['folio', 'vin', 'estatus', 'plantaid', 'usuarioid', 'fecha_compromiso']));
    }
    public function events(string $from, string $to, array $filters): array
    {
        $this->filters = [$from, $to, $filters];
        $rows = array_values(array_map($this->joined(...), array_filter($this->pdo->t['programacion'], fn(array $p): bool =>
            $p['estado'] === 2 && $p['inicio'] < $to && $p['fin'] > $from)));
        return $this->extraRows ? array_fill(0, $this->extraRows, $rows[0]) : $rows;
    }
    public function find(int $id): array|false { $p = $this->pdo->t['programacion'][$id] ?? false; return $p ? $this->joined($p) : false; }
    public function activeByActivity(int $activityId): array|false
    {
        foreach ($this->pdo->t['programacion'] as $p) {
            if ($p['idactividad'] === $activityId && $p['estado'] === 2) { return $this->joined($p); }
        }
        return false;
    }
    public function history(int $activityId): array
    {
        return array_reverse(array_values(array_map(fn(array $p): array => $this->joined($p) + ['creado_por' => 'X', 'baja_por' => null],
            array_filter($this->pdo->t['programacion'], fn(array $p): bool => $p['idactividad'] === $activityId))));
    }
    public function activity(int $activityId): array|false { return $this->pdo->t['actividades'][$activityId] ?? false; }
    public function cycle(int $orderId): int { return 1 + $this->pdo->t['ordenes'][$orderId]['rechazos']; }
    public function unscheduled(array $statuses, array $filters): array
    {
        $this->filters = [$statuses, $filters];
        $a = $this->pdo->t['actividades'][1];
        return [['idactividad' => '1', 'actividad' => $a['descripcion'], 'reproceso' => '0', 'ciclo' => '1', 'tecnico' => null, 'vin' => 'V',
            'estatus' => 'autorizada', 'plantaid' => '10', 'folio' => 'OT-1', 'fecha_compromiso' => null] + $a];
    }
    public function conflicts(int $technicianId, string $start, string $end, int $exceptActivityId): array
    {
        if (!$this->pdo->locked || !$this->pdo->inTransaction()) { throw new LogicException('Empalmes revisados sin candado.'); }
        return array_values(array_map($this->joined(...), array_filter($this->pdo->t['programacion'], fn(array $p): bool =>
            $p['estado'] === 2 && $p['tecnicoid'] === $technicianId && $p['idactividad'] !== $exceptActivityId
            && $p['inicio'] < $end && $p['fin'] > $start && $this->pending($p)
            && in_array($this->pdo->t['ordenes'][$p['idorden']]['estatus'], ['por_autorizar', 'autorizada', 'en_proceso', 'adicional_por_autorizar'], true))));
    }
    public function create(array $data, string $now, int $userId): int
    {
        $this->requireTransaction();
        if ($this->pdo->failUnique || $this->activeByActivity($data['idactividad'])) {
            $e = new PDOException('Duplicado'); $e->errorInfo = ['23000', 1062, '']; throw $e;
        }
        return $this->pdo->add('programacion', 'idprogramacion', $data + ['motivo_baja' => null, 'estado' => 2,
            'created_at' => $now, 'created_by' => $userId, 'updated_at' => null, 'updated_by' => null]);
    }
    public function archive(int $id, string $reason, string $now, int $userId): bool
    {
        $this->requireTransaction();
        $this->pdo->t['programacion'][$id] = ['estado' => 1, 'motivo_baja' => $reason, 'updated_at' => $now, 'updated_by' => $userId]
            + $this->pdo->t['programacion'][$id];
        return true;
    }
}
class TramoFake extends Srv_tramoModel
{
    use EnMemoria;
    public array $review = [];
    public function find(int $id): array|false
    {
        $t = $this->pdo->t['tramos'][$id] ?? false;
        if (!$t) { return false; }
        $c = null;
        foreach ($this->pdo->t['correcciones'] as $row) { if ($row['idtramo'] === $id) { $c = $row; } }
        $o = $this->pdo->t['ordenes'][$t['idorden']];
        return $t + ['inicio_vigente' => $c['inicio_nuevo'] ?? $t['inicio'], 'fin_vigente' => $c['fin_nuevo'] ?? $t['fin'],
            'es_extra_vigente' => $c['es_extra_nuevo'] ?? $t['es_extra'] ?? 0,
            'actividad' => 'Act', 'tecnico' => 'T'] + array_intersect_key($o, array_flip(['folio', 'estatus', 'plantaid', 'usuarioid']));
    }
    public function toReview(string $openSince, array $filters): array
    {
        $this->review = [$openSince, $filters];
        return array_values(array_filter(array_map($this->find(...), array_keys($this->pdo->t['tramos'])), fn(array $t): bool =>
            (!isset($filters['plantaid']) || $t['plantaid'] === $filters['plantaid'])
            && ($t['revision'] === 'por_revisar' || ($t['fin'] === null && $t['tipo'] === 'trabajo' && $t['inicio'] < $openSince)
                || ($t['tipo'] === 'trabajo' && $t['es_extra_vigente'] && ($t['estatus_extra'] ?? null) === 'pendiente'))));
    }
    public function totals(int $activityId, ?int $cycle = null): array
    {
        $rows = array_filter(array_map($this->find(...), array_keys($this->pdo->t['tramos'])), fn(array $t): bool => $t['idactividad'] === $activityId);
        $work = array_filter($rows, fn(array $t): bool => $t['tipo'] === 'trabajo' && $t['fin'] !== null);
        return ['tramos' => count($rows), 'abiertos' => count(array_filter($rows, fn(array $t): bool => $t['fin'] === null)),
            'inicio' => min(array_column($rows, 'inicio_vigente')), 'fin' => max(array_column($rows, 'fin_vigente')),
            'segundos_trabajo' => array_sum(array_map(fn(array $t): int => strtotime($t['fin_vigente']) - strtotime($t['inicio_vigente']), $work))];
    }
    public function measuredActivities(int $orderId): array
    { return array_values(array_unique(array_column(array_filter($this->pdo->t['tramos'], fn($t) => $t['idorden'] === $orderId), 'idactividad'))); }
    public function hasOpenWork(int $activityId): bool
    { return (bool)array_filter($this->pdo->t['tramos'], fn(array $t): bool => $t['idactividad'] === $activityId && $t['tipo'] === 'trabajo' && $t['fin'] === null); }
    public function overlapsWork(int $technicianId, string $start, string $end, int $exceptId): bool
    {
        return (bool)array_filter(array_map($this->find(...), array_keys($this->pdo->t['tramos'])), fn(array $t): bool =>
            $t['tipo'] === 'trabajo' && $t['tecnicoid'] === $technicianId && $t['idtramo'] !== $exceptId
            && $t['inicio_vigente'] < $end && ($t['fin'] === null || $t['fin_vigente'] > $start));
    }
    public function create(array $data, string $now, int $userId): int
    { $this->requireTransaction(); return $this->pdo->add('tramos', 'idtramo', $data + tramoBase()); }
    public function close(int $id, string $end, ?string $note, string $review, int $userId): bool
    {
        $this->requireTransaction();
        $this->pdo->t['tramos'][$id] = ['fin' => $end, 'observaciones' => $note, 'revision' => $review, 'cerrado_por' => $userId] + $this->pdo->t['tramos'][$id];
        return true;
    }
    public function setReview(int $id, string $review, string $now, int $userId): bool
    {
        $this->requireTransaction();
        $this->pdo->t['tramos'][$id] = ['revision' => $review, 'revisado_por' => $userId, 'fecha_revision' => $now] + $this->pdo->t['tramos'][$id];
        return true;
    }
    public function addCorrection(int $id, array $previous, array $new, string $reason, string $now, int $userId): int
    {
        $this->requireTransaction();
        return $this->pdo->add('correcciones', 'idcorreccion', ['idtramo' => $id, 'inicio_anterior' => $previous['inicio'], 'fin_anterior' => $previous['fin'],
            'inicio_nuevo' => $new['inicio'], 'fin_nuevo' => $new['fin'], 'motivo' => $reason, 'created_at' => $now, 'created_by' => $userId]);
    }
}
function tramoBase(): array
{
    return ['ciclo' => 1, 'motivo' => null, 'motivo_detalle' => null, 'fin' => null, 'cerrado_por' => null, 'observaciones' => null,
        'revision' => 'no_requiere', 'revisado_por' => null, 'fecha_revision' => null, 'estado' => 2];
}

/** Controlador real: solo sustituye la salida HTTP (header, echo y exit) por una excepción. */
class SalidaHttp extends Exception {}
class AgendaControllerFixture extends Controllers\Api\V1\Srv_agendaController
{
    public function successResponse(mixed $data, string $message = '', int $code = 200)
    { throw new SalidaHttp(json_encode(['code' => $code, 'data' => $data]), $code); }
    public function errorResponse(string $message, int $code = 500, mixed $data = null)
    { throw new SalidaHttp(json_encode(['code' => $code, 'message' => $message] + ($data ? ['errors' => $data] : [])), $code); }
}

$checks = 0;
function verify(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
}

try {
    $pdo = new AgendaPDO();
    $clock = new RelojFijo();
    $policy = new Srv_permisosService();
    $agendaModel = new AgendaFake($pdo);
    $tramoModel = new TramoFake($pdo);
    $rates = new RateFake($pdo);
    $agenda = new Srv_agendaService($agendaModel, new OrdenFake($pdo), new AlcanceFake($pdo), new LugarFake($pdo), $tramoModel, $policy, $clock, $rates);
    $lugares = new Srv_lugaresService(new LugarFake($pdo), $policy, $clock);
    $tramos = new Srv_tramosService($tramoModel, $agendaModel, new OrdenFake($pdo), $policy, $clock,
        new Srv_tiemposService($tramoModel, new AlcanceFake($pdo)));

    $jefe = ['id' => 7, 'rolid' => 1, 'plantaid' => 10];
    $consulta = ['id' => 8, 'rolid' => 2, 'plantaid' => 10];
    $nadie = ['id' => 9, 'rolid' => 3, 'plantaid' => 10];
    $total = ['id' => 11, 'rolid' => 4, 'plantaid' => 10];
    $programa = ['id' => 12, 'rolid' => 5, 'plantaid' => 10];
    $otraPlanta = ['id' => 13, 'rolid' => 1, 'plantaid' => 20];

    $order = fn(string $status, int $plant = 10): int => $pdo->add('ordenes', 'idorden', ['estatus' => $status, 'plantaid' => $plant, 'usuarioid' => 1,
        'folio' => 'OT-' . (count($pdo->t['ordenes']) + 1), 'vin' => 'VIN', 'fecha_compromiso' => '2026-12-20', 'rechazos' => 0]);
    $activity = fn(int $orderId, array $data = []): int => $pdo->add('actividades', 'idactividad', $data + ['idorden' => $orderId, 'origen' => 'original',
        'estatus_autorizacion' => null, 'descripcion' => 'Actividad', 'tecnicoid' => null, 'fecha_fin' => null, 'horas_estimadas' => '2.00']);
    $slot = fn(int $tech, string $start, string $end, array $more = []): array =>
        $more + ['tecnicoid' => $tech, 'inicio' => "2026-12-18 {$start}:00", 'fin' => "2026-12-18 {$end}:00"];
    // Todo error de negocio debe dejar los datos igual, sin transacción ni candado.
    $expect = function (ServiceResponse $response, int $code, string $case, ?array $before = null) use ($pdo): mixed {
        verify($response->code === $code, "{$case}: se esperaba {$code} y llegó {$response->code} ({$response->message}) " . json_encode($response->data));
        verify(!$pdo->inTransaction() && !$pdo->locked, "{$case}: dejó la transacción o el candado abiertos.");
        if ($before !== null) { verify($pdo->t === $before, "{$case}: cambió datos pese al error."); }
        return $response->data;
    };

    // --- Lugares ---
    $bahia = $expect($lugares->store(['nombre' => 'Bahía 1'], $jefe), 201, 'Alta de lugar');
    verify($bahia === ['idlugar' => 1, 'plantaid' => 10, 'nombre' => 'Bahía 1', 'activo' => true], 'Datos del lugar.');
    verify($pdo->t['lugares'][1]['created_at'] === $clock->hora, 'El lugar no usa el reloj inyectado.');
    $expect($lugares->store(['nombre' => 'Ajena', 'plantaid' => 20], $total), 201, 'Alta en otra planta con alcance total');
    $before = $pdo->t;
    $expect($lugares->store(['nombre' => 'BAHÍA 1'], $jefe), 409, 'Nombre repetido', $before);
    $expect($lugares->store(['nombre' => 'X', 'plantaid' => 20], $jefe), 404, 'Alta en otra planta', $before);
    $expect($lugares->store(['nombre' => 'X'], $consulta), 403, 'Alta sin permiso', $before);
    $expect($lugares->index([], $nadie), 403, 'Lista sin permiso', $before);
    $expect($lugares->update(2, ['nombre' => 'X'], $jefe), 404, 'Editar lugar de otra planta', $before);
    $expect($lugares->status(1, true, $jefe), 409, 'Reactivar un lugar activo', $before);
    $pdo->failUnique = true;
    verify(str_contains($lugares->store(['nombre' => 'Nuevo'], $jefe)->message, 'Ya existe un lugar'), 'Alta simultánea: mensaje.');
    $expect($lugares->store(['nombre' => 'Nuevo'], $jefe), 409, 'Alta simultánea', $before);
    $pdo->failUnique = false;
    $pdo->failAudit = true;
    $expect($lugares->store(['nombre' => 'Nuevo'], $jefe), 500, 'Sin auditoría no hay alta', $before);
    $pdo->failAudit = false;
    $expect($lugares->update(1, ['nombre' => 'Cabina'], $jefe), 200, 'Cambio de nombre');
    $expect($lugares->status(1, false, $jefe), 200, 'Inactivar lugar');
    $expect($lugares->update(1, ['nombre' => 'Otra'], $jefe), 409, 'Editar lugar inactivo');
    verify(str_contains($lugares->store(['nombre' => 'Cabina'], $jefe)->message, 'inactivo'), 'Repetido inactivo: mensaje.');
    $expect($lugares->status(1, true, $jefe), 200, 'Reactivar lugar');
    verify(count($expect($lugares->index([], $consulta), 200, 'Lista de lugares')) === 1, 'La lista mezcla plantas.');

    // Los lugares dependen solo de SRV_CATALOGOS: r ver, w crear, u editar, d inactivar.
    $places = [
        'r' => fn(array $u): ServiceResponse => $lugares->index([], $u),
        'w' => fn(array $u): ServiceResponse => $lugares->store(['nombre' => 'Patio'], $u),
        'u' => fn(array $u): ServiceResponse => $lugares->update(1, ['nombre' => 'Patio'], $u),
        'd' => fn(array $u): ServiceResponse => $lugares->status(1, false, $u),
    ];
    $before = $pdo->t;
    foreach ($places as $needed => $action) {
        $expect($action(['rolid' => 6] + $jefe), 403, "Lugares ({$needed}) solo con SRV_AGENDA", $before);
        foreach (array_keys($places) as $granted) {
            $expect($action(['rolid' => $granted] + $jefe), $granted !== $needed ? 403 : ($needed === 'w' ? 201 : 200), "Lugares: pide {$needed}, tiene {$granted}");
            $pdo->t = $before;
        }
    }

    // --- Programar ---
    $o1 = $order('autorizada');
    $a1 = $activity($o1);
    $a2 = $activity($o1);
    $pdo->log = [];
    $data = $expect($agenda->store($slot(21, '09:00', '11:00', ['idactividad' => $a1, 'idlugar' => 1]), $jefe), 201, 'Programar');
    verify($pdo->log === ['lock 10', 'begin', 'commit', 'unlock 10'], 'Orden de candado y transacción: ' . implode(', ', $pdo->log));
    $p1 = $data['programacion']['idprogramacion'];
    verify($data['avisos'] === [] && $data['programacion']['lugar'] === 'Cabina' && $data['programacion']['ciclo'] === 1, 'Datos de la programación.');
    verify($pdo->t['actividades'][$a1]['tecnicoid'] === 21 && $pdo->t['ordenes'][$o1]['estatus'] === 'autorizada', 'Programar asigna técnico sin cambiar estatus.');
    verify($pdo->t['programacion'][$p1]['created_at'] === $clock->hora, 'La programación no usa el reloj inyectado.');
    verify(end($pdo->t['audit'])[0] === 'srv_tra_programacion' && end($pdo->t['audit'])[2] === AuditAction::CREATED, 'Auditoría al programar.');

    $porEstatus = [];
    foreach (Srv_estatusEnum::cases() as $status) { $porEstatus[$status->value] = $activity($order($status->value)); }
    $ajena = $activity($order('autorizada', 20));
    $terminada = $activity($o1, ['fecha_fin' => '2026-12-16 10:00:00']);
    $pendiente = $activity($o1, ['origen' => 'adicional', 'estatus_autorizacion' => 'pendiente']);
    $before = $pdo->t;
    $try = fn(int $id, array $more = [], ?array $user = null): ServiceResponse =>
        $agenda->store($slot(22, '09:00', '11:00', $more + ['idactividad' => $id]), $user ?? $jefe);
    $expect($try($a1), 409, 'Actividad ya programada', $before);
    $expect($try($a2, [], $consulta), 403, 'Programar sin permiso', $before);
    $expect($try(999), 404, 'Actividad inexistente', $before);
    $expect($try($ajena), 404, 'Actividad de otra planta', $before);
    $expect($try($a2, [], $otraPlanta), 404, 'Usuario de otra planta', $before);
    $expect($try($terminada), 409, 'Actividad terminada', $before);
    $expect($try($pendiente), 409, 'Adicional sin autorizar', $before);
    foreach ($porEstatus as $status => $id) {
        if (!in_array($status, ['por_autorizar', 'autorizada', 'en_proceso'], true)) { $expect($try($id), 409, "Programar en {$status}", $before); }
    }
    verify(isset($expect($agenda->store($slot(31, '09:00', '10:00', ['idactividad' => $a2]), $jefe), 422, 'Técnico de otra planta', $before)->tecnicoid), 'Campo del error de técnico.');
    verify(isset($expect($try($a2, ['idlugar' => 2]), 422, 'Lugar de otra planta', $before)->idlugar), 'Campo del error de lugar.');
    $pdo->lockAvailable = false;
    $pdo->log = [];
    $expect($try($a2), 409, 'Candado ocupado', $before);
    verify($pdo->log === ['lock 10'], 'Sin candado no debe abrir transacción ni liberar uno ajeno.');
    $pdo->lockAvailable = true;
    $pdo->failAudit = true;
    $pdo->log = [];
    $expect($try($a2), 500, 'Falla a medias', $before);
    verify($pdo->log === ['lock 10', 'begin', 'rollback', 'unlock 10'], 'Con error, el candado se libera después del rollback.');
    $pdo->failAudit = false;
    $pdo->failUnique = true;
    $expect($try($a2), 409, 'Programación simultánea', $before);
    $pdo->failUnique = false;

    // --- Empalme: solo de técnico ---
    $o2 = $order('en_proceso');
    $b1 = $activity($o2);
    $before = $pdo->t;
    foreach ([['10:00', '12:00'], ['08:00', '09:30'], ['09:30', '10:00'], ['08:00', '12:00'], ['09:00', '11:00']] as [$start, $end]) {
        $errors = $expect($agenda->store($slot(21, $start, $end, ['idactividad' => $b1]), $jefe), 409, "Empalme {$start}-{$end}", $before);
        verify($errors['empalmes'] === [['idprogramacion' => $p1, 'folio' => 'OT-1', 'inicio' => '2026-12-18 09:00:00', 'fin' => '2026-12-18 11:00:00']], 'Detalle del empalme.');
    }
    $probe = function (array $payload, string $case) use ($agenda, $pdo, $jefe, $expect): array {
        $saved = $pdo->t;
        $data = $expect($agenda->store($payload, $jefe), 201, $case);
        $pdo->t = $saved;
        return $data;
    };
    $probe($slot(21, '11:00', '12:00', ['idactividad' => $b1]), 'Contiguo después');
    $probe($slot(21, '08:00', '09:00', ['idactividad' => $b1]), 'Contiguo antes');
    $data = $probe($slot(22, '09:00', '11:00', ['idactividad' => $b1, 'idlugar' => 1]), 'Mismo lugar y horario, otro técnico');
    verify(!$data['programacion']['empalme_aceptado'], 'El lugar no genera empalme.');
    $saved = $pdo->t;
    $pdo->t['ordenes'][$o1]['estatus'] = 'cancelada';
    $probe($slot(21, '09:00', '11:00', ['idactividad' => $b1]), 'OT cancelada libera el horario');
    $pdo->t = $saved;
    $pdo->t['ordenes'][$o1]['estatus'] = 'adicional_por_autorizar';
    $expect($agenda->store($slot(21, '09:00', '11:00', ['idactividad' => $b1]), $jefe), 409, 'OT con adicional pendiente sigue ocupando');
    $pdo->t = $saved;
    $pdo->t['actividades'][$a1]['fecha_fin'] = '2026-12-17 09:00:00';
    $probe($slot(21, '09:00', '11:00', ['idactividad' => $b1]), 'Actividad terminada libera el horario');
    $pdo->t = $saved;

    $accept = fn(array $ids, array $more = []): array => $slot(21, '10:00', '12:00',
        $more + ['idactividad' => $b1, 'empalmes_aceptados' => $ids, 'motivo_empalme' => 'Trabajo urgente del cliente']);
    $expect($agenda->store($accept([999]), $jefe), 409, 'Aceptar otro empalme', $before);
    $data = $expect($agenda->store($accept([(string)$p1]), $jefe), 201, 'Empalme aceptado');
    $p2 = $data['programacion']['idprogramacion'];
    verify($data['programacion']['empalme_aceptado'] && $pdo->t['programacion'][$p2]['motivo_empalme'] === 'Trabajo urgente del cliente', 'Motivo del empalme.');
    verify(str_contains(end($pdo->t['audit'])[3], "Empalme aceptado con {$p1}"), 'El empalme no quedó en la auditoría.');
    $b2 = $activity($o2);
    $before = $pdo->t;
    $errors = $expect($agenda->store($accept([$p1], ['idactividad' => $b2]), $jefe), 409, 'Empalme nuevo tras aceptar', $before);
    verify(count($errors['empalmes']) === 2, 'Debe avisar de todos los empalmes.');
    $data = $probe($slot(22, '13:00', '14:00', ['idactividad' => $b2, 'empalmes_aceptados' => [$p1], 'motivo_empalme' => 'Ya no aplica aquí']), 'Aceptado que ya no existe');
    verify(!$data['programacion']['empalme_aceptado'], 'Guardó un motivo sin empalme.');

    // Folio de una OT sin acceso: el técnico tiene trabajo en una OT de otra planta.
    $pdo->t['programacion'][$p1]['idorden'] = $pdo->t['actividades'][$ajena]['idorden'];
    $errors = $agenda->store($slot(21, '09:00', '09:30', ['idactividad' => $b2]), $jefe)->data;
    verify($errors['empalmes'][0]['folio'] === null && $errors['empalmes'][0]['inicio'] === '2026-12-18 09:00:00', 'Expuso el folio de otra planta.');
    $pdo->t = $before;

    $data = $probe(['idactividad' => $b2, 'tecnicoid' => 22, 'inicio' => '2026-12-20 22:00:00', 'fin' => '2026-12-21 02:00:00'], 'Después del compromiso y cruza medianoche');
    verify(count($data['avisos']) === 1, 'Falta el aviso de fecha compromiso.');
    $data = $probe(['idactividad' => $b2, 'tecnicoid' => 22, 'inicio' => '2026-12-20 08:00:00', 'fin' => '2026-12-20 23:00:00'], 'El día del compromiso');
    verify($data['avisos'] === [], 'Aviso de más el día del compromiso.');

    // --- Reprogramar ---
    $clock->hora = '2026-12-17 12:00:00';
    $move = fn(array $more = []): array => $slot(22, '15:00', '17:00', $more + ['motivo' => 'Falta de refacciones']);
    $before = $pdo->t;
    $expect($agenda->update($p1, $move(), $programa), 403, 'Reprogramar sin permiso u', $before);
    $expect($agenda->update($p1, $move(), $otraPlanta), 404, 'Reprogramar de otra planta', $before);
    $expect($agenda->update(999, $move(), $jefe), 404, 'Reprogramar inexistente', $before);
    $expect($agenda->update($p1, $slot(21, '10:30', '11:30', ['motivo' => 'Cambio de turno']), $jefe), 409, 'Reprogramar con empalme', $before);
    $pdo->add('tramos', 'idtramo', ['idorden' => $o1, 'idactividad' => $a1, 'tecnicoid' => 21, 'tipo' => 'trabajo', 'inicio' => '2026-12-17 11:00:00'] + tramoBase());
    $expect($agenda->update($p1, $move(), $jefe), 409, 'Cambiar técnico con trabajo abierto', $pdo->t);
    $expect($agenda->update($p1, $slot(21, '07:00', '08:00', ['motivo' => 'Mismo técnico']), $jefe), 200, 'Mover horario con trabajo abierto');
    $pdo->t = $before;
    $pdo->t['lugares'][1]['estado'] = 1;
    $expect($agenda->update($p2, $move(['idlugar' => 1]), $jefe), 422, 'Elegir un lugar inactivo');
    $expect($agenda->update($p1, $move(['idlugar' => 1]), $jefe), 200, 'Conservar un lugar que se inactivó');
    $pdo->t = $before;
    $data = $expect($agenda->update($p1, $move(), $jefe), 200, 'Reprogramar');
    $p3 = $data['programacion']['idprogramacion'];
    $old = $pdo->t['programacion'][$p1];
    verify($p3 !== $p1 && $old['estado'] === 1 && $old['inicio'] === '2026-12-18 09:00:00' && $old['tecnicoid'] === 21, 'La programación anterior no se conservó.');
    verify($old['motivo_baja'] === 'Falta de refacciones' && $old['updated_at'] === $clock->hora && $old['updated_by'] === 7, 'Datos de la baja.');
    verify($pdo->t['programacion'][$p3]['motivo'] === 'Falta de refacciones' && $data['programacion']['idlugar'] === null, 'Datos de la nueva.');
    verify($pdo->t['actividades'][$a1]['tecnicoid'] === 22, 'Reprogramar no cambió el técnico.');
    $expect($agenda->update($p1, $move(), $jefe), 409, 'Reprogramar una histórica', $pdo->t);
    $history = $expect($agenda->history($a1, $consulta), 200, 'Historial');
    verify(array_column($history, 'idprogramacion') === [$p3, $p1] && array_column($history, 'vigente') === [true, false], 'Orden del historial.');
    $expect($agenda->history($a1, $otraPlanta), 404, 'Historial de otra planta');
    $expect($agenda->history($a1, $nadie), 403, 'Historial sin permiso');

    // --- Quitar ---
    $before = $pdo->t;
    $expect($agenda->remove($p3, 'Se cancela la cita', $programa), 403, 'Quitar sin permiso d', $before);
    $expect($agenda->remove($p3, 'Se cancela la cita', $otraPlanta), 404, 'Quitar de otra planta', $before);
    $expect($agenda->remove($p1, 'Se cancela la cita', $jefe), 409, 'Quitar una histórica', $before);
    $expect($agenda->remove($p3, 'Se cancela la cita', $jefe), 200, 'Quitar');
    verify($pdo->t['programacion'][$p3]['estado'] === 1 && $pdo->t['programacion'][$p3]['motivo_baja'] === 'Se cancela la cita', 'Quitar debe conservar la fila.');
    verify(end($pdo->t['audit'])[2] === AuditAction::DELETED, 'Auditoría al quitar.');
    $expect($agenda->store($slot(21, '07:00', '08:00', ['idactividad' => $a1]), $jefe), 201, 'Volver a programar después de quitar');

    // --- Reproceso y adicional autorizado ---
    $pdo->t['actividades'][$b1]['fecha_fin'] = '2026-12-17 11:30:00';
    $expect($agenda->update($p2, $move(), $jefe), 409, 'Reprogramar actividad terminada', $pdo->t);
    $expect($agenda->remove($p2, 'Se cancela la cita', $jefe), 409, 'Quitar actividad terminada', $pdo->t);
    $pdo->t['ordenes'][$o2]['rechazos'] = 1;
    $expect($agenda->update($p2, $move(), $jefe), 409, 'Reprogramar un ciclo anterior', $pdo->t);
    $expect($agenda->store($slot(22, '09:00', '10:00', ['idactividad' => $b1]), $jefe), 409, 'Reproceso no cambia de técnico', $pdo->t);
    $data = $expect($agenda->store($slot(21, '09:00', '10:00', ['idactividad' => $b1]), $jefe), 201, 'Programar reproceso');
    verify($data['programacion']['ciclo'] === 2 && !$data['programacion']['terminada'] && $pdo->t['programacion'][$p2]['estado'] === 1, 'El reproceso no conservó el ciclo anterior.');
    $expect($agenda->store($slot(21, '09:30', '10:30', ['idactividad' => $b2]), $jefe), 409, 'El reproceso ocupa al técnico');
    $clock->hora = '2026-12-18 10:30:00';
    $pdo->t['actividades'][$b1]['fecha_fin'] = '2026-12-18 10:15:00';
    verify($agendaModel->find($data['programacion']['idprogramacion'])['terminada'] === '1', 'Reproceso terminado.');
    $extra = $activity($o2, ['origen' => 'adicional', 'estatus_autorizacion' => 'autorizada']);
    $expect($agenda->store($slot(22, '18:00', '19:00', ['idactividad' => $extra]), $jefe), 201, 'Adicional autorizado');
    verify($pdo->t['actividades'][$extra]['tecnicoid'] === 22, 'El adicional no recibió técnico.');

    // --- Consultas ---
    $data = $expect($agenda->index(['desde' => '2026-12-18', 'hasta' => '2026-12-18', 'tecnicoid' => 22, 'plantaid' => 99], $consulta), 200, 'Calendario');
    verify($agendaModel->filters === ['2026-12-18 00:00:00', '2026-12-19 00:00:00', ['tecnicoid' => 22, 'plantaid' => 10]], 'Rango o alcance del calendario.');
    verify($data['eventos'] && !$data['incompleto'], 'Eventos del calendario.');
    $agendaModel->extraRows = Srv_agendaModel::MAX_EVENTOS + 1;
    $data = $agenda->index(['desde' => '2026-12-18', 'hasta' => '2026-12-18'], $consulta)->data;
    verify($data['incompleto'] && count($data['eventos']) === Srv_agendaModel::MAX_EVENTOS, 'No avisa que faltan eventos.');
    $agendaModel->extraRows = 0;
    $expect($agenda->index(['desde' => '2026-12-18', 'hasta' => '2026-12-18'], $nadie), 403, 'Calendario sin permiso');
    $data = $expect($agenda->pending($consulta), 200, 'Sin programar');
    verify($agendaModel->filters === [['por_autorizar', 'autorizada', 'en_proceso'], ['plantaid' => 10]] && $data['actividades'][0]['reproceso'] === false, 'Alcance de pendientes.');
    $expect($agenda->pending($nadie), 403, 'Pendientes sin permiso');
    $data = $expect($agenda->catalogs([], $consulta), 200, 'Catálogos');
    verify($data['plantaid'] === 10 && array_column($data['tecnicos'], 'idusuario') === [21, 22] && array_column($data['lugares'], 'idlugar') === [1], 'Catálogos de la planta.');
    $expect($agenda->catalogs(['plantaid' => 20], $consulta), 404, 'Catálogos de otra planta');
    verify($expect($agenda->catalogs(['plantaid' => 20], $total), 200, 'Catálogos con alcance total')['tecnicos'][0]['idusuario'] === 31, 'Técnicos de otra planta.');
    $expect($agenda->catalogs([], ['plantaid' => 0] + $consulta), 422, 'Usuario sin planta');

    // --- Revisión de tramos ---
    $segment = fn(array $data): int => $pdo->add('tramos', 'idtramo', $data + ['idorden' => $o2, 'idactividad' => $b2, 'tecnicoid' => 21, 'tipo' => 'trabajo'] + tramoBase());
    $pdo->t['tramos'] = [];
    $clock->hora = '2026-12-18 20:00:00';
    $open = $segment(['inicio' => '2026-12-18 09:59:59']);
    $justo = $segment(['inicio' => '2026-12-18 10:00:00', 'tecnicoid' => 22]);
    $espera = $segment(['inicio' => '2026-12-16 08:00:00', 'tipo' => 'en_proceso', 'motivo' => 'secado']);
    $mio = $segment(['inicio' => '2026-12-16 08:00:00', 'fin' => '2026-12-17 08:00:00', 'tecnicoid' => 7, 'cerrado_por' => 7, 'revision' => 'por_revisar']);
    $extra = ['idactividad' => $activity($o2), 'inicio' => '2026-12-18 16:00:00', 'fin' => '2026-12-18 18:00:00', 'tecnicoid' => 23,
        'es_extra' => 1, 'estatus_extra' => 'pendiente'];
    $pendingExtra = $segment($extra);
    $segment(['estatus_extra' => 'aprobada'] + $extra);
    $otherOrder = $order('en_proceso', 20);
    $segment(['idorden' => $otherOrder, 'idactividad' => $activity($otherOrder)] + $extra);
    $rows = $expect($tramos->review($consulta), 200, 'Tramos por revisar');
    verify(array_column($rows, 'idtramo') === [$open, $mio, $pendingExtra], 'Agenda incluye la extra pendiente de la planta.');
    verify($rows[2]['estatus_extra'] === 'pendiente' && $rows[2]['revision'] === 'no_requiere'
        && $rows[2]['horas'] === 2.0, 'Pendiente de dictamen sin revisión ordinaria.');
    verify($tramoModel->review === ['2026-12-18 10:00:00', ['plantaid' => 10]], 'Límite de 10 horas o alcance.');
    verify($rows[0]['abierto'] && $rows[0]['excede_maximo'] && !$rows[0]['propio'] && $rows[1]['horas'] === 24.0, 'Datos del tramo.');
    verify($tramos->review($jefe)->data[1]['propio'], 'No distingue el tramo propio.');
    $expect($tramos->review($nadie), 403, 'Tramos sin permiso');

    $before = $pdo->t;
    $fix = fn(string $start, string $end): array => ['inicio' => "2026-12-{$start}:00", 'fin' => "2026-12-{$end}:00", 'motivo' => 'Olvidó cerrar el tramo'];
    foreach (['revisar' => fn(int $id, array $u) => $tramos->approve($id, $u), 'cerrar' => fn(int $id, array $u) => $tramos->close($id, 'Olvidó cerrar', $u),
        'corregir' => fn(int $id, array $u) => $tramos->correct($id, $fix('16 08:00', '16 17:00'), $u)] as $name => $action) {
        $expect($action($mio, $jefe), 403, "Nadie puede {$name} su propio tramo", $before);
        $expect($action($mio, $programa), 403, "Sin permiso u para {$name}", $before);
        $expect($action($open, $otraPlanta), 404, "Otra planta al {$name}", $before);
        $expect($action(999, $jefe), 404, "Tramo inexistente al {$name}", $before);
    }
    $expect($tramos->correct($open, $fix('18 10:00', '18 12:00'), $jefe), 409, 'Corregir un tramo abierto', $before);
    $expect($tramos->approve($open, $jefe), 409, 'Dar por bueno un tramo abierto', $before);
    $expect($tramos->close($espera, 'Olvidó cerrar', $jefe), 409, 'Cerrar una espera', $before);
    $expect($tramos->close($mio, 'Olvidó cerrar', $total), 409, 'Cerrar un tramo cerrado', $before);

    $pdo->log = [];
    unset($pdo->t['tramos'][$espera]);
    $data = $expect($tramos->close($open, 'Olvidó cerrar', $jefe), 200, 'Cerrar un tramo ajeno');
    verify($pdo->log === ['lock 10', 'begin', 'commit', 'unlock 10'], 'Candado al cerrar un tramo.');
    verify($data['fin'] === $clock->hora && $data['revision'] === 'por_revisar' && $data['cerrado_por_otro'] && $data['observaciones'] === 'Olvidó cerrar', 'Cierre con hora del servidor.');
    $pause = end($pdo->t['tramos']);
    verify($pause['tipo'] === 'pausa' && $pause['inicio'] === $clock->hora && $pause['fin'] === null && $pause['idactividad'] === $b2, 'La actividad debe quedar en pausa.');
    // 10 horas de este tramo y 24 del que ya estaba cerrado.
    verify($pdo->t['actividades'][$b2]['horas_reales'] === 34.0 && $pdo->t['actividades'][$b2]['fecha_fin'] === null, 'Cerrar un tramo no recalculó las horas.');
    verify(str_contains(end($pdo->t['audit'])[3], 'Olvidó cerrar') && end($pdo->t['audit'])[4] === 7, 'Auditoría del cierre.');

    $before = $pdo->t;
    $expect($tramos->correct($open, $fix('18 10:00', '18 20:01'), $jefe), 422, 'Corrección en el futuro', $before);
    $expect($tramos->correct($open, ['inicio' => '2026-12-18 09:59:59', 'fin' => $clock->hora, 'motivo' => 'Sin cambio alguno'], $jefe), 422, 'Corrección sin cambio', $before);
    $segment(['inicio' => '2026-12-18 07:00:00', 'fin' => '2026-12-18 09:00:00']);
    $expect($tramos->correct($open, $fix('18 08:30', '18 12:00'), $jefe), 409, 'Corrección que duplica horas', $pdo->t);
    $data = $expect($tramos->correct($open, $fix('18 09:00', '18 13:00'), $jefe), 200, 'Corregir');
    $raw = $pdo->t['tramos'][$open];
    verify($raw['inicio'] === '2026-12-18 09:59:59' && $raw['fin'] === '2026-12-18 20:00:00', 'La corrección modificó la marca original.');
    verify($data['horas'] === 4.0 && $data['fin_original'] === '2026-12-18 20:00:00' && $data['revision'] === 'corregido', 'Valores vigentes.');
    // 4 horas corregidas, 2 del tramo de 07:00 a 09:00 y 24 del tramo de otra persona.
    verify($pdo->t['actividades'][$b2]['horas_reales'] === 30.0, 'Corregir un tramo no recalculó las horas.');
    $c = $pdo->t['correcciones'][1];
    verify([$c['inicio_anterior'], $c['fin_anterior'], $c['fin_nuevo'], $c['created_by'], $c['created_at'], $c['motivo']]
        === ['2026-12-18 09:59:59', '2026-12-18 20:00:00', '2026-12-18 13:00:00', 7, $clock->hora, 'Olvidó cerrar el tramo'], 'Datos de la corrección.');
    verify(end($pdo->t['audit'])[0] === 'srv_tra_tramos', 'La corrección no quedó en log_audit.');
    $expect($tramos->correct($open, $fix('18 09:00', '18 14:00'), $jefe), 200, 'Segunda corrección');
    verify($pdo->t['correcciones'][2]['fin_anterior'] === '2026-12-18 13:00:00' && count($pdo->t['correcciones']) === 2, 'La segunda corrección perdió la primera.');
    $expect($tramos->approve($open, $jefe), 409, 'Revisar uno ya corregido', $pdo->t);
    $expect($tramos->approve($mio, $total), 200, 'Otra persona revisa el tramo');
    verify($pdo->t['tramos'][$mio]['revision'] === 'revisado' && $pdo->t['tramos'][$mio]['revisado_por'] === 11, 'Datos de la revisión.');
    foreach (['finalizada', 'cancelada'] as $status) {
        $pdo->t['ordenes'][$o2]['estatus'] = $status;
        $expect($tramos->correct($open, $fix('18 09:00', '18 15:00'), $jefe), 409, "Corregir con OT {$status}", $pdo->t);
    }
    verify(Srv_tramosService::maxHours() === 10.0, 'Máximo por omisión.');
    define('SRV_TRAMO_MAX_HORAS', 8);
    verify(Srv_tramosService::maxHours() === 8.0, 'La constante opcional no se aplica.');
    $tramos->review($jefe);
    verify($tramoModel->review[0] === '2026-12-18 12:00:00', 'La lista no usa la constante opcional.');

    // --- Requests y controlador ---
    $controller = function (string $method, array $input, array $arguments = [], array $user = []) use ($agenda, $lugares, $tramos, $jefe): array {
        $_GET = $input;
        $fixture = new AgendaControllerFixture();
        $fixture->request = ['auth_user' => $user ?: $jefe];
        foreach (['agendaService' => $agenda, 'lugaresService' => $lugares, 'tramosService' => $tramos] as $property => $service) {
            (new ReflectionProperty(Controllers\Api\V1\Srv_agendaController::class, $property))->setValue($fixture, $service);
        }
        ob_start();
        try { $fixture->$method(...$arguments); } catch (SalidaHttp $e) { return json_decode($e->getMessage(), true); } finally { ob_end_clean(); }
        throw new RuntimeException('El controlador no respondió.');
    };
    $bad = function (string $method, array $input, array $fields, array $arguments = []) use ($controller): void {
        $response = $controller($method, $input, $arguments);
        verify($response['code'] === 422 && array_keys($response['errors']) === $fields, "Request {$method}: " . json_encode($response));
    };
    $valid = ['tecnicoid' => 22, 'inicio' => '2026-12-19 09:00:00', 'fin' => '2026-12-19 10:00:00'];
    $bad('index', [], ['desde', 'hasta']);
    $bad('index', ['desde' => '2026-12-18', 'hasta' => '2026-12-17'], ['hasta']);
    $bad('index', ['desde' => '2026-12-01', 'hasta' => '2027-02-01'], ['hasta']);
    $bad('index', ['desde' => '2026-12-01', 'hasta' => '2026-12-31', 'tecnicoid' => 'x'], ['tecnicoid']);
    verify($controller('index', ['desde' => '2026-12-01', 'hasta' => '2027-01-31', 'tecnicoid' => '', 'idlugar' => ''])['code'] === 200, 'Periodo de 62 días con filtros vacíos.');
    $bad('catalogs', ['plantaid' => '0'], ['plantaid']);
    $bad('store', [], ['idactividad', 'tecnicoid', 'inicio', 'fin']);
    $bad('store', ['idactividad' => 1, 'fin' => '2026-12-19 09:00:00'] + $valid, ['fin']);
    $bad('store', ['idactividad' => 1, 'inicio' => '2026-12-19T09:00'] + $valid, ['inicio']);
    $bad('store', ['idactividad' => 1, 'empalmes_aceptados' => [1]] + $valid, ['motivo_empalme']);
    $bad('store', ['idactividad' => 1, 'empalmes_aceptados' => 'x'] + $valid, ['empalmes_aceptados']);
    $bad('store', ['idactividad' => 1, 'empalmes_aceptados' => ['x'], 'motivo_empalme' => 'Trabajo urgente'] + $valid, ['empalmes_aceptados.0']);
    $bad('update', $valid, ['motivo'], [1]);
    $bad('update', ['motivo' => str_repeat('a', 501)] + $valid, ['motivo'], [1]);
    $bad('remove', ['motivo' => 'corto'], ['motivo'], [1]);
    $bad('closeSegment', [], ['motivo'], [1]);
    $bad('correctSegment', ['inicio' => '2026-12-19 09:00:00', 'fin' => '2026-12-19 08:00:00'], ['fin', 'motivo'], [1]);
    $bad('storePlace', ['nombre' => ' '], ['nombre']);
    $bad('storePlace', ['nombre' => str_repeat('a', 101)], ['nombre']);
    $bad('updatePlace', ['nombre' => 'A', 'plantaid' => 2], ['plantaid'], [1]);
    $bad('placeStatus', [], ['activo'], [1]);
    $libre = $activity($order('autorizada'));
    verify($controller('store', ['idactividad' => $libre, 'idlugar' => ''] + $valid)['code'] === 201, 'Programar por el controlador.');
    $response = $controller('store', ['idactividad' => $activity($order('autorizada'))] + $valid);
    verify($response['code'] === 409 && count($response['errors']['empalmes']) === 1, 'El detalle del empalme no llega al cliente.');
    verify($controller('storePlace', ['nombre' => '  Patio   2 '])['data']['nombre'] === 'Patio 2', 'Espacios del nombre.');
    foreach ([['pending', []], ['history', [$a1]], ['places', []], ['segments', []]] as [$method, $arguments]) {
        verify($controller($method, [], $arguments)['code'] === 200, "Controlador {$method}.");
    }
    foreach ([['update', [1], ['motivo' => 'Falta de refacciones'] + $valid], ['remove', [1], ['motivo' => 'Se cancela la cita']], ['approveSegment', [1], []],
        ['closeSegment', [1], ['motivo' => 'Olvidó cerrar']], ['correctSegment', [1], $fix('18 09:00', '18 10:00')], ['updatePlace', [1], ['nombre' => 'B']],
        ['placeStatus', [1], ['activo' => 0]]] as [$method, $arguments, $input]) {
        verify($controller($method, $input, $arguments, $nadie)['code'] === 403, "Controlador {$method} sin permiso.");
    }
    $_GET = [];

    // --- SQL de los modelos reales ---
    $real = new Srv_agendaModel();
    $scope = ['plantaid' => 10, 'usuarioid' => 1, 'idorden' => 1, 'tecnicoid' => 2, 'idlugar' => 3, 'ajena' => 4];
    verify($real->lockPlant(10, 5), 'Candado del modelo.');
    $real->unlockPlant(10);
    $real->technicians(10, 4);
    $real->events('2026-12-01 00:00:00', '2026-12-31 00:00:00', $scope);
    $real->find(1); $real->activeByActivity(1); $real->history(1); $real->activity(1);
    verify($real->cycle(1) === 3, 'Ciclo a partir de los rechazos.');
    $real->unscheduled(['autorizada', 'en_proceso'], $scope);
    $real->activeByOrder(1);
    $real->conflicts(1, '2026-12-01 09:00:00', '2026-12-01 10:00:00', 1);
    $real->create(['idorden' => 1, 'idactividad' => 1, 'ciclo' => 1, 'tecnicoid' => 1, 'idlugar' => null, 'inicio' => '2026-12-01 09:00:00',
        'fin' => '2026-12-01 10:00:00', 'motivo' => null, 'motivo_empalme' => null], '2026-12-01 08:00:00', 1);
    $real->archive(1, 'Motivo', '2026-12-01 08:00:00', 1);
    $real = new Srv_lugarModel();
    $real->byPlant(10, true); $real->find(1); $real->lock(1); $real->findByName(10, 'A'); $real->create(10, 'A', '2026-12-01 08:00:00', 1);
    $real->rename(1, 'B', '2026-12-01 08:00:00', 1); $real->setActive(1, false, '2026-12-01 08:00:00', 1);
    $real = new Srv_tramoModel();
    $real->find(1);
    $real->toReview('2026-12-01 08:00:00', $scope);
    [$reviewSql, $params] = end(Mysql::$queries);
    verify(str_contains($reviewSql, "t.estatus_extra = 'pendiente'")
        && str_contains($reviewSql, 'COALESCE(c.es_extra_nuevo, t.es_extra) = 1')
        && str_contains($reviewSql, 'AND o.plantaid = ?') && $params === ['2026-12-01 08:00:00', 1, 10, 1],
        'Agenda usa la marca vigente y conserva los filtros de alcance.');
    $real->hasOpenWork(1);
    $real->byOrder(1); $real->openByOrder(1); $real->measuredActivities(1); $real->openWork(1); $real->totals(1); $real->totals(1, 2);
    $real->overlapsWork(1, '2026-12-01 08:00:00', '2026-12-01 09:00:00', 1);
    $real->create(['idorden' => 1, 'idactividad' => 1, 'ciclo' => 1, 'tecnicoid' => 1, 'tipo' => 'pausa', 'inicio' => '2026-12-01 08:00:00'], '2026-12-01 08:00:00', 1);
    $real->close(1, '2026-12-01 09:00:00', 'Nota', 'por_revisar', 1); $real->setReview(1, 'revisado', '2026-12-01 09:00:00', 1);
    $real->addCorrection(1, ['inicio' => '2026-12-01 08:00:00', 'fin' => '2026-12-01 09:00:00'], ['inicio' => '2026-12-01 08:00:00', 'fin' => '2026-12-01 08:30:00'], 'Motivo', '2026-12-01 10:00:00', 1);
    $sql = implode("\n", array_column(Mysql::$queries, 0));
    verify(!str_contains($sql, 'ajena') && !preg_match('/NOW\(|CURRENT_|CURDATE|SYSDATE|\bDELETE\b/i', $sql), 'SQL con reloj de MySQL, borrado o filtro desconocido.');
    verify(!preg_match('/UPDATE srv_tra_tramos SET[^W]*inicio/', $sql) && !str_contains($sql, 'UPDATE srv_tra_tramo_correcciones'), 'El modelo edita marcas o correcciones.');

    // MVP4: asignación antes y después de autorizar, con tarifa congelada.
    $pre = $order('por_autorizar');
    $act = $activity($pre, ['costo_estimado' => '7.00']);
    $event = $expect($agenda->store($slot(21, '20:00', '21:00', ['idactividad' => $act]), $jefe), 201, 'Asignación previa')['programacion'];
    verify($pdo->t['actividades'][$act]['costo_estimado'] === '20.25' && $pdo->t['ordenes'][$pre]['total_estimado'] === 20.25, 'Estimado previo y total de OT');
    verify($pdo->t['actividades'][$act]['idhistorial_tarifa'] === 21 && $pdo->t['actividades'][$act]['tarifa_asignada_at'] === $clock->hora, 'Historial y fecha congelados');
    $rates->rate21 = '15.0000';
    $event = $expect($agenda->update($event['idprogramacion'], $slot(21, '20:00', '21:00', ['motivo' => 'Sin cambio de técnico']), $jefe), 200, 'Mover con salario actualizado')['programacion'];
    verify($pdo->t['actividades'][$act]['tarifa_hora'] === '10.1250' && $pdo->t['ordenes'][$pre]['total_estimado'] === 20.25, 'Mismo técnico conserva tarifa congelada');
    $rates->rate21 = '10.1250';
    $other = $activity($order('autorizada'));
    $expect($agenda->store($slot(21, '20:00', '21:00', ['idactividad' => $other]), $jefe), 409, 'Reserva por autorizar causa empalme', $pdo->t);
    $event = $expect($agenda->update($event['idprogramacion'], $slot(22, '20:00', '21:00', ['motivo' => 'Cambio previo a autorización']), $jefe), 200, 'Reasignar previo')['programacion'];
    verify($pdo->t['actividades'][$act]['costo_estimado'] === '40.25' && $pdo->t['ordenes'][$pre]['total_estimado'] === 40.25, 'Reasignación recalcula importe y total');
    $pdo->t['ordenes'][$pre]['estatus'] = 'autorizada';
    $event = $expect($agenda->update($event['idprogramacion'], $slot(21, '20:00', '21:00', ['motivo' => 'Cambio posterior a autorización']), $jefe), 200, 'Reasignar autorizado')['programacion'];
    verify($pdo->t['actividades'][$act]['tarifa_hora'] === '10.1250' && $pdo->t['actividades'][$act]['costo_estimado'] === '40.25' && $pdo->t['ordenes'][$pre]['total_estimado'] === 40.25, 'Estimado autorizado conservado');
    $pdo->add('tramos', 'idtramo', ['idorden' => $pre, 'idactividad' => $act, 'tipo' => 'trabajo', 'tecnicoid' => 21, 'inicio' => '2026-12-18 20:00:00', 'fin' => '2026-12-18 20:05:00'] + tramoBase());
    $expect($agenda->update($event['idprogramacion'], $slot(22, '20:00', '21:00', ['motivo' => 'Cambio con trabajo cerrado']), $jefe), 409, 'Reasignación con tramo cerrado', $pdo->t);
    $missing = $activity($order('autorizada', 20));
    $expect($agenda->store($slot(31, '20:00', '21:00', ['idactividad' => $missing]), $otraPlanta), 422, 'Sin salario', $pdo->t);

    // La proyección pública protege incluso columnas sensibles presentes en la fila.
    $pdo->t['programacion'][$event['idprogramacion']]['tarifa_hora'] = '10.1250';
    $pdo->t['programacion'][$event['idprogramacion']]['salario_neto'] = '9600.00';
    $publicEvents = $expect($agenda->index(['desde' => '2026-12-18', 'hasta' => '2026-12-18'], $jefe), 200, 'Agenda con columnas sensibles');
    verify(in_array($event['idprogramacion'], array_column($publicEvents['eventos'], 'idprogramacion'), true), 'La reserva de prueba aparece en la agenda.');
    $publicHistory = $expect($agenda->history($act, $jefe), 200, 'Historial de programación');
    $publicPending = $expect($agenda->pending($jefe), 200, 'Pendientes públicos');
    verify(!preg_match('/"(salario_neto|tarifa_hora)"\s*:/', json_encode([$publicEvents, $publicHistory, $publicPending])),
        'La agenda no expone salarios ni tarifas.');

    // Opcional: guarda el SQL para revisarlo con EXPLAIN en MySQL, fuera del repositorio.
    if (isset($argv[1])) { file_put_contents($argv[1], json_encode(Mysql::$queries, JSON_UNESCAPED_UNICODE)); }

    echo "OK: agenda, lugares y revisión de tramos, {$checks} comprobaciones; sin BD.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . ' (' . basename($exception->getFile()) . ':' . $exception->getLine() . ")\n");
    exit(1);
}
