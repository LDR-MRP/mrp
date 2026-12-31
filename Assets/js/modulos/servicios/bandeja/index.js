const SrvBandeja = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-tasks`,
    sequence: 0,
    sending: false,
    current: null,
    // [texto, ruta, estilo del botón, pide datos]. Terminar va en verde y separado para evitar toques por error.
    actions: {
        iniciar: ['Iniciar', 'start', 'srv-btn-primario', false],
        reanudar: ['Reanudar', 'resume', 'srv-btn-primario', false],
        pasar_a_extra: ['Pasar a hora extra', 'switch-to-overtime', '', false],
        pausar: ['Pausar', 'pause', '', true],
        en_proceso: ['En proceso', 'hold', '', true],
        terminar: ['Terminar', 'finish', 'srv-btn-terminar', true]
    },
    // [texto, clase del chip], con los mismos colores que el detalle de la OT.
    states: {
        sin_iniciar: ['Sin iniciar', ''], trabajo: ['Trabajando', 'srv-chip-curso'], pausa: ['En pausa', 'srv-chip-curso'],
        en_proceso: ['En proceso', 'srv-chip-curso'], terminada: ['Terminada', 'srv-chip-hecho'], manual: ['Captura manual', '']
    },
    init() {
        Sys_Core.Auth.validateSession();
        this.installSafeResponses();
        $('#bt-actualizar').on('click', () => this.load());
        $('#srv-bandeja').on('click', '[data-avance]', e => this.act($(e.currentTarget)));
        $('#avance-motivo').on('change', () => this.updateDetail());
        $('#form-avance').on('submit', e => { e.preventDefault(); this.submit($(e.currentTarget)); });
        // Al volver al teléfono, los tiempos y la agenda pudieron cambiar.
        document.addEventListener('visibilitychange', () => { if (!document.hidden && !this.sending) this.load(); });
        this.load();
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
                if (success) success({...res, message: 'Avance registrado.'}, status, xhr);
            };
            options.error = xhr => {
                if (xhr.status === 401) {
                    Sys_Core.Net.handleError({status: 401, responseJSON: {message: 'La sesión ha expirado.'}});
                    return;
                }
                this.showError(xhr);
                if (options.type.toUpperCase() === 'GET') return;
                // Sin conexión no se sabe si el avance se guardó: la recarga muestra el estado real.
                if ([0, 404, 409].includes(xhr.status)) {
                    bootstrap.Modal.getInstance(document.getElementById('modal-avance'))?.hide();
                    this.load();
                }
            };
            const complete = options.complete;
            options.complete = (xhr, status) => {
                if (options.type.toUpperCase() !== 'GET') this.sending = false;
                if (complete) complete(xhr, status);
            };
        });
    },
    showError(xhr) {
        const res = xhr.responseJSON || {};
        const $body = $('<div>').append($('<p>', {text: res.message || (xhr.status === 0 ? 'Sin conexión. Revisa tu red y confirma si el avance se guardó.' : 'No se pudo completar la solicitud.')}));
        const addErrors = (value, path) => {
            if (value && typeof value === 'object') {
                Object.entries(value).forEach(([key, item]) => addErrors(item, path ? `${path}.${key}` : key));
            } else if (value != null) {
                $body.append($('<p>', {class: 'mb-1', text: `${path}: ${value}`}));
            }
        };
        addErrors(res.errors, '');
        const title = {403: 'Acceso restringido', 409: 'No se puede continuar', 422: 'Datos inválidos'}[xhr.status] ?? 'Error de solicitud';
        Sys_Core.UI.alert(title, $body[0], 'warning');
    },
    load() {
        const sequence = ++this.sequence;
        let loaded = false;
        Sys_Core.Net.get({url: this.api, onSuccess: res => {
            loaded = true;
            if (sequence === this.sequence) this.render(res.data);
        }, onComplete: () => {
            if (!loaded && sequence === this.sequence) $('#bt-carga').text('No se pudieron cargar tus actividades. Presiona Actualizar para reintentar.');
        }});
    },
    render(data) {
        let total = 0;
        ['hoy', 'proximas', 'sin_fecha'].forEach(group => {
            const rows = data[group] || [];
            total += rows.length;
            $(`#bt-seccion-${group}`).toggleClass('d-none', !rows.length);
            const $list = $(`#bt-${group}`).empty();
            if (group === 'sin_fecha') {
                const rework = rows.filter(row => row.reproceso);
                const normal = rows.filter(row => !row.reproceso);
                $('#bt-titulo-sin_fecha').text(rework.length && !normal.length ? 'Reproceso sin programar' : 'Sin fecha');
                $list.append(normal.map(row => this.card(row)));
                if (normal.length && rework.length) $list.append($('<h5>', {class: 'srv-seccion-titulo'}).text('Reproceso sin programar'));
                $list.append(rework.map(row => this.card(row)));
            } else $list.append(rows.map(row => this.card(row)));
        });
        $('#bt-carga').text(total ? '' : 'No tienes actividades asignadas.');
    },
    dateTime(value) {
        return SrvFechas.local(value);
    },
    card(row) {
        const [state, chip] = this.states[row.estado] ?? [row.estado, ''];
        const line = (text, style = '') => $('<p>', {class: `mb-1 ${style}`, text});
        const $badges = $('<div>', {class: 'srv-chips'}).append($('<span>', {class: `srv-chip ${chip}`, text: state}));
        if (row.atrasada) $badges.append($('<span>', {class: 'srv-chip srv-chip-cancelado', text: 'Atrasada'}));
        if (row.reproceso) $badges.append($('<span>', {class: 'srv-chip srv-chip-curso'}).text(row.rechazo_calidad ? `Reproceso · intento ${row.rechazo_calidad.intento}` : 'Reproceso'));
        if (row.origen === 'adicional') $badges.append($('<span>', {class: 'srv-chip srv-chip-info', text: 'Adicional'}));
        const $body = $('<div>', {class: 'srv-card-body'}).append($('<h5>', {class: 'srv-tarea-titulo', text: row.actividad}), $badges,
            line(`${row.folio} · ${row.vin_modelo ?? 'Modelo sin dato'}`), $('<p>', {class: 'mb-1 srv-tenue'}).append('VIN ', $('<span>', {class: 'srv-mono', text: row.vin})));
        if (row.programado_inicio) $body.append(line(`Programada: ${this.dateTime(row.programado_inicio)} a ${this.dateTime(row.programado_fin)}`));
        if (row.lugar) $body.append(line(`Lugar: ${row.lugar}`));
        if (row.motivo) $body.append(line(`Esperando: ${row.motivo}${row.motivo_detalle ? ` (${row.motivo_detalle})` : ''}`));
        const activeExtra = row.tramos?.some(segment => !segment.fin && segment.es_extra);
        if (row.desde) $body.append(line(`${state}${activeExtra ? ' · Hora extra' : ''} desde ${this.dateTime(row.desde)}`, 'fw-bold'));
        const elapsed = row.estado === 'sin_iniciar' && Number(row.horas_actividad) === 0 ? '' : ` · Con pausas y esperas: ${row.horas_actividad} h`;
        $body.append(line(`Estimado: ${row.horas_estimadas} h · Trabajado: ${row.horas_hombre} h${elapsed}`, 'srv-tenue'));
        if (row.reproceso && row.rechazo_calidad) $body.append(this.rejection(row.rechazo_calidad));
        const actions = Sys_Core.Auth.hasPermissions(MODS.SRV_BANDEJA, 'u') ? row.acciones.filter(action => Object.hasOwn(this.actions, action)) : [];
        const note = this.note(row);
        if (note) $body.append(line(note, 'alert alert-warning py-2 mt-2'));
        if (actions.length) {
            const $actions = $('<div>', {class: 'd-grid gap-2 mt-3'});
            actions.forEach(action => {
                const $button = $('<button>', {type: 'button', class: `btn srv-btn ${this.actions[action][2]}`,
                    text: this.actions[action][0], 'data-avance': action}).data('row', row);
                if (['iniciar', 'reanudar'].includes(action)) {
                    const $extra = $('<input>', {type: 'checkbox', class: 'form-check-input me-2'});
                    $actions.append($('<label>', {class: 'form-check'}).append($extra, document.createTextNode('Hora extra')));
                    $button.data('extra', $extra);
                }
                $actions.append($button);
            });
            $body.append($actions);
        }
        return $('<div>', {class: 'srv-card srv-tarea'}).append($body);
    },
    rejection(rejection) {
        const $block = $('<div>', {class: 'srv-item mt-3'}).append($('<h6>', {class: 'fw-semibold'}).text('Qué corregir'));
        if (rejection.puntos.length) {
            const $list = $('<ul>', {class: 'mb-2 ps-3'});
            rejection.puntos.forEach(point => {
                const $item = $('<li>').append($('<strong>').text(point.etiqueta));
                if (point.comentario) $item.append($('<span>').text(` · ${point.comentario}`));
                $list.append($item);
            });
            $block.append($list);
        }
        if (rejection.observaciones) $block.append($('<p>', {class: 'mb-2'}).text(rejection.observaciones));
        $block.append($('<p>', {class: 'srv-tenue small mb-2'}).text(`Rechazado por ${rejection.usuario ?? 'Sin usuario'} · ${SrvFechas.utc(rejection.created_at)}`));
        const files = rejection.evidencias || [];
        if (files.length) {
            const url = file => `${Sys_Core.Config.baseUrl}/api/v1/service-orders/evidences/${encodeURIComponent(file.idevidencia)}/file`;
            const $photos = $('<div>', {class: 'srv-miniaturas'});
            files.forEach(file => {
                const name = file.nombre_original || 'Evidencia';
                const $link = SrvVisor.link(file, files, url, name);
                if (SrvVisor.isImage(file)) $link.empty().append($('<img>', {class: 'srv-miniatura', src: url(file), alt: name, loading: 'lazy'}));
                $photos.append($link);
            });
            $block.append($photos);
        }
        return $block;
    },
    note(row) {
        if (row.estado === 'manual') return 'Sus tiempos se capturan en la OT. Consulta al coordinador.';
        if (['registrada', 'inspeccionada', 'por_autorizar'].includes(row.estatus)) return 'La OT aún no está autorizada';
        if (row.estatus === 'adicional_por_autorizar' && row.estado !== 'trabajo') return 'Hay un trabajo adicional por autorizar. Podrás continuar cuando se resuelva.';
        return '';
    },
    act($button) {
        if (this.sending) return;
        const action = $button.attr('data-avance');
        const row = $button.data('row');
        this.current = {action, id: row.idactividad};
        if (!this.actions[action][3]) {
            const $extra = $button.data('extra');
            return this.send($extra ? {es_extra: $extra.prop('checked')} : {}, $button);
        }
        const waiting = action === 'en_proceso';
        $('#form-avance')[0].reset();
        $('#titulo-avance').text(this.actions[action][0]);
        $('#avance-datos').text(`${row.folio} · ${row.actividad}`);
        $('#avance-espera').prop('disabled', !waiting).toggleClass('d-none', !waiting);
        this.reviewSegments(action === 'terminar' ? row.tramos || [] : []);
        $('#form-avance :submit').text(this.actions[action][0]);
        this.updateDetail();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-avance')).show();
    },
    reviewSegments(segments) {
        const $review = $('#avance-tramos').empty().toggleClass('d-none', !segments.length);
        this.review = [];
        segments.forEach((segment, index) => {
            const locked = segment.origen_extra === 'coordinador';
            const $item = $('<div>', {class: 'srv-item mb-2'}).append(
                $('<p>', {class: 'mb-1 fw-semibold'}).text(`${this.dateTime(segment.inicio)} a ${segment.fin ? this.dateTime(segment.fin) : 'ahora'}`));
            const $mark = $('<input>', {type: 'checkbox', class: 'form-check-input me-2'})
                .prop('checked', segment.es_extra).prop('disabled', locked);
            const $status = $('<span>', {class: 'srv-tenue ms-2'});
            const update = () => $status.text(locked ? 'Definida por el coordinador' : $mark.prop('checked') ? 'Extra' : 'Normal');
            $mark.on('change', update);
            update();
            $item.append($('<label>', {class: 'form-check'}).append($mark, document.createTextNode('Hora extra'), $status));
            const entry = {segment, $mark};
            const previous = this.review[index - 1];
            if (previous && !previous.segment.es_extra && segment.es_extra && previous.segment.fin === segment.inicio
                && !locked && previous.segment.origen_extra !== 'coordinador') {
                const initial = segment.inicio.replace(' ', 'T');
                const $cut = $('<input>', {type: 'datetime-local', step: '1', class: 'form-control', required: true}).val(initial);
                const toggle = () => {
                    const changed = previous.$mark.prop('checked') || !$mark.prop('checked');
                    $cut.prop('disabled', changed);
                    if (changed) $cut.val(initial);
                };
                previous.$mark.on('change', toggle);
                $mark.on('change', toggle);
                $item.append($('<label>', {class: 'form-label d-block mt-2', text: 'Corte entre normal y extra'}).append($cut));
                entry.$cut = $cut;
            }
            this.review.push(entry);
            $review.append($item);
        });
    },
    reviewPayload() {
        const marcas = [];
        const cortes = [];
        this.review.forEach(({segment, $mark, $cut}, index) => {
            const marked = $mark.prop('checked');
            if (!$mark.prop('disabled') && marked !== segment.es_extra) {
                marcas.push({idtramo: segment.idtramo, es_extra: marked});
            }
            if (!$cut || $cut.prop('disabled')) return;
            const value = $cut.val();
            const corte = value.replace('T', ' ') + (value.length === 16 ? ':00' : '');
            if (corte !== segment.inicio) {
                cortes.push({id_normal: this.review[index - 1].segment.idtramo, id_extra: segment.idtramo, corte});
            }
        });
        return {marcas, cortes};
    },
    updateDetail() {
        const required = $('#avance-motivo').val() === 'otro';
        $('#avance-detalle').prop('required', required);
        $('#avance-detalle-obligatorio').toggleClass('d-none', !required);
    },
    submit($form) {
        const payload = {observaciones: $('#avance-observaciones').val().trim()};
        if (this.current.action === 'terminar') Object.assign(payload, this.reviewPayload());
        if (this.current.action === 'en_proceso') Object.assign(payload, {motivo: $('#avance-motivo').val(), motivo_detalle: $('#avance-detalle').val().trim()});
        this.send(payload, $form.find(':submit'));
    },
    send(payload, $button) {
        if (this.sending) return;
        this.sending = true;
        const {action, id} = this.current;
        Sys_Core.Net.post({url: `${this.api}/${id}/${this.actions[action][1]}`, payload, $btn: $button, onDone: res => {
            bootstrap.Modal.getInstance(document.getElementById('modal-avance'))?.hide();
            const notices = res.data?.avisos || [];
            if (notices.length) {
                const $body = $('<div>');
                notices.forEach(text => $body.append($('<p>', {text})));
                Sys_Core.UI.alert('Avance registrado, con avisos', $body[0], 'info');
            }
            this.load();
        }});
    }
};

$(document).ready(() => SrvBandeja.init());
