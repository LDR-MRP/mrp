<?php

use Requests\Srv_inventario\MovimientoRequest;
use Requests\Srv_inventario\ReversoRequest;
use Requests\Srv_inventario\ConsultaMovimientoRequest;

class Srv_movimientosService
{
    use Loggable;

    private PDO $db;
    private Srv_movimientoModel $model;
    private Srv_permisosService $policy;

    public function __construct(
        ?Srv_movimientoModel $model = null,
        ?Srv_permisosService $policy = null,
        private ?Srv_proveedorMrpModel $proveedorModel = null
    ) {
        $this->model = $model ?? new Srv_movimientoModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->db = $this->model->getConexion();
    }

    public function store(array $user, MovimientoRequest $request): ServiceResponse
    {
        return $this->write($user, 'w', __FUNCTION__, $request, function (array $data, int $actor) use ($user): array {
            $warehouse = (int)$data['idalmacen'];
            $type = $data['tipo'];
            $balance = [];
            if (in_array($type, ['salida_ot', 'devolucion_ot'], true)) {
                // Primer bloqueo de la transacción, también al devolver una salida.
                $plant = $this->validateOrder((int)$data['idorden'], $type, $user);
                if ($type === 'salida_ot') {
                    // Primera lectura consistente después del bloqueo exclusivo de la OT.
                    $balance = array_column($this->model->supplyBalance((int)$data['idorden']), null, 'idinsumo');
                }
            } else {
                $origin = $this->model->catalog('almacen', $warehouse);
                if (!$origin) {
                    $this->invalid('idalmacen', 'Almacén no encontrado.');
                }
                $plant = (int)$origin['plantaid'];
            }
            $series = MovimientoRequest::SERIES[$type];
            $header = $this->folio($plant, $series, $actor) + $data;
            $destination = isset($data['idalmacen_destino']) ? (int)$data['idalmacen_destino'] : null;
            if (($type === 'traspaso' && (!$destination || $destination === $warehouse))
                || ($type !== 'traspaso' && $destination !== null)) {
                $this->invalid('idalmacen_destino', 'Selecciona un destino distinto únicamente para traspasos.');
            }
            $pairs = [];
            foreach ($data['lineas'] as $line) {
                $pairs[] = [$warehouse, (int)$line['idinsumo']];
                if ($destination !== null) {
                    $pairs[] = [$destination, (int)$line['idinsumo']];
                }
            }
            // Las referencias deben existir antes del upsert por sus llaves foráneas.
            // Bloqueos compartidos impiden la baja de catálogos durante el movimiento.
            [$warehouses, $supplies] = $this->lockReferences($pairs);
            $this->validateHeader($header, $warehouses);
            if (in_array($type, ['compra', 'devolucion_proveedor'], true)) {
                $provider = Srv_proveedorMrpService::requireEligible($header['idproveedor_mrp'],
                    (int)$warehouses[$warehouse]['plantaid'], $this->proveedorModel);
                $header['idproveedor_mrp'] = (string)$provider['id'];
                $header['proveedor'] = $provider['razon_social'];
            }
            $prepared = [];
            foreach ($data['lineas'] as $line) {
                $supplyId = (int)$line['idinsumo'];
                $supply = $supplies[$supplyId];
                $this->active($supply, 'idinsumo');
                if (in_array($type, ['inventario_inicial', 'compra', 'ajuste_positivo'], true) && $supply['variacion_pct'] === null) {
                    $supplies[$supplyId]['variacion_pct'] = $this->model->variationThreshold();
                }
                $preparedLine = $this->prepareLine($line, $supply);
                if ($type === 'salida_ot') {
                    $this->validateSupply($header, $preparedLine, $supply, $balance[$supplyId] ?? null);
                }
                $prepared[] = $preparedLine;
            }
            $stocks = $this->lockStocks($pairs, $actor);
            $lines = [];
            foreach ($prepared as $line) {
                $supply = $supplies[(int)$line['idinsumo']];
                $key = $this->key($warehouse, (int)$line['idinsumo']);
                $stock = $stocks[$key];
                $movement = $this->calculateLine($header, $line, $supply, $stock);
                $lines[] = $movement;
                $stocks[$key] = ['cantidad' => $movement['existencia_resultante'], 'valor_total' => $movement['valor_resultante']];
                if ($destination !== null) {
                    $incoming = $movement;
                    $incoming['idalmacen'] = $destination;
                    $incoming['tipo'] = 'traspaso_entrada';
                    $incoming['cantidad_base'] = bcsub('0', $movement['cantidad_base'], 4);
                    $incoming['importe'] = bcsub('0', $movement['importe'], 2);
                    $lines[] = $this->balance($incoming, $stocks[$this->key($destination, (int)$line['idinsumo'])]);
                }
            }
            return $this->persist($header, $lines, $actor);
        });
    }

