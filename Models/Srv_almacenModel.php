<?php

class Srv_almacenModel extends Srv_inventarioCatalogoBaseModel
{
    public const ALMACEN = 'srv_cat_almacenes';
    public const NIVEL = 'srv_cat_niveles_inventario';
    protected const TABLES = [
        self::ALMACEN => [['idalmacen'], ['plantaid', 'clave', 'nombre', 'responsableid'], ['plantaid', 'clave']],
        self::NIVEL => [['idalmacen', 'idinsumo'], ['minimo', 'punto_reorden', 'maximo']],
    ];

    public function rows(string $table, array $parent = []): array
    {
        if ($table !== self::ALMACEN || array_diff_key($parent, ['plantaid' => true])) {
            return parent::rows($table, $parent);
        }
        $scope = isset($parent['plantaid']) ? ' AND a.plantaid = ?' : '';
        return $this->select_all("SELECT a.*, CONCAT(u.nombres, ' ', u.apellidos) AS responsable
            FROM srv_cat_almacenes a LEFT JOIN usuarios u ON u.idusuario = a.responsableid
            WHERE a.estado != 0$scope ORDER BY a.idalmacen", array_values($parent));
    }

    public function find(string $table, array $identity, bool $lock = false): array|false
    {
        if ($table !== self::ALMACEN || $lock) {
            return parent::find($table, $identity, $lock);
        }
        return $this->select("SELECT a.*, CONCAT(u.nombres, ' ', u.apellidos) AS responsable
            FROM srv_cat_almacenes a LEFT JOIN usuarios u ON u.idusuario = a.responsableid
            WHERE a.idalmacen = ? AND a.estado != 0 LIMIT 1", [$identity['idalmacen']]);
    }

    public function activeSupply(int $id): bool
    {
        return (int)($this->select('SELECT estado FROM srv_cat_insumos WHERE idinsumo = ? LIMIT 1 FOR UPDATE', [$id])['estado'] ?? 0) === 2;
    }

    public function activeResponsible(int $id): bool
    {
        return (bool)$this->select('SELECT idusuario FROM usuarios WHERE idusuario = ? AND status = 1 LIMIT 1 FOR UPDATE', [$id]);
    }

    public function users(string $query): array
    {
        $pattern = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        return $this->select_all("SELECT idusuario AS id, CONCAT(nombres, ' ', apellidos) AS nombre
            FROM usuarios WHERE status = 1 AND CONCAT(nombres, ' ', apellidos) LIKE ? ESCAPE '!'
            ORDER BY nombre, idusuario LIMIT 20", [$pattern]);
    }

    public function hasStock(int $id): bool
    {
        return (bool)$this->select('SELECT idinsumo FROM srv_tra_existencias WHERE idalmacen = ? AND cantidad > 0 LIMIT 1 FOR UPDATE', [$id]);
    }
}
