// Prueba de captura inicial, archivos seleccionados y eventos, sin navegador ni HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function matches(node, selector) {
    if (selector === '.checklist-item') return node.classes.has('checklist-item');
    if (selector === '.srv-inspeccion-prev') return node.classes.has('srv-inspeccion-prev');
    if (selector === '.srv-foto-reactivo:enabled') return node.classes.has('srv-foto-reactivo') && !node.disabled;
    if (selector === 'input[type=file]:enabled') return node.tag === 'input' && node.attrs.type === 'file' && !node.disabled;
    if (selector === 'input[type=text]') return node.tag === 'input' && node.attrs.type === 'text';
    return node.tag === selector;
}
class Collection {
    constructor(nodes) { this.nodes = nodes; this[0] = nodes[0]; }
    toArray() { return this.nodes; }
    val() { return this[0]?.val(); }
    map(fn) { return {get: () => this.nodes.map((node, i) => fn(i, node))}; }
    empty() { this.nodes.forEach(node => node.empty()); return this; }
    trigger(event) { this.nodes.forEach(node => node.trigger(event)); return this; }
}
class Element {
    constructor(tag, attrs = {}) {
        this.tag = tag;
        this.attrs = {...attrs};
        this.classes = new Set((attrs.class || '').split(' '));
        this.nodes = [];
        this.events = new Map();
        this.store = {};
        this.files = [];
        this.value = attrs.value || '';
        this[0] = this;
    }
    get required() { return !!this.attrs.required; }
    get disabled() { return !!this.attrs.disabled; }
    attr(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    prop(key, value) { return this.attr(key, value); }
    val(value) {
        if (value === undefined) return this.value;
        this.value = value;
        if (this.attrs.type === 'file' && !value) this.files = [];
        return this;
    }
    text(value) { if (value === undefined) return this.content; this.content = value; return this; }
    data(key, value) { if (value === undefined) return this.store[key]; this.store[key] = value; return this; }
    append(...nodes) { nodes.flat().forEach(node => { node.parent = this; this.nodes.push(node); }); return this; }
    empty() { this.nodes = []; return this; }
    toggleClass(value, enabled) { if (enabled) this.classes.add(value); else this.classes.delete(value); return this; }
    on(event, selector, handler) {
        const callback = typeof selector === 'function' ? selector : handler;
        if (!this.events.has(event)) this.events.set(event, []);
        this.events.get(event).push({selector: typeof selector === 'string' ? selector : null, callback});
        return this;
    }
    trigger(event) {
        for (let node = this; node; node = node.parent) {
            for (const listener of node.events.get(event) || []) {
                if (listener.selector ? listener.selector.split(/,\s*/).some(selector => matches(this, selector) || (selector === 'input[type=file]' && this.attrs.type === 'file')) : node === this) {
                    listener.callback({currentTarget: this, preventDefault() {}});
                }
            }
        }
        return this;
    }
    descendants() { return this.nodes.flatMap(node => [node, ...node.descendants()]); }
    find(selector) { return new Collection(this.descendants().filter(node => matches(node, selector))); }
    children(selector) { return new Collection(this.nodes.filter(node => matches(node, selector))); }
}

const nodes = new Map();
const document = {};
const $ = (selector, attrs) => {
    if (selector === document) return {ready() {}};
    if (selector instanceof Element) return selector;
    if (selector.startsWith('<')) return new Element(selector.slice(1, -1), attrs);
    if (selector === '#checklist-inspeccion .checklist-item select') return $('#checklist-inspeccion').find('select');
    if (selector === '#checklist-inspeccion .srv-foto-reactivo:enabled') return $('#checklist-inspeccion').find('.srv-foto-reactivo:enabled');
    if (selector === '#inspeccion-fotos-prev, #checklist-inspeccion .srv-inspeccion-prev') return new Collection([$('#inspeccion-fotos-prev'), ...$('#checklist-inspeccion').find('.srv-inspeccion-prev').nodes]);
    if (!nodes.has(selector)) nodes.set(selector, new Element(selector === '#inspeccion-fotos' ? 'input' : selector, selector === '#inspeccion-fotos' ? {type: 'file'} : {}));
    return nodes.get(selector);
};
let sequence = 0;
const revoked = [];
const env = vm.createContext({
    $, document,
    Sys_Core: {Config: {baseUrl: '/mrp'}},
    URL: {createObjectURL: () => `blob:foto-${++sequence}`, revokeObjectURL: url => revoked.push(url)},
    DataTransfer: class {
        constructor() { this.files = []; this.items = {add: file => this.files.push(file)}; }
    }
});
const root = path.resolve(__dirname, '../../Assets/js/modulos/servicios');
for (const source of ['fechas.js', 'visor.js', 'ordenes/show.js']) vm.runInContext(fs.readFileSync(path.join(root, source), 'utf8'), env);
const screen = vm.runInContext('SrvOrdenShow', env);
const viewer = vm.runInContext('SrvVisor', env);
const opened = [];
viewer.open = (file, group, urlFor) => opened.push({file, group, url: urlFor(file)});
screen.bindWarehouse = () => {};
screen.bind();
let checks = 0;
const check = (condition, label) => { assert.ok(condition, label); checks++; };
const items = [
    {clave: 'defensa', descripcion: '<b>Estado de defensa</b>', obligatorio: true, opciones: ['ok', 'con_observacion']},
    {clave: 'pintura', descripcion: 'Pintura', obligatorio: true, opciones: ['ok', 'con_observacion']},
    {clave: 'otro', descripcion: 'Otro', obligatorio: false, opciones: ['ok', 'con_observacion']}
];
const checklist = $('#checklist-inspeccion');
const general = $('#inspeccion-fotos');
const form = $('<form>').append(checklist, general);
screen.data = {config_servicio: {version: 2, checklist_inicial: items}};
screen.setupInspection();
const [first, second, optional] = checklist.nodes;
const progress = $('#inspeccion-progreso');
check(checklist.nodes.length === 3 && first.classes.has('srv-checklist-fila')
    && first.nodes[0].text() === '<b>Estado de defensa</b> *' && optional.nodes[0].text() === 'Otro', 'Filas, asterisco obligatorio y texto literal sin encabezado adicional');
check(progress.text() === '2 de 2 pendientes' && general.required && !$('#inspeccion-fotos-obligatorias').classes.has('d-none'), 'Contador inicial y foto general obligatoria visibles');
first.nodes[1].val('ok').trigger('change');
check(progress.text() === '1 de 2 pendientes', 'Seleccionar actualiza el contador');
second.nodes[1].val('con_observacion').trigger('change');
const photoBlock = second.nodes[3];
const photo = photoBlock.nodes[1];
check(progress.text() === 'Completo' && !photo.disabled && photo.required && !photoBlock.classes.has('d-none')
    && photoBlock.nodes[0].text().endsWith('*') && photoBlock.nodes[2].text().includes('al menos una foto'), 'Respuesta con observación muestra foto requerida y su ayuda');
optional.nodes[2].val('Comentario').trigger('input');
check(progress.text() === '1 de 3 pendientes' && optional.nodes[1].required, 'Comentario en opcional conserva requisito de respuesta');
optional.nodes[2].val('').trigger('input');
check(progress.text() === 'Completo' && !optional.nodes[1].required, 'Quitar comentario devuelve carácter opcional');

const a = {name: '<b>General</b>.jpg', type: 'image/jpeg', size: 100};
const b = {name: 'otra.png', type: 'image/png', size: 200};
general.files = [a, b];
general.trigger('change');
const previews = $('#inspeccion-fotos-prev');
check(previews.nodes.length === 2 && previews.nodes[0].nodes[1].text() === a.name, 'Miniaturas de selección local con nombres literales');
previews.nodes[0].nodes[0].trigger('click');
check(opened[0].group.length === 2 && opened[0].url.startsWith('blob:'), 'La ampliación utiliza SrvVisor y URL local');
previews.nodes[0].nodes[2].trigger('click');
check(general.files.length === 1 && general.files[0] === b && previews.nodes.length === 1 && revoked.length === 2, 'Quitar modifica FileList y libera vistas anteriores');

const warnings = [];
screen.warn = message => warnings.push(message);
check(!screen.filesReady(form, true) && warnings.at(-1).includes('Pintura'), 'Una foto general no sustituye la foto del reactivo con observación');
photo.files = [a];
photo.trigger('change');
check(!general.required && $('#inspeccion-fotos-obligatorias').classes.has('d-none') && photoBlock.nodes[3].nodes.length === 1
    && screen.filesReady(form, true), 'Foto por reactivo satisface requisito total y conserva su vista previa');
photoBlock.nodes[3].nodes[0].nodes[2].trigger('click');
check(photo.files.length === 0 && general.required && !screen.filesReady(form, true), 'Quitar última foto del reactivo restaura requisito general y validación');
photo.files = [a];
photo.trigger('change');
second.nodes[1].val('ok').trigger('change');
check(photo.disabled && !photo.files.length && photoBlock.classes.has('d-none') && !photoBlock.nodes[3].nodes.length && general.required
    && screen.filesReady(form, true), 'Cambiar a OK descarta fotos negativas y mantiene reglas vigentes');
const answers = screen.answers(checklist);
check(answers.length === 2 && answers[0].clave === 'defensa' && answers[1].valor === 'ok', 'Se conservan claves, respuestas y omisión de opcionales vacíos');
screen.clearInspectionPreviews();
check(!previews.nodes.length && screen.inspectionPhotoUrls.size === 0 && revoked.length === sequence, 'Limpieza libera todas las URL locales');

screen.checklists.inspeccion_inicial = items;
screen.renderChecklist(checklist, 'inspeccion_inicial', items);
check(checklist.nodes.every(row => row.nodes.length === 3) && general.required, 'Checklist legado conserva ausencia de fotos por reactivo y foto general obligatoria');
console.log(`OK: captura de inspección, ${checks} comprobaciones; sin HTTP.`);
