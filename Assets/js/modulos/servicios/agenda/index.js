const SrvAgenda = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-schedule`,
    calendar: null,
    pending: [],
    scheduling: null,
    reasonAction: null,
    place: null,
    sequences: {},
    init() {
        Sys_Core.Auth.validateSession();
        this.installSafeResponses();
        Sys_Core.Auth.applyUIPermissions();
        this.bind();
        this.renderCalendar();
        this.loadFilters();
        this.loadPending();
        this.loadSegments();
        if (this.can('SRV_CATALOGOS', 'r')) this.loadPlaces();
    },
    // Igual que en ordenes/show.js: los mensajes remotos se insertan como texto, nunca como HTML.
    installSafeResponses() {
        $.ajaxPrefilter(options => {
            if (!options.url.startsWith(this.api)) return;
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
                const conflicts = xhr.responseJSON?.errors?.empalmes;
                if (xhr.status === 409 && Array.isArray(conflicts)) return this.showConflicts(conflicts);
                this.showError(xhr);
                // Otro usuario pudo cambiar la agenda: refresca la pantalla sin tocar el modal abierto.
                if (xhr.status === 409) this.reload();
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
    can(module, permission) {
        return Sys_Core.Auth.hasPermissions(MODS[module], permission);
    },
    bind() {
        $('#ag-filtro-tecnico, #ag-filtro-lugar').on('change', () => this.calendar?.refetchEvents());
        $('#ag-buscar').on('input', () => this.renderPending());
        // Un calendario dibujado en una pestaña oculta pierde su ancho.
        $('#ag-tab-calendario').on('shown.bs.tab', () => this.calendar?.updateSize());
        $('#ag-pendientes').on('click', '[data-programar]', e => this.openSchedule($(e.currentTarget).data('row')));
        $('#evento-acciones').on('click', '[data-evento]', e => this.eventAction($(e.currentTarget).attr('data-evento')));
        $('#programar-inicio').on('change', () => this.suggestEnd());
        $('#programar-fin').on('input', () => { this.scheduling.endEdited = true; });
        $('#programar-tecnico, #programar-inicio, #programar-fin').on('change', () => this.clearConflicts());
        $('#form-programar').on('submit', e => { e.preventDefault(); this.saveSchedule($(e.currentTarget)); });
        $('#form-motivo').on('submit', e => { e.preventDefault(); this.saveReason($(e.currentTarget)); });
        $('#ag-tramos').on('click', '[data-tramo]', e => this.segmentAction($(e.currentTarget)));
        $('#ag-nuevo-lugar').on('click', () => this.openPlace());
        $('#ag-lugares').on('click', '[data-lugar]', e => this.placeAction($(e.currentTarget)));
        $('#form-lugar').on('submit', e => { e.preventDefault(); this.savePlace($(e.currentTarget)); });
    },
    /** GET que descarta las respuestas atrasadas. fail se llama si no hubo respuesta válida. */
    fetch(key, url, done, fail = () => {}) {
        const sequence = this.sequences[key] = (this.sequences[key] ?? 0) + 1;
        let loaded = false;
        Sys_Core.Net.get({url: `${this.api}${url}`, onSuccess: res => {
            loaded = true;
            if (sequence === this.sequences[key]) done(res.data);
        }, onComplete: () => {
            if (!loaded && sequence === this.sequences[key]) fail();
        }});
    },
    reload() {
        this.calendar?.refetchEvents();
        this.loadPending();
        this.loadSegments();
    },
    modal(id, show = true) {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
        if (show) modal.show(); else modal.hide();
    },
    // --- Fechas: el servidor usa "AAAA-MM-DD HH:MM:SS" en hora de México; se muestran sin convertir. ---
    dateTime(value) {
        return SrvFechas.local(value);
    },
    date(value) {
        return value ? SrvFechas.date(value) : 'Sin fecha';
    },
    toInput(value) {
        return String(value ?? '').replace(' ', 'T');
    },
    fromInput(value) {
        return `${value.replace('T', ' ')}${value.length === 16 ? ':00' : ''}`;
    },
    localValue(date) {
        const pad = number => String(number).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    },
    // --- Calendario ---
    loadFilters() {
        this.fetch('filters', '/catalogs', data => {
            this.options($('#ag-filtro-tecnico'), data.tecnicos, 'idusuario', 'Todos', $('#ag-filtro-tecnico').val());
            this.options($('#ag-filtro-lugar'), data.lugares, 'idlugar', 'Todos', $('#ag-filtro-lugar').val());
        });
    },
    options($select, rows, key, empty, selected) {
        $select.empty().append($('<option>', {value: '', text: empty}));
        rows.forEach(row => $select.append($('<option>', {value: row[key], text: row.nombre})));
        const value = String(selected ?? '');
        $select.val(rows.some(row => String(row[key]) === value) ? value : '');
    },
    renderCalendar() {
        if (typeof FullCalendar === 'undefined') {
            $('#ag-calendario-aviso').text('No se pudo cargar el calendario. Revisa la conexión y recarga la página.');
            return;
        }
        const small = window.matchMedia('(max-width: 767px)').matches;
        this.calendar = new FullCalendar.Calendar(document.getElementById('ag-calendario'), {
            initialView: small ? 'timeGridDay' : 'timeGridWeek',
            locale: 'es',
            firstDay: 1,
            height: small ? 'auto' : 650,
            allDaySlot: false,
            scrollTime: '07:00:00',
            dayMaxEvents: true,
            headerToolbar: {left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay'},
            buttonText: {today: 'Hoy', month: 'Mes', week: 'Semana', day: 'Día'},
            moreLinkText: 'más',
            events: (info, done, fail) => this.loadEvents(info, done, fail),
            eventDidMount: info => info.el.setAttribute('title', info.event.title),
            eventClick: info => this.openEvent(info.event.extendedProps.row)
        });
        this.calendar.render();
    },
    loadEvents(info, done, fail) {
        const last = new Date(info.end.getTime());
        last.setDate(last.getDate() - 1);
        const query = new URLSearchParams({desde: this.localValue(info.start).slice(0, 10), hasta: this.localValue(last).slice(0, 10)});
        if ($('#ag-filtro-tecnico').val()) query.set('tecnicoid', $('#ag-filtro-tecnico').val());
        if ($('#ag-filtro-lugar').val()) query.set('idlugar', $('#ag-filtro-lugar').val());
        this.fetch('events', `?${query}`, data => {
            $('#ag-calendario-aviso').text(data.incompleto ? 'Hay más actividades de las que se muestran. Filtra o elige un periodo más corto.' : '');
            done(data.eventos.map(row => ({
                id: String(row.idprogramacion), start: this.toInput(row.inicio), end: this.toInput(row.fin),
                title: [row.folio, row.actividad, row.tecnico, row.lugar].filter(Boolean).join(' · '),
                classNames: ['srv-evento', `srv-evento-${row.terminada ? 'terminada' : row.empalme_aceptado ? 'empalme' : 'programada'}`],
                extendedProps: {row}
            })));
        }, () => {
            $('#ag-calendario-aviso').text('No se pudo cargar la agenda. Cambia de periodo o recarga la página para reintentar.');
            fail(new Error('Agenda no disponible'));
        });
    },
    openEvent(row) {
        this.event = row;
        $('#titulo-evento').text(row.actividad);
        const $data = $('#evento-datos').empty();
        Object.entries({
            OT: row.folio, VIN: row.vin, Técnico: row.tecnico, Lugar: row.lugar ?? 'Sin lugar', Inicio: this.dateTime(row.inicio), Fin: this.dateTime(row.fin),
            Compromiso: this.date(row.fecha_compromiso), Situación: row.terminada ? 'Terminada' : 'Sin terminar', ...(row.ciclo > 1 ? {Ciclo: `${row.ciclo} (reproceso)`} : {})
        }).forEach(([label, text]) => $data.append($('<dt>', {class: 'col-4', text: label}), $('<dd>', {class: 'col-8', text: text ?? '—'})));
        const editable = !row.terminada && ['autorizada', 'en_proceso'].includes(row.estatus);
        const button = (action, text, style) => $('<button>', {type: 'button', class: `btn srv-btn ${style}`, text, 'data-evento': action});
        const $actions = $('#evento-acciones').empty();
        if (this.can('SRV_ORDENES', 'r')) $actions.append($('<a>', {class: 'btn srv-btn', href: `${Sys_Core.Config.baseUrl}/srv_ordenes/show/${row.idorden}`, text: 'Ver OT'}));
        $actions.append(button('historial', 'Historial', ''));
        if (editable && this.can('SRV_AGENDA', 'd')) $actions.append(button('quitar', 'Quitar', 'srv-btn-peligro'));
        if (editable && this.can('SRV_AGENDA', 'u')) $actions.append(button('reprogramar', 'Reprogramar', 'srv-btn-primario'));
        this.modal('modal-evento');
    },
    eventAction(action) {
        const row = this.event;
        this.modal('modal-evento', false);
        if (action === 'reprogramar') return this.openSchedule(row, true);
        if (action === 'historial') return this.openHistory(row);
        this.askReason({title: 'Quitar de la agenda', text: `${row.folio} · ${row.actividad}. La actividad vuelve a "Sin programar".`, url: `/${row.idprogramacion}/remove`});
    },
    openHistory(row) {
        const $list = $('#historial-lista').empty().append($('<p>', {text: 'Cargando historial…'}));
        this.modal('modal-historial');
        this.fetch('history', `/activities/${row.idactividad}/history`, rows => {
            $list.empty().append($('<h6>', {text: `${row.folio} · ${row.actividad}`}));
            rows.forEach(item => {
                const $card = $('<div>', {class: 'srv-item'}).append(
                    $('<p>', {class: 'mb-1 fw-bold', text: `${this.dateTime(item.inicio)} a ${this.dateTime(item.fin)} · ${item.tecnico ?? 'Sin técnico'} · ${item.lugar ?? 'Sin lugar'}`}),
                    $('<p>', {class: 'mb-1', text: `${item.vigente ? 'Vigente' : 'Anterior'} · Ciclo ${item.ciclo} · Programó ${item.creado_por ?? '—'}, ${this.dateTime(item.fecha)}`}));
                if (item.motivo) $card.append($('<p>', {class: 'mb-1', text: `Motivo del cambio: ${item.motivo}`}));
                if (item.motivo_empalme) $card.append($('<p>', {class: 'mb-1', text: `Empalme aceptado: ${item.motivo_empalme}`}));
                if (!item.vigente) $card.append($('<p>', {class: 'mb-0 srv-tenue', text: `Reemplazada o quitada por ${item.baja_por ?? '—'}, ${this.dateTime(item.fecha_baja)}${item.motivo_baja ? `: ${item.motivo_baja}` : ''}`}));
                $list.append($card);
            });
        }, () => $list.empty().append($('<p>', {text: 'No se pudo cargar el historial.'})));
    },
    // --- Sin programar ---
    loadPending() {
        this.fetch('pending', '/pending', data => {
            this.pending = data.actividades;
            this.incomplete = data.incompleto;
            this.renderPending();
        }, () => $('#ag-pendientes-carga').text('No se pudieron cargar. Recarga la página para reintentar.'));
    },
    renderPending() {
        const text = $('#ag-buscar').val().trim().toLowerCase();
        const rows = this.pending.filter(row => `${row.folio} ${row.vin} ${row.actividad}`.toLowerCase().includes(text));
        $('#ag-pendientes-carga').text(this.incomplete ? `Actividades: ${rows.length}. Hay más de las que se muestran.` : rows.length ? `Actividades: ${rows.length}` : 'No hay actividades sin programar.');
        const $list = $('#ag-pendientes').empty();
        rows.forEach(row => {
            const $card = $('<div>', {class: 'srv-item srv-pendiente'}).append(
                $('<div>', {class: 'fw-semibold', text: row.actividad}),
                $('<div>', {text: `${row.folio} · ${row.horas_estimadas} h`}),
                $('<div>', {class: 'srv-tenue', text: `Compromiso: ${this.date(row.fecha_compromiso)}`}));
            if (row.tecnico) $card.append($('<div>', {class: 'srv-tenue', text: `Técnico: ${row.tecnico}`}));
            if (row.reproceso || row.origen === 'adicional') {
                const $chips = $('<div>', {class: 'srv-chips mb-0'}).appendTo($card);
                if (row.reproceso) $chips.append($('<span>', {class: 'srv-chip srv-chip-curso', text: 'Reproceso'}));
                if (row.origen === 'adicional') $chips.append($('<span>', {class: 'srv-chip srv-chip-info', text: 'Adicional'}));
            }
            if (this.can('SRV_AGENDA', 'w')) $card.append($('<button>', {type: 'button', class: 'btn btn-sm srv-btn d-block mt-2', text: 'Programar', 'data-programar': ''}).data('row', row));
            $list.append($card);
        });
    },
    // --- Programar y reprogramar ---
    openSchedule(row, change = false) {
        this.scheduling = {row, change, conflicts: [], endEdited: change};
        $('#form-programar')[0].reset();
        this.clearConflicts();
        $('#titulo-programar').text(change ? 'Reprogramar' : 'Programar');
        $('#programar-datos').text(`${row.folio} · ${row.actividad}${row.horas_estimadas ? ` · ${row.horas_estimadas} h estimadas` : ''} · Compromiso: ${this.date(row.fecha_compromiso)}`);
        $('#programar-cambio').prop('disabled', !change).toggleClass('d-none', !change);
        $('#programar-sin-tecnicos').addClass('d-none');
        if (change) {
            $('#programar-inicio').val(this.toInput(row.inicio).slice(0, 16));
            $('#programar-fin').val(this.toInput(row.fin).slice(0, 16));
        }
        const $submit = $('#form-programar :submit').prop('disabled', true);
        this.options($('#programar-tecnico'), [], 'idusuario', 'Cargando…');
        this.options($('#programar-lugar'), [], 'idlugar', 'Cargando…');
        this.modal('modal-programar');
        this.fetch('catalogs', `/catalogs?plantaid=${row.plantaid}`, data => {
            const places = [...data.lugares];
            // Un lugar inactivado después de programar se puede conservar.
            if (row.idlugar && !places.some(place => place.idlugar === row.idlugar)) places.push({idlugar: row.idlugar, nombre: `${row.lugar ?? 'Lugar'} (inactivo)`});
            this.options($('#programar-tecnico'), data.tecnicos, 'idusuario', 'Seleccionar', row.tecnicoid);
            this.options($('#programar-lugar'), places, 'idlugar', 'Sin lugar', row.idlugar);
            $('#programar-sin-tecnicos').toggleClass('d-none', data.tecnicos.length > 0);
            $submit.prop('disabled', !data.tecnicos.length);
        }, () => this.modal('modal-programar', false));
    },
    /** Propone el fin con las horas estimadas, sin pisar lo que el usuario ya escribió. */
    suggestEnd() {
        const start = new Date($('#programar-inicio').val());
        const hours = Number(this.scheduling?.row.horas_estimadas);
        if (this.scheduling.endEdited || Number.isNaN(start.getTime()) || !(hours > 0)) return;
        $('#programar-fin').val(this.localValue(new Date(start.getTime() + Math.round(hours * 60) * 60000)));
    },
    clearConflicts() {
        if (this.scheduling) this.scheduling.conflicts = [];
        $('#programar-empalme').prop('disabled', true).addClass('d-none');
        $('#programar-motivo-empalme').val('');
    },
    showConflicts(conflicts) {
        this.scheduling.conflicts = conflicts.map(row => row.idprogramacion);
        const $list = $('#programar-empalmes').empty();
        conflicts.forEach(row => $list.append($('<li>', {text: `${row.folio ?? 'Otra OT'}: ${this.dateTime(row.inicio)} a ${this.dateTime(row.fin)}`})));
        $('#programar-empalme').prop('disabled', false).removeClass('d-none');
        $('#programar-motivo-empalme').trigger('focus');
    },
    saveSchedule($form) {
        const {row, change, conflicts} = this.scheduling;
        const inicio = this.fromInput($('#programar-inicio').val());
        const fin = this.fromInput($('#programar-fin').val());
        if (fin <= inicio) return Sys_Core.UI.notify('El fin debe ser posterior al inicio.', 'warning');
        const place = $('#programar-lugar').val();
        const payload = {tecnicoid: Number($('#programar-tecnico').val()), idlugar: place ? Number(place) : null, inicio, fin};
        if (change) payload.motivo = $('#programar-motivo').val().trim();
        else payload.idactividad = row.idactividad;
        if (conflicts.length) Object.assign(payload, {empalmes_aceptados: conflicts, motivo_empalme: $('#programar-motivo-empalme').val().trim()});
        Sys_Core.Net.post({url: `${this.api}${change ? `/${row.idprogramacion}` : ''}`, payload, method: change ? 'PUT' : 'POST', $btn: $form.find(':submit'), onDone: res => {
            this.modal('modal-programar', false);
            this.notices(res.data?.avisos);
            this.reload();
        }});
    },
    notices(notices) {
        if (!notices?.length) return;
        const $body = $('<div>');
        notices.forEach(text => $body.append($('<p>', {text})));
        Sys_Core.UI.alert('Guardado, con avisos', $body[0], 'info');
    },
    // --- Motivo: quitar de la agenda, cerrar y corregir tramos ---
    askReason(action) {
        this.reasonAction = action;
        $('#form-motivo')[0].reset();
        $('#titulo-motivo').text(action.title);
        $('#motivo-datos').text(action.text);
        const times = !!action.times;
        $('#motivo-horario').prop('disabled', !times).toggleClass('d-none', !times);
        const work = action.times?.tipo === 'trabajo';
        const $extra = $('#motivo-extra').empty().toggleClass('d-none', !work);
        this.overtime = work ? SrvHorasExtra.fields($extra, action.times.es_extra) : null;
        if (times) {
            $('#motivo-inicio').val(this.toInput(action.times.inicio));
            $('#motivo-fin').val(this.toInput(action.times.fin));
        }
        this.modal('modal-motivo');
    },
    saveReason($form) {
        const {url, times} = this.reasonAction;
        const payload = {motivo: $('#motivo-texto').val().trim()};
        if (times) {
            payload.inicio = this.fromInput($('#motivo-inicio').val());
            payload.fin = this.fromInput($('#motivo-fin').val());
            if (payload.fin <= payload.inicio) return Sys_Core.UI.notify('El fin debe ser posterior al inicio.', 'warning');
            if (this.overtime) {
                const extra = SrvHorasExtra.payload(this.overtime);
                if (extra.extra_desde || extra.es_extra !== !!times.es_extra) Object.assign(payload, extra);
            }
        }
        Sys_Core.Net.post({url: `${this.api}${url}`, payload, $btn: $form.find(':submit'), onDone: () => {
            this.modal('modal-motivo', false);
            this.reload();
        }});
    },
    // --- Tramos por revisar ---
    loadSegments() {
        this.fetch('segments', '/segments/review', rows => {
            $('#ag-tramos-carga').text(rows.length ? '' : 'No hay tiempos por validar.');
            $('#ag-tramos-total').text(rows.length).toggleClass('d-none', !rows.length);
            const $body = $('#ag-tramos').empty();
            rows.forEach(row => {
                const reason = [row.es_extra && `Hora extra · ${row.estatus_extra}`, row.abierto && 'Sigue abierto',
                    row.excede_maximo && 'Rebasa el máximo de horas', row.cerrado_por_otro && 'Lo cerró otra persona'].filter(Boolean).join(' · ') || 'Por validar';
                const $row = $('<tr>');
                [row.folio, row.actividad, row.tecnico, this.dateTime(row.inicio), row.abierto ? 'En curso' : this.dateTime(row.fin), row.horas, reason, row.observaciones ?? '—'].forEach(text => $row.append($('<td>', {text: text ?? '—'})));
                $body.append($row.append($('<td>').append(this.segmentButtons(row))));
            });
        }, () => $('#ag-tramos-carga').text('No se pudieron cargar los tramos. Recarga la página para reintentar.'));
    },
    segmentButtons(row) {
        if (!this.can('SRV_AGENDA', 'u')) return '—';
        if (row.propio) return $('<span>', {class: 'srv-tenue', text: 'Es tu tramo: lo revisa otra persona.'});
        const button = (action, text, style) => $('<button>', {type: 'button', class: `btn btn-sm srv-btn ${style} me-1 mb-1`, text, 'data-tramo': action}).data('row', row);
        return row.abierto ? button('close', 'Cerrar', 'srv-btn-peligro') : [button('approve', 'Aprobar', 'srv-btn-primario'), button('correct', 'Corregir', '')];
    },
    segmentAction($button) {
        const row = $button.data('row');
        const action = $button.attr('data-tramo');
        const url = `/segments/${row.idtramo}/${action}`;
        const who = `${row.folio} · ${row.actividad} · ${row.tecnico ?? 'Sin técnico'}.`;
        if (action === 'close') return this.askReason({title: 'Cerrar tramo', text: `${who} Se cierra con la hora actual, la actividad queda en pausa y después puedes corregir el horario.`, url});
        if (action === 'correct') return this.askReason({title: 'Corregir tramo', text: `${who} Marca original: ${this.dateTime(row.inicio_original)} a ${this.dateTime(row.fin_original)}.`, url, times: row});
        Sys_Core.UI.confirm({title: '¿Aprobar el tramo?', text: `${who} Se aceptan ${row.horas} h sin cambios.`, confirmText: 'Sí, aprobar'}).then(result => {
            if (result.isConfirmed) Sys_Core.Net.post({url: `${this.api}${url}`, payload: {}, $btn: $button, onDone: () => this.reload()});
        });
    },
    // --- Lugares ---
    loadPlaces() {
        this.fetch('places', '/places', rows => {
            $('#ag-lugares-carga').text(rows.length ? '' : 'No hay lugares. Son opcionales al programar.');
            const $body = $('#ag-lugares').empty();
            rows.forEach(row => {
                const $actions = $('<td>');
                const button = (action, text, style) => $('<button>', {type: 'button', class: `btn btn-sm srv-btn ${style} me-1 mb-1`, text, 'data-lugar': action}).data('row', row);
                if (row.activo && this.can('SRV_CATALOGOS', 'u')) $actions.append(button('editar', 'Editar', ''));
                if (this.can('SRV_CATALOGOS', 'd')) $actions.append(button('estado', row.activo ? 'Inactivar' : 'Reactivar', row.activo ? 'srv-btn-peligro' : ''));
                $body.append($('<tr>').append($('<td>', {text: row.nombre}),
                    $('<td>').append($('<span>', {class: `srv-chip ${row.activo ? 'srv-chip-hecho' : ''}`, text: row.activo ? 'Activo' : 'Inactivo'})), $actions));
            });
        }, () => $('#ag-lugares-carga').text('No se pudieron cargar los lugares. Recarga la página para reintentar.'));
    },
    openPlace(row = null) {
        this.place = row;
        $('#titulo-lugar').text(row ? 'Editar lugar' : 'Nuevo lugar');
        $('#lugar-nombre').val(row?.nombre ?? '');
        this.modal('modal-lugar');
    },
    savePlace($form) {
        const id = this.place?.idlugar;
        Sys_Core.Net.post({url: `${this.api}/places${id ? `/${id}` : ''}`, payload: {nombre: $('#lugar-nombre').val().trim()}, method: id ? 'PUT' : 'POST', $btn: $form.find(':submit'), onDone: () => {
            this.modal('modal-lugar', false);
            this.placesChanged();
        }});
    },
    placeAction($button) {
        const row = $button.data('row');
        if ($button.attr('data-lugar') === 'editar') return this.openPlace(row);
        const verb = row.activo ? 'Inactivar' : 'Reactivar';
        // El nombre va en text: SweetAlert2 interpreta HTML en title.
        Sys_Core.UI.confirm({title: `¿${verb} lugar?`, text: `«${row.nombre}». Lo ya programado no cambia.`, confirmText: `Sí, ${verb.toLowerCase()}`}).then(result => {
            if (result.isConfirmed) Sys_Core.Net.post({url: `${this.api}/places/${row.idlugar}/status`, payload: {activo: !row.activo}, $btn: $button, onDone: () => this.placesChanged()});
        });
    },
    placesChanged() {
        this.loadPlaces();
        this.loadFilters();
        this.calendar?.refetchEvents();
    }
};

$(document).ready(() => SrvAgenda.init());
