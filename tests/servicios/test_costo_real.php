<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

use Requests\Srv_indicadores\CostoRealRequest;

$root = dirname(__DIR__, 2);
foreach (['Libraries/Core/Requests', 'Libraries/Core/ServiceResponse', 'Libraries/Core/Auditable',
    'Enums/Srv_estatusEnum', 'Enums/Srv_accionEnum', 'Requests/Srv_indicadores/CostoRealRequest'] as $file) {
    require_once "$root/$file.php";
}

const SRV_ORDENES = 1;
const SRV_TARIFAS = 2;

trait Loggable
{
    protected function logMessage(...$args): void {}
}

class Mysql
{
    public function __construct() {}
}

foreach (['Models/Srv_tramoModel', 'Models/Srv_costoRealModel', 'Services/Srv_permisosService',
    'Services/Srv_tarifasService', 'Services/Srv_tiemposService', 'Services/Srv_costosService',
    'Services/Srv_costoRealService', 'Services/Srv_xlsxWriter', 'Services/Srv_costoRealExcelService'] as $file) {
    require_once "$root/$file.php";
}

class IndicatorPolicy extends Srv_permisosService
{
    public function can(array $user, string $permiso, ?int $modulo = null): bool
    {
        return $permiso === 'r' && in_array($modulo, $user['permissions'], true);
    }

    public function scopeFilters(array $user): array
    {
        return $user['scope'];
    }
}

class IndicatorModel extends Srv_costoRealModel
{
    public array $queries = [];
    public array $orders = [];
    public array $labor = [];
    public array $overtime = [];
    public array $materials = [];
    public array $suppliers = [];
    public array $consumption = [];

    public string $offset = '00:00:00';

    public function select(string $query, array $arrValues = []): array
    {
        if ($query !== 'SELECT TIMEDIFF(NOW(), UTC_TIMESTAMP()) AS desfase') {
            throw new RuntimeException('Consulta inesperada.');
        }
        return ['desfase' => $this->offset];
    }

    public function select_all(string $query, array $arrValues = []): array
    {
        $this->queries[] = [$query, $arrValues];
        if (str_contains($query, 'FROM mrp_planta p')) {
            $plants = [];
            foreach ($this->orders as $order) {
                $id = $order['plantaid'];
                if (str_contains($query, 'p.idplanta = ?') && $id !== $arrValues[0]) {
                    continue;
                }
                if (str_contains($query, 'usuarioid = ?') && $order['usuarioid'] !== $arrValues[0]) {
                    continue;
                }
                $plants[$id] = ['id' => (string)$id, 'nombre' => "Planta $id"];
            }
            return array_values($plants);
        }
        if (str_contains($query, 'FROM srv_tra_ordenes o')) {
            [$close, $cancel, $after, $closed, $cancelled, $start, $end] = $arrValues;
            $index = 7;
            $statuses = [$closed, $cancelled];
            if (str_contains($query, 'AND o.estatus = ?')) {
                $statuses = [$arrValues[$index++]];
            }
            $plant = str_contains($query, 'o.plantaid = ?') ? $arrValues[$index++] : null;
            $owner = str_contains($query, 'o.usuarioid = ?') ? $arrValues[$index++] : null;
            $rows = array_filter($this->orders, static fn($row) => $row['idorden'] > $after
                && in_array($row['estatus'], $statuses, true) && $row['fecha'] >= $start && $row['fecha'] < $end
                && ($owner === null || $row['usuarioid'] === $owner)
                && ($plant === null || $row['plantaid'] === $plant));
            return array_slice($rows, 0, 200);
        }
        $source = match (true) {
            str_contains($query, 'FROM srv_tra_alm_documentos') => $this->consumption,
            str_contains($query, 'FROM srv_tra_materiales') => $this->materials,
            str_contains($query, 'FROM srv_tra_tramos t') => $this->overtime,
            str_contains($query, 'FROM srv_tra_actividades a') => $this->labor,
            str_contains($query, 'FROM srv_tra_actividades') => $this->suppliers,
            default => [],
        };
        return array_values(array_filter($source, static fn($row) => in_array($row['idorden'], $arrValues, true)
            && (!str_contains($query, 'a.estado != 0') || ($row['estado'] ?? 2) != 0)));
    }
}

function checkCost(bool $ok, string $message): void
{
    static $checks = 0;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
    $GLOBALS['checks'] = $checks;
}

