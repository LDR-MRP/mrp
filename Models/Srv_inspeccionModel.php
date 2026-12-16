<?php

class Srv_inspeccionModel extends Mysql
{
    protected string $table = 'srv_tra_inspecciones';

    public function __construct()
    {
        parent::__construct();
    }

    public function get(int $orderId, int $inspectionId): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT * FROM {$this->table} WHERE idorden = ? AND idinspeccion = ? AND estado != 0 LIMIT 1"
        );
        $statement->execute([(int)$orderId, (int)$inspectionId]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    public function list(int $orderId, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min(500, (int)$limit));
        $offset = max(0, (int)$offset);
        $statement = $this->getConexion()->prepare(
            "SELECT i.*, CONCAT(u.nombres, ' ', u.apellidos) AS usuario FROM {$this->table} i
             LEFT JOIN usuarios u ON u.idusuario = i.created_by
             WHERE i.idorden = ? AND i.estado != 0 ORDER BY i.idinspeccion LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute([(int)$orderId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countQualityAttempts(int $orderId): int
    {
        $statement = $this->getConexion()->prepare(
            "SELECT COUNT(*) AS total FROM {$this->table} WHERE idorden = ? AND tipo = ? AND estado != 0 LIMIT 1"
        );
        $statement->execute([(int)$orderId, 'calidad']);
        return (int)$statement->fetchColumn();
    }

    /** respuestas llega serializado por el servicio; aquí solo se persiste. */
    public function create(int $orderId, array $data, int $userId): int
    {
        return (int)parent::insert(
            "INSERT INTO {$this->table}
                (idorden, tipo, intento, resultado, respuestas, observaciones, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [(int)$orderId, $data['tipo'], (int)$data['intento'], $data['resultado'] ?? null,
                $data['respuestas'], $data['observaciones'] ?? null, (int)$userId]
        );
    }
}
