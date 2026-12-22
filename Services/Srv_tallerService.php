<?php

/** Base de los servicios del taller: transacción, candado por planta, permisos y errores. */
abstract class Srv_tallerService
{
    use Loggable;

    /** Estatus en los que se puede programar una actividad. */
    protected const PROGRAMABLES = [Srv_estatusEnum::POR_AUTORIZAR, Srv_estatusEnum::AUTORIZADA, Srv_estatusEnum::EN_PROCESO];
    protected const DUPLICADO = 'Otro usuario guardó un cambio al mismo tiempo. Recarga la página e intenta de nuevo.';
    private const ESPERA_CANDADO = 5;
    public const SIN_AGENDA = 'Falta habilitar la agenda del taller: srv_005';

    protected PDO $db;
    protected Srv_permisosService $policy;
    protected Srv_relojService $reloj;

    /** La base no tiene las tablas de srv_005 (error 1146 de MySQL: la tabla no existe). */
    public static function missingAgenda(Throwable $e): bool
    {
        return $e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1146
            && preg_match('/srv_(cat_lugares|tra_programacion|tra_tramos|tra_tramo_correcciones)\b/', $e->getMessage()) === 1;
    }

    protected function permission(array $user, string $permission, int $module): void
    {
        if (!$this->policy->can($user, $permission, $module)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    /** Planta solicitada o, si no se indica, la del usuario. Otra planta solo con alcance total. */
    protected function plant(array $user, mixed $requested): int
    {
        $own = (int)($user['plantaid'] ?? 0);
        $plantId = (int)($requested ?? $own);
        if ($plantId < 1) {
            $this->invalid(['plantaid' => 'Indica la planta.']);
        }
        if ($plantId !== $own && $this->policy->scopeFilters($user) !== []) {
            throw new Exception('Planta no encontrada.', 404);
        }
        return $plantId;
    }

    /**
     * Serializa los cambios de agenda de una planta. El candado se toma antes de abrir la
     * transacción y se libera después de cerrarla, también cuando hay error.
     */
    protected function withPlant(Srv_agendaModel $model, int $plantId, Closure $operation): mixed
    {
        if (!$model->lockPlant($plantId, self::ESPERA_CANDADO)) {
            throw new Exception('Otro usuario está cambiando la agenda de esta planta. Intenta de nuevo.', 409);
        }
        try {
            return $this->transaction($operation);
        } finally {
            try {
                $model->unlockPlant($plantId);
            } catch (Throwable $e) {
                $this->logMessage($e, LogLevel::CRITICAL, ['accion' => 'liberar_candado_agenda']);
            }
        }
    }

    protected function transaction(Closure $operation): mixed
    {
        $this->persisted($this->db->beginTransaction());
        try {
            $result = $operation();
            $this->persisted($this->db->commit());
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    protected function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    protected function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir la operación.');
        }
    }

    protected function run(Closure $operation, int $code = 200): ServiceResponse
    {
        try {
            $data = $operation();
            return $data instanceof ServiceResponse ? $data : ServiceResponse::success($data, 'Operación exitosa', $code);
        } catch (InvalidArgumentException $e) {
            return ServiceResponse::validation($e->getMessage());
        } catch (Throwable $e) {
            // Respaldo de los índices únicos ante dos escrituras simultáneas.
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                $e = new Exception(static::DUPLICADO, 409);
            }
            if (self::missingAgenda($e)) {
                $this->logMessage($e, LogLevel::CRITICAL, ['accion' => static::class]);
                return ServiceResponse::error(self::SIN_AGENDA, 503);
            }
            $business = !($e instanceof PDOException) && ($e->getCode() >= 400 && $e->getCode() <= 409 || $e->getCode() === 422);
            $this->logMessage($e, $business ? LogLevel::WARNING : LogLevel::CRITICAL, ['accion' => static::class]);
            return ServiceResponse::error($business ? $e->getMessage() : 'No se pudo completar la operación.',
                $business ? (int)$e->getCode() : 500);
        }
    }
}
