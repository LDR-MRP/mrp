<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Autónomo: servicios y requests reales con modelos en memoria; nunca carga bootstrap, Config, Helpers ni BD.
$project = dirname(__DIR__, 2);
foreach (['LogLevel', 'AuditAction', 'Srv_estatusEnum', 'Srv_accionEnum', 'Srv_checklistEnum', 'Srv_tipoDatoEnum'] as $enum) {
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
    protected function logMessage(mixed $message, mixed $level = null, array $context = []): void { Bitacora::$rows[] = [$level, $context]; }
}
class Bitacora { public static array $rows = []; }

class TallerPDO extends PDO
{
    public array $t = ['ordenes' => [], 'actividades' => [], 'programacion' => [], 'tramos' => [], 'correcciones' => [], 'audit' => [], 'historial' => []];
    private ?array $snapshot = null;
    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->inTransaction()) { throw new RuntimeException('Transacción anidada.'); }
        $this->snapshot = $this->t;
        return true;
    }
    public function inTransaction(): bool { return $this->snapshot !== null; }
    public function commit(): bool { $this->snapshot = null; return true; }
    public function rollBack(): bool { $this->t = $this->snapshot; $this->snapshot = null; return true; }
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
    public function select_all(string $query, array $arrValues = [])
    {
        self::$queries[] = [$query, $arrValues];
        if (substr_count($query, '?') !== count($arrValues)) { throw new LogicException('Marcadores y parámetros no coinciden: ' . $query); }
        return [];
    }
    public function select(string $query, array $arrValues = [])
    {
        $this->select_all($query, $arrValues);
        return false;
    }
}

/** Rol 1 coordinador (OT y agenda); 5 igual, sin permiso d; 2 técnico (solo bandeja); 3 bandeja de solo lectura; 4 nada. */
class Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool
    {
        return match ($user['rolid']) {
            1 => $modulo !== SRV_BANDEJA,
            5 => $modulo !== SRV_BANDEJA && $permiso !== 'd',
            2 => $modulo === SRV_BANDEJA && in_array($permiso, ['r', 'u'], true),
            3 => $modulo === SRV_BANDEJA && $permiso === 'r',
            default => false,
        };
    }
    public function canView(array $user, array $orden): bool { return $user['plantaid'] === $orden['plantaid']; }
    public function scopeFilters(array $user): array { return ['plantaid' => $user['plantaid']]; }
    public function allowedActions(array $user, array $orden): array { return []; }
}
class Srv_vinService { public function lookup(string $vin): ?array { return null; } }
class Srv_catalogosService {}
class Srv_camposService { public function configOf(array $o): array { return ['campos' => [], 'checklist' => []]; } }

foreach (['Srv_ordenModel', 'Srv_alcanceModel', 'Srv_inspeccionModel', 'Srv_evidenciaModel', 'Srv_agendaModel', 'Srv_tramoModel', 'Srv_bandejaModel'] as $model) {
    require_once $project . '/Models/' . $model . '.php';
}
foreach (['Srv_tarifasService', 'Srv_relojService', 'Srv_tallerService', 'Srv_costosService', 'Srv_tiemposService', 'Srv_tramosService', 'Srv_bandejaService',
    'Srv_flujoService', 'Srv_ordenesService', 'Srv_agendaService'] as $service) {
    require_once $project . '/Services/' . $service . '.php';
}
require_once $project . '/Requests/Srv_ordenes/BaseOrdenRequest.php';
require_once $project . '/Requests/Srv_bandeja/AvanceRequest.php';
require_once $project . '/Requests/Srv_bandeja/MarcaExtraRequest.php';
require_once $project . '/Requests/Srv_ordenes/StoreExecutionRequest.php';
require_once $project . '/Requests/Srv_catalogos/BaseCatalogoRequest.php';
require_once $project . '/Requests/Srv_agenda/BaseAgendaRequest.php';
require_once $project . '/Requests/Srv_agenda/CorreccionRequest.php';
require_once $project . '/Requests/Srv_agenda/DecisionExtraRequest.php';
require_once $project . '/Requests/Srv_bandeja/EsperaRequest.php';
require_once $project . '/Controllers/Api/V1/Srv_bandejaController.php';

/** Mismo error que da MySQL cuando falta una tabla. */
function sinTabla(string $table, int $code = 1146): never
{
    $e = new PDOException("SQLSTATE[42S02]: Base table or view not found: {$code} Table 'demo.{$table}' doesn't exist");
    $e->errorInfo = ['42S02', $code, "Table 'demo.{$table}' doesn't exist"];
    throw $e;
}

class RelojFijo extends Srv_relojService
{
    public string $hora = '2026-12-17 08:00:00';
    public function now(): string { return $this->hora; }
}

trait EnMemoria
{
    public function __construct(private TallerPDO $pdo) {}
    public function getConexion(): PDO { return $this->pdo; }
    public function logAudit(int $resourceId, AuditAction $action, ?string $comment = '', ?int $userId = null): bool
    { $this->pdo->t['audit'][] = [$this->getTableName(), $resourceId, $action, $comment, $userId]; return true; }
    private function requireTransaction(): void
    { if (!$this->pdo->inTransaction()) { throw new LogicException('Escritura o bloqueo fuera de transacción.'); } }
    private function duplicate(): never { $e = new PDOException('Duplicado'); $e->errorInfo = ['23000', 1062, '']; throw $e; }
}
class RateFake extends Srv_tarifasService
{
    public int $factorReads = 0;

