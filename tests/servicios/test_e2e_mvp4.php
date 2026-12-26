<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (getenv('SRV_E2E') !== '1') {
    fwrite(STDERR, "Abortado: ejecuta con SRV_E2E=1 para habilitar la prueba E2E local.\n");
    exit(1);
}

final class E2eFailure extends RuntimeException {}

/** Mantiene una sola conexión MySQL; los commits de los servicios liberan un savepoint. */
final class E2eMvp4PDO extends PDO
{
    private bool $active = false;
    public array $lockingQueries = [];

    public function __construct(private PDO $real) {}

    private function requireOuter(): void
    {
        if (!$this->real->inTransaction()) {
            throw new E2eFailure('Se perdió la transacción exterior.');
        }
    }

    public function beginTransaction(): bool
    {
        $this->requireOuter();
        if ($this->active) {
            throw new E2eFailure('Transacción de servicio anidada.');
        }
        $this->real->exec('SAVEPOINT mvp4_service');
        $this->active = true;
        return true;
    }

    public function commit(): bool
    {
        $this->requireOuter();
        if (!$this->active) {
            throw new E2eFailure('Commit de servicio sin savepoint.');
        }
        $this->real->exec('RELEASE SAVEPOINT mvp4_service');
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->requireOuter();
        if (!$this->active) {
            throw new E2eFailure('Rollback de servicio sin savepoint.');
        }
        $this->real->exec('ROLLBACK TO SAVEPOINT mvp4_service');
        $this->real->exec('RELEASE SAVEPOINT mvp4_service');
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->active && $this->real->inTransaction();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->requireOuter();
        $query = trim($query);
        if (preg_match('/\bFOR UPDATE\b/i', $query)) $this->lockingQueries[] = $query;
        // Las consultas de los modelos acotan sus fixtures; limita también las listas sin LIMIT.
        $readOnlyBalance = preg_match('/^WITH orders_in_scope AS\s*\(/i', $query)
            && !str_contains($query, ';')
            && !preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|CREATE|TRUNCATE|INTO)\b/i', $query);
        if (preg_match('/^SELECT\b/i', $query) || $readOnlyBalance) {
            if (!preg_match('/\bLIMIT\s+\d+(?:\s+OFFSET\s+\d+)?(?:\s+FOR (?:UPDATE|SHARE))?\s*$/i', $query)) {
                if (preg_match('/\s+FOR (UPDATE|SHARE)$/i', $query)) {
                    $query = preg_replace('/\s+FOR (UPDATE|SHARE)$/i', ' LIMIT 5000 FOR $1', $query);
                } else {
                    $query .= ' LIMIT 5000';
                }
            }
        } elseif (!preg_match('/^(INSERT|UPDATE)\b/i', $query)) {
            throw new E2eFailure('Sentencia no admitida dentro del fixture.');
        } elseif (preg_match('/\bprv_\w+\b/i', $query)) {
            throw new E2eFailure('El maestro de proveedores es de solo lectura.');
        }
        return $this->real->prepare($query, $options);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->real->lastInsertId($name);
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->real->setAttribute($attribute, $value);
    }

    public function getAttribute(int $attribute): mixed
    {
        return $this->real->getAttribute($attribute);
    }
}

function one(PDO $db, string $sql, array $params = []): array|false
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetch(PDO::FETCH_ASSOC);
}

function insertFixture(PDO $db, string $sql, array $params): int
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    $id = (int)$db->lastInsertId();
    check($id > 0, 'No se obtuvo el ID de un fixture.');
    return $id;
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new E2eFailure($message);
    }
}

function expect(ServiceResponse $response, int $code, string $case): mixed
{
    check($response->code === $code && $response->success === ($code < 400),
        $case . ': esperado ' . $code . ', recibido ' . $response->code);
    return $response->data;
}

/** No devuelve filas de negocio; verifica motores y cuenta todas las tablas del alcance. */
function counts(PDO $db): array
{
    $statement = $db->prepare(
        "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
           AND (LEFT(TABLE_NAME, 4) = 'srv_' OR TABLE_NAME IN ('log_audit', 'usuarios', 'rol', 'permisos', 'modulo',
               'prv_cat_proveedores', 'prv_rel_proveedores_plantas', 'prv_det_contactos', 'prv_det_direcciones'))
         ORDER BY TABLE_NAME LIMIT 1000"
    );
    $statement->execute();
    $tables = $statement->fetchAll(PDO::FETCH_ASSOC);
    check(count($tables) < 1000, 'El inventario de tablas excede el límite de la prueba.');
    $result = [];
    foreach ($tables as $row) {
        $table = $row['TABLE_NAME'];
        check(preg_match('/^[a-zA-Z0-9_]+$/D', $table) === 1, 'Nombre de tabla inesperado.');
        check($row['ENGINE'] === 'InnoDB', 'Tabla sin rollback transaccional: ' . $table);
        $result[$table] = (int)one($db, "SELECT COUNT(*) AS n FROM `{$table}` LIMIT 1")['n'];
    }
    foreach (['usuarios', 'rol', 'permisos', 'modulo', 'log_audit', 'srv_tra_ordenes', 'srv_cat_tarifas_tecnico'] as $required) {
        check(array_key_exists($required, $result), 'Falta tabla de prueba: ' . $required);
    }
    return $result;
}

