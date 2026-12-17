const SrvOrdenShow = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    data: null,
    users: [],
    catalogsReady: false,
    checklists: {},
    checklistLoading: {},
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
        aprobar_calidad: ['Aprobar calidad', 'quality', 'u'],
        rechazar_calidad: ['Rechazar calidad', 'quality', 'u'],
        cerrar: ['Cerrar OT', 'close', 'u'],
        cancelar: ['Cancelar OT', 'cancel', 'd']
    },
    init() {
        Sys_Core.Auth.validateSession();
        this.id = Number($('#srv-orden-detalle').attr('data-idorden'));
        if (!Number.isInteger(this.id) || this.id < 1) return;
        this.installSafeResponses();
        this.bind();
        this.load();
        this.loadChecklist('inspeccion_inicial');
        this.loadCatalogs();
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
        return !!this.data && (this.data.acciones_permitidas || []).includes(action);
    },
    bind() {
        $('#srv-orden-detalle').on('click', '[data-ot-action]', e => this.openAction($(e.currentTarget)));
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
                return {...this.values($row.children('.actividad-campos')), ...this.idField($row, 'idactividad'), campos: this.technicalValues($row.children('.campos-tecnicos')), materiales: this.materials($row.children('.materiales'))};
            }).get();
            this.save('scope', {fecha_compromiso: $('#alcance-fecha').val(), actividades, materiales_generales: this.materials($('#alcance-materiales'))}, $('#guardar-alcance'), 'PUT');
        });
        $('#agregar-actividad').on('click', () => this.activityEditor({}));
        $('#agregar-material-general').on('click', () => this.materialEditor($('#alcance-materiales'), {}));
        $('#agregar-material-adicional').on('click', () => this.materialEditor($('#adicional-materiales'), {}));
        $('#srv-orden-detalle').on('click', '.agregar-material', e => this.materialEditor($(e.currentTarget).siblings('.materiales'), {}));
        $('#srv-orden-detalle').on('click', '.quitar-fila', e => $(e.currentTarget).closest('.fila-editable').remove());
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
            const approved = $('#calidad-valor').val() === 'aprobada';
            if (!this.can(approved ? 'aprobar_calidad' : 'rechazar_calidad') || !this.qualityItems().length) return;
            if (approved && !$('#calidad-pdi')[0].files.length) return Sys_Core.UI.notify('Adjunta el PDI para aprobar.', 'warning');
            if (!approved && !$('#calidad-observaciones').val().trim()) return Sys_Core.UI.notify('Escribe las observaciones del rechazo.', 'warning');
            const payload = new FormData(e.currentTarget);
            payload.set('respuestas', JSON.stringify(this.answers($('#checklist-calidad'))));
            this.save('quality', payload, $(e.currentTarget).find(':submit'));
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
    itemLabel(clave) {
        return this.qualityItems().find(item => item.clave === clave)?.descripcion ?? clave;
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
    // photos: pide foto en los reactivos rechazados que la requieran (solo al rechazar calidad).
    renderChecklist($container, prefix, items, photos = false) {
        $container.empty();
        (items || []).forEach((item, index) => {
            const $row = $('<div>', {class: 'checklist-item mb-3'}).data('clave', item.clave);
            const id = `${prefix}-${index}`;
            $row.append($('<label>', {for: id, class: 'form-label', text: item.descripcion}));
            const $select = $('<select>', {id, class: 'form-select mb-2', required: !!item.obligatorio}).append($('<option>', {value: '', text: 'Seleccionar'}));
            (item.opciones || []).forEach(option => $select.append($('<option>', {value: option, text: option})));
            const $comment = $('<input>', {type: 'text', class: 'form-control', placeholder: 'Comentario', 'aria-label': `Comentario: ${item.descripcion}`});
            // Un reactivo opcional sin contestar no se envía: si lleva comentario, pide también la respuesta.
            $comment.on('input', () => $select.prop('required', !!item.obligatorio || $comment.val().trim() !== ''));
            $row.append($select, $comment);
            if (photos && item.requiere_foto) {
                // Deshabilitado, FormData lo omite.
                const $photo = $('<input>', {type: 'file', name: `foto_reactivo[${item.clave}]`, accept: 'image/*', required: true, disabled: true, class: 'form-control'});
                const $label = $('<label>', {class: 'form-label d-none mt-2 w-100', text: `Foto de ${item.descripcion} (obligatoria si se rechaza)`}).append($photo);
                $select.on('change', () => {
                    const rejected = $select.val() === 'rechazado';
                    $label.toggleClass('d-none', !rejected);
                    $photo.prop('disabled', !rejected);
                    if (!rejected) $photo.val('');
                });
                $row.append($label);
            }
            $container.append($row);
        });
    },
    answers($container) {
        return $container.children('.checklist-item').map((i, el) => ({clave: $(el).data('clave'), valor: $(el).find('select').val(), comentario: $(el).find('input[type=text]').val().trim()})).get().filter(answer => answer.valor !== '');
    },
    render() {
        const d = this.data;
        const fields = {folio: d.folio, vin: d.vin, estatus: d.estatus_label || d.estatus, tipo: d.tipo_servicio_label, solicitante: d.solicitante, responsable: d.responsable, ubicacion: d.ubicacion, kilometraje: d.kilometraje, compromiso: d.fecha_compromiso, creada: d.created_at, solicitud: d.descripcion_solicitud, estimado: this.money(d.total_estimado), real: this.money(d.total_real)};
        Object.entries(fields).forEach(([key, value]) => $(`#ot-${key}`).text(value ?? 'Sin dato'));
        $('#ot-vehiculo').text(d.vehiculo ? ['marca', 'modelo', 'anio', 'color'].map(key => d.vehiculo[key] ?? 'Sin dato').join(' · ') : 'Vehículo no disponible');
        this.fillUsers($('#datos-responsable'), d.responsableid);
        $('#datos-ubicacion').val(d.ubicacion ?? '');
        $('#datos-kilometraje').val(d.kilometraje ?? '');
        $('#datos-fecha, #alcance-fecha').val(d.fecha_compromiso || '');
        $('#datos-descripcion').val(d.descripcion_solicitud || '');
        $('#alcance-actividades, #alcance-materiales, #alcance-adicionales, #ejecucion-actividades, #ejecucion-materiales').empty();
        (d.actividades || []).forEach(activity => {
            if (activity.origen === 'original') this.activityEditor(activity);
            else this.renderExtra(activity);
            this.renderExecution(activity);
        });
        (d.materiales_generales || []).forEach(material => {
            this.materialEditor($('#alcance-materiales'), material);
            this.executionMaterial(material, 'General');
        });
        this.renderAssignments();
        this.renderInspections();
        this.renderCosts();
        this.renderEvidences();
        const $history = $('#ot-historial').empty();
        (d.historial || []).forEach(item => {
            const $row = $('<tr>');
            ['created_at', 'usuario', 'accion', 'estatus_anterior', 'estatus_nuevo', 'comentario'].forEach(key => $row.append($('<td>', {text: item[key] ?? '—'})));
            $history.append($row);
        });
        this.renderActions();
        this.updateForms();
        Sys_Core.Auth.applyUIPermissions();
    },
    money(value) {
        return value == null ? 'Sin dato' : Sys_Core.Format.toCurrency(Number(value));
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
        const $row = $('<div>', {class: 'material fila-editable border rounded p-2 mb-2'}).data('idmaterial', material.idmaterial);
        this.field($row, 'descripcion', 'Material', material.descripcion, 'text', true);
        this.field($row, 'unidad', 'Unidad', material.unidad, 'text', true);
        this.field($row, 'cantidad_estimada', 'Cantidad estimada', material.cantidad_estimada, 'number', true);
        this.field($row, 'costo_unitario_estimado', 'Costo unitario estimado', material.costo_unitario_estimado, 'number', true);
        $row.append($('<button>', {type: 'button', class: 'btn btn-outline-danger quitar-fila', text: 'Quitar material', 'data-permiso': 'SRV_ORDENES|w'}));
        $container.append($row);
    },
    materials($container) {
        return $container.children('.material').map((i, el) => ({...this.values($(el)), ...this.idField($(el), 'idmaterial')})).get();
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
        const $row = $('<div>', {class: 'actividad fila-editable border rounded p-3 mb-3'}).data('idactividad', activity.idactividad);
        const $fields = $('<div>', {class: 'actividad-campos'});
        this.field($fields, 'descripcion', 'Actividad', activity.descripcion, 'text', true);
        this.field($fields, 'horas_estimadas', 'Horas estimadas', activity.horas_estimadas, 'number', true);
        this.field($fields, 'costo_estimado', 'Costo estimado de mano de obra', activity.costo_estimado, 'number', true);
        const $technical = $('<div>', {class: 'campos-tecnicos'});
        this.technicalEditor($technical, activity.campos);
        const $materials = $('<div>', {class: 'materiales'});
        (activity.materiales || []).forEach(material => this.materialEditor($materials, material));
        $row.append($fields, $technical, $materials, $('<button>', {type: 'button', class: 'btn btn-outline-secondary agregar-material me-2', text: 'Agregar material', 'data-permiso': 'SRV_ORDENES|w'}), $('<button>', {type: 'button', class: 'btn btn-outline-danger quitar-fila', text: 'Quitar actividad', 'data-permiso': 'SRV_ORDENES|w'}));
        $('#alcance-actividades').append($row);
    },
    renderExtra(activity) {
        const $card = $('<div>', {class: 'border rounded p-3 mb-3'});
        $card.append($('<h6>', {text: activity.descripcion}), $('<p>', {text: `Autorización: ${activity.estatus_autorizacion ?? 'Sin dato'} · Horas: ${activity.horas_estimadas ?? 'Sin dato'} · Mano de obra: ${this.money(activity.costo_estimado)}`}));
        (activity.campos || []).forEach(field => $card.append($('<p>', {class: 'mb-1', text: `${field.etiqueta}: ${field.valor}`})));
        (activity.materiales || []).forEach(material => $card.append($('<p>', {text: `${material.descripcion} · ${material.cantidad_estimada} ${material.unidad} · ${this.money(material.costo_unitario_estimado)}`})));
        if (activity.estatus_autorizacion === 'pendiente') {
            ['autorizar_adicional', 'rechazar_adicional'].forEach(action => {
                if (this.can(action)) $card.append(this.actionButton(action).data('extraId', activity.idactividad));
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
    renderExecution(activity) {
        const eligible = activity.origen === 'original' || activity.estatus_autorizacion === 'autorizada';
        const $row = $('<div>', {class: 'border rounded p-3 mb-3'}).data('idactividad', activity.idactividad);
        $row.append($('<h6>', {text: activity.descripcion}), $('<p>', {text: `Técnico: ${activity.tecnico ?? 'Sin asignar'} · Origen: ${activity.origen} · Autorización: ${activity.estatus_autorizacion ?? '—'}`}));
        if (eligible) $row.addClass('ejecucion-actividad');
        this.renderWorkshop($row, activity);
        const $fields = eligible ? $row : $('<fieldset>', {disabled: true}).appendTo($row);
        // Con tramos, los tiempos los mide el taller: solo se capturan costo y observaciones.
        const measured = !!activity.tramos?.length;
        if (measured) {
            $row.data('medida', {fecha_inicio: activity.fecha_inicio});
        } else {
            this.field($fields, 'fecha_inicio', 'Inicio', (activity.fecha_inicio || '').replace(' ', 'T'), 'datetime-local');
            this.field($fields, 'fecha_fin', 'Fin', (activity.fecha_fin || '').replace(' ', 'T'), 'datetime-local');
            this.field($fields, 'horas_reales', 'Horas reales', activity.horas_reales, 'number');
        }
        this.field($fields, 'costo_real', 'Costo real de mano de obra', activity.costo_real, 'number');
        this.field($fields, 'observaciones', 'Observaciones', activity.observaciones);
        if (eligible && !measured) this.optionalRow($row, ['fecha_inicio'], !!activity.fecha_inicio);
        $('#ejecucion-actividades').append($row);
        (activity.materiales || []).forEach(material => this.executionMaterial(material, activity.descripcion, eligible));
    },
    executionMaterial(material, activity, eligible = true) {
        const $row = $('<div>', {class: 'border rounded p-2 mb-2'}).data('idmaterial', material.idmaterial);
        $row.append($('<p>', {text: `${activity} · ${material.descripcion} · ${material.unidad}`}));
        if (eligible) $row.addClass('ejecucion-material');
        const $fields = eligible ? $row : $('<fieldset>', {disabled: true}).appendTo($row);
        this.field($fields, 'cantidad_consumida', 'Cantidad consumida', material.cantidad_consumida, 'number');
        this.field($fields, 'costo_unitario_real', 'Costo unitario real', material.costo_unitario_real, 'number');
        if (eligible) this.optionalRow($row, ['cantidad_consumida', 'costo_unitario_real'], material.cantidad_consumida != null || material.costo_unitario_real != null);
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
    /** Programación y tiempos medidos. Si la API no los pudo leer, la sección se omite. */
    renderWorkshop($row, activity) {
        const segments = activity.tramos || [];
        if (activity.programacion) $row.append($('<p>', {class: 'mb-2', text: this.scheduleText(activity.programacion)}));
        if (activity.programacion && !segments.length && !activity.fecha_inicio && this.data.estatus === 'en_proceso') {
            $row.append($('<p>', {class: 'alert alert-warning py-2 mb-2', text: 'Si capturas aquí el inicio, el técnico ya no podrá registrar su avance en la bandeja.'}));
        }
        if (!segments.length) return;
        const types = {trabajo: 'Trabajo', pausa: 'Pausa', en_proceso: 'En proceso'};
        const reviews = {por_revisar: 'Por revisar', revisado: 'Revisado', corregido: 'Corregido'};
        const $body = $('<tbody>');
        segments.forEach(item => {
            const reason = [item.motivo, item.motivo_detalle].filter(Boolean).join(': ');
            const $line = $('<tr>');
            [item.ciclo, `${types[item.tipo] ?? item.tipo}${reason ? ` (${reason})` : ''}`, item.tecnico ?? '—', this.dateTime(item.inicio), item.fin ? this.dateTime(item.fin) : 'En curso', item.horas ?? '—', reviews[item.revision] ?? '—', item.observaciones ?? '—']
                .forEach(text => $line.append($('<td>', {text})));
            $body.append($line);
        });
        const $head = $('<tr>').append(['Ciclo', 'Tipo', 'Técnico', 'Inicio', 'Fin', 'Horas', 'Revisión', 'Observaciones'].map(text => $('<th>', {text})));
        $row.append($('<p>', {class: 'mb-1 fw-bold', text: `Horas hombre: ${activity.horas_reales ?? 0} h · Tiempo de la actividad: ${this.elapsed(segments)}`}),
            $('<p>', {class: 'form-text mt-0', text: 'Tiempos medidos en el taller. Para cambiarlos, corrige el tramo en la agenda.'}),
            $('<div>', {class: 'table-responsive'}).append($('<table>', {class: 'table table-sm'}).append($('<thead>').append($head), $body)));
    },
    /** De Iniciar a Terminar, con pausas y esperas; cada ciclo se suma por separado. */
    elapsed(segments) {
        if (segments.some(item => !item.fin)) return 'en curso';
        const time = value => new Date(value.replace(' ', 'T')).getTime();
        const cycles = {};
        segments.forEach(item => (cycles[item.ciclo] ??= []).push(item));
        const total = Object.values(cycles).reduce((sum, items) => sum + Math.max(...items.map(item => time(item.fin))) - Math.min(...items.map(item => time(item.inicio))), 0);
        return `${Math.round(total / 36000) / 100} h`;
    },
    renderInspections() {
        $('#ot-inspecciones, #ot-dictamenes').empty();
        const labels = {inicial: 'Inicial', calidad: 'Calidad', aprobada: 'Aprobada', rechazada: 'Rechazada'};
        (this.data.inspecciones || []).forEach(item => {
            const $card = $('<div>', {class: 'border rounded p-3 mb-3'});
            $card.append($('<h6>', {text: `${labels[item.tipo] ?? item.tipo} · Intento ${item.intento} · ${labels[item.resultado] ?? item.resultado ?? 'Sin resultado'}`}), $('<p>', {text: `${item.usuario ?? 'Sin usuario'} · ${item.created_at ?? ''}`}), $('<p>', {text: item.observaciones ?? ''}));
            (item.respuestas || []).forEach(answer => $card.append($('<p>', {text: `${answer.etiqueta}: ${answer.valor}${answer.comentario ? ` · ${answer.comentario}` : ''}`})));
            const $files = $('<div>');
            (this.data.evidencias || []).filter(ev => Number(ev.idinspeccion) === Number(item.idinspeccion)).forEach(ev => $files.append(this.evidenceLink(ev), document.createTextNode(' ')));
            $card.append($files);
            $(item.tipo === 'inicial' ? '#ot-inspecciones' : '#ot-dictamenes').append($card);
        });
    },
    renderCosts() {
        const $body = $('#ot-costos').empty();
        [['mano_obra', 'Mano de obra'], ['materiales', 'Materiales'], ['total', 'Total']].forEach(([key, label]) => {
            $body.append($('<tr>').append($('<th>', {scope: 'row', text: label}), $('<td>', {text: this.money(this.data.costos?.estimado?.[key])}), $('<td>', {text: this.money(this.data.costos?.real?.[key])})));
        });
    },
    evidenceLink(ev) {
        return $('<a>', {href: `${this.api}/evidences/${encodeURIComponent(ev.idevidencia)}/file`, target: '_blank', rel: 'noopener noreferrer', text: `${ev.nombre_original ?? 'Abrir evidencia'}${ev.reactivo_clave ? ` (${this.itemLabel(ev.reactivo_clave)})` : ''}`});
    },
    renderEvidences() {
        const $container = $('#ot-evidencias').empty();
        (this.data.evidencias || []).forEach(ev => $container.append($('<div>', {class: 'mb-2'}).append(this.evidenceLink(ev), $('<span>', {text: ` · ${ev.etapa} · ${ev.tipo_archivo} · ${ev.created_at ?? ''}`}))));
        if (!(this.data.evidencias || []).length) $container.text('Sin evidencias.');
    },
    actionButton(action, submit = false) {
        const [label, , permission] = this.actions[action];
        const $button = $('<button>', {type: submit ? 'submit' : 'button', class: 'btn btn-outline-primary me-2 mb-2', text: label, 'data-permiso': `SRV_ORDENES|${permission}`});
        if (!submit) $button.attr('data-ot-action', action);
        return $button;
    },
    renderActions() {
        $('#ot-acciones, #accion-inspeccionar, #accion-iniciar').empty();
        (this.data.acciones_permitidas || []).forEach(action => {
            if (!Object.hasOwn(this.actions, action)) return;
            if (action === 'inspeccionar') $('#accion-inspeccionar').append(this.actionButton(action, true));
            else if (action === 'iniciar') $('#accion-iniciar').append(this.actionButton(action, true));
            else if (!['autorizar_adicional', 'rechazar_adicional'].includes(action)) $('#ot-acciones').append(this.actionButton(action));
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
        $('#guardar-datos').toggleClass('d-none', !general);
        $('#form-alcance > fieldset').prop('disabled', !scope);
        $('#guardar-alcance, #agregar-actividad, #agregar-material-general').toggleClass('d-none', !scope);
        $('#form-ejecucion > fieldset').prop('disabled', !execution);
        $('#guardar-ejecucion').toggleClass('d-none', !execution);
        $('#form-evidencias > fieldset').prop('disabled', !evidence);
        $('#subir-evidencias').toggleClass('d-none', !evidence);
        $('#form-asignaciones').toggleClass('d-none', !this.can('iniciar'));
        $('#form-asignaciones > fieldset').prop('disabled', !this.can('iniciar') || !this.catalogsReady);
        $('#form-inspeccion > fieldset').prop('disabled', !this.can('inspeccionar') || !this.checklists.inspeccion_inicial);
        $('#form-calidad :submit').prop('disabled', !this.qualityItems().length);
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
        if (['aprobar_calidad', 'rechazar_calidad'].includes(action)) {
            $('#form-calidad')[0].reset();
            const approved = action === 'aprobar_calidad';
            this.renderChecklist($('#checklist-calidad'), 'calidad', this.qualityItems(), !approved);
            if (!this.qualityItems().length) {
                $('#checklist-calidad').append($('<p>', {class: 'text-warning', text: 'La orden no tiene checklist de calidad configurado. Pide a Sistemas completar su configuración.'}));
            }
            $('#calidad-valor').val(approved ? 'aprobada' : 'rechazada');
            $('#calidad-resultado').text(this.actions[action][0]);
            $('#calidad-pdi').prop('required', approved);
            $('#calidad-observaciones').prop('required', !approved);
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
            this.load();
        }});
    }
};

$(document).ready(() => SrvOrdenShow.init());
