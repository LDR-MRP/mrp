const SrvInventarioKardex = {
    pending: null,
    filters: null,
    cursor: null,
    sequence: 0,
    loaded: 0,
    init() {
        $('#inv-kardex-filters').on('submit', e => { e.preventDefault(); this.load(); });
        $('#inv-kardex-warehouse, #inv-kardex-supply').on('change', () => this.load());
        $('#inv-kardex-more').on('click', () => this.load(true));
        SrvInventario.onTab('kardex', () => this.loadCatalogs());
    },
    open(warehouse, supply) {
        this.pending = {warehouse, supply};
        if ($('#inv-tab-kardex').hasClass('active')) this.loadCatalogs();
        else SrvInventario.showTab('kardex');
    },
    async loadCatalogs() {
        const sequence = ++this.sequence;
        const $warehouse = $('#inv-kardex-warehouse');
        const $supply = $('#inv-kardex-supply');
        $('#inv-kardex-more').addClass('d-none');
        $('#inv-kardex-filters :input').prop('disabled', true);
        SrvInventario.message($('#inv-kardex-body'), 11, 'Cargando catálogos…');
        $('#inv-kardex-status').text('');
        const [warehouses, supplies] = await Promise.all([SrvInventario.request('/warehouses'), SrvInventario.request('/supplies')]);
        if (sequence !== this.sequence) return;
        $('#inv-kardex-filters :input').prop('disabled', false);
        if (!Array.isArray(warehouses) || !Array.isArray(supplies)) {
            SrvInventario.message($('#inv-kardex-body'), 11, 'No se pudieron cargar los catálogos.');
            return;
        }
        const selected = this.pending || {warehouse: $warehouse.val(), supply: $supply.val()};
        this.pending = null;
        SrvInventario.options($warehouse, warehouses, 'idalmacen', row => SrvInventario.catalogLabel(row), 'Seleccionar almacén', selected.warehouse);
        SrvInventario.options($supply, supplies, 'idinsumo', row => SrvInventario.catalogLabel(row), 'Seleccionar insumo', selected.supply);
        if ($warehouse.val() && $supply.val()) this.load();
        else SrvInventario.message($('#inv-kardex-body'), 11, 'Selecciona almacén e insumo.');
    },
    async load(more = false) {
        if (more && this.cursor == null) return;
        const sequence = ++this.sequence;
        const $body = $('#inv-kardex-body');
        const $more = $('#inv-kardex-more').prop('disabled', true);
        if (!more) {
            this.filters = {idalmacen: $('#inv-kardex-warehouse').val(), idinsumo: $('#inv-kardex-supply').val()};
            this.cursor = null;
            this.loaded = 0;
            $more.addClass('d-none');
            if (!this.filters.idalmacen || !this.filters.idinsumo) {
                $('#inv-kardex-status').text('');
                SrvInventario.message($body, 11, 'Selecciona almacén e insumo.');
                return;
            }
            SrvInventario.message($body, 11, 'Cargando kárdex…');
        }
        const data = await SrvInventario.request(SrvInventario.query('/kardex', {...this.filters, cursor: this.cursor, limit: 50}));
        if (sequence !== this.sequence) return;
        $more.prop('disabled', false);
        if (!data || !Array.isArray(data.items)) {
            if (!more) SrvInventario.message($body, 11, 'No se pudo cargar el kárdex.');
            return;
        }
        if (!more) $body.empty();
        data.items.forEach(row => {
            const movement = row.serie === 'R' ? `Reverso · ${SrvInventario.movementLabel(row.tipo)}` : SrvInventario.movementLabel(row.tipo);
            const warehouses = row.almacen_destino ? `${row.almacen_origen} → ${row.almacen_destino}` : row.almacen;
            const quantity = value => SrvInventario.quantity(value, row.unidad, row.decimales_unidad);
            $body.append(SrvInventario.row([SrvFechas.utc(row.created_at), row.folio, movement, warehouses,
                SrvInventario.quantity(row.cantidad_capturada, row.unidad_capturada, row.decimales_unidad_capturada),
                quantity(row.cantidad_base), SrvInventario.money(row.costo_unitario_base, 4),
                SrvInventario.money(row.importe), quantity(row.existencia_resultante),
                SrvInventario.money(row.valor_resultante), SrvInventario.money(row.promedio_resultante, 4)]));
        });
        this.loaded += data.items.length;
        this.cursor = data.next_cursor ?? null;
        $more.toggleClass('d-none', this.cursor === null);
        $('#inv-kardex-status').text(`${this.loaded} movimiento(s) cargado(s)`);
        if (!this.loaded) SrvInventario.message($body, 11, 'Sin movimientos para mostrar.');
    }
};

$(function () { SrvInventarioKardex.init(); });
