<?php

/**
 * Parámetros del glosario VIN (pantalla "Parámetros del glosario" en
 * Inv_captura_vin): catálogos de las posiciones 1-3, 4, 6, 10 y 11 y reglas
 * de rango de las posiciones 5, 7 y 8.
 *
 * No hay borrado: un parámetro se desactiva (estado = 0) y deja de usarse
 * en capturas nuevas; los modelos NIV que ya lo usan no cambian.
 */
class Inv_glosario_vinService
{
    /** @var Inv_captura_vinModel */
    public $model;

    // Caracteres válidos en un NIV (sin I, O, Q)
    private const ALFABETO = 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';
    // La posición 10 (año) tampoco usa U, Z ni 0
    private const ALFABETO_ANIO = 'ABCDEFGHJKLMNPRSTVWXY123456789';

    public const CATEGORIAS = ['Camiones', 'Autobús', 'Automóvil'];
    public const ESTATUS_REPUVE = ['REGISTRADO', 'ACTUALIZACION', 'PROPUESTA'];
    public const MEDICIONES_POS8 = [VinBaseCalculadora::MEDICION_DISTANCIA, VinBaseCalculadora::MEDICION_LONGITUD];

    private const ETIQUETAS = [
        'FABRICANTE' => 'Fabricante (pos. 1-3)',
        'TIPO_VEHICULO' => 'Tipo de vehículo (pos. 4)',
        'TIPO_MOTOR' => 'Tipo de motor (pos. 6)',
        'ANIO' => 'Año modelo (pos. 10)',
        'PLANTA' => 'Planta (pos. 11)',
        'REGLA' => 'Regla de rango (pos. 5, 7 y 8)',
    ];

    /*
    |--------------------------------------------------------------------------
    | LISTADO
    |--------------------------------------------------------------------------
    */

    public function getParametros()
    {
        $data = [];
        foreach (array_keys(Inv_captura_vinModel::PARAMETROS) as $cat) {
            $data[strtolower($cat)] = $this->model->selectParametros($cat) ?: [];
        }

        // Avisos de huecos en las reglas activas (valores que no se podrían calcular)
        $avisos = [];
        foreach (array_keys(VinBaseCalculadora::MEDICIONES) as $m) {
            $avisos[$m] = VinBaseCalculadora::huecos($data['regla'], $m);
        }
        $data['avisos_reglas'] = $avisos;

        $data['opciones'] = [
            'categorias' => self::CATEGORIAS,
            'estatus_repuve' => self::ESTATUS_REPUVE,
            'mediciones' => VinBaseCalculadora::MEDICIONES,
        ];

        return ServiceResponse::success($data);
    }

    public function getHistorial($catalogo, $id)
    {
        $catalogo = strtoupper((string) $catalogo);
        if (!isset(Inv_captura_vinModel::PARAMETROS[$catalogo])) {
            return ServiceResponse::error("Catálogo no válido", 400);
        }
        return ServiceResponse::success($this->model->selectHistorialParametro($catalogo, intval($id)) ?: []);
    }

    /*
    |--------------------------------------------------------------------------
    | GUARDAR (alta o edición)
    |--------------------------------------------------------------------------
    */

    public function guardar(array $post, array $permisos)
    {
        $catalogo = strtoupper(trim((string) ($post['catalogo'] ?? '')));
        if (!isset(Inv_captura_vinModel::PARAMETROS[$catalogo])) {
            return ServiceResponse::error("Catálogo no válido", 400);
        }
        $id = intval($post['id'] ?? 0);

        if ($id > 0 && empty($permisos['u'])) {
            return ServiceResponse::error("No tiene permiso para modificar parámetros", 403);
        }
        if ($id <= 0 && empty($permisos['w'])) {
            return ServiceResponse::error("No tiene permiso para agregar parámetros", 403);
        }

        $antes = null;
        if ($id > 0) {
            $antes = $this->model->selectParametro($catalogo, $id);
            if (empty($antes)) {
                return ServiceResponse::error("El parámetro no existe", 404);
            }
        }

        $limpio = $this->normalizarYValidar($catalogo, $post);
        if (is_string($limpio)) {
            return ServiceResponse::error($limpio, 422);
        }

        $error = $this->validarContraExistentes($catalogo, $limpio, $id, $antes);
        if ($error) {
            return ServiceResponse::error($error, 422);
        }

        if ($id > 0) {
            if (!$this->model->updateParametro($catalogo, $id, $limpio)) {
                return ServiceResponse::error("No se pudo actualizar el parámetro");
            }
            $this->registrarCambios($catalogo, $id, $antes, $this->model->selectParametro($catalogo, $id));
            $msg = "Parámetro actualizado";
        } else {
            $id = (int) $this->model->insertParametro($catalogo, $limpio);
            if ($id <= 0) {
                return ServiceResponse::error("No se pudo guardar el parámetro");
            }
            $this->historial($catalogo, $id, 'ALTA', null, null, $this->resumen($catalogo, $limpio), 'Alta en ' . self::ETIQUETAS[$catalogo]);
            $msg = "Parámetro agregado";
        }

        // Avisos (no bloquean): huecos en las reglas, o modelos que ya usan un valor desactivado
        $avisos = [];
        if ($catalogo === 'REGLA') {
            $avisos = VinBaseCalculadora::huecos($this->model->selectReglasRango(), $limpio['medicion']);
        } elseif ($antes && (int) $antes['estado'] === 1 && (int) $limpio['estado'] !== 1) {
            $usan = $this->modelosQueUsan($catalogo, $id);
            if ($usan > 0) {
                $avisos[] = "Lo usan $usan modelo(s) NIV: conservan su VIN base, pero ya no se podrá elegir en capturas nuevas.";
            }
        }

        return ServiceResponse::success(["id" => $id, "avisos" => $avisos], $msg);
    }

