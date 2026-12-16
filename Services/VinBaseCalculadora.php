<?php

/**
 * Cálculo del NIV base (posiciones 1-8, 10 y 11) a partir del glosario.
 *
 * Fuente única de las reglas: catálogos cat_vin_* y cat_vin_reglas_rango
 * (posiciones 5, 7 y 8). La pantalla Inv_captura_vin hace la vista previa
 * con las mismas reglas, pero lo que se guarda lo decide esta clase.
 *
 * Formato del VIN base (no cambiar: lo usa Inv_series al generar):
 *   WMI(3) + pos 4..8 + "-" (pos 9, verificador) + pos 10 + pos 11
 *   ej. 3LD12B2J-VA
 *
 * Clase sin acceso a BD: recibe los datos y las reglas ya cargados.
 */
class VinBaseCalculadora
{
    public const MEDICION_PESO = 'PESO_BRUTO';
    public const MEDICION_POTENCIA = 'POTENCIA';
    public const MEDICION_DISTANCIA = 'DISTANCIA_EJES';
    public const MEDICION_LONGITUD = 'LONGITUD_TOTAL';

    /** Medición → posición del NIV y unidad en la que se captura */
    public const MEDICIONES = [
        self::MEDICION_PESO => ['posicion' => 5, 'unidad' => 'kg', 'nombre' => 'Peso bruto vehicular'],
        self::MEDICION_POTENCIA => ['posicion' => 7, 'unidad' => 'HP', 'nombre' => 'Potencia'],
        self::MEDICION_DISTANCIA => ['posicion' => 8, 'unidad' => 'mm', 'nombre' => 'Distancia entre ejes'],
        self::MEDICION_LONGITUD => ['posicion' => 8, 'unidad' => 'm', 'nombre' => 'Longitud total'],
    ];

    /** Formato válido de un VIN base guardado */
    public const PATRON_VIN_BASE = '/^[A-Z0-9]{8}-[A-Z0-9]{2}$/';

    /**
     * @param array $d [
     *   wmi, tipo (carácter pos 4), medicion_pos8 (DISTANCIA_EJES|LONGITUD_TOTAL),
     *   peso, motor (carácter pos 6), hp, distancia, anio (carácter pos 10),
     *   planta (carácter pos 11)
     * ]
     * @param array $reglas filas de cat_vin_reglas_rango (solo se usan las activas)
     * @return array [
     *   'posiciones' => ['wmi'=>..., 4=>..., 5=>..., 6=>..., 7=>..., 8=>..., 10=>..., 11=>...],
     *   'vin_base'   => '3LD12B2J-VA' (con "-" donde falte un dato),
     *   'completo'   => bool,
     *   'faltantes'  => ['Peso bruto vehicular: no hay regla activa para 75000 kg', ...]
     * ]
     */
    public static function calcular(array $d, array $reglas): array
    {
        $faltantes = [];

        $wmi = strtoupper(trim((string) ($d['wmi'] ?? '')));
        if (strlen($wmi) !== 3) {
            $faltantes[] = 'Fabricante (WMI)';
            $wmi = '';
        }

        $p = [
            'wmi' => $wmi,
            4 => self::caracter($d['tipo'] ?? '', 'Tipo de vehículo', $faltantes),
            5 => self::porRango($reglas, self::MEDICION_PESO, $d['peso'] ?? null, $faltantes),
            6 => self::caracter($d['motor'] ?? '', 'Tipo de motor', $faltantes),
            7 => self::porRango($reglas, self::MEDICION_POTENCIA, $d['hp'] ?? null, $faltantes),
            8 => '',
            10 => self::caracter($d['anio'] ?? '', 'Año modelo', $faltantes),
            11 => self::caracter($d['planta'] ?? '', 'Planta', $faltantes),
        ];

        $medicion8 = $d['medicion_pos8'] ?? '';
        if ($medicion8 !== self::MEDICION_DISTANCIA && $medicion8 !== self::MEDICION_LONGITUD) {
            $faltantes[] = 'Distancia / longitud: el tipo de vehículo no indica qué medida usa la posición 8';
        } else {
            $p[8] = self::porRango($reglas, $medicion8, $d['distancia'] ?? null, $faltantes);
        }

        return [
            'posiciones' => $p,
            'vin_base' => self::armar($p),
            'completo' => empty($faltantes),
            'faltantes' => $faltantes,
        ];
    }

    /** Mismo formato que siempre: 8 chars + "-" + año + planta */
    public static function armar(array $p): string
    {
        $wmi = $p['wmi'] !== '' ? $p['wmi'] : '---';
        $c = fn($k) => ($p[$k] ?? '') !== '' ? $p[$k] : '-';
        return $wmi . $c(4) . $c(5) . $c(6) . $c(7) . $c(8) . '-' . $c(10) . $c(11);
    }