function run3a(PDO $db): array
{
    // Las clases conservan la lógica productiva. Solo sustituyen el log a disco y el reloj.
    $clock = new E2eClock();
    $policy = new Srv_permisosService();
    $orders = new Srv_ordenModel();
    $scope = new Srv_alcanceModel();
    $agendaModel = new Srv_agendaModel();
    $ratesModel = new Srv_tarifaModel();
    $rates = new E2eRates($ratesModel, $policy);
    $agenda = new E2eAgenda($agendaModel, $orders, $scope, null, null, $policy, $clock, $rates);
    $flow = new E2eFlow($orders, $scope, null, null, $policy, null, null, $agendaModel, null, $clock, $rates);
    $work = new E2eBandeja(null, null, $orders, null, $policy, $clock, $flow);

    $nonce = bin2hex(random_bytes(6));
    $plant = one($db, 'SELECT plantaid FROM usuarios WHERE status = 1 AND plantaid > 0 LIMIT 1');
    check($plant !== false, 'No existe una planta local para los fixtures.');
    $plantId = (int)$plant['plantaid'];
    $role = insertFixture($db, 'INSERT INTO rol (nombrerol, descripcion, status) VALUES (?, ?, 1)',
        ['E2E MVP4 ' . $nonce, 'Rol temporal ficticio']);
    check(RoleEnum::tryFrom($role) === null, 'El rol temporal coincide con un rol reservado.');
    foreach ([SRV_ORDENES, SRV_AGENDA, SRV_BANDEJA, SRV_TARIFAS] as $module) {
        insertFixture($db, 'INSERT INTO permisos (rolid, moduloid, r, w, u, d) VALUES (?, ?, 1, 1, 1, 1)', [$role, $module]);
    }

    $users = [];
    foreach (['A', 'B', 'C'] as $label) {
        $id = insertFixture($db, 'INSERT INTO usuarios
            (nombres, apellidos, telefono, email_user, password, rolid, status, plantaid,
             avatar_seed, avatar_gender, avatar_options, avatar_updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)', [
            'E2E ' . $label, 'Ficticio ' . $nonce, random_int(1000000000, 9999999999),
            "e2e-{$nonce}-{$label}@example.invalid", password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT),
            $role, $plantId, 'e2e', 'neutral', '{}', '2026-01-01',
        ]);
        $users[$label] = ['id' => $id, 'rolid' => $role, 'plantaid' => $plantId];
    }
    $actor = $users['A'];
    $period = one($db, "SELECT idperiodo, horas FROM srv_cat_periodos_salario WHERE clave = 'quincenal' AND estado = 2 LIMIT 1");
    check($period !== false && (float)$period['horas'] === 96.0, 'El periodo quincenal local debe tener 96 horas.');
    foreach (['A' => '9600.00', 'B' => '12000.00'] as $label => $salary) {
        $technician = $users[$label]['id'];
        expect($rates->save($technician, ['idperiodo' => (int)$period['idperiodo'], 'salario_neto' => $salary], $actor, true), 201, 'Alta de tarifa ficticia');
    }
    check($ratesModel->find($users['A']['id'])['tarifa_hora'] === '100.0000', 'Tarifa ficticia A incorrecta.');
    check($ratesModel->find($users['B']['id'])['tarifa_hora'] === '125.0000', 'Tarifa ficticia B incorrecta.');
    check($ratesModel->find($users['C']['id']) === false, 'El técnico C debe carecer de salario.');

    $makeOrder = function () use ($orders, $scope, $actor, $plantId, $nonce): array {
        static $sequence = 0;
        $sequence++;
        $id = (int)$orders->insert([
            'vin' => str_pad(strtoupper($nonce) . $sequence, 17, 'X'),
            'tipo_servicio' => 'mecanica',
            'config_servicio' => json_encode(['version' => 2, 'clave' => 'mecanica',
                'nombre' => 'E2E', 'campos' => [], 'checklist_inicial' => [], 'checklist' => []], JSON_THROW_ON_ERROR),
            'estatus' => Srv_estatusEnum::POR_AUTORIZAR, 'plantaid' => $plantId, 'usuarioid' => $actor['id'],
            'created_by' => $actor['id'], 'fecha_compromiso' => '2099-01-02',
            'descripcion_solicitud' => 'Fixture MVP4 ' . $nonce,
        ]);
        check($id > 0 && $orders->setFolio($id, 'E2E-' . $nonce . '-' . $sequence, $actor['id']), 'No se creó la OT ficticia.');
        $activity = $scope->insertActivity($id, [
            'origen' => 'original', 'descripcion' => 'Trabajo ficticio', 'horas_estimadas' => '2.00',
            'costo_estimado' => '50.00',
        ], $actor['id']);
        check($activity > 0 && $orders->updateTotals($id, 50.0, null, $actor['id']), 'No se creó el alcance ficticio.');
        return [$id, $activity];
    };
    $slot = fn(int $activity, int $technician): array => [
        'idactividad' => $activity, 'tecnicoid' => $technician, 'inicio' => '2099-01-01 08:00:00',
        'fin' => '2099-01-01 10:00:00', 'motivo' => 'Reprogramación de prueba MVP4',
    ];
    $assertEstimate = function (int $id, int $activity, string $expected, string $rate) use ($orders, $scope, $db): array {
        $row = $scope->getActivity($id, $activity);
        check($row !== false && $row['costo_estimado'] === $expected && $orders->get($id)['total_estimado'] === $expected,
            'El estimado de actividad y OT no coincide.');
        check($row['tarifa_hora'] === $rate && (int)$row['idhistorial_tarifa'] > 0 && $row['tarifa_asignada_at'] !== null,
            'La tarifa no quedó congelada correctamente.');
        $history = one($db, 'SELECT tecnicoid, tarifa_hora FROM srv_tra_tarifas_historial WHERE idhistorial_tarifa = ? LIMIT 1',
            [(int)$row['idhistorial_tarifa']]);
        check($history !== false && (int)$history['tecnicoid'] === (int)$row['tecnicoid']
            && $history['tarifa_hora'] === $rate, 'La tarifa no corresponde a su versión histórica.');
        return $row;
    };

    [$id, $activity] = $makeOrder();
    $a = $users['A']['id'];
    $b = $users['B']['id'];
    $c = $users['C']['id'];
    $reservation = expect($agenda->store($slot($activity, $a), $actor), 201, '3a-01')['programacion']['idprogramacion'];
    $assertEstimate($id, $activity, '200.00', '100.0000');
    echo "OK 3a-01: estimado y tarifa antes de autorizar.\n";

    $reservation = expect($agenda->update($reservation, $slot($activity, $b), $actor), 200, '3a-02')['programacion']['idprogramacion'];
    $assertEstimate($id, $activity, '250.00', '125.0000');
    echo "OK 3a-02: reasignación previa recalcula actividad y OT.\n";

    expect($flow->approve($id, $actor), 200, 'Autorizar OT');
    $reservation = expect($agenda->update($reservation, $slot($activity, $a), $actor), 200, '3a-03')['programacion']['idprogramacion'];
    $assertEstimate($id, $activity, '250.00', '100.0000');
    check($orders->get($id)['estatus'] === 'autorizada', 'La programación no inicia la OT');
    echo "OK 3a-03: estimado autorizado conservado.\n";

    $clock->time = '2099-01-01 08:00:00';
    expect($work->start($activity, $actor), 200, 'Iniciar tramo real');
    check($orders->get($id)['estatus'] === 'en_proceso', 'Primer tramo inicia la OT');
    $clock->time = '2099-01-01 09:00:00';
    expect($work->pause($activity, [], $actor), 200, 'Cerrar tramo de trabajo');
    check($scope->getActivity($id, $activity)['costo_real'] === '100.00', 'Costo real por tramo incorrecto.');
    $blocked = $agenda->update($reservation, $slot($activity, $b), $actor);
    expect($blocked, 409, '3a-04');
    check(str_contains($blocked->message, 'trabajo registrado'), 'El 409 no corresponde al trabajo registrado.');
    check($agendaModel->activeByActivity($activity)['idprogramacion'] == $reservation,
        'La reasignación rechazada cambió la reserva.');
    check((int)$scope->getActivity($id, $activity)['tecnicoid'] === $a, 'La reasignación rechazada cambió técnico.');
    echo "OK 3a-04: trabajo registrado impide reasignar; costo real automático.\n";

    [$id2, $act2] = $makeOrder();
    $conflict = expect($agenda->store($slot($act2, $a), $actor), 409, 'Empalme previo a cancelar');
    check(in_array($reservation, array_column($conflict['empalmes'] ?? [], 'idprogramacion')), 'No se detectó la reserva previa a cancelar.');
    expect($flow->cancel($id, $actor, ['comentario' => 'Cancelación ficticia MVP4']), 200, 'Cancelar OT');
    check($agendaModel->activeByActivity($activity) === false && (int)$agendaModel->find($reservation)['estado'] === 1,
        'La cancelación dejó una reserva vigente.');
    $res2 = expect($agenda->store($slot($act2, $a), $actor), 201, 'Reutilizar horario cancelado')['programacion']['idprogramacion'];
    [$id3, $act3] = $makeOrder();
    $conflict = expect($agenda->store($slot($act3, $a), $actor), 409, 'Empalme previo al rechazo');
    check(in_array($res2, array_column($conflict['empalmes'] ?? [], 'idprogramacion')), 'No se detectó la reserva previa al rechazo.');
    expect($flow->reject($id2, $actor, ['comentario' => 'Rechazo ficticio MVP4']), 200, 'Rechazar OT');
    check($agendaModel->activeByActivity($act2) === false && (int)$agendaModel->find($res2)['estado'] === 1,
        'El rechazo dejó una reserva vigente.');
    echo "OK 3a-05: cancelación y rechazo liberan horarios.\n";

    $missing = $agenda->store($slot($act3, $c), $actor);
    expect($missing, 422, '3a-06 agenda');
    check(str_contains($missing->message, 'salario') && $agendaModel->activeByActivity($act3) === false,
        'La asignación sin salario dejó datos o perdió el mensaje.');
    expect($agenda->store($slot($act3, $a), $actor), 201, 'Reutilizar horario rechazado');
    [$id4, $act4] = $makeOrder();
    expect($flow->approve($id4, $actor), 200, 'Autorizar OT sin agenda');
    check($scope->updateActivity($id4, $act4, ['tecnicoid' => $c], $actor['id']), 'Fixture histórico sin tarifa');
    $missing = $work->start($act4, $users['C']);
    expect($missing, 409, '3a-06 inicio');
    check(str_contains($missing->message, 'tarifa vigente') && $scope->getActivity($id4, $act4)['tarifa_hora'] === null
        && $orders->get($id4)['estatus'] === 'autorizada', 'El inicio sin tarifa dejó cambios.');
    echo "OK 3a-06: técnico sin tarifa devuelve 409 al iniciar.\n";
    // D87: la OT histórica sigue autorizada tras el 409 anterior; el técnico B sí tiene tarifa.
    check($scope->updateActivity($id4, $act4, ['tecnicoid' => $b], $actor['id']), 'Asignar técnico elegible al fixture D87.');
    $clock->time = '2099-01-01 12:00:00';
    $capture = new E2eOrders($orders, $scope, policy: $policy, agendaModel: $agendaModel,
        tarifas: $rates, flujo: $flow, reloj: $clock);
    $estimate = $scope->getActivity($id4, $act4)['costo_estimado'];
    $payload = ['actividades' => [['idactividad' => $act4, 'captura_manual' => true,
        'fecha_inicio' => '2099-01-01 10:00:00', 'fecha_fin' => '2099-01-01 11:00:00',
        'motivo_captura' => 'Captura manual E2E']], 'materiales' => []];
    $lockOffset = count($db->lockingQueries);
    expect($capture->saveExecution($id4, $payload, $actor), 200, 'D87 captura manual real');
    $locks = array_slice($db->lockingQueries, $lockOffset);
    $findLock = static function (string $table) use ($locks): int {
        foreach ($locks as $index => $query) {
            if (preg_match('/\bFROM\s+' . preg_quote($table, '/') . '\b/i', $query)) return $index;
        }
        return -1;
    };
    $orderLock = $findLock('srv_tra_ordenes');
    $rateLock = $findLock('srv_cat_tarifas_tecnico');
    $segmentLock = $findLock('srv_tra_tramos');
    check($orderLock >= 0 && $rateLock > $orderLock && $segmentLock > $rateLock
        && !preg_match('/\busuarios\b/i', implode("\n", $locks)),
        'D87 SQL debe bloquear OT, tarifa y tramos en ese orden, sin bloquear usuarios.');
    $saved = $scope->getActivity($id4, $act4);
    $segments = (new Srv_tramoModel())->byOrder($id4);
    check(count($segments) === 1 && $segments[0]['fin'] === '2099-01-01 11:00:00'
        && (int)$segments[0]['tecnicoid'] === $b && (int)$segments[0]['created_by'] === $actor['id']
        && $saved['costo_real'] === '125.00' && $saved['costo_estimado'] === $estimate
        && $orders->get($id4)['estatus'] === 'en_proceso', 'D87 datos de tramo, tarifa y transición.');
    $groups = expect($work->index($users['B']), 200, 'D87 bandeja real');
    check(!in_array($act4, array_column(array_merge(...array_values($groups)), 'idactividad')), 'D87 actividad terminada en Bandeja.');
    expect($capture->saveExecution($id4, $payload, $actor), 409, 'D87 segunda captura');
    echo "OK D87: tramo cerrado, tarifa histórica, transición y Bandeja con SQL real.\n";
    return [$actor, $users, $clock, $policy, $orders, $scope, $agenda, $flow, $act3];
}


