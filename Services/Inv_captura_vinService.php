<?php

class Inv_captura_vinService
{

    public $model;

    /*
    |--------------------------------------------------------------------------
    | STORE
    |--------------------------------------------------------------------------
    */

    public function store($data)
    {

        // VALIDACIÓN
        foreach ($data as $key => $val) {

            if ($key != "id" && empty($val)) {

                return ServiceResponse::error(
                    "Todos los campos son obligatorios"
                );
            }
        }

        // VIN BASE: lo arma el backend con los catálogos y las reglas del
        // glosario; no se confía en el que manda la pantalla.
        $previo = !empty($data['id'])
            ? $this->model->select("SELECT * FROM cat_modelos_vin WHERE id_cat_modelo_vin = ?", [intval($data['id'])])
            : [];
        if (!empty($data['id']) && empty($previo)) {
            return ServiceResponse::error("El modelo VIN que intenta actualizar no existe");
        }

        // TIPO DE VEHÍCULO (pos. 4): lo define Ingeniería en la configuración
        // del producto; lo que mande la pantalla se ignora.
        $conf = $this->model->selectConfiguracionIngenieria(intval($data['id_inventario'] ?? 0));
        if (empty($conf) || empty($conf['id_tipo_vehiculo_vin'])) {
            return ServiceResponse::error(
                "El producto no tiene tipo de vehículo asignado en Ingeniería. Asígnelo en Ingeniería › Configuraciones (Tipo de vehículo NIV) y vuelva a intentar."
            );
        }
        $data['id_tipo_vehiculo'] = $conf['id_tipo_vehiculo_vin'];

        // TIPO DE MOTOR (pos. 6): también de Ingeniería (Configuraciones › Tipo de motor / combustible)
        if (empty($conf['id_tipo_motor_vin'])) {
            return ServiceResponse::error(
                "El producto no tiene tipo de motor / combustible asignado en Ingeniería. Asígnelo en Ingeniería › Configuraciones y vuelva a intentar."
            );
        }
        $data['id_tipo_motor'] = $conf['id_tipo_motor_vin'];

        $calc = $this->calcularVinBase($data, $previo ?: null);
        if (!empty($calc['error'])) {
            return ServiceResponse::error($calc['error']);
        }
        if (!$calc['completo']) {
            return ServiceResponse::error(
                "No se puede armar el VIN base: " . implode('; ', $calc['faltantes'])
            );
        }

        // Al editar se permite conservar el VIN base ya guardado (puede estar
        // troquelado aunque los datos de Ingeniería armen otro). Fuera de ese
        // caso, siempre se guarda el calculado.
        $vinGuardado = $previo['vin_base'] ?? '';
        $data['vin_base'] = ($vinGuardado !== '' && ($data['vin_base'] ?? '') === $vinGuardado)
            ? $vinGuardado
            : $calc['vin_base'];

        // VALIDAR DUPLICADOS
        $exist = $this->model->select(

            "SELECT id_cat_modelo_vin

            FROM cat_modelos_vin

            WHERE id_inventario = ?
            AND id_fabricante = ?
            AND id_tipo_vehiculo = ?
            AND peso_bruto_kg = ?
            AND id_tipo_motor = ?
            AND potencia_hp = ?
            AND distancia_ejes = ?
            AND id_cat_anio_vin = ?
            AND id_planta = ?",

            [

                $data['id_inventario'],
                $data['id_fabricante'],
                $data['id_tipo_vehiculo'],
                $data['peso_bruto_kg'],
                $data['id_tipo_motor'],
                $data['potencia_hp'],
                $data['distancia_ejes'],
                $data['anio'],
                $data['id_planta']

            ]

        );

        // UPDATE
        if (!empty($data['id'])) {

            $antes = $this->model->selectModeloVinDetalle($data['id']);

            $update = $this->model->updateModeloVin($data);

            if ($update) {

                $this->registrarCambiosHistorial($antes, $this->model->selectModeloVinDetalle($data['id']));

                return ServiceResponse::success(
                    ["vin_base" => $data['vin_base']],
                    "Modelo VIN actualizado"
                );
            }

            return ServiceResponse::error(
                "Error al actualizar"
            );
        }

        // INSERT
        if (!empty($exist)) {

            return ServiceResponse::error(
                "Ya existe esta configuración VIN"
            );
        }

        $insert = $this->model->insertModeloVin($data);

        if ($insert) {

            $this->registrarHistorial([
                'id_cat_modelo_vin' => $insert,
                'accion' => 'ALTA',
                'campo' => 'vin_base',
                'valor_nuevo' => $data['vin_base'],
                'detalle' => 'Modelo ' . $data['modelo'],
            ]);

            return ServiceResponse::success(
                ["vin_base" => $data['vin_base']],
                "Modelo VIN guardado"
            );
        }

        return ServiceResponse::error(
            "Error al guardar"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HISTORIAL del VIN base (wms_vin_historial, modulo = VIN_BASE)
    | Una fila por cada campo que cambió, con su valor anterior y nuevo.
    | El historial nunca debe impedir guardar el modelo: si falla, solo se loguea.
    |--------------------------------------------------------------------------
    */

    private const CAMPOS_HISTORIAL = [
        'vin_base' => 'VIN base',
        'modelo' => 'Modelo',
        'fabricante' => 'Fabricante',
        'tipo_vehiculo' => 'Tipo de vehículo',
        'peso_bruto_kg' => 'Peso bruto (kg)',
        'tipo_motor' => 'Tipo de motor',
        'potencia_hp' => 'Potencia (HP)',
        'distancia_ejes' => 'Distancia entre ejes',
        'anio' => 'Año',
        'planta' => 'Planta',
        'estado' => 'Estado',
    ];

    private function registrarCambiosHistorial($antes, $despues)
    {
        if (empty($antes) || empty($despues)) {
            return;
        }
        foreach (self::CAMPOS_HISTORIAL as $campo => $etiqueta) {
            $a = $this->valorHistorial($campo, $antes[$campo] ?? null);
            $d = $this->valorHistorial($campo, $despues[$campo] ?? null);
            if ($a === $d) {
                continue;
            }
            $this->registrarHistorial([
                'id_cat_modelo_vin' => $despues['id_cat_modelo_vin'],
                'accion' => 'MODIFICACION',
                'campo' => $campo,
                'valor_anterior' => $a,
                'valor_nuevo' => $d,
                'detalle' => $etiqueta . ' · modelo ' . $despues['modelo'],
            ]);
        }
    }

    private function valorHistorial($campo, $v)
    {
        if ($v === null) {
            return null;
        }
        if ($campo === 'estado') {
            return $v == 2 ? 'Activo' : 'Inactivo';
        }
        // 4500.00 y 4500 son el mismo valor
        if (is_numeric($v)) {
            return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        }
        return trim((string) $v);
    }

    private function registrarHistorial(array $d)
    {
        try {
            $historial = new Inv_vin_historialModel();
            $historial->registrar($d + [
                'modulo' => 'VIN_BASE',
                'origen' => 'INDIVIDUAL',
                'usuarioid' => $_SESSION['idUser'] ?? null,
            ]);
        } catch (\Throwable $e) {
            error_log('Inv_captura_vinService::registrarHistorial: ' . $e->getMessage());
        }
    }

    public function getHistorial($idModelo)
    {
        $historial = new Inv_vin_historialModel();
        return ServiceResponse::success($historial->selectHistorialModelo(intval($idModelo)));
    }

    /*
    |--------------------------------------------------------------------------
    | GET ALL
    |--------------------------------------------------------------------------
    */

    public function getAll()
    {

        return ServiceResponse::success(
            $this->modelosConCalculo()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CÁLCULO DEL VIN BASE (backend)
    |--------------------------------------------------------------------------
    */

    /**
     * Listado de modelos NIV + el VIN base que arman sus datos con las reglas
     * vigentes (vin_calculado). El listado compara ese contra el guardado.
     */
    public function modelosConCalculo(): array
    {
        $reglas = $this->model->selectReglasRango(true);
        $modelos = $this->model->getModelosVin() ?: [];

        foreach ($modelos as &$m) {
            $c = VinBaseCalculadora::calcular([
                'wmi' => $m['wmi'],
                'tipo' => $m['caracter_vehiculo'],
                'medicion_pos8' => $m['medicion_pos8'],
                'peso' => $m['peso_bruto_kg'],
                'motor' => $m['caracter_motor'],
                'hp' => $m['potencia_hp'],
                'distancia' => $m['distancia_ejes'],
                'anio' => $m['codigo_anio'],
                'planta' => $m['caracter_planta'],
            ], $reglas);
            $m['vin_calculado'] = $c['vin_base'];
            $m['vin_calculado_completo'] = $c['completo'];
            $m['vin_calculado_faltantes'] = $c['faltantes'];
        }
        unset($m);

        return $modelos;
    }

    /**
     * Arma el VIN base de lo capturado (ids de catálogo + valores).
     * Los catálogos deben estar activos, salvo que sea el mismo valor que
     * ya tenía el modelo que se edita ($previo).
     *
     * @return array resultado de VinBaseCalculadora::calcular, o ['error' => msg]
     */
    public function calcularVinBase(array $data, ?array $previo = null): array
    {
        $ref = [
            // campo del form => [catálogo, columna del modelo, etiqueta]
            'id_fabricante' => ['FABRICANTE', 'id_fabricante', 'Fabricante'],
            'id_tipo_vehiculo' => ['TIPO_VEHICULO', 'id_tipo_vehiculo', 'Tipo de vehículo'],
            'id_tipo_motor' => ['TIPO_MOTOR', 'id_tipo_motor', 'Tipo de motor'],
            'anio' => ['ANIO', 'id_cat_anio_vin', 'Año modelo'],
            'id_planta' => ['PLANTA', 'id_planta', 'Planta'],
        ];

        $filas = [];
        foreach ($ref as $campo => [$catalogo, $colModelo, $etiqueta]) {
            $id = intval($data[$campo] ?? 0);
            $fila = $id > 0 ? $this->model->selectParametro($catalogo, $id) : null;
            if (empty($fila)) {
                return ['error' => "$etiqueta: valor no válido"];
            }
            $mismoQueAntes = $previo && intval($previo[$colModelo] ?? 0) === $id;
            if (intval($fila['estado']) !== 1 && !$mismoQueAntes) {
                return ['error' => "$etiqueta: el valor seleccionado está inactivo en el glosario"];
            }
            $filas[$catalogo] = $fila;
        }

        return VinBaseCalculadora::calcular([
            'wmi' => $filas['FABRICANTE']['wmi'],
            'tipo' => $filas['TIPO_VEHICULO']['caracter'],
            'medicion_pos8' => $filas['TIPO_VEHICULO']['medicion_pos8'],
            'peso' => $data['peso_bruto_kg'] ?? null,
            'motor' => $filas['TIPO_MOTOR']['caracter'],
            'hp' => $data['potencia_hp'] ?? null,
            'distancia' => $data['distancia_ejes'] ?? null,
            'anio' => $filas['ANIO']['codigo'],
            'planta' => $filas['PLANTA']['caracter'],
        ], $this->model->selectReglasRango(true));
    }

    /*
    |--------------------------------------------------------------------------
    | DATOS DE INGENIERÍA → campos del NIV base
    | Regresa solo lo que se pudo determinar con certeza; lo demás va en null
    | para que el usuario lo capture.
    |--------------------------------------------------------------------------
    */

    public function getDatosIngenieria($idInventario)
    {
        $idInventario = intval($idInventario);
        if ($idInventario <= 0) {
            return ServiceResponse::success(["encontrado" => false]);
        }

        $conf = $this->model->selectConfiguracionIngenieria($idInventario);
        if (empty($conf)) {
            return ServiceResponse::success(["encontrado" => false]);
        }

        // Especificaciones dinámicas (por clave, no por id: los ids cambian entre ambientes)
        $specs = [];
        foreach ($this->model->selectEspecificacionesIngenieria($conf['id_configuracion']) as $e) {
            $specs[] = [
                "clave" => $this->normalizar($e['clave']),
                "unidad" => strtolower(trim($e['unidad'] ?? '')),
                "valor" => $e['valor'],
            ];
        }

        // ---- Peso bruto (kg): campo de la configuración, si no la especificación PBV
        $peso = $this->numero($conf['peso_bruto']);
        if (!$peso) {
            $peso = $this->numero($this->spec($specs, ['pbv', 'peso bruto vehicular']));
        }

        // ---- Potencia (HP): del motor; si no, especificación "Potencia" (ej. 480@1800)
        $hp = $this->numero($conf['potencia']);
        if ($hp) {
            $u = strtolower($conf['unidad_potencia'] ?? '');
            if (strpos($u, 'kw') !== false) $hp = $hp * 1.341;
            elseif (strpos($u, 'cv') !== false || strpos($u, 'ps') !== false) $hp = $hp * 0.986;
        } else {
            $hp = $this->numero($this->spec($specs, ['potencia']));
        }

        // ---- Tipo de motor (pos. 6): el que eligió Ingeniería en la configuración
        $combustible = $conf['combustible'] ?: ($conf['motor_tipo_combustible'] ?? '');
        $idTipoMotor = !empty($conf['id_tipo_motor_vin']) ? (int) $conf['id_tipo_motor_vin'] : null;

        // ---- Distancias (se regresan en mm; el front decide cuál usar según la clasificación)
        $wb = $this->mm($specs, ['distancia entre ejes', 'wb']);
        $largo = $this->mm($specs, ['largo total', 'longitud total']);

        return ServiceResponse::success([
            "encontrado" => true,
            "configuracion" => [
                "id" => $conf['id_configuracion'],
                "nombre" => $conf['nombre_unidad'],
                "estado" => $conf['estado'],
                "motor" => $conf['modelo_motor'],
            ],
            "peso_bruto_kg" => $peso ? round($peso) : null,
            "potencia_hp" => $hp ? (int) round($hp) : null,
            "id_tipo_motor" => $idTipoMotor,
            // Posición 4: siempre de Ingeniería (la captura no lo deja editar)
            "id_tipo_vehiculo" => !empty($conf['id_tipo_vehiculo_vin']) ? (int) $conf['id_tipo_vehiculo_vin'] : null,
            "combustible" => $combustible,
            "distancia_ejes_mm" => $wb,
            "largo_total_mm" => $largo,
        ]);
    }

    // Primer valor de especificación cuya clave contenga alguno de los textos
    private function spec(array $specs, array $buscar, &$unidad = null)
    {
        foreach ($buscar as $b) {
            foreach ($specs as $s) {
                if (strpos($s['clave'], $b) !== false && $this->numero($s['valor'])) {
                    $unidad = $s['unidad'];
                    return $s['valor'];
                }
            }
        }
        return null;
    }

    // Especificación de longitud convertida a mm
    private function mm(array $specs, array $buscar)
    {
        $unidad = '';
        $v = $this->numero($this->spec($specs, $buscar, $unidad));
        if (!$v) return null;
        if ($unidad === 'm') $v *= 1000;
        elseif ($unidad === 'cm') $v *= 10;
        return round($v);
    }

    // "4,200" → 4200 · "480@1800" → 480 · "-" → null
    private function numero($v)
    {
        if ($v === null) return null;
        $v = str_replace([',', ' '], '', (string) $v);
        if (preg_match('/^\d+(\.\d+)?/', $v, $m)) {
            $n = floatval($m[0]);
            return $n > 0 ? $n : null;
        }
        return null;
    }

    private function normalizar($t)
    {
        $t = mb_strtolower(trim((string) $t), 'UTF-8');
        return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }
}
