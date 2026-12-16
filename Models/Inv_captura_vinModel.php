<?php

class Inv_captura_vinModel extends Mysql
{

    public function __construct()
    {
        parent::__construct();
    }

    /*
    |--------------------------------------------------------------------------
    | INSERT
    |--------------------------------------------------------------------------
    */

    public function insertModeloVin($data)
    {

        $sql = "INSERT INTO cat_modelos_vin (

            modelo,
            id_inventario,
            vin_base,
            id_fabricante,
            id_tipo_vehiculo,
            peso_bruto_kg,
            id_tipo_motor,
            potencia_hp,
            distancia_ejes,
            id_cat_anio_vin,
            id_planta,
            estado,
            fecha_creacion

        )

        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())";

        return $this->insert($sql, [

            $data['modelo'],
            $data['id_inventario'],
            $data['vin_base'],
            $data['id_fabricante'],
            $data['id_tipo_vehiculo'],
            $data['peso_bruto_kg'],
            $data['id_tipo_motor'],
            $data['potencia_hp'],
            $data['distancia_ejes'],
            $data['anio'],
            $data['id_planta'],
            $data['estado']

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE
    |--------------------------------------------------------------------------
    */

    public function updateModeloVin($data)
    {

        $sql = "UPDATE cat_modelos_vin SET

    modelo = ?,
    id_inventario = ?,
    vin_base = ?,
    id_fabricante = ?,
    id_tipo_vehiculo = ?,
    peso_bruto_kg = ?,
    id_tipo_motor = ?,
    potencia_hp = ?,
    distancia_ejes = ?,
    id_cat_anio_vin = ?,
    id_planta = ?,
    estado = ?

WHERE id_cat_modelo_vin = ?";

        return $this->update($sql, [

            $data['modelo'],
            $data['id_inventario'],
            $data['vin_base'],
            $data['id_fabricante'],
            $data['id_tipo_vehiculo'],
            $data['peso_bruto_kg'],
            $data['id_tipo_motor'],
            $data['potencia_hp'],
            $data['distancia_ejes'],
            $data['anio'],
            $data['id_planta'],
            $data['estado'],
            $data['id']

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | LISTADO
    |--------------------------------------------------------------------------
    */

    public function getModelosVin()
    {

        $sql = "SELECT

                m.*,

                inv.cve_articulo,

                f.fabricante,
                f.wmi,

                tv.descripcion AS tipo_vehiculo,
                tv.caracter AS caracter_vehiculo,
                tv.categoria,
                tv.medicion_pos8,

                tm.descripcion AS motor,
                tm.caracter AS caracter_motor,

                a.anio,
                a.codigo AS codigo_anio,

                p.planta,
                p.caracter AS caracter_planta

            FROM cat_modelos_vin m

            LEFT JOIN cat_vin_fabricantes f
                ON f.id_fabricante = m.id_fabricante

            LEFT JOIN cat_vin_tipo_vehiculo tv
                ON tv.id_tipo_vehiculo = m.id_tipo_vehiculo

            LEFT JOIN cat_vin_tipo_motor tm
                ON tm.id_tipo_motor = m.id_tipo_motor

            LEFT JOIN cat_anio_vin a
                ON a.id_cat_anio_vin = m.id_cat_anio_vin

            LEFT JOIN cat_vin_plantas p
                ON p.id_planta = m.id_planta

            LEFT JOIN wms_inventario inv
                ON inv.idinventario = m.id_inventario

            ORDER BY m.id_cat_modelo_vin DESC";

        return $this->select_all($sql);
    }

    /*
    |--------------------------------------------------------------------------
    | CATÁLOGOS
    |--------------------------------------------------------------------------
    */

    public function selectAniosVin()
    {

        $sql = "SELECT *
                FROM cat_anio_vin
                WHERE estado = 1
                ORDER BY anio DESC";

        return $this->select_all($sql);
    }

    public function selectFabricantes()
    {

        $sql = "SELECT *
                FROM cat_vin_fabricantes
                WHERE estado = 1";

        return $this->select_all($sql);
    }

    public function selectTiposVehiculo()
    {

        $sql = "SELECT *
                FROM cat_vin_tipo_vehiculo
                WHERE estado = 1
                ORDER BY caracter";

        return $this->select_all($sql);
    }

    public function selectTiposMotor()
    {

        $sql = "SELECT *
                FROM cat_vin_tipo_motor
                WHERE estado = 1
                ORDER BY caracter";

        return $this->select_all($sql);
    }

    public function selectPlantas()
    {

        $sql = "SELECT *
                FROM cat_vin_plantas
                WHERE estado = 1
                ORDER BY caracter";

        return $this->select_all($sql);
    }

    /*
    |--------------------------------------------------------------------------
    | DETALLE LEGIBLE de un modelo VIN (para comparar antes / después en el
    | historial: se guardan descripciones, no ids de catálogo)
    |--------------------------------------------------------------------------
    */
    public function selectModeloVinDetalle($id)
    {
        $sql = "SELECT m.id_cat_modelo_vin, m.modelo, m.vin_base,
                       f.fabricante, tv.descripcion AS tipo_vehiculo,
                       m.peso_bruto_kg, tm.descripcion AS tipo_motor,
                       m.potencia_hp, m.distancia_ejes,
                       a.anio, p.planta, m.estado
                FROM cat_modelos_vin m
                LEFT JOIN cat_vin_fabricantes f ON f.id_fabricante = m.id_fabricante
                LEFT JOIN cat_vin_tipo_vehiculo tv ON tv.id_tipo_vehiculo = m.id_tipo_vehiculo
                LEFT JOIN cat_vin_tipo_motor tm ON tm.id_tipo_motor = m.id_tipo_motor
                LEFT JOIN cat_anio_vin a ON a.id_cat_anio_vin = m.id_cat_anio_vin
                LEFT JOIN cat_vin_plantas p ON p.id_planta = m.id_planta
                WHERE m.id_cat_modelo_vin = ?";

        return $this->select($sql, [intval($id)]);
    }

    public function selectModelosInventario()
    {

        $sql = "SELECT

                idinventario,
                cve_articulo,
                descripcion

            FROM wms_inventario

            WHERE tipo_elemento = 'P'
            AND estado = '2'

            ORDER BY descripcion ASC";

        return $this->select_all($sql);
    }

    /*
    |--------------------------------------------------------------------------
    | DATOS DE INGENIERÍA (para precargar el NIV base)
    | Configuración de Ingeniería ligada al mismo artículo de inventario.
    | Si hay varias, se prefiere la AUTORIZADA más reciente.
    |--------------------------------------------------------------------------
    */

    public function selectConfiguracionIngenieria($idInventario)
    {
        $sql = "SELECT
                    c.id_configuracion,
                    c.nombre_unidad,
                    c.estado,
                    c.peso_bruto,
                    c.combustible,
                    c.id_tipo_vehiculo_vin,
                    c.id_tipo_motor_vin,
                    m.modelo_motor,
                    m.tipo_motor,
                    m.potencia,
                    m.unidad_potencia,
                    m.tipo_combustible AS motor_tipo_combustible
                FROM ing_modelo_configuracion c
                LEFT JOIN ing_cat_motor m
                    ON m.id_motor = c.id_motor
                WHERE c.id_inventario = ?
                  AND c.deleted_at IS NULL
                ORDER BY (c.estado = 'AUTORIZADO') DESC, c.id_configuracion DESC
                LIMIT 1";

        return $this->select($sql, [$idInventario]);
    }

    public function selectEspecificacionesIngenieria($idConfiguracion)
    {
        $sql = "SELECT e.clave, e.unidad, v.valor
                FROM ing_modelo_especificacion_valor v
                INNER JOIN ing_cat_especificacion e
                    ON e.id_especificacion = v.id_especificacion
                WHERE v.id_configuracion = ?
                  AND e.deleted_at IS NULL";

        return $this->select_all($sql, [$idConfiguracion]);
    }

    /*
    |--------------------------------------------------------------------------
    | PARÁMETROS DEL GLOSARIO VIN
    | Catálogos de las posiciones 1-3, 4, 6, 10, 11 y reglas de rango de las
    | posiciones 5, 7 y 8. Solo estas tablas/columnas se pueden tocar (los
    | nombres nunca vienen del request).
    |--------------------------------------------------------------------------
    */

    public const PARAMETROS = [
        'FABRICANTE' => [
            'tabla' => 'cat_vin_fabricantes', 'pk' => 'id_fabricante', 'codigo' => 'wmi',
            'fk_modelo' => 'id_fabricante', 'orden' => 'wmi',
            'campos' => ['wmi', 'fabricante', 'observaciones', 'estado'],
        ],
        'TIPO_VEHICULO' => [
            'tabla' => 'cat_vin_tipo_vehiculo', 'pk' => 'id_tipo_vehiculo', 'codigo' => 'caracter',
            'fk_modelo' => 'id_tipo_vehiculo', 'orden' => 'caracter',
            'campos' => ['caracter', 'categoria', 'descripcion', 'medicion_pos8', 'estatus_repuve', 'observaciones', 'estado'],
        ],
        'TIPO_MOTOR' => [
            'tabla' => 'cat_vin_tipo_motor', 'pk' => 'id_tipo_motor', 'codigo' => 'caracter',
            'fk_modelo' => 'id_tipo_motor', 'orden' => 'caracter',
            'campos' => ['caracter', 'clave_sku', 'descripcion', 'estatus_repuve', 'observaciones', 'estado'],
        ],
        'ANIO' => [
            'tabla' => 'cat_anio_vin', 'pk' => 'id_cat_anio_vin', 'codigo' => 'codigo',
            'fk_modelo' => 'id_cat_anio_vin', 'orden' => 'anio DESC',
            'campos' => ['anio', 'codigo', 'estado'],
        ],
        'PLANTA' => [
            'tabla' => 'cat_vin_plantas', 'pk' => 'id_planta', 'codigo' => 'caracter',
            'fk_modelo' => 'id_planta', 'orden' => 'caracter',
            'campos' => ['caracter', 'planta', 'domicilio', 'estatus_repuve', 'observaciones', 'estado'],
        ],
        'REGLA' => [
            'tabla' => 'cat_vin_reglas_rango', 'pk' => 'id_regla', 'codigo' => 'caracter',
            'fk_modelo' => null, 'orden' => 'posicion, medicion, orden, id_regla',
            'campos' => ['posicion', 'medicion', 'unidad', 'caracter', 'descripcion', 'valor_min', 'min_inclusivo',
                         'valor_max', 'max_inclusivo', 'estatus_repuve', 'observaciones', 'orden', 'estado'],
        ],
    ];

    /** Reglas de rango de las posiciones 5, 7 y 8 */
    public function selectReglasRango(bool $soloActivas = false)
    {
        $sql = "SELECT * FROM cat_vin_reglas_rango"
            . ($soloActivas ? " WHERE estado = 1" : "")
            . " ORDER BY posicion, medicion, orden, id_regla";

        return $this->select_all($sql);
    }

    /** Todos los registros (activos e inactivos) de un catálogo, con cuántos modelos NIV lo usan */
    public function selectParametros(string $catalogo)
    {
        $c = self::PARAMETROS[$catalogo];
        $usos = $c['fk_modelo']
            ? "(SELECT COUNT(*) FROM cat_modelos_vin m WHERE m.{$c['fk_modelo']} = t.{$c['pk']})"
            : "0";

        $sql = "SELECT t.*, t.{$c['pk']} AS id, $usos AS modelos_usan
                FROM {$c['tabla']} t
                ORDER BY {$c['orden']}";

        return $this->select_all($sql);
    }

    public function selectParametro(string $catalogo, int $id)
    {
        $c = self::PARAMETROS[$catalogo];
        $sql = "SELECT t.*, t.{$c['pk']} AS id FROM {$c['tabla']} t WHERE t.{$c['pk']} = ?";

        return $this->select($sql, [$id]);
    }

    /** Registros del catálogo con el mismo código (carácter / WMI / código de año), sin contar $excluirId */
    public function selectParametrosPorCodigo(string $catalogo, string $codigo, int $excluirId = 0)
    {
        $c = self::PARAMETROS[$catalogo];
        $sql = "SELECT t.*, t.{$c['pk']} AS id FROM {$c['tabla']} t
                WHERE t.{$c['codigo']} = ? AND t.{$c['pk']} <> ?";

        return $this->select_all($sql, [$codigo, $excluirId]);
    }

    public function selectAnioPorValor(int $anio, int $excluirId = 0)
    {
        return $this->select("SELECT * FROM cat_anio_vin WHERE anio = ? AND id_cat_anio_vin <> ?", [$anio, $excluirId]);
    }

    public function insertParametro(string $catalogo, array $data)
    {
        $c = self::PARAMETROS[$catalogo];
        $campos = $c['campos'];
        $sql = "INSERT INTO {$c['tabla']} (" . implode(', ', $campos) . ")
                VALUES (" . implode(', ', array_fill(0, count($campos), '?')) . ")";

        return $this->insert($sql, array_map(fn($k) => $data[$k] ?? null, $campos));
    }

    public function updateParametro(string $catalogo, int $id, array $data)
    {
        $c = self::PARAMETROS[$catalogo];
        $campos = $c['campos'];
        $sql = "UPDATE {$c['tabla']} SET " . implode(', ', array_map(fn($k) => "$k = ?", $campos))
            . " WHERE {$c['pk']} = ?";

        $valores = array_map(fn($k) => $data[$k] ?? null, $campos);
        $valores[] = $id;
        return $this->update($sql, $valores);
    }

    /** Historial de parámetros del glosario (cat_vin_parametros_historial) */
    public function insertHistorialParametro(array $d)
    {
        $sql = "INSERT INTO cat_vin_parametros_historial
                (catalogo, id_registro, accion, campo, valor_anterior, valor_nuevo, detalle, usuarioid, fecha)
                VALUES (?,?,?,?,?,?,?,?,NOW())";

        return $this->insert($sql, [
            $d['catalogo'],
            $d['id_registro'],
            $d['accion'],
            $d['campo'] ?? null,
            isset($d['valor_anterior']) ? mb_substr((string) $d['valor_anterior'], 0, 255) : null,
            isset($d['valor_nuevo']) ? mb_substr((string) $d['valor_nuevo'], 0, 255) : null,
            isset($d['detalle']) ? mb_substr((string) $d['detalle'], 0, 500) : null,
            !empty($d['usuarioid']) ? (int) $d['usuarioid'] : null,
        ]);
    }

    public function selectHistorialParametro(string $catalogo, int $id)
    {
        $sql = "SELECT h.*, CONCAT_WS(' ', u.nombres, u.apellidos) AS usuario
                FROM cat_vin_parametros_historial h
                LEFT JOIN usuarios u ON u.idusuario = h.usuarioid
                WHERE h.catalogo = ? AND h.id_registro = ?
                ORDER BY h.fecha DESC, h.id_historial DESC";

        return $this->select_all($sql, [$catalogo, $id]);
    }
}
