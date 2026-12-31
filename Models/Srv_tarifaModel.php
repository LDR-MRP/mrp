<?php

class Srv_tarifaModel extends Mysql
{
    use Auditable;

    private string $auditTable = 'srv_cat_tarifas_tecnico';
    private const OVERTIME_FACTOR = 'SRV_HE_FACTOR';

    public function getTableName(): string { return $this->auditTable; }

    public function technicians(int $plant, int $module): array
    {
        return $this->select_all(
            "SELECT u.idusuario AS tecnicoid, CONCAT(u.nombres, ' ', u.apellidos) AS nombre,
                    t.idtarifa, t.idperiodo, t.salario_neto, t.horas_periodo, t.tarifa_hora, t.estado
             FROM usuarios u LEFT JOIN srv_cat_tarifas_tecnico t ON t.tecnicoid = u.idusuario
             WHERE u.plantaid = ? AND u.status = 1
               AND EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = u.rolid AND p.moduloid = ? AND p.r = 1)
             ORDER BY nombre, u.idusuario", [$plant, $module]);
    }

    public function eligible(int $technician, int $plant, int $module): bool
    {
        return (bool)$this->select(
            'SELECT u.idusuario FROM usuarios u WHERE u.idusuario = ? AND u.plantaid = ? AND u.status = 1
             AND EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = u.rolid AND p.moduloid = ? AND p.r = 1) LIMIT 1',
            [$technician, $plant, $module]);
    }

    public function periods(bool $lock = false): array
    {
        return $this->select_all('SELECT idperiodo, clave, nombre, horas, estado FROM srv_cat_periodos_salario ORDER BY idperiodo' . ($lock ? ' FOR UPDATE' : ''));
    }

    public function find(int $technician, bool $lock = false): array|false
    {
        return $this->select('SELECT idtarifa, tecnicoid, idperiodo, salario_neto, horas_periodo, tarifa_hora, estado
            FROM srv_cat_tarifas_tecnico WHERE tecnicoid = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), [$technician]);
    }

    public function affected(int $period, bool $lock = false): array
    {
        return $this->select_all('SELECT idtarifa, tecnicoid, idperiodo, salario_neto, horas_periodo, tarifa_hora, estado
            FROM srv_cat_tarifas_tecnico WHERE idperiodo = ? AND estado = 2 ORDER BY idtarifa' . ($lock ? ' FOR UPDATE' : ''), [$period]);
    }

    public function history(int $technician): array
    {
        return $this->select_all('SELECT idhistorial_tarifa, idtarifa, tecnicoid, idperiodo, salario_neto, horas_periodo,
            tarifa_hora, estado_tarifa, accion, motivo, created_at, created_by FROM srv_tra_tarifas_historial
            WHERE tecnicoid = ? ORDER BY idhistorial_tarifa DESC', [$technician]);
    }

    public function latestHistory(int $rate): array|false
    {
        return $this->select('SELECT idhistorial_tarifa, tarifa_hora, estado_tarifa FROM srv_tra_tarifas_historial
            WHERE idtarifa = ? ORDER BY idhistorial_tarifa DESC LIMIT 1 FOR UPDATE', [$rate]);
    }

    public function save(array $row, int $actor): int
    {
        $values = [$row['idperiodo'], $row['salario_neto'], $row['horas_periodo'], $row['tarifa_hora'], $row['estado'], $actor];
        if (empty($row['idtarifa'])) {
            return (int)$this->insert('INSERT INTO srv_cat_tarifas_tecnico
                (idperiodo, salario_neto, horas_periodo, tarifa_hora, estado, created_by, tecnicoid)
                VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, $row['tecnicoid']]);
        }
        $id = (int)$row['idtarifa'];
        return $this->update('UPDATE srv_cat_tarifas_tecnico SET idperiodo = ?, salario_neto = ?, horas_periodo = ?,
            tarifa_hora = ?, estado = ?, updated_by = ?, updated_at = NOW() WHERE idtarifa = ?', [...$values, $id]) ? $id : 0;
    }

    public function version(array $row, string $action, int $actor): int
    {
        return (int)$this->insert('INSERT INTO srv_tra_tarifas_historial
            (idtarifa, tecnicoid, idperiodo, salario_neto, horas_periodo, tarifa_hora, estado_tarifa, accion, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$row['idtarifa'], $row['tecnicoid'], $row['idperiodo'], $row['salario_neto'], $row['horas_periodo'],
             $row['tarifa_hora'], $row['estado'], $action, $actor]);
    }

    public function updateHours(int $period, string $hours, int $actor): bool
    {
        return $this->update('UPDATE srv_cat_periodos_salario SET horas = ?, updated_by = ?, updated_at = NOW() WHERE idperiodo = ?',
            [$hours, $actor, $period]);
    }

    public function overtimeFactor(bool $lock = false): string|false
    {
        $row = $this->select('SELECT valor FROM srv_cat_parametros WHERE clave = ? LIMIT 1'
            . ($lock ? ' FOR UPDATE' : ''), [self::OVERTIME_FACTOR]);
        return $row['valor'] ?? false;
    }

    public function updateOvertimeFactor(string $previous, string $factor, int $actor): bool
    {
        $saved = $this->update('UPDATE srv_cat_parametros SET valor = ?, updated_by = ?, updated_at = NOW() WHERE clave = ?',
            [$factor, $actor, self::OVERTIME_FACTOR]);
        $previousTable = $this->auditTable;
        $this->auditTable = 'srv_cat_parametros';
        try {
            return $saved && $this->logAudit(0, AuditAction::UPDATED,
                self::OVERTIME_FACTOR . ": {$previous} a {$factor}", $actor);
        } finally {
            $this->auditTable = $previousTable;
        }
    }

    public function audit(int $id, AuditAction $action, int $actor, bool $period = false): bool
    {
        $this->auditTable = $period ? 'srv_cat_periodos_salario' : 'srv_cat_tarifas_tecnico';
        return $this->logAudit($id, $action, '', $actor);
    }
}
