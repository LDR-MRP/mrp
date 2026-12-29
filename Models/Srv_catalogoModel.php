<?php

/** Catálogos de Servicios. La sección siempre es una constante de esta clase, nunca un dato del cliente. */
class Srv_catalogoModel extends Mysql
{
    use Auditable;

    public const TIPO = 'tipo';
    public const CAMPO = 'campo';
    public const OPCION = 'opcion';
    /** Reactivo del checklist de inspección final (internamente, calidad). */
    public const REACTIVO = 'reactivo';
    /** Reactivo del checklist de inspección inicial. Misma tabla, distinto valor de checklist. */
    public const REACTIVO_INICIAL = 'reactivo_inicial';

    private const SECCIONES = [
        self::TIPO => [
            'tabla' => 'srv_cat_tipos_servicio', 'pk' => 'idtipo_servicio', 'padre' => null, 'etiqueta' => 'nombre',
            'columnas' => ['clave', 'nombre', 'descripcion', 'orden'],
        ],
        self::CAMPO => [
            'tabla' => 'srv_cat_campos', 'pk' => 'idcampo', 'padre' => 'idtipo_servicio', 'etiqueta' => 'etiqueta',
            'columnas' => ['idtipo_servicio', 'clave', 'etiqueta', 'tipo_dato', 'obligatorio', 'orden'],
        ],
        self::OPCION => [
            'tabla' => 'srv_cat_campo_opciones', 'pk' => 'idopcion', 'padre' => 'idcampo', 'etiqueta' => 'etiqueta',
            'columnas' => ['idcampo', 'etiqueta', 'orden'],
        ],
        // requiere_foto queda en la tabla sin uso (srv_007): ya no se escribe.
        self::REACTIVO => [
            'tabla' => 'srv_cat_checklist', 'pk' => 'idreactivo', 'padre' => 'idtipo_servicio', 'etiqueta' => 'descripcion',
            'columnas' => ['idtipo_servicio', 'clave', 'descripcion', 'obligatorio', 'orden'],
            'fijo' => ['checklist' => 'calidad'],
        ],
        self::REACTIVO_INICIAL => [
            'tabla' => 'srv_cat_checklist', 'pk' => 'idreactivo', 'padre' => 'idtipo_servicio', 'etiqueta' => 'descripcion',
            'columnas' => ['idtipo_servicio', 'clave', 'descripcion', 'obligatorio', 'orden'],
            'fijo' => ['checklist' => 'inicial'],
        ],
    ];

    private string $auditTable = 'srv_cat_tipos_servicio';

    public function __construct()
    {
        parent::__construct();
    }

    public function getTableName(): string
    {
        return $this->auditTable;
    }

    /** Registra en log_audit con la tabla de la sección afectada. */
    public function audit(string $section, int $id, AuditAction $action, string $comment, int $userId): bool
    {
        $this->auditTable = self::SECCIONES[$section]['tabla'];
        return $this->logAudit($id, $action, $comment, $userId);
    }

    /** Tipos no eliminados, con conteo de su configuración activa. reactivos_* es la inspección final. */
    public function types(): array
    {
        return $this->select_all(
            "SELECT t.*,
                    (SELECT COUNT(*) FROM srv_cat_campos c
                      WHERE c.idtipo_servicio = t.idtipo_servicio AND c.estado = 2) AS campos_activos,
                    (SELECT COUNT(*) FROM srv_cat_checklist r
                      WHERE r.idtipo_servicio = t.idtipo_servicio AND r.checklist = 'calidad' AND r.estado = 2) AS reactivos_activos,
                    (SELECT COUNT(*) FROM srv_cat_checklist r
                      WHERE r.idtipo_servicio = t.idtipo_servicio AND r.checklist = 'calidad' AND r.estado = 2
                        AND r.obligatorio = 1) AS reactivos_obligatorios,
                    (SELECT COUNT(*) FROM srv_cat_checklist r
                      WHERE r.idtipo_servicio = t.idtipo_servicio AND r.checklist = 'inicial' AND r.estado = 2) AS reactivos_inicial_activos,
                    (SELECT COUNT(*) FROM srv_cat_checklist r
                      WHERE r.idtipo_servicio = t.idtipo_servicio AND r.checklist = 'inicial' AND r.estado = 2
                        AND r.obligatorio = 1) AS reactivos_inicial_obligatorios
             FROM srv_cat_tipos_servicio t
             WHERE t.estado != 0 ORDER BY t.orden, t.idtipo_servicio"
        );
    }

    public function find(string $section, int $id): array|false
    {
        $s = self::SECCIONES[$section];
        [$fixed, $params] = $this->fixedFilter($s);
        return $this->select("SELECT * FROM {$s['tabla']} WHERE {$s['pk']} = ? AND estado != 0{$fixed} LIMIT 1", [$id, ...$params]);
    }

    /** Checklist ('inicial' | 'calidad') de un reactivo no eliminado, o null si no existe. */
    public function checklistOf(int $id): ?string
    {
        $row = $this->select('SELECT checklist FROM srv_cat_checklist WHERE idreactivo = ? AND estado != 0 LIMIT 1', [$id]);
        return $row ? (string)$row['checklist'] : null;
    }

