const SrvCostoReal = {
    labels: {
        materiales: 'Materiales',
        mano_obra: 'Mano de obra interna',
        servicios_externos: 'Servicios externos',
        total: 'Total'
    },
    filters: null,
    page: 1,
    sequence: 0,

    month(now = new Date()) {
        const parts = new Intl.DateTimeFormat('es-MX', {
            timeZone: 'America/Mexico_City', year: 'numeric', month: '2-digit'
        }).formatToParts(now);
        const year = parts.find(part => part.type === 'year').value;
        const month = parts.find(part => part.type === 'month').value;
        const last = new Date(Date.UTC(Number(year), Number(month), 0)).getUTCDate();
        return {desde: `${year}-${month}-01`, hasta: `${year}-${month}-${last}`};
    },

    validate({desde, hasta, rubros}) {
        const valid = value => /^[1-9]\d{3}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        if (!valid(desde) || !valid(hasta)) return 'Indica ambas fechas válidas.';
        if (desde > hasta) return 'La fecha final debe ser igual o posterior a la inicial.';
        // Igual que DateTimeImmutable::modify('+12 months'), incluido el 29 de febrero.
        const limit = new Date(desde);
        limit.setUTCFullYear(limit.getUTCFullYear() + 1);
        if (new Date(hasta) >= limit) return 'El periodo inclusivo admite máximo 12 meses.';
        if (!rubros.length) return 'Elige al menos un rubro.';
        return '';
    },

    params(filters, group, page) {
        const params = new URLSearchParams({
            desde: filters.desde, hasta: filters.hasta,
            incluir_canceladas: filters.canceladas ? '1' : '0'
        });
        if (filters.planta) params.set('plantaid', filters.planta);
        if (filters.tipo) params.set('tipo_servicio', filters.tipo);
        if (filters.modelo === 'sin') params.set('sin_modelo', '1');
        if (filters.modelo.startsWith('modelo:')) params.set('modelo', filters.modelo.slice(7));
        filters.rubros.forEach(key => params.append('rubros[]', key));
        if (group) {
            params.set('agrupar', group);
            params.set('pagina', page);
            params.set('limite', '50');
        }
        return params;
    },

    permissions(allowed) {
        return Object.keys(this.labels).filter(key => key !== 'total').map(key => ({
            key, disabled: !allowed.includes(key), checked: allowed.includes(key)
        }));
    },

    async init() {
        Sys_Core.Auth.validateSession();
        this.api = `${Sys_Core.Config.baseUrl}/api/v1/service-indicators/real-cost`;
        const period = this.month();
        $('#cr-desde').val(period.desde);
        $('#cr-hasta').val(period.hasta);
        $('#cr-form').on('submit', event => {
            event.preventDefault();
            this.search();
        }).on('change', 'input, select', () => this.reset());
        $('#cr-grupo').on('change', () => this.load(1));
        $('#cr-anterior').on('click', () => this.load(this.page - 1));
        $('#cr-siguiente').on('click', () => this.load(this.page + 1));
        $('#cr-excel').on('click', () => this.download());
        try {
            this.catalogs(await this.request('/filters'));
            $('#cr-filtros').prop('disabled', false);
            this.search();
        } catch (error) {
            this.message(error.message, true);
        }
    },

    catalogs(data) {
        const option = (selector, value, label) => $(selector).append($('<option>').val(value).text(label));
        const fixed = data.planta_fija !== null;
        if (!fixed) option('#cr-planta', '', 'Todas las plantas');
        data.plantas.forEach(plant => option('#cr-planta', plant.id, plant.nombre));
        if (fixed) {
            $('#cr-planta').val(String(data.planta_fija)).prop('disabled', true);
            if (!$('#cr-planta').val()) throw new Error('La planta asignada no está disponible.');
        }
        option('#cr-tipo', '', 'Todos los tipos');
        data.tipos.forEach(type => option('#cr-tipo', type.clave, type.nombre));
        option('#cr-modelo', '', 'Todos los modelos');
        option('#cr-modelo', 'sin', 'Sin modelo');
        data.modelos.forEach(model => option('#cr-modelo', `modelo:${model}`, model));
        this.permissions(data.rubros).forEach(item => {
            $(`[name="rubros"][value="${item.key}"]`).prop('disabled', item.disabled).prop('checked', item.checked);
        });
        $('#cr-tarifas').prop('hidden', data.rubros.includes('mano_obra'));
    },

    message(text, error = false) {
        $('#cr-mensaje').toggleClass('srv-costo-error', error).text(text);
    },

    async request(path, excel = false) {
        const token = Sys_Core.Auth.getCookie('mrp_token');
        const response = await fetch(this.api + path, {
            headers: token ? {Authorization: `Bearer ${token}`} : {},
            cache: 'no-store'
        });
        if (response.status === 401) {
            Sys_Core.Net.handleError({status: 401, responseJSON: {message: 'La sesión ha expirado.'}});
        }
        if (excel && response.ok && response.headers.get('Content-Type')?.includes('spreadsheetml.sheet')) {
            return response.blob();
        }
        const body = await response.json().catch(() => ({}));
        if (!excel && response.ok && body.status === 'success') return body.data;
        const errors = Object.values(body.errors || {}).flat();
        throw new Error([body.message || 'No se pudo completar la solicitud.', ...errors].join(' '));
    },

    reset() {
        ++this.sequence;
        this.filters = null;
        $('#cr-resultados').prop('hidden', true);
        $('#cr-excel').prop('disabled', true);
        this.message('');
    },

    search() {
        this.reset();
        const filters = {
            desde: $('#cr-desde').val(), hasta: $('#cr-hasta').val(),
            planta: $('#cr-planta').val(), tipo: $('#cr-tipo').val(), modelo: $('#cr-modelo').val(),
            canceladas: $('#cr-canceladas').prop('checked'),
            rubros: $('[name="rubros"]:checked:not(:disabled)').map((_, input) => input.value).get()
        };
        const error = this.validate(filters);
        if (error) return this.message(error, true);
        this.filters = filters;
        this.load(1);
    },

    async load(page) {
        const current = ++this.sequence;
        const params = this.params(this.filters, $('#cr-grupo').val(), page);
        $('#cr-excel, #cr-anterior, #cr-siguiente, #cr-grupo').prop('disabled', true);
        this.message('Consultando costo real…');
        try {
            const data = await this.request(`?${params}`);
            if (current !== this.sequence) return;
            this.page = data.pagina;
            this.render(data);
            this.message(data.ot ? '' : 'Sin resultados para los filtros elegidos.');
            $('#cr-excel').prop('disabled', !data.ot);
        } catch (error) {
            if (current !== this.sequence) return;
            this.reset();
            this.message(error.message, true);
        } finally {
            if (current === this.sequence || !this.filters) $('#cr-grupo').prop('disabled', false);
        }
    },

    money(value) {
        return new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN'}).format(value);
    },

    render(data) {
        $('#cr-total').text(this.money(data.total));
        $('#cr-ot').text(data.ot);
        $('#cr-promedio').text(this.money(data.promedio_ot));
        const byOrder = data.agrupacion === 'ot';
        const columns = byOrder ? ['Folio', 'VIN', 'Tipo de servicio', 'Modelo', 'Fecha', 'Estatus', 'Marcas']
            : [data.agrupacion === 'modelo' ? 'Modelo' : 'Tipo de servicio', 'OT'];
        const amounts = [...this.filters.rubros, 'total'];
        const header = $('#cr-columnas').empty();
        columns.forEach(label => header.append($('<th scope="col">').text(label)));
        amounts.forEach(key => header.append($('<th scope="col" class="srv-costo-importe">').text(this.labels[key])));
        const body = $('#cr-filas').empty();
        data.filas.forEach(item => {
            const row = $('<tr>');
            if (byOrder) {
                this.orderCells(row, item);
            } else {
                const name = data.agrupacion === 'modelo' ? item.modelo : item.tipo_servicio.nombre;
                row.append($('<td>').text(name), $('<td>').text(item.ot));
            }
            amounts.forEach(key => row.append($('<td class="srv-costo-importe">').text(this.money(item[key]))));
            body.append(row);
        });
        const pages = Math.max(1, Math.ceil(data.total_filas / data.limite));
        $('#cr-pagina').text(`Página ${data.pagina} de ${pages}`);
        $('#cr-anterior').prop('disabled', data.pagina <= 1);
        $('#cr-siguiente').prop('disabled', data.pagina >= pages);
        $('#cr-resultados').prop('hidden', false);
    },

    orderCells(row, item) {
        const link = $('<a>').attr('href', `${Sys_Core.Config.baseUrl}/srv_ordenes/show/${encodeURIComponent(item.idorden)}`)
            .text(item.folio);
        const status = item.cancelada ? 'Cancelada' : 'Finalizada';
        const marks = $('<div class="srv-costo-marcas">');
        if (item.cancelada) marks.append($('<span class="srv-chip srv-chip-cancelado">').text('Cancelada'));
        if (item.historica) marks.append($('<span class="srv-chip srv-chip-info">').text('Materiales de captura manual'));
        if (item.mano_obra_manual) marks.append($('<span class="srv-chip srv-chip-curso">').text('Mano de obra manual'));
        row.append($('<td>').append(link), $('<td class="srv-mono">').text(item.vin),
            $('<td>').text(item.tipo_servicio.nombre), $('<td>').text(item.modelo),
            $('<td>').text(item.fecha.split('-').reverse().join('/')), $('<td>').text(status), $('<td>').append(marks));
    },

    async download() {
        const current = this.sequence;
        $('#cr-excel').prop('disabled', true);
        this.message('Preparando Excel…');
        try {
            const blob = await this.request(`/excel?${this.params(this.filters)}`, true);
            if (current !== this.sequence) return;
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'costo-real.xlsx';
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
            this.message('');
        } catch (error) {
            if (current === this.sequence) this.message(error.message, true);
        } finally {
            if (current === this.sequence) $('#cr-excel').prop('disabled', false);
        }
    }
};

if (typeof module !== 'undefined' && module.exports) {
    module.exports = SrvCostoReal;
} else {
    $(function () { SrvCostoReal.init(); });
}