function orderFixture(int $id, string $status, int $plant = 56): array
{
    return ['idorden' => $id, 'folio' => "OT-$id", 'vin' => '00000000000000001', 'estatus' => $status,
        'materiales_historicos' => 0, 'vin_modelo' => 'Modelo A', 'tipo_servicio' => 'pintura',
        'idtipo_servicio' => 1, 'tipo_nombre' => 'Pintura', 'fecha' => '2026-02-01 02:00:00', 'usuarioid' => $id, 'plantaid' => $plant];
}

$model = new IndicatorModel();
$model->orders = [
    orderFixture(1, 'finalizada') + ['apertura' => '2025-12-31'],
    ['materiales_historicos' => 1, 'vin_modelo' => null] + orderFixture(2, 'cancelada'),
    orderFixture(3, 'en_proceso'), orderFixture(4, 'finalizada', 57),
];
$model->labor = [
    ['idorden' => 1, 'tipo_ejecutor' => 'tecnico', 'tarifa_hora' => '100.0000', 'tramos' => 2,
        'ciclos' => [1, 2], 'horas_reales' => '1.50', 'costo_real' => '150.00'],
    ['idorden' => 2, 'tipo_ejecutor' => 'tecnico', 'tarifa_hora' => null, 'tramos' => 0,
        'horas_reales' => '1.00', 'costo_real' => '75.00'],
];
$model->materials = [['idorden' => 2, 'cantidad_consumida' => '2.50', 'costo_unitario_real' => '10.00']];
$model->consumption = [['idorden' => 1, 'importe_real' => '80.00'], ['idorden' => 3, 'importe_real' => '200.00'],
    ['idorden' => 4, 'importe_real' => '900.00']];
$model->suppliers = [['idorden' => 1, 'tipo_ejecutor' => 'proveedor', 'costo_real' => '20.00']];
$service = new Srv_costoRealService($model, new IndicatorPolicy());
$user = ['permissions' => [SRV_ORDENES, SRV_TARIFAS], 'plantaid' => 56, 'scope' => ['plantaid' => 56]];
$query = ['desde' => '2026-01-01', 'hasta' => '2026-01-31', 'rubros' => CostoRealRequest::RUBROS];
$report = $service->query($user, $query);
checkCost($report->code === 200 && $report->data['total'] === '350.00' && $report->data['promedio_ot'] === '175.00', 'Total y promedio');
$rows = $report->data['filas'];
checkCost(array_column($rows, 'idorden') === [1, 2] && $rows[0]['total'] === '250.00', 'Solo OT terminales de la planta');
checkCost($rows[0]['tipo_servicio']['id'] === 1 && $rows[0]['vin'] === '00000000000000001', 'Datos de OT');
checkCost($rows[1]['cancelada'] && $rows[1]['historica'] && $rows[1]['materiales'] === '25.00', 'Cancelada histórica');
checkCost($rows[1]['mano_obra_manual'] && !$rows[0]['mano_obra_manual'], 'Marca de captura manual');
$detail = (new Srv_costosService())->calculate([$model->labor[1]], $model->materials);
checkCost((float)$rows[1]['total'] === $detail['real']['total'], '13. Cuadra con el detalle de la OT manual');
$detail = (new Srv_costosService())->calculate([$model->labor[0], $model->suppliers[0]], [], [$model->consumption[0]]);
checkCost((float)$rows[0]['total'] === $detail['real']['total'], 'Cuadra con el detalle de OT medida');
checkCost(count($model->queries) === 5, 'Una lectura por fuente, sin consultas por OT');
$sql = implode(' ', array_column($model->queries, 0));
checkCost(str_contains($sql, 'MAX(created_at) AS created_at') && str_contains($sql, 'GROUP BY idorden, estatus_nuevo')
    && str_contains($sql, 'h.created_at < ?') && str_contains($sql, 'o.plantaid = ?'), 'Fecha terminal y alcance');
checkCost(str_contains($sql, 'SUM(-l.importe)') && str_contains($sql, 'l.tipo = d.tipo')
    && str_contains($sql, 'COUNT(t.idtramo)') && !str_contains($sql, 'TIMESTAMPDIFF'), 'Signos y conteo de tramos');