    public function __construct(private PDO $pdo) {}
    public function lockOvertimeFactor(): string
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('Factor fuera de transacción.'); }
        ++$this->factorReads;
        return $this->pdo->t['factor'] ?? '2.00';
    }
    public function lockActiveRate(int $technician): array
    {
        if (!$this->pdo->inTransaction()) { throw new LogicException('Tarifa fuera de transacción.'); }
        if ($technician === 31) { throw new Exception('El técnico no tiene salario activo configurado.', 422); }
        return ['tarifa_hora' => $technician === 21 ? '10.1250' : '20.1250', 'idhistorial_tarifa' => $technician];
    }
}
class OrdenFake extends Srv_ordenModel
{
    use EnMemoria;
    public ?Closure $beforeLock = null;
    public function get(int $id): array|false { return $this->pdo->t['ordenes'][$id] ?? false; }
    public function getForUpdate(int $id): array|false
    {
        $this->requireTransaction();
        if ($this->beforeLock) {
            $winner = $this->beforeLock;
            $this->beforeLock = null;
            $winner($this->get($id));
        }
        return $this->get($id);
    }
    public function list(array $filters = []): array { return [$this->get($filters['idorden'])]; }
    public function getHistory(int $id, int $limit = 100, int $offset = 0): array
    { return $this->pdo->t['ordenes'][$id]['test_history'] ?? []; }
    public function captureAuthor(int $userId): string { return 'Coordinador de prueba'; }
    public function updateStatus(int $id, Srv_estatusEnum $status, int $userId): bool { $this->pdo->t['ordenes'][$id]['estatus'] = $status->value; return true; }
    public function updateTotals(int $id, float $estimated, ?float $actual, int $userId): bool { return true; }
    public function addHistory(int $id, Srv_accionEnum $action, ?Srv_estatusEnum $previous, Srv_estatusEnum $next, ?string $comment, int $userId): int
    { return $this->pdo->add('historial', 'idhistorial', ['idorden' => $id, 'accion' => $action->value]); }
}
class AlcanceFake extends Srv_alcanceModel
{
    use EnMemoria;
    public function getTableName(): string { return 'srv_tra_actividades'; }
    public function getActivity(int $orderId, int $activityId): array|false
    { return $this->pdo->t['actividades'][$activityId] ?? false; }
    public function getActivities(int $orderId, int $limit = 100, int $offset = 0): array
    { return array_values(array_map(fn(array $a): array => $a + ['tecnico' => null], array_filter($this->pdo->t['actividades'], fn(array $a): bool => $a['idorden'] === $orderId))); }
    public function getMaterials(int $orderId, int $limit = 100, int $offset = 0): array { return []; }
    public function getFieldValues(int $orderId, int $limit = 100, int $offset = 0): array { return []; }
    public function updateActivity(int $orderId, int $activityId, array $data, int $userId): bool
    { $this->requireTransaction(); $this->pdo->t['actividades'][$activityId] = $data + $this->pdo->t['actividades'][$activityId]; return true; }
}
class InspeccionFake extends Srv_inspeccionModel { use EnMemoria; public function list(int $id, int $limit = 100, int $offset = 0): array { return []; } }
class EvidenciaFake extends Srv_evidenciaModel { use EnMemoria; public function list(int $id, array $filters = []): array { return []; } }
class AgendaFake extends Srv_agendaModel
{
    use EnMemoria;
    public bool $fail = false;
    public function activeByOrder(int $orderId): array
    {
        if ($this->fail) { sinTabla('srv_tra_programacion'); }
        return array_values(array_map(fn(array $p): array => $p + ['terminada' => '0', 'tecnico' => 'T', 'lugar' => null],
            array_filter($this->pdo->t['programacion'], fn(array $p): bool => $p['idorden'] === $orderId)));
    }
    public function archive(int $id, string $reason, string $now, int $userId): bool
    { $this->pdo->t['programacion'][$id]['estado'] = 1; return true; }
    public function lockPlant(int $plantId, int $seconds): bool { return true; }
    public function unlockPlant(int $plantId): void {}
}
class TramoFake extends Srv_tramoModel
{
    use EnMemoria;
    public bool $fail = false;
    public bool $hideBusy = false;
    private function rows(callable $filter): array
    {
        if ($this->fail) { sinTabla('srv_tra_tramos'); }
        $rows = [];
        foreach ($this->pdo->t['tramos'] as $id => $t) {
            $c = null;
            foreach ($this->pdo->t['correcciones'] as $row) { if ($row['idtramo'] === $id) { $c = $row; } }
            $o = $this->pdo->t['ordenes'][$t['idorden']];
            $row = $t + ['inicio_vigente' => $c['inicio_nuevo'] ?? $t['inicio'], 'fin_vigente' => $c['fin_nuevo'] ?? $t['fin'], 'tecnico' => 'T',
                'es_extra_vigente' => $c['es_extra_nuevo'] ?? $t['es_extra'] ?? 0,
                'actividad' => $this->pdo->t['actividades'][$t['idactividad']]['descripcion'], 'folio' => $o['folio'], 'estatus' => $o['estatus'],
                'plantaid' => $o['plantaid'], 'usuarioid' => 1];
            if ($filter($row)) { $rows[] = $row; }
        }
        return $rows;
    }
    public function find(int $id): array|false { return $this->rows(fn(array $t): bool => $t['idtramo'] === $id)[0] ?? false; }
    public function byOrder(int $orderId): array { return $this->rows(fn(array $t): bool => $t['idorden'] === $orderId); }
    public function activityOrder(int $activityId): array|false
    {
        return $this->pdo->t['actividades'][$activityId] ?? false;
    }
    public function pendingOvertime(int $activityId): array
    {
        $this->requireTransaction();
        return $this->rows(fn($row) => $row['idactividad'] === $activityId && $row['es_extra_vigente']
            && ($row['estatus_extra'] ?? null) === 'pendiente');
    }
    public function hasPendingOvertime(int $orderId): bool
    {
        $this->requireTransaction();
        return (bool)$this->rows(fn($row) => $row['idorden'] === $orderId && $row['es_extra_vigente']
            && ($row['estatus_extra'] ?? null) === 'pendiente');
    }
    public function forActivity(int $activityId, ?int $cycle = null): array
    {
        return $this->rows(fn(array $t): bool => $t['idactividad'] === $activityId && ($cycle === null || $cycle === $t['ciclo']));
    }
    public function setOvertime(int $id, ?string $status, ?string $origin, ?string $factor, string $now, int $actor): bool
    {
        $this->requireTransaction();
        $resolved = in_array($status, ['aprobada', 'rechazada'], true);
        $this->pdo->t['tramos'][$id] = ['estatus_extra' => $status, 'origen_extra' => $origin, 'factor_extra' => $factor,
            'extra_resuelto_por' => $resolved ? $actor : null, 'extra_resuelto_at' => $resolved ? $now : null]
            + $this->pdo->t['tramos'][$id];
        return true;
    }
    public function openByOrder(int $orderId): array { return $this->rows(fn(array $t): bool => $t['idorden'] === $orderId && $t['fin'] === null); }
    public function measuredActivities(int $orderId): array { return array_values(array_unique(array_column($this->byOrder($orderId), 'idactividad'))); }
    public function openWork(int $technicianId): array|false
    { return $this->hideBusy ? false : ($this->rows(fn(array $t): bool => $t['tecnicoid'] === $technicianId && $t['fin'] === null && $t['tipo'] === 'trabajo')[0] ?? false); }
    public function overlapsWork(int $technicianId, string $start, string $end, int $exceptId): bool
    {
        return (bool)$this->rows(fn(array $t): bool => $t['tecnicoid'] === $technicianId && $t['idtramo'] !== $exceptId
            && $t['tipo'] === 'trabajo' && $t['inicio_vigente'] < $end && ($t['fin_vigente'] === null || $t['fin_vigente'] > $start));
    }
    public function createClosed(array $data, string $now, int $userId): int
    {
        $this->requireTransaction();
        return $this->pdo->add('tramos', 'idtramo', $data + ['tipo' => 'trabajo', 'motivo' => null, 'motivo_detalle' => null,
            'cerrado_por' => $userId, 'revision' => 'no_requiere', 'created_at' => $now, 'created_by' => $userId]);
    }
    public function totals(int $activityId, ?int $cycle = null): array
    {
        $rows = $this->rows(fn(array $t): bool => $t['idactividad'] === $activityId && ($cycle === null || $t['ciclo'] === $cycle));
        $ends = array_filter(array_column($rows, 'fin_vigente'));
        return ['tramos' => count($rows), 'abiertos' => count(array_filter($rows, fn(array $t): bool => $t['fin'] === null)),
            'tiene_extra_aprobada' => (bool)array_filter($rows, self::isApprovedOvertime(...)),
            'inicio' => $rows ? min(array_column($rows, 'inicio_vigente')) : null, 'fin' => $ends ? max($ends) : null,
            'segundos_trabajo' => array_sum(array_map(fn(array $t): int => $t['tipo'] === 'trabajo' && $t['fin'] !== null
                ? strtotime($t['fin_vigente']) - strtotime($t['inicio_vigente']) : 0, $rows))];
    }
    private static function isApprovedOvertime(array $row): bool
    {
        return $row['tipo'] === 'trabajo' && $row['fin'] !== null && $row['es_extra_vigente']
            && ($row['estatus_extra'] ?? null) === 'aprobada' && isset($row['factor_extra']);
    }
    public function approvedOvertime(int $activityId): array
    {
        $rows = $this->rows(fn(array $t): bool => $t['idactividad'] === $activityId && self::isApprovedOvertime($t));
        $groups = [];
        foreach ($rows as $row) {
            $factor = $row['factor_extra'];
            $groups[$factor] ??= ['factor_extra' => $factor, 'segundos' => 0];
            $groups[$factor]['segundos'] += Srv_tiemposService::seconds($row['inicio_vigente'], $row['fin_vigente']);
        }
        return array_values($groups);
    }
    /** Aplica los mismos índices únicos que srv_005. */
    public function create(array $data, string $now, int $userId): int
    {
        $this->requireTransaction();
        foreach ($this->pdo->t['tramos'] as $t) {
            if ($t['fin'] === null && ($t['idactividad'] === $data['idactividad']
                || ($t['tipo'] === 'trabajo' && $data['tipo'] === 'trabajo' && $t['tecnicoid'] === $data['tecnicoid']))) { $this->duplicate(); }
        }
        return $this->pdo->add('tramos', 'idtramo', $data + ['motivo' => null, 'motivo_detalle' => null, 'fin' => null, 'cerrado_por' => null,
            'observaciones' => null, 'revision' => 'no_requiere', 'created_at' => $now, 'created_by' => $userId]);
    }
    public function close(int $id, string $end, ?string $note, string $review, int $userId): bool
    {
        $this->requireTransaction();
        if ($this->pdo->t['tramos'][$id]['fin'] !== null) { return false; }
        $this->pdo->t['tramos'][$id] = ['fin' => $end, 'observaciones' => $note, 'revision' => $review, 'cerrado_por' => $userId] + $this->pdo->t['tramos'][$id];
        return true;
    }
    public function setReview(int $id, string $review, string $now, int $userId): bool
    { $this->pdo->t['tramos'][$id]['revision'] = $review; return true; }
    public function addCorrection(int $id, array $previous, array $new, string $reason, string $now, int $userId): int
    {
        return $this->pdo->add('correcciones', 'idcorreccion', ['idtramo' => $id, 'inicio_nuevo' => $new['inicio'],
            'fin_nuevo' => $new['fin'], 'es_extra_nuevo' => $new['es_extra'] ?? null]);
    }
}
class BandejaFake extends Srv_bandejaModel
{
    use EnMemoria;
    public array $rejections = [];
    public array $photos = [];
    public function latestQualityRejection(int $orderId): array|false { return $this->rejections[$orderId] ?? false; }
    public function rejectionEvidence(int $orderId, int $inspectionId): array { return $this->photos[$inspectionId] ?? []; }
    public function activities(int $technicianId, ?int $activityId = null, ?int $orderId = null): array
    {
        $rows = [];
        foreach ($this->pdo->t['actividades'] as $id => $a) {
            $o = $this->pdo->t['ordenes'][$a['idorden']];
            if ($a['tecnicoid'] !== $technicianId || ($activityId !== null && $activityId !== $id) || ($orderId !== null && $a['idorden'] !== $orderId)
                || !in_array($o['estatus'], $activityId === null ? ['autorizada', 'en_proceso', 'adicional_por_autorizar'] : ['autorizada', 'en_proceso', 'adicional_por_autorizar', 'registrada', 'inspeccionada', 'por_autorizar'], true)
                || ($a['origen'] === 'adicional' && $a['estatus_autorizacion'] !== 'autorizada')) { continue; }
            $tramos = array_filter($this->pdo->t['tramos'], fn(array $t): bool => $t['idactividad'] === $id);
            $open = current(array_filter($tramos, fn(array $t): bool => $t['fin'] === null)) ?: [];
            $p = current(array_filter($this->pdo->t['programacion'], fn(array $p): bool => $p['idactividad'] === $id && $p['ciclo'] === $o['ciclo'])) ?: [];
            $rows[] = ['actividad' => $a['descripcion'], 'ciclo' => $o['ciclo'], 'programado_inicio' => $p['inicio'] ?? null, 'programado_fin' => $p['fin'] ?? null,
                'lugar' => null, 'idtramo' => $open['idtramo'] ?? null, 'tipo' => $open['tipo'] ?? null, 'motivo' => $open['motivo'] ?? null,
                'es_extra' => $open['es_extra'] ?? false,
                'motivo_detalle' => $open['motivo_detalle'] ?? null, 'inicio' => $open['inicio'] ?? null, 'tramos_total' => count($tramos),
                'tramos_ciclo' => count(array_filter($tramos, fn(array $t): bool => $t['ciclo'] === $o['ciclo']))] + $a + $o;
        }
        return $rows;
    }
}

