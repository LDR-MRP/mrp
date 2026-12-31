const SrvOrdenShow = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    scheduleApi: `${Sys_Core.Config.baseUrl}/api/v1/service-schedule`,
    data: null,
    users: [],
    technicians: [],
    ratesVisible: false,
    scopeDirty: false,
    executionDirty: false,
    catalogsReady: false,
    checklists: {},
    checklistLoading: {},
    inspectionPhotoUrls: new Map(),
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
            const decision = options.url.startsWith(`${this.scheduleApi}/activities/`) && options.url.endsWith('/overtime/decision');
            const correction = options.url.startsWith(`${this.scheduleApi}/segments/`) && options.url.endsWith('/correct');
            if (!decision && !correction && options.url !== this.api && !options.url.startsWith(`${this.api}/`)) return;
            if (options.url.startsWith(`${this.api}/supplies?`) || options.url === `${this.api}/${this.id}/consumption`
                || options.url.startsWith(`${this.api}/${this.id}/providers?`)) return;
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
                if (xhr.status === 409 && options.url === `${this.api}/${this.id}/close`) {
                    bootstrap.Modal.getInstance(document.getElementById('modal-comentario'))?.hide();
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
        const pending = xhr.status === 409 && String(res.message).includes('horas extra pendientes');
        const title = pending ? 'Resuelve las horas extra en Costos' : xhr.status === 409 ? 'Conflicto de proceso'
            : xhr.status === 422 ? 'Datos inválidos' : 'Error de solicitud';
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
                return {...this.activityValues($row.children('.actividad-campos')), ...this.idField($row, 'idactividad'), campos: this.technicalValues($row.children('.campos-tecnicos')), materiales: this.materials($row.find('tbody.materiales'))};
            }).get();
            if (!actividades.every(activity => this.validExecutor(activity))) return Sys_Core.UI.notify('Selecciona un ejecutor válido para cada actividad.', 'warning');
            this.save('scope', {fecha_compromiso: $('#alcance-fecha').val(), actividades, materiales_generales: this.generalMaterials()}, $('#guardar-alcance'), 'PUT');
        });
        $('#agregar-actividad').on('click', () => { this.scopeDirty = true; this.activityEditor({}); });
        $('#form-alcance').on('input change', ':input:not([data-proveedor-busqueda])', () => { this.scopeDirty = true; });
        $('#form-alcance').on('click', '.agregar-material, .quitar-fila', () => { this.scopeDirty = true; });
        $('#form-ejecucion').on('input change', ':input', () => { this.executionDirty = true; });
        $('#srv-orden-detalle').on('click', '[data-documento]', e => this.openDocument($(e.currentTarget)));
        $('#form-documento-proveedor').on('submit', e => {
            e.preventDefault();
            const $form = $(e.currentTarget);
            const activity = this.data?.actividades?.find(row => Number(row.idactividad) === $form.data('activityId'));
            const type = $form.data('documentType');
            if (!activity || !this.canUploadDocument(activity, type) || !this.filesReady($form, true)) return;
            if ([...$('#documento-archivos')[0].files].some(file => file.size > 10 * 1024 * 1024)) return this.warn('Cada documento debe pesar como máximo 10 MB.');
            const payload = new FormData(e.currentTarget);
            payload.set('tipo_documento', type);
            payload.set('idactividad', activity.idactividad);
            payload.set('etapa', type === 'cotizacion' && activity.origen === 'original' ? 'inspeccion'
                : this.data.estatus === 'en_calidad' ? 'calidad' : this.data.estatus === 'liberada' ? 'cierre' : 'avance');
            this.save('evidences', payload, $form.find(':submit'));
        });
        $('#agregar-material-adicional').on('click', () => this.materialEditor($('#adicional-materiales'), {}));
        $('#srv-orden-detalle').on('click', '.agregar-material', e => { this.materialRow($(e.currentTarget).closest('.actividad').find('tbody.materiales'), {}); this.scopeTotals(); });
        $('#srv-orden-detalle').on('click', '.quitar-fila', e => {
            const $row = $(e.currentTarget).closest('.fila-editable');
            this.cancelProviderSearches($row);
            $row.remove();
            this.scopeTotals();
            this.extraTotals();
        });
        $('#form-alcance').on('input', 'input[type=number]', () => this.scopeTotals());
        $('#form-adicional').on('input change', 'input[type=number]', () => this.extraTotals());
        $('#form-motivo').on('submit', e => {
            e.preventDefault();
            this.saveCorrection($(e.currentTarget));
        });
        $('#form-captura-tiempos').on('submit', e => {
            e.preventDefault();
            const $form = $(e.currentTarget);
            const values = this.values($form);
            const extra = this.captureExtra ? SrvHorasExtra.payload(this.captureExtra) : {};
            if ($form.data('append') && !extra.es_extra && !extra.extra_desde) {
                return Sys_Core.UI.notify('Marca el tramo como extra o indica desde qué hora cuenta como extra.', 'warning');
            }
            this.save('execution', {actividades: [{
                idactividad: $form.data('idactividad'), captura_manual: true,
                fecha_inicio: values.fecha_inicio, fecha_fin: values.fecha_fin,
                motivo_captura: values.motivo_captura, ...extra
            }], materiales: []}, $form.find(':submit'), 'PUT');
        });
        $('#form-ejecucion').on('submit', e => {
            e.preventDefault();
            if (!this.data || !this.canWrite()) return;
            const execution = this.data.estatus === 'en_proceso';
            if (!execution && !['autorizada', 'en_calidad', 'liberada'].includes(this.data.estatus)) return;
            const actividades = this.executionRows($('#ejecucion-actividades > .ejecucion-actividad'), 'idactividad');
            const materiales = execution && !this.hasWarehouse() ? this.executionRows($('#ejecucion-materiales > .ejecucion-material'), 'idmaterial') : [];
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
            const payload = {comentario: $form.find('textarea').val().trim()};
            if (action === 'cerrar' && this.hasWarehouse()) {
                const $confirm = $form.find('[name=confirmar_consumo_cero]');
                if ($confirm.length && !$confirm.prop('checked')) return;
                if ($confirm.length) payload.confirmar_consumo_cero = true;
            }
            this.save($form.data('endpoint'), payload, $form.find(':submit'));
        });
        $('#form-adicional').on('submit', e => {
            e.preventDefault();
            if (!this.can('solicitar_adicional')) return;
            const activity = this.activityValues($(e.currentTarget).find('.modal-body'));
            if (!this.validExecutor(activity, true)) return Sys_Core.UI.notify('Selecciona el ejecutor y proveedor del adicional.', 'warning');
            this.save('extras', {...activity, comentario: $('#adicional-comentario').val().trim(), campos: this.technicalValues($('#adicional-campos')), materiales: this.materials($('#adicional-materiales'))}, $(e.currentTarget).find(':submit'));
        });
        $('#modal-adicional').on('hidden.bs.modal', () => this.cancelProviderSearches($('#adicional-ejecutor')));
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
        $('#checklist-inspeccion').on('change', 'select, input[type=file]', () => {
            this.updateInspectionProgress();
            this.updateInspectionPhotoRequirement();
        });
        $('#inspeccion-fotos').on('change', () => {
            this.renderInspectionPreviews($('#inspeccion-fotos'), $('#inspeccion-fotos-prev'));
            this.updateInspectionPhotoRequirement();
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
        $('#ot-acciones, #accion-inspeccionar').empty();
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
        Sys_Core.Net.get({url: `${this.api}/catalogs?idorden=${encodeURIComponent(this.id)}`, onSuccess: res => {
            this.users = res.data.usuarios || [];
            this.technicians = res.data.tecnicos_alcance || [];
            this.ratesVisible = !!res.data.puede_ver_tarifas;
            this.catalogsReady = true;
            if (this.data) {
                this.fillUsers($('#datos-responsable'), this.data.responsableid);
                if (this.data.estatus === 'inspeccionada' && this.canWrite() && !this.scopeDirty) {
                    this.cancelProviderSearches($('#alcance-actividades'));
                    $('#alcance-actividades').empty();
                    (this.data.actividades || []).filter(activity => activity.origen === 'original').forEach(activity => this.activityEditor(activity));
                    this.scopeTotals();
                }
                this.renderAssignments();
                this.updateForms();
                Sys_Core.Auth.applyUIPermissions();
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
        this.renderChecklist($('#checklist-inspeccion'), 'inspeccion_inicial', items, {negative: 'con_observacion'});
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
        const initial = prefix === 'inspeccion_inicial';
        $container.empty();
        if (title && !initial) $container.append($('<h6>', {class: 'srv-item-titulo', text: title}));
        (items || []).forEach((item, index) => {
            const $row = $('<div>', {class: initial ? 'checklist-item srv-checklist-fila' : 'checklist-item mb-3'}).data('clave', item.clave);
            const id = `${prefix}-${index}`;
            const $label = $('<label>', {for: id, class: initial ? 'form-label fw-bold mb-0' : 'form-label'})
                .text(item.descripcion + (initial && item.obligatorio ? ' *' : ''));
            $row.append($label);
            const $select = $('<select>', {id, class: initial ? 'form-select' : 'form-select mb-2', required: !!item.obligatorio})
                .append($('<option>', {value: ''}).text('Seleccionar'));
            (item.opciones || []).forEach(option => $select.append($('<option>', {value: option}).text(negative ? this.optionLabels[option] ?? option : option)));
            const $comment = $('<input>', {type: 'text', class: 'form-control', placeholder: 'Comentario', 'aria-label': `Comentario: ${item.descripcion}`});
            // Un reactivo opcional sin contestar no se envía: si lleva comentario, pide también la respuesta.
            $comment.on('input', () => {
                const required = !!item.obligatorio || $comment.val().trim() !== '';
                $select.prop('required', required);
                if (initial) {
                    $label.text(item.descripcion + (required ? ' *' : ''));
                    this.updateInspectionProgress();
                }
            });
            $row.append($select, $comment);
            if (negative) {
                // Deshabilitado, FormData lo omite.
                const $photo = $('<input>', {type: 'file', name: `foto_reactivo[${item.clave}][]`, accept: 'image/*', multiple: true, required: true, disabled: true, class: 'form-control srv-foto-reactivo'}).data('descripcion', item.descripcion);
                const photoLabel = `Fotos de ${item.descripcion} (de 1 a ${this.maxItemPhotos})`;
                const $photos = initial ? $('<div>', {class: 'd-none srv-checklist-fotos'}) : $('<label>', {class: 'form-label d-none mt-2 w-100'}).text(photoLabel);
                let $previews;
                if (initial) {
                    const photoId = `${id}-fotos`;
                    $previews = $('<div>', {class: 'srv-miniaturas srv-inspeccion-prev mt-2'});
                    $photo.attr('id', photoId).attr('aria-describedby', `${photoId}-ayuda`);
                    $photos.append($('<label>', {for: photoId, class: 'form-label fw-bold'}).text(photoLabel + ' *'),
                        $photo, $('<p>', {id: `${photoId}-ayuda`, class: 'srv-tenue mt-1 mb-0'}).text('Adjunta al menos una foto de este reactivo.'),
                        $previews);
                    $photo.on('change', () => this.renderInspectionPreviews($photo, $previews));
                } else $photos.append($photo);
                $select.on('change', () => {
                    const shown = $select.val() === negative;
                    $photos.toggleClass('d-none', !shown);
                    $photo.prop('disabled', !shown);
                    if (!shown) {
                        $photo.val('');
                        if ($previews) this.renderInspectionPreviews($photo, $previews);
                    }
                });
                $row.append($photos);
            }
            $container.append($row);
        });
        if (initial) {
            this.updateInspectionProgress();
            this.updateInspectionPhotoRequirement();
        }
    },
    updateInspectionProgress() {
        const required = $('#checklist-inspeccion .checklist-item select').toArray().filter(select => select.required);
        const pending = required.filter(select => !select.value).length;
        const loaded = !!this.checklists.inspeccion_inicial;
        $('#inspeccion-progreso').text(!loaded ? 'Cargando checklist…' : pending ? `${pending} de ${required.length} pendientes` : 'Completo')
            .toggleClass('srv-chip-info', !loaded).toggleClass('srv-chip-curso', loaded && pending > 0)
            .toggleClass('srv-chip-hecho', loaded && pending === 0);
    },
    // Se conserva la condición vigente: basta una foto general o una foto por reactivo.
    updateInspectionPhotoRequirement() {
        const required = !$('#checklist-inspeccion .srv-foto-reactivo:enabled').toArray().some(el => el.files.length);
        $('#inspeccion-fotos').prop('required', required);
        $('#inspeccion-fotos-obligatorias').toggleClass('d-none', !required);
        $('#inspeccion-fotos-ayuda').text(required
            ? 'Adjunta al menos una foto de la inspección.'
            : 'Opcionales: ya adjuntaste fotos por reactivo.');
    },
    renderInspectionPreviews($input, $container) {
        const input = $input[0];
        (this.inspectionPhotoUrls.get(input) || []).forEach(url => URL.revokeObjectURL(url));
        this.inspectionPhotoUrls.delete(input);
        const files = Array.from(input.files).map(file => ({
            nombre_original: file.name,
            mime: file.type || 'image/*',
            previewUrl: !file.type || file.type.startsWith('image/') ? URL.createObjectURL(file) : null
        }));
        this.inspectionPhotoUrls.set(input, files.map(file => file.previewUrl).filter(Boolean));
        $container.empty();
        files.forEach((file, index) => {
            const $card = $('<div>', {class: 'srv-inspeccion-miniatura'});
            if (file.previewUrl) {
                const $image = $('<img>', {class: 'srv-miniatura', alt: file.nombre_original, src: file.previewUrl});
                $card.append(typeof SrvVisor === 'undefined' ? $image
                    : SrvVisor.link(file, files, item => item.previewUrl, file.nombre_original).empty().append($image));
            }
            $card.append($('<span>', {class: 'srv-tenue text-break'}).text(file.nombre_original),
                $('<button>', {type: 'button', class: 'btn btn-sm srv-btn srv-btn-peligro', 'aria-label': `Quitar ${file.nombre_original}`})
                    .text('Quitar').on('click', () => {
                        const selection = new DataTransfer();
                        Array.from(input.files).forEach((selected, i) => {
                            if (i !== index) selection.items.add(selected);
                        });
                        input.files = selection.files;
                        $input.trigger('change');
                    }));
            $container.append($card);
        });
    },
    clearInspectionPreviews() {
        if (typeof SrvVisor !== 'undefined' && SrvVisor.images?.some(file => file.previewUrl)) SrvVisor.modal?.hide();
        this.inspectionPhotoUrls.forEach(urls => urls.forEach(url => URL.revokeObjectURL(url)));
        this.inspectionPhotoUrls.clear();
        $('#inspeccion-fotos-prev, #checklist-inspeccion .srv-inspeccion-prev').empty();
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
        this.scopeDirty = false;
        this.executionDirty = false;
        const fields = {folio: d.folio, ruta: d.folio, vin: d.vin, estatus: d.estatus_label || d.estatus, tipo: d.tipo_servicio_label, solicitante: d.solicitante, responsable: d.responsable, ubicacion: d.ubicacion || 'Sin ubicación', kilometraje: d.kilometraje == null ? null : `${d.kilometraje} km`, compromiso: this.date(d.fecha_compromiso), creada: d.created_at ? SrvFechas.utc(d.created_at) : null, solicitud: d.descripcion_solicitud, estimado: this.money(d.total_estimado),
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
        this.cancelProviderSearches($('#alcance-actividades'));
        $('#alcance-actividades, #alcance-generales, #alcance-adicionales, #ejecucion-actividades, #ejecucion-materiales').empty();
        (d.actividades || []).forEach((activity, index) => {
            if (activity.origen === 'original') {
                if (d.estatus === 'inspeccionada' && this.canWrite()) this.activityEditor(activity);
            }
            else this.renderExtra(activity);
            this.renderExecution(activity, index + 1);
        });
        // Materiales de uso general: ya no se capturan; los que la OT tenga se ven en lectura y conservan su consumo en Ejecución.
        $('#alcance-adicionales-bloque').toggleClass('d-none', !(d.actividades || []).some(activity => activity.origen !== 'original'));
        if ((d.materiales_generales || []).length) $('#alcance-generales').append(this.generalsBlock());
        (d.materiales_generales || []).forEach(material => this.executionMaterial(material, 'Materiales de uso general (registro anterior)'));
        if (!$('#ejecucion-materiales').children().length) $('#ejecucion-materiales').append($('<tr>').append($('<td>', {colspan: 7, class: 'srv-tenue', text: 'Sin materiales.'})));
        $('#ejecucion-total-estimado').empty().append(this.moneyNode(d.costos?.estimado?.materiales));
        $('#ejecucion-total-real').empty().append(this.moneyNode(d.costos?.real?.materiales));
        this.scopeTotals();
        this.renderScopeRead();
        this.renderAssignments();
        this.setupInspection();
        this.renderInspections();
        this.renderCosts();
        this.scopeTotals();
        this.renderEvidences();
        this.renderProviderClose();
        this.renderDocumentWarnings();
        const $history = $('#ot-historial').empty();
        (d.historial || []).forEach(item => {
            const $row = $('<tr>');
            [SrvFechas.utc(item.created_at), item.usuario, this.historyLabels[item.accion] ?? item.accion, this.statusLabel(item.estatus_anterior), this.statusLabel(item.estatus_nuevo), item.comentario || null]
                .forEach(text => $row.append($('<td>', {text: text ?? '—'})));
            $history.append($row);
        });
        this.renderActions();
        this.updateForms();
        this.renderWarehouse();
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
        const partial = started && this.executable().some(activity => activity.costo_real == null && (this.external(activity) || activity.costo_estimado != null));
        $('#ot-costo-nota').text(partial ? 'Real parcial: faltan importes' : '');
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
                $('<div>', {class: 'srv-tenue', text: `${item.usuario ?? '—'} · ${SrvFechas.utc(item.created_at)}`})));
        });
        if (!items.length) $list.append($('<li>', {class: 'srv-tenue', text: 'Sin movimientos.'}));
    },
    money(value) {
        return value == null ? '—' : Sys_Core.Format.toCurrency(Number(value));
    },
    moneyNode(value, decimals = null) {
        return $('<span>', {title: value == null ? 'Restringido' : null}).text(decimals === null ? this.money(value) : SrvInventarioUtils.money(value, decimals));
    },
    canWrite() {
        return Sys_Core.Auth.hasPermissions(MODS.SRV_ORDENES, 'w');
    },
    canCaptureExtra() {
        return Sys_Core.Auth.hasPermissions(MODS.SRV_AGENDA, 'u')
            && ['autorizada', 'en_proceso', 'en_calidad', 'liberada'].includes(this.data.estatus);
    },
    canCorrect(segment) {
        return !!this.data && Sys_Core.Auth.hasPermissions(MODS.SRV_AGENDA, 'u')
            && !['finalizada', 'cancelada'].includes(this.data.estatus)
            && segment.tipo === 'trabajo' && !!segment.fin && segment.propio === false;
    },
    openCorrection(activity, segment) {
        if (!this.canCorrect(segment)) return;
        const text = `${this.data.folio} · ${activity.descripcion} · ${segment.tecnico ?? 'Sin técnico'}. `
            + `Marca original: ${this.dateTime(segment.inicio_original)} a ${this.dateTime(segment.fin_original)}.`;
        this.correction = {segment, fields: SrvHorasExtra.openReason({title: 'Corregir tramo', text, times: segment})};
        this.modal('modal-motivo');
    },
    saveCorrection($form) {
        if (!this.correction || !this.canCorrect(this.correction.segment)) return;
        const {segment, fields} = this.correction;
        const payload = SrvHorasExtra.reasonPayload(segment, fields);
        if (!payload) return;
        Sys_Core.Net.post({url: `${this.scheduleApi}/segments/${segment.idtramo}/correct`, payload,
            $btn: $form.find(':submit'), onDone: () => {
                bootstrap.Modal.getInstance(document.getElementById('modal-motivo'))?.hide();
                this.correction = null;
                this.load();
                this.loadReview();
            }});
    },
    external(activity) {
        return activity.tipo_ejecutor === 'proveedor';
    },
    executor(activity) {
        if (!this.external(activity)) return activity.tecnico ?? activity.programacion?.tecnico ?? 'Sin asignar';
        const id = SrvProveedores.id(activity.idproveedor_mrp);
        return id === null ? 'Proveedor pendiente'
            : [activity.proveedor_razon_social || `Proveedor #${id}`, activity.proveedor_rfc].filter(Boolean).join(' · ');
    },
    providerWarning(activity) {
        return this.external(activity) && SrvProveedores.id(activity.idproveedor_mrp) !== null && activity.proveedor_elegible === false
            ? 'El proveedor ya no es elegible; elige otro' : '';
    },
    cancelProviderSearches($container) {
        $container.find('[data-proveedor-selector]').each((i, el) => $(el).data('providerSearch')?.cancel());
        $container.find('[data-insumo-selector]').each((i, el) => $(el).data('cancelSupplySearch')?.());
    },
    executorEditor($container, $fields, activity, required = false) {
        $fields.data('estimateActivity', activity);
        const $type = $('<select>', {name: 'tipo_ejecutor', class: 'form-select mb-2', required: true}).append(
            $('<option>', {value: 'tecnico'}).text('Técnico'), $('<option>', {value: 'proveedor'}).text('Proveedor'));
        const $providerGroup = $('<div>');
        const $provider = $('<div>', {'data-proveedor-selector': ''});
        const $warning = $('<p>', {class: 'srv-aviso-peligro mb-2'});
        $providerGroup.append($provider, $warning);
        const $technician = $('<select>', {name: 'tecnicoid', class: 'form-select', required});
        SrvInventarioUtils.options($technician, this.technicians, 'tecnicoid', row => row.nombre, 'Seleccionar técnico', activity.tecnicoid);
        const $technicianGroup = $('<label>', {class: 'form-label d-block'}).text(required ? 'Técnico *' : 'Técnico').append($technician);
        const $estimate = $('<p>', {class: 'fw-semibold srv-estimado-actividad'});
        $container.append($('<label>', {class: 'form-label d-block'}).text('Ejecutor *').append($type), $technicianGroup, $providerGroup, $estimate);
        const initial = SrvProveedores.id(activity.idproveedor_mrp) === null ? null : {
            id: activity.idproveedor_mrp, razon_social: activity.proveedor_razon_social, rfc: activity.proveedor_rfc
        };
        const picker = SrvProveedores.create($provider, {url: `/api/v1/service-orders/${this.id}/providers`, required, initial,
            placeholder: required ? 'Seleccionar proveedor' : 'Proveedor pendiente', onChange: selected => {
                $warning.text(selected?.id === activity.idproveedor_mrp ? this.providerWarning(activity) : '');
                this.scopeTotals();
                this.extraTotals();
            }});
        $warning.text(this.providerWarning(activity));
        $type.val(this.external(activity) ? 'proveedor' : 'tecnico');
        const $hours = $fields.find('[name=horas_estimadas]');
        const $hoursLabel = $hours.closest('label');
        const update = () => {
            const external = $type.val() === 'proveedor';
            $providerGroup.toggleClass('d-none', !external);
            picker.setEnabled(external);
            $technicianGroup.toggleClass('d-none', external);
            $technician.prop('disabled', external);
            $hours.prop('disabled', external).prop('required', !external).toggleClass('d-none', external);
            if (!$hoursLabel.length) $('label[for=adicional-horas]').toggleClass('d-none', external);
            else $hoursLabel.parent().toggleClass('d-none', external);
            this.activityEstimate($fields);
            this.scopeTotals();
            this.extraTotals();
        };
        $type.on('change', update);
        $technician.on('change', update);
        $hours.on('input', update);
        update();
    },
    activityValues($fields) {
        const read = name => $fields.find(`[name=${name}]`).val();
        const external = read('tipo_ejecutor') === 'proveedor';
        return {
            descripcion: String(read('descripcion') ?? '').trim(),
            tipo_ejecutor: read('tipo_ejecutor'),
            idproveedor_mrp: external ? SrvProveedores.id(read('idproveedor_mrp')) : null,
            tecnicoid: external ? null : Number(read('tecnicoid')) || null,
            horas_estimadas: external ? 0 : Number(read('horas_estimadas'))
        };
    },
    activityEstimate($fields) {
        const values = this.activityValues($fields);
        const original = $fields.data('estimateActivity') || {};
        let amount = 0;
        let label;
        if (this.external(values)) {
            const quoted = this.external(original) && original.idproveedor_mrp === values.idproveedor_mrp
                && this.documents(original, 'cotizacion').length && Number(original.costo_estimado) > 0;
            amount = quoted ? original.costo_estimado : 0;
            label = quoted ? `Importe de la cotización: ${this.money(amount)}` : 'Según cotización';
        } else {
            const technician = this.technicians.find(row => Number(row.tecnicoid) === values.tecnicoid);
            if (!values.tecnicoid) label = 'Asigna un técnico para calcular';
            else if (!technician?.tarifa_vigente) label = 'Sin tarifa vigente';
            else if (!this.ratesVisible) { label = 'Costo restringido'; amount = null; }
            else {
                amount = Math.round((this.subtotal(values.horas_estimadas, technician.tarifa_hora) + Number.EPSILON) * 100) / 100;
                label = `Mano de obra (estimado): ${this.money(amount)}`;
            }
        }
        $fields.find('.srv-estimado-actividad').text(label);
        return amount;
    },
    validExecutor(activity, required = false) {
        return (activity.tipo_ejecutor === 'tecnico' && (!required || activity.tecnicoid)) || (this.external(activity)
            && ((!required && activity.idproveedor_mrp === null) || SrvProveedores.id(activity.idproveedor_mrp) !== null));
    },
    documents(activity, type) {
        return (this.data.evidencias || []).filter(ev => Number(ev.idactividad) === Number(activity.idactividad) && ev.tipo_documento === type);
    },
    documentStageAllowed(activity, type) {
        if (!this.canWrite() || !this.external(activity)) return false;
        const status = this.data.estatus;
        if (type === 'cotizacion') return activity.origen === 'original' ? ['inspeccionada', 'por_autorizar'].includes(status)
            : status === 'adicional_por_autorizar' && activity.estatus_autorizacion === 'pendiente';
        return type === 'factura' && this.executable().includes(activity) && ['en_proceso', 'adicional_por_autorizar', 'en_calidad', 'liberada'].includes(status);
    },
    canUploadDocument(activity, type) {
        return !!activity.idactividad && SrvProveedores.id(activity.idproveedor_mrp) !== null && this.documentStageAllowed(activity, type);
    },
    documentBlock(activity, type, upload = true) {
        const files = activity.idactividad ? this.documents(activity, type) : [];
        const label = type === 'cotizacion' ? 'Cotización' : 'Factura';
        const $block = $('<div>', {class: 'mb-2 d-flex flex-wrap gap-2 align-items-center'});
        $block.append($('<span>', {class: `srv-chip ${files.length ? 'srv-chip-hecho' : 'srv-chip-curso'}`})
            .text(files.length ? `${label} cargada` : `Falta ${label.toLowerCase()}`));
        files.forEach(file => $block.append(this.evidenceLink(file, true, files)));
        if (upload && this.canUploadDocument(activity, type)) {
            $block.append($('<button>', {type: 'button', class: 'btn btn-sm srv-btn', 'data-documento': type})
                .text(`Cargar ${label.toLowerCase()}`).data('activityId', activity.idactividad));
        } else if (upload && type === 'cotizacion' && SrvProveedores.id(activity.idproveedor_mrp) === null && this.documentStageAllowed(activity, type)) {
            $block.append($('<button>', {type: 'button', class: 'btn btn-sm srv-btn', disabled: true}).text('Cargar cotización'),
                $('<span>', {class: 'srv-tenue'}).text('Elige el proveedor primero'));
        }
        return $block;
    },
    openDocument($button) {
        const id = Number($button.data('activityId'));
        const activity = this.data?.actividades?.find(row => Number(row.idactividad) === id);
        const type = $button.attr('data-documento');
        if (!activity || !this.canUploadDocument(activity, type)) return;
        if (this.scopeDirty || this.executionDirty) return Sys_Core.UI.notify('Guarda los cambios de alcance o ejecución antes de cargar el documento.', 'warning');
        const $form = $('#form-documento-proveedor');
        $form[0].reset();
        $form.data({activityId: id, documentType: type});
        $('#titulo-documento-proveedor').text(type === 'cotizacion' ? 'Cargar cotización' : 'Cargar factura');
        $('#documento-actividad').text(activity.descripcion);
        const quote = type === 'cotizacion';
        $('#documento-importe-bloque').toggleClass('d-none', !quote);
        $('#documento-importe').prop('required', quote).prop('disabled', !quote)
            .val(quote && Number(activity.costo_estimado) > 0 ? activity.costo_estimado : '');
        this.modal('modal-documento-proveedor');
    },
    renderDocumentWarnings() {
        const pending = (this.data.actividades || []).filter(activity => this.external(activity) &&
            ((['inspeccionada', 'por_autorizar'].includes(this.data.estatus) && activity.origen === 'original') || (this.data.estatus === 'adicional_por_autorizar' && activity.estatus_autorizacion === 'pendiente')));
        const missing = pending.some(activity => !this.documents(activity, 'cotizacion').length || !(Number(activity.costo_estimado) > 0));
        const missingProvider = pending.some(activity => SrvProveedores.id(activity.idproveedor_mrp) === null);
        const ineligible = pending.some(activity => this.providerWarning(activity));
        const authorizationNotice = missingProvider ? 'Elige el proveedor primero' : ineligible ? 'El proveedor ya no es elegible; elige otro'
            : missing ? 'Falta cotización vigente de una o más actividades de proveedor.' : '';
        const missingInvoice = this.data.estatus === 'liberada' && this.executable().some(activity => this.external(activity) && (!this.documents(activity, 'factura').length || activity.costo_real == null));
        const notice = authorizationNotice || (missingInvoice ? 'Falta factura o importe real de uno o más proveedores.' : '');
        $('#ot-aviso-documentos').text(notice).toggleClass('d-none', !notice);
        $('#alcance-aviso-cotizacion').text(authorizationNotice).toggleClass('d-none', !authorizationNotice);
    },
    renderProviderClose() {
        const providers = this.executable().filter(activity => this.external(activity));
        const $body = $('#cierre-proveedores').empty();
        $('#cierre-proveedores-bloque').toggleClass('d-none', !providers.length);
        providers.forEach(activity => $body.append($('<tr>').append(
            $('<td>').text(activity.descripcion), $('<td>').text(this.executor(activity)),
            $('<td>').append(this.documentBlock(activity, 'factura')), $('<td>').append(this.moneyNode(activity.costo_real)))));
        const missing = providers.some(activity => !this.documents(activity, 'factura').length || activity.costo_real == null);
        $('#cierre-aviso-facturas').text(missing ? 'Falta factura o importe real de uno o más proveedores.' : '').toggleClass('d-none', !missing);
    },
    date(value) {
        return value ? SrvFechas.date(value) : null;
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
    hasWarehouse() {
        return !!this.data && Number(this.data.materiales_historicos) === 0 && this.data.materiales_historicos != null;
    },
    readConsumption() {
        return SrvInventarioUtils.request(`/api/v1/service-orders/${this.id}/consumption`, {external: true});
    },
    async renderWarehouse() {
        const visible = this.hasWarehouse() && typeof MODS !== 'undefined' && Sys_Core.Auth.hasPermissions(MODS.SRV_ORDENES, 'r');
        $('#ot-materiales-manuales').toggleClass('d-none', this.hasWarehouse());
        $('#ot-almacen').toggleClass('d-none', !visible);
        if (!visible) return;
        const order = this.data;
        const $note = $('#ot-almacen-nota').empty().append($('<span>').text('Las salidas y devoluciones se registran en Almacén'));
        if (Sys_Core.Auth.hasPermissions(MODS.SRV_ALMACEN, 'r')) {
            const modo = order.estatus === 'adicional_por_autorizar' ? 'adicional' : ['autorizada', 'en_proceso'].includes(order.estatus) ? 'surtir' : 'devolver';
            const href = SrvInventarioUtils.query(`${Sys_Core.Config.baseUrl}/Srv_inventario`, {folio: order.folio, modo, idorden: order.idorden ?? this.id});
            $note.append($('<span>').text('. '), $('<a>', {href: `${href}#inv-por_surtir`}).text('Ver Por surtir'));
        }
        const $body = $('#ot-almacen-consumo');
        const $totals = $('#ot-almacen-totales').empty().addClass('d-none');
        const message = text => $body.empty().append($('<tr>').append($('<td>', {colspan: 7, class: 'srv-tenue'}).text(text)));
        message('Cargando consumo…');
        const result = await this.readConsumption();
        if (order !== this.data) return;
        if (!result || !Array.isArray(result.items)) return message('No se pudo consultar el consumo.');
        if (!result.items.length) return message('Sin materiales.');
        const hasReal = item => Number(item.cantidad_real) !== 0 || Number(item.importe_real) !== 0;
        const tone = value => Number(value) > 0 ? 'srv-consumo-exceso' : Number(value) < 0 ? 'srv-consumo-ahorro' : '';
        const signed = (value, format) => `${Number(value) > 0 ? '+' : ''}${format(value)}`;
        const cell = (text, color = '') => $('<td>', {class: `text-end ${color}`.trim()}).text(text);
        $body.empty();
        result.items.forEach(item => {
            const real = hasReal(item);
            const quantity = value => SrvInventarioUtils.compactQuantity(value, item.unidad, item.decimales_unidad);
            const money = value => SrvInventarioUtils.money(value);
            $body.append($('<tr>').append(
                $('<td>').text(item.descripcion),
                cell(quantity(item.cantidad_estimada)),
                cell(real ? quantity(item.cantidad_real) : '—'),
                cell(real ? signed(item.desviacion_cantidad, quantity) : '—', real ? tone(item.desviacion_cantidad) : ''),
                cell(money(item.importe_estimado)),
                cell(real ? money(item.importe_real) : '—'),
                cell(real ? signed(item.desviacion_importe, money) : '—', real ? tone(item.desviacion_importe) : '')
            ));
        });
        // Sumar los importes del API en centavos para su presentación en el pie de tabla.
        const total = key => result.items.reduce((sum, item) => sum + Math.round(Number(item[key]) * 100), 0) / 100;
        const real = result.items.some(hasReal);
        const deviation = total('desviacion_importe');
        $totals.append($('<tr>').append(
            $('<th>', {scope: 'row', colspan: 4}).text('Total'),
            $('<th>', {class: 'text-end'}).text(SrvInventarioUtils.money(total('importe_estimado'))),
            $('<th>', {class: 'text-end'}).text(real ? SrvInventarioUtils.money(total('importe_real')) : '—'),
            $('<th>', {class: `text-end ${real ? tone(deviation) : ''}`.trim()}).text(real ? signed(deviation, value => SrvInventarioUtils.money(value)) : '—')
        )).removeClass('d-none');
    },
    supplyFields(material) {
        const $picker = $('<div>', {'data-insumo-selector': '', class: 'position-relative'});
        const $search = $('<input>', {type: 'search', class: 'form-control', required: true, 'aria-label': 'Buscar insumo',
            placeholder: 'Buscar por clave o descripción', maxlength: 100}).attr('autocomplete', 'off');
        const $id = $('<input>', {type: 'hidden', name: 'idinsumo'});
        const $list = $('<div>', {class: 'list-group mb-1'});
        const $unit = $('<input>', {class: 'form-control', readonly: true, 'aria-label': 'Unidad base'});
        let timer;
        let sequence = 0;
        const label = row => row.clave ? `${row.clave} · ${row.descripcion}` : row.descripcion;
        const cancel = () => { ++sequence; clearTimeout(timer); };
        const select = row => {
            $picker.data('insumo', row);
            $id.val(row?.idinsumo ?? '');
            $unit.val(row?.unidad ?? '');
            if (row) $search.val(label(row));
            $search[0].setCustomValidity?.(row ? '' : 'Selecciona un insumo de la lista.');
        };
        select(material.idinsumo ? {...material, costo_unitario_estimado: material.costo_unitario_planta ?? material.costo_unitario_estimado} : null);
        $picker.data('cancelSupplySearch', cancel);
        $search.on('input', () => {
            cancel();
            select(null);
            $list.empty();
            this.scopeTotals();
            this.extraTotals();
            const query = String($search.val() ?? '').trim();
            if ([...query].length < 2) return;
            const current = sequence;
            timer = setTimeout(async () => {
                const rows = await SrvInventarioUtils.request(
                    SrvInventarioUtils.query('/api/v1/service-orders/supplies', {q: query, idorden: this.id}), {external: true, onError: xhr => xhr.status !== 401});
                if (current !== sequence) return;
                $list.empty();
                if (!Array.isArray(rows) || !rows.length) {
                    $list.append($('<p>', {class: 'srv-tenue mt-1'}).text(Array.isArray(rows) ? 'Sin coincidencias' : 'No se pudo completar la búsqueda.'));
                    return;
                }
                rows.forEach(row => $list.append($('<button>', {type: 'button', class: 'list-group-item list-group-item-action'})
                    .text(label(row)).on('click', () => {
                        cancel();
                        select(row);
                        $list.empty();
                        this.scopeTotals();
                        this.extraTotals();
                    })));
            }, 300);
        });
        $search.on('keydown', e => {
            if (e.key === 'Escape') {
                cancel();
                $list.empty();
            }
        });
        $picker.append($search, $id, $list);
        return {picker: $picker, unit: $unit};
    },
    materialEditor($container, material) {
        const $row = $('<div>', {class: 'material fila-editable srv-item'}).data('idmaterial', material.idmaterial);
        if (this.hasWarehouse()) {
            const fields = this.supplyFields(material);
            $row.append($('<label>', {class: 'form-label d-block'}).text('Insumo').append(fields.picker),
                $('<label>', {class: 'form-label d-block'}).text('Unidad base').append(fields.unit));
            this.field($row, 'cantidad_estimada', 'Cantidad estimada', material.cantidad_estimada, 'number', true);
            $row.find('[name=cantidad_estimada]').attr('step', '0.001');
            $row.append($('<p>').text('Costo estimado: ').append($('<span>', {class: 'srv-insumo-costo'})));
        } else {
            this.field($row, 'descripcion', 'Material', material.descripcion, 'text', true);
            this.field($row, 'unidad', 'Unidad', material.unidad, 'text', true);
            this.field($row, 'cantidad_estimada', 'Cantidad estimada', material.cantidad_estimada, 'number', true);
            this.field($row, 'costo_unitario_estimado', 'Costo unitario estimado', material.costo_unitario_estimado, 'number', true);
        }
        $row.append($('<p>').text('Subtotal: ').append($('<span>', {class: 'subtotal'})),
            $('<button>', {type: 'button', class: 'btn srv-btn srv-btn-peligro quitar-fila', 'data-permiso': 'SRV_ORDENES|w'}).text('Quitar material'));
        $container.append($row);
        this.extraTotals();
    },
    materials($container) {
        return $container.children('.material').map((i, el) => {
            const data = {...this.values($(el)), ...this.idField($(el), 'idmaterial')};
            if (this.hasWarehouse()) {
                data.idinsumo = Number(data.idinsumo);
                delete data.costo_unitario_estimado;
            }
            return data;
        }).get();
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
        if (this.hasWarehouse()) {
            const fields = this.supplyFields(material);
            $row.append($('<td>').append(fields.picker), $('<td>').append(fields.unit),
                $('<td>').append($('<input>', {name: 'cantidad_estimada', type: 'number', class: 'form-control', required: true,
                    'aria-label': 'Cantidad estimada', min: 0, step: '0.001'}).val(material.cantidad_estimada ?? '')),
                $('<td>', {class: 'srv-insumo-costo text-end'}));
        } else {
            [['descripcion', 'Material', 'text'], ['unidad', 'Unidad', 'text'], ['cantidad_estimada', 'Cantidad estimada', 'number'],
                ['costo_unitario_estimado', 'Costo unitario estimado', 'number']].forEach(([name, label, type]) => {
                const $input = $('<input>', {name, type, class: 'form-control', required: true, 'aria-label': label}).val(material[name] ?? '');
                if (type === 'number') $input.attr('min', 0).attr('step', '0.01');
                $row.append($('<td>').append($input));
            });
        }
        $row.append($('<td>', {class: 'text-end subtotal'}), $('<td>').append($('<button>', {type: 'button', class: 'btn srv-btn srv-btn-peligro quitar-fila', 'aria-label': 'Quitar material', 'data-permiso': 'SRV_ORDENES|w'}).text('Quitar')));
        $tbody.append($row);
    },
    materialsTable(rows, editable, totalLabel) {
        const $tbody = $('<tbody>', {class: editable ? 'materiales' : ''});
        const heads = ['Material', 'Unidad', 'Cantidad estimada', this.hasWarehouse() ? 'Costo estimado' : 'Costo unitario', 'Subtotal'];
        const $head = $('<tr>').append(heads.map(text => $('<th>', {scope: 'col', class: text === 'Subtotal' ? 'text-end' : '', text})));
        if (editable) $head.append($('<th>', {scope: 'col'}).append($('<span>', {class: 'visually-hidden', text: 'Quitar'})));
        if (editable) rows.forEach(material => this.materialRow($tbody, material));
        else rows.forEach(material => $tbody.append($('<tr>').append(
            [material.descripcion, material.unidad, material.cantidad_estimada].map(text => $('<td>', {text: text ?? '—'})),
            $('<td>').append(this.moneyNode(material.costo_unitario_estimado, this.hasWarehouse() ? 4 : null)),
            $('<td>', {class: 'text-end'}).append(this.moneyNode(material.costo_unitario_estimado == null || material.cantidad_estimada == null ? null : this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado))))));
        if (!editable && !rows.length) $tbody.append($('<tr>').append($('<td>', {colspan: 5, class: 'srv-tenue', text: 'Sin materiales.'})));
        const total = rows.some(material => material.cantidad_estimada == null || material.costo_unitario_estimado == null) ? null
            : rows.reduce((sum, material) => sum + this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado), 0);
        const $foot = $('<tr>').append($('<th>', {scope: 'row', colspan: 4, text: totalLabel}), $('<td>', {class: 'text-end total-materiales'}).append(this.moneyNode(total)));
        if (editable) $foot.append($('<td>'));
        return $('<div>', {class: 'table-responsive srv-tabla-marco mb-2'}).append($('<table>', {class: 'table srv-tabla'}).append($('<thead>').append($head), $tbody, $('<tfoot>').append($foot)));
    },
    // Los materiales de uso general se reenvían sin cambios al guardar el alcance, para no borrarlos.
    generalMaterials() {
        return (this.data.materiales_generales || []).map(material => this.hasWarehouse()
            ? {idinsumo: material.idinsumo, cantidad_estimada: material.cantidad_estimada}
            : {descripcion: String(material.descripcion ?? '').trim(), unidad: String(material.unidad ?? '').trim(),
                cantidad_estimada: material.cantidad_estimada, costo_unitario_estimado: material.costo_unitario_estimado});
    },
    generalsBlock() {
        return $('<div>').append($('<h6>', {text: 'Materiales de uso general (registro anterior)'}),
            this.materialsTable(this.data.materiales_generales || [], false, 'Total de materiales de uso general'));
    },
    subtotal(quantity, cost) {
        return (Number(quantity) || 0) * (Number(cost) || 0);
    },
    // Subtotales y totales del alcance en edición; se recalculan con cada cambio.
    estimateMaterials($container) {
        let total = 0;
        let missing = false;
        $container.children('.material').each((i, el) => {
            const $row = $(el);
            const quantity = $row.find('[name=cantidad_estimada]').val();
            let cost;
            if (this.hasWarehouse()) {
                const supply = $row.find('[data-insumo-selector]').data('insumo');
                cost = supply?.costo_unitario_estimado;
                const noStock = supply?.costo_en_planta === false;
                missing ||= noStock;
                $row.find('.srv-insumo-costo').text(noStock ? 'Sin costo en planta' : cost == null ? '—' : SrvInventarioUtils.money(cost, 4));
            } else cost = $row.find('[name=costo_unitario_estimado]').val();
            const amount = cost == null ? 0 : this.subtotal(quantity, cost);
            $row.find('.subtotal').text(cost == null ? '—' : this.money(amount));
            total += amount;
        });
        return {total, missing};
    },
    scopeTotals() {
        if (!this.data || this.data.estatus !== 'inspeccionada' || !this.canWrite()) return;
        const estimate = {mano_obra: 0, servicios_externos: 0, materiales: 0};
        let missing = false;
        $('#alcance-actividades > .actividad').each((i, el) => {
            const $row = $(el);
            const $fields = $row.children('.actividad-campos');
            const material = this.estimateMaterials($row.find('tbody.materiales'));
            const activity = this.activityEstimate($fields);
            const key = $fields.find('[name=tipo_ejecutor]').val() === 'proveedor' ? 'servicios_externos' : 'mano_obra';
            estimate[key] = activity == null || estimate[key] == null ? null : estimate[key] + Number(activity);
            estimate.materiales += material.total;
            missing ||= material.missing;
            $row.find('.total-materiales').text(this.money(material.total));
            $row.children('.srv-actividad-total').text(`Total de la actividad: ${this.money(activity == null ? null : Number(activity) + material.total)}`);
        });
        (this.data.materiales_generales || []).forEach(material => {
            estimate.materiales += this.subtotal(material.cantidad_estimada, material.costo_unitario_planta ?? material.costo_unitario_estimado);
            missing ||= material.costo_en_planta === false;
        });
        const restricted = estimate.mano_obra == null || estimate.servicios_externos == null;
        estimate.total = restricted ? null : estimate.mano_obra + estimate.servicios_externos + estimate.materiales;
        const visible = restricted ? (this.data.costos?.estimado || estimate) : estimate;
        $('#alcance-total').text(this.money(visible.total));
        $('#alcance-costo-restringido').text('El estimado se recalcula al guardar.').toggleClass('d-none', !restricted);
        $('#alcance-sin-costo, #ot-sin-costo').text('Hay materiales sin costo en planta').toggleClass('d-none', !missing);
        $('#ot-estimado').text(this.money(visible.total));
        this.renderCosts(visible);
    },
    extraTotals() {
        if (!this.data || !$('#adicional-ejecutor').children().toArray().length) return;
        const material = this.estimateMaterials($('#adicional-materiales'));
        const activity = this.activityEstimate($('#form-adicional .modal-body'));
        $('#adicional-total-materiales').text(`Total de materiales: ${this.money(material.total)}`);
        $('#adicional-total').text(`Total del adicional: ${this.money(activity == null ? null : Number(activity) + material.total)}`);
        $('#adicional-sin-costo').text('Hay materiales sin costo en planta').toggleClass('d-none', !material.missing);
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
            const external = this.external(activity);
            const pairs = [['Ejecutor', this.executor(activity)], ...(!external ? [['Horas estimadas', activity.horas_estimadas]] : []),
                ...(activity.campos || []).map(field => [field.etiqueta, field.valor])];
            if (activity.tarifa_hora != null) pairs.push(['Tarifa por hora', activity.tarifa_hora]);
            pairs.forEach(([label, value]) => $data.append($('<dt>', {text: label}), $('<dd>').text(value ?? '—')));
            $data.append($('<dt>').text(external ? 'Cotización' : 'Mano de obra (estimado)'), $('<dd>').append(this.moneyNode(activity.costo_estimado)));
            const total = activity.costo_estimado == null ? null : Number(activity.costo_estimado) + materials.reduce((sum, material) => sum + this.subtotal(material.cantidad_estimada, material.costo_unitario_estimado), 0);
            $card.append($data);
            if (external) {
                const warning = this.providerWarning(activity);
                if (warning) $card.append($('<p>', {class: 'srv-aviso-peligro'}).text(warning));
                $card.append(this.documentBlock(activity, 'cotizacion'));
            }
            $card.append(this.materialsTable(materials, false, 'Total de materiales'), $('<p>', {class: 'srv-actividad-total'}).append('Total de la actividad: ', this.moneyNode(total)));
            $read.append($card);
        });
        if ((d.materiales_generales || []).length) $read.append(this.generalsBlock());
        $read.append($('<p>', {class: 'fw-semibold'}).append('Total estimado de la OT: ', this.moneyNode(d.total_estimado)));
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
        [['descripcion', 'Actividad', 'text', 'col-12 col-md-8'], ['horas_estimadas', 'Horas estimadas', 'number', 'col-12 col-md-4']].forEach(([name, label, type, size]) => {
            const $col = $('<div>', {class: size});
            this.field($col, name, label, activity[name], type, true);
            $fields.append($col);
        });
        const $executor = $('<div>', {class: 'col-12'});
        $fields.prepend($executor);
        this.executorEditor($executor, $fields, activity);
        const $document = $('<div>', {class: 'col-12'});
        $fields.append($document);
        const updateDocument = () => {
            $document.empty();
            if ($fields.find('[name=tipo_ejecutor]').val() !== 'proveedor') return;
            const id = SrvProveedores.id($fields.find('[name=idproveedor_mrp]').val());
            if (id === null) {
                $document.append(this.documentBlock({tipo_ejecutor: 'proveedor', origen: 'original'}, 'cotizacion'));
                return;
            }
            const same = this.external(activity) && id === activity.idproveedor_mrp;
            $document.append(this.documentBlock(same ? activity : {}, 'cotizacion', same));
            if (!same) $document.append($('<p>', {class: 'srv-tenue mb-1', text: 'Guarda el alcance para cargar la cotización de esta actividad.'}));
        };
        $fields.on('change', '[name=tipo_ejecutor], [name=idproveedor_mrp]', updateDocument);
        updateDocument();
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
        const external = this.external(activity);
        $card.append($('<h6>', {class: 'srv-item-titulo', text: activity.descripcion}),
            $('<p>', {class: 'srv-tenue'}).text(`Autorización: ${activity.estatus_autorizacion ?? '—'} · Ejecutor: ${this.executor(activity)}${external ? '' : ` · Horas: ${activity.horas_estimadas ?? '—'}`}`),
            $('<p>').append(external ? 'Cotización: ' : 'Mano de obra: ', this.moneyNode(activity.costo_estimado)));
        if (external) {
            const warning = this.providerWarning(activity);
            if (warning) $card.append($('<p>', {class: 'srv-aviso-peligro'}).text(warning));
            $card.append(this.documentBlock(activity, 'cotizacion'));
        }
        if (activity.tarifa_hora != null) $card.append($('<p>').text(`Tarifa por hora: ${activity.tarifa_hora}`));
        if ((activity.campos || []).length) $card.append($('<div>', {class: 'srv-chips'}).append(activity.campos.map(field => $('<span>', {class: 'srv-chip', text: `${field.etiqueta}: ${field.valor ?? '—'}`}))));
        (activity.materiales || []).forEach(material => {
            const cost = this.hasWarehouse() ? SrvInventarioUtils.money(material.costo_unitario_estimado, 4) : this.money(material.costo_unitario_estimado);
            $card.append($('<p>', {class: 'mb-1', text: `${material.descripcion} · ${material.cantidad_estimada} ${material.unidad} · ${cost}`}));
        });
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
        const technicians = (this.data.actividades || []).filter(activity => activity.origen === 'original' && !this.external(activity));
        technicians.forEach(activity => {
            $container.append($('<dt>').text(activity.descripcion), $('<dd>').text(activity.programacion?.tecnico ?? activity.tecnico ?? 'Sin asignar'));
        });
        $('#form-asignaciones').toggleClass('d-none', this.data.estatus !== 'autorizada' || !technicians.length);
    },
    /** Tarjeta de ejecución del técnico, con observaciones editables según el estado. */
    renderExecution(activity, number) {
        if (this.external(activity)) return this.renderExternalExecution(activity, number);
        const eligible = activity.origen === 'original' || activity.estatus_autorizacion === 'autorizada';
        const [state, tone] = this.activityState(activity, eligible);
        const $row = $('<div>', {class: 'srv-item'}).data('idactividad', activity.idactividad);
        $row.append($('<div>', {class: 'srv-item-cabeza'}).append(
            $('<div>').append($('<h6>', {class: 'srv-item-titulo', text: `${number}. ${activity.descripcion}`}), $('<p>', {class: 'mb-0 srv-tenue srv-ejecutor', text: this.activityMeta(activity)})),
            $('<span>', {class: `srv-chip ${tone}`, text: state})));
        if ((activity.campos || []).length) $row.append($('<div>', {class: 'srv-chips'}).append(activity.campos.map(field => $('<span>', {class: 'srv-chip', text: `${field.etiqueta}: ${field.valor ?? '—'}`}))));
        const $read = $('<dl>', {class: 'srv-lectura srv-ejecucion-lectura'});
        if (activity.tarifa_hora != null) $read.append($('<dt>').text('Tarifa por hora'), $('<dd>').text(`${SrvInventarioUtils.money(activity.tarifa_hora)} / h`));
        const open = (activity.tramos || []).some(segment => !segment.fin);
        const editable = eligible && this.canWrite() && this.data.estatus === 'en_proceso' && activity.fecha_inicio
            && !String(activity.observaciones || '').startsWith('Capturado manualmente por ');
        this.renderWorkshop($row, activity, $read);
        if (!activity.tramos?.length) $read.append($('<dt>').text('Inicio y fin'), $('<dd>').text(activity.fecha_inicio
            ? `${this.dateTime(activity.fecha_inicio)} a ${this.dateTime(activity.fecha_fin)}` : '—'));
        $read.append($('<dt>').text('Costo real de mano de obra'), $('<dd>').append(open ? $('<span>').text('En curso') : this.moneyNode(activity.costo_real)));
        if (!editable) $read.append($('<dt>').text('Observaciones'), $('<dd>').text(activity.observaciones || '—'));
        $row.append($read);
        this.manualCaptureButton($row, activity, eligible);
        if (editable) {
            $row.addClass('ejecucion-actividad');
            const legacyCost = activity.tarifa_hora == null && activity.costo_estimado != null;
            if (legacyCost) this.field($row, 'costo_real', 'Costo real de mano de obra', activity.costo_real, 'number');
            this.field($row, 'observaciones', 'Observaciones', activity.observaciones);
            this.optionalRow($row, [], !!activity.observaciones || (legacyCost && activity.costo_real != null));
        }
        $('#ejecucion-actividades').append($row);
        (activity.materiales || []).forEach(material => this.executionMaterial(material, activity.descripcion, eligible));
    },
    renderExternalExecution(activity, number) {
        const eligible = activity.origen === 'original' || activity.estatus_autorizacion === 'autorizada';
        const capture = eligible && this.canWrite() && ['autorizada', 'en_proceso'].includes(this.data.estatus);
        const invoice = eligible && this.canWrite() && ['en_calidad', 'liberada'].includes(this.data.estatus);
        const [state, tone] = this.activityState(activity, eligible);
        const finished = !!activity.fecha_fin && activity.captura_tiempos_pendiente !== true;
        const files = this.documents(activity, 'factura');
        const $status = $('<div>', {class: 'd-flex flex-wrap justify-content-end gap-2'}).append($('<span>', {class: `srv-chip ${tone}`}).text(state));
        if (eligible && files.length) $status.append($('<span>', {class: 'srv-chip srv-chip-hecho'}).text('Factura cargada'));
        if (eligible && finished && !files.length) $status.append($('<span>', {class: 'srv-chip srv-chip-curso'}).text('Falta factura'));
        const $row = $('<div>', {class: 'srv-item'}).data('idactividad', activity.idactividad);
        $row.append($('<div>', {class: 'srv-item-cabeza'}).append(
            $('<div>').append($('<h6>', {class: 'srv-item-titulo'}).text(`${number}. ${activity.descripcion}`),
                $('<p>', {class: 'mb-0 srv-tenue srv-ejecutor'}).text(this.activityMeta(activity))),
            $status));
        if ((activity.campos || []).length) $row.append($('<div>', {class: 'srv-chips'}).append(activity.campos.map(field => $('<span>', {class: 'srv-chip'}).text(`${field.etiqueta}: ${field.valor ?? '—'}`))));
        const $read = $('<dl>', {class: 'srv-lectura srv-ejecucion-lectura'});
        const pair = (label, value) => $read.append($('<dt>').text(label), $('<dd>').text(value || '—'));
        pair('Inicio', activity.fecha_inicio ? this.dateTime(activity.fecha_inicio) : null);
        pair('Fin', activity.fecha_fin ? this.dateTime(activity.fecha_fin) : null);
        pair('Observaciones', activity.observaciones);
        $read.append($('<dt>').text('Importe real de factura'), $('<dd>').append(this.moneyNode(activity.costo_real)));
        $row.append($read);
        const $actions = $('<div>', {class: 'srv-item-pie srv-ejecucion-acciones'});
        if (capture && !activity.fecha_inicio) {
            $actions.append($('<button>', {type: 'button', class: 'btn srv-btn srv-btn-primario'}).text('Iniciar actividad').on('click', e => {
                this.save('execution', {actividades: [{idactividad: activity.idactividad, iniciar_proveedor: true}], materiales: []}, $(e.currentTarget), 'PUT');
            }));
        }
        this.manualCaptureButton($actions, activity, eligible, activity.fecha_inicio ? 'btn srv-btn srv-btn-primario' : 'btn srv-btn');
        if ((capture && this.data.estatus === 'en_proceso' && activity.fecha_inicio) || invoice) {
            $row.addClass('ejecucion-actividad ejecucion-proveedor');
            const $grid = $('<div>', {class: 'row g-2'});
            this.field($('<div>', {class: 'col-md-6'}).appendTo($grid), 'costo_real', 'Importe real de factura', activity.costo_real, 'number');
            if (capture && !String(activity.observaciones || '').startsWith('Capturado manualmente por ')) {
                this.field($('<div>', {class: 'col-md-6'}).appendTo($grid), 'observaciones', 'Observaciones', activity.observaciones);
            }
            $row.append($('<div>', {class: 'srv-captura'}).append($grid));
            this.optionalRow($row, invoice ? ['costo_real'] : [], activity.costo_real != null || (capture && !!activity.observaciones));
        }
        if (!eligible) $row.append(this.documentBlock(activity, 'cotizacion', false));
        else {
            files.forEach(file => $actions.append(this.evidenceLink(file, true, files)));
            if (finished && this.canUploadDocument(activity, 'factura')) {
                $actions.append($('<button>', {type: 'button', class: `btn srv-btn${files.length ? '' : ' srv-btn-primario'}`, 'data-documento': 'factura'})
                    .text('Cargar factura').data('activityId', activity.idactividad));
            }
            if ($actions.children().length) $row.append($actions);
        }
        $('#ejecucion-actividades').append($row);
        (activity.materiales || []).forEach(material => this.executionMaterial(material, activity.descripcion, eligible));
    },
    manualCaptureButton($row, activity, eligible, buttonClass = 'btn srv-btn mt-2') {
        const cycle = 1 + (this.data.historial || []).filter(entry => entry.accion === 'rechazar_calidad').length;
        const segments = activity.tramos || [];
        const previousCycle = cycle > 1 && (activity.captura_tiempos_pendiente === true || (segments.length && !segments.some(segment => Number(segment.ciclo) === cycle)));
        const extra = !this.external(activity) && !activity.propio && this.canCaptureExtra();
        if (extra && !activity.tecnicoid) return;
        const append = extra && segments.some(segment => Number(segment.ciclo) === cycle);
        const capture = this.canWrite() && ['autorizada', 'en_proceso'].includes(this.data.estatus);
        if (!eligible || (!extra && !capture) || segments.some(segment => !segment.fin)
            || (!append && ((activity.fecha_fin && !previousCycle) || activity.captura_tiempos_pendiente === false))) return;
        const title = append ? 'Agregar tramo' : 'Capturar tiempos';
        $row.append($('<button>', {type: 'button', class: buttonClass}).text(title).on('click', () => {
            const $form = $('#form-captura-tiempos');
            $form[0].reset();
            $form.data({idactividad: activity.idactividad, append: append || !capture});
            $('#titulo-captura-tiempos').text(title);
            const $extra = $('#captura-extra').empty().toggleClass('d-none', !extra);
            this.captureExtra = extra ? SrvHorasExtra.fields($extra) : null;
            $form.find(':submit').attr('data-permiso', extra ? 'SRV_AGENDA|u' : 'SRV_ORDENES|w').removeData('permiso');
            Sys_Core.Auth.applyUIPermissions();
            $('#captura-actividad').text(activity.descripcion);
            const required = !this.external(activity);
            $('#captura-motivo').prop('required', required);
            $('#captura-motivo-label').text(required ? 'Motivo *' : 'Motivo (opcional)');
            const start = append ? activity.fecha_fin : previousCycle ? null : activity.fecha_inicio;
            if (start) $form.find('[name=fecha_inicio]').val(start.replace(' ', 'T'));
            this.modal('modal-captura-tiempos');
        }));
    },
    activityMeta(activity) {
        const plan = activity.programacion;
        const parts = [`Ejecutor: ${this.executor(activity)}`];
        if (plan && !this.external(activity)) parts.push(plan.lugar ?? 'Sin lugar', `Programada ${this.range(plan.inicio, plan.fin)}`);
        if (activity.origen !== 'original') parts.push('Adicional');
        return parts.join(' · ');
    },
    /** Estado a partir de los tramos: el abierto manda; sin tramos, las fechas capturadas. */
    activityState(activity, eligible) {
        if (!eligible) return ['rechazada', 'no_autorizada'].includes(activity.estatus_autorizacion) ? ['Adicional rechazado', 'srv-chip-cancelado'] : ['Adicional por autorizar', 'srv-chip-curso'];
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
        if (this.hasWarehouse()) return;
        const capture = eligible && this.data.estatus === 'en_proceso' && this.canWrite();
        const $row = $('<tr>').data('idmaterial', material.idmaterial);
        if (capture) $row.addClass('ejecucion-material');
        const input = (name, label, value) => $('<input>', {name, type: 'number', min: 0, step: '0.01', class: 'form-control form-control-sm', 'aria-label': `${label}: ${material.descripcion}`}).val(value ?? '');
        const amount = (quantity, cost) => quantity == null || cost == null ? null : Number(quantity) * Number(cost);
        $row.append(
            $('<td>').append($('<div>', {text: material.descripcion}), $('<div>', {class: 'small srv-tenue', text: activity})),
            $('<td>', {text: material.unidad ?? '—'}),
            $('<td>', {class: 'text-end', text: material.cantidad_estimada ?? '—'}),
            $('<td>', {class: 'text-end'}).append(capture ? input('cantidad_consumida', 'Cantidad consumida', material.cantidad_consumida) : document.createTextNode(material.cantidad_consumida ?? '—')),
            $('<td>', {class: 'text-end'}).append(capture ? input('costo_unitario_real', 'Costo unitario real', material.costo_unitario_real) : this.moneyNode(material.costo_unitario_real)),
            $('<td>', {class: 'text-end'}).append(this.moneyNode(amount(material.cantidad_estimada, material.costo_unitario_estimado))),
            $('<td>', {class: 'text-end'}).append(this.moneyNode(amount(material.cantidad_consumida, material.costo_unitario_real))));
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
    // Las marcas de ejecución y programación ya están expresadas en hora de México.
    dateTime(value) {
        return SrvFechas.local(value);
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
    renderWorkshop($row, activity, $read) {
        const segments = activity.tramos || [];
        if (activity.programacion && !segments.length && !activity.fecha_inicio && this.data.estatus === 'en_proceso') {
            $row.append($('<p>', {class: 'alert alert-warning py-2 mt-3 mb-0', text: 'Al capturar los tiempos se dará por terminada la actividad en la bandeja del técnico.'}));
        }
        $read.append($('<dt>').text('Horas hombre'), $('<dd>').text(`${this.hours(activity.horas_reales)} de ${this.hours(activity.horas_estimadas)} estimadas`),
            $('<dt>').text('Tiempo de la actividad'), $('<dd>').text(segments.length ? this.elapsed(segments) : 'Sin tramos registrados'));
        if (!segments.length) return;
        const types = {trabajo: 'Trabajo', pausa: 'Pausa', en_proceso: 'En proceso'};
        const reviews = {por_revisar: 'Por validar', revisado: 'Revisado', corregido: 'Corregido'};
        const showReview = segments.some(item => reviews[item.revision]);
        const showNotes = segments.some(item => String(item.observaciones || '').trim());
        const showCorrection = segments.some(item => this.canCorrect(item));
        const $body = $('<tbody>');
        segments.forEach(item => {
            const reason = [item.motivo, item.motivo_detalle].filter(Boolean).join(': ');
            const $line = $('<tr>');
            const type = item.es_extra ? `Hora extra · ${item.estatus_extra}` : types[item.tipo] ?? item.tipo;
            const values = [item.ciclo, `${type}${reason ? ` (${reason})` : ''}`, item.tecnico ?? '—', this.dateTime(item.inicio), item.fin ? this.dateTime(item.fin) : 'En curso', item.tipo === 'trabajo' ? (item.horas ?? '—') : 'No suma'];
            if (showReview) values.push(reviews[item.revision] ?? '—');
            if (showNotes) values.push(item.observaciones || '—');
            values.forEach(text => $line.append($('<td>').text(text)));
            $line.children().eq(1).addClass(item.tipo === 'trabajo' ? 'srv-tramo-trabajo' : item.tipo === 'en_proceso' ? 'srv-tramo-curso' : '');
            if (showCorrection) {
                const $cell = $('<td>');
                if (this.canCorrect(item)) {
                    $cell.append($('<button>', {type: 'button', class: 'btn btn-sm srv-btn', text: 'Corregir'})
                        .on('click', () => this.openCorrection(activity, item)));
                }
                $line.append($cell);
            }
            $body.append($line);
        });
        const columns = ['Ciclo', 'Tipo', 'Técnico', 'Inicio', 'Fin', 'Horas'];
        if (showReview) columns.push('Revisión');
        if (showNotes) columns.push('Observaciones');
        if (showCorrection) columns.push('Acciones');
        const $head = $('<tr>').append(columns.map(text => $('<th>').text(text)));
        const note = showCorrection ? 'Para cambiarlos, usa Corregir en cada tramo.' : 'Para cambiarlos, corrige el tramo en la agenda.';
        $row.append($('<div>', {class: 'table-responsive srv-tabla-marco mt-3'}).append($('<table>', {class: 'table table-sm srv-tabla srv-tramos-tabla'}).append($('<thead>').append($head), $body)),
            $('<p>', {class: 'form-text mt-1 mb-0', text: `Tiempos medidos en el taller. ${note}`}));
    },
    /** De Iniciar a Terminar, con pausas y esperas; cada ciclo se suma por separado. */
    elapsed(segments) {
        if (segments.some(item => !item.fin)) return 'En curso';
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
            const $head = $('<div>', {class: 'srv-item-cabeza'}).append($('<h6>', {class: 'srv-item-titulo', text: `${title} · ${SrvFechas.utc(item.created_at)} · ${item.usuario ?? 'Sin usuario'}`}));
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
            const $link = this.evidenceLink(ev, false, evidences);
            if (!SrvVisor.isImage(ev)) return $link.text(`${ev.tipo_archivo === 'pdi' ? 'PDI: ' : ''}${ev.nombre_original ?? 'Abrir evidencia'}`);
            return $link.attr('title', ev.nombre_original ?? '').empty().append($('<img>', {class: 'srv-miniatura', src: $link.attr('href'), alt: `Foto de ${label}: ${ev.nombre_original ?? ''}`, loading: 'lazy'}));
        }));
    },
    renderCosts(estimated = this.data.costos?.estimado) {
        const $body = $('#ot-costos').empty();
        const $summary = $('#ot-costos-resumen').empty();
        const $kpi = $('#ot-costos-kpi').empty();
        [['mano_obra', 'Mano de obra'], ['servicios_externos', 'Servicios externos'], ['materiales', 'Materiales'], ['total', 'Total']].forEach(([key, label]) => {
            const planned = estimated?.[key];
            const real = this.data.costos?.real?.[key];
            const nodes = () => [this.moneyNode(planned), document.createTextNode(' / '), this.moneyNode(real)];
            const $real = $('<td>').append(this.moneyNode(real));
            const costs = this.data.costos?.real;
            if (key === 'mano_obra' && costs?.horas_extra > 0) {
                const amount = costs.importe_horas_extra == null ? '' : ` (${this.money(costs.importe_horas_extra)})`;
                $real.append($('<div>', {class: 'srv-tenue small'}).text(`incluye ${costs.horas_extra} h extra${amount}`));
            }
            $body.append($('<tr>').append($('<th>', {scope: 'row', text: label}), $('<td>').append(this.moneyNode(planned)), $real));
            [$summary, $kpi].forEach($table => $table.append($('<tr>', {class: key === 'total' ? 'srv-total' : ''}).append(
                $('<th>', {scope: 'row', class: 'fw-normal', text: label}), $('<td>').append(nodes()))));
        });
        $('#ot-estimado').attr('title', this.data.total_estimado == null ? 'Restringido' : null);
        $('#ot-real').attr('title', this.data.costos?.real?.total == null ? 'Restringido' : null);
        this.renderPendingOvertime();
    },
    renderPendingOvertime() {
        const pending = this.data.horas_extra_pendientes || [];
        const $block = $('#ot-extra-pendientes').empty().toggleClass('d-none', !pending.length);
        if (!pending.length) return;
        $block.append($('<h6>').text('Horas extra pendientes'));
        pending.forEach(item => {
            const $row = $('<div>', {class: 'srv-item mb-2'}).append(
                $('<p>', {class: 'fw-semibold mb-1'}).text(`${item.actividad} · ${item.horas} h · ${item.tramos} ${item.tramos === 1 ? 'tramo' : 'tramos'}`));
            if (item.puede_dictaminar === true) {
                const $comment = $('<input>', {type: 'text', maxlength: 500, class: 'form-control mb-2',
                    placeholder: 'Comentario (opcional)', 'aria-label': 'Comentario opcional'});
                const $actions = $('<div>', {class: 'd-flex gap-2 flex-wrap'});
                for (const [decision, label, style] of [['aprobar', 'Aprobar', 'srv-btn-primario'], ['rechazar', 'Rechazar', 'srv-btn-peligro']]) {
                    const $button = $('<button>', {type: 'button', class: `btn srv-btn ${style}`, text: label});
                    $button.on('click', () => {
                        const comentario = $comment.val().trim();
                        const payload = comentario ? {decision, comentario} : {decision};
                        Sys_Core.Net.post({url: `${this.scheduleApi}/activities/${item.idactividad}/overtime/decision`,
                            payload, $btn: $button, onDone: () => this.load()});
                    });
                    $actions.append($button);
                }
                $row.append($comment, $actions);
            }
            $block.append($row);
        });
    },
    evidenceLink(ev, item = true, group = [ev]) {
        const label = `${ev.nombre_original ?? 'Abrir evidencia'}${item && ev.reactivo_clave ? ` (${this.itemLabel(ev.reactivo_clave, ev.etapa)})` : ''}`;
        return SrvVisor.link(ev, group, file => `${this.api}/evidences/${encodeURIComponent(file.idevidencia)}/file`, label);
    },
    renderEvidences() {
        const $container = $('#ot-evidencias').empty();
        const evidences = this.data.evidencias || [];
        const groups = new Map();
        const groupKey = ev => JSON.stringify(ev.tipo_documento
            ? [ev.idactividad, ev.tipo_documento] : [ev.etapa, ev.idinspeccion, ev.reactivo_clave]);
        evidences.forEach(ev => {
            const key = groupKey(ev);
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(ev);
        });
        evidences.forEach(ev => {
            const activity = (this.data.actividades || []).find(row => Number(row.idactividad) === Number(ev.idactividad));
            const document = ev.tipo_documento ? ` · ${ev.tipo_documento === 'cotizacion' ? 'Cotización' : 'Factura'} · ${activity?.descripcion ?? `Actividad #${ev.idactividad}`}` : '';
            $container.append($('<div>', {class: 'mb-2'}).append(this.evidenceLink(ev, true, groups.get(groupKey(ev))), $('<span>').text(` · ${ev.etapa} · ${ev.tipo_archivo}${document} · ${SrvFechas.utc(ev.created_at)}`)));
        });
        if (!evidences.length) $container.text('Sin evidencias.');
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
        $('#ot-acciones, #accion-inspeccionar').empty();
        // D42: aprobar y rechazar calidad se muestran como un solo botón "Dictamen de calidad".
        const actions = (this.data.acciones_permitidas || []).map(action => ['aprobar_calidad', 'rechazar_calidad'].includes(action) ? 'dictamen_calidad' : action);
        [...new Set(actions)].forEach(action => {
            if (!Object.hasOwn(this.actions, action)) return;
            if (action === 'inspeccionar') $('#accion-inspeccionar').append(this.actionButton(action, true));
            // Autorizar y rechazar van en la tarjeta del adicional.
            else if (!['autorizar_adicional', 'rechazar_adicional'].includes(action)) $('#ot-acciones').append(this.actionButton(action));
        });
    },
    updateForms() {
        if (!this.data) return;
        // Solo edición sin transición: estatus expresamente definidos en el contrato.
        const scope = this.data.estatus === 'inspeccionada';
        const execution = this.data.estatus === 'en_proceso' && this.canWrite();
        const authorizedCapture = this.data.estatus === 'autorizada' && this.canWrite();
        const invoice = this.canWrite() && ['en_calidad', 'liberada'].includes(this.data.estatus) && this.executable().some(activity => this.external(activity));
        const general = this.catalogsReady && ['registrada', 'inspeccionada'].includes(this.data.estatus);
        const evidence = !['finalizada', 'cancelada'].includes(this.data.estatus);
        $('#form-datos > fieldset').prop('disabled', !general);
        $('#guardar-datos, #editar-datos').toggleClass('d-none', !general);
        $('#form-alcance > fieldset').prop('disabled', !scope || !this.catalogsReady);
        $('#guardar-alcance, #agregar-actividad').toggleClass('d-none', !scope);
        // Sin estatus o sin permiso para editar, el alcance se muestra solo en tablas de lectura.
        const editable = scope && typeof MODS !== 'undefined' && Sys_Core.Auth.hasPermissions(MODS.SRV_ORDENES, 'w');
        $('#form-alcance').toggleClass('d-none', !editable);
        $('#alcance-lectura').toggleClass('d-none', editable);
        if (!editable) $('#ot-sin-costo').addClass('d-none');
        const initialRegistered = (this.data.inspecciones || []).some(item => item.tipo === 'inicial');
        $('#form-inspeccion').toggleClass('d-none', initialRegistered);
        $('#inspeccion-ayuda, #inspeccion-progreso').toggleClass('d-none', initialRegistered);
        const documentOnly = this.data.estatus === 'adicional_por_autorizar' && this.canWrite();
        const correction = this.data.actividades?.some(activity => activity.tramos?.some(item => this.canCorrect(item)));
        $('#form-ejecucion > fieldset').prop('disabled', !(execution || authorizedCapture || invoice || documentOnly || this.canCaptureExtra() || correction));
        this.updateExecutionSave(invoice);
        $('#form-evidencias > fieldset').prop('disabled', !evidence);
        $('#subir-evidencias').toggleClass('d-none', !evidence);
        $('#form-inspeccion > fieldset').prop('disabled', !this.can('inspeccionar') || !this.checklists.inspeccion_inicial);
        this.updateQuality();
    },
    updateExecutionSave(invoice) {
        const count = $('#ejecucion-actividades > .ejecucion-actividad :input[name]:enabled, #ejecucion-materiales > .ejecucion-material :input[name]:enabled').length;
        const invoices = $('#ejecucion-actividades > .ejecucion-proveedor [name=costo_real]:enabled').length;
        $('#guardar-ejecucion').toggleClass('d-none', !count)
            .text(invoice || (count > 0 && invoices === count) ? 'Guardar importes de factura' : 'Guardar observaciones');
    },
    async openAction($button) {
        const action = $button.attr('data-ot-action');
        if (!this.can(action)) return;
        if (action === 'cerrar' && this.closeLoading) return;
        if (action === 'enviar_autorizacion' && this.scopeDirty) return Sys_Core.UI.notify('Guarda los cambios de alcance antes de enviar a autorización.', 'warning');
        if (action === 'solicitar_adicional') {
            $('#form-adicional')[0].reset();
            if (!this.catalogsReady) return Sys_Core.UI.notify('Espera a que carguen los catálogos.', 'warning');
            $('#adicional-materiales').empty();
            this.cancelProviderSearches($('#adicional-ejecutor'));
            this.executorEditor($('#adicional-ejecutor').empty(), $('#form-adicional .modal-body'), {}, true);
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
        $form.find('.srv-aviso-autorizacion, .srv-confirmar-consumo').remove();
        if (action === 'cerrar' && this.hasWarehouse()) {
            const order = this.data;
            this.closeLoading = true;
            const consumption = await this.readConsumption();
            this.closeLoading = false;
            if (order !== this.data || !consumption) return;
            if (!consumption.items.some(item => Number(item.cantidad_real) > 0)) {
                const $check = $('<input>', {type: 'checkbox', name: 'confirmar_consumo_cero', class: 'form-check-input me-2', required: true});
                $form.find('.modal-body').append($('<label>', {class: 'form-check mt-3 srv-confirmar-consumo'}).append($check, document.createTextNode('Confirmo que esta OT no consumió materiales')));
            }
        }
        if (['enviar_autorizacion', 'autorizar', 'autorizar_adicional', 'cerrar'].includes(action) && !$('#ot-aviso-documentos').hasClass('d-none')) {
            $form.find('.modal-body').prepend($('<p>', {class: 'alert alert-warning srv-aviso-autorizacion'}).text($('#ot-aviso-documentos').text()));
        }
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
            this.clearInspectionPreviews();
            $('#checklist-inspeccion input[type=text]').trigger('input');
            this.updateInspectionProgress();
            this.updateInspectionPhotoRequirement();
            this.load();
        }});
    }
};

$(document).ready(() => SrvOrdenShow.init());
