const SrvInventario = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-inventory`,
    movementTypes: {
        inventario_inicial: 'Inventario inicial', compra: 'Compra', ajuste_positivo: 'Ajuste positivo',
        ajuste_negativo: 'Ajuste negativo', traspaso: 'Traspaso', salida_centro_consumo: 'Salida a centro de consumo',
        devolucion_proveedor: 'Devolución a proveedor', salida_ot: 'Salida de OT', devolucion_ot: 'Devolución de OT',
        reverso: 'Reverso', traspaso_entrada: 'Traspaso (entrada)', traspaso_salida: 'Traspaso (salida)'
    },
    init() {
        Sys_Core.Auth.validateSession();
        const tabs = document.querySelectorAll('#inv-tabs [data-bs-toggle="tab"]');
        tabs.forEach(tab => {
            tab.addEventListener('shown.bs.tab', () => {
                history.replaceState(null, '', tab.dataset.bsTarget);
            });
            if (tab.dataset.bsTarget === location.hash) bootstrap.Tab.getOrCreateInstance(tab).show();
        });
    },
    can(permission) {
        return Sys_Core.Auth.hasPermissions(MODS.SRV_ALMACEN, permission);
    },
    async request(path, {method = 'GET', payload, external = false, onError = null} = {}) {
        const token = Sys_Core.Auth.getCookie('mrp_token');
        try {
            const res = await $.ajax({
                url: external ? `${Sys_Core.Config.baseUrl}${path}` : `${this.api}${path}`,
                method,
                dataType: 'json',
                headers: {Authorization: token ? `Bearer ${token}` : ''},
                ...(payload === undefined ? {} : {contentType: 'application/json', data: JSON.stringify(payload)})
            });
            if (res.status === 'success' || res.status === true) return res.data;
            const error = {status: res.code || 422, responseJSON: res};
            if (!onError?.(error)) this.showError(error);
        } catch (xhr) {
            if (!onError?.(xhr)) this.showError(xhr);
        }
        return null;
    },
    showError(xhr) {
        if (xhr.status === 401) {
            Sys_Core.Net.handleError({status: 401, responseJSON: {message: 'La sesión ha expirado.'}});
            return;
        }
        const res = xhr.responseJSON || {};
        const $body = $('<div>').append($('<p>').text(res.message || 'No se pudo completar la solicitud.'));
        const addErrors = (value, path = '') => {
            if (value && typeof value === 'object') {
                Object.entries(value).forEach(([key, item]) => addErrors(item, path ? `${path}.${key}` : key));
            } else if (value != null) {
                $body.append($('<p>', {class: 'mb-1'}).text(path ? `${path}: ${value}` : value));
            }
        };
        addErrors(res.errors);
        const title = {403: 'Acceso restringido', 409: 'Conflicto', 422: 'Datos inválidos'}[xhr.status] ?? 'Error de solicitud';
        Sys_Core.UI.alert(title, $body[0], 'warning');
    },
    active(row) {
        return Number(row.estado) === 2;
    },
    chip(row) {
        const active = this.active(row);
        return $('<span>', {class: `srv-chip ${active ? 'srv-chip-hecho' : ''}`}).text(active ? 'Activo' : 'Inactivo');
    },
    button(label, handler, style = '') {
        return $('<button>', {type: 'button', class: `btn btn-sm srv-btn ${style}`}).text(label).on('click', handler);
    },
    onTab(tab, callback) {
        const element = document.getElementById(`inv-tab-${tab}`);
        element.addEventListener('shown.bs.tab', callback);
        if (element.classList.contains('active')) callback();
    },
    showTab(tab) {
        bootstrap.Tab.getOrCreateInstance(document.getElementById(`inv-tab-${tab}`)).show();
    },
    options($select, rows, key, label, placeholder = 'Seleccionar', selected = '') {
        $select.empty().append($('<option>', {value: ''}).text(placeholder));
        rows.forEach(row => $select.append($('<option>', {value: row[key]}).text(label(row))));
        $select.val(String(selected ?? ''));
        if ($select.val() === null) $select.val('');
    },
    catalogLabel(row) {
        return `${row.clave} · ${row.nombre ?? row.descripcion}${this.active(row) ? '' : ' (Inactivo)'}`;
    },
    catalogName(rows, key, id) {
        if (id == null) return '—';
        const row = rows.find(item => String(item[key]) === String(id));
        return row ? this.catalogLabel(row) : `ID ${id}`;
    },
    movementLabel(type) { return this.movementTypes[type] ?? type; },
    documentLabel(row) {
        return row.serie === 'R' ? `Reverso · ${this.movementLabel(row.tipo)}` : this.movementLabel(row.tipo);
    },
    query(path, filters) {
        const params = new URLSearchParams();
        Object.entries(filters).forEach(([key, value]) => {
            if (value !== '' && value != null) params.set(key, value);
        });
        return `${path}?${params}`;
    },
    message($body, columns, message) {
        $body.empty().append($('<tr>').append($('<td>', {colspan: columns, class: 'srv-tenue'}).text(message)));
    },
    row(values) {
        return $('<tr>').append(values.map(value => $('<td>').text(value ?? '—')));
    },
    numberFormats: new Map(),
    formatNumber(value, decimals, currency = false) {
        if (value == null || value === '' || !Number.isFinite(Number(value))) return '—';
        const precision = Number(decimals);
        const key = `${currency}:${precision}`;
        if (!this.numberFormats.has(key)) {
            this.numberFormats.set(key, new Intl.NumberFormat('es-MX', {
                minimumFractionDigits: precision,
                maximumFractionDigits: precision,
                ...(currency ? {style: 'currency', currency: 'MXN', currencyDisplay: 'narrowSymbol'} : {})
            }));
        }
        return this.numberFormats.get(key).format(Number(value));
    },
    money(value, decimals = 2) {
        return this.formatNumber(value, decimals, true);
    },
    quantity(value, unit, decimals = 4) {
        const formatted = this.formatNumber(value, decimals ?? 4);
        return formatted === '—' || !unit ? formatted : `${formatted} ${unit}`;
    },
    uuid() {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    },
    bindUserSearch($search, $select, $status) {
        let sequence = 0;
        let timer;
        const cancel = () => { ++sequence; clearTimeout(timer); };
        $search.on('input', () => {
            cancel();
            const current = sequence;
            const query = String($search.val()).trim();
            if (query.length < 2) { $status.text('Escribe al menos dos caracteres.'); return; }
            $status.text('Buscando…');
            timer = setTimeout(async () => {
                const data = await this.request(this.query('/users', {q: query}));
                if (current !== sequence) return;
                if (!Array.isArray(data)) { $status.text('No se pudo completar la búsqueda.'); return; }
                const selected = $select.val();
                const selectedText = $select.find(':selected').text();
                const rows = [...data];
                if (selected && !rows.some(user => String(user.id) === selected)) rows.unshift({id: selected, nombre: selectedText});
                this.options($select, rows, 'id', user => user.nombre, 'Seleccionar', selected);
                $status.text(data.length ? `${data.length} resultado(s)` : 'Sin resultados.');
            }, 300);
        });
        return cancel;
    }
};

$(function () { SrvInventario.init(); });