/** Controlador real: solo sustituye la salida HTTP (header, echo y exit) por una excepción. */
class SalidaHttp extends Exception {}
class BandejaControllerFixture extends Controllers\Api\V1\Srv_bandejaController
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
    $pdo = new TallerPDO();
    $clock = new RelojFijo();
    $policy = new Srv_permisosService();
    [$ordenModel, $alcance, $agendaModel, $tramoModel] = [new OrdenFake($pdo), new AlcanceFake($pdo), new AgendaFake($pdo), new TramoFake($pdo)];
    $timeRates = new RateFake($pdo);
    $tiempos = new Srv_tiemposService($tramoModel, $alcance, $timeRates);
    $tramos = new Srv_tramosService($tramoModel, $agendaModel, $ordenModel, $policy, $clock, $tiempos);
    $flujo = new Srv_flujoService($ordenModel, $alcance, new InspeccionFake($pdo), new EvidenciaFake($pdo), $policy,
        new Srv_costosService(), new Srv_camposService(), $agendaModel, $tramoModel, $clock, new RateFake($pdo));
    $bandejaModel = new BandejaFake($pdo);
    $bandeja = new Srv_bandejaService($bandejaModel, $tramoModel, $ordenModel, $tiempos, $policy, $clock, $flujo);
    $ordenes = new Srv_ordenesService($ordenModel, $alcance, new InspeccionFake($pdo), new EvidenciaFake($pdo), $policy, new Srv_costosService(),
        new Srv_vinService(), new Srv_catalogosService(), new Srv_camposService(), $agendaModel, $tramoModel, tarifas: new RateFake($pdo), flujo: $flujo, reloj: $clock);

    $coord = ['id' => 7, 'rolid' => 1, 'plantaid' => 10];
    $ana = ['id' => 21, 'rolid' => 2, 'plantaid' => 10];
    $beto = ['id' => 22, 'rolid' => 2, 'plantaid' => 10];
    $lector = ['id' => 21, 'rolid' => 3, 'plantaid' => 10];
    $nadie = ['id' => 21, 'rolid' => 4, 'plantaid' => 10];

    $order = fn(string $status, int $ciclo = 1): int => $pdo->add('ordenes', 'idorden', ['estatus' => $status, 'plantaid' => 10, 'usuarioid' => 1, 'ciclo' => $ciclo,
        'folio' => 'OT-' . (count($pdo->t['ordenes']) + 1), 'vin' => 'VIN', 'vin_modelo' => 'M', 'tipo_servicio' => 'pintura', 'total_estimado' => '10.00',
        'total_real' => null, 'fecha_compromiso' => null, 'created_at' => 'x']);
    $activity = fn(int $orderId, ?int $tech = 21, array $data = []): int => $pdo->add('actividades', 'idactividad', $data + ['idorden' => $orderId, 'tecnicoid' => $tech,
        'origen' => 'original', 'estatus_autorizacion' => null, 'descripcion' => 'Actividad ' . (count($pdo->t['actividades']) + 1), 'fecha_inicio' => null,
        'fecha_fin' => null, 'horas_reales' => null, 'costo_real' => null, 'costo_estimado' => '10.00', 'horas_estimadas' => '2.00', 'observaciones' => null]);
    $plan = fn(int $orderId, int $activityId, int $tech, string $start, string $end, int $ciclo = 1): int => $pdo->add('programacion', 'idprogramacion',
        ['idorden' => $orderId, 'idactividad' => $activityId, 'tecnicoid' => $tech, 'ciclo' => $ciclo, 'idlugar' => null, 'inicio' => $start, 'fin' => $end]);
    $at = function (string $time, string $day = '2026-12-17') use ($clock): void { $clock->hora = "{$day} {$time}:00"; };
    $expect = function (ServiceResponse $response, int $code, string $case, ?array $before = null) use ($pdo): mixed {
        verify($response->code === $code, "{$case}: se esperaba {$code} y llegó {$response->code} ({$response->message}) " . json_encode($response->data));
        verify(!$pdo->inTransaction(), "{$case}: dejó la transacción abierta.");
        if ($before !== null) { verify($pdo->t === $before, "{$case}: cambió datos pese al error."); }
        return $response->data;
    };
    $fail = fn(ServiceResponse $response, int $code, string $case, array $before): mixed => $expect($response, $code, $case, $before);

    // D89. Sin extras se conserva el redondeo histórico de horas antes de multiplicar.
    foreach ([0, 1, 18, 3599, 3601, 5400, 86399] as $seconds) {
        $hours = round($seconds / 3600, 2);
        $expected = ['horas_reales' => $hours, 'costo_real' => Srv_tarifasService::calculateActivityCost((string)$hours, '48.0769')];
        verify(Srv_tiemposService::activityCost(['tarifa_hora' => '48.0769'], $seconds) === $expected,
            "D89: costo histórico sin extras para {$seconds} segundos");
    }
    $fraction = Srv_tiemposService::activityCost(['tarifa_hora' => '1.0000'], 36,
        [['factor_extra' => '2.00', 'segundos' => 9], ['factor_extra' => '3.00', 'segundos' => 9]]);
    verify($fraction === ['horas_reales' => 0.01, 'importe_horas_extra' => '0.01', 'costo_real' => '0.02'],
        'D89: 0.0175 se redondea una vez por actividad');
    $half = Srv_tiemposService::activityCost(['tarifa_hora' => '1.0000'], 9, [['factor_extra' => '2.00', 'segundos' => 9]]);
    verify($half['costo_real'] === '0.01', 'D89: medio centavo exacto se redondea hacia arriba');

    $pdo->beginTransaction();
    $extraOrder = $order('en_proceso');
    $extraActivity = $activity($extraOrder, 21, ['tarifa_hora' => '100.0000']);
    foreach ([null, 'pendiente', 'rechazada', 'aprobada', 'aprobada', 'aprobada'] as $offset => $status) {
        $start = sprintf('2026-12-17 %02d:00:00', 8 + $offset);
        $end = sprintf('2026-12-17 %02d:00:00', 9 + $offset);
        $segmentId = $tramoModel->createClosed(['idorden' => $extraOrder, 'idactividad' => $extraActivity, 'ciclo' => 1,
            'tecnicoid' => 21, 'inicio' => $start, 'fin' => $end, 'es_extra' => (int)($status !== null),
            'estatus_extra' => $status, 'factor_extra' => $status === 'aprobada' ? ($offset === 5 ? '3.00' : '2.00') : null], $end, 21);
    }
    $tiempos->refresh($extraOrder, $extraActivity, 7);
    $measured = $alcance->getActivity($extraOrder, $extraActivity);
    verify($measured['horas_reales'] === 6.0 && $measured['costo_real'] === '1000.00',
        'D89: 3 h normales, 2 h con factor 2 y 1 h con factor 3, sin duplicar horas');
    $last = $tramoModel->find($segmentId);
    $tramoModel->addCorrection($segmentId, $last, ['es_extra' => 0] + $last, 'Quitar marca', $end, 7);
    $tiempos->refresh($extraOrder, $extraActivity, 7);
    verify($tramoModel->find($segmentId)['es_extra'] === 1
        && $alcance->getActivity($extraOrder, $extraActivity)['costo_real'] === '800.00',
        'D89: la corrección quita la marca sin alterar el tramo original');
    $pdo->t['tramos'][$segmentId]['factor_extra'] = null;
    $tramoModel->addCorrection($segmentId, $last, ['es_extra' => 1] + $last, 'Restaurar marca', $end, 7);
    verify($tramoModel->approvedOvertime($extraActivity) === [['factor_extra' => '2.00', 'segundos' => 7200]],
        'D89: un aprobado sin factor queda fuera de los grupos');
    $pdo->rollBack();

    $realModel = new class extends Srv_tramoModel {
        public function select(string $query, array $arrValues = []): array
        {
            parent::select($query, $arrValues);
            return ['tramos' => 0];
        }
    };
    $realModel->totals($extraActivity);
    [$totalsSql] = end(Mysql::$queries);
    $realModel->approvedOvertime($extraActivity);
    [$groupSql, $params] = end(Mysql::$queries);
    foreach ([$totalsSql, $groupSql] as $sql) {
        verify(str_contains($sql, 'COALESCE(c.es_extra_nuevo, t.es_extra) = 1')
            && str_contains($sql, 't.factor_extra IS NOT NULL'), 'D89: marca vigente y factor obligatorio');
    }
    verify($params === [$extraActivity] && str_contains($groupSql, "t.estatus_extra = 'aprobada'")
        && str_contains($groupSql, 't.fin IS NOT NULL') && str_contains($groupSql, 'GROUP BY t.factor_extra')
        && str_contains($groupSql, 'c.inicio_nuevo') && str_contains($groupSql, 'c.fin_nuevo'),
        'D89: solo trabajo aprobado y cerrado con horario vigente, agrupado por factor');

    // --- Dos tiempos por actividad: horas hombre y tiempo de la actividad ---
    $o1 = $order('en_proceso');
    $a1 = $activity($o1);
    $a2 = $activity($o1);
    $before = $pdo->t;
    $fail($bandeja->pause($a1, [], $ana), 409, 'Pausar sin iniciar', $before);
    $fail($bandeja->resume($a1, [], $ana), 409, 'Reanudar sin iniciar', $before);
    $fail($bandeja->finish($a1, [], $ana), 409, 'Terminar sin iniciar', $before);
    $fail($bandeja->start($a1, $beto), 404, 'Iniciar una actividad ajena', $before);
    $fail($bandeja->start(999, $ana), 404, 'Actividad inexistente', $before);
    $fail($bandeja->start($a1, $lector), 403, 'Iniciar sin permiso u', $before);
    $fail($bandeja->start($a1, $coord), 403, 'El coordinador no registra avance', $before);

    $data = $expect($bandeja->start($a1, $ana), 200, 'Iniciar');
    verify($data['actividad']['estado'] === 'trabajo' && $data['actividad']['acciones'] === ['pausar', 'en_proceso', 'terminar', 'pasar_a_extra'] && $data['avisos'] === [], 'Estado al iniciar.');
    verify($pdo->t['actividades'][$a1]['fecha_inicio'] === '2026-12-17 08:00:00' && $pdo->t['ordenes'][$o1]['estatus'] === 'en_proceso', 'Marca de inicio.');
    $before = $pdo->t;
    $fail($bandeja->start($a1, $ana), 409, 'Iniciar dos veces', $before);
    $fail($bandeja->resume($a1, [], $ana), 409, 'Reanudar lo que está en trabajo', $before);
    verify(str_contains($bandeja->start($a2, $ana)->message, 'OT-1: Actividad 1'), 'El mensaje no dice qué trabajo está abierto.');
    $fail($bandeja->start($a2, $ana), 409, 'Dos trabajos abiertos (A13)', $before);
    $tramoModel->hideBusy = true;
    $fail($bandeja->start($a2, $ana), 409, 'Dos trabajos abiertos al mismo tiempo: índice único', $before);
    $tramoModel->hideBusy = false;

    $at('09:30');
    $data = $expect($bandeja->pause($a1, ['observaciones' => 'Comida'], $ana), 200, 'Pausar');
    verify($data['actividad']['estado'] === 'pausa' && $data['actividad']['horas_hombre'] === 1.5 && $pdo->t['tramos'][1]['observaciones'] === 'Comida', 'Datos de la pausa.');
    verify($pdo->t['actividades'][$a1]['horas_reales'] === 1.5 && $pdo->t['actividades'][$a1]['fecha_fin'] === null, 'Horas al cerrar un tramo.');
    $at('10:00');
    $expect($bandeja->resume($a1, [], $ana), 200, 'Reanudar');
    $at('10:15');
    $data = $expect($bandeja->hold($a1, ['motivo' => 'secado'], $ana), 200, 'En proceso');
    verify($data['actividad']['estado'] === 'en_proceso' && $data['actividad']['motivo'] === 'secado' && $data['actividad']['acciones'] === ['reanudar', 'terminar'], 'Datos de la espera.');
    $expect($bandeja->start($a2, $ana), 200, 'La espera libera al técnico');
    $fail($bandeja->resume($a1, [], $ana), 409, 'Reanudar con otro trabajo abierto', $pdo->t);
    $at('11:15');
    $data = $expect($bandeja->finish($a2, [], $ana), 200, 'Terminar la segunda');
    verify($data['actividad']['estado'] === 'terminada' && $data['actividad']['horas_hombre'] === 1.0 && $data['actividad']['horas_actividad'] === 1.0, 'Tiempos de la segunda.');
    // Cruza medianoche y termina estando en espera.
    $at('06:00', '2026-12-18');
    $expect($bandeja->resume($a1, [], $ana), 200, 'Reanudar al día siguiente');
    $at('06:15', '2026-12-18');
    $expect($bandeja->hold($a1, ['motivo' => 'otro', 'motivo_detalle' => 'Espera de pieza'], $ana), 200, 'Espera con detalle');
    $at('08:00', '2026-12-18');
    $data = $expect($bandeja->finish($a1, ['observaciones' => 'Listo'], $ana), 200, 'Terminar en espera');
    verify($data['actividad']['horas_hombre'] === 2.0 && $data['actividad']['horas_actividad'] === 24.0, 'Horas hombre y tiempo de la actividad: ' . json_encode($data));
    $a = $pdo->t['actividades'][$a1];
    verify([$a['fecha_inicio'], $a['fecha_fin'], $a['horas_reales']] === ['2026-12-17 08:00:00', '2026-12-18 08:00:00', 2.0], 'Totales de la actividad.');
    verify($a['costo_real'] === null, 'El costo debe seguir siendo manual.');
    $fail($bandeja->start($a1, $ana), 409, 'Iniciar una terminada', $pdo->t);
    $mine = array_filter($pdo->t['tramos'], fn(array $t): bool => $t['idactividad'] === $a1);
    verify(array_column($mine, 'tipo') === ['trabajo', 'pausa', 'trabajo', 'en_proceso', 'trabajo', 'en_proceso'], 'Secuencia de tramos.');
    $mine = array_values($mine);
    foreach ($mine as $i => $t) { verify($i === 0 || $t['inicio'] === $mine[$i - 1]['fin'], 'Los tramos no son continuos.'); }
    verify(end($pdo->t['audit'])[0] === 'srv_tra_tramos' && str_contains(end($pdo->t['audit'])[3], 'terminar'), 'Auditoría del avance.');

    // --- Máximo de horas, avisos y corrección ---
    $o2 = $order('en_proceso');
    $b1 = $activity($o2);
    $plan($o2, $b1, 21, '2026-12-19 08:00:00', '2026-12-19 10:00:00');
    $at('07:59', '2026-12-19');
    verify(count($expect($bandeja->start($b1, $ana), 200, 'Iniciar antes de lo programado')['avisos']) === 1, 'Falta el aviso de horario.');
    $at('17:59', '2026-12-19');
    $data = $expect($bandeja->pause($b1, [], $ana), 200, 'Pausar a las 10 horas');
    verify(end($pdo->t['tramos'])['tipo'] === 'pausa' && $pdo->t['tramos'][count($pdo->t['tramos']) - 1]['revision'] === 'no_requiere', '10 horas exactas no requieren revisión.');
    verify(count($data['avisos']) === 2, 'Faltan avisos de horario y de horas estimadas.');
    $at('18:00', '2026-12-19');
    $expect($bandeja->resume($b1, [], $ana), 200, 'Reanudar');
    $at('04:01', '2026-12-20');
    $expect($bandeja->finish($b1, [], $ana), 200, 'Terminar con más de 10 horas');
    $long = array_key_last($pdo->t['tramos']);
    verify($pdo->t['tramos'][$long]['revision'] === 'por_revisar' && $pdo->t['actividades'][$b1]['horas_reales'] === 20.02, 'El tramo largo debe marcarse y seguir sumando.');
    $expect($tramos->approve($long, $coord), 200, 'Revisar');
    verify($pdo->t['actividades'][$b1]['horas_reales'] === 20.02, 'Revisar no debe cambiar las horas.');
    $expect($tramos->correct($long, ['inicio' => '2026-12-19 18:00:00', 'fin' => '2026-12-19 19:00:00', 'motivo' => 'Olvidó terminar'], $coord), 200, 'Corregir');
    verify($pdo->t['actividades'][$b1]['horas_reales'] === 11.0 && $pdo->t['actividades'][$b1]['fecha_fin'] === '2026-12-19 19:00:00', 'Corregir no recalculó la actividad.');
    $c1 = $activity($o2, 22);
    $plan($o2, $c1, 22, '2026-12-20 08:00:00', '2026-12-20 10:00:00');
    $at('08:00', '2026-12-20');
    verify($bandeja->start($c1, $beto)->data['avisos'] === [], 'Aviso de más al iniciar a tiempo.');
    $at('10:00', '2026-12-20');
    verify($bandeja->finish($c1, [], $beto)->data['avisos'] === [], 'Aviso de más al terminar a tiempo y en lo estimado.');

    // --- Tramo ajeno cerrado por el coordinador y reanudado por otro técnico ---
    $c2 = $activity($o2, 22);
    $expect($bandeja->start($c2, $beto), 200, 'Iniciar C2');
    $at('12:00', '2026-12-20');
    $expect($tramos->close(array_key_last($pdo->t['tramos']), 'Olvidó cerrar', $coord), 200, 'Cerrar un tramo ajeno');
    verify($pdo->t['actividades'][$c2]['horas_reales'] === 2.0 && $pdo->t['actividades'][$c2]['fecha_fin'] === null, 'Cerrar un tramo ajeno no recalculó.');
    $pdo->t['actividades'][$c2]['tecnicoid'] = 21;
    $fail($bandeja->resume($c2, [], $beto), 404, 'La actividad ya es de otro técnico', $pdo->t);
    $expect($bandeja->resume($c2, [], $ana), 200, 'Reanuda el técnico nuevo');
    verify(end($pdo->t['tramos'])['tecnicoid'] === 21, 'Las horas deben ir al técnico que trabaja.');

    // --- Estatus de la OT ---
    $fail($flujo->transition($o2, Srv_accionEnum::ENVIAR_CALIDAD, $coord), 409, 'Enviar a calidad con trabajo abierto', $pdo->t);
    foreach (['pausa' => fn() => $bandeja->pause($c2, [], $ana), 'en_proceso' => fn() => $bandeja->resume($c2, [], $ana)] as $state => $step) {
        $expect($step(), 200, "Preparar {$state}");
        if ($state === 'en_proceso') { $expect($bandeja->hold($c2, ['motivo' => 'curado'], $ana), 200, 'Curado'); }
        $response = $flujo->transition($o2, Srv_accionEnum::ENVIAR_CALIDAD, $coord);
        verify(str_contains($response->message, 'tiempo corriendo'), "Enviar a calidad en {$state}: {$response->message}");
        $fail($response, 409, "Enviar a calidad en {$state}", $pdo->t);
    }
    $pdo->t['ordenes'][$o2]['estatus'] = 'adicional_por_autorizar';
    $fail($bandeja->resume($c2, [], $ana), 409, 'Reanudar con adicional pendiente', $pdo->t);
    $expect($bandeja->finish($c2, [], $ana), 200, 'Terminar con adicional pendiente');
    $c3 = $activity($o2);
    $fail($bandeja->start($c3, $ana), 409, 'Iniciar con adicional pendiente', $pdo->t);
    unset($pdo->t['actividades'][$c3]);
    $pdo->t['ordenes'][$o2]['estatus'] = 'en_proceso';
    $expect($flujo->transition($o2, Srv_accionEnum::ENVIAR_CALIDAD, $coord), 200, 'Enviar a calidad sin tramos abiertos');
    $fail($bandeja->start($c2, $ana), 404, 'Una OT en calidad sale de la bandeja', $pdo->t);

    // Reproceso: mismo alcance, ciclo nuevo; el tiempo del primero se conserva.
    $pdo->t['ordenes'][$o2] = ['estatus' => 'en_proceso', 'ciclo' => 2] + $pdo->t['ordenes'][$o2];
    $bandejaModel->rejections[$o2] = ['idinspeccion' => 5, 'intento' => 2, 'observaciones' => 'Corregir pintura', 'usuario' => 'Calidad', 'created_at' => '2026-12-20 18:00:00',
        'respuestas' => json_encode([['etiqueta' => 'Color', 'valor' => 'rechazado', 'comentario' => 'Mancha'], ['etiqueta' => 'Limpieza', 'valor' => 'aprobado']])];
    $bandejaModel->photos[5] = [['idevidencia' => 8, 'mime' => 'image/png', 'nombre_original' => 'foto.png']];
    $groups = $expect($bandeja->index($beto), 200, 'Rechazo visible en bandeja propia');
    $mine = array_column(array_merge(...array_values($groups)), null, 'idactividad');
    $reject = $mine[$c1]['rechazo_calidad'];
    verify($reject['intento'] === 2 && $reject['observaciones'] === 'Corregir pintura' && $reject['puntos'] === [['etiqueta' => 'Color', 'valor' => 'rechazado', 'comentario' => 'Mancha']] && $reject['evidencias'][0]['idevidencia'] === 8, 'Solo punto no conforme y datos del rechazo');
    $bandejaModel->rejections[$o2]['respuestas'] = '{mal';
    $bandejaModel->photos = [];
    $groups = $expect($bandeja->index($beto), 200, 'Rechazo sin JSON ni fotos');
    $mine = array_column(array_merge(...array_values($groups)), null, 'idactividad');
    verify($mine[$c1]['rechazo_calidad']['puntos'] === [] && $mine[$c1]['rechazo_calidad']['evidencias'] === [], 'JSON inválido y ausencia de evidencias tolerados');
    $groups = $expect($bandeja->index($ana), 200, 'Otra asignación');
    verify(!in_array($c1, array_column(array_merge(...array_values($groups)), 'idactividad')), 'Técnico ajeno no recibe esta actividad');
    $at('08:00', '2026-12-21');
    $data = $expect($bandeja->start($c1, $beto), 200, 'Iniciar reproceso');
    verify($data['actividad']['reproceso'] && $data['actividad']['ciclo'] === 2 && $pdo->t['actividades'][$c1]['fecha_fin'] === null, 'Datos del reproceso.');
    $paused = $expect($bandeja->pause($c1, [], $beto), 200, 'Pausar reproceso');
    verify(isset($paused['actividad']['rechazo_calidad']), 'Pausado conserva rechazo');
    $beforePause = $pdo->t;
    foreach ($pdo->t['tramos'] as &$segment) {
        if ($segment['idactividad'] === $c1 && $segment['fin'] === null) $segment['fin'] = $clock->hora;
    }
    unset($segment);
    $groups = $expect($bandeja->index($beto), 200, 'Reproceso pendiente sin tramo abierto');
    $mine = array_column(array_merge(...array_values($groups)), null, 'idactividad');
    verify(isset($mine[$c1]['rechazo_calidad']), 'Sin tramo abierto conserva rechazo si no hay fecha de fin');
    $pdo->t = $beforePause;
    $expect($bandeja->resume($c1, [], $beto), 200, 'Reanudar reproceso');
    $at('09:00', '2026-12-21');
    $data = $expect($bandeja->finish($c1, [], $beto), 200, 'Terminar reproceso');
    verify(!isset($data['actividad']['rechazo_calidad']), 'Reproceso terminado omite rechazo');
    verify($data['actividad']['horas_actividad'] === 1.0 && $pdo->t['actividades'][$c1]['horas_reales'] === 3.0, 'Horas del reproceso.');
    verify(count($data['avisos']) === 1, 'El aviso de horas debe sumar los dos ciclos.');

    // Cancelar cierra los tramos para no dejar ocupado al técnico.
    $o3 = $order('en_proceso');
    $d1 = $activity($o3);
    $expect($bandeja->start($d1, $ana), 200, 'Iniciar D1');
    $at('10:00', '2026-12-21');
    $before = $pdo->t;
    $fail($flujo->cancel($o3, $coord), 422, 'Cancelar sin motivo', $before);
    $fail($flujo->cancel($o3, $coord, ['comentario' => 'corto']), 422, 'Cancelar con motivo corto', $before);
    $fail($flujo->cancel($o3, ['rolid' => 5] + $coord, ['comentario' => 'El cliente canceló el servicio']), 403, 'Cancelar sin permiso d', $before);
    $expect($flujo->cancel($o3, $coord, ['comentario' => 'El cliente canceló el servicio']), 200, 'Cancelar');
    verify(end($pdo->t['tramos'])['observaciones'] === 'OT cancelada', 'El tramo no dice por qué se cerró.');
    verify(count(array_filter($pdo->t['audit'], fn(array $r): bool => $r[0] === 'srv_tra_tramos' && str_contains($r[3], 'OT cancelada'))) === 1, 'Falta el rastro del cierre por cancelación.');
    verify(end($pdo->t['tramos'])['fin'] === $clock->hora && $pdo->t['actividades'][$d1]['horas_reales'] === 1.0 && !$tramoModel->openWork(21), 'Cancelar dejó un tramo abierto.');

    // --- D84: inicio efectivo, asignación y transición única ---
    $o4 = $order('autorizada');
    $e1 = $activity($o4, 21);
    $e2 = $activity($o4, null);
    $fail($flujo->start($o4, $coord), 409, 'Inicio manual retirado', $pdo->t);
    $fail($bandeja->start($e1, $ana), 422, 'Falta asignar otra actividad original', $pdo->t);
    $pdo->t['actividades'][$e2]['tecnicoid'] = 22;
    $plan($o4, $e1, 21, '2026-12-22 08:00:00', '2026-12-22 10:00:00');
    $expect($bandeja->start($e1, $ana), 200, 'Primer técnico inicia OT autorizada');
    verify($pdo->t['ordenes'][$o4]['estatus'] === 'en_proceso', 'Primer inicio cambia estado');
    $expect($bandeja->start($e2, $beto), 200, 'Segundo técnico inicia sin repetir transición');
    verify(count(array_filter($pdo->t['historial'], fn($h) => $h['idorden'] === $o4 && $h['accion'] === 'iniciar')) === 1, 'Historial de inicio único');
    verify($pdo->t['actividades'][$e1]['tarifa_hora'] === '10.1250' && $pdo->t['actividades'][$e2]['tarifa_hora'] === '20.1250', 'Tarifas históricas congeladas');
    $expect($bandeja->finish($e1, [], $ana), 200, 'Termina primer técnico');
    $expect($bandeja->finish($e2, [], $beto), 200, 'Termina segundo técnico');
    $pendingOrder = $order('por_autorizar');
    $pendingAct = $activity($pendingOrder);
    $fail($bandeja->start($pendingAct, $ana), 409, 'OT aún no autorizada', $pdo->t);

    // Mezcla de ejecutores, ambos órdenes de llegada bajo el bloqueo de OT.
    foreach ([true, false] as $externalFirst) {
        $mixed = $order('autorizada');
        $internal = $activity($mixed, 21, ['tarifa_hora' => '10.1250']);
        $external = $activity($mixed, null, ['tipo_ejecutor' => 'proveedor']);
        $startExternal = fn() => $ordenes->saveExecution($mixed, ['actividades' => [['idactividad' => $external,
            'iniciar_proveedor' => true]], 'materiales' => []], $coord);
        if ($externalFirst) {
            $expect($startExternal(), 200, 'Primero inicia proveedor');
            $expect($bandeja->start($internal, $ana), 200, 'Segundo inicia técnico');
        } else {
            $expect($bandeja->start($internal, $ana), 200, 'Primero inicia técnico');
            $expect($startExternal(), 200, 'Segundo inicia proveedor');
        }
        verify(count(array_filter($pdo->t['historial'], fn($h) => $h['idorden'] === $mixed && $h['accion'] === 'iniciar')) === 1, 'OT mixta inicia una sola vez');
        $expect($bandeja->finish($internal, [], $ana), 200, 'Cerrar tramo mixto');
    }

    // Simula al ganador del FOR UPDATE mientras la segunda petición esperaba el bloqueo.
    foreach ([false, true] as $externalWinner) {
        $race = $order('autorizada');
        $first = $activity($race, $externalWinner ? null : 22, $externalWinner ? ['tipo_ejecutor' => 'proveedor'] : ['tarifa_hora' => '20.1250']);
        $second = $activity($race, 21, ['tarifa_hora' => '10.1250']);
        $ordenModel->beforeLock = function (array $locked) use ($flujo, $first, $externalWinner, $coord, $beto, $alcance, $tiempos, $clock, $race): void {
            $actor = $externalWinner ? $coord : $beto;
            $flujo->startActivity($locked, $first, $actor);
            if ($externalWinner) {
                $alcance->updateActivity($race, $first, ['fecha_inicio' => $clock->hora], $actor['id']);
            } else {
                $tiempos->open(['idorden' => $race, 'idactividad' => $first, 'ciclo' => 1,
                    'tecnicoid' => $beto['id'], 'tipo' => 'trabajo', 'motivo' => null, 'motivo_detalle' => null], $clock->hora, $beto['id']);
                $tiempos->refresh($race, $first, $beto['id']);
            }
        };
        $expect($bandeja->start($second, $ana), 200, 'Inicio concurrente tras esperar el bloqueo');
        verify(count(array_filter($pdo->t['historial'], fn($h) => $h['idorden'] === $race && $h['accion'] === 'iniciar')) === 1,
            'Una transición al serializar dos inicios');
        $expect($bandeja->finish($second, [], $ana), 200, 'Cerrar segundo tramo concurrente');
        if (!$externalWinner) $expect($bandeja->finish($first, [], $beto), 200, 'Cerrar primer tramo concurrente');
    }
    $busy = $activity($order('en_proceso'));
    $waitingOrder = $order('autorizada');
    $waitingActivity = $activity($waitingOrder);
    $expect($bandeja->start($busy, $ana), 200, 'Trabajo previo en otra OT');
    $tramoModel->hideBusy = true;
    $fail($bandeja->start($waitingActivity, $ana), 409, 'Colisión al abrir tramo revierte la transición y tarifa', $pdo->t);
    $tramoModel->hideBusy = false;
    $expect($bandeja->finish($busy, [], $ana), 200, 'Cerrar trabajo previo');

    foreach (['cancel', 'reject'] as $action) {
        $pending = $order('por_autorizar');
        $pendingActivity = $activity($pending);
        $reservation = $plan($pending, $pendingActivity, 21, '2026-12-23 08:00:00', '2026-12-23 09:00:00');
        $expect($flujo->$action($pending, $coord, ['comentario' => 'Cliente cancela la autorización']), 200, 'Liberación de programación');
        verify($pdo->t['programacion'][$reservation]['estado'] === 1, 'Reserva liberada tras ' . $action);
    }
    verify($pdo->t['actividades'][$e2]['costo_estimado'] === '10.00', 'Congelación al iniciar conserva estimado');
    $missingOrder = $order('autorizada');
    $missingActivity = $activity($missingOrder, 31);
    $missingTech = ['id' => 31] + $ana;
    $fail($bandeja->start($missingActivity, $missingTech), 409, 'Inicio sin tarifa vigente', $pdo->t);

    $measuredOrder = $order('en_proceso');
    $measuredActivity = $activity($measuredOrder, 21, ['tarifa_hora' => '10.1250']);
    $clock->hora = '2026-12-24 08:00:00';
    $started = $expect($bandeja->start($measuredActivity, $ana), 200, 'Inicio con tarifa');
    $clock->hora = '2026-12-24 09:00:00';
    $finished = $expect($bandeja->finish($measuredActivity, [], $ana), 200, 'Fin con tarifa');
    verify($pdo->t['actividades'][$measuredActivity]['costo_real'] === '10.13', 'Costo real de los tramos');
    verify(!str_contains(json_encode([$started, $finished]), 'tarifa_hora') && !str_contains(json_encode([$started, $finished]), 'salario_neto'), 'Bandeja no expone salario ni tarifa');

    // --- Ejecución: lo medido no se captura a mano ---
    $execute = fn(array $data): ServiceResponse => $ordenes->saveExecution($o1, ['actividades' => [['idactividad' => $a1] + $data], 'materiales' => []], $coord);
    $same = ['fecha_inicio' => '2026-12-17 08:00:00', 'fecha_fin' => '2026-12-18 08:00:00', 'horas_reales' => '2.00'];
    $before = $pdo->t;
    foreach (['fecha_inicio' => '2026-12-17 07:00:00', 'fecha_fin' => null, 'horas_reales' => 5] as $key => $value) {
        verify(isset($fail($execute([$key => $value] + $same), 422, "Capturar {$key} a mano", $before)->$key), "Campo del error en {$key}.");
    }
    $expect($execute($same + ['costo_real' => 350]), 200, 'Capturar el costo reenviando los mismos tiempos');
    $expect($execute(['costo_real' => 400]), 200, 'Capturar solo el costo');
    verify($pdo->t['actividades'][$a1]['costo_real'] === 400 && $pdo->t['actividades'][$a1]['horas_reales'] === 2.0, 'Costo manual con horas medidas.');
    $pdo->t['ordenes'][$o1]['test_history'] = [['accion' => 'autorizar', 'created_at' => '2026-12-17 12:00:00']];
    $rated = $activity($o1, 42, ['tarifa_hora' => '10.1250', 'idhistorial_tarifa' => 21]);
    $expect($ordenes->saveExecution($o1, ['actividades' => [['idactividad' => $rated, 'fecha_inicio' => '2026-12-17 08:00:00',
        'fecha_fin' => '2026-12-17 09:00:00', 'captura_manual' => true, 'motivo_captura' => 'Prueba de tarifa', 'horas_reales' => '1.00', 'costo_real' => 999]], 'materiales' => []], $coord), 200, 'Costo automático');
    verify($pdo->t['actividades'][$rated]['costo_real'] === '10.13', 'Half-up y costo calculado');
    $manual = $activity($o1);
    $before = $pdo->t;
    $missingStart = $ordenes->saveExecution($o1, ['actividades' => [['idactividad' => $manual,
        'captura_manual' => true, 'motivo_captura' => 'Prueba', 'fecha_fin' => $same['fecha_fin'], 'horas_reales' => 3]], 'materiales' => []], $coord);
    verify(isset($fail($missingStart, 422, 'Técnico termina sin fecha de inicio', $before)->fecha_inicio),
        'El error debe señalar la fecha de inicio.');
    verify($pdo->t['actividades'][$manual]['fecha_inicio'] === null && $pdo->t['actividades'][$manual]['fecha_fin'] === null,
        'No se guardó el fin de una actividad sin inicio.');
    $fail($ordenes->saveExecution($o1, ['actividades' => [['idactividad' => $manual,
        'fecha_inicio' => $same['fecha_inicio']]], 'materiales' => []], $coord), 422, 'D87 no admite inicio técnico sin motivo', $pdo->t);
    // Actividad histórica previa a D87, con tiempos ya capturados a mano y aún abierta.
    $pdo->t['actividades'][$manual]['fecha_inicio'] = $same['fecha_inicio'];
    $pdo->t['actividades'][$manual]['horas_reales'] = 3;
    verify($pdo->t['actividades'][$manual]['horas_reales'] === 3, 'Horas históricas capturadas a mano.');
    verify(str_contains($bandeja->start($manual, $ana)->message, 'capturados a mano'), 'Mensaje de captura manual.');
    $fail($bandeja->start($manual, $ana), 409, 'Iniciar tramos perdería las horas capturadas a mano', $pdo->t);

    // --- Detalle de la OT ---
    $plan($o1, $a1, 21, '2026-12-17 08:00:00', '2026-12-17 10:00:00');
    $detail = $expect($ordenes->show($o1, $coord), 200, 'Detalle');
    $first = $detail['actividades'][0];
    verify($first['programacion']['tecnicoid'] === 21 && count($first['tramos']) === 6 && $first['tramos'][0]['horas'] === 1.5, 'Programación y tramos en el detalle.');
    $last = end($detail['actividades']);
    verify($last['programacion'] === null && $last['tramos'] === [], 'Actividad sin programación ni tramos.');
    foreach ([[$agendaModel, 'programacion', 'tramos'], [$tramoModel, 'tramos', 'programacion']] as [$model, $missing, $present]) {
        Bitacora::$rows = [];
        $model->fail = true;
        $partial = $expect($ordenes->show($o1, $coord), 200, "Detalle sin {$missing}");
        verify(!array_key_exists($missing, $partial['actividades'][0]) && array_key_exists($present, $partial['actividades'][0]), "Debe faltar solo {$missing}.");
        verify(Bitacora::$rows === [[LogLevel::CRITICAL, ['accion' => "detalle_{$missing}", 'idorden' => $o1]]], "No registró la falla de {$missing}.");
        $strip = fn(array $d): array => ['actividades' => array_map(fn(array $x): array => array_diff_key($x, ['programacion' => 1, 'tramos' => 1]), $d['actividades'])] + $d;
        verify($strip($partial) === $strip($detail), 'El resto del detalle cambió.');
        $model->fail = false;
    }

    // --- Sin srv_005: error claro, registrado y sin cambios ---
    $o6 = $order('autorizada');
    $f1 = $activity($o6);
    $o7 = $order('en_proceso');
    $f2 = $activity($o7, 21, ['fecha_fin' => '2026-12-17 10:00:00', 'horas_reales' => '1.00']);
    $agendaModel->fail = $tramoModel->fail = true;
    $motivo = ['comentario' => 'El cliente canceló el servicio'];
    foreach ([
        'Iniciar' => fn() => $bandeja->start($f1, $ana),
        'Enviar a calidad' => fn() => $flujo->transition($o7, Srv_accionEnum::ENVIAR_CALIDAD, $coord),
        'Cancelar' => fn() => $flujo->cancel($o7, $coord, $motivo),
        'Guardar ejecución' => fn() => $ordenes->saveExecution($o7, ['actividades' => [['idactividad' => $f2, 'costo_real' => 1]], 'materiales' => []], $coord),
        'Tramos por revisar' => fn() => $tramos->close(1, 'Olvidó cerrar', $coord),
    ] as $case => $action) {
        Bitacora::$rows = [];
        $response = $action();
        $fail($response, 503, "{$case} sin srv_005", $pdo->t);
        verify($response->message === 'Falta habilitar la agenda del taller: srv_005', "{$case}: mensaje sin srv_005.");
        verify(count(Bitacora::$rows) === 1 && Bitacora::$rows[0][0] === LogLevel::CRITICAL, "{$case}: no lo registró en el log.");
    }
    $agendaModel->fail = $tramoModel->fail = false;
    foreach ([['usuarios', 1146], ['srv_tra_tramos', 1054]] as [$table, $code]) {
        try { sinTabla($table, $code); } catch (PDOException $e) { verify(!Srv_tallerService::missingAgenda($e), "Confunde otra falla con srv_005: {$table} {$code}."); }
    }

    // --- Bandeja ---
    $pdo->t = array_fill_keys(array_keys($pdo->t), []);
    $at('12:00', '2026-12-17');
    $o5 = $order('en_proceso');
    $wait = $order('autorizada');
    $late = $activity($o5); $today = $activity($o5); $tomorrow = $activity($wait); $none = $activity($o5); $running = $activity($o5);
    $activity($o5, 22); $activity($o5, 21, ['origen' => 'adicional', 'estatus_autorizacion' => 'pendiente']);
    $activity($o5, 21, ['fecha_inicio' => 'x', 'fecha_fin' => 'y', 'horas_reales' => '1.00']);
    $activity($order('cancelada'));
    $plan($o5, $late, 21, '2026-12-16 08:00:00', '2026-12-16 10:00:00');
    $plan($o5, $today, 21, '2026-12-17 23:00:00', '2026-12-18 02:00:00');
    $plan($wait, $tomorrow, 21, '2026-12-18 00:00:00', '2026-12-18 02:00:00');
    $plan($o5, $running, 21, '2026-12-30 08:00:00', '2026-12-30 10:00:00');
    $expect($bandeja->start($running, $ana), 200, 'Iniciar antes de su fecha');
    $at('12:30', '2026-12-17');
    $pdo->t['actividades'][$late]['tarifa_hora'] = '100.0000';
    $pdo->t['actividades'][$late]['salario_neto'] = '9600.00';
    $groups = $expect($bandeja->index($ana), 200, 'Bandeja');
    $ids = array_map(fn(array $rows): array => array_column($rows, 'idactividad'), $groups);
    verify($ids === ['hoy' => [$late, $today, $running], 'proximas' => [$tomorrow], 'sin_fecha' => [$none]], 'Grupos de la bandeja: ' . json_encode($ids));
    verify(array_column($groups['hoy'], 'atrasada') === [true, false, false] && $groups['hoy'][2]['horas_hombre'] === 0.5, 'Atraso o tiempo corriendo.');
    verify($groups['proximas'][0]['acciones'] === ['iniciar'] && $groups['sin_fecha'][0]['acciones'] === ['iniciar'], 'Acciones según el estatus de la OT.');
    verify(!preg_match('/costo|total_|precio/', json_encode($groups)), 'La bandeja expone costos.');
    verify(!preg_match('/"(salario_neto|tarifa_hora)"\s*:/', json_encode($groups)), 'La bandeja expone salarios o tarifas.');
    verify(count($expect($bandeja->index($beto), 200, 'Bandeja de otro técnico')['sin_fecha']) === 1, 'Cada técnico ve lo suyo.');
    $expect($bandeja->index($lector), 200, 'Bandeja de solo lectura');
    $expect($bandeja->index($nadie), 403, 'Bandeja sin permiso');

    // --- Requests y controlador ---
    $controller = function (string $method, array $input, array $arguments, array $user) use ($bandeja): array {
        $_GET = $input;
        $fixture = new BandejaControllerFixture();
        $fixture->request = ['auth_user' => $user];
        (new ReflectionProperty(Controllers\Api\V1\Srv_bandejaController::class, 'bandejaService'))->setValue($fixture, $bandeja);
        ob_start();
        try { $fixture->$method(...$arguments); } catch (SalidaHttp $e) { return json_decode($e->getMessage(), true); } finally { ob_end_clean(); }
        throw new RuntimeException('El controlador no respondió.');
    };
    foreach ([['hold', [], 'motivo'], ['hold', ['motivo' => 'comida'], 'motivo'], ['hold', ['motivo' => 'otro'], 'motivo_detalle'],
        ['hold', ['motivo' => 'otro', 'motivo_detalle' => str_repeat('a', 256)], 'motivo_detalle'], ['pause', ['observaciones' => str_repeat('a', 501)], 'observaciones'],
        ['finish', ['observaciones' => ['x']], 'observaciones']] as [$method, $input, $field]) {
        $response = $controller($method, $input, [$running], $ana);
        verify($response['code'] === 422 && array_keys($response['errors']) === [$field], "Request {$method}: " . json_encode($response));
    }
    verify(count($controller('index', ['tecnicoid' => 22], [], $ana)['data']['hoy']) === 3, 'La bandeja aceptó el técnico del cliente.');
    $response = $controller('pause', ['observaciones' => '  ', 'inicio' => '2020-01-01 00:00:00', 'fin' => '2020-01-01 00:00:00', 'tecnicoid' => 22], [$running], $ana);
    verify($response['code'] === 200 && $pdo->t['tramos'][1]['fin'] === $clock->hora && $pdo->t['tramos'][1]['observaciones'] === null, 'Aceptó una hora del cliente.');
    foreach (['resume' => [], 'hold' => ['motivo' => 'secado'], 'finish' => []] as $method => $input) {
        verify($controller($method, $input, [$running], $ana)['code'] === 200, "Controlador {$method}.");
    }
    verify($controller('start', [], [$none], $ana)['code'] === 200, 'Controlador start.');
    $_GET = [];

    // --- SQL del modelo real ---
    $real = new Srv_bandejaModel();
    $real->activities(21);
    $real->activities(21, 5);
    $real->activities(21, null, 7);
    verify(str_contains(end(Mysql::$queries)[0], 'a.idorden = ?') && end(Mysql::$queries)[1] === ['rechazar_calidad', 'autorizada', 'en_proceso', 'adicional_por_autorizar', 21, 21, 7], 'Descarga acota actividades propias a la OT solicitada');
    $real->latestQualityRejection(7);
    verify(str_contains(end(Mysql::$queries)[0], 'ORDER BY i.intento DESC, i.idinspeccion DESC LIMIT 1'), 'Consulta último dictamen de calidad, incluido aprobado');
    $real->rejectionEvidence(7, 5);
    verify(str_contains(end(Mysql::$queries)[0], 'idinspeccion = ?') && str_contains(end(Mysql::$queries)[0], 'idactividad IS NULL') && end(Mysql::$queries)[1] === [7, 5], 'Evidencias limitadas al dictamen y OT');
    $sql = implode("\n", array_column(Mysql::$queries, 0));
    verify(!preg_match('/NOW\(|CURRENT_|CURDATE|costo|total_/i', $sql), 'La consulta usa el reloj de MySQL o lee costos.');
    if (isset($argv[1])) { file_put_contents($argv[1], json_encode(Mysql::$queries, JSON_UNESCAPED_UNICODE)); }

    // D87: coordinador cierra el ciclo y conserva el estimado autorizado.
    $at('18:00', '2026-12-23');
    $manualOrder = $order('autorizada');
    $pdo->t['ordenes'][$manualOrder]['test_history'] = [['accion' => 'autorizar', 'created_at' => '2026-12-23 14:00:00']];
    $manualTech = ['id' => 41] + $ana;
    $manualAct = $activity($manualOrder, 41, ['tarifa_hora' => '10.1250']);
    $manualPayload = ['captura_manual' => true, 'fecha_inicio' => '2026-12-23 09:00:00',
        'fecha_fin' => '2026-12-23 10:00:00', 'motivo_captura' => 'Registro tardío'];
    $capture = fn(int $ot, int $act, array $data, array $actor = []) => $ordenes->saveExecution($ot,
        ['actividades' => [['idactividad' => $act] + $data], 'materiales' => []], $actor ?: $coord);
    $fail($capture($manualOrder, $manualAct, ['motivo_captura' => ''] + $manualPayload), 422, 'D87 motivo obligatorio', $pdo->t);
    $withoutReason = array_diff_key($manualPayload, ['motivo_captura' => true]);
    $fail($capture($manualOrder, $manualAct, $withoutReason), 422, 'D87 técnico sin motivo', $pdo->t);
    $inactiveAct = $activity($manualOrder, 31, ['tarifa_hora' => '10.1250']);
    $fail($capture($manualOrder, $inactiveAct, $manualPayload), 409, 'D87 tarifa vigente obligatoria aun con tarifa congelada', $pdo->t);
    $fail($capture($manualOrder, $manualAct, ['fecha_fin' => '2026-12-24 10:00:00'] + $manualPayload), 422, 'D87 fin futuro', $pdo->t);
    $fail($capture($manualOrder, $manualAct, ['fecha_inicio' => '2026-12-23 07:00:00'] + $manualPayload), 422, 'D87 antes de autorizar', $pdo->t);
    $fail($capture($manualOrder, $manualAct, $manualPayload, $ana), 403, 'D87 sin permiso', $pdo->t);
    $fail($capture($manualOrder, $manualAct, $manualPayload, ['plantaid' => 99] + $coord), 404, 'D87 otra planta', $pdo->t);
    $expect($capture($manualOrder, $manualAct, $manualPayload), 200, 'D87 captura válida');
    $saved = $pdo->t['actividades'][$manualAct];
    verify($saved['fecha_fin'] === $manualPayload['fecha_fin'] && $saved['horas_reales'] === 1.0
        && $saved['costo_real'] === '10.13' && $saved['costo_estimado'] === '10.00', 'D87 costo y fechas.');
    verify($pdo->t['ordenes'][$manualOrder]['estatus'] === 'en_proceso', 'D87 inicio efectivo.');
    verify(count(array_filter($pdo->t['historial'], fn($h) => $h['idorden'] === $manualOrder && $h['accion'] === 'iniciar')) === 1, 'D87 transición única.');
    $groups = $expect($bandeja->index($manualTech), 200, 'D87 bandeja');
    verify(!in_array($manualAct, array_column(array_merge(...array_values($groups)), 'idactividad')), 'D87 terminada desaparece.');
    $fail($capture($manualOrder, $manualAct, $manualPayload), 409, 'D87 ya terminada', $pdo->t);
    $otherOrder = $order('en_proceso');
    $pdo->t['ordenes'][$otherOrder]['test_history'] = $pdo->t['ordenes'][$manualOrder]['test_history'];
    $otherAct = $activity($otherOrder, 41, ['tarifa_hora' => '10.1250']);
    $fail($capture($otherOrder, $otherAct, $manualPayload), 409, 'D87 traslape otra OT', $pdo->t);
    $at('11:00', '2026-12-23');
    $expect($bandeja->start($otherAct, $manualTech), 200, 'D87 tramo abierto');
    $fail($capture($otherOrder, $otherAct, $manualPayload), 409, 'D87 no captura con tramo abierto', $pdo->t);
    $expect($bandeja->finish($otherAct, [], $manualTech), 200, 'D87 cierra tramo de prueba');
    $pdo->t['ordenes'][$manualOrder]['ciclo'] = 2;
    $pdo->t['ordenes'][$manualOrder]['test_history'][] = ['accion' => 'rechazar_calidad', 'created_at' => '2026-12-23 17:00:00'];
    $bandejaModel->rejections[$manualOrder] = ['idinspeccion' => 99, 'intento' => 2, 'observaciones' => 'Corregir',
        'usuario' => 'Calidad', 'created_at' => '2026-12-23 17:00:00', 'respuestas' => '[]'];
    $groups = $expect($bandeja->index($manualTech), 200, 'D87 reproceso antes de capturar');
    $mine = array_column(array_merge(...array_values($groups)), null, 'idactividad');
    verify(isset($mine[$manualAct]['rechazo_calidad']), 'D87 reproceso conserva rechazo antes de terminar.');
    $at('15:00', '2026-12-23');
    $expect($capture($manualOrder, $manualAct, ['fecha_inicio' => '2026-12-23 12:00:00',
        'fecha_fin' => '2026-12-23 13:00:00'] + $manualPayload), 200, 'D87 reproceso manual');
    $groups = $expect($bandeja->index($manualTech), 200, 'D87 reproceso terminado');
    verify(!in_array($manualAct, array_column(array_merge(...array_values($groups)), 'idactividad'))
        && $tramoModel->totals($manualAct, 2)['tramos'] === 1, 'D87 ciclo cerrado y rechazo fuera de Bandeja.');
    $externalOrder = $order('autorizada');
    $pdo->t['ordenes'][$externalOrder]['test_history'] = [['accion' => 'autorizar', 'created_at' => '2026-12-23 14:00:00']];
    $externalAct = $activity($externalOrder, null, ['tipo_ejecutor' => 'proveedor']);
    $fail($capture($externalOrder, $externalAct, ['motivo_captura' => str_repeat('a', 401)] + $manualPayload), 422,
        'D87 proveedor motivo demasiado largo', $pdo->t);
    $expect($capture($externalOrder, $externalAct, $withoutReason), 200, 'D87 captura proveedor sin motivo');
    verify($pdo->t['ordenes'][$externalOrder]['estatus'] === 'en_proceso'
        && $pdo->t['actividades'][$externalAct]['fecha_fin'] === $manualPayload['fecha_fin']
        && !$tramoModel->byOrder($externalOrder), 'D87 proveedor sin tramo y con transición.');
    verify(!str_contains($pdo->t['actividades'][$externalAct]['observaciones'], 'Motivo:'), 'D87 proveedor sin motivo conserva autor.');
    $externalWithReason = $activity($externalOrder, null, ['tipo_ejecutor' => 'proveedor']);
    $expect($capture($externalOrder, $externalWithReason, $manualPayload), 200, 'D87 captura proveedor con motivo');
    verify(str_contains($pdo->t['actividades'][$externalWithReason]['observaciones'], 'Registro tardío')
        && (bool)array_filter($pdo->t['audit'], fn($entry) => str_contains($entry[3] ?? '', 'Registro tardío')
            && str_contains($entry[3] ?? '', "Actividad {$externalWithReason}:")), 'D87 motivo opcional en observaciones y auditoría.');
    $pdo->t = array_fill_keys(array_keys($pdo->t), []);
    $at('08:00', '2026-12-24');
    $heOrder = $order('en_proceso');
    $pdo->t['ordenes'][$heOrder]['test_history'] = [['accion' => 'autorizar', 'created_at' => '2026-12-23 14:00:00']];
    $heActivity = $activity($heOrder, 21, ['tarifa_hora' => '100.0000']);
    $expect($bandeja->start($heActivity, $ana), 200, 'HE-05 iniciar');
    $at('16:30', '2026-12-24');
    $switched = $expect($bandeja->switchToOvertime($heActivity, $ana), 200, 'HE-05 pasar a extra');
    [$normal, $extra] = $switched['actividad']['tramos'];
    verify($normal['fin'] === $extra['inicio'] && $extra['estatus_extra'] === 'pendiente'
        && $extra['fin'] === null && !isset($extra['factor_extra']), 'HE-05 cambio sin hueco ni importes');
    $fail($bandeja->switchToOvertime($heActivity, $ana), 409, 'Repetir cambio', $pdo->t);
    $at('18:00', '2026-12-24');
    $cut = ['id_normal' => $normal['idtramo'], 'id_extra' => $extra['idtramo'], 'corte' => '2026-12-24 16:00:00'];
    $fail($bandeja->finish($heActivity, ['cortes' => [['corte' => '2026-12-24 18:00:00'] + $cut]], $ana), 422,
        'HE-05 corte fuera del intervalo revierte el cierre', $pdo->t);
    $expect($bandeja->finish($heActivity, ['cortes' => [$cut]], $ana), 200, 'HE-05 corte');
    [$normal, $extra] = $tramoModel->forActivity($heActivity);
    verify($normal['inicio_vigente'] === '2026-12-24 08:00:00' && $normal['fin_vigente'] === $cut['corte']
        && $extra['inicio_vigente'] === $cut['corte'] && $extra['fin_vigente'] === $clock->hora
        && $extra['estatus_extra'] === 'pendiente' && $pdo->t['actividades'][$heActivity]['horas_reales'] === 10.0
        && $pdo->t['actividades'][$heActivity]['costo_real'] === '1000.00', 'HE-02 y HE-05 costo normal y total conservado');

    $heRemove = $activity($heOrder, 21, ['tarifa_hora' => '100.0000']);
    $at('08:00', '2026-12-25');
    $expect($bandeja->start($heRemove, $ana, ['es_extra' => true]), 200, 'HE-04 inicio extra');
    $at('09:00', '2026-12-25');
    $expect($bandeja->pause($heRemove, [], $ana), 200, 'Pausa');
    $at('10:00', '2026-12-25');
    $resumed = $expect($bandeja->resume($heRemove, ['es_extra' => true], $ana), 200, 'Reanudar extra');
    $marks = array_map(fn($t) => ['idtramo' => $t['idtramo'], 'es_extra' => false], $resumed['actividad']['tramos']);
    $at('11:00', '2026-12-25');
    $fail($bandeja->finish($heRemove, ['marcas' => [['idtramo' => $extra['idtramo'], 'es_extra' => false]]], $ana),
        422, 'Marca de otra actividad', $pdo->t);
    $expect($bandeja->finish($heRemove, ['marcas' => $marks], $ana), 200, 'HE-04 quitar marca');
    foreach ($marks as $mark) {
        $row = $tramoModel->find($mark['idtramo']);
        verify($row['es_extra'] && !$row['es_extra_vigente'] && $row['estatus_extra'] === null, 'HE-04 marca vigente');
    }

    $at('18:00', '2026-12-26');
    $heCorrection = $activity($heOrder, 22, ['tarifa_hora' => '100.0000']);
    $interval = ['fecha_inicio' => '2026-12-26 08:00:00', 'fecha_fin' => '2026-12-26 17:30:00'] + $manualPayload;
    $expect($capture($heOrder, $heCorrection, $interval), 200, 'HE-08 tramo inicial');
    $id = $tramoModel->forActivity($heCorrection)[0]['idtramo'];
    $_POST = ['inicio' => $interval['fecha_inicio'], 'fin' => $clock->hora, 'extra_desde' => '16:00', 'motivo' => 'Ajuste de jornada'];
    $request = new Requests\Srv_agenda\CorreccionRequest();
    $request->validate();
    $fail($tramos->correct($id, $request->all(), ['id' => 22] + $coord), 403, 'HE-13 corrección propia', $pdo->t);
    $fail($tramos->correct($id, ['extra_desde' => '18:00'] + $request->all(), $coord), 422, 'HE-08 corte inválido', $pdo->t);
    $expect($tramos->correct($id, $request->all(), $coord), 200, 'HE-08 corregir y dividir');
    [$normal, $extra] = $tramoModel->forActivity($heCorrection);
    verify($normal['fin'] === $interval['fecha_fin'] && $normal['fin_vigente'] === '2026-12-26 16:00:00'
        && $extra['inicio'] === $normal['fin_vigente'] && $extra['fin'] === $clock->hora
        && $extra['estatus_extra'] === 'aprobada' && $extra['factor_extra'] === '2.00'
        && $extra['origen_extra'] === 'coordinador' && $extra['extra_resuelto_por'] === 7
        && $pdo->t['actividades'][$heCorrection]['costo_real'] === '1200.00', 'HE-08 dos horas aprobadas y factor congelado');
    $pdo->t['factor'] = '3.00';
    $heAppend = $activity($heOrder, 21, ['tarifa_hora' => '100.0000']);
    $expect($capture($heOrder, $heAppend, ['fecha_fin' => $normal['fin_vigente']] + $interval), 200, 'HE-12 normal');
    $append = ['fecha_inicio' => $normal['fin_vigente'], 'fecha_fin' => $clock->hora, 'es_extra' => true] + $interval;
    $_POST = ['actividades' => [['idactividad' => $heAppend] + $append], 'materiales' => []];
    $request = new Requests\Srv_ordenes\StoreExecutionRequest();
    $request->validate();
    $fail($capture($heOrder, $heAppend, $append, ['id' => 21] + $coord), 403, 'HE-13 captura propia', $pdo->t);
    $fail($capture($heOrder, $heAppend, $append, ['plantaid' => 99] + $coord), 403, 'HE-12 captura de otra planta', $pdo->t);
    $expect($ordenes->saveExecution($heOrder, $request->all(), $coord), 200, 'HE-12 agregar extra');
    $fail($capture($heOrder, $heAppend, $append), 422, 'HE-12 traslape', $pdo->t);
    $added = $tramoModel->forActivity($heAppend)[1];
    verify($added['factor_extra'] === '3.00' && $added['estatus_extra'] === 'aprobada'
        && $added['origen_extra'] === 'coordinador' && $pdo->t['actividades'][$heAppend]['costo_real'] === '1400.00',
        'HE-12 extra aprobado con factor actual');
    $expect($capture($heOrder, $heAppend, ['observaciones' => 'Revisada']), 200, 'Guardar observaciones');
    verify($pdo->t['actividades'][$heAppend]['costo_real'] === '1400.00', 'Conservar costo medido');
    $heSplit = $activity($heOrder, 32, ['tarifa_hora' => '100.0000']);
    $expect($capture($heOrder, $heSplit, ['fecha_fin' => $clock->hora, 'extra_desde' => '16:00'] + $interval),
        200, 'HE-12 captura con corte');
    [$normal, $extra] = $tramoModel->forActivity($heSplit);
    verify(!$normal['es_extra_vigente'] && $normal['fin_vigente'] === $extra['inicio_vigente']
        && $extra['estatus_extra'] === 'aprobada' && $pdo->t['actividades'][$heSplit]['costo_real'] === '1400.00',
        'O6 divide el intervalo y congela el factor actual');
    $_POST = ['decision' => 'aprobar', 'comentario' => 'Trabajo verificado'];
    $request = new Requests\Srv_agenda\DecisionExtraRequest();
    $request->validate();
    $approval = $request->all();
    foreach ([
        [['plantaid' => 99] + $ana, 'Necesitas permiso de Agenda para registrar o aprobar horas extra.'],
        [['plantaid' => 99, 'id' => 21] + $coord, 'La OT pertenece a otra planta.'],
        [['id' => 21] + $coord, 'No puedes registrar ni aprobar horas extra de tus propios tramos.'],
    ] as [$actor, $message]) {
        $before = $pdo->t;
        foreach ([
            $tramos->decideOvertime($heActivity, $approval, $actor),
            $tramos->correct($added['idtramo'], ['es_extra' => true, 'inicio' => $added['inicio'],
                'fin' => $added['fin'], 'motivo' => 'Ajuste de jornada'], $actor),
            $capture($heOrder, $heAppend, $append, $actor),
        ] as $response) {
            verify($response->code === 403 && $response->message === $message && $pdo->t === $before,
                'D89: prioridad del mensaje de autorización y operación sin cambios');
        }
    }
    $fail($tramos->decideOvertime(9999, $approval, $coord), 404, 'Actividad inexistente', $pdo->t);
    $pdo->t['ordenes'][$heOrder]['estatus'] = 'liberada';
    $fail($flujo->close($heOrder, $coord), 409, 'HE-07 cierre pendiente', $pdo->t);
    $pdo->t['factor'] = '2.00';
    $expect($tramos->decideOvertime($heActivity, $approval, $coord), 200, 'HE-01 aprobar actividad terminada');
    $approved = $tramoModel->forActivity($heActivity)[1];
    verify($approved['estatus_extra'] === 'aprobada' && $approved['factor_extra'] === '2.00'
        && $approved['origen_extra'] === 'tecnico' && $pdo->t['actividades'][$heActivity]['costo_real'] === '1200.00',
        'HE-01 8 normales y 2 aprobadas');
    $fail($tramos->decideOvertime($heActivity, $approval, $coord), 409, 'Dictamen repetido', $pdo->t);
    $pdo->t['factor'] = '3.00';
    $pdo->beginTransaction();
    $tiempos->refresh($heOrder, $heActivity, 7);
    $pdo->commit();
    verify($pdo->t['actividades'][$heActivity]['costo_real'] === '1200.00', 'HE-09 factor congelado tras cambio');
    $reads = $timeRates->factorReads;
    $expect($tramos->correct($approved['idtramo'], ['inicio' => $approved['inicio_vigente'],
        'fin' => '2026-12-24 17:30:00', 'motivo' => 'Ajustar la salida'], $coord), 200, 'HE-09 corregir solo el horario');
    $corrected = $tramoModel->find($approved['idtramo']);
    verify($corrected['estatus_extra'] === 'aprobada' && $corrected['factor_extra'] === '2.00'
        && $timeRates->factorReads === $reads && $pdo->t['actividades'][$heActivity]['costo_real'] === '1100.00',
        'HE-09 la corrección conserva el factor aprobado sin consultar el vigente');
    $pdo->t['ordenes'][$heOrder]['estatus'] = 'en_proceso';
    $protected = $activity($heOrder, 21, ['tarifa_hora' => '100.0000']);
    $at('08:00', '2026-12-27');
    $expect($bandeja->start($protected, $ana), 200, 'Iniciar jornada');
    $at('10:00', '2026-12-27');
    $expect($bandeja->pause($protected, [], $ana), 200, 'Pausar antes de corregir');
    $work = $tramoModel->forActivity($protected)[0];
    $expect($tramos->correct($work['idtramo'], ['inicio' => $work['inicio'], 'fin' => $work['fin'],
        'extra_desde' => '09:00', 'motivo' => 'Autorizar la última hora'], $coord), 200, 'Corte del coordinador');
    $coordinatorExtra = array_column($tramoModel->forActivity($protected), null, 'origen_extra')['coordinador'];
    $groups = $expect($bandeja->index($ana), 200, 'Bandeja para revisar la marca del coordinador');
    $tasks = array_column(array_merge(...array_values($groups)), null, 'idactividad');
    $visible = array_column($tasks[$protected]['tramos'], null, 'idtramo')[$coordinatorExtra['idtramo']];
    verify($visible['origen_extra'] === 'coordinador' && $visible['es_extra']
        && !isset($visible['factor_extra']), 'Bandeja identifica la marca del coordinador sin mostrar el factor');
    $fail($bandeja->finish($protected, ['marcas' => [['idtramo' => $coordinatorExtra['idtramo'], 'es_extra' => false]]], $ana),
        422, 'El técnico no puede quitar la marca del coordinador', $pdo->t);
    $fail($bandeja->finish($protected, ['cortes' => [['id_normal' => $work['idtramo'],
        'id_extra' => $coordinatorExtra['idtramo'], 'corte' => '2026-12-27 08:30:00']]], $ana),
        422, 'El técnico no puede mover el corte del coordinador', $pdo->t);
    $expect($bandeja->finish($protected, [], $ana), 200, 'Terminar sin cambiar el tramo del coordinador');
    $rejectActivity = $activity($heOrder, 22, ['tarifa_hora' => '100.0000']);
    $at('08:00', '2026-12-27');
    $expect($bandeja->start($rejectActivity, $beto, ['es_extra' => true]), 200, 'HE-03 extra');
    $fail($tramos->decideOvertime($rejectActivity, $approval, $coord), 409, 'Extra abierto', $pdo->t);
    $at('09:00', '2026-12-27');
    $expect($bandeja->pause($rejectActivity, [], $beto), 200, 'HE-03 pausa');
    $at('10:00', '2026-12-27');
    $expect($bandeja->resume($rejectActivity, ['es_extra' => true], $beto), 200, 'HE-03 segunda extra');
    $at('11:00', '2026-12-27');
    $expect($bandeja->finish($rejectActivity, [], $beto), 200, 'HE-03 terminar');
    $rejected = $expect($tramos->decideOvertime($rejectActivity, ['decision' => 'rechazar', 'comentario' => 'Sin autorización'], $coord),
        200, 'HE-03 rechazo por actividad');
    verify($rejected['tramos'] === 2 && $pdo->t['actividades'][$rejectActivity]['costo_real'] === '200.00'
        && count(array_filter($pdo->t['audit'], fn($entry) => str_contains($entry[3], 'Sin autorización'))) === 2,
        'HE-03 tarifa normal y auditoría por tramo');
    $pdo->t['ordenes'][$heOrder]['estatus'] = 'finalizada';
    $fail($tramos->decideOvertime($heActivity, $approval, $coord), 409, 'OT cerrada', $pdo->t);
    $realModel->pendingOvertime($heActivity);
    [$sql, $params] = end(Mysql::$queries);
    verify($params === [$heActivity] && str_contains($sql, 'FOR UPDATE') && str_contains($sql, 'COALESCE(c.es_extra_nuevo, t.es_extra)'),
        'Dictamen bloquea todas las marcas vigentes');
    $_POST = [];
    echo "OK: bandeja, tiempos e integración con la OT, {$checks} comprobaciones; sin BD.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . ' (' . basename($exception->getFile()) . ':' . $exception->getLine() . ")\n");
    exit(1);
}
