const SrvInventario = {
    ...SrvInventarioUtils,
    movementTypes: {
        inventario_inicial: 'Inventario inicial', compra: 'Compra', ajuste_positivo: 'Entrada (+)',
        ajuste_negativo: 'Salida (−)', traspaso: 'Traspaso', salida_centro_consumo: 'Salida a centro de consumo',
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
    catalogLabel(row) {
        const label = row.nombre ?? row.descripcion;
        const prefix = row.idmotivo == null ? `${row.clave} · ` : '';
        return `${prefix}${label}${this.active(row) ? '' : ' (Inactivo)'}`;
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
    message($body, columns, message) {
        $body.empty().append($('<tr>').append($('<td>', {colspan: columns, class: 'srv-tenue'}).text(message)));
    },
    row(values) {
        return $('<tr>').append(values.map(value => $('<td>').text(value ?? '—')));
    },
};

$(function () { SrvInventario.init(); });
