<?php

/**
 * Generador OOXML (.xlsx) nativo para la Bandeja Operativa de Logística.
 * Incluye el resumen de todos los filtros aplicados y soporte de fallback a CSV UTF-8 BOM.
 */
final class LgsBandejaReporteXlsx
{
    private static function xml($s): string
    {
        $texto = htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true);
        $texto = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$texto);
        return $texto ?? '';
    }

    private static function celda(string $col, int $fila, $valor, int $estilo = 0, bool $numero = false): string
    {
        $ref = $col . $fila;
        if ($numero) {
            $n = (float)$valor;
            return '<c r="' . $ref . '" s="' . $estilo . '"><v>' . (is_finite($n) ? $n : 0) . '</v></c>';
        }
        return '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml($valor) . '</t></is></c>';
    }

    private static function fila(int $n, array $cells, ?int $alto = null): string
    {
        return '<row r="' . $n . '"' . ($alto ? ' ht="' . $alto . '" customHeight="1"' : '') . '>' . implode('', $cells) . '</row>';
    }

    private static function letraColumna(int $n): string
    {
        $res = '';
        while ($n > 0) {
            $n--;
            $res = chr(65 + ($n % 26)) . $res;
            $n = intdiv($n, 26);
        }
        return $res;
    }

    private static function formatFecha(?string $v): string
    {
        $s = trim((string)$v);
        if ($s === '' || $s === '0000-00-00' || $s === '0000-00-00 00:00:00') {
            return '—';
        }
        return substr($s, 0, 16);
    }

    private static function mapFinanzasTexto(?string $est): string
    {
        switch (strtoupper(trim((string)$est))) {
            case 'PAGADO':
                return 'Pagado';
            case 'CREDITO_AUTORIZADO':
                return 'Crédito Autorizado';
            case 'PARCIAL_AUTORIZADO':
                return 'Parcialmente Pagado';
            default:
                return 'Pendiente Finanzas';
        }
    }

    /**
     * Construye el archivo XLSX en un temporal y retorna su ruta absoluta.
     */
    public static function generarArchivo(array $rows, array $filtrosLegibles): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('La extensión ZipArchive no está disponible en PHP.');
        }

        $zip = new ZipArchive();
        $archivo = tempnam(sys_get_temp_dir(), 'lgs_bandeja_xlsx_');
        if (!$archivo || $zip->open($archivo, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No fue posible crear el archivo temporal XLSX.');
        }

        $fechaGen = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('d/m/Y H:i');

        $filtrosActivos = [];
        $todosFiltrosTxt = [];
        foreach ($filtrosLegibles as $label => $val) {
            $valStr = trim((string)$val);
            $todosFiltrosTxt[] = $label . ': ' . ($valStr !== '' ? $valStr : 'Todos');
            if ($valStr !== '' && strcasecmp($valStr, 'Todos') !== 0) {
                $filtrosActivos[] = $label . ': ' . $valStr;
            }
        }
        $resumenActivos = !empty($filtrosActivos)
            ? implode(' | ', $filtrosActivos)
            : 'Sin filtros específicos (Todos los registros)';
        $detalleFiltros = implode('  ·  ', $todosFiltrosTxt);

        $headers = [
            'ID',
            'VIN',
            'N/S',
            'Modelo',
            'Pedido',
            'Destino Pedidos',
            'Destino Confirmado',
            'Conf. Destino Comercial',
            'Usuario Conf. Comercial',
            'Estatus Planta',
            'Comercial (Facturación)',
            'Factura',
            'Finanzas',
            'Estado Logístico',
            'Folio Envío',
            'Fecha Salida',
            'Fecha Llegada',
        ];

        $letras = [];
        for ($i = 0; $i < count($headers); $i++) {
            $letras[] = self::letraColumna($i + 1);
        }
        $ultimaCol = $letras[count($letras) - 1];

        $filas = [];
        $r = 1;
        $filas[] = self::fila($r, [
            self::celda('A', $r, 'BANDEJA OPERATIVA DE LOGÍSTICA — REPORTE FILTRADO', 1),
            self::celda('M', $r, 'Generado: ' . $fechaGen . ' | Registros: ' . count($rows), 5),
        ], 30);
        $r++;
        $filas[] = self::fila($r, [
            self::celda('A', $r, 'Filtros aplicados: ' . $resumenActivos, 4),
        ], 24);
        $r++;
        $filas[] = self::fila($r, [
            self::celda('A', $r, 'Detalle completo de filtros: ' . $detalleFiltros, 5),
        ], 22);
        $r++;
        $filas[] = self::fila($r, [], 8);

        $r++;
        $headerRowIdx = $r;
        $headCells = [];
        foreach ($headers as $idx => $lbl) {
            $headCells[] = self::celda($letras[$idx], $r, $lbl, 2);
        }
        $filas[] = self::fila($r, $headCells, 28);

        foreach ($rows as $item) {
            $r++;
            $destConf = intval($item['destino_confirmado'] ?? 0) === 1
                ? (string)($item['destino_descripcion'] ?? '')
                : 'Por Confirmar';
            $confCom = intval($item['confirmacion_comercial_destino'] ?? 0) === 1
                ? 'Confirmado'
                : 'Pendiente';
            $usrCom = trim((string)($item['confirmacion_comercial_usuario'] ?? ''));
            if ($usrCom === '') {
                $usrCom = ($confCom === 'Confirmado') ? 'Comercial' : '—';
            }
            $estPlanta = strtoupper(trim((string)($item['estatus_planta'] ?? ''))) === 'LIBERADO'
                ? 'Liberado'
                : 'Preliberado';
            $comFact = intval($item['facturado'] ?? 0) === 1 ? 'Facturado' : 'No facturado';
            $factura = trim((string)($item['factura'] ?? '')) ?: '—';
            $finanzas = self::mapFinanzasTexto($item['estatus_finanzas'] ?? 'PENDIENTE');

            $vals = [
                intval($item['id_lgs_unidad'] ?? 0),
                (string)($item['vin'] ?? ''),
                (string)($item['num_serie'] ?? ''),
                (string)($item['modelo_unidad'] ?? ''),
                (string)($item['folio_pedido'] ?? '-'),
                (string)($item['destino_pedido'] ?? 'Por Definir'),
                $destConf,
                $confCom,
                $usrCom,
                $estPlanta,
                $comFact,
                $factura,
                $finanzas,
                (string)($item['estado_proceso_texto'] ?? 'Pendiente'),
                (string)($item['envio_folio'] ?? '—'),
                self::formatFecha($item['fecha_salida'] ?? ''),
                self::formatFecha($item['fecha_llegada'] ?? ''),
            ];

            $cells = [];
            foreach ($vals as $idx => $v) {
                $isNum = ($idx === 0);
                $cells[] = self::celda($letras[$idx], $r, $v, $isNum ? 3 : 0, $isNum);
            }
            $filas[] = self::fila($r, $cells, 22);
        }

        if (empty($rows)) {
            $r++;
            $filas[] = self::fila($r, [
                self::celda('A', $r, 'No se encontraron unidades para los filtros seleccionados.', 4),
            ], 24);
        }

        $lastDataRow = max($headerRowIdx, $r);
        $merges = [
            'A1:L1',
            'M1:' . $ultimaCol . '1',
            'A2:' . $ultimaCol . '2',
            'A3:' . $ultimaCol . '3',
        ];
        if (empty($rows)) {
            $merges[] = 'A' . $r . ':' . $ultimaCol . $r;
        }

        $anchos = [9, 22, 14, 24, 15, 28, 28, 20, 24, 15, 20, 16, 20, 16, 15, 18, 18];
        $colXml = '';
        foreach ($anchos as $i => $w) {
            $x = $i + 1;
            $colXml .= '<col min="' . $x . '" max="' . $x . '" width="' . $w . '" customWidth="1"/>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="1">'
            . '<pane ySplit="' . $headerRowIdx . '" topLeftCell="A' . ($headerRowIdx + 1) . '" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . '<cols>' . $colXml . '</cols>'
            . '<sheetData>' . implode('', $filas) . '</sheetData>'
            . '<autoFilter ref="A' . $headerRowIdx . ':' . $ultimaCol . $lastDataRow . '"/>'
            . '<mergeCells count="' . count($merges) . '">'
            . implode('', array_map(static fn($m) => '<mergeCell ref="' . $m . '"/>', $merges))
            . '</mergeCells>'
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="10"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><color rgb="FF0B2852"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF153D72"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0B2852"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCEEFF"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $typesXml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $zip->addFromString('[Content_Types].xml', $typesXml);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Bandeja Logistica" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $archivo;
    }

    /**
     * Descarga el archivo .xlsx (o CSV UTF-8 BOM si ZipArchive no está disponible).
     */
    public static function descargar(array $rows, array $filtrosLegibles): void
    {
        $stamp = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('Ymd_His');

        if (!class_exists('ZipArchive')) {
            self::descargarCsvFallback($rows, $filtrosLegibles, $stamp);
            return;
        }

        $archivo = self::generarArchivo($rows, $filtrosLegibles);
        $nombre = 'Bandeja_Logistica_' . $stamp . '.xlsx';

        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Content-Length: ' . filesize($archivo));
        header('Cache-Control: no-store');
        readfile($archivo);
        @unlink($archivo);
    }

    private static function descargarCsvFallback(array $rows, array $filtrosLegibles, string $stamp): void
    {
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="Bandeja_Logistica_' . $stamp . '.csv"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['BANDEJA OPERATIVA DE LOGÍSTICA — REPORTE FILTRADO']);
        foreach ($filtrosLegibles as $lbl => $val) {
            fputcsv($out, ['Filtro: ' . $lbl, trim((string)$val) !== '' ? (string)$val : 'Todos']);
        }
        fputcsv($out, []);
        fputcsv($out, [
            'ID', 'VIN', 'N/S', 'Modelo', 'Pedido', 'Destino Pedidos', 'Destino Confirmado',
            'Conf. Destino Comercial', 'Usuario Conf. Comercial', 'Estatus Planta',
            'Comercial (Facturación)', 'Factura', 'Finanzas', 'Estado Logístico',
            'Folio Envío', 'Fecha Salida', 'Fecha Llegada',
        ]);
        foreach ($rows as $item) {
            fputcsv($out, [
                intval($item['id_lgs_unidad'] ?? 0),
                (string)($item['vin'] ?? ''),
                (string)($item['num_serie'] ?? ''),
                (string)($item['modelo_unidad'] ?? ''),
                (string)($item['folio_pedido'] ?? '-'),
                (string)($item['destino_pedido'] ?? 'Por Definir'),
                intval($item['destino_confirmado'] ?? 0) === 1 ? (string)($item['destino_descripcion'] ?? '') : 'Por Confirmar',
                intval($item['confirmacion_comercial_destino'] ?? 0) === 1 ? 'Confirmado' : 'Pendiente',
                (string)($item['confirmacion_comercial_usuario'] ?? '—'),
                strtoupper(trim((string)($item['estatus_planta'] ?? ''))) === 'LIBERADO' ? 'Liberado' : 'Preliberado',
                intval($item['facturado'] ?? 0) === 1 ? 'Facturado' : 'No facturado',
                trim((string)($item['factura'] ?? '')) ?: '—',
                self::mapFinanzasTexto($item['estatus_finanzas'] ?? 'PENDIENTE'),
                (string)($item['estado_proceso_texto'] ?? 'Pendiente'),
                (string)($item['envio_folio'] ?? '—'),
                self::formatFecha($item['fecha_salida'] ?? ''),
                self::formatFecha($item['fecha_llegada'] ?? ''),
            ]);
        }
        fclose($out);
    }
}
