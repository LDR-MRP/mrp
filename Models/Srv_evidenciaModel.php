<?php

class Srv_evidenciaModel extends Mysql
{
    protected string $table = 'srv_tra_evidencias';

    public function __construct()
    {
        parent::__construct();
    }

    /** La autorización y el acceso al archivo corresponden al servicio. */
    public function get(int $id): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->table} WHERE idevidencia = ? AND estado != 0 LIMIT 1"
        );
        $statement->execute([(int)$id]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    public function list(int $orderId, array $filters = []): array
    {
        $conditions = ['idorden = ?', 'estado != 0'];
        $params = [(int)$orderId];
        foreach (['etapa', 'tipo_archivo', 'idinspeccion', 'idactividad', 'tipo_documento', 'estado'] as $column) {
            if (isset($filters[$column])) {
                $conditions[] = "{$column} = ?";
                $params[] = in_array($column, ['idinspeccion', 'idactividad'], true) ? (int)$filters[$column] : $filters[$column];
            }
        }
        $limit = max(1, min(500, (int)($filters['limit'] ?? 100)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $where = implode(' AND ', $conditions);
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->table} WHERE {$where} ORDER BY idevidencia LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(int $orderId, array $data, int $userId): int
    {
        return (int)parent::insert(
            "INSERT INTO {$this->table}
                (idorden, etapa, tipo_archivo, idinspeccion, reactivo_clave, ruta, nombre_original, mime, tamano, created_by, idactividad, tipo_documento)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [(int)$orderId, $data['etapa'], $data['tipo_archivo'],
                isset($data['idinspeccion']) ? (int)$data['idinspeccion'] : null,
                $data['reactivo_clave'] ?? null, $data['ruta'], $data['nombre_original'], $data['mime'], (int)$data['tamano'], (int)$userId, $data['idactividad'] ?? null, $data['tipo_documento'] ?? null]
        );
    }
}