    /*
    |--------------------------------------------------------------------------
    | Validación por catálogo
    | Regresa el arreglo listo para guardar, o un string con el error.
    |--------------------------------------------------------------------------
    */

    private function normalizarYValidar(string $catalogo, array $p)
    {
        $txt = fn($k, $max) => mb_substr(trim((string) ($p[$k] ?? '')), 0, $max);
        $opcional = fn($k, $max) => ($v = $txt($k, $max)) === '' ? null : $v;
        $estadoTxt = (string) ($p['estado'] ?? '1');
        $estado = $estadoTxt === '0' ? 0 : 1;

        $estatus = strtoupper(trim((string) ($p['estatus_repuve'] ?? '')));
        if ($estatus !== '' && !in_array($estatus, self::ESTATUS_REPUVE, true)) {
            return "Estatus REPUVE no válido";
        }
        $estatus = $estatus === '' ? null : $estatus;

        switch ($catalogo) {
            case 'FABRICANTE':
                $wmi = strtoupper($txt('wmi', 3));
                if (!preg_match('/^[' . self::ALFABETO . ']{3}$/', $wmi)) {
                    return "El WMI debe tener 3 caracteres válidos de NIV (letras sin I, O, Q y números)";
                }
                if ($txt('fabricante', 100) === '') {
                    return "Capture el nombre del fabricante";
                }
                return ['wmi' => $wmi, 'fabricante' => $txt('fabricante', 100),
                        'observaciones' => $opcional('observaciones', 255), 'estado' => $estado];

            case 'TIPO_VEHICULO':
                $c = $this->caracterValido($p['caracter'] ?? '', self::ALFABETO);
                if (!$c) return "El carácter debe ser una letra (sin I, O, Q) o un número";
                if ($txt('descripcion', 100) === '') return "Capture la descripción";
                if (!in_array($p['categoria'] ?? '', self::CATEGORIAS, true)) return "Seleccione la categoría";
                if (!in_array($p['medicion_pos8'] ?? '', self::MEDICIONES_POS8, true)) {
                    return "Indique qué mide la posición 8 para este tipo de vehículo";
                }
                return ['caracter' => $c, 'categoria' => $p['categoria'], 'descripcion' => $txt('descripcion', 100),
                        'medicion_pos8' => $p['medicion_pos8'], 'estatus_repuve' => $estatus,
                        'observaciones' => $opcional('observaciones', 255), 'estado' => $estado];

            case 'TIPO_MOTOR':
                $c = $this->caracterValido($p['caracter'] ?? '', self::ALFABETO);
                if (!$c) return "El carácter debe ser una letra (sin I, O, Q) o un número";
                if ($txt('descripcion', 50) === '') return "Capture la descripción (máximo 50 caracteres)";
                // Código de combustible que entra al SKU de Ingeniería (ej. DSL)
                $claveSku = strtoupper($txt('clave_sku', 10));
                if ($claveSku !== '' && !preg_match('/^[A-Z0-9]{1,10}$/', $claveSku)) {
                    return "La clave SKU solo puede tener letras y números (máximo 10)";
                }
                return ['caracter' => $c, 'clave_sku' => $claveSku === '' ? null : $claveSku,
                        'descripcion' => $txt('descripcion', 50), 'estatus_repuve' => $estatus,
                        'observaciones' => $opcional('observaciones', 255), 'estado' => $estado];

            case 'ANIO':
                $c = $this->caracterValido($p['codigo'] ?? '', self::ALFABETO_ANIO);
                if (!$c) return "El código del año debe ser una letra o número válido para la posición 10 (sin I, O, Q, U, Z ni 0)";
                $anio = intval($p['anio'] ?? 0);
                if ($anio < 1980 || $anio > 2100) return "Capture un año válido";
                return ['anio' => $anio, 'codigo' => $c, 'estado' => $estado];

            case 'PLANTA':
                $c = $this->caracterValido($p['caracter'] ?? '', self::ALFABETO);
                if (!$c) return "El carácter debe ser una letra (sin I, O, Q) o un número";
                if ($txt('planta', 100) === '') return "Capture el nombre de la planta";
                return ['caracter' => $c, 'planta' => $txt('planta', 100), 'domicilio' => $opcional('domicilio', 255),
                        'estatus_repuve' => $estatus, 'observaciones' => $opcional('observaciones', 255), 'estado' => $estado];

            case 'REGLA':
                $medicion = (string) ($p['medicion'] ?? '');
                if (!isset(VinBaseCalculadora::MEDICIONES[$medicion])) return "Seleccione qué mide la regla";
                $info = VinBaseCalculadora::MEDICIONES[$medicion];
                $c = $this->caracterValido($p['caracter'] ?? '', self::ALFABETO);
                if (!$c) return "El carácter debe ser una letra (sin I, O, Q) o un número";
                if ($txt('descripcion', 255) === '') return "Capture la descripción";

                $min = $this->numeroOpcional($p['valor_min'] ?? '');
                $max = $this->numeroOpcional($p['valor_max'] ?? '');
                if ($min === false || $max === false) return "Los límites deben ser números";
                if ($min === null && $max === null) return "Capture al menos un límite (mínimo o máximo)";
                if (($min !== null && $min < 0) || ($max !== null && $max < 0)) return "Los límites no pueden ser negativos";
                if ($min !== null && $max !== null && $min >= $max) return "El mínimo debe ser menor que el máximo";

                return ['posicion' => $info['posicion'], 'medicion' => $medicion, 'unidad' => $info['unidad'],
                        'caracter' => $c, 'descripcion' => $txt('descripcion', 255),
                        'valor_min' => $min, 'min_inclusivo' => !empty($p['min_inclusivo']) ? 1 : 0,
                        'valor_max' => $max, 'max_inclusivo' => !empty($p['max_inclusivo']) ? 1 : 0,
                        'estatus_repuve' => $estatus, 'observaciones' => $opcional('observaciones', 255),
                        'orden' => intval($p['orden'] ?? 0), 'estado' => $estado];
        }
        return "Catálogo no válido";
    }

