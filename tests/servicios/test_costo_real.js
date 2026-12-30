'use strict';

const assert = require('node:assert/strict');
const indicator = require('../../Assets/js/modulos/servicios/indicadores/index.js');

let checks = 0;
function check(condition, message) {
    assert.ok(condition, message);
    ++checks;
}

const filters = {
    desde: '2026-01-01', hasta: '2026-12-31', planta: '56', tipo: 'pintura',
    modelo: 'modelo:Modelo A & B', canceladas: true, rubros: ['materiales', 'servicios_externos']
};
check(indicator.validate(filters) === '', 'Doce meses inclusivos');
check(indicator.validate({...filters, hasta: '2027-01-01'}), 'Rechaza un día adicional');
check(indicator.validate({...filters, desde: '2026-12-31', hasta: '2026-01-01'}), 'Rango invertido');
check(indicator.validate({...filters, desde: ''}), 'Fecha obligatoria');
check(indicator.validate({...filters, desde: '2026-02-30'}), 'Fecha inexistente');
check(indicator.validate({...filters, hasta: '2026-99-99'}), 'Mes inválido');
check(indicator.validate({...filters, rubros: []}), 'Al menos un rubro');
check(!indicator.validate({...filters, desde: '2024-02-29', hasta: '2025-02-28'}), 'Aniversario bisiesto');
check(indicator.validate({...filters, desde: '2024-02-29', hasta: '2025-03-01'}), 'Exceso bisiesto');
check(indicator.month(new Date('2026-01-01T02:00:00Z')).desde === '2025-12-01', 'Mes de México');
check(indicator.month(new Date('2024-02-10T12:00:00Z')).hasta === '2024-02-29', 'Fin del mes');
check(indicator.money('1234.50') === '$1,234.50', 'Importes');

const params = indicator.params(filters, 'tipo_servicio', 2);
check(params.getAll('rubros[]').join(',') === filters.rubros.join(','), 'Rubros repetidos');
check(params.get('plantaid') === '56' && params.get('tipo_servicio') === 'pintura', 'Planta y tipo');
check(params.get('modelo') === 'Modelo A & B' && !params.has('sin_modelo'), 'Modelo con caracteres especiales');
check(params.get('agrupar') === 'tipo_servicio' && params.get('pagina') === '2'
    && params.get('limite') === '50', 'Agrupación y página');
const excel = indicator.params(filters);
for (const key of ['agrupar', 'pagina', 'limite']) params.delete(key);
check(excel.toString() === params.toString(), 'Excel conserva filtros sin paginar');
const missing = indicator.params({...filters, planta: '', tipo: '', modelo: 'sin', canceladas: false});
check(missing.get('sin_modelo') === '1' && !missing.has('modelo'), 'Sin modelo');
check(!missing.has('plantaid') && !missing.has('tipo_servicio') && missing.get('incluir_canceladas') === '0',
    'Filtros opcionales y canceladas');
check(indicator.params({...filters, modelo: 'modelo:sin'}).get('modelo') === 'sin', 'Modelo literal sin');

const controls = new Map();
global.$ = selector => {
    if (!controls.has(selector)) {
        controls.set(selector, {
            options: [],
            prop(key, value) { this[key] = value; return this; },
            append(option) { this.options.push({...option}); return this; },
            val(value) {
                if (value === undefined) return this.value;
                this.value = value;
                return this;
            },
            text(value) { this.label = value; return this; }
        });
    }
    return controls.get(selector);
};
const catalog = {
    plantas: [{id: 56, nombre: 'Planta Norte'}, {id: 57, nombre: 'Planta Sur'}],
    planta_fija: null, tipos: [], modelos: [], rubros: filters.rubros
};
indicator.catalogs(catalog);
const labor = $('[name="rubros"][value="mano_obra"]');
check(labor.disabled && !labor.checked && !$('#cr-tarifas').hidden, 'Mano de obra sin permiso');
check($('[name="rubros"][value="materiales"]').checked && $('[name="rubros"][value="servicios_externos"]').checked,
    'Rubros permitidos marcados');
check(!$('#cr-planta').disabled && $('#cr-planta').options[0].value === ''
    && $('#cr-planta').options[1].label === 'Planta Norte', 'Planta opcional con nombre');
controls.clear();
indicator.catalogs({...catalog, planta_fija: 56, plantas: [catalog.plantas[0]], rubros: [...filters.rubros, 'mano_obra']});
check($('#cr-planta').disabled && $('#cr-planta').val() === '56', 'Planta fija');
check(!$('[name="rubros"][value="mano_obra"]').disabled && $('[name="rubros"][value="mano_obra"]').checked
    && $('#cr-tarifas').hidden, 'Mano de obra autorizada');

async function requests() {
    global.Sys_Core = {Auth: {getCookie: () => ''}};
    indicator.api = '/api/v1/service-indicators/real-cost';
    const data = {total: '350.00', ot: 2, filas: [{idorden: 1}]};
    global.fetch = async () => Response.json({status: 'success', code: 200, message: 'Operación exitosa', data});
    assert.deepEqual(await indicator.request('?' + indicator.params(filters, 'ot', 1)), data);
    ++checks;

    const type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    const bytes = Uint8Array.of(80, 75, 3, 4);
    global.fetch = async url => {
        assert.equal(url, indicator.api + '/excel?' + indicator.params(filters));
        return new Response(bytes, {headers: {'Content-Type': type}});
    };
    const blob = await indicator.request('/excel?' + indicator.params(filters), true);
    check(blob instanceof Blob && blob.type === type && blob.size === bytes.length, 'Descarga Excel como Blob');

    for (const code of [403, 422]) {
        global.fetch = async () => ({
            status: code, ok: false, json: async () => ({message: 'Mensaje del servidor', errors: {hasta: 'Detalle'}})
        });
        await assert.rejects(indicator.request(''), /Mensaje del servidor Detalle/);
        ++checks;
    }
    console.log(`OK: costo real JS, ${checks} comprobaciones; sin HTTP.`);
}
requests().catch(error => { console.error(error); process.exitCode = 1; });
