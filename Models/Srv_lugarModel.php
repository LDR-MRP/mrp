<?php

/** Lugares de trabajo por planta. Las fechas llegan del servicio, en hora de México. */
class Srv_lugarModel extends Mysql
{
    use Auditable;

    public function __construct()
    {
        parent::__construct();
    }

    public function getTableName(): string
    {
        return 'srv_cat_lugares';
    }

    public function byPlant(int $plantId, bool $onlyActive = false): array
    {
        return $this->select_all(
            'SELECT idlugar, plantaid, nombre, estado FROM srv_cat_lugares
             WHERE plantaid = ? AND ' . ($onlyActive ? 'estado = 2' : 'estado != 0') . ' ORDER BY nombre, idlugar',
            [$plantId]
        );
    }

    public function find(int $id): array|false
    {
        return $this->select(
            'SELECT idlugar, plantaid, nombre, estado FROM srv_cat_lugares WHERE idlugar = ? AND estado != 0 LIMIT 1', [$id]
        );
    }

    /** El servicio debe abrir la transacción antes. */
    public function lock(int $id): array|false
    {
        return $this->select(
            'SELECT idlugar, plantaid, nombre, estado FROM srv_cat_lugares
             WHERE idlugar = ? AND estado != 0 LIMIT 1 FOR UPDATE', [$id]
        );
    }

    /** La comparación usa el cotejamiento de la columna: ignora mayúsculas y acentos. */
    public function findByName(int $plantId, string $name, int $exceptId = 0): array|false
    {
        return $this->select(
            'SELECT idlugar, estado FROM srv_cat_lugares WHERE plantaid = ? AND nombre = ? AND idlugar != ? LIMIT 1',
            [$plantId, $name, $exceptId]
        );
    }

    public function create(int $plantId, string $name, string $now, int $userId): int
    {
        return (int)$this->insert(
            'INSERT INTO srv_cat_lugares (plantaid, nombre, created_at, created_by) VALUES (?, ?, ?, ?)',
            [$plantId, $name, $now, $userId]
        );
    }

    public function rename(int $id, string $name, string $now, int $userId): bool
    {
        return (bool)$this->update(
            'UPDATE srv_cat_lugares SET nombre = ?, updated_at = ?, updated_by = ? WHERE idlugar = ? AND estado != 0',
            [$name, $now, $userId, $id]
        );
    }

    public function setActive(int $id, bool $active, string $now, int $userId): bool
    {
        return (bool)$this->update(
            'UPDATE srv_cat_lugares SET estado = ?, updated_at = ?, updated_by = ? WHERE idlugar = ? AND estado != 0',
            [$active ? 2 : 1, $now, $userId, $id]
        );
    }
}
