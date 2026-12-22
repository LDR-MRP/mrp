<?php

class Srv_proveedorMrpModel extends Mysql
{
    private const FIELDS = 'CAST(p.id_proveedor AS CHAR) AS id, p.razon_social, p.nombre_comercial, p.rfc, p.origen';

    /** El ID del maestro puede superar el rango de un entero de PHP. */
    public static function normalizeId(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $id = (string)$value;
        if (!preg_match('/^[1-9][0-9]{0,19}$/D', $id)
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            return null;
        }
        return $id;
    }

    private function eligibleQuery(): string
    {
        return "p.estatus_onboarding = 'Aprobado' AND p.estatus_operativo = 1
            AND p.deleted_at IS NULL
            AND EXISTS (SELECT 1 FROM prv_rel_proveedores_plantas rp
                        WHERE rp.id_proveedor = p.id_proveedor AND rp.id_planta = ?)";
    }

    public function search(string $query, int $plantId): array
    {
        $query = trim($query);
        if (mb_strlen($query, 'UTF-8') < 2) {
            return [];
        }
        $pattern = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        return $this->select_all('SELECT ' . self::FIELDS . '
            FROM prv_cat_proveedores p WHERE ' . $this->eligibleQuery() . "
            AND (p.razon_social LIKE ? ESCAPE '!' OR p.nombre_comercial LIKE ? ESCAPE '!' OR p.rfc LIKE ? ESCAPE '!')
            ORDER BY p.razon_social, p.id_proveedor LIMIT 20", [$plantId, $pattern, $pattern, $pattern]);
    }

    public function frequent(int $plantId): array
    {
        return $this->select_all('SELECT ' . self::FIELDS . '
            FROM prv_cat_proveedores p
            JOIN (
                SELECT usados.idproveedor_mrp, MAX(usados.fecha) AS ultimo_uso
                FROM (
                    SELECT a.idproveedor_mrp, a.created_at AS fecha
                    FROM srv_tra_actividades a
                    JOIN srv_tra_ordenes o ON o.idorden = a.idorden
                    WHERE o.plantaid = ? AND o.estado != 0 AND a.estado != 0 AND a.tipo_ejecutor = \'proveedor\'
                      AND a.idproveedor_mrp IS NOT NULL
                    UNION ALL
                    SELECT d.idproveedor_mrp, d.created_at AS fecha
                    FROM srv_tra_alm_documentos d
                    WHERE d.plantaid = ? AND d.idproveedor_mrp IS NOT NULL
                      AND d.tipo IN (\'compra\', \'devolucion_proveedor\') AND d.iddocumento_revertido IS NULL
                ) usados GROUP BY usados.idproveedor_mrp
            ) recientes ON recientes.idproveedor_mrp = p.id_proveedor
            WHERE ' . $this->eligibleQuery() . '
            ORDER BY recientes.ultimo_uso DESC, p.id_proveedor DESC LIMIT 10', [$plantId, $plantId, $plantId]);
    }

    public function findEligible(string $id, int $plantId): array|false
    {
        if (self::normalizeId($id) === null) {
            return false;
        }
        return $this->select('SELECT ' . self::FIELDS . '
            FROM prv_cat_proveedores p WHERE ' . $this->eligibleQuery() . '
            AND p.id_proveedor = CAST(? AS UNSIGNED) LIMIT 1', [$plantId, $id]);
    }

    /** Identidad actual de proveedores seleccionados, incluso si perdieron elegibilidad. */
    public function identities(array $ids, int $plantId): array
    {
        $ids = array_values(array_unique(array_filter(array_map([self::class, 'normalizeId'], $ids))));
        $rows = [];
        foreach (array_chunk($ids, 500) as $batch) {
            $placeholders = implode(', ', array_fill(0, count($batch), 'CAST(? AS UNSIGNED)'));
            $rows = array_merge($rows, $this->select_all('SELECT ' . self::FIELDS . ',
                CASE WHEN ' . $this->eligibleQuery() . ' THEN 1 ELSE 0 END AS elegible
                FROM prv_cat_proveedores p WHERE p.id_proveedor IN (' . $placeholders . ')',
                [$plantId, ...$batch]));
        }
        return $rows;
    }

    public function detail(string $id, int $plantId): array|false
    {
        if (self::normalizeId($id) === null) {
            return false;
        }
        $row = $this->select('SELECT ' . self::FIELDS . ',
                c.id_contacto, c.nombre AS contacto_nombre, c.telefono, c.email AS correo,
                d.id_direccion, d.tipo, d.calle, d.num_ext, d.num_int, d.colonia, d.cp, d.municipio, d.ciudad, d.estado
            FROM prv_cat_proveedores p
            LEFT JOIN prv_det_contactos c ON c.id_contacto = (
                SELECT pc.id_contacto FROM prv_det_contactos pc
                WHERE pc.id_proveedor = p.id_proveedor AND pc.deleted_at IS NULL
                ORDER BY pc.id_contacto LIMIT 1
            )
            LEFT JOIN prv_det_direcciones d ON d.id_direccion = (
                SELECT pd.id_direccion FROM prv_det_direcciones pd
                WHERE pd.id_proveedor = p.id_proveedor AND pd.es_principal = 1 AND pd.deleted_at IS NULL
                ORDER BY pd.id_direccion LIMIT 1
            )
            WHERE ' . $this->eligibleQuery() . '
            AND p.id_proveedor = CAST(? AS UNSIGNED) LIMIT 1', [$plantId, $id]);
        if (!$row) {
            return false;
        }
        return array_intersect_key($row, array_flip(['id', 'razon_social', 'nombre_comercial', 'rfc', 'origen'])) + [
            'contacto' => $row['id_contacto'] === null ? null : [
                'nombre' => $row['contacto_nombre'], 'telefono' => $row['telefono'], 'correo' => $row['correo'],
            ],
            'domicilio' => $row['id_direccion'] === null ? null : array_intersect_key($row, array_flip([
                'tipo', 'calle', 'num_ext', 'num_int', 'colonia', 'cp', 'municipio', 'ciudad', 'estado',
            ])),
        ];
    }
}