    /**
     * Regla activa de la medición que contiene al valor (la de menor "orden"
     * si hubiera más de una; la pantalla de parámetros impide traslapes).
     */
    public static function reglaPara(array $reglas, string $medicion, $valor): ?array
    {
        if ($valor === null || $valor === '' || !is_numeric($valor)) {
            return null;
        }
        $valor = (float) $valor;
        $candidatas = array_filter($reglas, fn($r) => ($r['medicion'] ?? '') === $medicion
            && (int) ($r['estado'] ?? 0) === 1
            && self::contiene($r, $valor));

        if (!$candidatas) {
            return null;
        }
        usort($candidatas, fn($a, $b) => ((int) $a['orden'] <=> (int) $b['orden']) ?: ((int) $a['id_regla'] <=> (int) $b['id_regla']));
        return reset($candidatas);
    }

    public static function contiene(array $r, float $v): bool
    {
        if ($r['valor_min'] !== null && $r['valor_min'] !== '') {
            $min = (float) $r['valor_min'];
            if ((int) $r['min_inclusivo'] === 1 ? $v < $min : $v <= $min) {
                return false;
            }
        }
        if ($r['valor_max'] !== null && $r['valor_max'] !== '') {
            $max = (float) $r['valor_max'];
            if ((int) $r['max_inclusivo'] === 1 ? $v > $max : $v >= $max) {
                return false;
            }
        }
        return true;
    }

    /** ¿Los rangos de dos reglas comparten algún valor? */
    public static function seTraslapan(array $a, array $b): bool
    {
        return !self::terminaAntes($a, $b) && !self::terminaAntes($b, $a);
    }

    // ¿El rango $a termina antes de que empiece $b?
    private static function terminaAntes(array $a, array $b): bool
    {
        if ($a['valor_max'] === null || $a['valor_max'] === '' || $b['valor_min'] === null || $b['valor_min'] === '') {
            return false;
        }
        $aMax = (float) $a['valor_max'];
        $bMin = (float) $b['valor_min'];
        if ($aMax < $bMin) {
            return true;
        }
        // Se tocan en un punto: solo se traslapan si ambos lo incluyen
        return $aMax == $bMin && !((int) $a['max_inclusivo'] === 1 && (int) $b['min_inclusivo'] === 1);
    }

    /**
     * Huecos entre las reglas activas de una medición (valores que no
     * caerían en ninguna regla). Regresa textos para mostrar como aviso.
     */
    public static function huecos(array $reglas, string $medicion): array
    {
        $activas = array_values(array_filter($reglas, fn($r) => $r['medicion'] === $medicion && (int) $r['estado'] === 1));
        if (!$activas) {
            return ['No hay reglas activas: la posición ' . self::MEDICIONES[$medicion]['posicion'] . ' no se podrá calcular.'];
        }
        usort($activas, function ($a, $b) {
            $am = $a['valor_min'] === null ? -INF : (float) $a['valor_min'];
            $bm = $b['valor_min'] === null ? -INF : (float) $b['valor_min'];
            return $am <=> $bm;
        });

        $avisos = [];
        $u = self::MEDICIONES[$medicion]['unidad'];
        if ($activas[0]['valor_min'] !== null) {
            $avisos[] = 'Valores ' . ((int) $activas[0]['min_inclusivo'] === 1 ? 'menores que ' : 'hasta ') . self::num($activas[0]['valor_min']) . " $u no tienen regla.";
        }
        for ($i = 0; $i < count($activas) - 1; $i++) {
            $a = $activas[$i];
            $b = $activas[$i + 1];
            if ($a['valor_max'] === null) {
                continue;
            }
            $aMax = (float) $a['valor_max'];
            $bMin = $b['valor_min'] === null ? -INF : (float) $b['valor_min'];
            $pegadas = $aMax == $bMin && ((int) $a['max_inclusivo'] === 1 || (int) $b['min_inclusivo'] === 1);
            if ($aMax < $bMin || ($aMax == $bMin && !$pegadas)) {
                $avisos[] = 'Hueco entre "' . $a['caracter'] . '" y "' . $b['caracter'] . '": de ' . self::num($aMax) . ' a ' . self::num($bMin) . " $u no hay regla.";
            }
        }
        $hayAbierta = (bool) array_filter($activas, fn($r) => $r['valor_max'] === null);
        if (!$hayAbierta) {
            $maxGlobal = max(array_map(fn($r) => (float) $r['valor_max'], $activas));
            $avisos[] = 'Valores mayores que ' . self::num($maxGlobal) . " $u no tienen regla.";
        }
        return $avisos;
    }

    private static function num($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
    }

    private static function caracter($c, string $etiqueta, array &$faltantes): string
    {
        $c = strtoupper(trim((string) $c));
        if (strlen($c) !== 1) {
            $faltantes[] = $etiqueta;
            return '';
        }
        return $c;
    }

    private static function porRango(array $reglas, string $medicion, $valor, array &$faltantes): string
    {
        $info = self::MEDICIONES[$medicion];
        if ($valor === null || $valor === '' || !is_numeric($valor) || (float) $valor <= 0) {
            $faltantes[] = $info['nombre'];
            return '';
        }
        $r = self::reglaPara($reglas, $medicion, $valor);
        if (!$r) {
            $faltantes[] = $info['nombre'] . ': no hay regla activa para ' . self::num($valor) . ' ' . $info['unidad'];
            return '';
        }
        return strtoupper($r['caracter']);
    }
}