checkCost(!str_contains($sql, 'srv_cat_tarifas_tecnico') && !str_contains($sql, 'FOR SHARE'), 'Tarifa congelada y SQL compatible');
checkCost($service->query($user, ['desde' => '2025-12-01', 'hasta' => '2025-12-31'] + $query)->data['ot'] === 0, 'Diciembre sin cierres');
checkCost($service->query($user, ['incluir_canceladas' => '0'] + $query)->data['ot'] === 1, 'Excluir canceladas');
checkCost($service->query($user, ['agrupar' => 'modelo'] + $query)->data['filas'][1]['modelo'] === 'Sin modelo', 'Modelo NULL');
checkCost($service->query($user, ['agrupar' => 'tipo_servicio'] + $query)->data['filas'][0]['total'] === '350.00', 'Agrupar por tipo');
checkCost($service->query($user, ['limite' => 1, 'pagina' => 2] + $query)->data['total'] === '350.00', 'Totales sin paginar');
checkCost($rows[0]['fecha'] === '2026-01-31' && $model->queries[0][1][5] === '2026-01-01 06:00:00'
    && $model->queries[0][1][6] === '2026-02-01 06:00:00', 'Cierre 31 de enero 20:00 México guardado en UTC');
checkCost($service->query($user, ['desde' => '2026-02-01', 'hasta' => '2026-02-28'] + $query)->data['ot'] === 0,
    'El cierre de enero no se repite en febrero');
$model->offset = '-06:00:00';
$model->orders[0]['fecha'] = '2026-01-31 20:00:00';
checkCost($service->query($user, $query)->data['filas'][0]['fecha'] === '2026-01-31', 'BD en hora de México');
$model->offset = '00:00:00';
$model->orders[0]['fecha'] = '2026-02-01 02:00:00';
$own = ['scope' => ['usuarioid' => 1]] + $user;
$ownReport = $service->query($own, ['usuarioid' => 2] + $query)->data;
checkCost($ownReport['ot'] === 1 && $ownReport['total'] === '250.00' && $ownReport['filas'][0]['idorden'] === 1,
    'Alcance propio, sin aceptar usuarioid externo');
$model->labor[0]['costo_real'] = '275.00';
$model->labor[] = ['origen' => 'adicional', 'estatus_autorizacion' => 'no_autorizada', 'costo_real' => '12.00',
    'estado' => 2, 'tramos' => 0] + $model->labor[0];
$model->labor[] = ['estado' => 0, 'costo_real' => '900.00'] + $model->labor[0];
$detail = (new Srv_costosService())->calculate([$model->labor[0], $model->labor[2], $model->suppliers[0]],
    [], [$model->consumption[0]]);
$rework = $service->query($user, $query)->data['filas'][0];
checkCost($rework['mano_obra'] === '287.00' && (float)$rework['total'] === $detail['real']['total'],
    'Reproceso de dos ciclos, adicional rechazado incluido y versión eliminada fuera, igual al detalle');
$model->labor = array_slice($model->labor, 0, 2);
$model->labor[0]['costo_real'] = '150.00';
foreach ([SRV_ORDENES, SRV_TARIFAS] as $permission) {
    $limited = ['permissions' => [$permission]] + $user;
    checkCost($service->filters($limited)->code === 403, 'D92: filtros requieren ambos permisos');
    foreach ([$query, ['rubros' => ['materiales']] + $query] as $selection) {
        checkCost($service->query($limited, $selection)->code === 403, 'D92: consulta requiere ambos permisos');
        checkCost($service->excel($limited, $selection)->code === 403, 'D92: Excel requiere ambos permisos');
    }
}
checkCost($service->query($user, ['plantaid' => 57] + $query)->code === 403, 'Planta ajena');
checkCost($service->query(['scope' => ['idorden' => 0]] + $user, $query)->code === 403, 'Alcance inválido');
checkCost($service->query(['scope' => []] + $user, $query)->data['ot'] === 3, 'Alcance total');
$partial = ['rubros' => ['materiales', 'servicios_externos']] + $query;
$model->queries = [];
$result = $service->query($user, $partial);
checkCost($result->code === 200 && $result->data['total'] === '125.00'
    && !str_contains(json_encode($result->data), 'mano_obra'), 'Combinación sin mano de obra');
checkCost(!str_contains(implode(' ', array_column($model->queries, 0)), 'srv_tra_tramos'), 'Sin lectura de tramos');
$catalog = $service->filters($user)->data;
checkCost($catalog['rubros'] === ['materiales', 'mano_obra', 'servicios_externos'], 'D92: tres rubros autorizados');
checkCost($catalog['planta_fija'] === 56 && $catalog['plantas'] === [['id' => 56, 'nombre' => 'Planta 56']],
    'Planta fija con nombre');