    public function reverse(array $user, int $id, ReversoRequest $request): ServiceResponse
    {
        return $this->write($user, 'u', __FUNCTION__, $request, function (array $data, int $actor) use ($id, $user): array {
            $original = $this->model->document($id);
            if (!$original) {
                throw new Exception('Vale no encontrado.', 404);
            }
            if (!empty($original['idorden'])) {
                $this->checkOrderScope($user, $this->model->lockOrder((int)$original['idorden']));
            }
            if ($original['serie'] === 'R' || !isset(MovimientoRequest::SERIES[$original['tipo']])
                || in_array($original['tipo'], ['salida_ot', 'devolucion_ot'], true)) {
                throw new Exception('Este vale no admite reverso.', 409);
            }
            $header = $this->folio((int)$original['plantaid'], 'R', $actor) + [
                'operacion_uuid' => $data['operacion_uuid'], 'iddocumento_revertido' => $id,
            ] + $original;
            $header['motivo_texto'] = $data['motivo_texto'];
            $originalLines = $this->model->lines($id);
            $pairs = array_map(static fn($line) => [(int)$line['idalmacen'], (int)$line['idinsumo']], $originalLines);
            [$warehouses, $supplies] = $this->lockReferences($pairs);
            foreach ($warehouses as $warehouse) {
                $this->active($warehouse, 'idalmacen');
            }
            foreach ($originalLines as $line) {
                $supply = $supplies[(int)$line['idinsumo']];
                $this->active($supply, 'idinsumo');
                $this->active($this->model->catalog('unidad', (int)$supply['idunidad'], true), 'idunidad_capturada');
                $this->active($this->model->catalog('unidad', (int)$line['idunidad_capturada'], true), 'idunidad_capturada');
            }
            $stocks = $this->lockStocks($pairs, $actor);
            $lines = [];
            foreach ($originalLines as $line) {
                $warehouse = (int)$line['idalmacen'];
                $supply = (int)$line['idinsumo'];
                if ($this->model->hasLaterLines($warehouse, $supply, (int)$line['idlinea'])) {
                    throw new Exception('El vale ya fue revertido o tiene movimientos posteriores.', 409);
                }
                $line['cantidad_base'] = bcsub('0', $line['cantidad_base'], 4);
                $line['importe'] = bcsub('0', $line['importe'], 2);
                $line['idlinea_origen'] = $line['idlinea'];
                $line['umbral_variacion_pct'] = null;
                $line['alerta_variacion_confirmada'] = 0;
                $lines[] = $this->balance($line, $stocks[$this->key($warehouse, $supply)]);
            }
            return $this->persist($header, $lines, $actor);
        }, $id);
    }

    public function show(array $user, int $id): ServiceResponse
    {
        return $this->read($user, __FUNCTION__, $id, function () use ($id, $user): array {
            $document = $this->model->document($id);
            if (!$document || !$this->canViewDocument($user, $document)) {
                throw new Exception('Vale no encontrado.', 404);
            }
            return $this->detail($document);
        });
    }

    public function orderOutputs(array $user, int $id): ServiceResponse
    {
        return $this->read($user, __FUNCTION__, $id, function () use ($id, $user): array {
            if (!$this->canViewOrder($user, $this->model->order($id))) {
                return [];
            }
            $items = $this->model->orderOutputs($id);
            foreach ($items as &$item) {
                $item['cantidad_pendiente'] = bcsub($item['cantidad_salida'], $item['cantidad_devuelta'], 4);
            }
            unset($item);
            return $items;
        });
    }

