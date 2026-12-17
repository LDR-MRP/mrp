const SrvOrdenesVin = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    sequence: 0,
    // Solo fecha (AAAA-MM-DD): new Date() la toma como UTC y en México muestra el día anterior.
    localDate(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value;
    },
    init() {
        Sys_Core.Auth.validateSession();
        const column = (key, format = value => value) => ({
            data: key, defaultContent: '',
            render: (value, type) => type === 'display' ? '' : value,
            createdCell: (cell, value) => $(cell).text(value == null || value === '' ? '—' : format(value))
        });
        this.table = $('#tblOrdenesVin').DataTable({
            data: [], responsive: true, autoWidth: false, order: [[0, 'desc']],
            columns: [
                ...['folio', 'tipo_servicio_label', 'estatus_label', 'responsable'].map(key => column(key)),
                column('fecha_compromiso', value => Sys_Core.Format.toDate(this.localDate(value))),
                ...['total_estimado', 'total_real'].map(key => column(key, value => Sys_Core.Format.toCurrency(value))),
                {data: 'idorden', orderable: false, defaultContent: '', render: () => '',
                    createdCell: (cell, id) => {
                        if (!/^[1-9]\d*$/.test(String(id))) return;
                        $(cell).empty().append($('<a>', {
                            class: 'btn btn-sm btn-outline-primary',
                            href: `${Sys_Core.Config.baseUrl}/srv_ordenes/show/${encodeURIComponent(id)}`
                        }).text('Ver OT'));
                    }}
            ]
        });
        $('#srv-buscar-vin').on('submit', event => {
            event.preventDefault();
            const vin = $('#vin').val().trim().toUpperCase();
            if (!/^[A-Z0-9]{17}$/.test(vin)) {
                $('#vin-resultado').text('El VIN debe tener 17 caracteres alfanuméricos.');
                return;
            }
            window.location.href = `${Sys_Core.Config.baseUrl}/srv_ordenes/vin/${encodeURIComponent(vin)}`;
        });
        const vin = $('#srv-vin').attr('data-vin');
        $('#vin').val(vin);
        if (/^[A-Z0-9]{17}$/.test(vin)) this.load(vin);
    },
    load(vin) {
        const sequence = ++this.sequence;
        this.table.clear().draw();
        ['marca', 'modelo', 'anio', 'color'].forEach(key => $(`#vehiculo-${key}`).text('—'));
        $('#vin-resultado').text('Consultando VIN…');
        $('#buscar-vin').prop('disabled', true);
        $.ajax({
            url: `${this.api}/by-vin/${encodeURIComponent(vin)}`,
            type: 'GET', dataType: 'json',
            success: res => {
                if (sequence !== this.sequence) return;
                if (res.status !== 'success' && res.status !== true) {
                    $('#vin-resultado').text(res.message || 'No se pudo consultar el VIN.');
                    return;
                }
                const data = res.data || {};
                const vehicle = data.vehiculo || {};
                ['marca', 'modelo', 'anio', 'color'].forEach(key => $(`#vehiculo-${key}`).text(vehicle[key] ?? 'Sin dato'));
                const orders = Array.isArray(data.ordenes) ? data.ordenes : [];
                this.table.rows.add(orders).draw();
                $('#vin-resultado').text(`${vin}: ${orders.length ? `${orders.length} OT encontradas.` : 'Sin órdenes de servicio.'}${data.vehiculo ? '' : ' Datos del vehículo no disponibles.'}`);
            },
            error: xhr => {
                if (sequence !== this.sequence) return;
                if (xhr.status === 401) {
                    Sys_Core.Net.handleError({status: 401, responseJSON: {message: 'La sesión ha expirado.'}});
                    return;
                }
                $('#vin-resultado').text(xhr.responseJSON?.message || 'No se pudo consultar el VIN. Intenta de nuevo.');
            },
            complete: () => {
                if (sequence === this.sequence) $('#buscar-vin').prop('disabled', false);
            }
        });
    }
};
$(document).ready(() => SrvOrdenesVin.init());
