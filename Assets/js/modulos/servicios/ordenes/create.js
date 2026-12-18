const SrvOrdenesCreate = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    verifiedVin: null,
    lookupVersion: 0,
    catalogsReady: false,
    // Solo fecha (AAAA-MM-DD): new Date() la toma como UTC y en México muestra el día anterior.
    localDate(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value;
    },
    init() {
        Sys_Core.Auth.validateSession();
        $('#vin').on('input', () => {
            this.lookupVersion++;
            this.clearVehicle();
        });
        $('#buscar-vin').on('click', () => this.lookup());
        $('#formOrden').on('submit', e => { e.preventDefault(); this.save(); });
        Sys_Core.Net.get({url: `${this.api}/catalogs`, onSuccess: res => {
            const types = (res.data.tipos_servicio || []).filter(item => item.disponible);
            types.forEach(item => $('#tipo_servicio').append($('<option>', {value: item.valor, text: item.etiqueta})));
            (res.data.usuarios || []).forEach(item => $('#responsableid').append($('<option>', {value: item.idusuario, text: item.nombre})));
            // Un tipo solo está disponible con los dos checklists configurados (D8); sin tipos no se puede abrir la OT.
            $('#tipos-aviso').text(types.length ? '' : 'No hay tipos de servicio disponibles. En Catálogos, cada tipo necesita al menos un reactivo obligatorio activo en el Checklist de inspección inicial y en el Checklist de inspección final. Pide a quien administra Catálogos que los configure.').toggleClass('d-none', types.length > 0);
            this.catalogsReady = types.length > 0;
            this.updateSave();
        }});
    },
    updateSave() {
        $('#guardar-orden').prop('disabled', !this.verifiedVin || !this.catalogsReady);
    },
    clearVehicle() {
        this.verifiedVin = null;
        ['marca', 'modelo', 'anio', 'color'].forEach(key => $(`#vehiculo-${key}`).val(''));
        $('#ot-abiertas').empty();
        $('#vin-resultado').text('Busca el VIN para consultar el vehículo.');
        this.updateSave();
    },
    lookup() {
        const vin = $('#vin').val().trim().toUpperCase();
        $('#vin').val(vin);
        const version = ++this.lookupVersion;
        this.clearVehicle();
        if (!vin) return Sys_Core.UI.notify('Escribe el VIN.', 'warning');
        $('#vin-resultado').text('Consultando VIN…');
        Sys_Core.UI.toggleLoader('#buscar-vin', true);
        Sys_Core.Net.get({
            url: `${this.api}/vin-lookup/${encodeURIComponent(vin)}`,
            onSuccess: res => {
                if (version !== this.lookupVersion) return;
                const vehicle = res.data;
                this.verifiedVin = vin;
                ['marca', 'modelo', 'anio', 'color'].forEach(key => $(`#vehiculo-${key}`).val(vehicle[key] ?? '—'));
                $('#vin-resultado').text('VIN encontrado.');
                if ((vehicle.ot_abiertas || []).length) {
                    $('#ot-abiertas').append($('<p>', {class: 'srv-aviso-curso fw-semibold mb-1', text: 'Este VIN tiene órdenes abiertas:'}));
                    vehicle.ot_abiertas.forEach(order => {
                        const date = order.fecha_compromiso ? Sys_Core.Format.toDate(this.localDate(order.fecha_compromiso)) : 'Sin fecha compromiso';
                        $('#ot-abiertas').append($('<div>').append($('<a>', {
                            href: `${Sys_Core.Config.baseUrl}/srv_ordenes/show/${encodeURIComponent(order.idorden)}`,
                            text: `${order.folio} · ${order.estatus_label} · ${date}`
                        })));
                    });
                }
                this.updateSave();
            },
            onComplete: () => {
                Sys_Core.UI.toggleLoader('#buscar-vin', false);
                if (version === this.lookupVersion && !this.verifiedVin) $('#vin-resultado').text('No se pudo validar el VIN. Revisa el dato e intenta de nuevo.');
            }
        });
    },
    save() {
        if (!this.verifiedVin || this.verifiedVin !== $('#vin').val().trim().toUpperCase()) {
            return Sys_Core.UI.notify('Busca y valida el VIN antes de guardar.', 'warning');
        }
        if (!this.catalogsReady || !document.getElementById('formOrden').reportValidity()) return;
        const payload = {vin: this.verifiedVin};
        new FormData(document.getElementById('formOrden')).forEach((value, key) => {
            if (key !== 'vin' && value.trim() !== '') payload[key] = ['responsableid', 'kilometraje'].includes(key) ? Number(value) : value.trim();
        });
        Sys_Core.Net.post({
            url: this.api, payload, $btn: $('#guardar-orden'),
            onDone: res => { window.location.href = `${Sys_Core.Config.baseUrl}/srv_ordenes/show/${encodeURIComponent(res.data.idorden)}`; }
        });
    }
};
$(document).ready(() => SrvOrdenesCreate.init());
