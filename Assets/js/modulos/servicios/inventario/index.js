const SrvInventario = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-inventory`,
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
    async request(path, {method = 'GET', payload, external = false} = {}) {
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
            this.showError({status: res.code || 422, responseJSON: res});
        } catch (xhr) {
            this.showError(xhr);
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
    }
};

$(function () { SrvInventario.init(); });