function expectDocumentError(Closure $operation, int $code, string $case): void
{
    try {
        $operation();
    } catch (Throwable $e) {
        $actual = $e instanceof InvalidArgumentException ? 422 : $e->getCode();
        check($actual === $code, $case . ': código inesperado ' . $actual);
        return;
    }
    throw new E2eFailure($case . ': se aceptó un documento inválido.');
}

/** Los archivos ficticios se guardan fuera del storage productivo y se eliminan incluso si falla el escenario. */
function run3b(PDO $db, array $context, string $temp): bool
{
    [$actor, $users, $clock, $policy, $orders, $scope, $agenda, $flow, $foreignActivity] = $context;
    $selected = one($db, "SELECT CAST(p.id_proveedor AS CHAR) AS id FROM prv_cat_proveedores p
        WHERE p.estatus_onboarding = 'Aprobado' AND p.estatus_operativo = 1 AND p.deleted_at IS NULL
          AND EXISTS (SELECT 1 FROM prv_rel_proveedores_plantas rp
                      WHERE rp.id_proveedor = p.id_proveedor AND rp.id_planta = ?)
        ORDER BY p.id_proveedor LIMIT 1", [$actor['plantaid']]);
    if (!$selected) {
        echo "OMITIDO 3b: no hay proveedor elegible para la planta de prueba.\n";
        return false;
    }
    $provider = (string)$selected['id'];
    $providers = new Srv_proveedorMrpModel();
    $documents = new Srv_evidenciaModel();
    $tramos = new Srv_tramoModel();
    $service = new E2eOrders($orders, $scope, null, $documents, $policy, null, null, null, null, null, $tramos, $providers, new E2eRates(new Srv_tarifaModel(), $policy), reloj: $clock);
    $evidence = new E2eEvidence($orders, $documents, null, $policy, $flow, $scope);
    $evidence->root = $temp;
    $nonce = bin2hex(random_bytes(6));
    $id = (int)$orders->insert([
        'vin' => str_pad(strtoupper($nonce), 17, 'Y'),
        'tipo_servicio' => 'mecanica',
        'config_servicio' => json_encode(['version' => 2, 'clave' => 'mecanica', 'nombre' => 'E2E externo',
            'campos' => [], 'checklist_inicial' => [], 'checklist' => [
                ['clave' => 'prueba', 'descripcion' => 'Prueba final', 'obligatorio' => true, 'requiere_foto' => false],
            ]], JSON_THROW_ON_ERROR),
        'estatus' => Srv_estatusEnum::INSPECCIONADA, 'plantaid' => $actor['plantaid'], 'usuarioid' => $actor['id'],
        'created_by' => $actor['id'], 'fecha_compromiso' => '2099-01-02',
    ]);
    check($id > 0 && $orders->setFolio($id, 'E2E-B-' . $nonce, $actor['id']), 'No se creó la OT mixta.');
    $external = ['tipo_ejecutor' => 'proveedor', 'idproveedor_mrp' => $provider, 'descripcion' => 'Actividad externa',
        'materiales' => [], 'campos' => []];
    $internal = ['descripcion' => 'Actividad interna', 'horas_estimadas' => '1.00', 'tecnicoid' => $users['B']['id'],
        'materiales' => [], 'campos' => []];
    $save = fn(array $activities) => $service->saveScope($id,
        ['fecha_compromiso' => '2099-01-02', 'actividades' => $activities, 'materiales_generales' => []], $actor);
    $file = function (string $mime = 'pdf') use ($temp): array {
        $path = tempnam($temp, 'upload_');
        check($path !== false, 'No se creó el archivo ficticio.');
        $bytes = $mime === 'pdf' ? "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n" :
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jK1sAAAAASUVORK5CYII=');
        check(file_put_contents($path, $bytes) !== false, 'No se escribió el archivo ficticio.');
        return ['name' => 'e2e.' . $mime, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes), 'type' => ''];
    };
    $upload = fn(int $activity, string $kind) => $evidence->store($id, 'avance', [$file()], $actor, null, 'documento', $activity, $kind, $kind === 'cotizacion' ? '500.00' : null);
    $getDoc = fn(int $activity, string $kind): array => $documents->list($id,
        ['idactividad' => $activity, 'tipo_documento' => $kind, 'estado' => 2, 'limit' => 10]);
    expect($save([['horas_estimadas' => '1.00'] + $external]), 422, 'Proveedor no registra horas');
    expect($save([['idproveedor_mrp' => null] + $external, $internal]), 200, 'Crear alcance con proveedor pendiente');
    [$pending, $techPending] = $scope->getActivities($id, 10);
    expectDocumentError(fn() => $upload((int)$pending['idactividad'], 'cotizacion'), 422, 'Cotización con proveedor pendiente');
    expect($flow->submit($id, $actor), 422, 'Enviar con proveedor pendiente');
    expect($save([['idactividad' => (int)$pending['idactividad']] + $external,
        ['idactividad' => (int)$techPending['idactividad']] + $internal]), 200, 'Seleccionar proveedor del maestro');
    [$old, $techOld] = $scope->getActivities($id, 10);
    $oldId = (int)$old['idactividad'];
    expectDocumentError(fn() => $upload((int)$techOld['idactividad'], 'cotizacion'), 422, 'Documento en técnico');
    expectDocumentError(fn() => $upload($foreignActivity, 'cotizacion'), 422, 'Documento en actividad de otra OT');
    $upload($oldId, 'cotizacion');
    $oldDocument = $getDoc($oldId, 'cotizacion')[0];
    expect($save([['idactividad' => $oldId] + $external, ['idactividad' => (int)$techOld['idactividad']] + $internal,
        ['descripcion' => 'Segunda actividad externa'] + $external]), 200, 'Versionar alcance');
    [$new, $tech, $second] = $scope->getActivities($id, 10);
    $act = (int)$new['idactividad'];
    $internalId = (int)$tech['idactividad'];
    $secondId = (int)$second['idactividad'];
    $newDocument = $getDoc($act, 'cotizacion')[0];
    check($scope->getActivity($id, $oldId) === false && $newDocument['idevidencia'] !== $oldDocument['idevidencia']
        && $newDocument['ruta'] === $oldDocument['ruta'] && count($getDoc($oldId, 'cotizacion')) === 1,
        'Se perdió el historial o vínculo de documento al versionar.');
    echo "OK 3b-01: alcance mixto, validación de documentos y versionado con historial.\n";

    expect($flow->submit($id, $actor), 422, 'Enviar sin cotización de segunda actividad');
    $upload($secondId, 'cotizacion');
    expect($flow->submit($id, $actor), 200, 'Enviar OT mixta a autorizar');
    expect($agenda->store(['idactividad' => $act, 'tecnicoid' => $users['B']['id'],
        'inicio' => '2099-01-02 08:00:00', 'fin' => '2099-01-02 09:00:00'], $actor), 409, 'Agenda excluye proveedor');
    $pending = expect($agenda->pending($actor), 200, 'Pendientes de agenda');
    $pendingIds = array_column($pending['actividades'], 'idactividad');
    check(!in_array($act, $pendingIds) && !in_array($secondId, $pendingIds) && in_array($internalId, $pendingIds),
        'La agenda no excluyó correctamente los ejecutores externos.');
    $secondQuote = $getDoc($secondId, 'cotizacion')[0];
    $statement = $db->prepare('UPDATE srv_tra_evidencias SET estado = 0 WHERE idevidencia = ? AND idorden = ? AND idactividad = ?');
    $statement->execute([(int)$secondQuote['idevidencia'], $id, $secondId]);
    check($statement->rowCount() === 1, 'No se pudo inactivar la cotización ficticia.');
    expect($flow->approve($id, $actor), 422, 'Autorizar sin cotización vigente de segunda actividad');
    check($scope->getActivity($id, $act)['proveedor_rfc'] === null, 'La autorización fallida congeló parcialmente la identidad.');
    $upload($secondId, 'cotizacion');
    $current = expect($service->show($id, $actor), 200, 'Identidad fiscal antes de autorizar');
    $currentActivity = array_column($current['actividades'], null, 'idactividad')[$act];
    expect($flow->approve($id, $actor), 200, 'Autorizar proveedores con cotización');
    $snapshot = $scope->getActivity($id, $act);
    check((string)$snapshot['idproveedor_mrp'] === $provider && $currentActivity['proveedor_elegible'] === true
        && $snapshot['proveedor_rfc'] === $currentActivity['proveedor_rfc']
        && $snapshot['proveedor_razon_social'] === $currentActivity['proveedor_razon_social']
        && isset($snapshot['proveedor_rfc'], $snapshot['proveedor_razon_social']),
        'No se congeló identidad de proveedor.');
    $authorized = expect($service->show($id, $actor), 200, 'Identidad fiscal autorizada');
    $authorizedActivity = array_column($authorized['actividades'], null, 'idactividad')[$act];
    check($authorizedActivity['proveedor_rfc'] === $snapshot['proveedor_rfc']
        && $authorizedActivity['proveedor_razon_social'] === $snapshot['proveedor_razon_social']
        && $authorizedActivity['proveedor_elegible'] === null, 'El detalle autorizado no presenta la identidad congelada.');
    expect($flow->start($id, $actor), 409, 'Inicio manual retirado');
    check($scope->getActivity($id, $act)['tecnicoid'] === null && $scope->getActivity($id, $act)['tarifa_hora'] === null,
        'Proveedor recibió técnico o tarifa.');
    $own = (new Srv_bandejaModel())->activities($users['B']['id']);
    check(in_array($internalId, array_column($own, 'idactividad')) && !in_array($act, array_column($own, 'idactividad')),
        'La bandeja no excluyó actividades externas.');
    try {
        (new Srv_tiemposService($tramos, $scope))->open(['idorden' => $id, 'idactividad' => $act,
            'ciclo' => 1, 'tecnicoid' => $users['B']['id'], 'tipo' => 'trabajo'], $clock->now(), $actor['id']);
        throw new E2eFailure('Se permitió abrir un tramo de proveedor.');
    } catch (Exception $e) {
        check($e->getCode() === 409, 'El intento de registrar tramo de proveedor no devolvió 409.');
    }
    echo "OK 3b-02: cotización exigida, identidad congelada y arranque sin asignar proveedor.\n";

    $execute = fn(array $activities) => $service->saveExecution($id, ['actividades' => $activities, 'materiales' => []], $actor);
    $dates = ['captura_manual' => true, 'motivo_captura' => 'Captura E2E', 'fecha_inicio' => '2099-01-01 08:00:00', 'fecha_fin' => '2099-01-01 09:00:00'];
    expect($execute([['idactividad' => $act, 'horas_reales' => 1] + $dates]), 422, 'Proveedor no admite horas reales');
    expect($execute([['idactividad' => $act] + array_diff_key($dates, ['motivo_captura' => true])]), 200, 'Inicio externo de OT mixta sin motivo');
    check($orders->get($id)['estatus'] === 'en_proceso', 'El inicio externo cambia la OT');
    expect($flow->sendToQuality($id, $actor), 422, 'Calidad sin terminar');
    $missingStart = expect($execute([['idactividad' => $internalId, 'captura_manual' => true, 'motivo_captura' => 'Captura E2E', 'fecha_fin' => $dates['fecha_fin'], 'horas_reales' => 1]]),
        422, 'Técnico sin inicio');
    check(isset($missingStart->fecha_inicio) && $scope->getActivity($id, $internalId)['fecha_fin'] === null,
        'El fin sin inicio debe responder 422 sin guardar cambios.');
    expect($execute([['idactividad' => $internalId, 'fecha_inicio' => $dates['fecha_inicio']]]), 422, 'Inicio técnico manual sin motivo');
    expect($execute([['idactividad' => $secondId] + $dates, ['idactividad' => $internalId] + $dates]), 200, 'Ejecutar actividades mixtas');
    $mixedSegments = $tramos->byOrder($id);
    check($scope->getActivity($id, $act)['horas_reales'] === null && count($mixedSegments) === 1
        && (int)$mixedSegments[0]['idactividad'] === $internalId, 'Proveedor registró horas o tramos.');
    expect($flow->sendToQuality($id, $actor), 200, 'Calidad sin factura');
    echo "OK 3b-03: ejecución externa sin horas y envío a Calidad sin factura.\n";

    $photo = $file('png');
    $reactiveUpload = [];
    foreach (['tmp_name', 'name', 'error', 'size'] as $field) {
        $reactiveUpload[$field] = ['prueba' => [$photo[$field]]];
    }
    expect($evidence->qualityVerdict($id, $actor, ['resultado' => 'rechazada', 'respuestas' => [
        ['clave' => 'prueba', 'valor' => 'rechazado']]], ['foto_reactivo' => $reactiveUpload]), 200, 'Rechazo de Calidad');
    $extra = expect($flow->requestExtra($id, $actor, ['descripcion' => 'Reproceso con cobro extra'] + $external), 200, 'Solicitar reproceso con cobro');
    $extraId = (int)$extra['idactividad'];
    check($extraId !== $act, 'El reproceso modificó la actividad original.');
    expect($flow->approveExtra($id, $extraId, $actor), 422, 'Adicional sin cotización');
    $upload($extraId, 'cotizacion');
    expect($flow->approveExtra($id, $extraId, $actor), 200, 'Autorizar reproceso externo');
    expect($execute([['idactividad' => $extraId] + $dates]), 200, 'Ejecutar adicional externo');
    expect($flow->sendToQuality($id, $actor), 200, 'Segundo envío a Calidad');
    echo "OK 3b-04: reproceso con cobro como adicional autorizado.\n";

    expect($execute([['idactividad' => $internalId, 'costo_real' => 20]]), 409, 'No editar costo interno en Calidad');
    expect($execute([['idactividad' => $act, 'costo_real' => 550] + $dates]), 409, 'No editar fechas en Calidad');
    expect($execute([['idactividad' => $act, 'costo_real' => '550.00']]), 200, 'Capturar importe en Calidad');
    $upload($act, 'factura');
    expectDocumentError(fn() => $upload($act, 'cotizacion'), 409, 'No cambiar cotización autorizada');
    check($orders->get($id)['estatus'] === 'en_calidad', 'La factura cambió estatus.');
    foreach (['Registro de importe de factura de proveedor.', 'Documento de proveedor: factura, actividad ' . $act] as $comment) {
        $audit = one($db, 'SELECT COUNT(*) AS n FROM log_audit WHERE resourceid = ? AND nombre_tabla = ? AND comentario = ? LIMIT 1',
            [$id, 'srv_tra_ordenes', $comment]);
        check((int)$audit['n'] > 0, 'Falta auditoría real de factura.');
    }
    expect($evidence->qualityVerdict($id, $actor, ['resultado' => 'aprobada', 'respuestas' => [
        ['clave' => 'prueba', 'valor' => 'aprobado']]], ['pdi' => $file()]), 200, 'Aprobar Calidad');
    expect($execute([['idactividad' => $secondId, 'costo_real' => '500.00'], ['idactividad' => $extraId, 'costo_real' => '50.00']]), 200, 'Importe en Liberada');
    $upload($secondId, 'factura');
    expect($flow->close($id, $actor), 422, 'Cierre sin factura del adicional');
    $upload($extraId, 'factura');
    $evidence->store($id, 'cierre', [$file('png')], $actor);
    expect($flow->close($id, $actor, ['confirmar_consumo_cero' => true]), 200, 'Cierre con facturas');
    check($orders->get($id)['estatus'] === 'finalizada', 'La OT no se cerró.');
    echo "OK 3b-05: factura tardía, restricciones de edición y cierre con facturas.\n";
    return true;
}

