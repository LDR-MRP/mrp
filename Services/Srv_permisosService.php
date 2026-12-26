<?php

class Srv_permisosService
{
    /** Permisos del módulo por rol, durante la vida de esta instancia. */
    private array $permisos = [];

    /** Sin $modulo evalúa SRV_ORDENES. */
    public function can(array $user, string $permiso, ?int $modulo = null): bool
    {
        if (!in_array($permiso, ['r', 'w', 'u', 'd'], true) || empty($user['rolid'])) {
            return false;
        }
        $roleId = (int)$user['rolid'];
        if (!array_key_exists($roleId, $this->permisos)) {
            $this->permisos[$roleId] = (new PermisosModel())->permisosModulo($roleId);
        }
        return (int)($this->permisos[$roleId][$modulo ?? SRV_ORDENES][$permiso] ?? 0) === 1;
    }

    public function canView(array $user, array $orden): bool
    {
        $role = RoleEnum::tryFrom((int)($user['rolid'] ?? 0));
        if ($role !== null) {
            return $role->canView($user, $orden);
        }
        $plantId = (int)($user['plantaid'] ?? 0);
        return $plantId > 0 && $plantId === (int)($orden['plantaid'] ?? 0);
    }

    public function scopeFilters(array $user): array
    {
        $role = RoleEnum::tryFrom((int)($user['rolid'] ?? 0));
        if ($role !== null) {
            $filters = $role->getSQLFilters($user);
            return is_array($filters) ? $filters : ['idorden' => 0];
        }
        $plantId = (int)($user['plantaid'] ?? 0);
        return $plantId > 0 ? ['plantaid' => $plantId] : ['idorden' => 0];
    }

    /** En almacén, los alcances propio y planta se limitan a la planta del usuario. */
    public function plantScopeFilters(array $user): array
    {
        $scope = $this->scopeFilters($user);
        return $scope === [] ? [] : ['plantaid' => isset($scope['idorden']) ? 0 : max(0, (int)($user['plantaid'] ?? 0))];
    }

    public function canViewPlant(array $user, int $plant): bool
    {
        $scope = $this->plantScopeFilters($user);
        return $plant > 0 && ($scope === [] || $scope['plantaid'] === $plant);
    }

    /** @return string[] Valores de acciones para acciones_permitidas del contrato. */
    public function allowedActions(array $user, array $orden): array
    {
        if (!$this->canView($user, $orden)) {
            return [];
        }
        $status = Srv_estatusEnum::tryFrom((string)($orden['estatus'] ?? ''));
        if ($status === null) {
            return [];
        }
        $actions = [];
        foreach (Srv_accionEnum::allowedFor($status) as $action) {
            if ($action !== Srv_accionEnum::INICIAR && $this->can($user, $action->permission())) {
                $actions[] = $action->value;
            }
        }
        return $actions;
    }
}
