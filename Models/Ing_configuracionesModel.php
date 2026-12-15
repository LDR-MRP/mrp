<?php

class Ing_configuracionesModel extends Mysql
{
    use Auditable;

    protected string $table = 'ing_modelo_configuracion';

    public function getTableName(): string
    {
        return $this->table;
    }

    public function __construct()
    {
        parent::__construct();
    }

    // ------------------------------------------------------------------
    // CONFIGURACIÓN (ing_modelo_configuracion)
    // ------------------------------------------------------------------
    public function selectConfiguraciones()
    {
        $sql = "SELECT
                    c.id_configuracion,
                    c.id_sublineaproducto,
                    c.tipo_origen,
                    c.nombre_unidad,
                    c.nombre_comercial,
                    c.codigo_modelo,
                    c.clave_vehicular,
                    c.peso_bruto,
                    c.nivel_emisiones,
                    c.combustible,
                    c.estado,
                    c.version,
                    c.version_unidad,
                    l.descripcion AS segmento,
                    s.descripcion AS modelo,
                    m.fabricante AS motor_fabricante,
                    m.modelo_motor,
                    t.fabricante AS transmision_fabricante,
                    t.modelo AS transmision_modelo,
                    wi.cve_articulo AS sku
                FROM ing_modelo_configuracion c
                INNER JOIN wms_sublinea_producto s ON s.idsublineaproducto = c.id_sublineaproducto
                INNER JOIN wms_linea_producto l ON l.idlineaproducto = s.lineaproductoid
                LEFT JOIN ing_cat_motor m ON m.id_motor = c.id_motor
                LEFT JOIN ing_cat_transmision t ON t.id_transmision = c.id_transmision
                LEFT JOIN wms_inventario wi ON wi.idinventario = c.id_inventario
                WHERE c.deleted_at IS NULL
                ORDER BY c.id_configuracion DESC";

        return $this->select_all($sql);
    }

    public function selectConfiguracion(int $id)
    {
        $sql = "SELECT
                    c.*,
                    l.idlineaproducto,
                    l.descripcion AS segmento,
                    s.descripcion AS modelo
                FROM ing_modelo_configuracion c
                INNER JOIN wms_sublinea_producto s ON s.idsublineaproducto = c.id_sublineaproducto
                INNER JOIN wms_linea_producto l ON l.idlineaproducto = s.lineaproductoid
                WHERE c.id_configuracion = ? AND c.deleted_at IS NULL";

        return $this->select($sql, [$id]);
    }