    public function pendingSupply(array $user, ConsultaMovimientoRequest $request): ServiceResponse
    {
        return $this->read($user, __FUNCTION__, 0, function () use ($request, $user): array {
            $request->validate();
            $filters = $request->all();
            if (isset($filters['idorden'])) {
                $id = (int)$filters['idorden'];
                $order = $this->model->order($id);
                if (!$this->canViewOrder($user, $order) || (int)$order['materiales_historicos'] === 1) {
                    throw new Exception('OT no encontrada.', 404);
                }
                $items = $this->model->supplyBalance($id);
                $global = $this->model->variationThreshold('0', false);
                foreach ($items as &$item) {
                    $item += $this->supplyAmounts($item, $item['variacion_pct'] ?? $global);
                    $item['variacion_pct'] = $item['variacion_pct'] ?? $global;
                }
                unset($item);
                return ['order' => $order, 'items' => $items];
            }
            return $this->model->pendingSupplyOrders($filters + $this->scope($user));
        });
    }

    /** La tolerancia es acumulada sobre el estimado autorizado de toda la OT e insumo. */
    private function supplyAmounts(array $balance, string $variation): array
    {
        $estimated = bcadd((string)$balance['cantidad_estimada'], '0', 4);
        $net = bcsub((string)$balance['cantidad_entregada'], (string)$balance['cantidad_devuelta'], 4);
        $pending = bcsub($estimated, $net, 4);
        $margin = bcdiv(bcmul($estimated, $variation, 8), '100', 4);
        $maximum = bcadd($pending, $margin, 4);
        return ['cantidad_real' => $net, 'cantidad_pendiente' => $pending,
            'cantidad_maxima' => bccomp($maximum, '0', 4) > 0 ? $maximum : '0.0000'];
    }

    private function validateSupply(array $header, array $line, array $supply, ?array $balance): void
    {
        if (!$balance || bccomp((string)$balance['cantidad_estimada'], '0', 4) <= 0) {
            $this->invalid('cantidad_capturada', 'Excede lo autorizado; solicita un adicional');
        }
        $variation = $supply['variacion_pct'] ?? $this->model->variationThreshold('0');
        $amounts = $this->supplyAmounts($balance, (string)$variation);
        if (bccomp($line['cantidad_base'], $amounts['cantidad_maxima'], 4) > 0) {
            $this->invalid('cantidad_capturada', 'Excede lo autorizado; solicita un adicional');
        }
        if (bccomp($line['cantidad_base'], $amounts['cantidad_pendiente'], 4) > 0 && trim($header['motivo_texto'] ?? '') === '') {
            $this->invalid('motivo_texto', 'Captura un comentario para surtir más de lo pendiente.');
        }
    }

    public function index(array $user, ConsultaMovimientoRequest $request): ServiceResponse
    {
        return $this->read($user, __FUNCTION__, 0, function () use ($request, $user): array {
            $request->validate();
            $filters = $request->all();
            if (isset($filters['idalmacen'])) {
                $warehouse = $this->model->catalog('almacen', (int)$filters['idalmacen']);
                if (!$warehouse || !$this->policy->canViewPlant($user, (int)$warehouse['plantaid'])) {
                    return ['items' => [], 'next_cursor' => null] + (($filters['con_total'] ?? false) ? ['total' => 0] : []);
                }
            }
            if (isset($filters['cursor'])) {
                $anchor = $this->model->document((int)$filters['cursor']);
                if (!$anchor || !$this->canViewDocument($user, $anchor)) {
                    $this->invalid('cursor', 'El vale del cursor no existe.');
                }
                $filters['cursor_fecha'] = $anchor['created_at'];
            }
            $page = $this->model->listDocuments($filters + $this->scope($user));
            $page['items'] = array_map([$this, 'presentDocument'], $page['items']);
            return $page;
        });
    }

