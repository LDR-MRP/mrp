const SrvOrdenShow = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    data: null,
    users: [],
    catalogsReady: false,
    checklists: {},
    checklistLoading: {},
    // Límites del envío (inspección o dictamen): PHP descarta sin avisar lo que pase de max_file_uploads o post_max_size.
    maxFiles: 20,
    maxBytes: 100 * 1024 * 1024,
    maxItemPhotos: 3,
    optionLabels: {ok: 'OK', con_observacion: 'Con observación', no_aplica: 'No aplica', aprobado: 'Aprobado', rechazado: 'Rechazado'},
    optionTones: {ok: 'srv-chip-hecho', aprobado: 'srv-chip-hecho', con_observacion: 'srv-chip-curso', rechazado: 'srv-chip-cancelado'},
    sequence: 0,
    actions: {
        inspeccionar: ['Registrar inspección', 'inspection', 'w'],
        enviar_autorizacion: ['Enviar a autorización', 'submit', 'w'],
        autorizar: ['Autorizar', 'approve', 'u'],
        no_autorizar: ['No autorizar', 'reject', 'u'],
        iniciar: ['Iniciar trabajos', 'start', 'w'],
        solicitar_adicional: ['Solicitar adicional', 'extras', 'w'],
        autorizar_adicional: ['Autorizar adicional', 'approve', 'u'],
        rechazar_adicional: ['Rechazar adicional', 'reject', 'u'],
        enviar_calidad: ['Enviar a calidad', 'send-to-quality', 'w'],
        // D42: un solo botón; el resultado se deriva del checklist.
        dictamen_calidad: ['Dictamen de calidad', 'quality', 'u'],
        cerrar: ['Cerrar OT', 'close', 'u'],
        cancelar: ['Cancelar OT', 'cancel', 'd']
    },
    // Solo presentación: avance del flujo y textos del historial.
    flow: {registrada: 'Registrada', inspeccionada: 'Inspeccionada', por_autorizar: 'Por autorizar', autorizada: 'Autorizada', en_proceso: 'En proceso', en_calidad: 'En calidad', liberada: 'Liberada', finalizada: 'Finalizada'},
    tones: {inspeccionada: 'info', autorizada: 'info', en_calidad: 'info', por_autorizar: 'curso', en_proceso: 'curso', adicional_por_autorizar: 'curso', liberada: 'hecho', finalizada: 'hecho', cancelada: 'cancelado'},
    historyLabels: {abrir: 'Abrió la OT', inspeccionar: 'Registró la inspección', enviar_autorizacion: 'Envió a autorización', autorizar: 'Autorizó', no_autorizar: 'No autorizó', iniciar: 'Inició los trabajos', solicitar_adicional: 'Solicitó un adicional', autorizar_adicional: 'Autorizó un adicional', rechazar_adicional: 'Rechazó un adicional', enviar_calidad: 'Envió a calidad', aprobar_calidad: 'Aprobó calidad', rechazar_calidad: 'Rechazó calidad', cerrar: 'Cerró la OT', cancelar: 'Canceló la OT'},
    init() {
        Sys_Core.Auth.validateSession();
        this.id = Number($('#srv-orden-detalle').attr('data-idorden'));
        if (!Number.isInteger(this.id) || this.id < 1) return;
        this.installSafeResponses();
        this.bind();
        this.load();
        this.loadCatalogs();
        this.loadReview();
    },
    // Net.post no expone onError. Este filtro se limita a la API de esta pantalla.
    // UI.alert admite un nodo DOM: todos los mensajes remotos se insertan como texto.
    installSafeResponses() {
        $.ajaxPrefilter((options) => {
            if (options.url !== this.api && !options.url.startsWith(`${this.api}/`)) return;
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
                if (xhr.status === 409 && options.type.toUpperCase() !== 'GET') this.load();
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
        const title = xhr.status === 409 ? 'Conflicto de proceso' : xhr.status === 422 ? 'Datos inválidos' : 'Error de solicitud';
        Sys_Core.UI.alert(title, $body[0], 'warning');
    },
    can(action) {
        if (action === 'dictamen_calidad') return this.can('aprobar_calidad') || this.can('rechazar_calidad');
        return !!this.data && (this.data.acciones_permitidas || []).includes(action);
    },
    bind() {
        $('#srv-orden-detalle').on('click', '[data-ot-action]', e => this.openAction($(e.currentTarget)));
        $('#ot-ver-historial').on('click', e => {
            e.preventDefault();
            bootstrap.Tab.getOrCreateInstance(document.getElementById('ot-tab-historial')).show();
            document.getElementById('ot-tab-historial').focus();
        });
        $('#editar-datos').on('click', () => {
            if (!this.data) return;
            $('#form-datos')[0].reset();
            this.fillData();
            this.modal('modal-datos');
        });
        $('#form-datos').on('submit', e => {
            e.preventDefault();
            if (!this.data || !['registrada', 'inspeccionada'].includes(this.data.estatus)) return;
            const payload = this.values($(e.currentTarget));
            payload.responsableid = payload.responsableid === '' ? null : Number(payload.responsableid);
            payload.kilometraje = payload.kilometraje === '' ? null : Number(payload.kilometraje);
            payload.fecha_compromiso = payload.fecha_compromiso || null;
            this.save('', payload, $(e.currentTarget).find(':submit'), 'PUT');
        });
        $('#form-alcance').on('submit', e => {
            e.preventDefault();
            if (this.data?.estatus !== 'inspeccionada') return;
            const actividades = $('#alcance-actividades > .actividad').map((i, el) => {
                const $row = $(el);
                return {...this.values($row.children('.actividad-campos')), ...this.idField($row, 'idactividad'), campos: this.technicalValues($row.children('.campos-tecnicos')), materiales: this.materials($row.find('tbody.materiales'))};
            }).get();
            this.save('scope', {fecha_compromiso: $('#alcance-fecha').val(), actividades, materiales_generales: this.generalMaterials()}, $('#guardar-alcance'), 'PUT');
        });
        $('#agregar-actividad').on('click', () => this.activityEditor({}));
        $('#agregar-material-adicional').on('click', () => this.materialEditor($('#adicional-materiales'), {}));
        $('#srv-orden-detalle').on('click', '.agregar-material', e => { this.materialRow($(e.currentTarget).closest('.actividad').find('tbody.materiales'), {}); this.scopeTotals(); });
        $('#srv-orden-detalle').on('click', '.quitar-fila', e => { $(e.currentTarget).closest('.fila-editable').remove(); this.scopeTotals(); });
        $('#form-alcance').on('input', 'input[type=number]', () => this.scopeTotals());
        $('#form-asignaciones').on('submit', e => {
            e.preventDefault();
            if (!this.can('iniciar') || !this.catalogsReady) return;
            const asignaciones = $('#ejecucion-asignaciones select').map((i, el) => ({idactividad: Number($(el).data('idactividad')), tecnicoid: Number($(el).val())})).get();
            this.save('start', {asignaciones}, $(e.currentTarget).find(':submit'));
        });
        $('#form-ejecucion').on('submit', e => {
            e.preventDefault();
            if (this.data?.estatus !== 'en_proceso') return;
            const actividades = this.executionRows($('#ejecucion-actividades > .ejecucion-actividad'), 'idactividad');
            const materiales = this.executionRows($('#ejecucion-materiales > .ejecucion-material'), 'idmaterial');
            if (!actividades.length && !materiales.length) return Sys_Core.UI.notify('No hay datos por guardar.', 'warning');
            this.save('execution', {actividades, materiales}, $('#guardar-ejecucion'), 'PUT');
        });
        $('#form-inspeccion').on('submit', e => {
            e.preventDefault();
            if (!this.can('inspeccionar') || !this.checklists.inspeccion_inicial) return;
            if (!this.filesReady($(e.currentTarget), true)) return;
            const payload = new FormData(e.currentTarget);
            payload.set('respuestas', JSON.stringify(this.answers($('#checklist-inspeccion'))));
            this.save('inspection', payload, $(e.currentTarget).find(':submit'));
        });
        $('.form-comentario').on('submit', e => {
            e.preventDefault();
            const $form = $(e.currentTarget);
            const action = $form.data('action');
            if (!this.can(action)) return;
            this.save($form.data('endpoint'), {comentario: $form.find('textarea').val().trim()}, $form.find(':submit'));
        });
        $('#form-adicional').on('submit', e => {
            e.preventDefault();
            if (!this.can('solicitar_adicional')) return;
            this.save('extras', {...this.values($(e.currentTarget).find('.modal-body'), true), campos: this.technicalValues($('#adicional-campos')), materiales: this.materials($('#adicional-materiales'))}, $(e.currentTarget).find(':submit'));
        });
        $('#form-calidad').on('submit', e => {
            e.preventDefault();
            const state = this.qualityState();
            if (!['aprobada', 'rechazada'].includes(state) || !this.can(state === 'aprobada' ? 'aprobar_calidad' : 'rechazar_calidad')) return;
            if (state === 'aprobada' && !$('#calidad-pdi')[0].files.length) return Sys_Core.UI.notify('Adjunta el PDI para aprobar.', 'warning');
            if (!this.filesReady($(e.currentTarget))) return;
            const payload = new FormData(e.currentTarget);
            payload.set('respuestas', JSON.stringify(this.answers($('#checklist-calidad'))));
            this.save('quality', payload, $(e.currentTarget).find(':submit'));
        });
        $('#checklist-calidad').on('change', 'select', () => this.updateQuality());
        // Con fotos por reactivo, las fotos generales dejan de ser obligatorias: basta una foto en total.
        $('#checklist-inspeccion').on('change', 'select, input[type=file]', () => {
            $('#inspeccion-fotos').prop('required', !$('#checklist-inspeccion .srv-foto-reactivo:enabled').toArray().some(el => el.files.length));
        });
        $('#form-evidencias').on('submit', e => {
            e.preventDefault();
            if (!this.data || ['finalizada', 'cancelada'].includes(this.data.estatus)) return;
            this.save('evidences', new FormData(e.currentTarget), $('#subir-evidencias'));
        });
    },
    load() {
        const sequence = ++this.sequence;
        this.data = null;
        $('#srv-orden-detalle').attr('aria-busy', 'true');
        $('#ot-carga').text('Cargando detalle…');
        $('#srv-orden-detalle fieldset').prop('disabled', true);
        $('#ot-acciones, #accion-inspeccionar, #accion-iniciar').empty();
        Sys_Core.Net.get({url: `${this.api}/${this.id}`, onSuccess: res => {
            if (sequence !== this.sequence) return;
            this.data = res.data;
            this.render();
            $('#ot-carga').text('Detalle actualizado.');
        }, onComplete: () => {
            if (sequence !== this.sequence) return;
            $('#srv-orden-detalle').attr('aria-busy', 'false');
            if (!this.data) $('#ot-carga').text('No se pudo cargar el detalle. Recarga la página para reintentar.');
        }});
    },
    loadCatalogs() {
        Sys_Core.Net.get({url: `${this.api}/catalogs`, onSuccess: res => {
            this.users = res.data.usuarios || [];
            this.catalogsReady = true;
            if (this.data) {
                this.fillUsers($('#datos-responsable'), this.data.responsableid);
                this.renderAssignments();
                this.updateForms();
            }
        }});
    },
    // Checklist de calidad congelado en la OT; vacío si la OT aún no tiene configuración.
    qualityItems() {
        return (this.data?.config_servicio?.checklist || []).map(item => ({...item, opciones: ['aprobado', 'rechazado']}));
    },
    // D42: Pendiente mientras falte un reactivo obligatorio; un rechazado, aunque sea opcional, rechaza. null sin checklist.
    qualityState() {
        const items = this.qualityItems();
        if (!items.length) return null;
        const values = $('#checklist-calidad').children('.checklist-item').map((i, el) => $(el).find('select').val()).get();
        if (items.some((item, i) => item.obligatorio && !values[i])) return 'pendiente';
        return values.includes('rechazado') ? 'rechazada' : 'aprobada';
    },
    // Chip, resultado, PDI (solo al aprobar; deshabilitado no se envía) y botón Guardar según el checklist.
    updateQuality() {
        const state = this.qualityState();
        const approved = state === 'aprobada';
        const rejected = state === 'rechazada';
        const [chip, tone] = approved ? ['Aprobada', 'hecho'] : rejected ? ['Rechazada', 'cancelado'] : ['Pendiente', 'info'];
        $('#calidad-resultado').text(chip).attr('class', `srv-chip srv-chip-${tone}`);
        $('#calidad-valor').val(approved || rejected ? state : '');
        $('#calidad-pdi-bloque').toggleClass('d-none', !approved);
        $('#calidad-pdi').prop({disabled: !approved, required: approved});
        if (!approved) $('#calidad-pdi').val('');
        $('#calidad-guardar').prop('disabled', !approved && !rejected)
            .text(approved ? 'Aprobar calidad' : rejected ? 'Rechazar calidad' : 'Completa el checklist')
            .toggleClass('srv-btn-primario', !rejected).toggleClass('srv-btn-peligro', rejected);
    },
    // Checklist de inspección inicial congelado (OT de versión 2); null en las OT de versión 1.
    initialItems() {
        const checklist = this.data?.config_servicio?.checklist_inicial;
        return Number(this.data?.config_servicio?.version) === 2 && Array.isArray(checklist)
            ? checklist.map(item => ({...item, opciones: ['ok', 'con_observacion']})) : null;
    },
    itemLabel(clave, etapa = 'calidad') {
        const items = etapa === 'inspeccion' ? this.initialItems() || this.checklists.inspeccion_inicial || [] : this.qualityItems();
        return items.find(item => item.clave === clave)?.descripcion ?? clave;
    },
    // Las OT de versión 2 usan su checklist congelado; las de versión 1, los 9 puntos de la API.
    setupInspection() {
        if (this.checklists.inspeccion_inicial) return;
        const items = this.initialItems();
        if (!items) return this.loadChecklist('inspeccion_inicial');
        this.checklists.inspeccion_inicial = items;
        this.renderChecklist($('#checklist-inspeccion'), 'inspeccion_inicial', items, {negative: 'con_observacion', title: 'Checklist de inspección inicial'});
    },
    loadChecklist(type) {
        if (this.checklists[type] || this.checklistLoading[type]) return;
        this.checklistLoading[type] = true;
        Sys_Core.Net.get({url: `${this.api}/checklists/${type}`, onSuccess: res => {
            this.checklists[type] = res.data;
            this.renderChecklist($('#checklist-inspeccion'), type, res.data);
            this.updateForms();
        }, onComplete: () => { this.checklistLoading[type] = false; }});
    },
    // negative: respuesta que exige de 1 a 3 fotos del reactivo; con ella las opciones llevan etiqueta.
    renderChecklist($container, prefix, items, {negative = null, title = null} = {}) {
        $container.empty();
        if (title) $container.append($('<h6>', {class: 'srv-item-titulo', text: title}));
        (items || []).forEach((item, index) => {
            const $row = $('<div>', {class: 'checklist-item mb-3'}).data('clave', item.clave);
            const id = `${prefix}-${index}`;
            $row.append($('<label>', {for: id, class: 'form-label', text: item.descripcion}));
            const $select = $('<select>', {id, class: 'form-select mb-2', required: !!item.obligatorio}).append($('<option>', {value: '', text: 'Seleccionar'}));
            (item.opciones || []).forEach(option => $select.append($('<option>', {value: option, text: negative ? this.optionLabels[option] ?? option : option})));
            const $comment = $('<input>', {type: 'text', class: 'form-control', placeholder: 'Comentario', 'aria-label': `Comentario: ${item.descripcion}`});
            // Un reactivo opcional sin contestar no se envía: si lleva comentario, pide también la respuesta.
            $comment.on('input', () => $select.prop('required', !!item.obligatorio || $comment.val().trim() !== ''));
            $row.append($select, $comment);
            if (negative) {
                // Deshabilitado, FormData lo omite.
                const $photo = $('<input>', {type: 'file', name: `foto_reactivo[${item.clave}][]`, accept: 'image/*', multiple: true, required: true, disabled: true, class: 'form-control srv-foto-reactivo'}).data('descripcion', item.descripcion);
                const $label = $('<label>', {class: 'form-label d-none mt-2 w-100', text: `Fotos de ${item.descripcion} (de 1 a ${this.maxItemPhotos})`}).append($photo);
                $select.on('change', () => {
                    const shown = $select.val() === negative;
                    $label.toggleClass('d-none', !shown);
                    $photo.prop('disabled', !shown);
                    if (!shown) $photo.val('');
                });
                $row.append($label);
            }
            $container.append($row);
        });
    },
    warn(message) {
        Sys_Core.UI.alert('Revisa los archivos', $('<p>', {text: message})[0], 'warning');
    },
    // Fotos por reactivo, al menos una foto (inspección), y límite de archivos y tamaño del envío.
    filesReady($form, needsPhoto = false) {
        for (const el of $form.find('.srv-foto-reactivo:enabled').toArray()) {
            const name = $(el).data('descripcion');
            if (!el.files.length) return this.warn(`Adjunta al menos una foto de: ${name}.`), false;
            if (el.files.length > this.maxItemPhotos) return this.warn(`Máximo ${this.maxItemPhotos} fotos por reactivo: ${name} tiene ${el.files.length}.`), false;
        }
        const files = $form.find('input[type=file]:enabled').toArray().flatMap(el => Array.from(el.files));
        if (needsPhoto && !files.length) return this.warn('Se requiere al menos una foto.'), false;
        if (files.length > this.maxFiles) return this.warn(`Máximo ${this.maxFiles} archivos por envío, contando fotos generales, fotos por reactivo y PDI. Seleccionaste ${files.length}.`), false;
        const bytes = files.reduce((sum, file) => sum + file.size, 0);
        if (bytes > this.maxBytes) return this.warn(`Los archivos suman ${(bytes / 1048576).toFixed(1)} MB y el máximo por envío es 100 MB, contando fotos generales, fotos por reactivo y PDI.`), false;
        return true;
    },
    answers($container) {
        return $container.children('.checklist-item').map((i, el) => ({clave: $(el).data('clave'), valor: $(el).find('select').val(), comentario: $(el).find('input[type=text]').val().trim()})).get().filter(answer => answer.valor !== '');
    },
    render() {
        const d = this.data;
        const fields = {folio: d.folio, ruta: d.folio, vin: d.vin, estatus: d.estatus_label || d.estatus, tipo: d.tipo_servicio_label, solicitante: d.solicitante, responsable: d.responsable, ubicacion: d.ubicacion || 'Sin ubicación', kilometraje: d.kilometraje == null ? null : `${d.kilometraje} km`, compromiso: this.date(d.fecha_compromiso), creada: d.created_at ? this.dateTime(d.created_at) : null, solicitud: d.descripcion_solicitud, estimado: this.money(d.total_estimado),
            // Real acumulado (costos.real.total); total_real solo se fija al cerrar. Antes de iniciar no hay real.
            real: d.costos?.real && !['registrada', 'inspeccionada', 'por_autorizar', 'autorizada'].includes(d.estatus) ? this.money(d.costos.real.total) : '—'};
        Object.entries(fields).forEach(([key, value]) => $(`#ot-${key}`).text(value ?? '—'));
        $('#ot-estatus').attr('class', `srv-chip ${this.tone(d.estatus)}`);
        $('#ot-vehiculo').text(d.vehiculo ? ['marca', 'modelo', 'anio', 'color'].map(key => d.vehiculo[key] ?? '—').join(' · ') : 'Vehículo no disponible');
        this.renderProgress();
        this.renderIndicators();
        this.renderRecent();
        this.fillData();
        $('#alcance-fecha').val(d.fecha_compromiso || '');
        const read = {responsable: d.responsable, ubicacion: d.ubicacion, kilometraje: d.kilometraje == null ? null : `${d.kilometraje} km`, fecha: d.fecha_compromiso ? this.date(d.fecha_compromiso) : null, descripcion: d.descripcion_solicitud};
        Object.entries(read).forEach(([key, value]) => $(`#lectura-${key}`).text(value || '—'));
        $('#alcance-actividades, #alcance-generales, #alcance-adicionales, #ejecucion-actividades, #ejecucion-materiales').empty();
        (d.actividades || []).forEach((activity, index) => {
            if (activity.origen === 'original') this.activityEditor(activity);
            else this.renderExtra(activity);
            this.renderExecution(activity, index + 1);
        });
        // Materiales de uso general: ya no se capturan; los que la OT tenga se ven en lectura y conservan su consumo en Ejecución.
        $('#alcance-adicionales-bloque').toggleClass('d-none', !(d.actividades || []).some(activity => activity.origen !== 'original'));
        if ((d.materiales_generales || []).length) $('#alcance-generales').append(this.generalsBlock());
        (d.materiales_generales || []).forEach(material => this.executionMaterial(material, 'Materiales de uso general (registro anterior)'));
        if (!$('#ejecucion-materiales').children().length) $('#ejecucion-materiales').append($('<tr>').append($('<td>', {colspan: 7, class: 'srv-tenue', text: 'Sin materiales.'})));
        $('#ejecucion-total-estimado').text(this.money(d.costos?.estimado?.materiales));
        $('#ejecucion-total-real').text(this.money(d.costos?.real?.materiales));
        this.scopeTotals();
        this.renderScopeRead();
        this.renderAssignments();
        this.setupInspection();
        this.renderInspections();
        this.renderCosts();
        this.renderEvidences();
        const $history = $('#ot-historial').empty();
        (d.historial || []).forEach(item => {
            const $row = $('<tr>');
            [this.dateTime(item.created_at), item.usuario, this.historyLabels[item.accion] ?? item.accion, this.statusLabel(item.estatus_anterior), this.statusLabel(item.estatus_nuevo), item.comentario || null]
                .forEach(text => $row.append($('<td>', {text: text ?? '—'})));
            $history.append($row);
        });
        this.renderActions();
        this.updateForms();
        Sys_Core.Auth.applyUIPermissions();
    },
    tone(status) {
        return this.tones[status] ? `srv-chip-${this.tones[status]}` : '';
    },
    statusLabel(status) {
        return status == null ? null : (this.flow[status] ?? {adicional_por_autorizar: 'Adicional por autorizar', cancelada: 'Cancelada'}[status] ?? status);
    },
    /** Avance del flujo; un adicional por autorizar sigue en proceso y la cancelada solo lleva su chip. */
    renderProgress() {
        const status = this.data.estatus === 'adicional_por_autorizar' ? 'en_proceso' : this.data.estatus;
        const steps = Object.keys(this.flow);
        const current = steps.indexOf(status);
        const $bar = $('#ot-avance').empty().toggleClass('d-none', current < 0);
        steps.forEach((key, index) => {
            const $step = $('<li>', {text: this.flow[key]});
            if (index < current || (index === current && key === 'finalizada')) $step.addClass('srv-hecho');
            else if (index === current) $step.addClass('srv-actual').attr('aria-current', 'step');
            $bar.append($step);
        });
    },
    /** Ejecutables: originales y adicionales autorizados. */
    executable() {
        return (this.data.actividades || []).filter(activity => activity.origen === 'original' || activity.estatus_autorizacion === 'autorizada');
    },
    hours(value) {
        return `${Math.round(Number(value || 0) * 100) / 100} h`;
    },
    renderIndicators() {
        const d = this.data;
        let notice = '';
        let warn = 'srv-aviso-curso';
        if (d.fecha_compromiso && !['finalizada', 'cancelada'].includes(d.estatus)) {
            const [year, month, day] = d.fecha_compromiso.split('-').map(Number);
            const now = new Date();
            const days = Math.round((new Date(year, month - 1, day) - new Date(now.getFullYear(), now.getMonth(), now.getDate())) / 86400000);
            if (days < 0) [notice, warn] = ['Vencida', 'srv-aviso-peligro'];
            else if (days === 0) notice = 'Vence hoy';
            else if (days === 1) notice = 'Vence mañana';
        }
        $('#ot-compromiso-aviso').text(notice).attr('class', `srv-indicador-nota ${warn}`);
        const started = ['en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada', 'finalizada'].includes(d.estatus);
        const partial = started && this.executable().some(activity => activity.costo_real == null);
        $('#ot-costo-nota').text(partial ? 'Real parcial: falta mano de obra' : '');
        const real = this.executable().reduce((sum, activity) => sum + Number(activity.horas_reales || 0), 0);
        const planned = this.executable().reduce((sum, activity) => sum + Number(activity.horas_estimadas || 0), 0);
        const percent = planned > 0 ? Math.min(100, Math.round(real / planned * 100)) : 0;
        $('#ot-horas').text(this.hours(real));
        $('#ot-horas-estimadas').text(`de ${this.hours(planned)} estimadas`);
        $('#ot-horas-barra').toggleClass('srv-excede', real > planned).attr('aria-valuenow', percent).children('span').css('width', `${percent}%`);
        $('#ot-horas-nota').text(real > planned ? 'Rebasa lo estimado' : '');
    },
    /** Tramos por revisar de esta OT: solo para quien los revisa (SRV_AGENDA u). */
    loadReview() {
        const allowed = typeof MODS !== 'undefined' && ['r', 'u'].every(permission => Sys_Core.Auth.hasPermissions(MODS.SRV_AGENDA, permission));
        $('#ot-ind-tramos').toggleClass('d-none', !allowed);
        if (!allowed) return;
        Sys_Core.Net.get({url: `${Sys_Core.Config.baseUrl}/api/v1/service-schedule/segments/review`, silent: true, onSuccess: res => {
            const total = (res.data || []).filter(row => Number(row.idorden) === this.id).length;
            $('#ot-tramos').text(total).toggleClass('srv-aviso-peligro', total > 0);
        }});
    },
    /** Últimos cuatro movimientos del historial, del más reciente al más antiguo. */
    renderRecent() {
        const $list = $('#ot-reciente').empty();
        const items = (this.data.historial || []).slice(-4).reverse();
        items.forEach(item => {
            const tone = this.tones[item.estatus_nuevo];
            $list.append($('<li>', {class: tone ? `srv-punto-${tone}` : ''}).append(
                $('<div>', {class: 'fw-semibold', text: `${this.historyLabels[item.accion] ?? item.accion}${item.comentario ? `: «${item.comentario}»` : ''}`}),
                $('<div>', {class: 'srv-tenue', text: `${item.usuario ?? '—'} · ${this.dateTime(item.created_at)}`})));
        });
        if (!items.length) $list.append($('<li>', {class: 'srv-tenue', text: 'Sin movimientos.'}));
    },
    money(value) {
        return value == null ? '—' : Sys_Core.Format.toCurrency(Number(value));
    },
    date(value) {
        return value ? String(value).slice(0, 10).split('-').reverse().join('/') : null;
    },
    field($row, name, label, value, type = 'text', required = false) {
        const $label = $('<label>', {class: 'form-label d-block', text: label});
        const $input = $('<input>', {name, type, class: 'form-control mb-2', required}).val(value ?? '');
        if (type === 'number') $input.attr({min: 0, step: '0.01'});
        if (type === 'datetime-local') $input.attr('step', '1');
        $row.append($label.append($input));
    },
    values($row, direct = false) {
        const data = {};
        const $fields = direct ? $row.children('input, textarea, select') : $row.find('[name]');
        $fields.each((i, el) => {
            const $input = $(el);
            const value = String($input.val() ?? '').trim();
            if (el.type === 'number') data[el.name] = value === '' ? null : Number(value);
            else if (el.type === 'datetime-local') data[el.name] = value ? `${value.replace('T', ' ')}${value.length === 16 ? ':00' : ''}` : null;
            else data[el.name] = value;
        });
        return data;
    },
    idField($row, key) {
        const id = Number($row.data(key));
        return id > 0 ? {[key]: id} : {};
    },
    materialEditor($container, material) {
        const $row = $('<div>', {class: 'material fila-editable srv-item'}).data('idmaterial', material.idmaterial);
        this.field($row, 'descripcion', 'Material', material.descripcion, 'text', true);
        this.field($row, 'unidad', 'Unidad', material.unidad, 'text', true);
        this.field($row, 'cantidad_estimada', 'Cantidad estimada', material.cantidad_estimada, 'number', true);
        this.field($row, 'costo_unitario_estimado', 'Costo unitario estimado', material.costo_unitario_estimado, 'number', true);
        $row.append($('<button>', {type: 'button', class: 'btn srv-btn srv-btn-peligro quitar-fila', text: 'Quitar material', 'data-permiso': 'SRV_ORDENES|w'}));
        $container.append($row);
    },
    materials($container) {
        return $container.children('.material').map((i, el) => ({...this.values($(el)), ...this.idField($(el), 'idmaterial')})).get();
    },
    // Datos generales del modal, con los valores vigentes de la OT.
    fillData() {
        const d = this.data;
        this.fillUsers($('#datos-responsable'), d.responsableid);
        $('#datos-ubicacion').val(d.ubicacion ?? '');
        $('#datos-kilometraje').val(d.kilometraje ?? '');
        $('#datos-fecha').val(d.fecha_compromiso || '');
        $('#datos-descripcion').val(d.descripcion_solicitud || '');
    },
    // Fila editable de material del alcance: mismos name y atributos que materialEditor().
    materialRow($tbody, material) {
        const $row = $('<tr>', {class: 'material fila-editable'}).data('idmaterial', material.idmaterial);
        [['descripcion', 'Material', 'text'], ['unidad', 'Unidad', 'text'], ['cantidad_estimada', 'Cantidad estimada', 'number'], ['costo_unitario_estimado', 'Costo unitario estimado', 'number']].forEach(([name, label, type]) => {
            const $input = $('<input>', {name, type, class: 'form-control', required: true, 'aria-label': label}).val(material[name] ?? '');
            if (type === 'number') $input.attr({min: 0, step: '0.01'});
            $row.append($('<td>').append($input));
        });
        $row.append($('<td>', {class: 'text-end subtotal'}), $('<td>').append($('<button>', {type: 'button', class: 'btn srv-btn srv-btn-peligro quitar-fila', text: 'Quitar', 'aria-label': 'Quitar material', 'data-permiso': 'SRV_ORDENES|w'})));
        $tbody.append($row);
    },
    materialsTable(rows, editable, totalLabel) {
        const $tbody = $('<tbody>', {class: editable ? 'materiales' : ''});
        const heads = ['Material', 'Unidad', 'Cantidad estimada', 'Costo unitario', 'Subtotal'];
        const $head = $('<tr>').append(heads.map(text => $('<th>', {scope: 'col', class: text === 'Subtotal' ? 'text-end' : '', text})));
        if (editable) $head.append($('<th>', {scope: 'col'}).append($('<span>', {class: 'visually-hidden', text: 'Quitar'})));
        if (editable) rows.forEach(material => this.materialRow($tbody, material));
        else rows.forEach(material => $tbody.append($('<tr>').append(
            [material.descripcion, material.unidad, material.cantidad_estimada, this.money(material.costo_unitario_estimado)].map(text => $('<td>', {text: text ?? '—'})),
            $('<td>', {class: 'text-end', text: this.money(this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado))}))));
        if (!editable && !rows.length) $tbody.append($('<tr>').append($('<td>', {colspan: 5, class: 'srv-tenue', text: 'Sin materiales.'})));
        const total = rows.reduce((sum, material) => sum + this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado), 0);
        const $foot = $('<tr>').append($('<th>', {scope: 'row', colspan: 4, text: totalLabel}), $('<td>', {class: 'text-end total-materiales', text: this.money(total)}));
        if (editable) $foot.append($('<td>'));
        return $('<div>', {class: 'table-responsive srv-tabla-marco mb-2'}).append($('<table>', {class: 'table srv-tabla'}).append($('<thead>').append($head), $tbody, $('<tfoot>').append($foot)));
    },
    // Los materiales de uso general se reenvían sin cambios al guardar el alcance, para no borrarlos.
    generalMaterials() {
        const number = value => value == null || String(value).trim() === '' ? null : Number(value);
        return (this.data.materiales_generales || []).map(material => ({descripcion: String(material.descripcion ?? '').trim(), unidad: String(material.unidad ?? '').trim(),
            cantidad_estimada: number(material.cantidad_estimada), costo_unitario_estimado: number(material.costo_unitario_estimado), ...(Number(material.idmaterial) > 0 ? {idmaterial: Number(material.idmaterial)} : {})}));
    },
    generalsBlock() {
        return $('<div>').append($('<h6>', {text: 'Materiales de uso general (registro anterior)'}),
            this.materialsTable(this.data.materiales_generales || [], false, 'Total de materiales de uso general'));
    },
    subtotal(quantity, cost) {
        return (Number(quantity) || 0) * (Number(cost) || 0);
    },
    // Subtotales y totales del alcance en edición; se recalculan con cada cambio.
    scopeTotals() {
        const sumRows = $tbody => $tbody.children('.material').toArray().reduce((sum, el) => {
            const value = this.subtotal($(el).find('[name=cantidad_estimada]').val(), $(el).find('[name=costo_unitario_estimado]').val());
            $(el).children('.subtotal').text(this.money(value));
            return sum + value;
        }, 0);
        let total = 0;
        $('#alcance-actividades > .actividad').each((i, el) => {
            const materials = sumRows($(el).find('tbody.materiales'));
            const activity = (Number($(el).find('.actividad-campos [name=costo_estimado]').val()) || 0) + materials;
            $(el).find('.total-materiales').text(this.money(materials));
            $(el).children('.srv-actividad-total').text(`Total de la actividad: ${this.money(activity)}`);
            total += activity;
        });
        const general = (this.data?.materiales_generales || []).reduce((sum, material) => sum + this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado), 0);
        $('#alcance-total').text(this.money(total + general));
    },
    // Alcance de solo lectura, cuando no se puede editar.
    renderScopeRead() {
        const d = this.data;
        const $read = $('#alcance-lectura').empty();
        $read.append($('<p>').append($('<span>', {class: 'srv-tenue', text: 'Fecha compromiso: '}), document.createTextNode(d.fecha_compromiso ? this.date(d.fecha_compromiso) : '—')));
        const originals = (d.actividades || []).filter(activity => activity.origen === 'original');
        if (!originals.length) $read.append($('<p>', {class: 'srv-tenue', text: 'Sin actividades.'}));
        originals.forEach(activity => {
            const materials = activity.materiales || [];
            const $card = $('<div>', {class: 'srv-item'}).append($('<h6>', {class: 'srv-item-titulo', text: activity.descripcion}));
            const $data = $('<dl>', {class: 'srv-lectura mb-3'});
            [['Horas estimadas', activity.horas_estimadas], ['Mano de obra (estimado)', this.money(activity.costo_estimado)], ...(activity.campos || []).map(field => [field.etiqueta, field.valor])]
                .forEach(([label, value]) => $data.append($('<dt>', {text: label}), $('<dd>', {text: value ?? '—'})));
            const total = (Number(activity.costo_estimado) || 0) + materials.reduce((sum, material) => sum + this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado), 0);
            $card.append($data, this.materialsTable(materials, false, 'Total de materiales'), $('<p>', {class: 'srv-actividad-total', text: `Total de la actividad: ${this.money(total)}`}));
            $read.append($card);
        });
        if ((d.materiales_generales || []).length) $read.append(this.generalsBlock());
        $read.append($('<p>', {class: 'fw-semibold', text: `Total estimado de la OT: ${this.money(d.total_estimado)}`}));
    },
    // Campos congelados en la OT. Sin atributo name: values() no debe mezclarlos con los de la actividad.
    technicalEditor($container, saved = []) {
        (this.data.config_servicio?.campos || []).forEach(field => {
            const current = (saved || []).find(item => item.clave === field.clave);
            const list = field.tipo_dato === 'lista';
            const $input = list
                ? $('<select>', {class: 'form-select mb-2'}).append($('<option>', {value: '', text: 'Seleccionar'}),
                    (field.opciones || []).map(option => $('<option>', {value: option.idopcion, text: option.etiqueta})))
                : $('<input>', {type: field.tipo_dato === 'numero' ? 'number' : 'text', class: 'form-control mb-2'})
                    .attr(field.tipo_dato === 'numero' ? {step: 'any'} : {maxlength: 500});
            $input.addClass('campo-tecnico').prop('required', !!field.obligatorio).data({clave: field.clave, tipo: field.tipo_dato})
                .val((list ? current?.idopcion : current?.valor) ?? '');
            $container.append($('<label>', {class: 'form-label d-block', text: `${field.etiqueta}${field.obligatorio ? ' *' : ''}`}).append($input));
        });
    },
    technicalValues($container) {
        return $container.find('.campo-tecnico').map((i, el) => {
            const value = String($(el).val() ?? '').trim();
            if (value === '') return null;
            return {clave: $(el).data('clave'), valor: $(el).data('tipo') === 'texto' ? value : Number(value)};
        }).get();
    },
    activityEditor(activity) {
        const $row = $('<div>', {class: 'actividad fila-editable srv-item'}).data('idactividad', activity.idactividad);
        const $fields = $('<div>', {class: 'actividad-campos row g-2'});
        [['descripcion', 'Actividad', 'text', 'col-12 col-md-6'], ['horas_estimadas', 'Horas estimadas', 'number', 'col-12 col-md-3'], ['costo_estimado', 'Mano de obra (estimado)', 'number', 'col-12 col-md-3']].forEach(([name, label, type, size]) => {
            const $col = $('<div>', {class: size});
            this.field($col, name, label, activity[name], type, true);
            $fields.append($col);
        });
        const $technical = $('<div>', {class: 'campos-tecnicos'});
        this.technicalEditor($technical, activity.campos);
        $row.append($fields, $technical, $('<p>', {class: 'srv-captura-titulo mt-2', text: 'Materiales de la actividad'}), this.materialsTable(activity.materiales || [], true, 'Total de materiales'),
            $('<p>', {class: 'srv-actividad-total'}),
            $('<div>', {class: 'd-flex flex-wrap gap-2 mt-2'}).append($('<button>', {type: 'button', class: 'btn srv-btn agregar-material', text: 'Agregar material', 'data-permiso': 'SRV_ORDENES|w'}), $('<button>', {type: 'button', class: 'btn srv-btn srv-btn-peligro quitar-fila', text: 'Quitar actividad', 'data-permiso': 'SRV_ORDENES|w'})));
        $('#alcance-actividades').append($row);
        this.scopeTotals();
    },
    renderExtra(activity) {
        const $card = $('<div>', {class: 'srv-item'});
        $card.append($('<h6>', {class: 'srv-item-titulo', text: activity.descripcion}), $('<p>', {class: 'srv-tenue', text: `Autorización: ${activity.estatus_autorizacion ?? '—'} · Horas: ${activity.horas_estimadas ?? '—'} · Mano de obra: ${this.money(activity.costo_estimado)}`}));
        if ((activity.campos || []).length) $card.append($('<div>', {class: 'srv-chips'}).append(activity.campos.map(field => $('<span>', {class: 'srv-chip', text: `${field.etiqueta}: ${field.valor ?? '—'}`}))));
        (activity.materiales || []).forEach(material => $card.append($('<p>', {class: 'mb-1', text: `${material.descripcion} · ${material.cantidad_estimada} ${material.unidad} · ${this.money(material.costo_unitario_estimado)}`})));
        if (activity.estatus_autorizacion === 'pendiente') {
            const $buttons = $('<div>', {class: 'srv-acciones d-flex flex-wrap gap-2 mt-2'}).appendTo($card);
            ['autorizar_adicional', 'rechazar_adicional'].forEach(action => {
                if (this.can(action)) $buttons.append(this.actionButton(action).data('extraId', activity.idactividad));
            });
        }
        $('#alcance-adicionales').append($card);
    },
    fillUsers($select, selected) {
        $select.empty().append($('<option>', {value: '', text: 'Seleccionar'}));
        this.users.forEach(user => $select.append($('<option>', {value: user.idusuario, text: user.nombre})));
        if (selected && !this.users.some(user => Number(user.idusuario) === Number(selected))) {
            $select.append($('<option>', {value: selected, text: 'Asignación actual'}));
        }
        $select.val(selected ?? '');
    },
    renderAssignments() {
        const $container = $('#ejecucion-asignaciones').empty();
        (this.data.actividades || []).filter(activity => activity.origen === 'original').forEach((activity, index) => {
            const id = `asignacion-${index}`;
            const $select = $('<select>', {id, class: 'form-select mb-3', required: true}).data('idactividad', activity.idactividad);
            this.fillUsers($select, activity.programacion?.tecnicoid ?? activity.tecnicoid);
            $container.append($('<label>', {for: id, class: 'form-label', text: activity.descripcion}), $select);
            if (activity.programacion) {
                // Programada: el técnico solo se cambia en la agenda.
                $select.prop('disabled', true).removeClass('mb-3').after($('<p>', {class: 'form-text mb-3', text: `${this.scheduleText(activity.programacion)}. Para cambiar al técnico, reprográmala en la agenda del taller.`}));
            }
        });
    },
    /** Tarjeta de lectura; el bloque Capturar solo aparece en en_proceso, con los mismos campos de siempre. */
    renderExecution(activity, number) {
        const eligible = activity.origen === 'original' || activity.estatus_autorizacion === 'autorizada';
        const capture = eligible && this.data.estatus === 'en_proceso';
        const [state, tone] = this.activityState(activity, eligible);
        const $row = $('<div>', {class: 'srv-item'}).data('idactividad', activity.idactividad);
        $row.append($('<div>', {class: 'srv-item-cabeza'}).append(
            $('<div>').append($('<h6>', {class: 'srv-item-titulo', text: `${number}. ${activity.descripcion}`}), $('<p>', {class: 'mb-0 srv-tenue', text: this.activityMeta(activity)})),
            $('<span>', {class: `srv-chip ${tone}`, text: state})));
        if ((activity.campos || []).length) $row.append($('<div>', {class: 'srv-chips'}).append(activity.campos.map(field => $('<span>', {class: 'srv-chip', text: `${field.etiqueta}: ${field.valor ?? '—'}`}))));
        if (eligible) $row.addClass('ejecucion-actividad');
        this.renderWorkshop($row, activity);
        // Con tramos, los tiempos los mide el taller: solo se capturan costo y observaciones.
        const measured = !!activity.tramos?.length;
        if (measured) $row.data('medida', {fecha_inicio: activity.fecha_inicio});
        if (capture) {
            const $grid = $('<div>', {class: 'row g-2'});
            const cell = (wide = false) => $('<div>', {class: wide ? 'col-12' : 'col-md-6'}).appendTo($grid);
            if (!measured) {
                this.field(cell(), 'fecha_inicio', 'Inicio', (activity.fecha_inicio || '').replace(' ', 'T'), 'datetime-local');
                this.field(cell(), 'fecha_fin', 'Fin', (activity.fecha_fin || '').replace(' ', 'T'), 'datetime-local');
                this.field(cell(), 'horas_reales', 'Horas reales', activity.horas_reales, 'number');
            }
            this.field(cell(), 'costo_real', 'Costo real de mano de obra', activity.costo_real, 'number');
            this.field(cell(true), 'observaciones', 'Observaciones', activity.observaciones);
            $row.append($('<div>', {class: 'srv-captura'}).append($('<p>', {class: 'srv-captura-titulo', text: 'Capturar'}), $grid));
            if (!measured) this.optionalRow($row, ['fecha_inicio'], !!activity.fecha_inicio);
        } else {
            const $read = $('<dl>', {class: 'srv-lectura'});
            const pair = (label, text) => $read.append($('<dt>', {text: label}), $('<dd>', {text: text ?? '—'}));
            if (!measured) pair('Inicio y fin', activity.fecha_inicio ? `${this.dateTime(activity.fecha_inicio)} a ${this.dateTime(activity.fecha_fin)}` : null);
            pair('Costo real de mano de obra', this.money(activity.costo_real));
            pair('Observaciones', activity.observaciones);
            $row.append($read);
        }
        $('#ejecucion-actividades').append($row);
        (activity.materiales || []).forEach(material => this.executionMaterial(material, activity.descripcion, eligible));
    },
    activityMeta(activity) {
        const plan = activity.programacion;
        const parts = [`Técnico: ${activity.tecnico ?? plan?.tecnico ?? 'Sin asignar'}`];
        if (plan) parts.push(plan.lugar ?? 'Sin lugar', `Programada ${this.range(plan.inicio, plan.fin)}`);
        if (activity.origen !== 'original') parts.push('Adicional');
        return parts.join(' · ');
    },
    /** Estado a partir de los tramos: el abierto manda; sin tramos, las fechas capturadas. */
    activityState(activity, eligible) {
        if (!eligible) return activity.estatus_autorizacion === 'rechazada' ? ['Adicional rechazado', 'srv-chip-cancelado'] : ['Adicional por autorizar', 'srv-chip-curso'];
        const segments = activity.tramos || [];
        const open = segments.find(item => !item.fin);
        if (open) {
            const reason = [open.motivo, open.motivo_detalle].filter(Boolean).join(': ');
            return [`${{trabajo: 'Trabajando', pausa: 'En pausa', en_proceso: 'En proceso'}[open.tipo] ?? open.tipo}${reason ? ` · ${reason}` : ''}`, 'srv-chip-curso'];
        }
        if (activity.fecha_fin) return ['Terminada', 'srv-chip-hecho'];
        if (activity.fecha_inicio || segments.length) return ['Iniciada', 'srv-chip-info'];
        return ['Sin iniciar', ''];
    },
    /** Fila de la tabla de materiales: consumo y costo unitario real editables solo en en_proceso. */
    executionMaterial(material, activity, eligible = true) {
        const capture = eligible && this.data.estatus === 'en_proceso';
        const $row = $('<tr>').data('idmaterial', material.idmaterial);
        if (eligible) $row.addClass('ejecucion-material');
        const input = (name, label, value) => $('<input>', {name, type: 'number', min: 0, step: '0.01', class: 'form-control form-control-sm', 'aria-label': `${label}: ${material.descripcion}`}).val(value ?? '');
        const amount = (quantity, cost) => quantity == null || cost == null ? null : Number(quantity) * Number(cost);
        $row.append(
            $('<td>').append($('<div>', {text: material.descripcion}), $('<div>', {class: 'small srv-tenue', text: activity})),
            $('<td>', {text: material.unidad ?? '—'}),
            $('<td>', {class: 'text-end', text: material.cantidad_estimada ?? '—'}),
            $('<td>', {class: 'text-end'}).append(capture ? input('cantidad_consumida', 'Cantidad consumida', material.cantidad_consumida) : document.createTextNode(material.cantidad_consumida ?? '—')),
            $('<td>', {class: 'text-end'}).append(capture ? input('costo_unitario_real', 'Costo unitario real', material.costo_unitario_real) : document.createTextNode(this.money(material.costo_unitario_real))),
            $('<td>', {class: 'text-end', text: this.money(amount(material.cantidad_estimada, material.costo_unitario_estimado))}),
            $('<td>', {class: 'text-end', text: this.money(amount(material.cantidad_consumida, material.costo_unitario_real))}));
        if (capture) this.optionalRow($row, ['cantidad_consumida', 'costo_unitario_real'], material.cantidad_consumida != null || material.costo_unitario_real != null);
        $('#ejecucion-materiales').append($row);
    },
    /** Una fila sin capturar no se envía; al escribir en ella, o si ya tenía datos, exige lo obligatorio. */
    optionalRow($row, required, saved) {
        const $inputs = $row.find('[name]');
        const update = () => {
            const used = saved || $inputs.get().some(el => el.value.trim() !== '');
            $row.data('omitir', !used);
            $inputs.filter((i, el) => required.includes(el.name)).prop('required', used);
        };
        $inputs.on('input change', update);
        update();
    },
    executionRows($rows, key) {
        return $rows.filter((i, el) => !$(el).data('omitir')).map((i, el) => ({...this.values($(el)), ...$(el).data('medida'), ...this.idField($(el), key)})).get();
    },
    // Fecha y hora tal como las guarda el servidor, en hora de México.
    dateTime(value) {
        const [date, time] = String(value ?? '').split(' ');
        return time ? `${date.split('-').reverse().join('/')} ${time.slice(0, 5)}` : '—';
    },
    scheduleText(plan) {
        return `Programada: ${this.dateTime(plan.inicio)} a ${this.dateTime(plan.fin)} · ${plan.tecnico ?? 'Sin técnico'} · ${plan.lugar ?? 'Sin lugar'}`;
    },
    /** Inicio y fin cortos: el día se escribe una vez si no cambia. */
    range(start, end) {
        const [a, b] = [this.dateTime(start), this.dateTime(end)].map(text => text.slice(0, 5) + text.slice(10));
        return a.slice(0, 5) === b.slice(0, 5) ? `${a.slice(0, 5)}, ${a.slice(6)} a ${b.slice(6)}` : `${a} a ${b}`;
    },
    /** Tiempos medidos. Si la API no los pudo leer, la tabla se omite. */
    renderWorkshop($row, activity) {
        const segments = activity.tramos || [];
        if (activity.programacion && !segments.length && !activity.fecha_inicio && this.data.estatus === 'en_proceso') {
            $row.append($('<p>', {class: 'alert alert-warning py-2 mt-3 mb-0', text: 'Si capturas aquí el inicio, el técnico ya no podrá registrar su avance en la bandeja.'}));
        }
        const $foot = $('<div>', {class: 'srv-item-pie'}).append(
            $('<span>', {text: `Horas hombre ${this.hours(activity.horas_reales)} de ${this.hours(activity.horas_estimadas)} estimadas`}),
            $('<span>', {class: 'srv-tenue', text: segments.length ? `Tiempo de la actividad: ${this.elapsed(segments)}` : 'Sin tramos registrados'}));
        if (!segments.length) return $row.append($foot);
        const types = {trabajo: 'Trabajo', pausa: 'Pausa', en_proceso: 'En proceso'};
        const reviews = {por_revisar: 'Por validar', revisado: 'Revisado', corregido: 'Corregido'};
        const $body = $('<tbody>');
        segments.forEach(item => {
            const reason = [item.motivo, item.motivo_detalle].filter(Boolean).join(': ');
            const $line = $('<tr>');
            [item.ciclo, `${types[item.tipo] ?? item.tipo}${reason ? ` (${reason})` : ''}`, item.tecnico ?? '—', this.dateTime(item.inicio), item.fin ? this.dateTime(item.fin) : 'En curso', item.tipo === 'trabajo' ? (item.horas ?? '—') : 'No suma', reviews[item.revision] ?? '—', item.observaciones ?? '—']
                .forEach(text => $line.append($('<td>', {text})));
            $line.children().eq(1).addClass(item.tipo === 'trabajo' ? 'srv-tramo-trabajo' : item.tipo === 'en_proceso' ? 'srv-tramo-curso' : '');
            $body.append($line);
        });
        const $head = $('<tr>').append(['Ciclo', 'Tipo', 'Técnico', 'Inicio', 'Fin', 'Horas', 'Revisión', 'Observaciones'].map(text => $('<th>', {text})));
        $row.append($('<div>', {class: 'table-responsive srv-tabla-marco mt-3'}).append($('<table>', {class: 'table table-sm srv-tabla'}).append($('<thead>').append($head), $body)),
            $('<p>', {class: 'form-text mt-1 mb-0', text: 'Tiempos medidos en el taller. Para cambiarlos, corrige el tramo en la agenda.'}), $foot);
    },
    /** De Iniciar a Terminar, con pausas y esperas; cada ciclo se suma por separado. */
    elapsed(segments) {
        if (segments.some(item => !item.fin)) return 'en curso';
        const time = value => new Date(value.replace(' ', 'T')).getTime();
        const cycles = {};
        segments.forEach(item => (cycles[item.ciclo] ??= []).push(item));
        const total = Object.values(cycles).reduce((sum, items) => sum + Math.max(...items.map(item => time(item.fin))) - Math.min(...items.map(item => time(item.inicio))), 0);
        const minutes = Math.round(total / 60000);
        return `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;
    },
    // Inspección inicial y dictámenes guardados: tabla por reactivo, con sus fotos.
    renderInspections() {
        $('#ot-inspecciones, #ot-dictamenes').empty();
        const results = {aprobada: ['Aprobada', 'srv-chip-hecho'], rechazada: ['Rechazada', 'srv-chip-cancelado']};
        (this.data.inspecciones || []).forEach(item => {
            const initial = item.tipo === 'inicial';
            const evidences = (this.data.evidencias || []).filter(ev => Number(ev.idinspeccion) === Number(item.idinspeccion));
            const answers = item.respuestas || [];
            const $card = $('<div>', {class: 'srv-item'});
            const title = initial ? 'Inspección inicial' : `Dictamen de calidad · Intento ${item.intento}`;
            const $head = $('<div>', {class: 'srv-item-cabeza'}).append($('<h6>', {class: 'srv-item-titulo', text: `${title} · ${this.dateTime(item.created_at)} · ${item.usuario ?? 'Sin usuario'}`}));
            if (!initial && results[item.resultado]) $head.append($('<span>', {class: `srv-chip ${results[item.resultado][1]}`, text: results[item.resultado][0]}));
            const $body = $('<tbody>');
            answers.forEach(answer => {
                const photos = evidences.filter(ev => ev.reactivo_clave === answer.clave);
                $body.append($('<tr>').append(
                    $('<td>', {text: answer.etiqueta}),
                    $('<td>').append($('<span>', {class: `srv-chip ${this.optionTones[answer.valor] ?? ''}`, text: this.optionLabels[answer.valor] ?? answer.valor})),
                    $('<td>', {text: answer.comentario || '—'}),
                    $('<td>').append(photos.length ? this.thumbnails(photos, answer.etiqueta) : document.createTextNode('—'))));
            });
            $card.append($head);
            if (answers.length) {
                $card.append($('<div>', {class: 'table-responsive srv-tabla-marco my-2'}).append($('<table>', {class: 'table srv-tabla'}).append(
                    $('<thead>').append($('<tr>').append(['Reactivo', 'Resultado', 'Comentario', 'Fotos'].map(text => $('<th>', {scope: 'col', text})))), $body)));
            }
            const general = evidences.filter(ev => !answers.some(answer => answer.clave === ev.reactivo_clave));
            $card.append($('<p>', {class: 'mb-1'}).append($('<span>', {class: 'srv-tenue', text: 'Observaciones: '}), document.createTextNode(item.observaciones || 'Sin observaciones.')));
            if (general.length) $card.append($('<p>', {class: 'srv-tenue mb-1', text: initial ? 'Fotos generales' : 'Fotos generales y PDI'}), this.thumbnails(general, 'General'));
            $(initial ? '#ot-inspecciones' : '#ot-dictamenes').append($card);
        });
    },
    // Miniaturas que abren la evidencia; un archivo que no es imagen (PDI) se muestra como enlace.
    thumbnails(evidences, label) {
        return $('<div>', {class: 'srv-miniaturas'}).append(evidences.map(ev => {
            const $link = this.evidenceLink(ev, false);
            if (!String(ev.mime ?? '').startsWith('image/')) return $link.text(`${ev.tipo_archivo === 'pdi' ? 'PDI: ' : ''}${ev.nombre_original ?? 'Abrir evidencia'}`);
            return $link.attr('title', ev.nombre_original ?? '').empty().append($('<img>', {class: 'srv-miniatura', src: $link.attr('href'), alt: `Foto de ${label}: ${ev.nombre_original ?? ''}`, loading: 'lazy'}));
        }));
    },
    renderCosts() {
        const $body = $('#ot-costos').empty();
        const $summary = $('#ot-costos-resumen').empty();
        [['mano_obra', 'Mano de obra'], ['materiales', 'Materiales'], ['total', 'Total']].forEach(([key, label]) => {
            const [planned, real] = [this.money(this.data.costos?.estimado?.[key]), this.money(this.data.costos?.real?.[key])];
            $body.append($('<tr>').append($('<th>', {scope: 'row', text: label}), $('<td>', {text: planned}), $('<td>', {text: real})));
            $summary.append($('<tr>', {class: key === 'total' ? 'srv-total' : ''}).append($('<th>', {scope: 'row', class: 'fw-normal', text: label}), $('<td>', {text: `${planned} / ${real}`})));
        });
    },
    evidenceLink(ev, item = true) {
        return $('<a>', {href: `${this.api}/evidences/${encodeURIComponent(ev.idevidencia)}/file`, target: '_blank', rel: 'noopener noreferrer', text: `${ev.nombre_original ?? 'Abrir evidencia'}${item && ev.reactivo_clave ? ` (${this.itemLabel(ev.reactivo_clave, ev.etapa)})` : ''}`});
    },
    renderEvidences() {
        const $container = $('#ot-evidencias').empty();
        (this.data.evidencias || []).forEach(ev => $container.append($('<div>', {class: 'mb-2'}).append(this.evidenceLink(ev), $('<span>', {text: ` · ${ev.etapa} · ${ev.tipo_archivo} · ${ev.created_at ?? ''}`}))));
        if (!(this.data.evidencias || []).length) $container.text('Sin evidencias.');
    },
    actionButton(action, submit = false) {
        const [label, , permission] = this.actions[action];
        // Solo el estilo depende de la acción; qué botones aparecen lo decide acciones_permitidas.
        const style = ['cancelar', 'no_autorizar', 'rechazar_adicional'].includes(action) ? 'srv-btn srv-btn-peligro' : action === 'solicitar_adicional' ? 'srv-btn' : 'srv-btn srv-btn-primario';
        const $button = $('<button>', {type: submit ? 'submit' : 'button', class: `btn ${style}`, text: label, 'data-permiso': `SRV_ORDENES|${permission}`});
        if (!submit) $button.attr('data-ot-action', action);
        return $button;
    },
    renderActions() {
        $('#ot-acciones, #accion-inspeccionar, #accion-iniciar').empty();
        // D42: aprobar y rechazar calidad se muestran como un solo botón "Dictamen de calidad".
        const actions = (this.data.acciones_permitidas || []).map(action => ['aprobar_calidad', 'rechazar_calidad'].includes(action) ? 'dictamen_calidad' : action);
        [...new Set(actions)].forEach(action => {
            if (!Object.hasOwn(this.actions, action)) return;
            if (action === 'inspeccionar') $('#accion-inspeccionar').append(this.actionButton(action, true));
            else if (action === 'iniciar') $('#accion-iniciar').append(this.actionButton(action, true));
            // Solicitar adicional se oculta en pantalla (D41); autorizar y rechazar van en la tarjeta del adicional.
            else if (!['solicitar_adicional', 'autorizar_adicional', 'rechazar_adicional'].includes(action)) $('#ot-acciones').append(this.actionButton(action));
        });
    },
    updateForms() {
        if (!this.data) return;
        // Solo edición sin transición: estatus expresamente definidos en el contrato.
        const scope = this.data.estatus === 'inspeccionada';
        const execution = this.data.estatus === 'en_proceso';
        const general = this.catalogsReady && ['registrada', 'inspeccionada'].includes(this.data.estatus);
        const evidence = !['finalizada', 'cancelada'].includes(this.data.estatus);
        $('#form-datos > fieldset').prop('disabled', !general);
        $('#guardar-datos, #editar-datos').toggleClass('d-none', !general);
        $('#form-alcance > fieldset').prop('disabled', !scope);
        $('#guardar-alcance, #agregar-actividad').toggleClass('d-none', !scope);
        // Sin estatus o sin permiso para editar, el alcance se muestra solo en tablas de lectura.
        const editable = scope && typeof MODS !== 'undefined' && Sys_Core.Auth.hasPermissions(MODS.SRV_ORDENES, 'w');
        $('#form-alcance').toggleClass('d-none', !editable);
        $('#alcance-lectura').toggleClass('d-none', editable);
        $('#form-inspeccion').toggleClass('d-none', (this.data.inspecciones || []).some(item => item.tipo === 'inicial'));
        $('#form-ejecucion > fieldset').prop('disabled', !execution);
        $('#guardar-ejecucion').toggleClass('d-none', !execution);
        $('#form-evidencias > fieldset').prop('disabled', !evidence);
        $('#subir-evidencias').toggleClass('d-none', !evidence);
        $('#form-asignaciones').toggleClass('d-none', !this.can('iniciar'));
        $('#form-asignaciones > fieldset').prop('disabled', !this.can('iniciar') || !this.catalogsReady);
        $('#form-inspeccion > fieldset').prop('disabled', !this.can('inspeccionar') || !this.checklists.inspeccion_inicial);
        this.updateQuality();
    },
    openAction($button) {
        const action = $button.attr('data-ot-action');
        if (!this.can(action)) return;
        if (action === 'solicitar_adicional') {
            $('#form-adicional')[0].reset();
            $('#adicional-materiales').empty();
            this.technicalEditor($('#adicional-campos').empty());
            this.modal('modal-adicional');
            return;
        }
        if (action === 'dictamen_calidad') {
            $('#form-calidad')[0].reset();
            this.renderChecklist($('#checklist-calidad'), 'calidad', this.qualityItems(), {negative: 'rechazado', title: 'Checklist de inspección final'});
            if (!this.qualityItems().length) {
                $('#checklist-calidad').append($('<p>', {class: 'text-warning', text: 'La orden no tiene Checklist de inspección final configurado. Pide a Sistemas completar su configuración.'}));
            }
            this.updateForms();
            this.modal('modal-calidad');
            return;
        }
        let endpoint = this.actions[action][1];
        if (['autorizar_adicional', 'rechazar_adicional'].includes(action)) {
            const extraId = Number($button.data('extraId'));
            if (!Number.isInteger(extraId) || extraId < 1) return;
            endpoint = `extras/${extraId}/${endpoint}`;
        }
        const modal = action === 'cancelar' ? 'modal-cancelar' : ['no_autorizar', 'rechazar_adicional'].includes(action) ? 'modal-no-autorizar' : 'modal-comentario';
        const $form = $(`#${modal} form`);
        $form[0].reset();
        $form.data({action, endpoint});
        $(`#${modal} .modal-title`).text(this.actions[action][0]);
        $form.find(':submit').attr('data-permiso', `SRV_ORDENES|${this.actions[action][2]}`).removeData('permiso');
        Sys_Core.Auth.applyUIPermissions();
        this.modal(modal);
    },
    modal(id) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
    },
    save(endpoint, payload, $button, method = 'POST') {
        Sys_Core.Net.post({url: `${this.api}/${this.id}${endpoint ? `/${endpoint}` : ''}`, payload, method, $btn: $button, onDone: () => {
            document.querySelectorAll('#srv-orden-detalle .modal').forEach(el => bootstrap.Modal.getInstance(el)?.hide());
            $('#form-inspeccion, #form-evidencias, #form-calidad').each((i, el) => el.reset());
            $('#form-inspeccion .srv-foto-reactivo').prop('disabled', true).parent().addClass('d-none');
            $('#inspeccion-fotos').prop('required', true);
            this.load();
        }});
    }
};

$(document).ready(() => SrvOrdenShow.init());