$model->orders[3]['usuarioid'] = 1;
$model->orders[] = orderFixture(5, 'finalizada', 58);
$catalog = $service->filters($own)->data;
checkCost($catalog['planta_fija'] === null && array_column($catalog['plantas'], 'id') === [56, 57],
    'Alcance propio con dos plantas, sin plantas ajenas');
checkCost($service->query($own, ['plantaid' => 57] + $query)->data['ot'] === 1
    && $service->query($own, $query)->data['ot'] === 2, 'Planta opcional en alcance propio');
$catalog = $service->filters(['scope' => []] + $user)->data;
checkCost($catalog['planta_fija'] === null && count($catalog['plantas']) === 3, 'Alcance total');
array_pop($model->orders);
$model->orders[3]['usuarioid'] = 4;
$book = new Srv_costoRealExcelService();
$lines = [];
foreach ($book->sheets((static function () use ($result) { yield from $result->data['filas']; })(), $partial['rubros']) as $name => $sheet) {
    $lines[$name] = iterator_to_array($sheet);
}
checkCost(count($lines['Detalle']) === 3 && count($lines['Resumen']) === 4, 'Detalle y dos agrupaciones');
checkCost(!str_contains(json_encode($lines), 'Mano de obra') && !str_contains(json_encode($lines), 'OT-4'), 'Excel sin datos restringidos');
checkCost(end($lines['Resumen'][1]) === '125.00', 'Resumen por tipo');

function readWorkbook(ServiceResponse $response, bool $example = false): array
{
    checkCost($response->code === 200 && is_resource($response->data), 'Descarga XLSX');
    $path = '/tmp/costo-real-ejemplo.xlsx';
    $copy = $example ? fopen($path, 'xb') : tmpfile();
    checkCost($copy && stream_copy_to_stream($response->data, $copy) > 0 && fflush($copy), 'Archivo XLSX');
    fclose($response->data);
    $zip = new ZipArchive();
    checkCost($zip->open(stream_get_meta_data($copy)['uri'], ZipArchive::CHECKCONS) === true, 'ZIP válido');
    $parts = [];
    for ($i = 0; $i < $zip->numFiles; ++$i) {
        $xml = new DOMDocument();
        checkCost($xml->loadXML($zip->getFromIndex($i), LIBXML_NONET), 'XML válido');
        $parts[$zip->getNameIndex($i)] = $xml;
    }
    $zip->close();
    fclose($copy);
    return $parts;
}

$parts = readWorkbook($service->excel($user, $partial));
$names = $parts['xl/workbook.xml']->getElementsByTagName('sheet');
checkCost($names->length === 2 && $names[0]->getAttribute('name') === 'Detalle'
    && $names[1]->getAttribute('name') === 'Resumen', 'Hojas de Excel');
$styles = $parts['xl/styles.xml'];
checkCost($styles->getElementsByTagName('b')->length === 1
    && $styles->getElementsByTagName('numFmt')[0]->getAttribute('formatCode') === '#,##0.00', 'Estilos');
foreach ([1 => 3, 2 => 4] as $number => $expectedRows) {
    $sheet = $parts["xl/worksheets/sheet$number.xml"];
    $rowsXml = $sheet->getElementsByTagName('row');
    checkCost($rowsXml->length === $expectedRows && $sheet->getElementsByTagName('pane')[0]->getAttribute('state') === 'frozen',
        'Filas y encabezado fijo');
    checkCost(!str_contains($sheet->textContent, 'Mano de obra') && !str_contains($sheet->textContent, 'OT-4')
        && $sheet->getElementsByTagName('f')->length === 0, 'Sin mano de obra, otras plantas ni fórmulas');
    checkCost($rowsXml[0]->firstChild->getAttribute('s') === '1'
        && $rowsXml[1]->lastChild->getAttribute('s') === '2'
        && $rowsXml[1]->lastChild->firstChild->localName === 'v', 'Encabezado e importe numérico');
}
$model->orders[0]['vin_modelo'] = '=1+2 & <modelo> "A"';
$parts = readWorkbook($service->excel($user, $query));
foreach ([1, 2] as $number) {
    $sheet = $parts["xl/worksheets/sheet$number.xml"];
    checkCost($sheet->getElementsByTagName('f')->length === 0 && str_contains($sheet->textContent, $model->orders[0]['vin_modelo']),
        'Texto con caracteres XML y prefijo de fórmula');
}
$model->orders[0]['vin_modelo'] = 'Modelo A';
$model->labor[0]['tarifa_hora'] = '50.0000';
$model->labor[0]['horas_reales'] = '2.00';
$model->overtime = [
    ['idorden' => 1, 'idactividad' => 1, 'tarifa_hora' => '50.0000', 'segundos' => 3600, 'factor_extra' => '2.00'],
    ['idorden' => 4, 'idactividad' => 4, 'tarifa_hora' => '100.0000', 'segundos' => 7200, 'factor_extra' => '3.00'],
];
$model->queries = [];
$detail = (new Srv_costosService())->calculate([$model->labor[0]])['real'];
$indicator = $service->query($user, $query)->data['filas'][0];
checkCost((float)$indicator['mano_obra'] === $detail['mano_obra'] && $indicator['mano_obra'] === '150.00'
    && !isset($indicator['importe_horas_extra']), 'HE-11 indicador conserva costo_real y rubros');
