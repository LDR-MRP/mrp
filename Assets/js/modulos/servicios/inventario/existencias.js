const SrvInventarioExistencias = {
    warehouses: [],
    rows: [],
    filter: '',
    ready: false,
    sequence: 0,
    states: {
        bajo_minimo: ['Bajo mínimo', 'srv-chip-cancelado'], reorden: ['Reorden', 'srv-chip-curso'],
        sobre_maximo: ['Sobre máximo', 'srv-chip-curso'], sin_existencia: ['Sin existencia', 'srv-chip-cancelado'],
        normal: ['Normal', 'srv-chip-hecho'], sin_nivel: ['Sin nivel', 'srv-chip-info']
    },
    init() {
        $('#inv-stock-warehouse').on('change', () => { this.filter = ''; this.load(); });
        $('#inv-stock-search').on('input', () => this.render());
        $('#inv-stock-refresh').on('click', () => this.loadWarehouses());
        $('#inv-stock-all').on('click', () => { this.filter = ''; this.render(); });
        $('#inv-stock-indicators').on('click', '[data-stock-status]', e => {
            const state = $(e.currentTarget).data('stock-status');
            this.filter = this.filter === state ? '' : state;
            this.render();
        });
        SrvInventario.onTab('existencias', () => this.loadWarehouses());
    },
    async loadWarehouses() {
        const sequence = ++this.sequence;
        const $select = $('#inv-stock-warehouse');
        const selected = $select.val();
        $select.prop('disabled', true);
        this.clear('Cargando almacenes…');
        const rows = await SrvInventario.request('/warehouses');
        if (sequence !== this.sequence) return;
        $select.prop('disabled', false);
        if (!Array.isArray(rows)) { this.clear('No se pudieron cargar los almacenes.'); return; }
        this.warehouses = rows;
        const initial = rows.find(row => String(row.idalmacen) === selected) || rows.find(row => SrvInventario.active(row)) || rows[0];
        SrvInventario.options($select, rows, 'idalmacen', row => SrvInventario.catalogLabel(row), 'Seleccionar almacén', initial?.idalmacen);
        this.load();
    },
    clear(message) {
        this.ready = false;
        this.rows = [];
        $('#inv-stock-status').text(message);
        $('#inv-stock-indicators [data-stock-count]').text('—');
        SrvInventario.message($('#inv-stock-body'), 11, message);
    },
    async load() {
        const sequence = ++this.sequence;
        const warehouse = $('#inv-stock-warehouse').val();
        if (!warehouse) { this.clear('Selecciona un almacén.'); return; }
        this.clear('Cargando existencias…');
        const rows = await SrvInventario.request(SrvInventario.query('/stock', {idalmacen: warehouse}));
        if (sequence !== this.sequence) return;
        if (!Array.isArray(rows)) { this.clear('No se pudieron cargar las existencias.'); return; }
        this.rows = rows;
        this.ready = true;
        this.render();
    },
    render() {
        if (!this.ready) return;
        const query = String($('#inv-stock-search').val() || '').trim().toLocaleLowerCase();
        const rows = this.rows.filter(row => (!this.filter || row.semaforo === this.filter) && `${row.clave} ${row.descripcion}`.toLocaleLowerCase().includes(query));
        $('#inv-stock-indicators [data-stock-status]').each((_, element) => {
            const $button = $(element);
            const state = $button.data('stock-status');
            $button.find('[data-stock-count]').text(this.rows.filter(row => row.semaforo === state).length);
            $button.toggleClass('border-primary', state === this.filter).attr('aria-pressed', String(state === this.filter));
        });
        $('#inv-stock-status').text(`${rows.length} de ${this.rows.length} insumos${this.filter ? ' · ' + this.states[this.filter][0] : ''}`);
        const $body = $('#inv-stock-body').empty();
        const warehouse = $('#inv-stock-warehouse').val();
        rows.forEach(row => {
            const quantity = value => SrvInventario.quantity(value, row.unidad, row.decimales_unidad);
            const $row = SrvInventario.row([row.clave, row.descripcion, row.unidad, quantity(row.cantidad),
                quantity(row.minimo), quantity(row.punto_reorden), quantity(row.maximo),
                SrvInventario.money(row.promedio, 4), SrvInventario.money(row.valor_total)]);
            const [label, style] = this.states[row.semaforo] || [row.semaforo, ''];
            $row.append($('<td>').append($('<span>', {class: `srv-chip ${style}`}).text(label)));
            $row.append($('<td>').append(SrvInventario.button('Ver kárdex', () => SrvInventarioKardex.open(warehouse, row.idinsumo))));
            $body.append($row);
        });
        if (!rows.length) SrvInventario.message($body, 11, 'Sin insumos para mostrar.');
    }
};

$(function () { SrvInventarioExistencias.init(); });
