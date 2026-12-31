<?php

class Srv_tarifasService
{
    use Loggable;

    public const FACTOR_ERROR = 'Indica un factor de 1.01 a 5.00 con dos decimales.';

    private Srv_tarifaModel $model;
    private Srv_permisosService $policy;
    private PDO $db;

    public function __construct(?Srv_tarifaModel $model = null, ?Srv_permisosService $policy = null)
    {
        $this->model = $model ?? new Srv_tarifaModel();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->db = $this->model->getConexion();
    }

    /** Redondea cantidades no negativas representadas como cadenas decimales. */
    public static function halfUp(string $value, int $scale): string
    {
        return bcadd($value, '0.' . str_repeat('0', $scale) . '5', $scale);
    }

    public static function calculateRate(string $salary, string $hours): string
    {
        return self::halfUp(bcdiv($salary, $hours, 5), 4);
    }

    public static function calculateActivityCost(string $hours, string $rate): string
    {
        return self::halfUp(bcmul($hours, $rate, 3), 2);
    }

    public static function validOvertimeFactor(mixed $factor): bool
    {
        return is_string($factor) && preg_match('/^[1-5]\.[0-9]{2}$/D', $factor)
            && bccomp($factor, '1.00', 2) > 0 && bccomp($factor, '5.00', 2) <= 0;
    }