    private function validarContraExistentes(string $catalogo, array $d, int $id, ?array $antes): ?string
    {
        $cfg = Inv_captura_vinModel::PARAMETROS[$catalogo];
        $codigo = $d[$cfg['codigo']];

        // No se cambia el código de algo que ya usan modelos NIV (cambiaría su VIN base)
        if ($antes && $cfg['fk_modelo']) {
            $usan = $this->modelosQueUsan($catalogo, $id);
            if ($usan > 0 && strtoupper((string) $antes[$cfg['codigo']]) !== $codigo) {
                return "No se puede cambiar el código: lo usan $usan modelo(s) NIV. Dé de alta un registro nuevo y desactive este.";
            }
            if ($usan > 0 && $catalogo === 'TIPO_VEHICULO' && $antes['medicion_pos8'] !== $d['medicion_pos8']) {
                return "No se puede cambiar qué mide la posición 8: lo usan $usan modelo(s) NIV y su distancia/longitud ya está capturada en otra unidad.";
            }
        }

        if ($catalogo === 'ANIO') {
            if ($this->model->selectAnioPorValor($d['anio'], $id)) {
                return "El año {$d['anio']} ya está dado de alta";
            }
            // El código se repite cada 30 años: solo no puede haber dos activos iguales
            if ($d['estado'] === 1) {
                foreach ($this->model->selectParametrosPorCodigo($catalogo, $codigo, $id) ?: [] as $r) {
                    if ((int) $r['estado'] === 1) {
                        return "El código $codigo ya lo usa el año {$r['anio']} (activo). Desactívelo primero.";
                    }
                }
            }
            return null;
        }

        if ($catalogo === 'REGLA') {
            $otras = array_filter($this->model->selectReglasRango() ?: [], fn($r) => (int) $r['id_regla'] !== $id);
            foreach ($otras as $r) {
                if ((int) $r['posicion'] === $d['posicion'] && $r['medicion'] === $d['medicion'] && strtoupper($r['caracter']) === $codigo) {
                    return "Ya existe una regla con el carácter $codigo para esta medición; edítela en lugar de crear otra.";
                }
            }
            if ($d['estado'] !== 1) {
                return null;
            }
            foreach ($otras as $r) {
                if ((int) $r['estado'] !== 1 || (int) $r['posicion'] !== $d['posicion']) {
                    continue;
                }
                if (strtoupper($r['caracter']) === $codigo) {
                    return "El carácter $codigo ya lo usa otra regla activa de la posición {$d['posicion']} ({$r['descripcion']}).";
                }
                if ($r['medicion'] === $d['medicion'] && VinBaseCalculadora::seTraslapan($r, $d)) {
                    return "El rango se encima con la regla \"{$r['caracter']}\" ({$r['descripcion']}). Ajuste primero esa regla.";
                }
            }
            return null;
        }

        // Catálogos: el código es único (para reutilizar uno, reactive el registro)
        if ($this->model->selectParametrosPorCodigo($catalogo, $codigo, $id)) {
            return "El código $codigo ya existe en este catálogo (puede estar inactivo: reactívelo en lugar de crear otro).";
        }
        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Historial
    |--------------------------------------------------------------------------
    */

    private function registrarCambios(string $catalogo, int $id, array $antes, ?array $despues): void
    {
        if (!$despues) return;
        foreach (Inv_captura_vinModel::PARAMETROS[$catalogo]['campos'] as $campo) {
            $a = $this->valorTexto($campo, $antes[$campo] ?? null);
            $d = $this->valorTexto($campo, $despues[$campo] ?? null);
            if ($a !== $d) {
                $this->historial($catalogo, $id, 'MODIFICACION', $campo, $a, $d, self::ETIQUETAS[$catalogo]);
            }
        }
    }

    private function historial(string $catalogo, int $id, string $accion, ?string $campo, $anterior, $nuevo, string $detalle): void
    {
        try {
            $this->model->insertHistorialParametro([
                'catalogo' => $catalogo, 'id_registro' => $id, 'accion' => $accion, 'campo' => $campo,
                'valor_anterior' => $anterior, 'valor_nuevo' => $nuevo, 'detalle' => $detalle,
                'usuarioid' => $_SESSION['idUser'] ?? null,
            ]);
        } catch (\Throwable $e) {
            // El historial nunca debe impedir guardar
            error_log('Inv_glosario_vinService::historial: ' . $e->getMessage());
        }
    }

    private function resumen(string $catalogo, array $d): string
    {
        $cfg = Inv_captura_vinModel::PARAMETROS[$catalogo];
        $partes = [];
        foreach ($cfg['campos'] as $k) {
            $v = $this->valorTexto($k, $d[$k] ?? null);
            if ($v !== null && $v !== '') $partes[] = "$k: $v";
        }
        return implode(' · ', $partes);
    }

    private function valorTexto(string $campo, $v): ?string
    {
        if ($v === null || $v === '') return null;
        if ($campo === 'estado') return (int) $v === 1 ? 'Activo' : 'Inactivo';
        if ($campo === 'min_inclusivo' || $campo === 'max_inclusivo') return (int) $v === 1 ? 'Incluye el límite' : 'No incluye el límite';
        if (is_numeric($v) && !in_array($campo, ['caracter', 'codigo', 'wmi'], true)) {
            return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        }
        return trim((string) $v);
    }

    /*
    |--------------------------------------------------------------------------
    | Utilidades
    |--------------------------------------------------------------------------
    */

    private function modelosQueUsan(string $catalogo, int $id): int
    {
        $fila = array_values(array_filter($this->model->selectParametros($catalogo) ?: [], fn($r) => (int) $r['id'] === $id));
        return $fila ? (int) $fila[0]['modelos_usan'] : 0;
    }

    private function caracterValido($c, string $alfabeto): ?string
    {
        $c = strtoupper(trim((string) $c));
        return (strlen($c) === 1 && strpos($alfabeto, $c) !== false) ? $c : null;
    }

    /** '' → null · número → float · otra cosa → false */
    private function numeroOpcional($v)
    {
        $v = str_replace([',', ' '], '', trim((string) $v));
        if ($v === '') return null;
        return is_numeric($v) ? (float) $v : false;
    }
}
