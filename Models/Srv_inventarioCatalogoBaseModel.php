<?php

abstract class Srv_inventarioCatalogoBaseModel extends Mysql
{
    use Auditable;

    protected const TABLES = [];
    private string $auditTable;

    public function getTableName(): string { return $this->auditTable; }

    public function lockCatalog(): bool
    {
        $row = $this->select("SELECT GET_LOCK(CONCAT(DATABASE(), '.srv_almacen_catalogos'), 5) AS obtenido");
        return (int)($row['obtenido'] ?? 0) === 1;
    }

    public function unlockCatalog(): void
    {
        $this->select("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.srv_almacen_catalogos')) AS liberado");
    }

    public function rows(string $table, array $parent = []): array
    {
        [$keys, $fields] = static::TABLES[$table];
        $filters = in_array('plantaid', $fields, true) ? [...$keys, 'plantaid'] : $keys;
        $where = $table === 'srv_cat_parametros' ? ['1 = 1'] : ['estado != 0'];
        $params = [];
        foreach ($filters as $key) {
            if (array_key_exists($key, $parent)) {
                $where[] = "$key = ?";
                $params[] = $parent[$key];
            }
        }
        return $this->select_all("SELECT * FROM $table WHERE " . implode(' AND ', $where)
            . ' ORDER BY ' . implode(', ', $keys), $params);
    }

    public function find(string $table, array $identity, bool $lock = false): array|false
    {
        [$keys] = static::TABLES[$table];
        $where = $this->identityWhere($keys);
        $state = $table === 'srv_cat_parametros' ? '' : ' AND estado != 0';
        return $this->select("SELECT * FROM $table WHERE $where$state LIMIT 1" . ($lock ? ' FOR UPDATE' : ''),
            array_values($identity));
    }

    public function duplicate(string $table, array $data, int $except): bool
    {
        [$keys, , $unique] = static::TABLES[$table];
        $where = $this->identityWhere($unique);
        $params = array_map(static fn($field) => $data[$field], $unique);
        return (bool)$this->select("SELECT {$keys[0]} FROM $table WHERE $where AND {$keys[0]} != ? LIMIT 1 FOR UPDATE",
            [...$params, $except]);
    }

    public function create(string $table, array $identity, array $data, int $actor): array
    {
        [$keys, $fields] = static::TABLES[$table];
        $values = array_intersect_key($data, array_flip($fields)) + $identity + ['created_by' => $actor];
        $columns = implode(', ', array_keys($values));
        $markers = implode(', ', array_fill(0, count($values), '?'));
        $sql = "INSERT INTO $table ($columns) VALUES ($markers)";
        if ($identity === []) {
            $id = (int)$this->insert($sql, array_values($values));
            return $id > 0 ? [$keys[0] => $id] : [];
        }
        return $this->update($sql, array_values($values)) ? $identity : [];
    }

    public function change(string $table, array $identity, array $data, int $actor): bool
    {
        [$keys, $fields] = static::TABLES[$table];
        if ($table !== 'srv_cat_parametros') {
            $fields[] = 'estado';
        }
        $values = array_intersect_key($data, array_flip($fields)) + ['updated_by' => $actor];
        $assignments = implode(', ', array_map(static fn($key) => "$key = ?", array_keys($values)));
        $where = $this->identityWhere($keys);
        return $this->update("UPDATE $table SET $assignments, updated_at = NOW() WHERE $where",
            [...array_values($values), ...array_values($identity)]);
    }

    public function audit(string $table, array $identity, AuditAction $action, int $actor): bool
    {
        $this->auditTable = $table;
        $id = reset($identity);
        return $this->logAudit(is_numeric($id) ? (int)$id : 0, $action,
            json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $actor);
    }

    private function identityWhere(array $keys): string
    {
        return implode(' AND ', array_map(static fn($key) => "$key = ?", $keys));
    }
}