    public function insertConfiguracion(array $data)
    {
        // Sin validación de duplicados: Ingeniería puede registrar configuraciones
        // idénticas (decisión 22-oct-2026).
        $sql = "INSERT INTO ing_modelo_configuracion
            (id_sublineaproducto, tipo_origen, nombre_unidad, nombre_comercial, codigo_modelo, clave_vehicular,
             peso_bruto, nivel_emisiones, id_motor, id_transmision, combustible, id_tipo_motor_vin, id_tipo_vehiculo_vin, estado, version, version_unidad, paso_diferencial, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";

        return $this->insert($sql, [
            $data['id_sublineaproducto'], $data['tipo_origen'], $data['nombre_unidad'], $data['nombre_comercial'],
            $data['codigo_modelo'], $data['clave_vehicular'], $data['peso_bruto'], $data['nivel_emisiones'],
            $data['id_motor'], $data['id_transmision'], $data['combustible'], $data['id_tipo_motor_vin'], $data['id_tipo_vehiculo_vin'], $data['estado'], $data['version'], $data['version_unidad'],
            $data['paso_diferencial'],
            $_SESSION['userData']['idusuario'] ?? null,
        ]);
    }

    public function updateConfiguracion(int $id, array $data)
    {
        // Sin validación de duplicados (decisión 22-oct-2026).
        $sql = "UPDATE ing_modelo_configuracion SET
            id_sublineaproducto = ?, tipo_origen = ?, nombre_unidad = ?, nombre_comercial = ?, codigo_modelo = ?,
            clave_vehicular = ?, peso_bruto = ?, nivel_emisiones = ?, id_motor = ?, id_transmision = ?,
            combustible = ?, id_tipo_motor_vin = ?, id_tipo_vehiculo_vin = ?, estado = ?, version = ?, version_unidad = ?, paso_diferencial = ?, updated_by = ?
            WHERE id_configuracion = ?";

        return $this->update($sql, [
            $data['id_sublineaproducto'], $data['tipo_origen'], $data['nombre_unidad'], $data['nombre_comercial'],
            $data['codigo_modelo'], $data['clave_vehicular'], $data['peso_bruto'], $data['nivel_emisiones'],
            $data['id_motor'], $data['id_transmision'], $data['combustible'], $data['id_tipo_motor_vin'], $data['id_tipo_vehiculo_vin'], $data['estado'], $data['version'], $data['version_unidad'],
            $data['paso_diferencial'],
            $_SESSION['userData']['idusuario'] ?? null, $id,
        ]);
    }

    // TIPO DE VEHÍCULO DEL NIV (posición 4, cat_vin_tipo_vehiculo). Lo define
    // Ingeniería; la captura del VIN base (Inv_captura_vin) lo toma de aquí.
    public function selectTiposVehiculoVin()
    {
        return $this->select_all("SELECT id_tipo_vehiculo, caracter, descripcion, categoria, estatus_repuve, estado
                                  FROM cat_vin_tipo_vehiculo ORDER BY caracter");
    }

    public function existeTipoVehiculoVinActivo(int $id): bool
    {
        return !empty($this->select("SELECT 1 AS ok FROM cat_vin_tipo_vehiculo WHERE id_tipo_vehiculo = ? AND estado = 1", [$id]));
    }

    // TIPO DE MOTOR DEL NIV (posición 6, cat_vin_tipo_motor). Es también el
    // combustible: su clave_sku se guarda en "combustible" (entra al SKU).
    public function selectTiposMotorVin()
    {
        return $this->select_all("SELECT id_tipo_motor, caracter, clave_sku, descripcion, estatus_repuve, estado
                                  FROM cat_vin_tipo_motor ORDER BY caracter");
    }

    public function selectTipoMotorVin(int $id)
    {
        return $this->select("SELECT id_tipo_motor, caracter, clave_sku, descripcion, estado
                              FROM cat_vin_tipo_motor WHERE id_tipo_motor = ?", [$id]);
    }

    // PASO DIFERENCIAL (16-oct-2026): obligatorio solo para el modelo
    // HEAVY DUTY TRUCK. Se identifica por la clave de la sublínea ('HDT'),
    // no por el id, para que funcione igual en local y producción.
    public const CVE_SUBLINEA_PASO_DIFERENCIAL = 'HDT';

    public function requierePasoDiferencial(int $idSublinea): bool
    {
        $row = $this->select("SELECT cve_sublinea_producto FROM wms_sublinea_producto WHERE idsublineaproducto = ?", [$idSublinea]);
        return !empty($row) && strtoupper(trim($row['cve_sublinea_producto'])) === self::CVE_SUBLINEA_PASO_DIFERENCIAL;
    }

    public function deleteConfiguracion(int $id)
    {
        $sql = "UPDATE ing_modelo_configuracion SET deleted_at = NOW() WHERE id_configuracion = ?";
        return $this->update($sql, [$id]);
    }

    // Configuración con TODOS los datos de motor y transmisión (no solo los ids),
    // usada para armar la ficha técnica de solo lectura.
    public function selectFichaTecnica(int $id)
    {
        $sql = "SELECT
                    c.*,
                    wi.cve_articulo AS inv_cve_articulo,
                    l.descripcion AS segmento,
                    s.descripcion AS modelo,
                    m.fabricante AS motor_fabricante,
                    m.modelo_motor,
                    m.tipo_motor,
                    m.cilindrada,
                    m.numero_cilindros,
                    m.potencia,
                    m.unidad_potencia,
                    m.torque,
                    m.unidad_torque,
                    m.tipo_combustible AS motor_tipo_combustible,
                    m.tipo_admision,
                    m.fabricante_bateria,
                    m.tipo_bateria,
                    m.capacidad_bateria,
                    m.consumo AS motor_consumo,
                    m.conector,
                    m.proteccion_ip,
                    m.sistema_electrico,
                    t.fabricante AS transmision_fabricante,
                    t.modelo AS transmision_modelo,
                    tt.clave AS transmision_tipo,
                    t.numero_velocidades,
                    t.descripcion AS transmision_descripcion,
                    tv.caracter AS tipo_vehiculo_vin_caracter,
                    tv.descripcion AS tipo_vehiculo_vin,
                    tmv.caracter AS tipo_motor_vin_caracter,
                    tmv.descripcion AS tipo_motor_vin
                FROM ing_modelo_configuracion c
                INNER JOIN wms_sublinea_producto s ON s.idsublineaproducto = c.id_sublineaproducto
                INNER JOIN wms_linea_producto l ON l.idlineaproducto = s.lineaproductoid
                LEFT JOIN ing_cat_motor m ON m.id_motor = c.id_motor
                LEFT JOIN ing_cat_transmision t ON t.id_transmision = c.id_transmision
                LEFT JOIN ing_cat_tipo_transmision tt ON tt.id_tipo_transmision = t.id_tipo_transmision
                LEFT JOIN cat_vin_tipo_vehiculo tv ON tv.id_tipo_vehiculo = c.id_tipo_vehiculo_vin
                LEFT JOIN cat_vin_tipo_motor tmv ON tmv.id_tipo_motor = c.id_tipo_motor_vin
                LEFT JOIN wms_inventario wi ON wi.idinventario = c.id_inventario
                WHERE c.id_configuracion = ? AND c.deleted_at IS NULL";

        return $this->select($sql, [$id]);
    }

    // ------------------------------------------------------------------
    // ALTA EN INVENTARIO (WMS) — botón en la ficha técnica cuando AUTORIZADO.
    // Crea un solo artículo (SKU) por configuración en wms_inventario
    // (tipo_elemento='P', serie='Y'); las unidades físicas se distinguen
    // después por su VIN, dado de alta en el módulo VIN (Inv_series) como
    // cualquier otro producto serializado. Aquí NO se toca
    // wms_numeros_series ni se captura VIN.
    // ------------------------------------------------------------------
    public function selectConfiguracionParaAltaInventario(int $id)
    {
        $sql = "SELECT
                    c.id_configuracion,
                    c.id_inventario,
                    c.estado,
                    c.nombre_unidad,
                    c.nombre_comercial,
                    c.tipo_origen,
                    c.combustible,
                    c.version,
                    c.version_unidad,
                    c.paso_diferencial,
                    c.id_sublineaproducto,
                    l.idlineaproducto,
                    l.descripcion AS segmento,
                    s.descripcion AS modelo,
                    tt.clave AS transmision_tipo
                FROM ing_modelo_configuracion c
                INNER JOIN wms_sublinea_producto s ON s.idsublineaproducto = c.id_sublineaproducto
                INNER JOIN wms_linea_producto l ON l.idlineaproducto = s.lineaproductoid
                LEFT JOIN ing_cat_transmision t ON t.id_transmision = c.id_transmision
                LEFT JOIN ing_cat_tipo_transmision tt ON tt.id_tipo_transmision = t.id_tipo_transmision
                WHERE c.id_configuracion = ? AND c.deleted_at IS NULL";

        return $this->select($sql, [$id]);
    }

    // ------------------------------------------------------------------
    // GENERADOR DE SKU — a partir de las especificaciones ya capturadas de
    // la configuracion. Reglas confirmadas con el usuario (09-sep-2026,
    // ajustadas el mismo dia: se quitaron Carroceria/Version y el formato
    // paso de "todo separado por guion" a "solo la marca/segmento separada":
    //   - Segmento:        YA NO SE USA en el SKU (se quito FTN el 06-oct-2026)
    //   - Nombre unidad:   2 primeras letras + 2 primeras de la palabra siguiente (Aumark S3-E6-AMT -> AUS3) [06-oct-2026]
    //   - Modelo/sublinea: inicial de cada palabra                    (MINI TRUCK -> MT)
    //   - Origen:          N (Nacional) / I (Importado)
    //   - Combustible:     codigo de 3 letras via catalogo interno (GSL/DSL/ELE/HIB/GLP/GNC...),
    //                      si no se reconoce toma las primeras 3 letras
    //   - Tipo transmision: clave de ing_cat_tipo_transmision (TM / AMT / AT / ...) [05-oct-2026, catalogo 16-oct-2026]
    //   - Configuracion:   texto limpio sin espacios                     (4 X 4      -> 4X4) [antes "version"]
    //   - Version:         al final, opcional, texto limpio sin espacios (columna version_unidad) [13-oct-2026]
    //   - Paso diferencial: solo HEAVY DUTY TRUCK, al final tras un guion, con punto (ej. -3.78) [20-oct-2026]
    // Formato final (06-oct-2026): "<NOMBRE>-<RESTO>" (un solo guion, sin segmento),
    // ej. AUS3-LDTNDSLTMA4X2. Las partes vacias (dato no capturado todavia)
    // se omiten. Si el codigo base ya existe en inventario se agrega un
    // consecutivo numerico (-02, -03...) hasta encontrar uno libre: el
    // generador nunca rechaza por choque ni reutiliza un SKU ajeno.
    // ------------------------------------------------------------------
    private function normalizarTexto(string $texto)
    {
        $texto = trim($texto);
        if ($texto === '') {
            return '';
        }
        $texto = mb_strtoupper($texto, 'UTF-8');
        $texto = strtr($texto, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
            'Ñ' => 'N', 'Ü' => 'U',
        ]);
        return trim(preg_replace('/[^A-Z0-9 ]+/', '', $texto));
    }

    private function extraerPrimeraIntermediaUltima(string $texto)
    {
        $limpio = str_replace(' ', '', $this->normalizarTexto($texto));
        $len = mb_strlen($limpio);
        if ($len === 0) {
            return '';
        }
        if ($len < 3) {
            return $limpio;
        }
        $primera = mb_substr($limpio, 0, 1);
        $ultima = mb_substr($limpio, -1, 1);
        $intermedia = mb_substr($limpio, intdiv($len, 2), 1);
        return $primera . $intermedia . $ultima;
    }

    private function extraerPrimerasDos(string $texto)
    {
        $limpio = str_replace(' ', '', $this->normalizarTexto($texto));
        return mb_substr($limpio, 0, 2);
    }

    private function limpiarVersion(string $texto)
    {
        return str_replace(' ', '', $this->normalizarTexto($texto));
    }

    private function extraerIniciales(string $texto)
    {
        $limpio = $this->normalizarTexto($texto);
        if ($limpio === '') {
            return '';
        }
        $palabras = preg_split('/\s+/', trim($limpio));
        if (count($palabras) > 1) {
            $iniciales = '';
            foreach ($palabras as $palabra) {
                if ($palabra !== '') {
                    $iniciales .= mb_substr($palabra, 0, 1);
                }
            }
            return $iniciales;
        }
        return mb_substr($palabras[0], 0, 2);
    }

    private function codigoCombustible(string $texto)
    {
        $limpio = $this->normalizarTexto($texto);
        if ($limpio === '') {
            return '';
        }
        // Códigos vigentes del catálogo (select): se usan tal cual en el SKU.
        if (in_array($limpio, ['DSL', 'GSL', 'CNG', 'LNG', 'EV', 'PHEV', 'MHEV', 'FCEV'], true)) {
            return $limpio;
        }
        // Valores anteriores de texto libre.
        $mapa = [
            'GASOLINA'    => 'GSL',
            'DIESEL'      => 'DSL',
            'ELECTRICO'   => 'ELE',
            'HIBRIDO'     => 'HIB',
            'GAS LP'      => 'GLP',
            'GLP'         => 'GLP',
            'GAS NATURAL' => 'GNC',
            'GNC'         => 'GNC',
        ];
        if (isset($mapa[$limpio])) {
            return $mapa[$limpio];
        }
        return mb_substr(str_replace(' ', '', $limpio), 0, 3);
    }

    public function generarSku(array $ficha)
    {
        // Formato (06-oct-2026): "<NOMBRE>-<RESTO>", sin segmento. Solo un guion,
        // entre el codigo del nombre de unidad y el resto concatenado.
        // Ej.: AUS3-LDTNDSLTMA4X2. Las partes vacias se omiten.
        $nombre = $this->codigoNombreUnidad($ficha['nombre_unidad'] ?? '');

        $resto = implode('', array_filter([
            $this->extraerIniciales($ficha['modelo'] ?? ''),
            ($ficha['tipo_origen'] ?? '') === 'IMPORTADO' ? 'I' : 'N',
            $this->codigoCombustible($ficha['combustible'] ?? ''),
            $this->limpiarVersion($ficha['transmision_tipo'] ?? ''), // TM / AMT / AT (catalogo de transmisiones)
            $this->limpiarVersion($ficha['version'] ?? ''),          // campo "Configuracion" (ej. 4X4)
            $this->limpiarVersion($ficha['version_unidad'] ?? ''),   // campo "Version" (opcional, ej. V2) [13-oct-2026]
        ], function ($p) {
            return $p !== '';
        }));

        // Paso diferencial (solo HEAVY DUTY TRUCK) al final, separado por guion y
        // conservando el punto para que se lea igual que en pantalla:
        // ej. GA33-HDTNDSLAMT6X4-3.78. En los demás modelos va vacío y se omite. [20-oct-2026]
        $pasoDif = $this->limpiarPasoDiferencial($ficha['paso_diferencial'] ?? '');

        return implode('-', array_filter([$nombre, $resto, $pasoDif], function ($p) {
            return $p !== '';
        }));
    }

    // "3.78" -> "3.78", "3,78" -> "3.78", "Rel. 3.08" -> "3.08". Solo dígitos y punto.
    private function limpiarPasoDiferencial($texto)
    {
        $texto = str_replace(',', '.', trim((string) $texto));
        $texto = preg_replace('/[^0-9.]+/', '', $texto);
        return trim($texto, '.');
    }

    // Nombre de unidad: primeras 2 letras de la 1a palabra + primeras 2 de la 2a
    // palabra (despues del primer espacio). "Aumark S3-E6-AMT" -> AU + S3 = AUS3.
    // Si el nombre es de una sola palabra, solo las primeras 2 letras ("Wonder" -> WO).
    private function codigoNombreUnidad(string $texto)
    {
        $palabras = preg_split('/\s+/', $this->normalizarTexto($texto), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($palabras)) {
            return '';
        }
        $codigo = mb_substr($palabras[0], 0, 2);
        if (isset($palabras[1])) {
            $codigo .= mb_substr($palabras[1], 0, 2);
        }
        return $codigo;
    }

    // $excluirIdInventario: al ACTUALIZAR el SKU de un articulo ya dado de alta,
    // su propio registro no cuenta como colision.
    public function generarSkuUnico(array $ficha, ?int $excluirIdInventario = null)
    {
        $base = $this->generarSku($ficha);
        if ($base === '') {
            $base = 'SKU';
        }
        $sku = $base;
        $intento = 1;
        while ($this->existeSku($sku, $excluirIdInventario)) {
            $intento++;
            $sku = $base . '-' . str_pad((string) $intento, 2, '0', STR_PAD_LEFT);
        }
        return $sku;
    }

    // El SKU (cve_articulo) lo captura el usuario a mano en el modal del
    // botón "Dar de alta en inventario" (no se deriva automáticamente de
    // clave_vehicular) — validar que no exista ya se hace ANTES de llamar
    // aquí, vía existeSku().
    public function crearInventarioParaConfiguracion(array $config, string $cveArticulo)
    {
        $sql = "INSERT INTO wms_inventario
            (cve_articulo, descripcion, lineaproductoid, notas, unidad_entrada, unidad_salida, unidad_empaque,
             ultimo_costo, ubicacion, idmarca, tipo_elemento, factor_unidades, tiempo_surtido,
             peso, volumen, serie, lote, pedimiento, fecha_creacion, estado)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),2)";

        // lineaproductoid = segmento (wms_linea_producto) que la configuración
        // ya trae vía su sublínea; el MRP necesita esta FK.
        return $this->insert($sql, [
            $cveArticulo,
            $this->descripcionInventario($config),
            (int) $config['idlineaproducto'],
            $this->notasInventario($config),
            'PZA', 'PZA', 'PZA',
            0, '', null, 'P', 1, 0, 0, 0,
            'Y', '', '',
        ]);
    }

    // Registra también la sublínea (modelo) en wms_inventario_linea, igual
    // que lo hace la pestaña Configuración de Inv_inventario.
    public function insertarSublineaInventario(int $idInventario, int $idSublinea)
    {
        $sql = "INSERT INTO wms_inventario_linea (inventarioid, sublineaproductoid, fecha_creacion, estado)
                VALUES (?, ?, NOW(), 2)";
        return $this->insert($sql, [$idInventario, $idSublinea]);
    }

    public function existeSku(string $cveArticulo, ?int $excluirIdInventario = null)
    {
        $sql = "SELECT idinventario FROM wms_inventario WHERE cve_articulo = ?";
        $params = [$cveArticulo];
        if ($excluirIdInventario !== null) {
            $sql .= " AND idinventario <> ?";
            $params[] = $excluirIdInventario;
        }
        return !empty($this->select($sql, $params));
    }

    // Descripcion del articulo en wms_inventario: el NOMBRE COMERCIAL de la
    // configuración (así identifican las unidades). Si no tiene, se usa el
    // nombre de unidad. [10-dic-2026]
    // Se usa al dar de alta y al actualizar el SKU, para que ambas coincidan.
    public function descripcionInventario(array $config)
    {
        $comercial = trim((string) ($config['nombre_comercial'] ?? ''));
        return $comercial !== '' ? $comercial : trim((string) $config['nombre_unidad']);
    }

    // Notas del articulo en wms_inventario: "<nombre de unidad> (<origen>)",
    // ej. "Tunland G7 4K22 (NACIONAL)" (antes era la descripción). [10-dic-2026]
    public function notasInventario(array $config)
    {
        return trim((string) $config['nombre_unidad']) . ' (' . $config['tipo_origen'] . ')';
    }

    public function actualizarSkuInventario(int $idInventario, string $cveArticulo, ?string $descripcion = null, ?string $notas = null)
    {
        $sql = "UPDATE wms_inventario SET cve_articulo = ?, descripcion = COALESCE(?, descripcion), notas = COALESCE(?, notas) WHERE idinventario = ?";
        $ok = $this->update($sql, [$cveArticulo, $descripcion, $notas, $idInventario]);

        // cat_modelos_vin.modelo guarda una copia del texto de la descripción
        // (Captura de VIN / VIN base); se mantiene igual al inventario. [11-dic-2026]
        if ($ok && $descripcion !== null) {
            $this->update(
                "UPDATE cat_modelos_vin SET modelo = LEFT(?, 250) WHERE id_inventario = ?",
                [$descripcion, $idInventario]
            );
        }
        return $ok;
    }

    public function vincularInventarioConfiguracion(int $idConfiguracion, int $idInventario)
    {
        $sql = "UPDATE ing_modelo_configuracion SET id_inventario = ? WHERE id_configuracion = ?";
        return $this->update($sql, [$idInventario, $idConfiguracion]);
    }

    public function selectSkuInventario(int $idInventario)
    {
        $sql = "SELECT cve_articulo, descripcion, notas FROM wms_inventario WHERE idinventario = ?";
        return $this->select($sql, [$idInventario]);
    }

    // ------------------------------------------------------------------
    // ESPECIFICACIONES (ing_cat_especificacion + ing_modelo_especificacion_valor)
    // ------------------------------------------------------------------
    public function selectEspecificacionesConfiguracion(int $idConfiguracion)
    {
        $sql = "SELECT
                    e.id_especificacion,
                    e.categoria,
                    e.clave,
                    e.unidad,
                    e.orden,
                    v.id_valor,
                    v.valor
                FROM ing_cat_especificacion e
                LEFT JOIN ing_modelo_especificacion_valor v
                    ON v.id_especificacion = e.id_especificacion AND v.id_configuracion = ?
                WHERE e.activo = 1 AND e.deleted_at IS NULL
                ORDER BY e.categoria, e.orden, e.clave";

        return $this->select_all($sql, [$idConfiguracion]);
    }

    public function upsertEspecificacionValor(int $idConfiguracion, int $idEspecificacion, string $valor)
    {
        $idusuario = $_SESSION['userData']['idusuario'] ?? null;

        if ($valor === '') {
            $sql = "DELETE FROM ing_modelo_especificacion_valor WHERE id_configuracion = ? AND id_especificacion = ?";
            return $this->update($sql, [$idConfiguracion, $idEspecificacion]);
        }

        $sql = "INSERT INTO ing_modelo_especificacion_valor (id_configuracion, id_especificacion, valor, updated_by)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_by = VALUES(updated_by)";

        return $this->update($sql, [$idConfiguracion, $idEspecificacion, $valor, $idusuario]);
    }

    // ------------------------------------------------------------------
    // CERTIFICACIONES (ing_cat_certificacion + ing_modelo_certificacion)
    // ------------------------------------------------------------------
    public function selectCertificacionesConfiguracion(int $idConfiguracion)
    {
        $sql = "SELECT
                    cert.id_certificacion,
                    cert.codigo,
                    cert.nombre,
                    cert.autoridad,
                    cert.requiere_documento,
                    cert.requiere_vigencia,
                    mc.id_modelo_certificacion,
                    mc.obligatoria,
                    mc.estado,
                    mc.numero_certificado,
                    mc.fecha_emision,
                    mc.fecha_inicio,
                    mc.fecha_vencimiento,
                    mc.observaciones,
                    mc.archivo
                FROM ing_cat_certificacion cert
                LEFT JOIN ing_modelo_certificacion mc
                    ON mc.id_certificacion = cert.id_certificacion AND mc.id_configuracion = ?
                WHERE cert.activo = 1 AND cert.deleted_at IS NULL
                ORDER BY cert.nombre";

        return $this->select_all($sql, [$idConfiguracion]);
    }

    public function upsertCertificacionConfiguracion(int $idConfiguracion, int $idCertificacion, array $data)
    {
        $idusuario = $_SESSION['userData']['idusuario'] ?? null;

        $sql = "SELECT id_modelo_certificacion FROM ing_modelo_certificacion
                WHERE id_configuracion = ? AND id_certificacion = ?";
        $exist = $this->select($sql, [$idConfiguracion, $idCertificacion]);

        if (!empty($exist)) {
            // archivo: si no se subió uno nuevo (null), conserva el que ya estaba guardado.
            $sql = "UPDATE ing_modelo_certificacion SET
                obligatoria = ?, estado = ?, numero_certificado = ?, fecha_emision = ?, fecha_inicio = ?,
                fecha_vencimiento = ?, observaciones = ?, archivo = COALESCE(?, archivo), updated_by = ?
                WHERE id_configuracion = ? AND id_certificacion = ?";

            return $this->update($sql, [
                $data['obligatoria'], $data['estado'], $data['numero_certificado'], $data['fecha_emision'],
                $data['fecha_inicio'], $data['fecha_vencimiento'], $data['observaciones'], $data['archivo'] ?? null, $idusuario,
                $idConfiguracion, $idCertificacion,
            ]);
        }

        $sql = "INSERT INTO ing_modelo_certificacion
            (id_configuracion, id_certificacion, obligatoria, estado, numero_certificado, fecha_emision,
             fecha_inicio, fecha_vencimiento, observaciones, archivo, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)";

        return $this->insert($sql, [
            $idConfiguracion, $idCertificacion, $data['obligatoria'], $data['estado'], $data['numero_certificado'],
            $data['fecha_emision'], $data['fecha_inicio'], $data['fecha_vencimiento'], $data['observaciones'],
            $data['archivo'] ?? null, $idusuario,
        ]);
    }
}