function removeFixtureDirectory(string $path): void
{
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        $removed = $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        check($removed, 'No se pudo limpiar un archivo ficticio.');
    }
    check(rmdir($path), 'No se pudo limpiar el directorio de prueba.');
}

chdir(dirname(__DIR__, 2));
$real = null;
$before = null;
$connectionProperty = null;
/** D85: las consultas y el surtido usan las tablas reales dentro del rollback exterior. */
function runD85(PDO $db, array $context): void
{
    [$actor, $users, , , $orders, $scope] = $context;
    $nonce = bin2hex(random_bytes(5));
    $folio = 'E2E-D85-' . $nonce;
    $uid = $actor['id'];
    $unit = insertFixture($db, 'INSERT INTO srv_cat_unidades (clave,nombre,decimales) VALUES (?,?,?)', ['E85' . $nonce, 'Unidad fixture', 4]);
    $supply = insertFixture($db, 'INSERT INTO srv_cat_insumos (clave,descripcion,idunidad,variacion_pct) VALUES (?,?,?,?)', ['E85' . $nonce, 'Insumo fixture', $unit, '10.00']);
    $warehouse = insertFixture($db, 'INSERT INTO srv_cat_almacenes (plantaid,clave,nombre,responsableid) VALUES (?,?,?,?)', [$actor['plantaid'], 'E85' . $nonce, 'Almacén fixture', $uid]);
    $id = (int)$orders->insert(['vin' => str_pad(strtoupper($nonce), 17, 'Z'), 'tipo_servicio' => 'mecanica',
        'config_servicio' => json_encode(['version' => 2, 'clave' => 'mecanica', 'nombre' => 'E2E D85', 'campos' => [], 'checklist' => []]),
        'estatus' => Srv_estatusEnum::AUTORIZADA, 'plantaid' => $actor['plantaid'], 'usuarioid' => $uid, 'created_by' => $uid]);
    check($id > 0 && $orders->setFolio($id, $folio, $uid), 'D85 fixture OT');
    foreach ([['original', null, '10'], ['adicional', 'autorizada', '2'], ['adicional', 'pendiente', '18']] as [$origin, $status, $quantity]) {
        $act = $scope->insertActivity($id, ['origen' => $origin, 'estatus_autorizacion' => $status, 'descripcion' => 'Actividad fixture',
            'tecnicoid' => $uid, 'horas_estimadas' => '1', 'costo_estimado' => '1.00'], $uid);
        check($act > 0 && $scope->insertMaterial($id, ['idactividad' => $act, 'idinsumo' => $supply, 'descripcion' => 'Insumo fixture',
            'unidad' => 'E85' . $nonce, 'cantidad_estimada' => $quantity, 'costo_unitario_estimado' => '1'], $uid) > 0, 'D85 fixture material');
    }
    $policy = new class extends Srv_permisosService {
        public function can(array $user, string $permiso, ?int $modulo = null): bool
        {
            return $modulo === SRV_ALMACEN ? in_array($permiso, ['r', 'w'], true) : parent::can($user, $permiso, $modulo);
        }
    };
    $service = new E2eMovements(null, $policy);
    $query = fn(array $filter) => expect($service->pendingSupply($actor, new Requests\Srv_inventario\ConsultaMovimientoRequest('pending-supply', $filter)), 200, 'D85 consulta real');
    $list = $query(['folio' => $folio]);
    check(count($list['items']) === 1 && (int)$list['items'][0]['idorden'] === $id, 'D85 listado SQL por folio');
    $initial = $query(['idorden' => $id])['items'][0];
    check(bccomp($initial['cantidad_estimada'], '12', 4) === 0 && $initial['cantidad_pendiente'] === '12.0000', 'D85 SQL excluye adicional pendiente');
    $store = function (string $type, string $qty, array $header = [], array $line = []) use ($service, $actor, $warehouse, $supply, $unit): ServiceResponse {
        $hex = bin2hex(random_bytes(16));
        $uuid = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-4' . substr($hex, 13, 3) . '-8' . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
        return $service->store($actor, new Requests\Srv_inventario\MovimientoRequest($header + ['operacion_uuid' => $uuid, 'tipo' => $type,
            'idalmacen' => $warehouse, 'lineas' => [$line + ['idinsumo' => $supply, 'idunidad_capturada' => $unit, 'cantidad_capturada' => $qty]]]));
    };
    expect($store('inventario_inicial', '30', [], ['costo_capturado' => '1']), 201, 'D85 inventario fixture');
    $outHeader = ['idorden' => $id, 'idtecnico' => $uid];
    $out = expect($store('salida_ot', '12', $outHeader), 201, 'D85 surtir autorizado');
    expect($store('salida_ot', '1.2', $outHeader), 422, 'D85 excedente sin comentario');
    expect($store('salida_ot', '1.2', $outHeader + ['motivo_texto' => 'Fixture de tolerancia']), 201, 'D85 excedente con comentario');
    expect($store('salida_ot', '0.0001', $outHeader + ['motivo_texto' => 'Exceso acumulado']), 422, 'D85 excede máximo acumulado');
    expect($store('devolucion_ot', '1', ['idorden' => $id], ['idlinea_origen' => $out['lineas'][0]['idlinea']]), 201, 'D85 devolución real');
    $balance = $query(['idorden' => $id])['items'][0];
    check($balance['cantidad_real'] === '12.2000' && $balance['cantidad_pendiente'] === '-0.2000' && $balance['cantidad_maxima'] === '1.0000', 'D85 SQL agrega movimientos sin duplicar presupuesto');
    check($query(['folio' => $folio, 'modo' => 'devolver'])['items'][0]['idorden'] == $id, 'D85 devolución visible aun sin pendiente de surtir');
    echo "OK D85: SQL de pendientes, surtido, tolerancia y devolución con rollback real.\n";
}

