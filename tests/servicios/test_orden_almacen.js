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
    prop(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    val(value) { if (value === undefined) return this.value; this.value = value; return this; }
    text(value) { if (value === undefined) return this.attrs.text; this.attrs.text = value; return this; }
    data(key, value) {
        if (typeof key === 'object') { Object.assign(this.store, key); return this; }
        if (value === undefined) return this.store[key];
        this.store[key] = value; return this;
    }
    find(selector) { if (!this.fields.has(selector)) this.fields.set(selector, new Element()); return this.fields.get(selector); }
    append(...children) { this.childrenList.push(...children.flat()); return this; }
    empty() { this.childrenList = []; return this; }
    toggleClass(key, value) { this.attrs[key] = value; return this; }
    hasClass(key) { return Boolean(this.attrs[key]); }
    remove() { this.removed = true; return this; }
    removeData(key) { delete this.store[key]; return this; }
    clone() { return new Element(this.attrs).val(this.value); }
    closest() { return new Element(); }
    trigger() { return this; }
    on(event, callback) { this.events[event] = callback; return this; }
    toArray() { return this.childrenList; }
    get() { return this.childrenList; }
    children() { return this; }
    map(callback) { return {get: () => this.childrenList.map((child, index) => callback(index, child))}; }
}

const nodes = new Map();
const $ = (selector, attrs) => {
    if (selector instanceof Element) return selector;
    if (typeof selector !== 'string' || selector.startsWith('<')) return new Element(attrs);
    if (!nodes.has(selector)) nodes.set(selector, new Element());
    return nodes.get(selector);
};
const notices = [];
const permissions = new Set(['1:r', '2:w']);
const env = vm.createContext({$, crypto: webcrypto, URLSearchParams, setTimeout, clearTimeout,
    document: {getElementById() {}, createTextNode: text => text},
    bootstrap: {Modal: {getInstance: () => ({hide() {}})}},
    MODS: {SRV_ORDENES: 1, SRV_ALMACEN: 2},
    Sys_Core: {Config: {baseUrl: '/mrp'}, Auth: {hasPermissions: (id, p) => permissions.has(`${id}:${p}`), applyUIPermissions() {}}, UI: {notify: text => notices.push(text)}}
});
// La pantalla registra document.ready; la suite invoca directamente sus métodos.
env.$ = (selector, attrs) => typeof selector === 'function' || selector === env.document ? {ready() {}} : $(selector, attrs);
const root = path.resolve(__dirname, '../../Assets/js/modulos/servicios');
for (const source of ['inventario/utils.js', 'ordenes/show.js']) vm.runInContext(fs.readFileSync(path.join(root, source), 'utf8'), env);
const screen = vm.runInContext('SrvOrdenShow', env);
const utils = vm.runInContext('SrvInventarioUtils', env);
let checks = 0;
const check = (condition, label) => { assert.ok(condition, label); checks++; };
const order = {materiales_historicos: 0, plantaid: 7, estatus: 'autorizada', acciones_permitidas: ['cerrar']};