    public function stock(array $user, ConsultaMovimientoRequest $request): ServiceResponse
    {
        $warehouseId = filter_var($request->input('idalmacen'), FILTER_VALIDATE_INT) ?: 0;
        return $this->read($user, __FUNCTION__, $warehouseId, function () use ($request, $user): array {
            $request->validate();
            $warehouse = (int)$request->input('idalmacen');
            $row = $this->model->catalog('almacen', $warehouse);
            if (!$row || !$this->policy->canViewPlant($user, (int)$row['plantaid'])) {
                throw new Exception('Almacén no encontrado.', 404);
            }
            $rows = $this->model->stock($warehouse);
            foreach ($rows as &$row) {
                $row['idalmacen'] = $warehouse;
                $row['promedio'] = $this->average($row['valor_total'], $row['cantidad']);
                $row['semaforo'] = $this->stockStatus($row);
            }
            unset($row);
            return $rows;
        });
    }

    public function kardex(array $user, ConsultaMovimientoRequest $request): ServiceResponse
    {
        $warehouseId = filter_var($request->input('idalmacen'), FILTER_VALIDATE_INT) ?: 0;
        return $this->read($user, __FUNCTION__, $warehouseId, function () use ($request, $user): array {
            $request->validate();
            $warehouse = (int)$request->input('idalmacen');
            $supply = (int)$request->input('idinsumo');
            $row = $this->model->catalog('almacen', $warehouse);
            if (!$row || !$this->policy->canViewPlant($user, (int)$row['plantaid']) || !$this->model->catalog('insumo', $supply)) {
                throw new Exception('Almacén o insumo no encontrado.', 404);
            }
            return $this->model->kardex($warehouse, $supply, $request->all() + $this->scope($user));
        });
    }

    private function stockStatus(array $row): string
    {
        $quantity = $row['cantidad'];
        if (bccomp($quantity, '0', 4) === 0) {
            return 'sin_existencia';
        }
        if ($row['minimo'] === null) {
            return 'sin_nivel';
        }
        if (bccomp($quantity, $row['minimo'], 4) < 0) {
            return 'bajo_minimo';
        }
        if ($row['maximo'] !== null && bccomp($quantity, $row['maximo'], 4) > 0) {
            return 'sobre_maximo';
        }
        return bccomp($quantity, $row['punto_reorden'], 4) <= 0 ? 'reorden' : 'normal';
    }

    private function read(array $user, string $name, int $id, Closure $operation): ServiceResponse
    {
        try {
            $this->checkPermission($user, 'r');
            return ServiceResponse::success($operation());
        } catch (Throwable $e) {
            return $this->failure($e, $name, $id);
        }
    }

