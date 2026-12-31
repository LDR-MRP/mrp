<?php

use Requests\Srv_indicadores\CostoRealRequest;

class Srv_costoRealService
{
    use Loggable;

    private const BATCH = 200;
    private Srv_costoRealModel $model;
    private Srv_permisosService $policy;
    private Srv_costosService $costs;

    public function __construct(?Srv_costoRealModel $model = null, ?Srv_permisosService $policy = null)
    {
        $this->model = $model ?? new Srv_costoRealModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->costs = new Srv_costosService();
    }

    public function filters(array $user): ServiceResponse
    {
        return $this->run($user, function (array $scope): array {
            return $this->model->filters($scope) + [
                'planta_fija' => isset($scope['plantaid']) ? (int)$scope['plantaid'] : null,
                'rubros' => CostoRealRequest::RUBROS,
            ];
        });
    }

    public function query(array $user, array $query): ServiceResponse
    {
        return $this->report($user, $query, false);
    }

    public function excel(array $user, array $query): ServiceResponse
    {
        return $this->report($user, $query, true);
    }

    private function run(array $user, callable $operation): ServiceResponse
    {
        try {
            if (!$this->policy->can($user, 'r', SRV_ORDENES)) {
                return ServiceResponse::error('Sin permiso para consultar órdenes.', 403);
            }
            if (!defined('SRV_TARIFAS') || !$this->policy->can($user, 'r', SRV_TARIFAS)) {
                return ServiceResponse::error('Se requiere permiso de lectura de Tarifas para consultar indicadores.', 403);
            }
            $scope = $this->policy->scopeFilters($user);
            if (array_diff_key($scope, array_flip(['plantaid', 'usuarioid', 'responsableid']))
                || array_filter($scope, static fn($id) => (int)$id <= 0)) {
                return ServiceResponse::error('Sin alcance de planta.', 403);
            }
            return ServiceResponse::success($operation($scope));
        } catch (InvalidArgumentException $e) {
            $errors = json_decode($e->getMessage(), true);
            return ServiceResponse::validation($errors['errors'] ?? $errors);
        } catch (DomainException $e) {
            return ServiceResponse::error($e->getMessage(), 403);
        } catch (Throwable $e) {
            $this->logMessage('Error en el indicador de costo real.', LogLevel::ERROR,
                ['excepcion' => get_class($e), 'linea' => $e->getLine()]);
            return ServiceResponse::error('No se pudo generar el indicador de costo real.', 500);
        }
    }

    private function report(array $user, array $query, bool $excel): ServiceResponse
    {
        return $this->run($user, function (array $scope) use ($query, $excel) {
            $request = new CostoRealRequest($query, $excel);
            $request->validate();
            $filters = array_diff_key($request->all(), array_flip(['usuarioid', 'responsableid']));
            if (isset($scope['plantaid'], $filters['plantaid']) && $filters['plantaid'] !== (int)$scope['plantaid']) {
                throw new DomainException('Planta fuera de alcance.');
            }
            $filters = array_replace($filters, $scope);
            if (isset($filters['tipo_servicio']) && !$this->model->hasType($filters['tipo_servicio'])) {
                throw new InvalidArgumentException(json_encode(['tipo_servicio' => 'Tipo de servicio desconocido.']));
            }
            $rows = $this->rows($filters, $excel);
            if ($excel) {
                return (new Srv_costoRealExcelService())->build($rows, $filters['rubros']);
            }
            return $this->paginate($rows, $filters);
        });
    }

    private function rows(array $filters, bool $excel): Generator
    {
        // El historial usa CURRENT_TIMESTAMP de la sesión. El periodo es civil de México.
        $mexico = new DateTimeZone('America/Mexico_City');
        $database = $this->model->databaseZone();
        $start = new DateTimeImmutable($filters['desde'], $mexico);
        $end = (new DateTimeImmutable($filters['hasta'], $mexico))->modify('+1 day');
        $filters['desde'] = $start->setTimezone($database)->format('Y-m-d H:i:s');
        $filters['hasta'] = $end->setTimezone($database)->format('Y-m-d H:i:s');
        $after = 0;
        do {
            $orders = $this->model->orders($filters, $after, self::BATCH);
            if (!$orders) {
                return;
            }
            $sources = $this->sources($orders, $filters['rubros']);
            if ($excel && in_array('mano_obra', $filters['rubros'], true)) {
                foreach ($this->model->approvedOvertime(array_column($orders, 'idorden')) as $group) {
                    $sources[$group['idorden']]['overtime'][] = $group;
                }
            }
            foreach ($orders as $order) {
                $after = (int)$order['idorden'];
                $order['fecha'] = (new DateTimeImmutable($order['fecha'], $database))
                    ->setTimezone($mexico)->format('Y-m-d');
                $source = $sources[$after] ?? [];
                $row = $this->orderRow($order, $source, $filters['rubros']);
                if ($excel && isset($row['mano_obra'])) {
                    $row += Srv_tiemposService::overtimeSummary($source['overtime'] ?? [], true);
                }
                yield $row;
            }
        } while (count($orders) === self::BATCH);
    }

