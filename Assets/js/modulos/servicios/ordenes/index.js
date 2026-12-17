const SrvOrdenesIndex = {
    api: `${Sys_Core.Config.baseUrl}/api/v1/service-orders`,
    // Solo fecha (AAAA-MM-DD): new Date() la toma como UTC y en México muestra el día anterior.
    localDate(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value;
    },
    // Solo presentación: color del chip por estatus, como en el detalle.
    tones: {inspeccionada: 'info', autorizada: 'info', en_calidad: 'info', por_autorizar: 'curso', en_proceso: 'curso', adicional_por_autorizar: 'curso', liberada: 'hecho', finalizada: 'hecho', cancelada: 'cancelado'},
    // Nodos con .text(); el HTML sale del DOM ya escapado.
    html(...nodes) {
        return $('<div>').append(...nodes).html();
    },
    chip(value, tone) {
        return value == null || value === '' ? '—' : this.html($('<span>', {class: `srv-chip ${tone}`, text: value}));
    },
    /** Aviso de la fecha compromiso; no aplica a OT finalizadas ni canceladas. */
    dueNotice(value, status) {
        if (!value || ['finalizada', 'cancelada'].includes(status)) return null;
        const [year, month, day] = value.split('-').map(Number);
        const now = new Date();
        const days = Math.round((new Date(year, month - 1, day) - new Date(now.getFullYear(), now.getMonth(), now.getDate())) / 86400000);
        if (days < 0) return ['Vencida', 'srv-aviso-peligro'];
        if (days === 0) return ['Vence hoy', 'srv-aviso-curso'];
        return days === 1 ? ['Vence mañana', 'srv-aviso-curso'] : null;
    },
    init() {
        Sys_Core.Auth.validateSession();
        const text = $.fn.dataTable.render.text();
        this.table = $('#tblOrdenes').DataTable({
            data: [], responsive: true, autoWidth: false, order: [[0, 'desc']],
            columns: [
                {data: 'folio', defaultContent: '—', render: text, className: 'fw-semibold'},
                {data: 'vin', defaultContent: '—', render: text, className: 'srv-mono'},
                {data: 'vin_modelo', defaultContent: '—', render: text},
                {data: 'tipo_servicio_label', defaultContent: '—', render: (v, type) => type === 'display' ? this.chip(v, 'srv-chip-info') : v},
                {data: 'estatus_label', defaultContent: '—', render: (v, type, row) => type === 'display' ? this.chip(v, this.tones[row.estatus] ? `srv-chip-${this.tones[row.estatus]}` : '') : v},
                {data: 'responsable', defaultContent: '—', render: text},
                {data: 'fecha_compromiso', render: (v, type, row) => {
                    if (type !== 'display') return v;
                    if (!v) return '—';
                    const notice = this.dueNotice(v, row.estatus);
                    return this.html(document.createTextNode(Sys_Core.Format.toDate(this.localDate(v))), notice ? $('<span>', {class: `srv-celda-nota ${notice[1]}`, text: notice[0]}) : null);
                }},
                ...['total_estimado', 'total_real'].map(key => ({data: key, render: (v, type) => type === 'display' ? (v == null ? '—' : Sys_Core.Format.toCurrency(v)) : v})),
                {data: 'idorden', orderable: false, render: (id, type) => type === 'display' ? `<a class="btn btn-sm srv-btn" href="${Sys_Core.Config.baseUrl}/srv_ordenes/show/${encodeURIComponent(id)}">Ver OT</a>` : id}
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
