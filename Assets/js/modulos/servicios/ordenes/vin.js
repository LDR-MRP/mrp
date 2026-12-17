const SrvOrdenesVin = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    sequence: 0,
    // Solo fecha (AAAA-MM-DD): new Date() la toma como UTC y en México muestra el día anterior.
    localDate(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value;
    },
    // Solo presentación: color del chip por estatus, como en el detalle.
    tones: {inspeccionada: 'info', autorizada: 'info', en_calidad: 'info', por_autorizar: 'curso', en_proceso: 'curso', adicional_por_autorizar: 'curso', liberada: 'hecho', finalizada: 'hecho', cancelada: 'cancelado'},
    init() {
        Sys_Core.Auth.validateSession();
        // tone: si se indica, el valor va en un chip con esa clase.
        const column = (key, format = value => value, tone = null) => ({
            data: key, defaultContent: '',
            render: (value, type) => type === 'display' ? '' : value,
            createdCell: (cell, value, row) => {
                const text = value == null || value === '' ? '—' : format(value);
                if (tone && text !== '—') $(cell).empty().append($('<span>', {class: `srv-chip ${tone(row)}`, text}));
                else $(cell).text(text);
            }
        });
        this.table = $('#tblOrdenesVin').DataTable({
            data: [], responsive: true, autoWidth: false, order: [[0, 'desc']],
            columns: [
                column('folio'),
                column('tipo_servicio_label', undefined, () => 'srv-chip-info'),
                column('estatus_label', undefined, row => this.tones[row.estatus] ? `srv-chip-${this.tones[row.estatus]}` : ''),
                column('responsable'),
                column('fecha_compromiso', value => Sys_Core.Format.toDate(this.localDate(value))),
                ...['total_estimado', 'total_real'].map(key => column(key, value => Sys_Core.Format.toCurrency(value))),
                {data: 'idorden', orderable: false, defaultContent: '', render: () => '',
                    createdCell: (cell, id) => {
                        if (!/^[1-9]\d*$/.test(String(id))) return;
                        $(cell).empty().append($('<a>', {
                            class: 'btn btn-sm srv-btn',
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
                ['marca', 'modelo', 'anio', 'color'].forEach(key => $(`#vehiculo-${key}`).text(vehicle[key] ?? '—'));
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