(async () => {
    check(utils.money('1234.5') === '$1,234.50' && utils.quantity('1.25', 'L', 3) === '1.250 L', 'Formato de almacén compartido');
    const uuid = utils.uuid();
    check(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(uuid) && uuid !== utils.uuid(), 'UUID v4 distinto por formulario');
    screen.data = {...order};
    for (const status of ['registrada', 'inspeccionada', 'por_autorizar', 'autorizada', 'en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'finalizada', 'cancelada']) {
        screen.data.estatus = status;
        check(screen.canWarehouse('salida_ot') === ['autorizada', 'en_proceso', 'adicional_por_autorizar'].includes(status), `Salida: ${status}`);
        check(screen.canWarehouse('devolucion_ot') === ['autorizada', 'en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'cancelada'].includes(status), `Devolución: ${status}`);
    }
    screen.data = {...order};
    permissions.delete('2:w');
    check(!screen.canWarehouse('salida_ot') && !screen.canWarehouse('devolucion_ot'), 'Almacén w controla ambos botones');
    let reads = 0;
    screen.readConsumption = async () => { reads++; return {items: [{descripcion: 'Pintura', unidad: 'L', decimales_unidad: 3, cantidad_estimada: 2, cantidad_real: 1, desviacion_cantidad: -1, importe_estimado: 70, importe_real: 35, desviacion_importe: -35}]}; };
    await screen.renderWarehouse();
    check(reads === 1 && !$('#ot-almacen').hasClass('d-none') && $('#ot-materiales-manuales').hasClass('d-none'), 'OT r consulta consumo aun sin permiso de almacén');
    check($('#ot-almacen-consumo').childrenList[0].childrenList[1].attrs.text === '2.000 L', 'Usa decimales de la unidad base');
    screen.data = {...order, materiales_historicos: 1};
    await screen.renderWarehouse();
    check(reads === 1 && $('#ot-almacen').hasClass('d-none') && !$('#ot-materiales-manuales').hasClass('d-none'), 'Histórica conserva ejecución manual y omite API de almacén');
    check(!screen.canWarehouse('salida_ot') && !screen.canWarehouse('devolucion_ot'), 'Histórica sin vales');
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
    check(material.costo_unitario_estimado === 0, 'Costo explícito cero se conserva');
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
    permissions.add('2:w');
    screen.data = {...order};
    screen.id = 42;
    screen.cancelReceiverSearch = () => {};
    screen.addWarehouseLine = () => {};
    const options = [];
    utils.options = ($select, rows, key, label, placeholder, selected) => { options.push({rows, key}); $select.val(String(selected || '')); };
    utils.request = async endpoint => ({'/warehouses': [{idalmacen: 1, plantaid: 7, estado: 2}, {idalmacen: 2, plantaid: 8, estado: 2}, {idalmacen: 3, plantaid: 7, estado: 1}], '/supplies': [], '/units': []}[endpoint]);
    await screen.openWarehouse('salida_ot');
    check(options.findLast(item => item.key === 'idalmacen').rows.map(row => row.idalmacen).join() === '1', 'Salida filtra almacenes activos de la misma planta');
    const draftUuid = screen.warehouseDraft.uuid;
    $('#ot-almacen-id').val('1');
    $('#ot-almacen-tecnico').val('8');
    const line = new Element().data({supply: {idinsumo: 12}, unitInput: new Element().val('2'), quantityInput: new Element().val('1.25')});
    $('#ot-almacen-lineas > tr').empty().append(line);
    const sent = [];
    utils.request = async (endpoint, options) => { sent.push({endpoint, payload: options.payload}); return null; };
    await screen.submitWarehouse();
    await screen.submitWarehouse();
    check(sent.length === 2 && sent.every(item => item.endpoint === '/movements' && item.payload.operacion_uuid === draftUuid), 'Reintento conserva UUID de la salida');
    check(sent[0].payload.idorden === 42 && sent[0].payload.idtecnico === '8' && sent[0].payload.lineas[0].cantidad_capturada === '1.25', 'Payload de salida con receptor y cantidad original');
    utils.request = async endpoint => ({'/warehouses': [{idalmacen: 1, plantaid: 7, estado: 2}, {idalmacen: 4, plantaid: 7, estado: 2}],
        '/orders/42/outputs': [{idalmacen: 1, idlinea: 77, cantidad_pendiente: '1.0000'}, {idalmacen: 4, idlinea: 78, cantidad_pendiente: '0.0000'}]}[endpoint]);
    await screen.openWarehouse('devolucion_ot');
    check(screen.warehouseDraft.uuid !== draftUuid && screen.warehouseDraft.outputs.length === 1
        && options.findLast(item => item.key === 'idalmacen').rows.map(row => row.idalmacen).join() === '1', 'Devolución ofrece únicamente salidas y almacenes con pendiente');
    utils.request = async (endpoint, options) => { sent.push({endpoint, payload: options.payload}); return null; };
    line.data('supply', {idinsumo: 12, idlinea: 77, cantidad_pendiente: '1.0000'});
    await screen.submitWarehouse();
    check(sent.length === 2 && notices.length === 1, 'Devolución bloquea cantidad mayor al pendiente');
    line.data('quantityInput').val('1');
    await screen.submitWarehouse();
    check(sent[2].payload.lineas[0].idlinea_origen === 77 && !('idtecnico' in sent[2].payload), 'Devolución vinculada a la línea original');
    const searches = [];
    utils.request = async (endpoint, options) => {
        searches.push({endpoint, options});
        return [{idinsumo: 12, descripcion: 'Pintura', clave: 'P01', unidad: 'L'}];
    };
    const fields = screen.supplyFields({});
    const [search, picker] = fields.picker.childrenList;
    search.val('p').events.input();
    search.val('pi').events.input();
    await new Promise(resolve => setTimeout(resolve, 350));
    check(searches.length === 1 && searches[0].endpoint === '/api/v1/service-orders/supplies?q=pi' && searches[0].options.external, 'Estimado consulta catálogo OT con mínimo de dos caracteres');
    picker.val('12').events.change();
    check(fields.unit.val() === 'L' && fields.unit.attrs.readonly === true, 'Selector fija unidad base de solo lectura');
    process.stdout.write(`OK: pantalla OT almacén, ${checks} comprobaciones; sin HTTP.\n`);
})().catch(error => { process.stderr.write(`${error.stack}\n`); process.exitCode = 1; });
