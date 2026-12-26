// Prueba del visor y sus eventos con dobles de jQuery y Bootstrap, sin HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Element {
    constructor(tag, attrs = {}) {
        this.tag = tag;
        this.attrs = {...attrs};
        this.nodes = [];
        this.events = {};
        this.classes = new Set((attrs.class || '').split(' '));
        this[0] = this;
    }
    attr(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
    prop(key, value) { return this.attr(key, value); }
    text(value) { if (value === undefined) return this.content; this.content = value; return this; }
    append(...nodes) { this.nodes.push(...nodes); return this; }
    empty() { this.nodes = []; return this; }
    first() { return this; }
    on(event, handler) { this.events[event] = handler; return this; }
    addClass(value) { this.classes.add(value); return this; }
    removeClass(value) { this.classes.delete(value); return this; }
    toggleClass(value, enabled) { return enabled ? this.addClass(value) : this.removeClass(value); }
    focus() { this.focused = true; }
}

const root = new Element('.srv-modulo');
let modalNode;
let visible = false;
let instances = 0;
const env = vm.createContext({
    $: (tag, attrs) => tag === '.srv-modulo' ? root : new Element(tag, attrs),
    bootstrap: {Modal: {getOrCreateInstance(node) {
        modalNode = node;
        instances++;
        return {
            show() { visible = true; },
            hide() { visible = false; modalNode.events['hidden.bs.modal'](); }
        };
    }}}
});
vm.runInContext(fs.readFileSync(path.resolve(__dirname, '../../Assets/js/modulos/servicios/fechas.js'), 'utf8'), env);
vm.runInContext(fs.readFileSync(path.resolve(__dirname, '../../Assets/js/modulos/servicios/visor.js'), 'utf8'), env);
const viewer = vm.runInContext('SrvVisor', env);
let checks = 0;
const check = (condition, message) => { assert.ok(condition, message); checks++; };
const urlFor = file => `/mrp/api/v1/service-orders/evidences/${file.idevidencia}/file`;
const first = {idevidencia: 1, mime: 'image/jpeg', nombre_original: '<img src=x onerror=alert(1)>.jpg', created_at: '2026-12-22 18:00:00', usuario: '<b>Operador</b>'};
const pdf = {idevidencia: 2, mime: 'application/pdf', nombre_original: 'Factura.pdf'};
const second = {idevidencia: 3, mime: 'image/webp', nombre_original: 'Foto.webp'};
const group = [first, pdf, second];
const click = link => {
    let prevented = false;
    link.events.click({currentTarget: link, preventDefault() { prevented = true; }});
    return prevented;
};
const key = value => {
    let prevented = false;
    modalNode.events.keydown({key: value, preventDefault() { prevented = true; }, stopImmediatePropagation() {}});
    return prevented;
};

const pdfLink = viewer.link(pdf, group, urlFor, pdf.nombre_original);
check(pdfLink.attr('target') === '_blank' && pdfLink.attr('href') === urlFor(pdf) && !pdfLink.events.click && !visible, 'PDF conserva su enlace original');
const firstLink = viewer.link(first, group, urlFor, first.nombre_original);
check(firstLink.attr('target') === undefined && click(firstLink) && visible && root.nodes.length === 1, 'La imagen abre modal en lugar de pestaña');
check(viewer.$title.text() === first.nombre_original && viewer.$title.nodes.length === 0, 'Nombre con marcado se muestra como texto literal');
check(viewer.$meta.text() === '22/12/2026 12:00 · ' + first.usuario && viewer.$meta.nodes.length === 0, 'Fecha y usuario se muestran como texto');
check(viewer.$image.attr('src') === urlFor(first) && viewer.$download.attr('href') === urlFor(first)
    && viewer.$download.attr('download') === first.nombre_original, 'Imagen y descarga utilizan el mismo endpoint autorizado');
check(viewer.$status.text() === 'Cargando imagen…' && viewer.$image.classes.has('d-none'), 'Indicador de carga');
check(viewer.$position.text() === '1 / 2' && viewer.$previous.prop('disabled') && !viewer.$next.prop('disabled'), 'Navegación omite el PDF');
const oldImage = viewer.$image;
viewer.$next.events.click();
check(viewer.index === 1 && viewer.$image.attr('src') === urlFor(second) && viewer.$next.prop('disabled'), 'Siguiente muestra segunda imagen');
oldImage.events.error();
check(viewer.$status.text() === 'Cargando imagen…', 'Error atrasado no reemplaza estado actual');
viewer.$image.events.error();
check(viewer.$status.text() === 'No se pudo cargar la imagen.' && viewer.$image.classes.has('d-none'), 'Error visible al cargar imagen');
check(key('ArrowLeft') && viewer.index === 0, 'Flecha izquierda muestra imagen anterior');
viewer.$image.events.load();
check(viewer.$status.text() === '' && !viewer.$image.classes.has('d-none'), 'Carga correcta muestra imagen');
check(key('ArrowRight') && viewer.index === 1, 'Flecha derecha muestra imagen siguiente');
viewer.$previous.events.click();
check(viewer.index === 0, 'Anterior funciona con botón');
check(key('Escape') && !visible && firstLink.focused && viewer.$canvas.nodes.length === 0, 'Esc cierra y devuelve el foco');

const only = {idevidencia: 4, mime: 'image/png', nombre_original: 'Única.png'};
const onlyLink = viewer.link(only, [only], urlFor, only.nombre_original);
click(onlyLink);
check(visible && instances === 1 && root.nodes.length === 1, 'Reutiliza una sola instancia del modal');
check(viewer.$previous.classes.has('d-none') && viewer.$next.classes.has('d-none') && viewer.$position.text() === '', 'Una imagen oculta navegación');
check(viewer.$meta.text() === '' && viewer.$download.attr('href') === urlFor(only), 'Limpia metadatos y actualiza descarga al abrir otro grupo');
key('Escape');
console.log(`OK: visor de evidencias, ${checks} comprobaciones; sin HTTP.`);