$parts = readWorkbook($service->excel($user, $query));
$detailRows = $parts['xl/worksheets/sheet1.xml']->getElementsByTagName('row');
$headers = [];
foreach ($detailRows[0]->getElementsByTagName('c') as $cell) {
    $headers[] = $cell->textContent;
}
$values = [];
foreach ($detailRows[1]->getElementsByTagName('c') as $index => $cell) {
    $values[$headers[$index]] = $cell->textContent;
}
checkCost($values['Horas extra'] === '1' && $values['Importe horas extra'] === '100.00'
    && $values['Mano de obra interna'] === $indicator['mano_obra'] && $values['Total'] === $indicator['total'],
    'HE-11 XML: importe completo, mano de obra y total sin duplicación');
checkCost($detailRows[1]->getElementsByTagName('c')[7]->firstChild->localName === 'v'
    && $detailRows[1]->getElementsByTagName('c')[8]->firstChild->localName === 'v'
    && !str_contains($parts['xl/worksheets/sheet2.xml']->textContent, 'Horas extra'),
    'HE-11 extras numéricos solo en Detalle');
$overtimeSql = array_values(array_filter($model->queries, fn($q) => str_contains($q[0], 'FROM srv_tra_tramos t')));
checkCost(count($overtimeSql) === 1 && $overtimeSql[0][1] === [1, 2]
    && str_contains($overtimeSql[0][0], 'COALESCE(c.es_extra_nuevo, t.es_extra)')
    && str_contains($overtimeSql[0][0], 't.factor_extra IS NOT NULL')
    && str_contains($overtimeSql[0][0], 'GROUP BY a.idorden, a.idactividad, a.tarifa_hora, t.factor_extra'),
    'HE-11 una consulta de extras por lote de OT visibles');
$partialBook = readWorkbook($service->excel($user, $partial));
checkCost(!str_contains($partialBook['xl/worksheets/sheet1.xml']->textContent, 'Horas extra'), 'Sin extras al excluir mano de obra');
$parts = readWorkbook($service->excel($own, $query));
checkCost($parts['xl/worksheets/sheet1.xml']->getElementsByTagName('row')->length === 2
    && !str_contains($parts['xl/worksheets/sheet1.xml']->textContent, 'OT-2')
    && str_contains($parts['xl/worksheets/sheet2.xml']->textContent, '250.00'), 'Excel con alcance propio');
if (in_array('--ejemplo', $argv, true)) {
    readWorkbook($service->excel($user, $query), true);
}
foreach ([['hasta' => '2027-01-01'], ['rubros' => []], ['limite' => 201], ['desde' => '2026-02-30'],
    ['hasta' => '2025-01-01'], ['rubros' => ['otro']], ['modelo' => 'A', 'sin_modelo' => 1]] as $bad) {
    checkCost($service->query($user, $bad + $query)->code === 422, 'Filtro inválido');
}
checkCost($service->query($user, ['hasta' => '2026-12-31', 'limite' => 200] + $query)->code === 200, 'Límites válidos');
checkCost(Srv_tiemposService::activityCost(['tarifa_hora' => '100.0000'], 3618)['costo_real'] === '101.00', 'Redondeo por actividad');
$model->orders = array_map(static fn($id) => orderFixture($id, 'finalizada'), range(1, 201));
$model->queries = [];
checkCost($service->query($user, $query)->data['ot'] === 201 && count($model->queries) === 8, 'Dos lotes, sin N+1');
echo "OK: costo real, $checks comprobaciones; sin BD.\n";
