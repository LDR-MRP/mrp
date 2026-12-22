const SrvCatalogos = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-catalogs`,
    types: [],
    providerTypes: [],
    providers: [],
    selectedProviderType: null,
    providerSequence: 0,
    detail: null,
    selected: null,
    editing: null,
    typesSequence: 0,
    detailSequence: 0,
    // path: segmento de la API; pk: llave en el detalle; text: campo que identifica el registro.
    // Los dos checklists comparten modal (form) y ruta; checklist es el valor que se envía al crear.
    sections: {
        tipo_proveedor: {path: 'provider-types', pk: 'idtipo_proveedor', text: 'nombre', title: 'tipo de proveedor', standalone: true},
        proveedor: {path: 'providers', pk: 'idproveedor', text: 'razon_social', title: 'proveedor', standalone: true},
        tipo: {path: 'types', pk: 'idtipo_servicio', text: 'nombre', title: 'tipo de servicio'},
        campo: {path: 'fields', pk: 'idcampo', text: 'etiqueta', title: 'campo técnico', list: 'campos'},
        reactivo_inicial: {path: 'checklist', pk: 'idreactivo', text: 'descripcion', title: 'reactivo de inspección inicial', list: 'checklist_inicial', form: 'reactivo', checklist: 'inicial'},
        reactivo: {path: 'checklist', pk: 'idreactivo', text: 'descripcion', title: 'reactivo de inspección final', list: 'checklist', form: 'reactivo', checklist: 'calidad'}
    },
    // Nombre visible de cada valor de checklists_faltantes.
    checklistNames: {inicial: 'checklist de inspección inicial', calidad: 'checklist de inspección final'},
    init() {
        Sys_Core.Auth.validateSession();
        this.installSafeResponses();
        this.bind();
        this.restoreTab();
        this.loadTypes();
        this.loadProviders();
    },
    // Igual que en ordenes/show.js: los mensajes remotos se insertan como texto, nunca como HTML.
    installSafeResponses() {
        $.ajaxPrefilter(options => {
            if (!options.url.startsWith(`${this.api}/`)) return;
            const success = options.success;
            options.success = (res, status, xhr) => {
                if (res.status !== 'success' && res.status !== true) {
                    this.showError({status: res.code || 422, responseJSON: res});
                    return;
                }
                if (success) success({...res, message: 'Operación completada.'}, status, xhr);
            };
            options.error = xhr => {
                if (xhr.status === 401) {
                    Sys_Core.Net.handleError({status: 401, responseJSON: {message: 'La sesión ha expirado.'}});
                    return;
                }
                this.showError(xhr);
                // Otro usuario pudo cambiar el catálogo: refresca la pantalla sin tocar el modal abierto.
                if (xhr.status === 409) {
                    this.loadTypes();
                    this.loadProviders();
                }
            };
        });
    },
    showError(xhr) {
        const res = xhr.responseJSON || {};
        const $body = $('<div>').append($('<p>', {text: res.message || 'No se pudo completar la solicitud.'}));
        const addErrors = (value, path) => {
            if (value && typeof value === 'object') {
                Object.entries(value).forEach(([key, item]) => addErrors(item, path ? `${path}.${key}` : key));
            } else if (value != null) {
                $body.append($('<p>', {class: 'mb-1', text: `${path}: ${value}`}));
            }
        };
        addErrors(res.errors, '');
        const title = {403: 'Acceso restringido', 409: 'Conflicto', 422: 'Datos inválidos'}[xhr.status] ?? 'Error de solicitud';
        Sys_Core.UI.alert(title, $body[0], 'warning');
    },
    restoreTab() {
        const tab = location.hash === '#proveedores' ? 'proveedores' : 'servicios';
        const button = document.getElementById(`cat-tab-${tab}`);
        bootstrap.Tab.getOrCreateInstance(button).show();
        if (location.hash !== `#${tab}`) history.replaceState(null, '', `#${tab}`);
    },
    bind() {
        $('#cat-tabs-principales').on('shown.bs.tab', '[data-catalogo]', e => {
            const hash = `#${$(e.target).attr('data-catalogo')}`;
            if (location.hash !== hash) location.hash = hash;
        });
        $(window).on('hashchange', () => this.restoreTab());
        $('#cat-tipos-proveedor').on('click', '[data-tipo-proveedor]', e => {
            this.selectProviderType(Number($(e.currentTarget).attr('data-tipo-proveedor')));
        });
        $('#cat-buscar-proveedor').on('input', () => this.renderProviders());
        $('#cat-tipos').on('click', '[data-tipo]', e => this.loadDetail(Number($(e.currentTarget).attr('data-tipo'))));
        $('#srv-catalogos').on('click', '[data-nuevo]', e => this.openForm($(e.currentTarget).attr('data-nuevo')));
        $('#srv-catalogos').on('click', '[data-editar]', e => this.openForm($(e.currentTarget).attr('data-editar'), $(e.currentTarget).data('row')));
        $('#srv-catalogos').on('click', '[data-estado]', e => this.toggle($(e.currentTarget)));
        $('#proveedor-rfc').on('input', e => { e.target.value = e.target.value.toUpperCase(); });
        $('#campo-tipo-dato').on('change', () => this.updateOptions());
        $('#agregar-opcion').on('click', () => this.optionRow({}).find('input').trigger('focus'));
        $('#campo-opciones').on('click', '[data-opcion]', e => this.optionAction($(e.currentTarget)));
        $('.form-catalogo').on('submit', e => { e.preventDefault(); this.save($(e.currentTarget)); });
    },
    loadTypes() {
        const sequence = ++this.typesSequence;
        let loaded = false;
        Sys_Core.Net.get({url: `${this.api}/types`, onSuccess: res => {
            if (sequence !== this.typesSequence) return;
            loaded = true;
            this.types = res.data || [];
            this.renderTypes();
            $('#cat-carga').text(this.types.length ? '' : 'No hay tipos de servicio.');
            const id = this.selected ?? this.types[0]?.idtipo_servicio;
            if (id) this.loadDetail(id);
        }, onComplete: () => {
            if (sequence === this.typesSequence && !loaded) $('#cat-carga').text('No se pudieron cargar los catálogos. Recarga la página para reintentar.');
        }});
    },
    loadProviders() {
        const sequence = ++this.providerSequence;
        let loaded = false;
        const failed = () => {
            if (sequence !== this.providerSequence || loaded) return;
            $('#cat-carga-proveedores').text('No se pudieron cargar los catálogos de proveedores. Recarga la página para reintentar.');
            $('#cat-tipos-proveedor').empty();
            $('#cat-detalle-proveedor').addClass('d-none');
        };
        $('#cat-carga-proveedores').text('Cargando proveedores…');
        let loadedTypes = false;
        Sys_Core.Net.get({url: `${this.api}/provider-types`, onSuccess: res => {
            if (sequence !== this.providerSequence) return;
            loadedTypes = true;
            Sys_Core.Net.get({url: `${this.api}/providers`, onSuccess: result => {
                if (sequence !== this.providerSequence) return;
                loaded = true;
                this.providerTypes = res.data || [];
                this.providers = result.data || [];
                $('#cat-carga-proveedores').text(this.providerTypes.length ? '' : 'No hay tipos de proveedor.');
                const current = this.providerTypes.find(type => Number(type.idtipo_proveedor) === this.selectedProviderType);
                this.selectProviderType(current ? this.selectedProviderType : Number(this.providerTypes[0]?.idtipo_proveedor) || null);
            }, onComplete: failed});
        }, onComplete: () => { if (!loadedTypes) failed(); }});
    },
    providerChip(row) {
        return $('<span>', {class: `srv-chip ${row.activo ? 'srv-chip-hecho' : ''}`}).text(row.activo ? 'Activo' : 'Inactivo');
    },
    selectProviderType(id) {
        if (id !== this.selectedProviderType) $('#cat-buscar-proveedor').val('');
        this.selectedProviderType = id;
        const $list = $('#cat-tipos-proveedor').empty();
        const counts = new Map();
        this.providers.filter(row => row.activo).forEach(row => {
            const typeId = Number(row.idtipo_proveedor);
            counts.set(typeId, (counts.get(typeId) || 0) + 1);
        });
        this.providerTypes.forEach(type => {
            const typeId = Number(type.idtipo_proveedor);
            const current = typeId === id;
            $list.append($('<button>', {
                type: 'button', class: `list-group-item list-group-item-action${current ? ' active' : ''}`,
                'data-tipo-proveedor': typeId, 'aria-current': current ? 'true' : null
            }).append(
                $('<span>', {class: 'd-flex flex-wrap justify-content-between align-items-start gap-2'}).append(
                    $('<span>', {class: 'fw-semibold srv-tipo-nombre'}).text(type.nombre), this.providerChip(type)),
                $('<small>', {class: 'srv-tenue'}).text(`Proveedores activos: ${counts.get(typeId) || 0}`)
            ));
        });
        const type = this.providerTypes.find(row => Number(row.idtipo_proveedor) === id);
        $('#cat-detalle-proveedor').toggleClass('d-none', !type);
        if (!type) return;
        $('#cat-nombre-proveedor').text(type.nombre).append(' ', this.providerChip(type));
        $('#cat-datos-proveedor').text(`Clave: ${type.clave} · Orden: ${type.orden}`);
        $('#cat-descripcion-proveedor').text(type.descripcion ?? '');
        $('#cat-acciones-proveedor').empty().append(this.buttons('tipo_proveedor', type));
        $('#cat-nuevo-proveedor').toggleClass('d-none', !type.activo || !this.can('w'));
        this.renderProviders();
    },
    renderProviders() {
        const search = $('#cat-buscar-proveedor').val().trim().toLocaleLowerCase('es');
        const rows = this.providers.filter(row => Number(row.idtipo_proveedor) === this.selectedProviderType);
        const visible = rows.filter(row => [row.razon_social, row.rfc].some(value => String(value ?? '').toLocaleLowerCase('es').includes(search)));
        const $body = $('#cat-proveedor').empty();
        visible.forEach(row => {
            const $row = $('<tr>', {class: row.activo ? '' : 'srv-fila-inactiva'});
            [row.razon_social, row.rfc, row.contacto, row.telefono, row.correo].forEach(text => {
                $row.append($('<td>').text(text ?? '—'));
            });
            $row.append($('<td>').append(this.providerChip(row)), $('<td>').append(this.buttons('proveedor', row)));
            $body.append($row);
        });
        if (!visible.length) $body.append($('<tr>').append($('<td>', {
            colspan: 7, class: 'srv-tenue', text: rows.length ? 'No hay coincidencias.' : 'Sin proveedores.'
        })));
    },
    loadDetail(id) {
        const sequence = ++this.detailSequence;
        Sys_Core.Net.get({url: `${this.api}/types/${id}`, onSuccess: res => {
            if (sequence === this.detailSequence) this.show(res.data);
        }});
    },
    show(detail) {
        this.detail = detail;
        this.selected = detail.idtipo_servicio;
        this.renderTypes();
        this.renderDetail();
    },
    can(permission) {
        return Sys_Core.Auth.hasPermissions(MODS.SRV_CATALOGOS, permission);
    },
    /** Chips de estado del tipo: uno por checklist que falta. */
    badge(type) {
        const chip = (text, tone = '') => $('<span>', {class: `srv-chip ${tone}`, text});
        if (!type.activo) return [chip('Inactivo')];
        if (type.disponible) return [chip('Disponible', 'srv-chip-hecho')];
        const missing = (type.checklists_faltantes || []).filter(key => this.checklistNames[key]);
        return missing.length ? missing.map(key => chip(`Falta ${this.checklistNames[key]}`, 'srv-chip-curso'))
            : [chip('No disponible', 'srv-chip-curso')];
    },
    renderTypes() {
        const $list = $('#cat-tipos').empty();
        this.types.forEach(type => {
            const current = type.idtipo_servicio === this.selected;
            $list.append($('<button>', {type: 'button', class: `list-group-item list-group-item-action${current ? ' active' : ''}`, 'data-tipo': type.idtipo_servicio, 'aria-current': current ? 'true' : null}).append(
                $('<span>', {class: 'd-flex flex-wrap justify-content-between align-items-start gap-2'}).append($('<span>', {class: 'fw-semibold srv-tipo-nombre', text: type.nombre}),
                    $('<span>', {class: 'd-flex flex-wrap gap-1'}).append(this.badge(type))),
                $('<small>', {class: 'srv-tenue', text: `Campos: ${type.campos_activos} · Inspección inicial: ${type.reactivos_inicial_activos ?? 0} · Inspección final: ${type.reactivos_activos}`})
            ));
        });
    },
    renderDetail() {
        const d = this.detail;
        $('#cat-detalle').removeClass('d-none');
        $('#cat-nombre').text(d.nombre).append(' ', this.badge(d));
        $('#cat-datos').text(`Clave: ${d.clave} · Orden: ${d.orden}`);
        $('#cat-descripcion').text(d.descripcion ?? '');
        $('#cat-acciones').empty().append(this.buttons('tipo', d));
        const missing = (d.checklists_faltantes || []).map(key => this.checklistNames[key]).filter(Boolean);
        const notice = !d.activo ? 'Tipo inactivo: no se ofrece al abrir una OT. Reactívalo para modificar sus campos y sus checklists.'
            : !d.disponible ? `Falta un reactivo obligatorio activo en el ${missing.join(' y en el ') || 'checklist'}: todavía no se puede elegir al abrir una OT. `
                // Con el último obligatorio el tipo queda disponible, y una OT abierta en ese momento congela los checklists como estén.
                + (missing.length > 1 ? 'Captura al final los reactivos obligatorios que faltan: con el último, el tipo queda disponible'
                    : 'Captura al final el reactivo obligatorio: con él, el tipo queda disponible')
                + ' y una OT abierta desde ese momento congela los checklists como estén.' : '';
        $('#cat-aviso').text(notice).toggleClass('d-none', !notice);
        $('.cat-nuevo-hijo').toggleClass('d-none', !d.activo);
        const yes = value => value ? 'Sí' : 'No';
        this.renderRows('campo', 7, row => [row.orden, row.etiqueta, row.tipo_dato_label, yes(row.obligatorio),
            row.opciones.filter(option => option.activo).map(option => option.etiqueta).join(', ') || '—']);
        this.renderRows('reactivo_inicial', 5, row => [row.orden, row.descripcion, yes(row.obligatorio)]);
        this.renderRows('reactivo', 5, row => [row.orden, row.descripcion, yes(row.obligatorio)]);
    },
    renderRows(section, columns, cells) {
        const rows = this.detail[this.sections[section].list] || [];
        const $body = $(`#cat-${this.sections[section].list}`).empty();
        rows.forEach(row => {
            const $row = $('<tr>', {class: row.activo ? '' : 'srv-fila-inactiva'});
            cells(row).forEach(text => $row.append($('<td>', {text})));
            $row.append($('<td>').append($('<span>', {class: `srv-chip ${row.activo ? 'srv-chip-hecho' : ''}`, text: row.activo ? 'Activo' : 'Inactivo'})),
                $('<td>').append(this.detail.activo ? this.buttons(section, row) : '—'));
            $body.append($row);
        });
        if (!rows.length) $body.append($('<tr>').append($('<td>', {colspan: columns, class: 'srv-tenue', text: 'Sin registros.'})));
    },
    /** Botones según el permiso del usuario; el servidor vuelve a validarlo. */
    buttons(section, row) {
        const $buttons = [];
        if (row.activo && this.can('u')) {
            $buttons.push($('<button>', {type: 'button', class: 'btn btn-sm srv-btn me-1 mb-1', text: 'Editar', 'data-editar': section}).data('row', row));
        }
        if (this.can('d')) {
            $buttons.push($('<button>', {type: 'button', class: `btn btn-sm srv-btn mb-1${row.activo ? ' srv-btn-peligro' : ''}`, text: row.activo ? 'Inactivar' : 'Reactivar', 'data-estado': section}).data('row', row));
        }
        return $buttons;
    },
    openForm(section, row = null) {
        const form = this.sections[section].form || section;
        const $form = $(`.form-catalogo[data-seccion="${form}"]`);
        this.editing = {section, id: row ? row[this.sections[section].pk] : null, typeId: this.selected};
        $form[0].reset();
        if (section === 'proveedor') {
            const $select = $('#proveedor-tipo').empty().append($('<option>', {value: '', text: 'Seleccionar'}));
            this.providerTypes.filter(type => type.activo).forEach(type => {
                $select.append($('<option>', {value: type.idtipo_proveedor}).text(type.nombre));
            });
        }
        $form.find('[name]').each((i, el) => {
            if (!row) return;
            if (el.type === 'checkbox') el.checked = !!row[el.name];
            else $(el).val(row[el.name] ?? '');
        });
        if (section === 'proveedor' && !row) $('#proveedor-tipo').val(this.selectedProviderType);
        $form.find('.modal-title').text(`${row ? 'Editar' : 'Nuevo'} ${this.sections[section].title}`);
        if (section === 'campo') {
            $('#campo-tipo-dato').prop('disabled', !!row);
            $('#opciones-activas, #opciones-inactivas').empty();
            (row?.opciones || []).forEach(option => this.optionRow(option));
            this.updateOptions();
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById(`modal-${form}`)).show();
    },
    updateOptions() {
        const list = $('#campo-tipo-dato').val() === 'lista';
        // Deshabilitado, sus campos obligatorios no bloquean el envío de texto y número.
        $('#campo-opciones').prop('disabled', !list).toggleClass('d-none', !list);
        if (list && !$('#campo-opciones .opcion').length) this.optionRow({});
        $('#opciones-inactivas-bloque').toggleClass('d-none', !$('#opciones-inactivas').children().length);
    },
    optionRow(option) {
        const active = option.activo !== false;
        const button = (action, text, label, style = '') => $('<button>', {type: 'button', class: `btn srv-btn ${style}`, text, 'aria-label': label, title: label, 'data-opcion': action});
        const $row = $('<div>', {class: 'opcion input-group mb-2'}).data({id: option.idopcion ?? null});
        $row.append($('<input>', {type: 'text', class: 'form-control', maxlength: 150, required: active, disabled: !active, 'aria-label': 'Opción'}).val(option.etiqueta ?? ''));
        if (active) $row.append(button('subir', '↑', 'Subir'), button('bajar', '↓', 'Bajar'), button('quitar', 'Quitar', 'Quitar opción', 'srv-btn-peligro'));
        else $row.append(button('reactivar', 'Reactivar', 'Reactivar opción'));
        return $row.appendTo(active ? '#opciones-activas' : '#opciones-inactivas');
    },
    optionAction($button) {
        const $row = $button.closest('.opcion');
        const action = $button.attr('data-opcion');
        if (action === 'subir') $row.prev().before($row);
        else if (action === 'bajar') $row.next().after($row);
        else {
            const id = $row.data('id');
            const option = {idopcion: id, etiqueta: $row.find('input').val(), activo: action === 'reactivar'};
            $row.remove();
            // Una opción ya guardada se inactiva, no se borra; una nueva solo se descarta.
            if (id) this.optionRow(option);
            this.updateOptions();
        }
    },
    values($form) {
        const payload = {};
        $form.find('[name]:enabled').each((i, el) => {
            if (el.type === 'checkbox') payload[el.name] = el.checked;
            else if (el.name === 'idtipo_proveedor') payload.idtipo_proveedor = Number(el.value);
            else if (el.name === 'rfc') payload.rfc = el.value.trim().toUpperCase();
            else if (el.name === 'orden') payload.orden = el.value === '' ? null : Number(el.value);
            else payload[el.name] = el.value.trim();
        });
        if ($form.attr('data-seccion') === 'campo' && $('#campo-tipo-dato').val() === 'lista') {
            payload.opciones = $('#opciones-activas .opcion').map((i, el) => {
                const id = $(el).data('id');
                return {...(id ? {idopcion: id} : {}), etiqueta: $(el).find('input').val().trim()};
            }).get();
        }
        return payload;
    },
    save($form) {
        if (!this.editing) return;
        const {section, id, typeId} = this.editing;
        const payload = this.values($form);
        if (payload.opciones && !payload.opciones.length) return Sys_Core.UI.notify('Agrega al menos una opción.', 'warning');
        const {path, checklist, form = section} = this.sections[section];
        // El checklist se elige al crear; la edición no lo envía (el servidor no permite cambiarlo).
        if (checklist && !id) payload.checklist = checklist;
        const url = id ? `${path}/${id}` : (section === 'tipo' || this.sections[section].standalone) ? path : `types/${typeId}/${path}`;
        Sys_Core.Net.post({url: `${this.api}/${url}`, payload, method: id ? 'PUT' : 'POST', $btn: $form.find(':submit'), onDone: res => {
            bootstrap.Modal.getInstance(document.getElementById(`modal-${form}`))?.hide();
            if (this.sections[section].standalone) {
                const typeId = Number(res.data.idtipo_proveedor);
                if (section === 'tipo_proveedor' || typeId !== this.selectedProviderType) {
                    this.selectedProviderType = typeId;
                    $('#cat-buscar-proveedor').val('');
                }
                this.loadProviders();
            } else this.saved(res.data);
        }});
    },
    toggle($button) {
        const section = $button.attr('data-estado');
        const row = $button.data('row');
        const {path, pk, text, title} = this.sections[section];
        const verb = row.activo ? 'Inactivar' : 'Reactivar';
        // El nombre va en text: SweetAlert2 interpreta HTML en title.
        Sys_Core.UI.confirm({
            title: `¿${verb} ${title}?`,
            text: this.sections[section].standalone ? `«${row[text]}»` : `«${row[text]}». El cambio aplica a las OT nuevas; las ya abiertas no cambian.`,
            confirmText: `Sí, ${verb.toLowerCase()}`
        }).then(result => {
            if (!result.isConfirmed) return;
            Sys_Core.Net.post({url: `${this.api}/${path}/${row[pk]}/status`, payload: {activo: !row.activo}, $btn: $button, onDone: res => {
                if (this.sections[section].standalone) this.loadProviders();
                else this.saved(res.data);
            }});
        });
    },
    /** Cada cambio devuelve el detalle completo del tipo; la lista se recarga por sus conteos. */
    saved(detail) {
        this.detailSequence++;
        this.show(detail);
        this.loadTypes();
    }
};

$(document).ready(() => SrvCatalogos.init());