    /** El servicio debe abrir la transacción antes. Serializa los cambios de un mismo tipo. */
    public function lockType(int $id): array|false
    {
        return $this->select(
            'SELECT * FROM srv_cat_tipos_servicio WHERE idtipo_servicio = ? AND estado != 0 LIMIT 1 FOR UPDATE', [$id]
        );
    }

    /** Para abrir una OT: espera a que termine cualquier edición del tipo. */
    public function typeByClaveForShare(string $clave): array|false
    {
        return $this->select(
            'SELECT * FROM srv_cat_tipos_servicio WHERE clave = ? AND estado != 0 LIMIT 1 LOCK IN SHARE MODE', [$clave]
        );
    }

    /** $share lee la versión vigente aunque la transacción ya tenga una lectura anterior. */
    public function children(string $section, int $parentId, bool $onlyActive = false, bool $share = false): array
    {
        $s = self::SECCIONES[$section];
        [$fixed, $params] = $this->fixedFilter($s);
        return $this->select_all(
            "SELECT * FROM {$s['tabla']} WHERE {$s['padre']} = ? AND " . ($onlyActive ? 'estado = 2' : 'estado != 0')
                . "{$fixed} ORDER BY orden, {$s['pk']}" . ($share ? ' LOCK IN SHARE MODE' : ''),
            [$parentId, ...$params]
        );
    }

    /** La comparación usa el cotejamiento de la columna: ignora mayúsculas y acentos. */
    public function findByLabel(string $section, ?int $parentId, string $label, int $exceptId = 0): array|false
    {
        $s = self::SECCIONES[$section];
        [$where, $params] = $this->parentFilter($s, $parentId);
        return $this->select(
            "SELECT * FROM {$s['tabla']} WHERE {$where} AND {$s['etiqueta']} = ? AND {$s['pk']} != ? LIMIT 1",
            [...$params, $label, $exceptId]
        );
    }

    public function claveExists(string $section, ?int $parentId, string $clave): bool
    {
        $s = self::SECCIONES[$section];
        [$where, $params] = $this->parentFilter($s, $parentId);
        return (bool)$this->select(
            "SELECT {$s['pk']} FROM {$s['tabla']} WHERE {$where} AND clave = ? LIMIT 1", [...$params, $clave]
        );
    }

    public function nextOrder(string $section, ?int $parentId): int
    {
        $s = self::SECCIONES[$section];
        [$where, $params] = $this->parentFilter($s, $parentId);
        return (int)$this->select(
            "SELECT COALESCE(MAX(orden), 0) + 1 AS siguiente FROM {$s['tabla']} WHERE {$where}", $params
        )['siguiente'];
    }

    public function createRow(string $section, array $data, int $userId): int
    {
        $s = self::SECCIONES[$section];
        $values = ($s['fijo'] ?? []) + array_intersect_key($data, array_flip($s['columnas'])) + ['created_by' => $userId];
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        return (int)$this->insert("INSERT INTO {$s['tabla']} ({$columns}) VALUES ({$placeholders})", array_values($values));
    }

    /** clave, tipo_dato y el padre son inmutables: no se actualizan aunque lleguen. */
    public function updateRow(string $section, int $id, array $data, int $userId): bool
    {
        $s = self::SECCIONES[$section];
        $columns = array_diff($s['columnas'], ['clave', 'tipo_dato', $s['padre']]);
        $values = array_intersect_key($data, array_flip($columns)) + ['updated_by' => $userId];
        $assignments = implode(', ', array_map(static fn(string $key): string => "{$key} = ?", array_keys($values)));
        [$fixed, $params] = $this->fixedFilter($s);
        return (bool)$this->update(
            "UPDATE {$s['tabla']} SET {$assignments}, updated_at = NOW() WHERE {$s['pk']} = ? AND estado != 0{$fixed}",
            [...array_values($values), $id, ...$params]
        );
    }

    public function setActive(string $section, int $id, bool $active, int $userId): bool
    {
        $s = self::SECCIONES[$section];
        [$fixed, $params] = $this->fixedFilter($s);
        return (bool)$this->update(
            "UPDATE {$s['tabla']} SET estado = ?, updated_by = ?, updated_at = NOW() WHERE {$s['pk']} = ? AND estado != 0{$fixed}",
            [$active ? 2 : 1, $userId, $id, ...$params]
        );
    }

    private function parentFilter(array $section, ?int $parentId): array
    {
        [$fixed, $params] = $this->fixedFilter($section);
        return $section['padre'] === null ? ['1 = 1', []] : ["{$section['padre']} = ?{$fixed}", [(int)$parentId, ...$params]];
    }

    /** Condición de las columnas fijas de la sección (el checklist de un reactivo), con sus valores. */
    private function fixedFilter(array $section): array
    {
        $fixed = $section['fijo'] ?? [];
        return [implode('', array_map(static fn(string $column): string => " AND {$column} = ?", array_keys($fixed))),
            array_values($fixed)];
    }
}
