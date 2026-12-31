<?php

/** XLSX de solo lectura para reportes. Cada hoja se escribe por fila en disco. */
class Srv_xlsxWriter
{
    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const OFFICE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const TYPES = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
    private const RELS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** Las últimas columnas de cada hoja son decimales. Devuelve un recurso listo para descargar. */
    public function build(iterable $sheets, int|array $amountColumns)
    {
        $archive = tmpfile();
        if (!$archive) {
            throw new RuntimeException('No se pudo crear el archivo temporal.');
        }
        $path = stream_get_meta_data($archive)['uri'];
        $zip = new ZipArchive();
        $files = [];
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo abrir el XLSX.');
            }
            $names = [];
            foreach ($sheets as $name => $rows) {
                $names[] = $name;
                $file = tmpfile();
                if (!$file) {
                    throw new RuntimeException('No se pudo crear la hoja temporal.');
                }
                $files[] = $file;
                $this->writeSheet($file, $rows, is_array($amountColumns) ? $amountColumns[$name] : $amountColumns);
                $entry = 'xl/worksheets/sheet' . count($names) . '.xml';
                if (!fflush($file) || !$zip->addFile(stream_get_meta_data($file)['uri'], $entry)) {
                    throw new RuntimeException('No se pudo agregar la hoja al XLSX.');
                }
            }
            $this->workbook($zip, $names);
            if (!$zip->close()) {
                throw new RuntimeException('No se pudo finalizar el XLSX.');
            }
            // libzip reemplaza el archivo al cerrar. Abrir el resultado antes de liberar el temporal.
            $output = fopen($path, 'rb');
            if (!$output) {
                throw new RuntimeException('No se pudo leer el XLSX.');
            }
            return $output;
        } finally {
            unset($zip);
            foreach ($files as $file) {
                fclose($file);
            }
            fclose($archive);
        }
    }

    private function writeSheet($file, iterable $rows, int $amountColumns): void
    {
        $this->write($file, self::XML . '<worksheet xmlns="' . self::MAIN . '">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" '
            . 'activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>');
        $number = 0;
        foreach ($rows as $row) {
            ++$number;
            if ($number > 1048576) {
                throw new RuntimeException('La hoja supera el límite de filas de Excel.');
            }
            $xml = '<row r="' . $number . '">';
            $firstAmount = count($row) - $amountColumns;
            foreach ($row as $index => $value) {
                if ($number > 1 && $index >= $firstAmount) {
                    if (!preg_match('/^-?\d+(?:\.\d+)?$/D', (string)$value)) {
                        throw new RuntimeException('Importe inválido para Excel.');
                    }
                    $xml .= '<c s="2"><v>' . $value . '</v></c>';
                } elseif ($number > 1 && is_int($value)) {
                    $xml .= '<c><v>' . $value . '</v></c>';
                } else {
                    $style = $number === 1 ? ' s="1"' : '';
                    $xml .= '<c t="inlineStr"' . $style . '><is><t xml:space="preserve">'
                        . $this->escape((string)$value) . '</t></is></c>';
                }
            }
            $this->write($file, $xml . '</row>');
        }
        $this->write($file, '</sheetData></worksheet>');
    }

    private function write($file, string $xml): void
    {
        if (fwrite($file, $xml) !== strlen($xml)) {
            throw new RuntimeException('Escritura incompleta de la hoja.');
        }
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    private function workbook(ZipArchive $zip, array $names): void
    {
        $types = self::XML . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . self::TYPES . 'sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="' . self::TYPES . 'styles+xml"/>';
        $relations = self::XML . '<Relationships xmlns="' . self::RELS . '">';
        $book = self::XML . '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::OFFICE . '">'
            . '<bookViews><workbookView/></bookViews><sheets>';
        foreach ($names as $index => $name) {
            $id = $index + 1;
            $path = 'worksheets/sheet' . $id . '.xml';
            $types .= '<Override PartName="/xl/' . $path . '" ContentType="' . self::TYPES . 'worksheet+xml"/>';
            $relations .= '<Relationship Id="rId' . $id . '" Type="' . self::OFFICE . '/worksheet" Target="' . $path . '"/>';
            $book .= '<sheet name="' . $this->escape($name) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
        }
        $relations .= '<Relationship Id="styles" Type="' . self::OFFICE . '/styles" Target="styles.xml"/>';
        $parts = [
            '[Content_Types].xml' => $types . '</Types>',
            '_rels/.rels' => self::XML . '<Relationships xmlns="' . self::RELS . '"><Relationship Id="book" '
                . 'Type="' . self::OFFICE . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $book . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $relations . '</Relationships>',
            'xl/styles.xml' => self::XML . '<styleSheet xmlns="' . self::MAIN . '">'
                . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
                . '<fonts count="2"><font/><font><b/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill>'
                . '<fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="3"><xf xfId="0" numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
                . '<xf xfId="0" numFmtId="0" fontId="1" fillId="0" borderId="0" applyFont="1"/>'
                . '<xf xfId="0" numFmtId="164" fontId="0" fillId="0" borderId="0" applyNumberFormat="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ];
        foreach ($parts as $path => $content) {
            if (!$zip->addFromString($path, $content)) {
                throw new RuntimeException('No se pudo completar el libro Excel.');
            }
        }
    }
}
