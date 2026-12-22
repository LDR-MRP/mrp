// Prueba autónoma del selector compartido, sin navegador ni HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Element {
    constructor(tag = '', attrs = {}) {
        this.tag = tag;
        this.attrs = {...attrs};
        this.nodes = [];
        this.events = {};
        this.store = {};
        this.value = '';
    }
    append(...nodes) { this.nodes.push(...nodes); return this; }
    empty() { this.nodes = []; return this; }
    text(value) { if (value === undefined) return this.attrs.text; this.attrs.text = value; return this; }
    attr(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    val(value) { if (value === undefined) return this.value; this.value = value; return this; }
    prop(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    on(event, callback) { this.events[event] = callback; return this; }
    data(key, value) { if (value === undefined) return this.store[key]; this.store[key] = value; return this; }
}

let timerId = 0;
const timers = new Map();
const requests = [];
const env = vm.createContext({
    $: (tag, attrs) => new Element(tag, attrs), URLSearchParams,
    setTimeout(callback, delay) { timers.set(++timerId, {callback, delay}); return timerId; },
    clearTimeout(id) { timers.delete(id); },
    SrvInventarioUtils: {request(url, options) {
        return new Promise(resolve => requests.push({url, options, resolve}));
    }}
});
vm.runInContext(fs.readFileSync(path.resolve(__dirname, '../../Assets/js/modulos/servicios/proveedores.js'), 'utf8'), env);
const providers = vm.runInContext('SrvProveedores', env);
let checks = 0;
const check = (condition, message) => { assert.ok(condition, message); checks++; };
const flush = () => {
    const jobs = [...timers.values()];
    timers.clear();
    jobs.forEach(job => job.callback());
};
const resolve = async (request, rows) => { request.resolve(rows); await new Promise(done => setImmediate(done)); };

(async () => {
    const root = new Element();
    const selected = [];
    const otUrl = '/api/v1/service-orders/42/providers';
    const warehouseUrl = '/api/v1/service-inventory/warehouses/12/providers';
    const picker = providers.create(root, {url: otUrl, placeholder: 'Proveedor pendiente', onChange: row => selected.push(row)});
    const search = root.nodes[0].nodes[1];
    const select = root.nodes[1].nodes[1];
    const status = root.nodes[2];
    const first = {id: '18446744073709551615', razon_social: '<b>Razón social</b>', nombre_comercial: 'Comercial', rfc: 'XAXX010101000'};
    const second = {id: '18446744073709551614', razon_social: 'Otra', nombre_comercial: 'Otra comercial', rfc: 'XAXX010101000'};

    check(select.attrs.name === 'idproveedor_mrp' && search.attrs.maxlength === 100 && picker.value() === null, 'Campo MRP y límite de búsqueda');
    search.events.focus();
    check(requests.length === 1 && requests[0].url === `${otUrl}?q=` && requests[0].options.external, 'Enfocar sin texto consulta frecuentes de OT');
    await resolve(requests[0], [first, second]);
    check(status.text() === 'Proveedores frecuentes' && select.nodes.length === 3 && select.attr('size') === 3, 'Lista de frecuentes visible al enfocar');
    check(select.nodes[1].attrs.value === first.id && select.nodes[2].attrs.value === second.id
        && select.nodes[1].text() === '<b>Razón social</b> · Comercial · XAXX010101000', 'IDs distintos completos y etiquetas tratadas como texto');
    select.val(first.id).events.change();
    check(picker.value() === first.id && typeof picker.value() === 'string' && selected[0].id === first.id, 'Selección conserva unsigned como texto');
    search.val('a').events.input();
    flush();
    check(requests.length === 1 && status.text() === 'Escribe al menos dos caracteres.' && picker.value() === first.id, 'Un carácter no consulta y conserva selección');

    search.val('ab').events.input();
    search.val('abc').events.input();
    check(timers.size === 1 && [...timers.values()][0].delay === 300, 'Debounce cancela la búsqueda intermedia');
    flush();
    check(requests.length === 2 && requests[1].url === `${otUrl}?q=abc`, 'Busca a partir de dos caracteres');
    search.val('xy').events.input();
    flush();
    check(requests.length === 3 && requests[2].url === `${otUrl}?q=xy`, 'Nueva búsqueda mientras hay una anterior pendiente');
    await resolve(requests[2], [second]);
    check(select.nodes.some(row => row.attrs.value === second.id) && picker.value() === first.id, 'Resultado más reciente y selección anterior');
    await resolve(requests[1], [{id: '1', razon_social: 'Viejo'}]);
    check(!select.nodes.some(row => row.attrs.value === '1') && status.text() === '1 resultado(s)', 'Respuesta anterior descartada');

    select.val('').events.change();
    search.val('sin resultados').events.input();
    flush();
    await resolve(requests.at(-1), []);
    check(status.text() === 'Solicita el alta en el módulo de Proveedores' && picker.value() === null && select.attr('size') === 1, 'Mensaje exacto sin resultados');
    search.val('').events.input();
    flush();
    check(requests.at(-1).url === `${otUrl}?q=`, 'Borrar búsqueda vuelve a frecuentes');
    await resolve(requests.at(-1), [first]);
    select.val(first.id).events.change();

    search.val('nuevo').events.input();
    flush();
    const oldContext = requests.at(-1);
    picker.setUrl(warehouseUrl);
    check(picker.value() === null && search.val() === '' && select.nodes.length === 1, 'Cambio de almacén limpia la selección y lista');
    search.events.focus();
    const warehouseRequest = requests.at(-1);
    check(warehouseRequest.url === `${warehouseUrl}?q=`, 'Frecuentes del contexto nuevo de almacén');
    await resolve(oldContext, [first]);
    check(select.nodes.length === 1, 'Respuesta del contexto anterior descartada');
    await resolve(warehouseRequest, [second]);
    check(select.nodes[1].attrs.value === second.id, 'Resultados del almacén nuevo');
    select.val(second.id).events.change();
    search.val('pendiente').events.input();
    flush();
    const disabledRequest = requests.at(-1);
    picker.setEnabled(false);
    await resolve(disabledRequest, [first]);
    check(picker.value() === second.id && select.nodes.length === 2 && status.text() === '', 'Deshabilitar cancela la respuesta y conserva únicamente selección');
    picker.setEnabled(true);
    search.events.focus();
    check(requests.at(-1).url === `${warehouseUrl}?q=`, 'Reactivar permite consultar frecuentes de nuevo');
    await resolve(requests.at(-1), [second]);

    picker.setUrl('');
    const count = requests.length;
    search.events.focus();
    check(search.prop('disabled') && select.prop('disabled') && requests.length === count, 'Sin almacén deshabilita el selector y evita consultas');
    check(providers.id('18446744073709551616') === null && providers.id(12) === null && providers.id('0') === null, 'No admite ID fuera de rango ni numérico');

    process.stdout.write(`OK: buscador de proveedores MRP, ${checks} comprobaciones; sin HTTP.\n`);
})().catch(error => { process.stderr.write(`${error.stack}\n`); process.exitCode = 1; });
