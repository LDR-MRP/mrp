'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const indicator = require('../../Assets/js/modulos/servicios/indicadores/index.js');
let checks = 0;
function check(condition, label) {
    assert.ok(condition, label);
    checks++;
}

// Dobles de los controles que usan las pantallas. Las acciones se prueban sin HTTP.
class Control {
    constructor(attrs = {}) {
        this.attrs = {...attrs};
        this.store = {};
        this.childrenList = [];
        this.events = {};
        this.value = '';
        this[0] = {reset() {}};
    }
    attr(key, value) { return this.prop(key, value); }
    removeData(key) { delete this.store[key]; return this; }
    prop(key, value) {
        if (value === undefined) return this.attrs[key];
        this.attrs[key] = value;
        return this;
    }
    data(key, value) {
        if (typeof key === 'object') Object.assign(this.store, key);
        else if (value === undefined) return this.store[key];
        else this.store[key] = value;
        return this;
    }
    text(value) {
        if (value === undefined) return this.attrs.text;
        this.attrs.text = value;
        return this;
    }
    val(value) {
        if (value === undefined) return this.value;
        this.value = value;
        return this;
    }
    empty() { this.childrenList = []; return this; }
    append(...nodes) { this.childrenList.push(...nodes.flat()); return this; }
    children() { return {eq: index => this.childrenList[index]}; }
    addClass(name) { return this.toggleClass(name, true); }
    toggleClass(name, value) { this.attrs[name] = value; return this; }
    on(name, callback, delegated) { (this.events[name] ??= []).push(delegated || callback); return this; }
    trigger(name) { this.events[name].forEach(callback => callback({preventDefault() {}, currentTarget: this})); }
    find(selector) { return $(selector); }
    each(callback) { this.childrenList.forEach((node, index) => callback(index, node)); }
    all() { return [this, ...this.childrenList.filter(node => node instanceof Control).flatMap(node => node.all())]; }
}
const nodes = new Map();
const document = {getElementById() {}, createTextNode: value => value};
function $(selector, attrs) {
    if (selector instanceof Control) return selector;
    if (selector === document) return {ready() {}};
    if (selector.startsWith('<')) return new Control(attrs);
    if (!nodes.has(selector)) nodes.set(selector, new Control());
    return nodes.get(selector);
}
const requests = [];
const alerts = [];
const permissions = new Set(['bandeja:u', 'agenda:u', 'tarifas:r']);
const context = vm.createContext({$, document, bootstrap: {Modal: {getOrCreateInstance: () => ({show() {}}), getInstance: () => ({hide() {}})}},
    MODS: {SRV_BANDEJA: 'bandeja', SRV_AGENDA: 'agenda', SRV_TARIFAS: 'tarifas', SRV_ORDENES: 'ordenes'},
    Sys_Core: {
        Config: {baseUrl: '/mrp'},
        Auth: {hasPermissions: (module, permission) => permissions.has(module + ':' + permission), applyUIPermissions() {}},
        UI: {alert: (title, body) => alerts.push([title, body]), notify: text => alerts.push(text)},
        Net: {post: request => requests.push(request), get: request => requests.push(request)},
        Format: {toCurrency: value => indicator.money(value)}
    }
});
const root = path.resolve(__dirname, '../../Assets/js/modulos/servicios');
for (const file of ['fechas.js', 'horas-extra.js', 'bandeja/index.js', 'ordenes/show.js', 'agenda/index.js', 'tarifas/index.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, file), 'utf8'), context);
}
const screen = name => vm.runInContext(name, context);
const tasks = screen('SrvBandeja');
const order = screen('SrvOrdenShow');
const rates = screen('SrvTarifas');
const agenda = screen('SrvAgenda');
const extraFields = screen('SrvHorasExtra');
const last = () => requests.at(-1);
const task = {idactividad: 5, estado: 'trabajo', folio: 'OT-1', actividad: 'Pintar', horas_estimadas: 8, horas_hombre: 8};
function action(name, tramos = []) {
    return tasks.card({...task, tramos, acciones: [name]}).all().find(node => node.attr('data-avance') === name);
}
for (const [name, endpoint] of [['iniciar', 'start'], ['reanudar', 'resume']]) {
    const button = action(name);
    button.data('extra').prop('checked', true);
    tasks.sending = false;
    tasks.act(button);
    check(last().url.endsWith('/5/' + endpoint) && last().payload.es_extra === true, 'Marca al ' + name);
}
tasks.sending = false;
tasks.act(action('pasar_a_extra'));
check(last().url.endsWith('/5/switch-to-overtime') && !Object.keys(last().payload).length, 'Cambio en un toque');
tasks.sending = false;
const normal = {idtramo: 1, inicio: '2026-12-30 08:00:00', fin: '2026-12-30 16:30:00', es_extra: false};
const extra = {idtramo: 2, inicio: normal.fin, fin: null, es_extra: true, origen_extra: 'tecnico', estatus_extra: 'pendiente'};
tasks.act(action('terminar', [normal, extra]));
const [first, second] = tasks.review;
check(!first.$mark.prop('checked') && second.$mark.prop('checked') && second.$cut, 'Resumen de los dos tramos');
second.$mark.prop('checked', false).trigger('change');
tasks.submit($('#form-avance'));
check(JSON.stringify(last().payload.marcas) === '[{"idtramo":2,"es_extra":false}]' && !last().payload.cortes.length,
    'HE-04 quitar la marca sin enviar un corte');
tasks.sending = false;
tasks.act(action('terminar', [normal, extra]));
tasks.review[1].$cut.val('2026-12-30T16:00');
tasks.submit($('#form-avance'));
check(JSON.stringify(last().payload.cortes) === '[{"id_normal":1,"id_extra":2,"corte":"2026-12-30 16:00:00"}]'
    && !last().payload.marcas.length, 'HE-05 solo se modifica el corte');
tasks.reviewSegments([normal, {...extra, origen_extra: 'coordinador', fin: '2026-12-30 18:00:00'}]);
check(tasks.review[1].$mark.prop('disabled') && !tasks.review[1].$cut && !tasks.reviewPayload().marcas.length,
    'El tramo del coordinador se muestra sin ajustes');
tasks.reviewSegments([normal, {...extra, inicio: '2026-12-30 17:00:00'}]);
check(!tasks.review[1].$cut, 'Sin corte entre tramos separados');

const fields = extraFields.fields($('#captura-extra'));
fields.$mark.prop('checked', true).trigger('change');
check(fields.$cut.prop('disabled') && extraFields.payload(fields).es_extra === true, 'O4 y O6 tramo completo');
fields.$mark.prop('checked', false).trigger('change');
fields.$cut.val('16:00').trigger('input');
check(fields.$mark.prop('disabled') && JSON.stringify(extraFields.payload(fields)) === '{"extra_desde":"16:00"}',
    'O4 y O6 corte excluyente');
agenda.askReason({url: '/segments/1/correct', times: {...normal, tipo: 'trabajo'}});
agenda.overtime.$cut.val('16:00').trigger('input');
agenda.saveReason($('#form-motivo'));
check(last().payload.extra_desde === '16:00' && !('es_extra' in last().payload), 'Agenda envía el corte');

order.data = {estatus: 'en_proceso'};
order.id = 1;
order.bind();
const work = {...normal, tipo: 'trabajo', ciclo: 1, propio: false, tecnicoid: 21, inicio_original: normal.inicio, fin_original: normal.fin};
const activity = {idactividad: 5, descripcion: 'Pintar', tecnicoid: 21, tipo_ejecutor: 'tecnico', fecha_fin: normal.fin,
    tramos: [work], captura_tiempos_pendiente: false, propio: false};
const workshop = (...tramos) => {
    const row = new Control();
    order.renderWorkshop(row, {...activity, tramos}, new Control());
    return row.all();
};
const corrections = nodes => nodes.filter(node => node.attr('type') === 'button' && node.text() === 'Corregir');
const visible = workshop(work, {...work, idtramo: 2, propio: true}, {...work, idtramo: 3, tipo: 'pausa'});
check(corrections(visible).length === 1 && visible.some(node => String(node.text()).endsWith('Para cambiarlos, usa Corregir en cada tramo.')),
    'Solo se ofrece corregir el trabajo cerrado ajeno');
const hidden = (segment, label) => {
    const nodes = workshop(segment);
    check(!corrections(nodes).length && nodes.some(node => String(node.text()).endsWith('Para cambiarlos, corrige el tramo en la agenda.')), label);
};
permissions.delete('agenda:u');
hidden(work, 'Sin Agenda u se conserva la nota anterior');
permissions.add('agenda:u');
hidden({...work, fin: null}, 'Tramo abierto');
hidden({...work, tipo: 'pausa'}, 'Pausa');
hidden({...work, tipo: 'en_proceso'}, 'Espera');
hidden({...work, propio: true}, 'Tramo propio');
for (const status of ['finalizada', 'cancelada']) {
    order.data.estatus = status;
    hidden(work, 'OT ' + status);
}
order.data.estatus = 'en_proceso';
corrections(visible)[0].trigger('click');
check($('#motivo-inicio').val() === '2026-12-30T08:00:00' && $('#motivo-fin').val() === '2026-12-30T16:30:00',
    'La OT utiliza las fechas vigentes del mismo formulario de Agenda');
$('#motivo-fin').val('2026-12-30T18:00');
$('#motivo-texto').val('  Ajuste de jornada  ');
order.correction.fields.$cut.val('16:00').trigger('input');
$('#form-motivo').trigger('submit');
check(last().url.endsWith('/service-schedule/segments/1/correct') && (last().method ?? 'POST') === 'POST'
    && last().payload.inicio === normal.inicio && last().payload.fin === '2026-12-30 18:00:00'
    && last().payload.motivo === 'Ajuste de jornada' && last().payload.extra_desde === '16:00'
    && !('es_extra' in last().payload), 'HE-08 corrección con corte desde la OT');
let reloads = 0;
order.load = () => { reloads++; };
last().onDone();
check(reloads === 1 && order.correction === null, 'Recargar la OT tras guardar');
corrections(workshop(work))[0].trigger('click');
order.correction.fields.$mark.prop('checked', true).trigger('change');
$('#form-motivo').trigger('submit');
check(last().payload.es_extra && !('extra_desde' in last().payload), 'Corrección del tramo completo');
const pendingWork = {...work, es_extra: true, estatus_extra: 'pendiente', revision: 'no_requiere'};
agenda.loadSegments();
last().onSuccess({data: [pendingWork]});
const review = $('#ag-tramos').all();
check(review.some(node => node.text() === 'Hora extra · pendiente') && corrections(review).length === 1
    && !review.some(node => node.text() === 'Aprobar'), 'Agenda diferencia el dictamen de la revisión ordinaria');
const ownCapture = new Control();
order.manualCaptureButton(ownCapture, {...activity, propio: true}, true);
check(!ownCapture.childrenList.length, 'No ofrecer Agregar tramo al técnico de la actividad');
const capture = new Control();
order.manualCaptureButton(capture, activity, true);
check(capture.childrenList[0].text() === 'Agregar tramo', 'O6 permite agregar a una actividad terminada');
capture.childrenList[0].trigger('click');
const form = $('#form-captura-tiempos');
for (const [name, value] of [['fecha_inicio', '2026-12-30T16:30'], ['fecha_fin', '2026-12-30T18:00']]) {
    const input = new Control().val(value);
    input.name = name;
    input.type = 'datetime-local';
    form.find('[name]').append(input);
}
const before = requests.length;
form.trigger('submit');
check(requests.length === before, 'O6 exige definir las horas extra antes de agregar');
order.captureExtra.$mark.prop('checked', true).trigger('change');
form.trigger('submit');
check(last().method === 'PUT' && last().url.endsWith('/service-orders/1/execution')
    && last().payload.actividades[0].fecha_inicio === '2026-12-30 16:30:00'
    && last().payload.actividades[0].fecha_fin === '2026-12-30 18:00:00'
    && last().payload.actividades[0].es_extra === true && !('extra_desde' in last().payload.actividades[0]),
    'O6 envía la marca con la captura manual');
order.captureExtra.$mark.prop('checked', false).trigger('change');
order.captureExtra.$cut.val('17:00').trigger('input');
form.trigger('submit');
check(last().payload.actividades[0].extra_desde === '17:00' && !('es_extra' in last().payload.actividades[0]),
    'O6 envía solo la hora de corte');
const provider = new Control();
permissions.add('ordenes:w');
order.manualCaptureButton(provider, {idactividad: 6, tipo_ejecutor: 'proveedor'}, true);
provider.childrenList[0].trigger('click');
form.trigger('submit');
check(!('es_extra' in last().payload.actividades[0]) && !('extra_desde' in last().payload.actividades[0]),
    'El proveedor conserva su captura sin horas extra');

const pending = {idactividad: 5, actividad: '<Pintar>', horas: 2, tramos: 1, puede_dictaminar: true};
const real = {mano_obra: 1200, horas_extra: 2, total: 1200};
permissions.delete('tarifas:r');
order.data = {costos: {real}, horas_extra_pendientes: [pending]};
order.renderCosts();
const labor = () => $('#ot-costos').childrenList[0].childrenList[2].all().map(node => node.text()).filter(Boolean);
check(labor().join('|') === '$1,200.00|incluye 2 h extra', 'HE-10 sin importe de extras con lectura de OT');
const block = $('#ot-extra-pendientes');
check(block.all().some(node => node.text()?.includes('<Pintar>')), 'Actividad como texto');
const buttons = () => block.all().filter(node => node.attr('type') === 'button');
check(buttons().map(node => node.text()).join('|') === 'Aprobar|Rechazar', 'Dictamen disponible por actividad');
buttons()[0].trigger('click');
check(last().url.endsWith('/activities/5/overtime/decision') && last().payload.decision === 'aprobar'
    && !('comentario' in last().payload), 'Aprobar sin comentario');
block.all().find(node => node.attr('type') === 'text').val(' Revisado ');
buttons()[1].trigger('click');
check(last().payload.decision === 'rechazar' && last().payload.comentario === 'Revisado', 'Rechazar con comentario');
order.data.horas_extra_pendientes = [{...pending, puede_dictaminar: false}];
order.renderCosts();
check(!buttons().length, 'Sin acciones cuando el servidor deniega el dictamen');
permissions.add('tarifas:r');
order.data.costos.real = {...real, importe_horas_extra: '400.00'};
order.renderCosts();
check(labor()[0] === indicator.money('1200.00') && labor()[1] === 'incluye 2 h extra ($400.00)',
    'HE-11 importe incluido en la mano de obra del indicador');
check($('#ot-costos').childrenList[3].childrenList[2].all().at(-1).text() === '$1,200.00', 'HE-11 el total no duplica los extras');
order.showError({status: 409, responseJSON: {message: 'Resuelve las horas extra pendientes antes de cerrar la OT.'}});
check(alerts.at(-1)[0].includes('Costos'), 'HE-07 mensaje de cierre con pendientes');

rates.loadFactor(0);
check(last().url.endsWith('/service-rates/overtime-factor'), 'Consulta del factor');
last().onSuccess({data: {factor: '2.00'}});
check($('#tar-factor').prop('disabled') && $('#tar-factor').val() === '2.00', 'Solo lectura');
permissions.add('tarifas:u');
rates.loadFactor(0);
last().onSuccess({data: {factor: '2.00'}});
$('#tar-factor').val('2.5');
rates.saveFactor();
check(last().method === 'PUT' && last().payload.factor === '2.50', 'Factor textual con dos decimales');
const count = requests.length;
for (const value of ['1.00', '5.01', '2.555']) {
    $('#tar-factor').val(value);
    rates.saveFactor();
}
check(requests.length === count, 'Sin envío de factor fuera de rango o precisión');
console.log('OK: horas extra JS, ' + checks + ' comprobaciones; sin HTTP.');
