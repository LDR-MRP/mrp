<?php

class Srv_proveedorModel extends Mysql
{
    use Auditable;

    public const TIPO = 'srv_cat_tipos_proveedor';
    public const PROVEEDOR = 'srv_cat_proveedores';
    private const KEYS = [self::TIPO => 'idtipo_proveedor', self::PROVEEDOR => 'idproveedor'];
    private const FIELDS = [
        self::TIPO => ['clave', 'nombre', 'descripcion', 'orden'],
        self::PROVEEDOR => ['idtipo_proveedor', 'razon_social', 'rfc', 'contacto', 'telefono', 'correo'],
    ];
    private string $auditTable = self::TIPO;

    public function getTableName(): string { return $this->auditTable; }

    public function lockCatalog(): bool
    {
        $row = $this->select("SELECT GET_LOCK(CONCAT(DATABASE(), '.srv_proveedores'), 5) AS obtenido");
        return (int)($row['obtenido'] ?? 0) === 1;
    }

    public function unlockCatalog(): void
    {
        $this->select("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.srv_proveedores')) AS liberado");
    }

    public function rows(string $table): array
    {
        $order = $table === self::TIPO ? 'orden, nombre' : 'razon_social, idproveedor';
        return $this->select_all("SELECT * FROM " . $this->table($table) . " WHERE estado != 0 ORDER BY $order");
    }

    public function activeOptions(int $limit = 500, int $offset = 0): array
    {
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);
        return $this->select_all("SELECT idproveedor, razon_social, rfc FROM srv_cat_proveedores
            WHERE estado = 2 ORDER BY razon_social, idproveedor LIMIT {$limit} OFFSET {$offset}");
    }

    public function find(string $table, int $id, bool $lock = false): array|false
    {
        $pk = self::KEYS[$table];
        return $this->select("SELECT * FROM $table WHERE $pk = ? AND estado != 0 LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    public function duplicateRfc(string $rfc, int $except): bool
    {
        return (bool)$this->select('SELECT idproveedor FROM srv_cat_proveedores WHERE rfc = ? AND idproveedor != ? LIMIT 1 FOR UPDATE', [$rfc, $except]);
    }

    public function hasActiveProviders(int $type): bool
    {
        return (bool)$this->select('SELECT idproveedor FROM srv_cat_proveedores WHERE idtipo_proveedor = ? AND estado = 2 LIMIT 1 FOR UPDATE', [$type]);
    }

    public function typeNameExists(string $name, int $except): bool
    {
        return (bool)$this->select('SELECT idtipo_proveedor FROM srv_cat_tipos_proveedor WHERE nombre = ? AND idtipo_proveedor != ? LIMIT 1', [$name, $except]);
    }

    public function keyExists(string $key): bool
    {
        return (bool)$this->select('SELECT idtipo_proveedor FROM srv_cat_tipos_proveedor WHERE clave = ? LIMIT 1', [$key]);
    }

    public function nextOrder(): int
    {
        return (int)$this->select('SELECT COALESCE(MAX(orden), 0) + 1 AS siguiente FROM srv_cat_tipos_proveedor')['siguiente'];
    }

    public function save(string $table, int $id, array $data, int $actor): int
    {
        $values = array_intersect_key($data, array_flip(self::FIELDS[$table]));
        if ($id === 0) {
            $values['created_by'] = $actor;
            $columns = implode(', ', array_keys($values));
            $markers = implode(', ', array_fill(0, count($values), '?'));
            return (int)$this->insert("INSERT INTO $table ($columns) VALUES ($markers)", array_values($values));
        }
        unset($values['clave']);
        $values['updated_by'] = $actor;
        $assignments = implode(', ', array_map(static fn($key) => "$key = ?", array_keys($values)));
        $pk = self::KEYS[$table];
        return $this->update("UPDATE $table SET $assignments, updated_at = NOW() WHERE $pk = ?", [...array_values($values), $id]) ? $id : 0;
    }

    public function setActive(string $table, int $id, bool $active, int $actor): bool
    {
        $pk = self::KEYS[$table];
        return $this->update("UPDATE $table SET estado = ?, updated_by = ?, updated_at = NOW() WHERE $pk = ?", [$active ? 2 : 1, $actor, $id]);
    }

    public function audit(string $table, int $id, AuditAction $action, int $actor): bool
    {
        $this->auditTable = $this->table($table);
        return $this->logAudit($id, $action, '', $actor);
    }

    private function table(string $table): string
    {
        if (!isset(self::KEYS[$table])) {
            throw new LogicException('Catálogo no válido.');
        }
        return $table;
    }
}
