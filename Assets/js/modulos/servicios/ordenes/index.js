const SrvOrdenesIndex = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    // Solo fecha (AAAA-MM-DD): new Date() la toma como UTC y en México muestra el día anterior.
    localDate(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value;
    },
    init() {
        Sys_Core.Auth.validateSession();
        const text = $.fn.dataTable.render.text();
        this.table = $('#tblOrdenes').DataTable({
            data: [], responsive: true, autoWidth: false, order: [[0, 'desc']],
            columns: [
                ...['folio', 'vin', 'vin_modelo', 'tipo_servicio_label', 'estatus_label', 'responsable'].map(key => ({data: key, defaultContent: '—', render: text})),
                {data: 'fecha_compromiso', render: (v, type) => type === 'display' ? (v ? Sys_Core.Format.toDate(this.localDate(v)) : '—') : v},
                ...['total_estimado', 'total_real'].map(key => ({data: key, render: (v, type) => type === 'display' ? (v == null ? '—' : Sys_Core.Format.toCurrency(v)) : v})),
                {data: 'idorden', orderable: false, render: (id, type) => type === 'display' ? `<a class="btn btn-sm btn-outline-primary" href="${Sys_Core.Config.baseUrl}/srv_ordenes/show/${encodeURIComponent(id)}">Ver OT</a>` : id}
            ]
        });
        $('#srv-filtros').on('submit', e => { e.preventDefault(); this.load(); });
        $('#srv-filtros').on('reset', () => setTimeout(() => this.load(), 0));
        Sys_Core.Net.get({url: `${this.api}/catalogs`, onSuccess: res => {
            [['estatus', 'estatus'], ['tipo_servicio', 'tipos_servicio']].forEach(([id, key]) => {
                (res.data[key] || []).forEach(item => $(`#${id}`).append($('<option>', {value: item.valor, text: item.etiqueta})));
            });
        }});
        this.load();
    },
    load() {
        const query = new URLSearchParams();
        new FormData(document.getElementById('srv-filtros')).forEach((value, key) => { if (value.trim()) query.set(key, value.trim()); });
        Sys_Core.UI.toggleLoader('#tblOrdenes', true);
        Sys_Core.Net.get({
            url: `${this.api}?${query.toString()}`,
            onSuccess: res => this.table.clear().rows.add(res.data || []).draw(),
            onComplete: () => Sys_Core.UI.toggleLoader('#tblOrdenes', false)
        });
        Sys_Core.Net.get({url: `${this.api}/kpis`, onSuccess: res => {
            const data = res.data;
            $('#kpi-abiertas').text(data.abiertas);
            $('#kpi-registradas').text(data.por_estatus.registrada || 0);
            $('#kpi-en-proceso').text(data.por_estatus.en_proceso || 0);
            $('#kpi-finalizadas').text(data.finalizadas_mes);
        }});
    }
};
$(document).ready(() => SrvOrdenesIndex.init());