    private function sources(array $orders, array $rubros): array
    {
        $ids = array_column($orders, 'idorden');
        $data = [];
        if (in_array('materiales', $rubros, true)) {
            $manual = $stock = [];
            foreach ($orders as $order) {
                if ($this->costs->isHistorical($order)) {
                    $manual[] = $order['idorden'];
                } else {
                    $stock[] = $order['idorden'];
                }
            }
            foreach ($manual ? $this->model->historicalMaterials($manual) : [] as $row) {
                $data[$row['idorden']]['materials'][] = $row;
            }
            foreach ($stock ? $this->model->consumption($stock) : [] as $row) {
                $data[$row['idorden']]['consumption'][] = $row;
            }
        }
        if (in_array('servicios_externos', $rubros, true)) {
            foreach ($this->model->suppliers($ids) as $row) {
                $data[$row['idorden']]['activities'][] = $row;
            }
        }
        if (in_array('mano_obra', $rubros, true)) {
            foreach ($this->model->labor($ids) as $row) {
                $id = $row['idorden'];
                if ((int)$row['tramos'] === 0 && ($row['horas_reales'] !== null || $row['costo_real'] !== null)) {
                    $data[$id]['manual'] = true;
                }
                $data[$id]['activities'][] = $row;
            }
        }
        return $data;
    }

    private function orderRow(array $order, array $sources, array $rubros): array
    {
        $historical = $this->costs->isHistorical($order);
        $real = $this->costs->calculate($sources['activities'] ?? [], $sources['materials'] ?? [],
            $historical ? null : ($sources['consumption'] ?? []), true)['real'];
        $row = [
            'idorden' => (int)$order['idorden'], 'folio' => $order['folio'], 'vin' => $order['vin'],
            'estatus' => $order['estatus'], 'fecha' => $order['fecha'],
            'tipo_servicio' => [
                'id' => $order['idtipo_servicio'] === null ? null : (int)$order['idtipo_servicio'],
                'clave' => $order['tipo_servicio'], 'nombre' => $order['tipo_nombre'] ?? $order['tipo_servicio'],
            ],
            'modelo' => $order['vin_modelo'] ?? 'Sin modelo',
            'cancelada' => $order['estatus'] === Srv_estatusEnum::CANCELADA->value,
            'historica' => $historical,
        ];
        if (in_array('mano_obra', $rubros, true)) {
            $row['mano_obra_manual'] = $sources['manual'] ?? false;
        }
        $row['total'] = '0.00';
        foreach ($rubros as $key) {
            $row[$key] = $real[$key];
            $row['total'] = bcadd($row['total'], $real[$key], 2);
        }
        return $row;
    }

    public static function group(array &$groups, array $row, string $field, array $rubros): void
    {
        $key = $field === 'tipo_servicio' ? $row[$field]['clave'] : $row[$field];
        $groups[$key] ??= [$field => $row[$field], 'ot' => 0, 'total' => '0.00']
            + array_fill_keys($rubros, '0.00');
        ++$groups[$key]['ot'];
        foreach (array_merge($rubros, ['total']) as $amount) {
            $groups[$key][$amount] = bcadd($groups[$key][$amount], $row[$amount], 2);
        }
    }

    private function paginate(Generator $rows, array $filters): array
    {
        $page = $filters['pagina'];
        $limit = $filters['limite'];
        $offset = ($page - 1) * $limit;
        $field = $filters['agrupar'];
        $total = '0.00';
        $count = 0;
        $items = $groups = [];
        foreach ($rows as $row) {
            $total = bcadd($total, $row['total'], 2);
            if ($field !== 'ot') {
                self::group($groups, $row, $field, $filters['rubros']);
            } elseif ($count >= $offset && count($items) < $limit) {
                $items[] = $row;
            }
            ++$count;
        }
        if ($field !== 'ot') {
            $items = array_slice(array_values($groups), $offset, $limit);
        }
        return [
            'total' => $total, 'ot' => $count,
            'promedio_ot' => $count ? bcadd(bcdiv($total, (string)$count, 3), '0.005', 2) : '0.00',
            'agrupacion' => $field, 'filas' => $items, 'pagina' => $page, 'limite' => $limit,
            'total_filas' => $field === 'ot' ? $count : count($groups),
        ];
    }
}
