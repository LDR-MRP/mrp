const SrvTarifas = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-rates`,
    periods: [],
    technician: null,
    period: null,
    loadSequence: 0,
    historySequence: 0,
    init() {
        Sys_Core.Auth.validateSession();
        this.installSafeResponses();
        $('#tar-form').on('submit', e => { e.preventDefault(); this.saveRate(); });
        $('#tar-periodo-form').on('submit', e => { e.preventDefault(); this.previewHours(); });
        $('#tar-factor-form').on('submit', e => { e.preventDefault(); this.saveFactor(); });
        this.load();
    },
    can(permission) {
        return Sys_Core.Auth.hasPermissions(MODS.SRV_TARIFAS, permission);
    },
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
                if (xhr.status === 409) this.load();
            };
        });
    },
    showError(xhr) {
        const res = xhr.responseJSON || {};
        const $body = $('<div>').append($('<p>').text(res.message || 'No se pudo completar la solicitud.'));
        const addErrors = (value, path) => {
            if (value && typeof value === 'object') {
                Object.entries(value).forEach(([key, item]) => addErrors(item, path ? `${path}.${key}` : key));
            } else if (value != null) {
                $body.append($('<p>', {class: 'mb-1'}).text(`${path}: ${value}`));
            }
        };
        addErrors(res.errors, '');
        const title = {403: 'Acceso restringido', 409: 'Conflicto', 422: 'Datos inválidos'}[xhr.status] ?? 'Error de solicitud';
        Sys_Core.UI.alert(title, $body[0], 'warning');
    },
    active(state) {
        return Number(state) === 2;
    },
    periodName(id) {
        return this.periods.find(period => Number(period.idperiodo) === Number(id))?.nombre ?? '—';
    },
    chip(state, configured = true) {
        const active = this.active(state);
        return $('<span>', {class: `srv-chip ${active ? 'srv-chip-hecho' : configured ? '' : 'srv-chip-curso'}`})
            .text(configured ? active ? 'Activo' : 'Inactivo' : 'Sin configurar');
    },
    button(text, handler, style = '') {
        return $('<button>', {type: 'button', class: `btn btn-sm srv-btn me-1 mb-1 ${style}`}).text(text).on('click', handler);
    },
    row(values, inactive = false) {
        const $row = $('<tr>', {class: inactive ? 'srv-fila-inactiva' : ''});
        values.forEach(value => $row.append($('<td>').text(value ?? '—')));
        return $row;
    },
    message($body, columns, message) {
        $body.empty().append($('<tr>').append($('<td>', {colspan: columns, class: 'srv-tenue'}).text(message)));
    },
    load() {
        const sequence = ++this.loadSequence;
        this.loadFactor(sequence);
        let loadedPeriods = false;
        Sys_Core.Net.get({url: `${this.api}/periods`, onSuccess: res => {
            if (sequence !== this.loadSequence) return;
            loadedPeriods = true;
            this.periods = res.data || [];
            this.renderPeriods();
            let loadedTechnicians = false;
            Sys_Core.Net.get({url: `${this.api}/technicians`, onSuccess: result => {
                if (sequence !== this.loadSequence) return;
                loadedTechnicians = true;
                this.renderTechnicians(result.data || []);
            }, onComplete: () => {
                if (sequence === this.loadSequence && !loadedTechnicians) this.message($('#tar-tecnicos'), 6, 'No se pudieron cargar los técnicos.');
            }});
        }, onComplete: () => {
            if (sequence === this.loadSequence && !loadedPeriods) {
                this.message($('#tar-periodos'), 4, 'No se pudieron cargar los periodos.');
                this.message($('#tar-tecnicos'), 6, 'No se pudieron cargar los técnicos.');
            }
        }});
    },
    loadFactor(sequence) {
        const $input = $('#tar-factor').prop('disabled', true);
        const $button = $('#tar-factor-form :submit').prop('disabled', true).toggleClass('d-none', !this.can('u'));
        const $notice = $('#tar-factor-aviso').text('Cargando…');
        let loaded = false;
        Sys_Core.Net.get({url: `${this.api}/overtime-factor`, onSuccess: res => {
            if (sequence !== this.loadSequence) return;
            loaded = true;
            $input.val(res.data.factor).prop('disabled', !this.can('u'));
            $button.prop('disabled', !this.can('u'));
            $notice.text('Se aplica al aprobar horas extra. Las ya aprobadas conservan su factor.');
        }, onComplete: () => {
            if (sequence === this.loadSequence && !loaded) $notice.text('No se pudo consultar el factor.');
        }});
    },
    saveFactor() {
        if (!this.can('u')) return;
        const value = $('#tar-factor').val();
        if (!/^\d+(\.\d{1,2})?$/.test(value) || Number(value) < 1.01 || Number(value) > 5) {
            return Sys_Core.UI.notify('Indica un factor de 1.01 a 5.00 con máximo dos decimales.', 'warning');
        }
        const factor = Number(value).toFixed(2);
        Sys_Core.Net.post({url: `${this.api}/overtime-factor`, method: 'PUT', payload: {factor},
            $btn: $('#tar-factor-form :submit'), onDone: res => {
                $('#tar-factor').val(res.data.factor);
                $('#tar-factor-aviso').text('Factor guardado. Las horas ya aprobadas conservan su factor.');
            }});
    },
    renderTechnicians(rows) {
        const $body = $('#tar-tecnicos').empty();
        rows.forEach(row => {
            const configured = row.idtarifa != null;
            const active = this.active(row.estado);
            const $row = this.row([row.nombre, row.salario_neto, this.periodName(row.idperiodo), row.tarifa_hora], configured && !active);
            const $actions = $('<td>');
            if (!configured && this.can('w')) $actions.append(this.button('Configurar', () => this.openRate(row), 'srv-btn-primario'));
            if (configured && active && this.can('u')) $actions.append(this.button('Cambiar', () => this.openRate(row)));
            if (configured && this.can('r')) $actions.append(this.button('Historial', () => this.history(row)));
            if (configured && this.can('d')) {
                $actions.append(this.button(active ? 'Inactivar' : 'Reactivar', e => this.toggle(row, $(e.currentTarget)), active ? 'srv-btn-peligro' : ''));
            }
            $body.append($row.append($('<td>').append(this.chip(row.estado, configured)), $actions));
        });
        if (!rows.length) this.message($body, 6, 'No hay técnicos elegibles.');
    },
    renderPeriods() {
        const $body = $('#tar-periodos').empty();
        this.periods.forEach(period => {
            const $actions = $('<td>');
            if (this.can('u') && this.active(period.estado)) $actions.append(this.button('Cambiar horas', () => this.openPeriod(period)));
            $body.append(this.row([period.nombre, period.horas], !this.active(period.estado))
                .append($('<td>').append(this.chip(period.estado)), $actions));
        });
        if (!this.periods.length) this.message($body, 4, 'Sin periodos.');
    },
    modal(id) {
        return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    },
    openRate(row) {
        this.technician = row;
        $('#tar-titulo').text(row.idtarifa == null ? 'Configurar tarifa' : 'Cambiar tarifa');
        $('#tar-tecnico').text(row.nombre);
        $('#tar-salario').val(row.salario_neto ?? '');
        const $select = $('#tar-periodo').empty().append($('<option>', {value: '', text: 'Seleccionar'}));
        this.periods.filter(period => this.active(period.estado)).forEach(period => {
            $select.append($('<option>', {value: period.idperiodo}).text(period.nombre));
        });
        $select.val(row.idperiodo ?? '');
        this.modal('tar-modal').show();
    },
    saveRate() {
        const row = this.technician;
        if (!row) return;
        const create = row.idtarifa == null;
        if (!this.can(create ? 'w' : 'u')) return;
        const payload = {idperiodo: Number($('#tar-periodo').val()), salario_neto: $('#tar-salario').val()};
        if (create) payload.tecnicoid = row.tecnicoid;
        Sys_Core.Net.post({
            url: `${this.api}/technicians${create ? '' : '/' + row.tecnicoid}`,
            method: create ? 'POST' : 'PUT', payload, $btn: $('#tar-form :submit'),
            onDone: () => { this.modal('tar-modal').hide(); this.load(); }
        });
    },
    toggle(row, $btn) {
        if (!this.can('d')) return;
        const active = this.active(row.estado);
        const verb = active ? 'Inactivar' : 'Reactivar';
        Sys_Core.UI.confirm({title: `¿${verb} tarifa?`, text: row.nombre, confirmText: verb}).then(result => {
            if (!result.isConfirmed) return;
            Sys_Core.Net.post({
                url: `${this.api}/technicians/${row.tecnicoid}/status`, payload: {activo: !active}, $btn,
                onDone: () => this.load()
            });
        });
    },
    history(row) {
        const sequence = ++this.historySequence;
        const $body = $('#tar-historial');
        $('#tar-historial-tecnico').text(row.nombre);
        this.message($body, 9, 'Cargando historial…');
        this.modal('tar-historial-modal').show();
        let loaded = false;
        Sys_Core.Net.get({url: `${this.api}/technicians/${row.tecnicoid}/history`, onSuccess: res => {
            if (sequence !== this.historySequence) return;
            loaded = true;
            $body.empty();
            const actions = {alta: 'Alta', cambio_salario: 'Cambio de salario', baja: 'Baja', reactivacion: 'Reactivación', recalculo_periodo: 'Recálculo de periodo'};
            (res.data || []).forEach(version => {
                const $row = this.row([SrvFechas.utc(version.created_at), actions[version.accion] ?? version.accion,
                    this.periodName(version.idperiodo), version.salario_neto, version.horas_periodo, version.tarifa_hora]);
                $body.append($row.append($('<td>').append(this.chip(version.estado_tarifa)),
                    $('<td>').text(version.motivo ?? '—'), $('<td>').text(version.created_by ?? '—')));
            });
            if (!$body.children().length) this.message($body, 9, 'Sin historial.');
        }, onComplete: () => {
            if (sequence === this.historySequence && !loaded) this.message($body, 9, 'No se pudo cargar el historial.');
        }});
    },
    openPeriod(period) {
        this.period = period;
        $('#tar-periodo-nombre').text(period.nombre);
        $('#tar-horas').val(period.horas);
        this.modal('tar-periodo-modal').show();
    },
    previewHours() {
        if (!this.period || !this.can('u')) return;
        const period = this.period;
        const payload = {horas: $('#tar-horas').val()};
        const $btn = $('#tar-periodo-form :submit');
        const url = `${this.api}/periods/${period.idperiodo}`;
        Sys_Core.Net.post({url: `${url}/preview`, payload, $btn, onDone: res => {
            if (this.period !== period || $('#tar-horas').val() !== payload.horas || !$('#tar-periodo-modal').hasClass('show')) return;
            Sys_Core.UI.confirm({
                title: '¿Aplicar nuevas horas?',
                text: `Se recalcularán las tarifas de ${res.data.tecnicos_afectados} técnicos en todas las plantas. Horas nuevas: ${payload.horas}.`,
                confirmText: 'Aplicar cambio'
            }).then(result => {
                if (!result.isConfirmed || this.period !== period || $('#tar-horas').val() !== payload.horas) return;
                Sys_Core.Net.post({url, method: 'PUT', payload, $btn, onDone: applied => {
                    this.modal('tar-periodo-modal').hide();
                    Sys_Core.UI.notify(`Tarifas recalculadas: ${Number(applied.data.tecnicos_afectados)}.`, 'success');
                    this.load();
                }});
            });
        }});
    }
};

$(document).ready(() => SrvTarifas.init());
