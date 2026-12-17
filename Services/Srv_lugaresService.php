<?php

/** Lugares de trabajo por planta. Usa los permisos de SRV_CATALOGOS. */
class Srv_lugaresService extends Srv_tallerService
{
    protected const DUPLICADO = 'Ya existe un lugar con ese nombre. Recarga la página e intenta de nuevo.';

    private Srv_lugarModel $lugarModel;

    public function __construct(
        ?Srv_lugarModel $lugarModel = null, ?Srv_permisosService $policy = null, ?Srv_relojService $reloj = null
    ) {
        $this->lugarModel = $lugarModel ?? new Srv_lugarModel();
        $this->db = $this->lugarModel->getConexion();
        $this->policy = $policy ?? new Srv_permisosService();
        $this->reloj = $reloj ?? new Srv_relojService();
    }

    public function index(array $filters, array $user): ServiceResponse
    {
        return $this->run(function () use ($filters, $user): array {
            $this->permission($user, 'r', SRV_CATALOGOS);
            return array_map($this->data(...), $this->lugarModel->byPlant($this->plant($user, $filters['plantaid'] ?? null)));
        });
    }

    public function store(array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($payload, $user): array {
            $this->permission($user, 'w', SRV_CATALOGOS);
            $plantId = $this->plant($user, $payload['plantaid'] ?? null);
            return $this->transaction(function () use ($plantId, $payload, $user): array {
                $this->unique($plantId, $payload['nombre']);
                $id = $this->lugarModel->create($plantId, $payload['nombre'], $this->reloj->now(), (int)$user['id']);
                $this->persisted($id);
                $this->audit($id, AuditAction::CREATED, "Alta de lugar «{$payload['nombre']}».", $user);
                return $this->data($this->lugarModel->find($id));
            });
        }, 201);
    }

    public function update(int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $payload, $user): array {
            $this->permission($user, 'u', SRV_CATALOGOS);
            return $this->transaction(function () use ($id, $payload, $user): array {
                $place = $this->lock($id, $user);
                if ((int)$place['estado'] !== 2) {
                    throw new Exception('El lugar está inactivo. Reactívalo para editarlo.', 409);
                }
                $this->unique((int)$place['plantaid'], $payload['nombre'], $id);
                $this->persisted($this->lugarModel->rename($id, $payload['nombre'], $this->reloj->now(), (int)$user['id']));
                $this->audit($id, AuditAction::UPDATED, "Cambio de nombre de «{$place['nombre']}» a «{$payload['nombre']}».", $user);
                return $this->data($this->lugarModel->find($id));
            });
        });
    }

    /** Inactivar no toca lo ya programado: solo impide elegir el lugar en programaciones nuevas. */
    public function status(int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $active, $user): array {
            $this->permission($user, 'd', SRV_CATALOGOS);
            return $this->transaction(function () use ($id, $active, $user): array {
                $place = $this->lock($id, $user);
                if (((int)$place['estado'] === 2) === $active) {
                    throw new Exception('El lugar ya está ' . ($active ? 'activo.' : 'inactivo.'), 409);
                }
                $this->persisted($this->lugarModel->setActive($id, $active, $this->reloj->now(), (int)$user['id']));
                $this->audit($id, $active ? AuditAction::REACTIVATED : AuditAction::UPDATED,
                    ($active ? 'Reactivación' : 'Inactivación') . " de lugar «{$place['nombre']}».", $user);
                return $this->data($this->lugarModel->find($id));
            });
        });
    }

    private function lock(int $id, array $user): array
    {
        $place = $this->lugarModel->lock($id);
        if (!$place || ((int)$place['plantaid'] !== (int)($user['plantaid'] ?? 0) && $this->policy->scopeFilters($user) !== [])) {
            throw new Exception('Lugar no encontrado.', 404);
        }
        return $place;
    }

    private function unique(int $plantId, string $name, int $exceptId = 0): void
    {
        $other = $this->lugarModel->findByName($plantId, $name, $exceptId);
        if ($other) {
            throw new Exception((int)$other['estado'] === 2
                ? "Ya existe un lugar llamado «{$name}» en la planta."
                : "Ya existe un lugar llamado «{$name}» en la planta, en estado inactivo. Puedes reactivarlo.", 409);
        }
    }

    private function audit(int $id, AuditAction $action, string $comment, array $user): void
    {
        $this->persisted($this->lugarModel->logAudit($id, $action, $comment, (int)$user['id']));
    }

    private function data(array $row): array
    {
        return ['idlugar' => (int)$row['idlugar'], 'plantaid' => (int)$row['plantaid'],
            'nombre' => $row['nombre'], 'activo' => (int)$row['estado'] === 2];
    }
}