    private function write(array $user, string $permission, string $name, ReversoRequest $request, Closure $operation, ?int $reverseId = null): ServiceResponse
    {
        $uuid = null;
        $started = false;
        try {
            $this->checkPermission($user, $permission);
            if ($permission === 'u') {
                $request->validate();
            }
            // El UUID identifica el vale incluso si se reintenta después de cambiar los catálogos.
            $uuid = $request->uuid();
            $existing = $uuid === null ? false : $this->model->byUuid($uuid);
            if ($existing) {
                return $this->replay($user, $existing, $reverseId);
            }
            if ($permission !== 'u') {
                $request->validate();
            }
            $data = $request->all();
            if ($reverseId !== null) {
                $original = $this->model->document($reverseId);
                if (!$original) {
                    throw new Exception('Vale no encontrado.', 404);
                }
                $this->checkPlant($user, (int)$original['plantaid']);
                $dataForScope = $original;
            } else {
                $dataForScope = $data;
            }
            $this->checkCatalogScope($user, $dataForScope);
            $this->persisted($started = $this->db->beginTransaction());
            $result = $operation($data, (int)$user['id']);
            $this->persisted($this->db->commit());
            return ServiceResponse::success($result, 'Vale registrado.', 201);
        } catch (Throwable $e) {
            if ($started && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // La clave única cubre también reintentos concurrentes de distintas series.
            if ($started && $uuid !== null && $e->getCode() !== 403) {
                try {
                    $existing = $this->model->byUuid($uuid);
                    if ($existing) {
                        return $this->replay($user, $existing, $reverseId);
                    }
                } catch (Throwable $lookupError) {
                    return $this->failure($lookupError, $name, $reverseId ?? 0);
                }
            }
            return $this->failure($e, $name, $reverseId ?? 0);
        }
    }

    private function checkPermission(array $user, string $permission): void
    {
        if (!$this->policy->can($user, $permission, SRV_ALMACEN)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    private function replay(array $user, array $document, ?int $reverseId): ServiceResponse
    {
        $this->checkReplayScope($user, $document);
        if ($reverseId !== null && (int)($document['iddocumento_revertido'] ?? 0) !== $reverseId) {
            $original = $this->model->document($reverseId);
            if ($original) {
                $this->checkReplayScope($user, $original);
            }
            throw new Exception('El UUID corresponde a otro movimiento.', 409);
        }
        return ServiceResponse::success($this->detail($document));
    }

    private function checkReplayScope(array $user, array $document): void
    {
        $this->checkPlant($user, (int)$document['plantaid']);
        $this->checkCatalogScope($user, $document);
        if (!empty($document['idorden'])) {
            $this->checkOrderScope($user, $this->model->order((int)$document['idorden']));
        }
    }

    private function failure(Throwable $e, string $name, int $id): ServiceResponse
    {
        if ($e instanceof InvalidArgumentException) {
            $errors = json_decode($e->getMessage(), true);
            return ServiceResponse::validation($errors['errors'] ?? $errors);
        }
        $busy = $e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1205, 1213], true);
        $business = $e instanceof Exception && !$e instanceof PDOException && $e->getCode() >= 400 && $e->getCode() <= 409;
        $code = $busy ? 409 : ($business ? (int)$e->getCode() : 500);
        $context = $code === 500 ? ['excepcion' => get_class($e), 'archivo' => $e->getFile(), 'linea' => $e->getLine()] : [];
        $this->logMessage(sprintf('Movimientos %s, ID %d, código %d.', $name, $id, $code),
            $code === 500 ? LogLevel::ERROR : LogLevel::WARNING, $context);
        return ServiceResponse::error($busy ? 'El almacén está ocupado. Intenta nuevamente.'
            : ($business ? $e->getMessage() : 'No se pudo completar la operación.'), $code);
    }

    private function scope(array $user): array
    {
        return ['plant_scope' => $this->policy->plantScopeFilters($user), 'order_scope' => $this->policy->scopeFilters($user)];
    }

    private function canViewOrder(array $user, array|false $order): bool
    {
        return $order && $this->policy->canViewPlant($user, (int)$order['plantaid']) && $this->policy->canView($user, $order);
    }

    private function canViewDocument(array $user, array $document): bool
    {
        return $this->policy->canViewPlant($user, (int)$document['plantaid'])
            && (empty($document['idorden']) || $this->canViewOrder($user, $this->model->order((int)$document['idorden'])));
    }

    private function checkPlant(array $user, int $plant): void
    {
        if (!$this->policy->canViewPlant($user, $plant)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    private function checkOrderScope(array $user, array|false $order): void
    {
        if (!$this->canViewOrder($user, $order)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    private function checkCatalogScope(array $user, array $data): void
    {
        // La planta de almacenes y centros es inmutable: basta la lectura previa al folio
        // y a la transacción. Su existencia y estado se revalidan con LOCK IN SHARE MODE al operar.
        foreach (['idalmacen' => 'almacen', 'idalmacen_destino' => 'almacen', 'idcentro' => 'centro'] as $field => $catalog) {
            if (isset($data[$field])) {
                $row = $this->model->catalog($catalog, (int)$data[$field]);
                if (!$row) {
                    $this->invalid($field, 'Registro no encontrado.');
                }
                $this->checkPlant($user, (int)$row['plantaid']);
            }
        }
    }

    private function folio(int $plant, string $series, int $actor): array
    {
        $next = $this->model->nextFolio($plant, $series, $actor);
        return ['plantaid' => $plant, 'serie' => $series, 'consecutivo' => $next,
            'folio' => sprintf('%s-%06d', $series, $next), 'created_by' => $actor];
    }

    private function lockReferences(array $pairs): array
    {
        $catalogs = [];
        foreach (['almacen', 'insumo'] as $index => $name) {
            $ids = array_unique(array_column($pairs, $index));
            sort($ids, SORT_NUMERIC);
            $rows = [];
            foreach ($ids as $id) {
                $row = $this->model->catalog($name, $id, true);
                if (!$row) {
                    $this->invalid('id' . $name, 'Registro no encontrado.');
                }
                $rows[$id] = $row;
            }
            $catalogs[] = $rows;
        }
        return $catalogs;
    }

    private function lockStocks(array $pairs, int $actor): array
    {
        usort($pairs, static fn($a, $b) => $a <=> $b);
        $stocks = [];
        foreach ($pairs as [$warehouse, $supply]) {
            $key = $this->key($warehouse, $supply);
            if (!isset($stocks[$key])) {
                $stocks[$key] = $this->model->lockStock($warehouse, $supply, $actor);
            }
        }
        return $stocks;
    }

    private function key(int $warehouse, int $supply): string { return "$warehouse:$supply"; }

    private function active(array|false $row, string $field): void
    {
        if ((int)($row['estado'] ?? 0) !== 2) {
            $this->invalid($field, 'Selecciona un registro activo.');
        }
    }

    private function validateOrder(int $id, string $type, array $user): int
    {
        $order = $this->model->lockOrder($id);
        if (!$order) {
            $this->invalid('idorden', 'Orden no encontrada.');
        }
        $this->checkOrderScope($user, $order);
        if ((int)$order['materiales_historicos'] === 1) {
            $this->invalid('idorden', 'La orden histórica conserva su captura manual de materiales.');
        }
        $allowed = [Srv_estatusEnum::AUTORIZADA, Srv_estatusEnum::EN_PROCESO, Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR];
        if ($type === 'devolucion_ot') {
            $allowed = [...$allowed, Srv_estatusEnum::EN_CALIDAD, Srv_estatusEnum::LIBERADA, Srv_estatusEnum::CANCELADA];
        }
        if (!in_array(Srv_estatusEnum::tryFrom($order['estatus']), $allowed, true)) {
            throw new Exception('El movimiento no está permitido en el estatus actual de la OT.', 409);
        }
        return (int)$order['plantaid'];
    }

    private function validateHeader(array $header, array $warehouses): void
    {
        foreach ($warehouses as $id => $warehouse) {
            $field = $id === (int)$header['idalmacen'] ? 'idalmacen' : 'idalmacen_destino';
            $this->active($warehouse, $field);
            if ((int)$warehouse['plantaid'] !== $header['plantaid']) {
                $this->invalid($field, 'El almacén debe pertenecer a la misma planta.');
            }
        }
        $type = $header['tipo'];
        if ($type === 'salida_centro_consumo' || isset($header['idcentro'])) {
            $center = $this->model->catalog('centro', (int)($header['idcentro'] ?? 0), true);
            $this->active($center, 'idcentro');
            if ((int)$center['plantaid'] !== $header['plantaid']) {
                $this->invalid('idcentro', 'El centro debe pertenecer a la misma planta.');
            }
        }
        if ((in_array($type, ['salida_centro_consumo', 'salida_ot'], true) || isset($header['idtecnico']))
            && !$this->model->activeReceiver((int)($header['idtecnico'] ?? 0))) {
            $this->invalid('idtecnico', 'El usuario que recibe debe estar activo.');
        }
        if (in_array($type, ['ajuste_positivo', 'ajuste_negativo', 'devolucion_proveedor'], true) || isset($header['idmotivo'])) {
            $reason = $this->model->catalog('motivo', (int)($header['idmotivo'] ?? 0), true);
            $this->active($reason, 'idmotivo');
            if ($reason['aplica_a'] !== $type) {
                $this->invalid('idmotivo', 'El motivo no corresponde al tipo de movimiento.');
            }
            if ((int)$reason['requiere_texto'] === 1 && empty($header['motivo_texto'])) {
                $this->invalid('motivo_texto', 'Captura el motivo del movimiento.');
            }
        }
    }

    private function prepareLine(array $line, array $supply): array
    {
        $id = (int)$line['idinsumo'];
        $unit = (int)$line['idunidad_capturada'];
        $baseId = (int)$supply['idunidad'];
        $baseUnit = $this->model->catalog('unidad', $baseId, true);
        $this->active($baseUnit, 'idunidad_capturada');
        $capturedUnit = $baseUnit;
        $factor = '1.000000';
        if ($unit !== $baseId) {
            $capturedUnit = $this->model->catalog('unidad', $unit, true);
            $this->active($capturedUnit, 'idunidad_capturada');
            $conversion = $this->model->conversion($id, $unit);
            $this->active($conversion, 'idunidad_capturada');
            $factor = $conversion['factor'];
        }
        if (bccomp($line['cantidad_capturada'], bcadd($line['cantidad_capturada'], '0', (int)$capturedUnit['decimales']), 4) !== 0) {
            $this->invalid('cantidad_capturada', 'La cantidad supera los decimales de la unidad capturada.');
        }
        $converted = bcmul($line['cantidad_capturada'], $factor, 10);
        if ((int)$baseUnit['decimales'] === 0 && bccomp($converted, bcadd($converted, '0', 0), 10) !== 0) {
            $this->invalid('cantidad_capturada', 'La cantidad base debe ser entera.');
        }
        $quantity = $this->round($converted, 4);
        if (bccomp($quantity, '0', 4) <= 0 || bccomp($quantity, '9999999999.9999', 4) > 0) {
            $this->invalid('cantidad_capturada', 'Cantidad base fuera del rango permitido.');
        }
        return ['cantidad_base' => $quantity, 'factor_usado' => $factor] + $line;
    }

    private function calculateLine(array $header, array $line, array $supply, array $stock): array
    {
        $warehouse = (int)$header['idalmacen'];
        $id = (int)$line['idinsumo'];
        $quantity = $line['cantidad_base'];
        $factor = $line['factor_usado'];
        $type = $header['tipo'];
        $previous = $this->average($stock['valor_total'], $stock['cantidad']);
        $empty = bccomp($stock['cantidad'], '0', 4) === 0;
        $captured = in_array($type, ['inventario_inicial', 'compra'], true) || ($type === 'ajuste_positivo' && $empty);
        if ($type === 'inventario_inicial' && $this->model->hasLaterLines($warehouse, $id)) {
            $this->invalid('idinsumo', 'El insumo ya tiene movimientos en el almacén.');
        }
        if ($captured) {
            if ($line['costo_capturado'] === null) {
                $this->invalid('costo_capturado', 'Captura el costo de entrada.');
            }
            $cost = $this->round(bcdiv($line['costo_capturado'], $factor, 5), 4);
            $amount = $this->round(bcmul($line['cantidad_capturada'], $line['costo_capturado'], 8), 2);
        } elseif ($type === 'devolucion_ot') {
            [$cost, $amount] = $this->returnCost($header, $line);
        } elseif ($type === 'ajuste_positivo') {
            $cost = $previous;
            $amount = $this->round(bcdiv(bcmul($quantity, $stock['valor_total'], 6), $stock['cantidad'], 3), 2);
        } else {
            if (bccomp($quantity, $stock['cantidad'], 4) > 0) {
                $this->invalid('cantidad_capturada', 'Existencia insuficiente.');
            }
            $cost = $previous;
            $amount = bccomp($quantity, $stock['cantidad'], 4) === 0 ? $stock['valor_total']
                : $this->round(bcdiv(bcmul($quantity, $stock['valor_total'], 6), $stock['cantidad'], 3), 2);
            $quantity = bcsub('0', $quantity, 4);
            $amount = bcsub('0', $amount, 2);
        }
        $movement = $this->balance([
            'idalmacen' => $warehouse, 'idinsumo' => $id, 'tipo' => $type === 'traspaso' ? 'traspaso_salida' : $type,
            'cantidad_base' => $quantity, 'importe' => $amount, 'costo_unitario_base' => $cost,
            'cantidad_capturada' => $line['cantidad_capturada'], 'idunidad_capturada' => (int)$line['idunidad_capturada'],
            'idlinea_origen' => $line['idlinea_origen'] ?? null,
            'factor_usado' => $factor, 'umbral_variacion_pct' => null, 'alerta_variacion_confirmada' => 0,
        ], $stock);
        if ($captured) {
            $threshold = $supply['variacion_pct'];
            $movement['umbral_variacion_pct'] = $threshold;
            $new = $movement['promedio_resultante'];
            $difference = bcsub($new, $previous, 4);
            $absolute = ltrim($difference, '-');
            $exceeded = !$empty && bccomp(bcmul($absolute, '100', 6), bcmul($previous, $threshold, 6), 6) > 0;
            if ($exceeded && !($header['confirmar_variacion'] ?? false)) {
                throw new InvalidArgumentException(json_encode(['requiere_confirmacion' => true, 'idinsumo' => $id,
                    'promedio_anterior' => $previous, 'promedio_nuevo' => $new, 'umbral_variacion_pct' => $threshold]));
            }
            $movement['alerta_variacion_confirmada'] = (int)$exceeded;
        }
        return $movement;
    }

    private function returnCost(array $header, array $line): array
    {
        // La OT permanece bloqueada desde antes del folio; LOCK IN SHARE MODE lee el saldo vigente.
        $origin = $this->model->returnOrigin((int)$line['idlinea_origen'], (int)$header['idorden'],
            (int)$header['idalmacen'], (int)$line['idinsumo']);
        if (!$origin) {
            $this->invalid('idlinea_origen', 'Selecciona una salida de la misma OT, almacén e insumo.');
        }
        $pending = bcsub(bcsub('0', $origin['cantidad_base'], 4), $origin['cantidad_devuelta'], 4);
        $quantity = $line['cantidad_base'];
        if (bccomp($quantity, $pending, 4) > 0) {
            $this->invalid('cantidad_capturada', 'La cantidad supera lo pendiente de devolver.');
        }
        $remaining = bcsub(bcsub('0', $origin['importe'], 2), $origin['importe_devuelto'], 2);
        $cost = $origin['costo_unitario_base'];
        $amount = bccomp($quantity, $pending, 4) === 0 ? $remaining
            : $this->round(bcmul($quantity, $cost, 8), 2);
        if (bccomp($amount, $remaining, 2) > 0) {
            $amount = $remaining;
        }
        return [$cost, $amount];
    }

    private function balance(array $line, array $stock): array
    {
        $quantity = bcadd($stock['cantidad'], $line['cantidad_base'], 4);
        $value = bcadd($stock['valor_total'], $line['importe'], 2);
        if (bccomp($quantity, '0', 4) < 0 || bccomp($value, '0', 2) < 0
            || (bccomp($quantity, '0', 4) === 0 && bccomp($value, '0', 2) !== 0)) {
            $this->invalid('cantidad_capturada', 'Saldo de existencia inválido.');
        }
        $average = $this->average($value, $quantity);
        if (bccomp($quantity, '9999999999.9999', 4) > 0 || bccomp($value, '999999999999.99', 2) > 0
            || bccomp($line['costo_unitario_base'], '9999999999.9999', 4) > 0 || bccomp($average, '9999999999.9999', 4) > 0) {
            $this->invalid('lineas', 'Cantidad o costo fuera del rango permitido.');
        }
        $line['existencia_resultante'] = $quantity;
        $line['valor_resultante'] = $value;
        $line['promedio_resultante'] = $average;
        return $line;
    }

    private function average(string $value, string $quantity): string
    {
        return bccomp($quantity, '0', 4) === 0 ? '0.0000' : $this->round(bcdiv($value, $quantity, 5), 4);
    }

    private function round(string $value, int $scale): string
    {
        $half = '0.' . str_repeat('0', $scale) . '5';
        return bcadd($value, bccomp($value, '0', $scale + 1) < 0 ? '-' . $half : $half, $scale);
    }

    private function persist(array $header, array $lines, int $actor): array
    {
        $id = $this->model->createDocument($header);
        $this->persisted($id);
        foreach ($lines as $line) {
            $this->persisted($this->model->createLine($id, $line));
        }
        foreach ($lines as $line) {
            $this->persisted($this->model->updateStock($line, $actor));
        }
        $this->persisted($this->model->audit($id, $actor, $header['folio']));
        return $this->detail($this->model->document($id));
    }

    private function detail(array $document): array
    {
        $document['lineas'] = $this->model->lines((int)$document['iddocumento']);
        return $this->presentDocument($document);
    }

    private function presentDocument(array $document): array
    {
        $document['idproveedor_mrp'] = isset($document['idproveedor_mrp']) ? (string)$document['idproveedor_mrp'] : null;
        $document['proveedor'] ??= null;
        return $document;
    }

    private function invalid(string $field, string $message): never
    {
        throw new InvalidArgumentException(json_encode([$field => $message]));
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir el movimiento.');
        }
    }
}
