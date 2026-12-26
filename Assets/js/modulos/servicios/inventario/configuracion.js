const SrvInventarioConfiguracion = {
    sections: {
        warehouses: {title: 'Almacenes', singular: 'almacén', id: 'idalmacen', name: 'nombre', references: ['plants', 'supplies']},
        supplies: {title: 'Insumos', singular: 'insumo', id: 'idinsumo', name: 'descripcion', references: ['units']},
        units: {title: 'Unidades', singular: 'unidad', id: 'idunidad', name: 'nombre', references: []},
        'consumption-centers': {title: 'Centros de consumo', singular: 'centro de consumo', id: 'idcentro', name: 'nombre', references: ['plants']},
        reasons: {title: 'Motivos', singular: 'motivo', id: 'idmotivo', name: 'nombre', references: []},
        parameters: {title: '% de variación', singular: 'porcentaje de variación', id: 'clave', name: 'clave', references: []}
    },
    reasonTypes: ['ajuste_positivo', 'ajuste_negativo', 'devolucion_proveedor'],
    section: 'warehouses',
    rows: [],
    selected: null,
    children: [],
    references: {},
    loadSequence: 0,
    childSequence: 0,
    cancelUserSearch: null,
    editing: null,
    saving: false,
    init() {
        $('#inv-config-tabs').on('click', '[data-section]', e => this.switchSection($(e.currentTarget).data('section')));
        $('#inv-config-tabs').on('keydown', '[data-section]', e => {
            const tabs = $('#inv-config-tabs [data-section]').toArray();
            const index = tabs.indexOf(e.currentTarget);
            const next = {ArrowLeft: (index + tabs.length - 1) % tabs.length, ArrowRight: (index + 1) % tabs.length, Home: 0, End: tabs.length - 1}[e.key];
            if (next === undefined) return;
            e.preventDefault();
            tabs[next].focus();
            this.switchSection($(tabs[next]).data('section'));
        });
        $('#inv-config-search').on('input', () => this.renderList());
        $('#inv-config-child-search').on('input', () => this.renderChildren());
        $('#inv-config-new').on('click', () => this.openRecord());
        $('#inv-config-child-new').on('click', () => this.openChild());
        $('#inv-config-form').on('submit', e => { e.preventDefault(); this.save(); });
        $('#inv-config-modal').on('hide.bs.modal', e => { if (this.saving) e.preventDefault(); });
        $('#inv-config-modal').on('hidden.bs.modal', () => {
            this.cancelUserSearch?.();
            this.cancelUserSearch = null;
            this.editing = null;
        });
        SrvInventario.onTab('configuracion', () => this.load());
    },
    get meta() { return this.sections[this.section]; },
    get record() { return this.rows.find(row => String(row[this.meta.id]) === String(this.selected)); },
    get modal() { return bootstrap.Modal.getOrCreateInstance(document.getElementById('inv-config-modal')); },
    can(permission) { return SrvInventario.can(permission); },
    active(row) { return SrvInventario.active(row); },
    switchSection(section) {
        if (!this.sections[section] || this.section === section) return;
        this.section = section;
        this.selected = null;
        $('#inv-config-tabs [data-section]').each(function () {
            const active = $(this).data('section') === section;
            $(this).toggleClass('active', active).attr({'aria-selected': String(active), tabindex: active ? 0 : -1});
        });
        $('#inv-config-panel').attr('aria-labelledby', `inv-config-tab-${section}`);
        $('#inv-config-search, #inv-config-child-search').val('');
        this.load();
    },
    async load(preferred = this.selected) {
        const sequence = ++this.loadSequence;
        ++this.childSequence;
        const section = this.section;
        const meta = this.meta;
        this.rows = [];
        this.selected = null;
        this.children = [];
        $('#inv-config-list-title').text(meta.title);
        $('#inv-config-new').addClass('d-none');
        $('#inv-config-status').text('Cargando catálogos…');
        this.renderList();
        this.renderDetail();
        const plant = $('#inv-tabs').attr('data-planta-alcance');
        const results = await Promise.all([
            SrvInventario.request(`/${section}`),
            ...meta.references.map(ref => ref === 'plants'
                ? SrvInventario.request(`/api/v1/catalogs/plants${plant ? `?plantaid=${encodeURIComponent(plant)}` : ''}`, {external: true})
                : SrvInventario.request(`/${ref}`))
        ]);
        if (sequence !== this.loadSequence) return;
        if (results.some(result => !Array.isArray(result))) {
            $('#inv-config-status').text('No se pudieron cargar los catálogos. Selecciona otra pestaña y vuelve para reintentar.');
            return;
        }
        this.rows = section === 'parameters'
            ? results[0].filter(row => row.clave === 'SRV_ALMACEN_VARIACION_PCT') : results[0];
        meta.references.forEach((ref, i) => {
            this.references[ref] = ref === 'plants' && plant
                ? results[i + 1].filter(row => String(row.idplanta) === plant) : results[i + 1];
        });
        $('#inv-config-new').text(`Nuevo ${meta.singular}`).toggleClass('d-none', section === 'parameters' || !this.can('w'));
        if (section === 'units') $('#inv-config-new').text('Nueva unidad');
        $('#inv-config-status').text(`${this.rows.length} registro(s)`);
        const initial = this.rows.find(row => String(row[meta.id]) === String(preferred)) || this.rows[0];
        if (initial) this.select(initial);
        else this.renderList();
    },
    name(row) {
        return this.section === 'parameters' ? '% de variación general' : row[this.meta.name];
    },
    matches(text, query) {
        return String(text ?? '').toLocaleLowerCase().includes(query.trim().toLocaleLowerCase());
    },
    reasonBadge(row) {
        const tone = row.aplica_a === 'ajuste_positivo' ? 'srv-chip-hecho' : 'srv-chip-cancelado';
        return $('<span>', {class: `srv-chip ${tone}`}).text(SrvInventario.movementLabel(row.aplica_a));
    },
    renderList() {
        const reasons = this.section === 'reasons';
        const query = $('#inv-config-search').attr('placeholder', reasons ? 'Nombre o tipo de movimiento' : 'Clave o nombre').val() || '';
        const $list = $('#inv-config-list').empty();
        const rows = this.rows.filter(row => this.matches(reasons
            ? `${this.name(row)} ${SrvInventario.movementLabel(row.aplica_a)}`
            : `${row.clave} ${this.name(row)} ${row.responsable ?? ''}`, query));
        const groups = reasons ? [
            ['Entradas (+)', rows.filter(row => row.aplica_a === 'ajuste_positivo')],
            ['Salidas (−)', rows.filter(row => row.aplica_a !== 'ajuste_positivo')]
        ] : [[null, rows]];
        groups.forEach(([title, items]) => {
            if (!items.length) return;
            if (title) $list.append($('<h3>', {class: 'srv-captura-titulo px-3 pt-3 mb-1'}).text(title));
            items.forEach(row => {
                const active = String(row[this.meta.id]) === String(this.selected);
                const $button = $('<button>', {type: 'button', class: `list-group-item list-group-item-action ${active ? 'active' : ''}`, 'aria-pressed': String(active)});
                const $heading = $('<div>', {class: 'd-flex align-items-center justify-content-between gap-2'}).append($('<span>', {class: 'srv-tipo-nombre fw-semibold'}).text(this.name(row)));
                if (this.section !== 'parameters') $heading.append(SrvInventario.chip(row));
                $button.append($heading);
                if (reasons) $button.append(this.reasonBadge(row));
                else {
                    if (this.section === 'warehouses') $button.append($('<div>', {class: 'srv-tenue'}).text(`Responsable: ${row.responsable ?? '—'}`));
                    $button.append($('<div>', {class: 'srv-tenue'}).text(this.section === 'parameters' ? `${row.valor} %` : row.clave));
                }
                $button.on('click', () => this.select(row));
                $list.append($button);
            });
        });
        if (!rows.length) $list.append($('<p>', {class: 'srv-tenue p-3 mb-0'}).text('Sin registros para mostrar.'));
    },
    select(row) {
        this.selected = row[this.meta.id];
        this.children = [];
        ++this.childSequence;
        $('#inv-config-child-search').val('');
        this.renderList();
        this.renderDetail();
        if (['warehouses', 'supplies'].includes(this.section)) this.loadChildren();
    },
    lookup(ref, id) {
        const rows = this.references[ref] || [];
        const key = {plants: 'idplanta', units: 'idunidad', supplies: 'idinsumo'}[ref];
        return rows.find(row => String(row[key]) === String(id));
    },
    referenceName(ref, id) {
        const row = this.lookup(ref, id);
        if (!row) return `ID ${id}`;
        if (ref === 'plants') return row.nombre_planta;
        return `${row.clave} · ${row.nombre ?? row.descripcion}`;
    },
    renderDetail() {
        const row = this.record;
        $('#inv-config-detail').toggleClass('d-none', !row);
        $('#inv-config-empty').toggleClass('d-none', !!row);
        $('#inv-config-children').addClass('d-none');
        if (!row) return;
        const section = this.section;
        $('#inv-config-name').empty().append($('<span>').text(this.name(row)));
        if (section !== 'parameters') $('#inv-config-name').append(SrvInventario.chip(row));
        $('#inv-config-key').text(section === 'reasons' ? '' : row.clave).toggleClass('d-none', section === 'reasons');
        const $actions = $('#inv-config-actions').empty();
        if (section !== 'reasons' && this.can('u')) $actions.append(SrvInventario.button('Editar', () => this.openRecord(row)));
        if (section !== 'parameters' && this.can('d')) $actions.append(this.statusButton(`/${section}/${row[this.meta.id]}/status`, row, this.name(row)));
        const fields = [];
        if (['warehouses', 'consumption-centers'].includes(section)) fields.push(['Planta', this.referenceName('plants', row.plantaid)]);
        if (section === 'warehouses') fields.push(['Responsable', row.responsable ?? '—']);
        if (section === 'supplies') fields.push(['Unidad base', this.referenceName('units', row.idunidad)], ['% de variación', row.variacion_pct ?? 'Hereda porcentaje general']);
        if (section === 'units') fields.push(['Decimales', row.decimales]);
        if (section === 'parameters') fields.push(['Porcentaje general', `${row.valor} %`]);
        const $data = $('#inv-config-data').empty();
        if (section === 'reasons') {
            $data.append($('<dt>').text('Tipo de movimiento'), $('<dd>', {class: 'd-block'}).append(this.reasonBadge(row)),
                $('<dt>').text('Requiere comentario'), $('<dd>', {class: 'd-block text-body fw-semibold'}).text(Number(row.requiere_texto) === 1 ? 'Sí' : 'No'));
            return;
        }
        fields.forEach(([label, value]) => $data.append($('<dt>').text(label), $('<dd>').text(value ?? '—')));
    },
    async loadChildren() {
        const row = this.record;
        if (!row) return;
        const sequence = ++this.childSequence;
        const warehouse = this.section === 'warehouses';
        const path = warehouse ? 'levels' : 'conversions';
        const columns = warehouse ? ['Insumo', 'Mínimo', 'Reorden', 'Máximo', 'Acciones'] : ['Unidad alterna', 'Factor a base', 'Estado', 'Acciones'];
        $('#inv-config-children').removeClass('d-none');
        $('#inv-config-child-title').text(warehouse ? 'Niveles por insumo' : 'Conversiones de unidad');
        $('#inv-config-child-new').text(warehouse ? 'Configurar nivel' : 'Nueva conversión').addClass('d-none');
        $('#inv-config-child-head').empty().append($('<tr>').append(columns.map(label => $('<th>').text(label))));
        this.childMessage('Cargando…', columns.length);
        const data = await SrvInventario.request(`/${this.section}/${row[this.meta.id]}/${path}`);
        if (sequence !== this.childSequence) return;
        if (!Array.isArray(data)) {
            this.childMessage('No se pudo cargar el detalle.', columns.length);
            return;
        }
        this.children = data;
        $('#inv-config-child-new').toggleClass('d-none', !this.active(row) || !this.can(warehouse ? 'u' : 'w'));
        this.renderChildren();
    },
    childMessage(text, columns) {
        $('#inv-config-child-body').empty().append($('<tr>').append($('<td>', {colspan: columns, class: 'srv-tenue'}).text(text)));
    },
    renderChildren() {
        const parent = this.record;
        if (!parent || !['warehouses', 'supplies'].includes(this.section)) return;
        const warehouse = this.section === 'warehouses';
        const query = $('#inv-config-child-search').val() || '';
        const $body = $('#inv-config-child-body').empty();
        this.children.forEach(row => {
            const label = warehouse ? this.referenceName('supplies', row.idinsumo) : this.referenceName('units', row.idunidad);
            if (!this.matches(label, query)) return;
            const $row = $('<tr>', {class: !warehouse && !this.active(row) ? 'srv-fila-inactiva' : ''});
            const values = warehouse ? [label, row.minimo, row.punto_reorden, row.maximo ?? 'Sin máximo'] : [label, row.factor];
            values.forEach(value => $row.append($('<td>').text(value)));
            if (!warehouse) $row.append($('<td>').append(SrvInventario.chip(row)));
            const $actions = $('<td>');
            if (this.active(parent) && this.can('u')) $actions.append(SrvInventario.button('Editar', () => this.openChild(row), 'me-1 mb-1'));
            if (!warehouse && this.can('d')) $actions.append(this.statusButton(`/supplies/${parent.idinsumo}/conversions/${row.idunidad}/status`, row, label));
            $body.append($row.append($actions));
        });
        if (!$body.children().length) this.childMessage('Sin registros para mostrar.', warehouse ? 5 : 4);
    },
    statusButton(path, row, name) {
        const active = this.active(row);
        const label = active ? 'Dar de baja' : 'Reactivar';
        return SrvInventario.button(label, async e => {
            if (!this.can('d')) return;
            const section = this.section;
            const $button = $(e.currentTarget).prop('disabled', true);
            const result = await Sys_Core.UI.confirm({title: `¿${label}?`, text: name, confirmText: label});
            if (result.isConfirmed) {
                const data = await SrvInventario.request(path, {method: 'POST', payload: {activo: !active}});
                if (data !== null) {
                    Sys_Core.UI.notify('Operación completada.', 'success');
                    if (this.section === section) this.load();
                }
            }
            $button.prop('disabled', false);
        }, active ? 'srv-btn-peligro' : '');
    },
    field(name, label, value, options = {}) {
        const id = `inv-field-${name}`;
        const $group = $('<div>', {class: 'mb-3'});
        const $label = $('<label>', {for: id, class: 'form-label'}).text(label + (options.optional ? '' : ' *'));
        let $input;
        if (options.choices) {
            $input = $('<select>', {id, name, class: 'form-select'}).append($('<option>', {value: ''}).text('Seleccionar'));
            options.choices.forEach(([key, text]) => $input.append($('<option>', {value: key}).text(text)));
        } else if (options.checkbox) {
            $input = $('<input>', {id, name, type: 'checkbox', class: 'form-check-input ms-2'}).prop('checked', Number(value) === 1);
        } else {
            $input = $('<input>', {id, name, class: 'form-control', type: options.type || 'text'});
            for (const key of ['maxlength', 'min', 'max', 'step']) if (options[key] !== undefined) $input.attr(key, options[key]);
        }
        if (!options.checkbox) $input.val(value ?? '').prop('required', !options.optional);
        $input.prop('disabled', !!options.disabled);
        $group.append($label, $input);
        if (options.checkbox) {
            const $answer = $('<span>', {class: 'ms-2'}).text($input.prop('checked') ? 'Sí' : 'No');
            $input.on('change', () => $answer.text($input.prop('checked') ? 'Sí' : 'No'));
            $group.append($answer);
        }
        if (options.hint) $group.append($('<div>', {class: 'srv-tenue mt-1'}).text(options.hint));
        $('#inv-config-fields').append($group);
        return $input;
    },
    choices(ref, current, excluded = []) {
        const rows = this.references[ref] || [];
        const key = {plants: 'idplanta', units: 'idunidad', supplies: 'idinsumo'}[ref];
        const options = rows.filter(row => (this.active(row) || String(row[key]) === String(current)) && !excluded.includes(String(row[key])))
            .map(row => [row[key], this.referenceName(ref, row[key])]);
        if (current != null && !options.some(([id]) => String(id) === String(current))) options.push([current, this.referenceName(ref, current)]);
        return options;
    },
    userField(current, currentName) {
        const $search = this.field('usuario_q', 'Buscar responsable por nombre', '', {optional: true, hint: 'Escribe al menos dos caracteres.'});
        const $select = this.field('responsableid', 'Responsable', current, {
            choices: current == null ? [] : [[current, currentName ?? 'Usuario no disponible']]
        });
        const $status = $('<div>', {class: 'srv-tenue mb-3', role: 'status', 'aria-live': 'polite'});
        $('#inv-config-fields').append($status);
        this.cancelUserSearch = SrvInventario.bindUserSearch($search, $select, $status);
    },
    openRecord(row = null) {
        if (!this.can(row ? 'u' : 'w') || (row && this.section === 'reasons') || (!row && this.section === 'parameters')) return;
        const section = this.section;
        const value = row || {};
        const verb = row ? 'Editar' : section === 'units' ? 'Nueva' : 'Nuevo';
        this.openForm(`${verb} ${this.meta.singular}`, `/${section}${row ? '/' + encodeURIComponent(row[this.meta.id]) : ''}`, row ? 'PUT' : 'POST');
        if (section === 'parameters') {
            this.field('valor', 'Porcentaje general', value.valor, {type: 'number', min: '0.01', max: '99999.99', step: '0.01', hint: 'Umbral de alerta por variación del costo promedio ponderado.'});
            return;
        }
        const lengths = {warehouses: 30, supplies: 40, units: 20, 'consumption-centers': 30, reasons: 40};
        this.field('clave', section === 'reasons' ? 'Clave interna' : 'Clave', value.clave, {
            maxlength: lengths[section],
            ...(section === 'reasons' ? {hint: 'Identificador del sistema; no se muestra al usuario'} : {})
        });
        if (section === 'supplies') this.field('descripcion', 'Descripción', value.descripcion, {maxlength: 255});
        else this.field('nombre', 'Nombre', value.nombre, {maxlength: section === 'units' ? 80 : 120});
        if (['warehouses', 'consumption-centers'].includes(section)) {
            this.field('plantaid', 'Planta', value.plantaid, {choices: this.choices('plants', value.plantaid), disabled: !!row});
        }
        if (section === 'warehouses') this.userField(value.responsableid, value.responsable);
        if (section === 'supplies') {
            this.field('idunidad', 'Unidad base', value.idunidad, {choices: this.choices('units', value.idunidad)});
            this.field('variacion_pct', '% de variación', value.variacion_pct, {type: 'number', min: '0.01', max: '99999.99', step: '0.01', optional: true, hint: 'Vacío utiliza el porcentaje general.'});
        }
        if (section === 'units') this.field('decimales', 'Decimales', value.decimales ?? 0, {type: 'number', min: 0, max: 4, step: 1});
        if (section === 'reasons') {
            this.field('aplica_a', 'Tipo de movimiento', value.aplica_a, {choices: this.reasonTypes.map(type => [type, SrvInventario.movementLabel(type)])});
            this.field('requiere_texto', 'Requiere comentario', value.requiere_texto, {checkbox: true, optional: true});
        }
    },
    openChild(row = null) {
        const parent = this.record;
        const warehouse = this.section === 'warehouses';
        if (!parent || !this.active(parent) || !this.can(warehouse || row ? 'u' : 'w')) return;
        if (warehouse) {
            this.openForm(row ? 'Editar nivel' : 'Configurar nivel', `/warehouses/${parent.idalmacen}/levels`, 'PUT', 'idinsumo');
            const excluded = row ? [] : this.children.map(child => String(child.idinsumo));
            this.field('idinsumo', 'Insumo', row?.idinsumo, {choices: this.choices('supplies', row?.idinsumo, excluded), disabled: !!row});
            const quantity = {type: 'number', min: '0', max: '9999999999.9999', step: '0.0001'};
            this.field('minimo', 'Mínimo', row?.minimo ?? '0', quantity);
            this.field('punto_reorden', 'Punto de reorden', row?.punto_reorden ?? '0', quantity);
            this.field('maximo', 'Máximo', row?.maximo, {...quantity, optional: true, hint: 'Vacío significa sin máximo.'});
        } else {
            this.openForm(row ? 'Editar conversión' : 'Nueva conversión', `/supplies/${parent.idinsumo}/conversions${row ? '/' + row.idunidad : ''}`, row ? 'PUT' : 'POST');
            const excluded = [String(parent.idunidad), ...this.children.map(child => String(child.idunidad))];
            if (row) this.field('unidad', 'Unidad alterna', this.referenceName('units', row.idunidad), {disabled: true});
            else this.field('idunidad', 'Unidad alterna', null, {choices: this.choices('units', null, excluded)});
            this.field('factor', 'Factor a unidad base', row?.factor, {type: 'number', min: '0.000001', step: '0.000001'});
        }
    },
    openForm(title, path, method, routeField = null) {
        this.editing = {path, method, routeField, section: this.section};
        $('#inv-config-modal-title').text(title);
        $('#inv-config-fields').empty();
        this.modal.show();
    },
    async save() {
        const editing = this.editing;
        if (this.saving || !editing || !this.can(editing.method === 'POST' ? 'w' : 'u')) return;
        this.saving = true;
        const $button = $('#inv-config-form :submit').prop('disabled', true);
        const payload = {};
        $('#inv-config-fields [name]').each(function () {
            const name = this.name;
            if (['usuario_q', 'unidad'].includes(name)) return;
            payload[name] = this.type === 'checkbox' ? this.checked : this.value === '' ? null : this.value;
        });
        let path = editing.path;
        if (editing.routeField) {
            path += `/${encodeURIComponent(payload[editing.routeField])}`;
            delete payload[editing.routeField];
        }
        const result = await SrvInventario.request(path, {method: editing.method, payload});
        this.saving = false;
        $button.prop('disabled', false);
        if (result === null) return;
        Sys_Core.UI.notify('Operación completada.', 'success');
        this.modal.hide();
        if (editing.section === this.section) {
            const key = result[this.meta.id];
            this.load(key ?? this.selected);
        }
    }
};

$(function () { SrvInventarioConfiguracion.init(); });
