// Suite autónoma de la OT y las utilidades compartidas, sin navegador ni HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {webcrypto} = require('node:crypto');

class Element {
    constructor(attrs = {}) {
        this.attrs = {...attrs};
        this.store = {};
        this.childrenList = [];
        this.events = {};
        this.fields = new Map();
        this[0] = {reset() {}};
        this.length = 1;
        this.value = '';
    }
    attr(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    autocomplete(method) {
        throw new Error("cannot call methods on autocomplete prior to initialization; attempted to call method '" + method + "'");
    }
    prop(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    val(value) { if (value === undefined) return this.value; this.value = value; return this; }
    text(value) { if (value === undefined) return this.attrs.text; this.attrs.text = value; return this; }
    data(key, value) {
        if (typeof key === 'object') { Object.assign(this.store, key); return this; }
        if (arguments.length === 1) return this.store[key];
        if (value !== undefined) this.store[key] = value;
        return this;
    }
    find(selector) { if (!this.fields.has(selector)) this.fields.set(selector, new Element()); return this.fields.get(selector); }
    append(...children) { this.childrenList.push(...children.flat()); return this; }
    empty() { this.childrenList = []; return this; }
    toggleClass(key, value) { this.attrs[key] = value; return this; }
    addClass(key) { return this.toggleClass(key, true); }
    removeClass(key) { return this.toggleClass(key, false); }
    hasClass(key) { return Boolean(this.attrs[key]); }
    remove() { this.removed = true; return this; }
    removeData(key) { delete this.store[key]; return this; }
    clone() { return new Element(this.attrs).val(this.value); }
    closest() { return new Element(); }
    trigger() { return this; }
    on(event, callback) { this.events[event] = callback; return this; }
    toArray() { return this.childrenList; }
    get() { return this.childrenList; }
    children(selector) {
        if (selector) return this;
        return {length: this.childrenList.length, eq: i => this.childrenList[i], toArray: () => this.childrenList};
    }
    appendTo(target) { target.append(this); return this; }
    map(callback) { return {get: () => this.childrenList.map((child, index) => callback(index, child))}; }
}

const nodes = new Map();
const $ = (selector, attrs) => {
    if (selector instanceof Element) return selector;
    if (typeof selector !== 'string' || selector.startsWith('<')) {
        const element = new Element(attrs);
        // jQuery invoca métodos del objeto al encontrar su nombre entre las propiedades de creación.
        if (attrs && Object.hasOwn(attrs, 'autocomplete')) element.autocomplete(attrs.autocomplete);
        return element;
    }
    if (!nodes.has(selector)) nodes.set(selector, new Element());
    return nodes.get(selector);
};
const notices = [];
const permissions = new Set(['1:r', '2:r', '2:w']);
const env = vm.createContext({$, crypto: webcrypto, URLSearchParams, setTimeout, clearTimeout,
    document: {getElementById() {}, createTextNode: text => text},
    bootstrap: {Modal: {getInstance: () => ({hide() {}}), getOrCreateInstance: () => ({show() {}, hide() {}})}},
    MODS: {SRV_ORDENES: 1, SRV_ALMACEN: 2},
    Sys_Core: {Config: {baseUrl: '/mrp'}, Auth: {hasPermissions: (id, p) => permissions.has(`${id}:${p}`), applyUIPermissions() {}}, UI: {notify: text => notices.push(text)}}
});
// La pantalla registra document.ready; la suite invoca directamente sus métodos.
env.$ = (selector, attrs) => typeof selector === 'function' || selector === env.document ? {ready() {}} : $(selector, attrs);
const root = path.resolve(__dirname, '../../Assets/js/modulos/servicios');
for (const source of ['fechas.js', 'inventario/utils.js', 'proveedores.js', 'visor.js', 'bandeja/index.js', 'ordenes/show.js', 'inventario/index.js', 'inventario/configuracion.js', 'inventario/vales.js', 'catalogos/index.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, source), 'utf8'), env);
}
const screen = vm.runInContext('SrvOrdenShow', env);
const utils = vm.runInContext('SrvInventarioUtils', env);
const vales = vm.runInContext('SrvInventarioVales', env);
const catalogs = vm.runInContext('SrvCatalogos', env);
let checks = 0;
const check = (condition, label) => { assert.ok(condition, label); checks++; };
const order = {idorden: 42, folio: 'OT-2026-000042', materiales_historicos: 0, plantaid: 7, estatus: 'autorizada', acciones_permitidas: ['cerrar']};

(async () => {
    check(utils.money('1234.5') === '$1,234.50' && utils.quantity('1.25', 'L', 3) === '1.250 L', 'Formato de almacén compartido');
    const uuid = utils.uuid();
    check(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(uuid) && uuid !== utils.uuid(), 'UUID v4 distinto por formulario');
    const supplyPath = path.join(root, 'inventario/por_surtir.js');
    const executionTemplate = fs.readFileSync(path.resolve(__dirname, '../../Views/Srv_ordenes/partials/tab_ejecucion.php'), 'utf8');
    check(!executionTemplate.includes('id="ot-almacen-salida"') && !executionTemplate.includes('id="ot-almacen-devolucion"'), 'D85 la OT no tiene botones de vale');
    check(!Object.hasOwn(screen, 'openWarehouse') && fs.existsSync(supplyPath), 'D85 operaciones viven en Almacén');
    vm.runInContext(fs.readFileSync(supplyPath, 'utf8'), env);
    const supplyScreen = vm.runInContext('SrvInventarioSupply', env);
    supplyScreen.data = {...order};
    for (const status of ['registrada', 'inspeccionada', 'por_autorizar', 'autorizada', 'en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'finalizada', 'cancelada']) {
        supplyScreen.data.estatus = status;
        check(supplyScreen.canWarehouse('salida_ot') === ['autorizada', 'en_proceso', 'adicional_por_autorizar'].includes(status), `Salida: ${status}`);
        check(supplyScreen.canWarehouse('devolucion_ot') === ['autorizada', 'en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'cancelada'].includes(status), `Devolución: ${status}`);
    }
    supplyScreen.data = {...order};
    permissions.delete('2:w');
    check(!supplyScreen.canWarehouse('salida_ot') && !supplyScreen.canWarehouse('devolucion_ot'), 'Almacén w controla ambos botones');
    permissions.delete('2:r');
    check(!supplyScreen.canRead(), 'D85 sin Almacén r no ve la bandeja');
    screen.data = {...order};
    let reads = 0;
    screen.readConsumption = async () => { reads++; return {items: [{descripcion: 'Pintura', unidad: 'L', decimales_unidad: 3, cantidad_estimada: 2, cantidad_real: 1, desviacion_cantidad: -1, importe_estimado: 70, importe_real: 35, desviacion_importe: -35}]}; };
    await screen.renderWarehouse();
    check(reads === 1 && !$('#ot-almacen').hasClass('d-none') && $('#ot-materiales-manuales').hasClass('d-none'), 'OT r consulta consumo aun sin permiso de almacén');
    const consumptionRows = $('#ot-almacen-consumo');
    const consumptionTotals = $('#ot-almacen-totales');
    check($('#ot-almacen-nota').childrenList[0].text() === 'Las salidas y devoluciones se registran en Almacén' && $('#ot-almacen-nota').childrenList.length === 1, 'D85 nota sin enlace para usuario sin Almacén');
    permissions.add('2:r');
    await screen.renderWarehouse();
    const supplyLink = $('#ot-almacen-nota').childrenList.find(child => child.attrs.href);
    check(supplyLink?.attrs.href.includes('folio=OT-2026-000042') && supplyLink.attrs.href.includes('#inv-por_surtir'), 'D85 enlace filtrado por folio con Almacén r');
    permissions.delete('2:r');
    check(consumptionRows.childrenList[0].childrenList[1].attrs.text === '2 L', 'Usa la precisión de la unidad sin ceros sobrantes');
    check(consumptionRows.childrenList[0].childrenList[3].attrs.class.includes('srv-consumo-ahorro')
        && consumptionRows.childrenList[0].childrenList[6].attrs.class.includes('srv-consumo-ahorro'), 'Ahorro de cantidad e importe en verde');
    screen.data = {...order, materiales_historicos: 1};
    await screen.renderWarehouse();
    check(reads === 2 && $('#ot-almacen').hasClass('d-none') && !$('#ot-materiales-manuales').hasClass('d-none'), 'Histórica conserva ejecución manual y omite API de almacén');
    supplyScreen.data = {...order, materiales_historicos: 1};
    permissions.add('2:r');
    permissions.add('2:w');
    check(!supplyScreen.canWarehouse('salida_ot') && !supplyScreen.canWarehouse('devolucion_ot'), 'Histórica sin vales');
    permissions.delete('2:r');
    permissions.delete('2:w');
    screen.data = {...order};
    const noReal = {descripcion: '<b>Sin consumo</b>', unidad: 'L', decimales_unidad: 3, cantidad_estimada: '1.500', cantidad_real: 0,
        desviacion_cantidad: -1.5, importe_estimado: 187.5, importe_real: 0, desviacion_importe: -187.5};
    screen.readConsumption = async () => ({items: [noReal]});
    await screen.renderWarehouse();
    const pendingCells = consumptionRows.childrenList[0].childrenList;
    check(pendingCells[0].text() === noReal.descripcion && pendingCells[1].text() === '1.5 L' && pendingCells[4].text() === '$187.50', 'Insumo por texto y formatos del detalle de vale');
    check([2, 3, 5, 6].every(index => pendingCells[index].text() === '—' && pendingCells[index].attrs.class === 'text-end'), 'Sin consumo neto, real y desviaciones llevan raya neutra');
    check(consumptionTotals.childrenList[0].childrenList.map(cell => cell.text()).join('|') === 'Total|$187.50|—|—', 'Total sin consumo neto');
    const over = {...noReal, descripcion: 'Exceso', cantidad_estimada: 1, cantidad_real: 1.5, desviacion_cantidad: 0.5, importe_estimado: 30, importe_real: 40, desviacion_importe: 10};
    const equal = {...noReal, descripcion: 'Igual', unidad: 'KG', cantidad_estimada: 2, cantidad_real: 2, desviacion_cantidad: 0, importe_estimado: 10, importe_real: 10, desviacion_importe: 0};
    const free = {...equal, descripcion: 'Sin costo', importe_estimado: 0, importe_real: 0};
    screen.readConsumption = async () => ({items: [noReal, over, equal, free]});
    await screen.renderWarehouse();
    const [, overRow, equalRow, freeRow] = consumptionRows.childrenList;
    check(overRow.childrenList[3].attrs.class.includes('srv-consumo-exceso') && overRow.childrenList[6].attrs.class.includes('srv-consumo-exceso'), 'Sobreconsumo de cantidad e importe en rojo');
    check(overRow.childrenList[3].text() === '+0.5 L' && overRow.childrenList[6].text() === '+$10.00', 'D85 desviación positiva con signo');
    check(equalRow.childrenList[3].text() === '0 KG' && equalRow.childrenList[6].text() === '$0.00'
        && [3, 6].every(index => equalRow.childrenList[index].attrs.class === 'text-end'), 'Desviaciones iguales a cero, neutras');
    check(freeRow.childrenList[2].text() === '2 KG' && freeRow.childrenList[5].text() === '$0.00', 'Consumo real sin costo permanece visible');
    check(consumptionTotals.childrenList[0].childrenList.map(cell => cell.text()).join('|') === 'Total|$227.50|$50.00|-$177.50', 'Fila total conserva la desviación global del API');
    screen.readConsumption = async () => ({items: []});
    await screen.renderWarehouse();
    check(consumptionTotals.hasClass('d-none') && !consumptionTotals.childrenList.length, 'Sin materiales se limpia y oculta el total anterior');
    const executionView = fs.readFileSync(path.resolve(__dirname, '../../Views/Srv_ordenes/partials/tab_ejecucion.php'), 'utf8');
    const warehouseTable = executionView.split('srv-consumo-tabla')[1];
    check((warehouseTable.match(/<th scope="col" class="text-end">/g) || []).length === 6
        && (warehouseTable.match(/<col span="3"/g) || []).length === 2
        && warehouseTable.includes('scope="colgroup" colspan="3" class="text-center">Cantidad')
        && warehouseTable.includes('scope="colgroup" colspan="3" class="text-center">Importe'), 'Encabezados numéricos alineados y agrupados en dos niveles');
    check(!executionView.includes('<legend>Actividades</legend>'), 'Un solo título de ejecución');
    check(executionView.includes('Asignación de técnicos</h6>') && !executionView.includes('accion-iniciar') && !Object.hasOwn(screen.actions, 'iniciar'), 'D84 retira el inicio del coordinador y conserva la asignación');
    const executionActivity = {idactividad: 5, origen: 'original', tipo_ejecutor: 'tecnico', descripcion: 'Pintar', tarifa_hora: '156.2500', horas_estimadas: 5};
    const executionList = $('#ejecucion-actividades').empty();
    screen.renderExecution(executionActivity, 1);
    const technicalRead = executionList.childrenList[0].childrenList.find(child => child.attrs.class?.includes('srv-ejecucion-lectura'));
    check(technicalRead.childrenList.map(cell => cell.text() ?? cell.childrenList[0]?.text()).join('|') ===
        'Tarifa por hora|$156.25 / h|Horas hombre|0 h de 5 h estimadas|Tiempo de la actividad|Sin tramos registrados|Inicio y fin|—|Costo real de mano de obra|—|Observaciones|—', 'Actividad técnica alinea etiquetas y valores en una cuadrícula de lectura');
    screen.renderExecution({...executionActivity, tipo_ejecutor: 'proveedor', idproveedor_mrp: '7', proveedor_razon_social: 'Proveedor'}, 2);
    const externalRead = executionList.childrenList[1].childrenList.find(child => child.attrs.class?.includes('srv-ejecucion-lectura'));
    check(externalRead.childrenList.map(cell => cell.text() ?? cell.childrenList[0]?.text()).join('|') ===
        'Inicio|—|Fin|—|Observaciones|—|Importe real de factura|—', 'Actividad externa usa la misma cuadrícula de lectura');
    // D87: el coordinador puede capturar desde autorizada y el modal conserva fechas locales.
    screen.data = {...order, estatus: 'autorizada'};
    permissions.add('1:w');
    const manualRow = new Element();
    screen.manualCaptureButton(manualRow, {...executionActivity, fecha_inicio: '2026-12-23 09:00:00'}, true);
    check(manualRow.childrenList[0].text() === 'Capturar tiempos', 'D87 botón antes del primer inicio');
    let manualModalOpened = null;
    const originalModal = screen.modal;
    screen.modal = id => { manualModalOpened = id; };
    manualRow.childrenList[0].events.click();
    check(manualModalOpened === 'modal-captura-tiempos' && $('#form-captura-tiempos').data('idactividad') === 5
        && $('#form-captura-tiempos').find('[name=fecha_inicio]').val() === '2026-12-23T09:00:00', 'D87 modal y hora local');
    check($('#captura-motivo').prop('required') === true && $('#captura-motivo-label').text() === 'Motivo *', 'D87 motivo obligatorio técnico');
    const externalManualRow = new Element();
    screen.manualCaptureButton(externalManualRow, {...executionActivity, tipo_ejecutor: 'proveedor'}, true);
    externalManualRow.childrenList[0].events.click();
    check($('#captura-motivo').prop('required') === false && $('#captura-motivo-label').text() === 'Motivo (opcional)', 'D87 motivo opcional proveedor');
    manualRow.childrenList[0].events.click();
    check($('#captura-motivo').prop('required') === true, 'D87 vuelve a exigir motivo al técnico');
    const finishedRow = new Element();
    screen.manualCaptureButton(finishedRow, {...executionActivity, fecha_fin: '2026-12-23 10:00:00'}, true);
    check(!finishedRow.childrenList.length, 'D87 terminada sin captura');
    const openRow = new Element();
    screen.manualCaptureButton(openRow, {...executionActivity, tramos: [{fin: null}]}, true);
    check(!openRow.childrenList.length, 'D87 tramo abierto sin captura');
    permissions.delete('1:w');
    const forbiddenRow = new Element();
    screen.manualCaptureButton(forbiddenRow, executionActivity, true);
    check(!forbiddenRow.childrenList.length, 'D87 permiso de escritura');
    screen.modal = originalModal;
    // Presentación de Ejecución: campos únicos, tabla y jerarquía de acciones.
    const descendants = node => [node, ...node.childrenList.filter(child => child instanceof Element).flatMap(descendants)];
    const labels = node => descendants(node).map(child => child.text()).filter(value => value != null);
    const renderCard = activity => {
        executionList.empty();
        screen.renderExecution(activity, 1);
        return executionList.childrenList[0];
    };
    const optionalRow = screen.optionalRow;
    screen.optionalRow = () => {}; // Solo comprobamos la presentación; la lógica de captura permanece igual.
    permissions.add('1:w');
    screen.data = {...order, estatus: 'en_proceso', evidencias: []};
    const started = {...executionActivity, fecha_inicio: '2026-12-23 09:00:00', observaciones: '<Nota de taller>', costo_real: 0};
    const openSegment = {ciclo: 1, tipo: 'trabajo', tecnico: 'Técnico', inicio: started.fecha_inicio, fin: null, revision: 'no_requiere'};
    let card = renderCard({...started, tramos: [openSegment]});
    check(labels(card).filter(text => text === 'Observaciones').length === 1
        && descendants(card).filter(node => node.attrs.name === 'observaciones').length === 1
        && descendants(card).find(node => node.attrs.name === 'observaciones').val() === '<Nota de taller>', 'Observaciones editables se muestran una sola vez');
    const runningRead = card.childrenList.find(node => node.attrs.class?.includes('srv-ejecucion-lectura'));
    const pairs = Object.fromEntries(runningRead.childrenList.filter((_, i) => i % 2 === 0).map((node, i) =>
        [node.text(), runningRead.childrenList[2 * i + 1].text() ?? runningRead.childrenList[2 * i + 1].childrenList[0]?.text()]));
    check(pairs['Costo real de mano de obra'] === 'En curso' && pairs['Tiempo de la actividad'] === 'En curso', 'Tramo abierto muestra tiempo y costo en curso');
    const tableColumns = node => descendants(node).find(child => child.attrs.class?.includes('srv-tramos-tabla')).childrenList[0].childrenList[0].childrenList.map(cell => cell.text());
    check(tableColumns(card).join('|') === 'Ciclo|Tipo|Técnico|Inicio|Fin|Horas', 'Oculta columnas de revisión y observaciones vacías');
    permissions.delete('1:w');
    card = renderCard({...started, costo_real: null, tramos: [{...openSegment, revision: 'por_revisar', observaciones: '<Nota del tramo>'}]});
    const readOnly = card.childrenList.find(node => node.attrs.class?.includes('srv-ejecucion-lectura'));
    check(labels(readOnly).filter(text => text === 'Observaciones').length === 1 && labels(readOnly).includes('<Nota de taller>') && !descendants(card).some(node => node.attrs.name === 'observaciones'), 'Observaciones de lectura únicas y texto literal');
    check(tableColumns(card).slice(-2).join('|') === 'Revisión|Observaciones' && labels(card).includes('<Nota del tramo>'), 'Conserva columnas con contenido');
    card = renderCard({...started, costo_real: null, tramos: [{...openSegment, revision: 'revisado'}]});
    check(tableColumns(card).at(-1) === 'Revisión' && !tableColumns(card).includes('Observaciones'), 'Revisión visible aunque no haya notas');
    card = renderCard({...started, costo_real: null, tramos: [{...openSegment, observaciones: 'Nota'}]});
    check(tableColumns(card).at(-1) === 'Observaciones' && !tableColumns(card).includes('Revisión'), 'Notas visibles aunque no haya revisión');
    permissions.add('1:w');

    const supplier = {...executionActivity, tipo_ejecutor: 'proveedor', idproveedor_mrp: '7', proveedor_razon_social: 'Proveedor'};
    const footer = node => node.childrenList.find(child => child.attrs.class?.includes('srv-ejecucion-acciones'));
    const buttons = node => (footer(node)?.childrenList || []).filter(child => child.attrs.type === 'button');
    const primary = node => node.attrs.class?.includes('srv-btn-primario');
    screen.data = {...order, estatus: 'autorizada', actividades: [supplier], evidencias: []};
    card = renderCard(supplier);
    check(buttons(card).map(node => node.text()).join('|') === 'Iniciar actividad|Capturar tiempos'
        && primary(buttons(card)[0]) && !primary(buttons(card)[1]) && !labels(card).includes('Falta factura'), 'Proveedor sin iniciar: inicio primario y captura secundaria');
    screen.data = {...screen.data, estatus: 'en_proceso'};
    const supplierStarted = {...supplier, fecha_inicio: started.fecha_inicio};
    screen.data.actividades = [supplierStarted];
    card = renderCard(supplierStarted);
    check(buttons(card).map(node => node.text()).join('|') === 'Capturar tiempos' && primary(buttons(card)[0])
        && !labels(card).includes('Falta factura'), 'Proveedor iniciado: captura primaria, sin aviso de factura');
    const supplierFinished = {...supplierStarted, fecha_fin: '2026-12-23 10:00:00'};
    screen.data.actividades = [supplierFinished];
    card = renderCard(supplierFinished);
    check(buttons(card).map(node => node.text()).join('|') === 'Cargar factura' && primary(buttons(card)[0])
        && labels(card.childrenList[0]).includes('Falta factura') && !labels(footer(card)).includes('Falta factura'), 'Proveedor terminado: factura primaria y chip en encabezado');
    screen.data.evidencias = [{idevidencia: 20, idactividad: 5, tipo_documento: 'factura', mime: 'application/pdf', nombre_original: 'Factura.pdf'}];
    card = renderCard(supplierFinished);
    check(buttons(card).length === 1 && !primary(buttons(card)[0]) && labels(card.childrenList[0]).includes('Factura cargada')
        && !labels(card).includes('Falta factura'), 'Proveedor con factura conserva acceso secundario');
    permissions.delete('1:w');
    card = renderCard(supplierFinished);
    check(!buttons(card).length, 'Proveedor sin permiso no tiene acciones de escritura');
    screen.optionalRow = optionalRow;
    const editableFields = $('#ejecucion-actividades > .ejecucion-actividad :input[name]:enabled, #ejecucion-materiales > .ejecucion-material :input[name]:enabled');
    const invoiceFields = $('#ejecucion-actividades > .ejecucion-proveedor [name=costo_real]:enabled');
    editableFields.length = 0;
    invoiceFields.length = 0;
    screen.updateExecutionSave(false);
    check($('#guardar-ejecucion').hasClass('d-none'), 'Sin campos editables se oculta guardar');
    editableFields.length = 2;
    screen.updateExecutionSave(false);
    check(!$('#guardar-ejecucion').hasClass('d-none') && $('#guardar-ejecucion').text() === 'Guardar observaciones', 'Campos editables muestran guardar observaciones');
    editableFields.length = invoiceFields.length = 1;
    screen.updateExecutionSave(true);
    check($('#guardar-ejecucion').text() === 'Guardar importes de factura', 'Conserva etiqueta de guardar factura');
    screen.updateExecutionSave(false);
    check($('#guardar-ejecucion').text() === 'Guardar importes de factura', 'Solo importe editable conserva etiqueta de factura en ejecución');
    screen.data = {...order, materiales_historicos: 1};
    const row = new Element().data('idmaterial', 9);
    const container = new Element().append(row);
    screen.values = () => ({descripcion: 'Material anterior', unidad: 'L', cantidad_estimada: 2, costo_unitario_estimado: 5});
    check(JSON.stringify(screen.materials(container)[0]) === JSON.stringify({descripcion: 'Material anterior', unidad: 'L', cantidad_estimada: 2, costo_unitario_estimado: 5, idmaterial: 9}), 'Payload de estimado histórico intacto');
    screen.data = {...order};
    screen.values = () => ({idinsumo: '12', unidad: 'L', cantidad_estimada: 2, costo_unitario_estimado: null});
    let material = screen.materials(container)[0];
    check(material.idinsumo === 12 && !('costo_unitario_estimado' in material), 'Costo vacío omitido, backend propone promedio');
    screen.values = () => ({idinsumo: '12', unidad: 'L', cantidad_estimada: 2, costo_unitario_estimado: 0});
    material = screen.materials(container)[0];
    check(!('costo_unitario_estimado' in material), 'Costo explícito no viaja al guardar materiales de catálogo');
    screen.modal = () => {};
    $('#ot-aviso-documentos').toggleClass('d-none', true);
    const button = new Element({'data-ot-action': 'cerrar'});
    const body = $('#modal-comentario form').find('.modal-body');
    screen.readConsumption = async () => ({items: [{cantidad_real: 0}]});
    await screen.openAction(button);
    check(body.childrenList.length === 1 && body.childrenList[0].childrenList[0].attrs.name === 'confirmar_consumo_cero', 'Cierre sin consumo exige confirmación');
    body.empty();
    screen.readConsumption = async () => ({items: [{cantidad_real: 1}]});
    await screen.openAction(button);
    check(body.childrenList.length === 0, 'Cierre con consumo sin casilla');
    screen.data = {...order, materiales_historicos: 1};
    screen.readConsumption = async () => { throw Error('Histórica consultó consumo'); };
    await screen.openAction(button);
    check(body.childrenList.length === 0, 'Cierre histórico sin confirmación adicional');
    screen.bind();
    const submitted = [];
    screen.save = (endpoint, payload) => submitted.push({endpoint, payload});
    const form = $('#modal-comentario form').data({action: 'cerrar', endpoint: 'close'});
    const confirm = form.find('[name=confirmar_consumo_cero]');
    const submitClose = () => $('.form-comentario').events.submit({preventDefault() {}, currentTarget: form});
    submitClose();
    check(!('confirmar_consumo_cero' in submitted[0].payload), 'Payload histórico de cierre intacto');
    screen.data = {...order};
    confirm.prop('checked', false);
    submitClose();
    check(submitted.length === 1, 'No se envía cierre sin marcar confirmación requerida');
    confirm.prop('checked', true);
    submitClose();
    check(submitted[1].payload.confirmar_consumo_cero === true, 'Cierre sin consumo envía confirmación booleana');
    confirm.length = 0;
    submitClose();
    check(!('confirmar_consumo_cero' in submitted[2].payload), 'Cierre con consumo omite confirmación');
    permissions.add('2:r');
    permissions.add('2:w');
    supplyScreen.data = {...order};
    supplyScreen.items = [{idinsumo: 12, idunidad: 2, estado: 2, cantidad_estimada: '2', cantidad_pendiente: '2', cantidad_maxima: '2.2'}];
    supplyScreen.id = 42;
    supplyScreen.cancelReceiverSearch = () => {};
    supplyScreen.addWarehouseLine = () => {};
    const options = [];
    utils.options = ($select, rows, key, label, placeholder, selected) => { options.push({rows, key}); $select.val(String(selected || '')); };
    utils.request = async endpoint => ({'/warehouses': [{idalmacen: 1, plantaid: 7, estado: 2}, {idalmacen: 2, plantaid: 8, estado: 2}, {idalmacen: 3, plantaid: 7, estado: 1}], '/units': [], '/stock?idalmacen=1': [{idinsumo: 12, cantidad: '10'}]}[endpoint]);
    await supplyScreen.openWarehouse('salida_ot');
    check(options.findLast(item => item.key === 'idalmacen').rows.map(row => row.idalmacen).join() === '1', 'Salida filtra almacenes activos de la misma planta');
    const draftUuid = supplyScreen.warehouseDraft.uuid;
    $('#ot-almacen-id').val('1');
    $('#ot-almacen-tecnico').val('8');
    const line = new Element().data({supply: {idinsumo: 12, cantidad_pendiente: '2', cantidad_maxima: '2.2'}, units: [{idunidad: 2, factor: '1'}], unitInput: new Element().val('2'), quantityInput: new Element().val('1.25')});
    $('#ot-almacen-lineas > tr').empty().append(line);
    const sent = [];
    utils.request = async (endpoint, options) => { sent.push({endpoint, payload: options.payload}); return null; };
    await supplyScreen.submitWarehouse();
    await supplyScreen.submitWarehouse();
    check(sent.length === 2 && sent.every(item => item.endpoint === '/movements' && item.payload.operacion_uuid === draftUuid), 'Reintento conserva UUID de la salida');
    check(sent[0].payload.idorden === 42 && sent[0].payload.idtecnico === '8' && sent[0].payload.lineas[0].cantidad_capturada === '1.25', 'Payload de salida con receptor y cantidad original');
    utils.request = async endpoint => ({'/warehouses': [{idalmacen: 1, plantaid: 7, estado: 2}, {idalmacen: 4, plantaid: 7, estado: 2}],
        '/stock?idalmacen=1': [], '/orders/42/outputs': [{idalmacen: 1, idlinea: 77, cantidad_pendiente: '1.0000'}, {idalmacen: 4, idlinea: 78, cantidad_pendiente: '0.0000'}]}[endpoint]);
    await supplyScreen.openWarehouse('devolucion_ot');
    check(supplyScreen.warehouseDraft.uuid !== draftUuid && supplyScreen.warehouseDraft.outputs.length === 1
        && options.findLast(item => item.key === 'idalmacen').rows.map(row => row.idalmacen).join() === '1', 'Devolución ofrece únicamente salidas y almacenes con pendiente');
    utils.request = async (endpoint, options) => { sent.push({endpoint, payload: options.payload}); return null; };
    line.data('supply', {idinsumo: 12, idlinea: 77, cantidad_pendiente: '1.0000'});
    await supplyScreen.submitWarehouse();
    check(sent.length === 2 && notices.length === 1, 'Devolución bloquea cantidad mayor al pendiente');
    line.data('quantityInput').val('1');
    await supplyScreen.submitWarehouse();
    check(sent[2].payload.lineas[0].idlinea_origen === 77 && !('idtecnico' in sent[2].payload), 'Devolución vinculada a la línea original');
    check(supplyScreen.canRead(), 'D85 Almacén r permite listar');
    const requestsD85 = [];
    $('#inv-supply-mode').val('adicional');
    $('#inv-supply-folio').val(order.folio);
    utils.request = async endpoint => { requestsD85.push(endpoint); return {items: [order], next_cursor: null}; };
    await supplyScreen.loadList();
    check(requestsD85[0].includes('modo=adicional') && requestsD85[0].includes('folio=OT-2026-000042'), 'D85 filtros de bandeja via endpoint');
    check($('#inv-supply-orders').childrenList.length === 1, 'D85 renderiza OT en bandeja');
    permissions.delete('2:r');
    const countD85 = requestsD85.length;
    await supplyScreen.loadList();
    check(requestsD85.length === countD85, 'D85 sin r no consulta bandeja');
    permissions.add('2:r');
    permissions.delete('2:w');
    utils.request = async () => ({order: {...order, estatus: 'cancelada'}, items: [{idinsumo: 12, descripcion: 'Pintura', unidad: 'L',
        cantidad_estimada: '2', cantidad_entregada: '2', cantidad_devuelta: '0', cantidad_real: '2', cantidad_pendiente: '0',
        cantidad_maxima: '0.2', variacion_pct: '10', estado: 2}]});
    await supplyScreen.selectOrder(42);
    check($('#inv-supply-detail-rows').childrenList.length === 1 && $('#inv-supply-issue').hasClass('d-none') && $('#inv-supply-return').hasClass('d-none'), 'D85 lector de Almacén ve detalle sin acciones');
    permissions.add('2:w');
    await supplyScreen.selectOrder(42);
    check($('#inv-supply-issue').hasClass('d-none') && !$('#inv-supply-return').hasClass('d-none'), 'D85 cancelada permite devolver y no surtir');
    supplyScreen.data = {...order};
    supplyScreen.warehouseDraft = {type: 'salida_ot', uuid: 'fixture', loading: false, submitting: false};
    $('#ot-almacen-id').val('1');
    $('#ot-almacen-tecnico').val('8');
    line.data('supply', {idinsumo: 12, cantidad_pendiente: '1', cantidad_maxima: '1.1'});
    line.data('quantityInput').val('1.05');
    $('#ot-almacen-comentario').val('');
    const beforeD85 = notices.length;
    utils.request = async (endpoint, options) => { sent.push({endpoint, payload: options.payload}); return null; };
    await supplyScreen.submitWarehouse();
    check(notices.length === beforeD85 + 1, 'D85 exceso sin comentario se bloquea en interfaz');
    $('#ot-almacen-comentario').val('Consumo adicional');
    await supplyScreen.submitWarehouse();
    check(sent.at(-1).payload.motivo_texto === 'Consumo adicional', 'D85 envía comentario de exceso en el vale');
    line.data('quantityInput').val('1.2');
    const sentBeforeLimit = sent.length;
    await supplyScreen.submitWarehouse();
    check(sent.length === sentBeforeLimit, 'D85 interfaz bloquea exceso sobre tolerancia');
    const searches = [];
    screen.id = 42;
    utils.request = async (endpoint, options) => {
        searches.push({endpoint, options});
        return [{idinsumo: 12, descripcion: 'Pintura', clave: 'P01', unidad: 'L'}];
    };
    assert.throws(() => $('<input>').autocomplete('off'), /autocomplete prior to initialization/);
    assert.throws(() => $('<input>', {autocomplete: 'off'}), /autocomplete prior to initialization/);
    const fields = screen.supplyFields({});
    const [search, selectedId, results] = fields.picker.childrenList;
    check(search.attr('autocomplete') === 'off', 'El buscador desactiva el autocompletado del navegador por atributo');
    screen.data = {...order};
    const materials = $('<tbody>');
    screen.materialRow(materials, {});
    const materialSearch = materials.childrenList[0].childrenList[0].childrenList[0].childrenList[0];
    check(materialSearch.attr('autocomplete') === 'off', 'Agregar material conserva autocomplete off sin invocar jQuery UI');
    search.val('p').events.input();
    search.val('pi').events.input();
    await new Promise(resolve => setTimeout(resolve, 350));
    check(searches.length === 1 && searches[0].endpoint === '/api/v1/service-orders/supplies?q=pi&idorden=42' && searches[0].options.external, 'Estimado consulta catálogo OT con mínimo de dos caracteres');
    results.childrenList[0].events.click();
    check(selectedId.val() === 12 && fields.unit.val() === 'L' && fields.unit.attrs.readonly === true, 'Autocomplete selecciona insumo y fija unidad base de solo lectura');
    const pendingSearches = [];
    utils.request = (endpoint) => new Promise(resolve => pendingSearches.push({endpoint, resolve}));
    search.val('pin').events.input();
    await new Promise(resolve => setTimeout(resolve, 320));
    search.val('otr').events.input();
    await new Promise(resolve => setTimeout(resolve, 320));
    pendingSearches[1].resolve([{idinsumo: 99, descripcion: 'Otro', unidad: 'PZ', costo_en_planta: false, costo_unitario_estimado: '0.0000'}]);
    await new Promise(resolve => setImmediate(resolve));
    pendingSearches[0].resolve([{idinsumo: 12, descripcion: 'Viejo', unidad: 'L'}]);
    await new Promise(resolve => setImmediate(resolve));
    check(results.childrenList.length === 1 && results.childrenList[0].text() === 'Otro' && !selectedId.val(), 'Autocomplete descarta respuestas anteriores y limpia selección al escribir');
    results.childrenList[0].events.click();
    check(fields.picker.data('insumo').costo_en_planta === false && selectedId.val() === 99, 'Insumo sin existencias queda seleccionado sin precio manual');


    const providerId = '18446744073709551615';
    const external = {idactividad: 9, origen: 'original', tipo_ejecutor: 'proveedor', idproveedor_mrp: providerId,
        proveedor_razon_social: 'Identidad fiscal', proveedor_rfc: 'XEXX010101000', proveedor_elegible: true};
    const pending = {...external, idproveedor_mrp: null, proveedor_elegible: false};
    const activityFields = new Element();
    activityFields.find('[name=tipo_ejecutor]').val('proveedor');
    activityFields.find('[name=idproveedor_mrp]').val(providerId);
    check(screen.activityValues(activityFields).idproveedor_mrp === providerId, 'OT conserva ID MRP como texto unsigned completo');
    activityFields.find('[name=idproveedor_mrp]').val('');
    check(screen.activityValues(activityFields).idproveedor_mrp === null && screen.validExecutor(pending), 'Alcance permite proveedor pendiente');
    check(!screen.validExecutor(pending, true) && screen.validExecutor(external, true), 'Adicional requiere proveedor seleccionado');
    activityFields.find('[name=tipo_ejecutor]').val('tecnico');
    activityFields.find('[name=idproveedor_mrp]').val(providerId);
    check(screen.activityValues(activityFields).idproveedor_mrp === null, 'Técnico envía proveedor nulo al guardar alcance');
    check(screen.executor(pending) === 'Proveedor pendiente' && screen.executor(external) === 'Identidad fiscal · XEXX010101000', 'Identidad de proveedor viene del detalle OT');
    check(screen.providerWarning({...external, proveedor_elegible: false}) === 'El proveedor ya no es elegible; elige otro'
        && screen.providerWarning(pending) === '' && screen.providerWarning({...external, proveedor_elegible: null}) === '', 'Aviso únicamente para proveedor seleccionado inelegible');
    env.Sys_Core.Format = {toCurrency: value => new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN'}).format(value)};
    screen.technicians = [{tecnicoid: 7, nombre: 'Técnico', tarifa_vigente: true, tarifa_hora: '187.5000'},
        {tecnicoid: 8, nombre: 'Pendiente salario', tarifa_vigente: false, tarifa_hora: null}];
    screen.ratesVisible = true;
    activityFields.find('[name=horas_estimadas]').val('5');
    activityFields.find('[name=tecnicoid]').val('7');
    check(screen.activityEstimate(activityFields) === 937.5 && !('costo_estimado' in screen.activityValues(activityFields))
        && screen.activityValues(activityFields).tecnicoid === 7, 'Mano de obra live desde tarifa, payload sin costo');
    activityFields.find('[name=tecnicoid]').val('');
    screen.activityEstimate(activityFields);
    check(activityFields.find('.srv-estimado-actividad').text() === 'Asigna un técnico para calcular', 'Técnico pendiente muestra ayuda');
    activityFields.find('[name=tecnicoid]').val('8');
    screen.activityEstimate(activityFields);
    check(activityFields.find('.srv-estimado-actividad').text() === 'Sin tarifa vigente', 'Técnico sin tarifa muestra aviso');
    activityFields.find('[name=tipo_ejecutor]').val('proveedor');
    activityFields.find('[name=idproveedor_mrp]').val(providerId);
    activityFields.data('estimateActivity', {...external, costo_estimado: 250});
    screen.data = {...order, evidencias: [{idactividad: 9, tipo_documento: 'cotizacion'}]};
    check(screen.activityEstimate(activityFields) === 250 && activityFields.find('.srv-estimado-actividad').text().includes('250.00')
        && !('costo_estimado' in screen.activityValues(activityFields)), 'Proveedor presenta importe de cotización guardado sin enviarlo');
    permissions.add('1:w');
    screen.data = {...order, estatus: 'inspeccionada', evidencias: []};
    const pendingDocument = screen.documentBlock(pending, 'cotizacion');
    check(pendingDocument.childrenList.some(node => node.attrs.disabled === true && node.attrs.text === 'Cargar cotización')
        && pendingDocument.childrenList.some(node => node.attrs.text === 'Elige el proveedor primero'), 'Cotización pendiente deshabilitada con ayuda');
    check(!screen.canUploadDocument(pending, 'cotizacion') && !screen.canUploadDocument(pending, 'factura')
        && screen.canUploadDocument(external, 'cotizacion'), 'Carga documental exige proveedor almacenado en la OT');
    screen.data = {...order, estatus: 'autorizada', evidencias: []};
    check(screen.executor({...external, proveedor_elegible: null}) === 'Identidad fiscal · XEXX010101000'
        && !screen.canUploadDocument(external, 'cotizacion'), 'Actividad autorizada presenta identidad congelada y no permite nueva cotización');
    screen.data = {...order, estatus: 'en_proceso', acciones_permitidas: ['solicitar_adicional']};
    const viewer = vm.runInContext('SrvVisor', env);
    const openViewer = viewer.open;
    const opened = [];
    viewer.open = (file, group, urlFor) => opened.push({file, group, url: urlFor(file)});
    const image = {idevidencia: 11, mime: 'image/jpeg', nombre_original: 'Uno.jpg', etapa: 'cierre'};
    const other = {idevidencia: 12, mime: 'image/png', nombre_original: 'Dos.png', etapa: 'cierre'};
    const pdf = {idevidencia: 13, mime: 'application/pdf', nombre_original: 'PDI.pdf', etapa: 'cierre'};
    const quote = {idevidencia: 14, mime: 'image/webp', nombre_original: 'Cotización.webp', etapa: 'avance', idactividad: 7, tipo_documento: 'cotizacion'};
    const thumbnails = screen.thumbnails([image, other, pdf], 'General');
    thumbnails.childrenList[0].events.click({preventDefault() {}});
    check(opened[0].group.length === 3 && opened[0].url === '/mrp/api/v1/service-orders/evidences/11/file'
        && thumbnails.childrenList[2].attr('target') === '_blank', 'Miniaturas abren su grupo y los PDF mantienen pestaña');
    const previousData = screen.data;
    screen.data = {...screen.data, evidencias: [image, other, pdf, quote]};
    screen.renderEvidences();
    $('#ot-evidencias').childrenList[0].childrenList[0].events.click({preventDefault() {}});
    check(opened[1].group.length === 3 && !opened[1].group.includes(quote), 'Cierre agrupa evidencias de la misma etapa');
    const documents = screen.documentBlock({idactividad: 7}, 'cotizacion', false);
    documents.childrenList[1].events.click({preventDefault() {}});
    check(opened[2].file === quote && opened[2].group.length === 1, 'Cotización abre las imágenes de su actividad y tipo');
    screen.data = previousData;
    const bandeja = vm.runInContext('SrvBandeja', env);
    const rework = {actividad: 'Pintar', folio: 'OT-1', estado: 'sin_iniciar', reproceso: true, horas_estimadas: 2, horas_hombre: 0, horas_actividad: 0, acciones: [],
        rechazo_calidad: {intento: 2, puntos: [{etiqueta: '<Color>', comentario: 'Mancha'}], observaciones: 'Corregir', usuario: 'Calidad', created_at: '2026-12-23 03:29:25', evidencias: [image]}};
    const flatten = node => [node, ...(node.childrenList || []).filter(child => child instanceof Element).flatMap(flatten)];
    const cardNodes = flatten(bandeja.card(rework));
    const cardText = cardNodes.map(node => node.text()).filter(Boolean).join(' ');
    check(cardText.includes('Reproceso · intento 2') && cardText.includes('Qué corregir') && cardText.includes('<Color>') && cardText.includes('Mancha') && cardText.includes('Corregir') && cardText.includes('22/12/2026 21:29') && !cardText.includes('Con pausas y esperas'), 'Reproceso muestra instrucciones, fecha local y omite tiempo cero');
    const photo = cardNodes.find(node => node.attrs.href?.endsWith('/11/file'));
    photo.events.click({preventDefault() {}});
    check(opened.at(-1).url === '/mrp/api/v1/service-orders/evidences/11/file', 'Reproceso abre visor autorizado');
    const noPhotos = flatten(bandeja.card({...rework, rechazo_calidad: {...rework.rechazo_calidad, puntos: [], evidencias: []}}));
    check(noPhotos.some(node => node.text() === 'Corregir') && !noPhotos.some(node => node.attrs.href), 'Rechazo sin puntos ni fotos conserva comentario');
    check(!flatten(bandeja.card({...rework, reproceso: false, rechazo_calidad: null})).some(node => node.text() === 'Qué corregir'), 'Actividad normal sin rechazo');
    bandeja.render({sin_fecha: [rework]});
    check($('#bt-titulo-sin_fecha').text() === 'Reproceso sin programar', 'Grupo de reproceso sin programación');
    viewer.open = openViewer;

    const additionalForm = $('#form-adicional');
    additionalForm.find('.modal-body').find('[name=tipo_ejecutor]').val('proveedor');
    additionalForm.find('.modal-body').find('[name=idproveedor_mrp]').val('');
    const beforeAdditional = submitted.length;
    additionalForm.events.submit({preventDefault() {}, currentTarget: additionalForm});
    check(submitted.length === beforeAdditional, 'Formulario adicional externo no se envía sin proveedor');

    const config = vm.runInContext('SrvInventarioConfiguracion', env);
    const inventory = vm.runInContext('SrvInventario', env);
    const motives = [
        {idmotivo: 1, nombre: 'Corrección de captura', clave: 'correccion_captura', aplica_a: 'ajuste_positivo', requiere_texto: 0, estado: 2},
        {idmotivo: 2, nombre: 'Corrección de captura', clave: 'correccion_captura', aplica_a: 'ajuste_negativo', requiere_texto: 1, estado: 2},
        {idmotivo: 3, nombre: 'Otro', clave: 'otro_interno', aplica_a: 'devolucion_proveedor', requiere_texto: 1, estado: 2}
    ];
    config.section = 'reasons';
    config.rows = motives;
    config.selected = 1;
    config.renderList();
    const list = $('#inv-config-list').childrenList;
    check(list[0].text() === 'Entradas (+)' && list[2].text() === 'Salidas (−)', 'Motivos se agrupan por dirección del movimiento');
    check(list[1].childrenList[0].childrenList[0].text() === list[3].childrenList[0].childrenList[0].text()
        && list[1].childrenList[1].text() === 'Entrada (+)' && list[3].childrenList[1].text() === 'Salida (−)'
        && list[1].childrenList[1].attrs.class.includes('srv-chip-hecho')
        && list[3].childrenList[1].attrs.class.includes('srv-chip-cancelado'), 'Motivos homónimos se distinguen con badges de color');
    check(list[4].childrenList[1].text() === 'Devolución a proveedor', 'Devolución conserva su tipo en Salidas');
    const allText = node => [node.text(), ...node.childrenList.flatMap(allText)].filter(Boolean);
    check(!allText($('#inv-config-list')).some(text => text.includes('correccion_captura') || text.includes('otro_interno')), 'La lista no expone claves internas');
    $('#inv-config-search').val('Salida');
    config.renderList();
    check($('#inv-config-list').childrenList.length === 2 && $('#inv-config-list').childrenList[0].text() === 'Salidas (−)', 'Búsqueda usa etiqueta de movimiento');
    $('#inv-config-search').val('');
    config.select(motives[1]);
    const detail = $('#inv-config-data').childrenList;
    check(detail[0].text() === 'Tipo de movimiento' && detail[1].childrenList[0].text() === 'Salida (−)'
        && detail[2].text() === 'Requiere comentario' && detail[3].text() === 'Sí', 'Detalle muestra tipo y comentario obligatorio');
    check($('#inv-config-key').text() === '' && $('#inv-config-key').hasClass('d-none'), 'Detalle oculta clave interna');
    config.select(motives[0]);
    check($('#inv-config-data').childrenList[3].text() === 'No', 'Detalle distingue motivos sin comentario obligatorio');
    config.openRecord();
    const formFields = $('#inv-config-fields').childrenList;
    const keyField = formFields.find(group => group.childrenList[1].attrs.name === 'clave');
    const typeField = formFields.find(group => group.childrenList[1].attrs.name === 'aplica_a');
    const commentField = formFields.find(group => group.childrenList[1].attrs.name === 'requiere_texto');
    check(keyField.childrenList[0].text() === 'Clave interna *'
        && keyField.childrenList[2].text() === 'Identificador del sistema; no se muestra al usuario', 'Formulario identifica clave interna');
    check(typeField.childrenList[0].text() === 'Tipo de movimiento *'
        && typeField.childrenList[1].childrenList.slice(1).map(option => option.text()).join('|') === 'Entrada (+)|Salida (−)|Devolución a proveedor'
        && typeField.childrenList[1].childrenList[1].attrs.value === 'ajuste_positivo', 'Formulario conserva valores técnicos de los tipos');
    check(commentField.childrenList[0].text() === 'Requiere comentario' && commentField.childrenList[2].text() === 'No', 'Formulario muestra No por omisión');
    commentField.childrenList[1].prop('checked', true).events.change();
    check(commentField.childrenList[2].text() === 'Sí', 'Formulario actualiza Sí al marcar comentario obligatorio');
    check(inventory.catalogLabel(motives[0]) === 'Corrección de captura'
        && inventory.movementLabel('ajuste_negativo') === 'Salida (−)', 'Vales usan nombre y etiquetas de movimiento');

    const valesForm = $('#inv-vale-form');
    let valveType = 'compra';
    valesForm.serializeArray = () => [{name: 'tipo', value: valveType}, {name: 'idalmacen', value: '1'}, {name: 'idproveedor_mrp', value: providerId}];
    const draft = {uuid: utils.uuid(), provider: {value: () => providerId}, lines: []};
    check(vales.payload(draft).idproveedor_mrp === providerId, 'Compra envía ID MRP como texto');
    valveType = 'devolucion_proveedor';
    check(vales.payload(draft).idproveedor_mrp === providerId, 'Devolución a proveedor envía ID MRP');
    valveType = 'inventario_inicial';
    check(!('idproveedor_mrp' in vales.payload(draft)), 'Otro tipo de vale omite incluso el campo ID residual');
    const contexts = [];
    vales.catalogs = {warehouses: [{idalmacen: 1, plantaid: 7, estado: 2}, {idalmacen: 2, plantaid: 8, estado: 2}], reasons: motives};
    vales.draft = {...draft, provider: {setUrl: url => contexts.push(url), value: () => null}};
    vales.loadDraftStock = () => {};
    $('#inv-vale-type').val('compra');
    $('#inv-vale-warehouse').val('1');
    vales.configureHeader();
    $('#inv-vale-warehouse').val('2');
    vales.configureHeader();
    $('#inv-vale-type').val('ajuste_positivo');
    vales.configureHeader();
    check(contexts.join('|') === '/api/v1/service-inventory/warehouses/1/providers|/api/v1/service-inventory/warehouses/2/providers|', 'Selector de vales cambia contexto por almacén y se limpia para otros tipos');
    const reasonOptions = $('#inv-vale-reason').childrenList;
    check(reasonOptions.length === 2 && reasonOptions[1].text() === 'Corrección de captura' && String(reasonOptions[1].attrs.value) === '1',
        'Selector de ajuste positivo muestra solo motivo de entrada, sin clave');
    $('#inv-vale-type').val('ajuste_negativo');
    vales.configureHeader();
    $('#inv-vale-reason').val('2');
    vales.configureMotive();
    check($('#inv-vale-reason').childrenList[1].text() === 'Corrección de captura'
        && String($('#inv-vale-reason').childrenList[1].attrs.value) === '2'
        && $('#inv-vale-motive').prop('required') && $('label[for="inv-vale-motive"]').text() === 'Comentario *',
        'Selector de ajuste negativo conserva ID y comentario obligatorio');

    $('#inv-vale-type').val('compra');
    const beforeNotice = notices.length;
    await vales.save();
    check(notices.length === beforeNotice + 1 && notices.at(-1) === 'Selecciona el proveedor del vale.', 'Compra no se envía sin elegir proveedor');

    const valesDate = vm.runInContext('SrvFechas', env);
    check(valesDate.utc('2026-12-23 03:29:25') === '22/12/2026 21:29'
        && valesDate.local('2026-12-22 21:29:25') === '22/12/2026 21:29', 'Fechas de servidor y taller se presentan en México sin doble conversión');
    check(valesDate.utc('2026-07-01 12:00:00') === '01/07/2026 06:00'
        && valesDate.utc('2026-01-01 05:59:00') === '31/12/2025 23:59'
        && valesDate.date('2026-01-01') === '01/01/2026'
        && valesDate.utc(null) === '—', 'Formato de México contempla cambio de día/año, verano y fechas sin hora');

    const purchaseLine = {clave: 'TEST', descripcion: 'Insumo', idalmacen: 1, almacen: 'A', cantidad_capturada: '2.0000',
        unidad_capturada: 'PZA', decimales_unidad_capturada: 4, factor_usado: '1.000000',
        cantidad_base: '2.0000', unidad: 'PZA', decimales_unidad: 4, costo_unitario_base: '12.3456',
        importe: '24.69', existencia_resultante: '2.0000', valor_resultante: '24.69', promedio_resultante: '12.3456'};
    const purchase = {iddocumento: 7, folio: 'E-000001', serie: 'E', tipo: 'compra', created_at: '2026-12-23 03:29:25',
        almacen: 'A', proveedor: '<b>Proveedor ficticio</b>', registrado_por: 'Operador', created_by: 1, iddocumento_reverso: null,
        lineas: [purchaseLine]};
    permissions.add('2:u');
    vales.renderDetail(purchase);
    check($('#inv-vale-detail-title').text() === 'Vale de compra · E-000001'
        && $('#inv-vale-detail-status').text() === 'Aplicado' && !$('#inv-vale-reverse').hasClass('d-none'), 'Encabezado aplicado y reverso permitido');
    const dataFields = $('#inv-vale-detail-data').childrenList.map(group => group.childrenList.map(child => child.text()));
    check(dataFields.some(([label, value]) => label === 'Fecha' && value === '22/12/2026 21:29')
        && dataFields.some(([label, value]) => label === 'Registró' && value === 'Operador')
        && dataFields.some(([label, value]) => label === 'Proveedor' && value === purchase.proveedor), 'Cuadrícula con fecha, registrador y proveedor como texto');
    const head = $('#inv-vale-detail-head').childrenList;
    check(head.length === 7 && head[1].text() === 'Cantidad' && head[4].attr('title') === 'Saldo del almacén después de este movimiento'
        && head[6].text() === 'Costo promedio después', 'Partidas sin conversión omiten captura y factor');
    const cells = $('#inv-vale-detail-lines').childrenList[0].childrenList;
    check(cells[1].text() === '2 PZA' && cells[2].text() === '$12.35' && cells[1].attrs.class === 'text-end'
        && $('#inv-vale-detail-total').childrenList[0].childrenList[1].text() === '$24.69', 'Cantidades compactas y costos a dos decimales, total firmado');
    vales.openReverse();
    check($('#inv-reverse-folio').text() === purchase.folio && $('#inv-reverse-importe').text() === 'Importe del vale: $24.69', 'Confirmación de reverso muestra folio e importe');
    const convertedLine = {...purchaseLine, factor_usado: '3.785411', cantidad_capturada: '1.0000',
        unidad_capturada: 'GAL', cantidad_base: '3.7854', unidad: 'L', importe: '15.00'};
    vales.renderDetail({...purchase, lineas: [purchaseLine, convertedLine]});
    check($('#inv-vale-detail-head').childrenList.length === 9 && $('#inv-vale-detail-head').childrenList[1].text() === 'Captura'
        && $('#inv-vale-detail-lines').childrenList[1].childrenList[2].text() === '3.785411'
        && $('#inv-vale-detail-total').childrenList[0].childrenList[1].text() === '$39.69', 'Factor distinto de uno habilita captura y factor');
    vales.renderDetail({...purchase, iddocumento_reverso: 8});
    check($('#inv-vale-detail-status').text() === 'Reversado' && $('#inv-vale-reverse').hasClass('d-none'), 'Vale revertido oculta acción');
    const links = [];
    const originalShow = vales.show;
    vales.show = id => links.push(id);
    $('#inv-vale-detail-links').childrenList[0].events.click();
    vales.renderDetail({...purchase, iddocumento: 8, serie: 'R', folio: 'R-000001', iddocumento_revertido: 7,
        lineas: [{...purchaseLine, importe: '-24.69'}]});
    $('#inv-vale-detail-links').childrenList[0].events.click();
    check($('#inv-vale-reverse').hasClass('d-none') && links.join() === '8,7'
        && $('#inv-vale-detail-title').text() === 'Reverso de compra · R-000001'
        && $('#inv-vale-detail-total').childrenList[0].childrenList[1].text() === '-$24.69', 'Reverso enlaza original y conserva importes firmados');
    vales.show = originalShow;
    vales.renderDetail({...purchase, tipo: 'traspaso', serie: 'T', almacen_destino: 'B',
        lineas: [{...purchaseLine, importe: '-24.69'}, {...purchaseLine, idalmacen: 2, almacen: 'B'}]});
    const transferRows = $('#inv-vale-detail-lines').childrenList;
    check(transferRows.length === 4 && transferRows[0].childrenList[0].text() === 'A' && transferRows[2].childrenList[0].text() === 'B'
        && $('#inv-vale-detail-total').childrenList[0].childrenList[1].text() === '$0.00', 'Traspaso conserva saldos por almacén y total neto firmado');
    permissions.delete('2:u');
    vales.renderDetail(purchase);
    check($('#inv-vale-reverse').hasClass('d-none'), 'Sin permiso de actualización oculta reverso');

    check(Object.keys(catalogs.sections).sort().join() === 'campo,reactivo,reactivo_inicial,tipo', 'Catálogos conserva tipos, campos y ambos checklists');
    const catalogRequests = [];
    env.Sys_Core.Net = {post: request => catalogRequests.push(request)};
    catalogs.values = () => ({});
    for (const section of ['tipo', 'campo', 'reactivo_inicial', 'reactivo']) {
        catalogs.editing = {section, id: null, typeId: 5};
        catalogs.save(new Element());
    }
    check(catalogRequests.map(request => request.url).join('|') === '/mrp/api/v1/service-catalogs/types|/mrp/api/v1/service-catalogs/types/5/fields|/mrp/api/v1/service-catalogs/types/5/checklist|/mrp/api/v1/service-catalogs/types/5/checklist', 'Conserva rutas de alta de Catálogos');
    check(catalogRequests[2].payload.checklist === 'inicial' && catalogRequests[3].payload.checklist === 'calidad', 'Conserva ambos tipos de checklist');
    process.stdout.write(`OK: pantalla OT almacén, ${checks} comprobaciones; sin HTTP.\n`);
})().catch(error => { process.stderr.write(`${error.stack}\n`); process.exitCode = 1; });