    public function overtimeFactor(array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, 0, fn() => ['factor' => $this->readOvertimeFactor()]);
    }

    public function updateOvertimeFactor(array $payload, array $user): ServiceResponse
    {
        return $this->run($user, 'u', __FUNCTION__, 0, function () use ($payload, $user) {
            $factor = $payload['factor'] ?? null;
            if (!self::validOvertimeFactor($factor)) {
                throw new InvalidArgumentException(json_encode(['factor' => self::FACTOR_ERROR]));
            }
            $previous = $this->readOvertimeFactor(true);
            if ($previous !== $factor) {
                $this->persisted($this->model->updateOvertimeFactor($previous, $factor, (int)$user['id']));
            }
            return ['factor' => $factor];
        }, true);
    }

    public function lockOvertimeFactor(): string
    {
        $factor = $this->readOvertimeFactor(true);
        if (!self::validOvertimeFactor($factor)) {
            throw new Exception('El factor de horas extra configurado no es válido.', 409);
        }
        return $factor;
    }

    private function readOvertimeFactor(bool $lock = false): string
    {
        $factor = $this->model->overtimeFactor($lock);
        if ($factor === false) {
            throw new Exception('Factor de horas extra no encontrado.', 404);
        }
        return $factor;
    }

    public function index(array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, 0, fn() => $this->model->technicians((int)$user['plantaid'], SRV_BANDEJA));
    }

    public function history(int $technician, array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, $technician, function () use ($technician, $user) {
            $this->eligible($technician, $user);
            return $this->model->history($technician);
        });
    }

    public function periods(array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, 0, fn() => $this->model->periods());
    }

    public function save(int $technician, array $payload, array $user, bool $create): ServiceResponse
    {
        return $this->run($user, $create ? 'w' : 'u', __FUNCTION__, $technician, function () use ($technician, $payload, $user, $create) {
            $this->eligible($technician, $user);
            $period = $this->period((int)$payload['idperiodo'], true);
            $previous = $this->model->find($technician, true);
            if ($create && $previous) {
                throw new Exception('El técnico ya tiene una tarifa configurada.', 409);
            }
            if (!$create && !$previous) {
                throw new Exception('Tarifa no encontrada.', 404);
            }
            $salary = $this->decimal($payload['salario_neto'] ?? null, 'salario_neto', 12);
            $row = [
                'idtarifa' => $previous['idtarifa'] ?? null, 'tecnicoid' => $technician,
                'idperiodo' => (int)$period['idperiodo'], 'salario_neto' => $salary,
                'horas_periodo' => $period['horas'], 'estado' => $previous['estado'] ?? 2,
            ];
            $row['tarifa_hora'] = $this->rate($row);
            return $this->persistVersion($row, $create ? 'alta' : 'cambio_salario',
                $create ? AuditAction::CREATED : AuditAction::UPDATED, (int)$user['id']);
        }, true, $create ? 201 : 200);
    }

    public function status(int $technician, bool $active, array $user): ServiceResponse
    {
        return $this->run($user, 'd', __FUNCTION__, $technician, function () use ($technician, $active, $user) {
            $this->eligible($technician, $user);
            $periods = $this->model->periods(true);
            $row = $this->model->find($technician, true);
            if (!$row) {
                throw new Exception('Tarifa no encontrada.', 404);
            }
            $state = $active ? 2 : 1;
            if ((int)$row['estado'] === $state) {
                return ['idtarifa' => (int)$row['idtarifa'], 'tecnicoid' => $technician];
            }
            $row['estado'] = $state;
            if ($active) {
                $period = $this->periodFrom($periods, (int)$row['idperiodo']);
                $row['horas_periodo'] = $period['horas'];
                $row['tarifa_hora'] = $this->rate($row);
            }
            return $this->persistVersion($row, $active ? 'reactivacion' : 'baja',
                $active ? AuditAction::REACTIVATED : AuditAction::DELETED, (int)$user['id']);
        }, true);
    }

    public function preview(int $period, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, 'r', __FUNCTION__, $period, function () use ($period, $payload) {
            $current = $this->period($period);
            $hours = $this->hours($payload);
            return ['tecnicos_afectados' => bccomp($hours, $current['horas'], 2) === 0 ? 0 : count($this->model->affected($period))];
        });
    }

    public function updatePeriod(int $period, array $payload, array $user): ServiceResponse
    {
        return $this->run($user, 'u', __FUNCTION__, $period, function () use ($period, $payload, $user) {
            $current = $this->period($period, true);
            $hours = $this->hours($payload);
            if (bccomp($hours, $current['horas'], 2) === 0) {
                return ['tecnicos_afectados' => 0];
            }
            $actor = (int)$user['id'];
            $affected = $this->model->affected($period, true);
            $this->persisted($this->model->updateHours($period, $hours, $actor));
            foreach ($affected as $row) {
                $row['horas_periodo'] = $hours;
                $row['tarifa_hora'] = $this->rate($row);
                $this->persistVersion($row, 'recalculo_periodo', AuditAction::UPDATED, $actor);
            }
            $this->persisted($this->model->audit($period, AuditAction::UPDATED, $actor, true));
            return ['tecnicos_afectados' => count($affected)];
        }, true);
    }

    /** Uso interno del bloque 3: el llamador controla la transacción y la elegibilidad. */
    public function lockActiveRate(int $technician): array
    {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Se requiere una transacción abierta.');
        }
        $row = $this->model->find($technician, true);
        $version = $row && (int)$row['estado'] === 2 ? $this->model->latestHistory((int)$row['idtarifa']) : false;
        if (!$version || (int)$version['estado_tarifa'] !== 2) {
            throw new Exception('El técnico no tiene salario activo configurado.', 422);
        }
        return ['tarifa_hora' => $version['tarifa_hora'], 'idhistorial_tarifa' => (int)$version['idhistorial_tarifa']];
    }

    /** Técnicos de la planta de la OT, sin revelar salarios ni tarifas sin permiso. */
    public function estimateOptions(int $plant, bool $canReadRates): array
    {
        return array_map(static function (array $row) use ($canReadRates): array {
            $active = (int)($row['estado'] ?? 0) === 2 && isset($row['tarifa_hora']);
            return [
                'tecnicoid' => (int)$row['tecnicoid'], 'nombre' => $row['nombre'],
                'tarifa_vigente' => $active, 'tarifa_hora' => $active && $canReadRates ? $row['tarifa_hora'] : null,
            ];
        }, $this->model->technicians($plant, SRV_BANDEJA));
    }

    /** Estimado de una actividad pendiente, dentro de la transacción que bloquea la OT. */
    public function estimateAssignment(array $activity, array $order, string $now): array
    {
        $technician = filter_var($activity['tecnicoid'] ?? null, FILTER_VALIDATE_INT);
        if (is_bool($activity['tecnicoid'] ?? null) || !$technician || $technician < 1 || !$this->model->eligible($technician, (int)$order['plantaid'], SRV_BANDEJA)) {
            throw new InvalidArgumentException(json_encode(['tecnicoid' => 'Selecciona un técnico activo elegible de la planta de la OT.']));
        }
        try {
            $values = $this->lockActiveRate($technician) + ['tecnicoid' => $technician, 'tarifa_asignada_at' => $now];
        } catch (Exception $e) {
            if ($e->getCode() !== 422) throw $e;
            throw new InvalidArgumentException(json_encode(['tecnicoid' => $e->getMessage()]), 422, $e);
        }
        $hours = $activity['horas_estimadas'] ?? null;
        if (!is_numeric($hours) || !is_finite((float)$hours) || (float)$hours < 0 || (float)$hours > 999999.99) {
            throw new InvalidArgumentException(json_encode(['horas_estimadas' => 'Captura horas estimadas válidas.']));
        }
        $values['horas_estimadas'] = number_format((float)$hours, 2, '.', '');
        $values['costo_estimado'] = self::calculateActivityCost($values['horas_estimadas'], (string)$values['tarifa_hora']);
        if (bccomp($values['costo_estimado'], '999999999999.99', 2) > 0) {
            throw new InvalidArgumentException(json_encode(['horas_estimadas' => 'El importe estimado excede el límite permitido.']));
        }
        return $values;
    }

    /** La OT debe estar bloqueada por el llamador; una asignación existente conserva su tarifa. */
    public function assignment(array $activity, int $technician, array $order, Srv_tramoModel $segments, string $now): array
    {
        if ((int)($activity['tecnicoid'] ?? 0) === $technician) {
            return [];
        }
        if (!empty($activity['fecha_inicio']) || !empty($activity['fecha_fin'])
            || isset($activity['horas_reales']) || in_array((int)$activity['idactividad'],
                $segments->measuredActivities((int)$order['idorden']), true)) {
            throw new Exception('La actividad ya tiene trabajo registrado; no se puede cambiar de técnico.', 409);
        }
        $values = $this->lockActiveRate($technician) + ['tecnicoid' => $technician, 'tarifa_asignada_at' => $now];
        if ($order['estatus'] === Srv_estatusEnum::POR_AUTORIZAR->value) {
            $values['costo_estimado'] = self::calculateActivityCost(
                (string)$activity['horas_estimadas'], (string)$values['tarifa_hora']);
        }
        return $values;
    }

    private function eligible(int $technician, array $user): void
    {
        if (!$this->model->eligible($technician, (int)($user['plantaid'] ?? 0), SRV_BANDEJA)) {
            throw new InvalidArgumentException(json_encode(['tecnicoid' => 'Selecciona un técnico activo elegible de la planta.']));
        }
    }

    private function period(int $id, bool $lock = false): array
    {
        return $this->periodFrom($this->model->periods($lock), $id);
    }

    private function periodFrom(array $periods, int $id): array
    {
        foreach ($periods as $period) {
            if ((int)$period['idperiodo'] === $id && (int)$period['estado'] === 2) {
                return $period;
            }
        }
        throw new InvalidArgumentException(json_encode(['idperiodo' => 'Selecciona un periodo activo.']));
    }

    private function decimal(mixed $value, string $field, int $digits): string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]{1,' . $digits . '}(\.[0-9]{1,2})?$/D', (string)$value)) {
            throw new InvalidArgumentException(json_encode([$field => 'Valor decimal no válido.']));
        }
        return bcadd((string)$value, '0', 2);
    }

    private function hours(array $payload): string
    {
        $hours = $this->decimal($payload['horas'] ?? null, 'horas', 6);
        if (bccomp($hours, '0', 2) <= 0) {
            throw new InvalidArgumentException(json_encode(['horas' => 'Las horas deben ser positivas.']));
        }
        return $hours;
    }

    private function rate(array $row): string
    {
        $rate = self::calculateRate($row['salario_neto'], $row['horas_periodo']);
        if (bccomp($rate, '9999999999.9999', 4) > 0) {
            throw new InvalidArgumentException(json_encode(['salario_neto' => 'La tarifa resultante excede el límite permitido.']));
        }
        return $rate;
    }

    private function persistVersion(array $row, string $action, AuditAction $audit, int $actor): array
    {
        $row['idtarifa'] = $this->model->save($row, $actor);
        $this->persisted($row['idtarifa']);
        $version = $this->model->version($row, $action, $actor);
        $this->persisted($version);
        $this->persisted($this->model->audit($row['idtarifa'], $audit, $actor));
        return ['idtarifa' => $row['idtarifa'], 'tecnicoid' => (int)$row['tecnicoid'], 'idhistorial_tarifa' => $version];
    }

    private function persisted(mixed $value): void
    {
        if (!$value) {
            throw new RuntimeException('No se pudo persistir la operación.');
        }
    }

    private function run(array $user, string $permission, string $operationName, int $id, Closure $operation, bool $write = false, int $code = 200): ServiceResponse
    {
        try {
            if (!$this->policy->can($user, $permission, SRV_TARIFAS)) {
                throw new Exception('No tienes permiso para esta acción.', 403);
            }
            if ($write) {
                $this->persisted($this->db->beginTransaction());
            }
            $result = $operation();
            if ($write) {
                $this->persisted($this->db->commit());
            }
            return ServiceResponse::success($result, 'Operación exitosa', $code);
        } catch (Throwable $e) {
            if ($write && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                return ServiceResponse::validation($e->getMessage());
            }
            $business = $e instanceof Exception && !$e instanceof PDOException && $e->getCode() >= 400 && $e->getCode() <= 409;
            $errorCode = $business ? (int)$e->getCode() : 500;
            $this->logMessage(sprintf('Tarifas %s, ID %d, código %d.', $operationName, $id, $errorCode),
                $business ? LogLevel::WARNING : LogLevel::ERROR);
            return ServiceResponse::error($business ? $e->getMessage() : 'No se pudo completar la operación.', $errorCode);
        }
    }
}