$instance = null;
$wrapper = null;
$failure = null;
$temp = null;
$completed3b = false;
ob_start();
try {
    define('ENV_TYPE', 'local');
    require 'Config/Config_local.php';
    require 'Libraries/Core/Autoload.php';

    // La ejecución debe haberse habilitado expresamente y apuntar al alias local de Docker.
    $host = getenv('DB_HOST') ?: (defined('DB_HOST') ? DB_HOST : '');
    check($host === 'mrp-db', 'Abortado: el host configurado no es mrp-db.');
    $instance = Conexion::getInstance();
    $real = $instance->conect();
    check($real instanceof PDO && !$real->inTransaction(), 'La conexión local no está disponible o tiene una transacción previa.');
    $identity = one($real, 'SELECT DATABASE() AS base LIMIT 1');
    check($identity !== false && $identity['base'] === 'db_mrp',
        'Abortado: identidad de MySQL distinta del contenedor local mrp-db.');
    $real->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $before = counts($real);

    // Evita archivos de log ajenos a tests y conserva la auditoría real en log_audit.
    trait E2eNoFileLog
    {
        protected function logMessage(string|Throwable $message, LogLevel $level = LogLevel::ERROR, array $context = []): void {}
    }
    class E2eRates extends Srv_tarifasService { use E2eNoFileLog; }
    class E2eAgenda extends Srv_agendaService { use E2eNoFileLog; }
    class E2eFlow extends Srv_flujoService { use E2eNoFileLog; }
    class E2eBandeja extends Srv_bandejaService { use E2eNoFileLog; }
    class E2eOrders extends Srv_ordenesService { use E2eNoFileLog; }
    class E2eMovements extends Srv_movimientosService { use E2eNoFileLog; }
    class E2eEvidence extends Srv_evidenciasService
    {
        use E2eNoFileLog;
        public string $root;
        protected function projectRoot(): string { return $this->root; }
        protected function isUploadedFile(string $path): bool { return is_file($path) && dirname($path) === $this->root; }
        protected function moveUploadedFile(string $source, string $destination): bool { return rename($source, $destination); }
    }
    class E2eClock extends Srv_relojService
    {
        public string $time = '2099-01-01 07:00:00';
        public function now(): string { return $this->time; }
    }

    $real->beginTransaction();
    $wrapper = new E2eMvp4PDO($real);
    $connectionProperty = new ReflectionProperty(Conexion::class, 'conect');
    $connectionProperty->setValue($instance, $wrapper);
    check((new Srv_ordenModel())->getConexion() === $wrapper && (new LogAuditModel())->getConexion() === $wrapper,
        'Los modelos no comparten la conexión protegida.');
    $context = run3a($wrapper);
    $after3a = counts($real);
    foreach (['usuarios' => 3, 'rol' => 1, 'permisos' => 4, 'srv_tra_ordenes' => 4, 'srv_cat_tarifas_tecnico' => 2] as $table => $added) {
        check($after3a[$table] === $before[$table] + $added, 'Conteo inesperado en 3a: ' . $table);
    }
    check($after3a['log_audit'] > $before['log_audit'], 'No se registró auditoría real en 3a.');
    $temp = sys_get_temp_dir() . '/srv-e2e-' . bin2hex(random_bytes(12));
    check(mkdir($temp, 0700), 'No se pudo crear el directorio temporal.');
    $completed3b = run3b($wrapper, $context, $temp);
    runD85($wrapper, $context);
    check(!$wrapper->inTransaction() && $real->inTransaction(), 'Un servicio dejó la transacción en estado inesperado.');
    $during = counts($real);
    foreach (['usuarios' => 3, 'rol' => 1, 'permisos' => 4, 'srv_tra_ordenes' => $completed3b ? 6 : 5, 'srv_cat_tarifas_tecnico' => 2,
        'prv_cat_proveedores' => 0, 'prv_rel_proveedores_plantas' => 0, 'prv_det_contactos' => 0, 'prv_det_direcciones' => 0] as $table => $added) {
        check($during[$table] === $before[$table] + $added, 'Conteo inesperado dentro de la transacción: ' . $table);
    }
    check($during['log_audit'] > $before['log_audit'], 'No se registró auditoría real dentro de la transacción.');
} catch (Throwable $e) {
    $failure = $e instanceof E2eFailure ? $e->getMessage() : get_class($e) . ' en ' . basename($e->getFile()) . ':' . $e->getLine();
} finally {
    if ($temp !== null && is_dir($temp)) {
        try {
            removeFixtureDirectory($temp);
        } catch (Throwable $e) {
            $failure = ($failure ? $failure . ' | ' : '') . 'Falló la limpieza de archivos ficticios.';
        }
    }
    // Solo se actúa sobre el servidor después de haber confirmado su identidad.
    if ($before !== null) {
        try {
            if ($real->inTransaction()) {
                $real->rollBack();
            }
        } catch (Throwable $e) {
            $failure = ($failure ? $failure . ' | ' : '') . 'Falló el rollback exterior.';
        }
        try {
            one($real, 'SELECT RELEASE_ALL_LOCKS() AS liberados LIMIT 1');
            if ($connectionProperty !== null) {
                $connectionProperty->setValue($instance, $real);
            }
            $after = counts($real);
            if ($before !== $after) {
                $changes = [];
                foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $table) {
                    if (($before[$table] ?? null) !== ($after[$table] ?? null)) {
                        $changes[] = $table . ': ' . ($before[$table] ?? 'ausente') . ' -> ' . ($after[$table] ?? 'ausente');
                    }
                }
                $failure = ($failure ? $failure . ' | ' : '') . 'Conteos distintos tras rollback: ' . implode(', ', $changes);
            } else {
                echo 'OK: rollback, conteos idénticos en ' . count($before) . ' tablas'
                    . ' (incl. log_audit, usuarios, rol, permisos y módulo). Registros antes: '
                    . array_sum($before) . ', después: ' . array_sum($after) . ".\n";
            }
        } catch (Throwable $e) {
            $failure = ($failure ? $failure . ' | ' : '') . 'Falló la verificación posterior al rollback.';
        }
    }
}
// No se vuelcan salidas del arranque ni detalles de errores de conexión.
$output = ob_get_clean();
foreach (explode("\n", $output) as $line) {
    if (str_starts_with($line, 'OK ') || str_starts_with($line, 'OK:') || str_starts_with($line, 'OMITIDO ')) {
        echo $line, PHP_EOL;
    }
}
if ($failure !== null) {
    fwrite(STDERR, 'ERROR E2E MVP4: ' . $failure . PHP_EOL);
    exit(1);
}
echo $completed3b ? "OK: E2E MVP4 bloques 3a y 3b con MySQL real.\n" : "OK: E2E MVP4 bloque 3a con MySQL real; 3b omitido.\n";
