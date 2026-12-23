const SrvInventarioSupply = {
    data: null,
    items: [],
    id: null,
    sequence: 0,
    detailSequence: 0,
    nextCursor: null,
    filters: {},
    plants: [],
    warehouseDraft: null,
    canRead() {
        return SrvInventario.can('r');
    },
    init() {
        if (!this.canRead()) {
            $('#inv-tab-por_surtir, #inv-por_surtir').addClass('d-none');
            return;
        }
        const params = new URLSearchParams(location.search);
        $('#inv-supply-folio').val(params.get('folio') || '');
        $('#inv-supply-mode').val(['surtir', 'adicional', 'devolver'].includes(params.get('modo')) ? params.get('modo') : 'surtir');
        this.bindWarehouse();
        const plant = $('#inv-tabs').attr('data-planta-alcance');
        const plantsReady = SrvInventarioUtils.request(SrvInventarioUtils.query('/api/v1/catalogs/plants', {plantaid: plant}), {external: true}).then(rows => {
            if (!Array.isArray(rows)) return;
            this.plants = plant ? rows.filter(row => String(row.idplanta) === plant) : rows;
            SrvInventarioUtils.options($('#inv-supply-plant'), this.plants, 'idplanta', row => row.nombre_planta, 'Todas las plantas visibles');
        });
        $('#inv-supply-filters').on('submit', e => {
            e.preventDefault();
            this.detailSequence++;
            this.data = null;
            this.items = [];
            $('#inv-supply-detail').addClass('d-none');
            this.loadList();
        });
        $('#inv-supply-more').on('click', () => this.loadList(true));
        let first = true;
        SrvInventario.onTab('por_surtir', async () => {
            await plantsReady;
            await this.loadList();
            if (first && params.get('idorden')) await this.selectOrder(params.get('idorden'));
            first = false;
        });
    },
    async loadList(append = false) {
        if (!this.canRead() || (append && this.nextCursor == null)) return;
        const sequence = ++this.sequence;
        const $body = $('#inv-supply-orders');
        if (!append) {
            $body.empty();
            this.nextCursor = null;
            this.filters = {modo: $('#inv-supply-mode').val() || 'surtir', folio: $('#inv-supply-folio').val(), plantaid: $('#inv-supply-plant').val()};
        }
        $('#inv-supply-list-status').text('Consultando OT…');
        $('#inv-supply-more').prop('disabled', true);
        const result = await SrvInventarioUtils.request(SrvInventarioUtils.query('/orders/pending-supply', {
            ...this.filters, cursor: this.nextCursor
        }));
        if (sequence !== this.sequence) return;
        $('#inv-supply-more').prop('disabled', false).toggleClass('d-none', this.nextCursor == null);
        if (!result || !Array.isArray(result.items)) { $('#inv-supply-list-status').text('No se pudo consultar la bandeja.'); return; }
        this.nextCursor = result.next_cursor;
        result.items.forEach(row => $body.append($('<tr>').append(
            $('<td>').text(row.folio), $('<td>').text(this.plants.find(plant => String(plant.idplanta) === String(row.plantaid))?.nombre_planta ?? row.plantaid),
            $('<td>').text(row.estatus.replaceAll('_', ' ')),
            $('<td>').append($('<button>', {type: 'button', class: 'btn srv-btn btn-sm'}).text('Ver detalle').on('click', () => this.selectOrder(row.idorden)))
        )));
        $('#inv-supply-list-status').text(!append && !result.items.length ? 'Sin OT pendientes para este filtro.' : '');
        $('#inv-supply-more').toggleClass('d-none', this.nextCursor == null);
    },
    async selectOrder(id) {
        if (!this.canRead()) return;
        const sequence = ++this.detailSequence;
        this.data = null;
        this.items = [];
        $('#inv-supply-detail').addClass('d-none');
        const detail = await SrvInventarioUtils.request(SrvInventarioUtils.query('/orders/pending-supply', {idorden: id}));
        if (sequence !== this.detailSequence || !detail || !detail.order || !Array.isArray(detail.items)) return;
        this.data = detail.order;
        this.id = Number(detail.order.idorden);
        this.items = detail.items;
        $('#inv-supply-detail-title').text(detail.order.folio);
        const $body = $('#inv-supply-detail-rows').empty();
        this.items.forEach(item => {
            const qty = value => SrvInventarioUtils.compactQuantity(value, item.unidad, item.decimales_unidad);
            $body.append($('<tr>').append($('<td>').text(item.descripcion), ...[
                qty(item.cantidad_estimada), qty(item.cantidad_entregada), qty(item.cantidad_devuelta), qty(item.cantidad_pendiente),
                `${item.variacion_pct} %`, qty(item.cantidad_maxima)
            ].map(value => $('<td>', {class: 'text-end'}).text(value))));
        });
        if (!this.items.length) SrvInventario.message($body, 7, 'Sin materiales.');
        $('#inv-supply-issue').toggleClass('d-none', !this.canWarehouse('salida_ot') || !this.items.some(item => Number(item.estado) === 2 && Number(item.cantidad_maxima) > 0));
        $('#inv-supply-return').toggleClass('d-none', !this.canWarehouse('devolucion_ot') || !this.items.some(item => Number(item.cantidad_real) > 0));
        $('#inv-supply-detail').removeClass('d-none');
    },
    canWarehouse(type) {
        if (!this.data || Number(this.data.materiales_historicos) !== 0 || !this.canRead() || !SrvInventario.can('w')) return false;
        const statuses = ['autorizada', 'en_proceso', 'adicional_por_autorizar'];
        if (type === 'devolucion_ot') statuses.push('en_calidad', 'liberada', 'cancelada');
        return statuses.includes(this.data.estatus);
    },
    bindWarehouse() {
        $('#inv-supply-issue').on('click', () => this.openWarehouse('salida_ot'));
        $('#inv-supply-return').on('click', () => this.openWarehouse('devolucion_ot'));
        this.cancelReceiverSearch = SrvInventarioUtils.bindUserSearch($('#ot-almacen-buscar-tecnico'), $('#ot-almacen-tecnico'), $('#ot-almacen-busqueda'));
        $('#ot-almacen-id').on('change', () => this.selectWarehouse());
        $('#ot-almacen-agregar').on('click', () => this.addWarehouseLine());
        $('#form-ot-almacen').on('submit', e => {
            e.preventDefault();
            this.submitWarehouse();
        });
    },
    async openWarehouse(type) {
        if (!this.canWarehouse(type) || this.warehouseDraft?.submitting) return;
        const draft = {type, uuid: SrvInventarioUtils.uuid(), loading: true, supplies: [], units: [], outputs: [], stock: [], stockSequence: 0};
        this.warehouseDraft = draft;
        const order = this.data;
        const returning = type === 'devolucion_ot';
        const $form = $('#form-ot-almacen');
        $form[0].reset();
        $('#ot-almacen-comentario').val('');
        this.cancelReceiverSearch();
        $('#ot-almacen-lineas').empty();
        SrvInventarioUtils.options($('#ot-almacen-id'), [], 'idalmacen', row => row.nombre);
        SrvInventarioUtils.options($('#ot-almacen-tecnico'), [], 'id', row => row.nombre);
        $('#ot-almacen-busqueda').text('Escribe al menos dos caracteres.');
        $('#titulo-ot-almacen').text(`${returning ? 'Registrar devolución' : 'Registrar salida'} · ${order.folio}`);
        $('#ot-almacen-linea-titulo').text(returning ? 'Salida pendiente' : 'Insumo');
        $('#ot-almacen-receptor').toggleClass('d-none', returning).find(':input').prop('disabled', returning);
        $('#ot-almacen-estado').text('Cargando catálogos…');
        $('#ot-almacen-guardar, #ot-almacen-agregar, #ot-almacen-id').prop('disabled', true);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ot-almacen')).show();
        const request = path => SrvInventarioUtils.request(path);
        const [warehouses, units, outputs] = await Promise.all([
            request('/warehouses'), returning ? [] : request('/units'),
            returning ? request(`/orders/${this.id}/outputs`) : []
        ]);
        if (draft !== this.warehouseDraft || order !== this.data) return;
        draft.loading = false;
        if (![warehouses, units, outputs].every(Array.isArray)) {
            $('#ot-almacen-estado').text('No se pudieron cargar los datos. Cierra el formulario y vuelve a abrirlo.');
            return;
        }
        draft.supplies = this.items.filter(row => Number(row.estado) === 2 && Number(row.cantidad_maxima) > 0);
        draft.units = units.filter(row => Number(row.estado) === 2);
        draft.outputs = outputs.filter(row => Number(row.cantidad_pendiente) > 0);
        const choices = warehouses.filter(row => Number(row.estado) === 2 && Number(row.plantaid) === Number(order.plantaid)
            && (!returning || draft.outputs.some(line => Number(line.idalmacen) === Number(row.idalmacen))));
        SrvInventarioUtils.options($('#ot-almacen-id'), choices, 'idalmacen', row => `${row.clave} · ${row.nombre}`, 'Seleccionar almacén', choices.length === 1 ? choices[0].idalmacen : '');
        $('#ot-almacen-id').prop('disabled', !choices.length);
        $('#ot-almacen-estado').text(choices.length ? 'Selecciona el almacén y las líneas.' : returning ? 'Sin salidas pendientes en almacenes activos.' : 'Sin almacenes activos en la planta.');
        $('#ot-almacen-guardar, #ot-almacen-agregar').prop('disabled', true);
        if (choices.length === 1) await this.selectWarehouse();
    },
    async selectWarehouse() {
        const draft = this.warehouseDraft;
        const warehouse = $('#ot-almacen-id').val();
        if (!draft || draft.loading || draft.submitting) return;
        const sequence = ++draft.stockSequence;
        $('#ot-almacen-lineas').empty();
        $('#ot-almacen-guardar, #ot-almacen-agregar').prop('disabled', true);
        if (!warehouse) return;
        if (draft.type === 'salida_ot') {
            $('#ot-almacen-estado').text('Consultando existencias…');
            const rows = await SrvInventarioUtils.request(SrvInventarioUtils.query('/stock', {idalmacen: warehouse}));
            if (draft !== this.warehouseDraft || sequence !== draft.stockSequence) return;
            if (!Array.isArray(rows)) { $('#ot-almacen-estado').text('No se pudieron consultar las existencias.'); return; }
            draft.stock = rows;
        }
        $('#ot-almacen-estado').text('Selecciona las líneas.');
        $('#ot-almacen-guardar, #ot-almacen-agregar').prop('disabled', false);
        this.addWarehouseLine();
    },
    addWarehouseLine() {
        const draft = this.warehouseDraft;
        const warehouse = $('#ot-almacen-id').val();
        if (!draft || draft.loading || draft.submitting || !warehouse || !this.canWarehouse(draft.type)) return;
        const returning = draft.type === 'devolucion_ot';
        const $supply = $('<select>', {class: 'form-select', required: true, 'aria-label': returning ? 'Salida pendiente' : 'Insumo'});
        const $unit = $('<select>', {class: 'form-select', required: true, 'aria-label': 'Unidad'});
        const $quantity = $('<input>', {class: 'form-control', type: 'number', min: '0.0001', step: '0.0001', required: true, 'aria-label': 'Cantidad'});
        const $pending = $('<small>', {class: 'srv-tenue'});
        const $row = $('<tr>').append($('<td>').append($supply, $pending), $('<td>').append($unit), $('<td>').append($quantity));
        const choices = returning ? draft.outputs.filter(row => String(row.idalmacen) === warehouse) : draft.supplies;
        const key = returning ? 'idlinea' : 'idinsumo';
        SrvInventarioUtils.options($supply, choices, key, row => returning
            ? `${row.folio} · ${row.descripcion} · ${SrvInventarioUtils.quantity(row.cantidad_pendiente, row.unidad, row.decimales_unidad)}`
            : `${row.clave} · ${row.descripcion} · Pendiente ${SrvInventarioUtils.compactQuantity(row.cantidad_pendiente, row.unidad, row.decimales_unidad)}`);
        SrvInventarioUtils.options($unit, [], 'idunidad', row => row.clave);
        let sequence = 0;
        const setPrecision = row => {
            const precision = Number(row?.decimales ?? 4);
            const step = 10 ** -precision;
            $quantity.attr({step, min: step});
        };
        $supply.on('change', async () => {
            const current = ++sequence;
            const supply = choices.find(row => String(row[key]) === $supply.val());
            $row.data('supply', supply || null);
            $quantity.val('').removeAttr('max');
            $pending.text('');
            SrvInventarioUtils.options($unit, [], 'idunidad', row => row.clave);
            $unit.prop('disabled', false);
            $row.data('units', []);
            if (!supply) return;
            if (returning) {
                const base = {idunidad: supply.idunidad, clave: supply.unidad, decimales: supply.decimales_unidad};
                $row.data('units', [base]);
                SrvInventarioUtils.options($unit, [base], 'idunidad', row => row.clave, 'Seleccionar', base.idunidad);
                $quantity.attr('max', supply.cantidad_pendiente);
                $pending.text(`Costo de salida: ${SrvInventarioUtils.money(supply.costo_unitario_base, 4)}`);
                setPrecision(base);
                return;
            }
            $unit.prop('disabled', true);
            const conversions = await SrvInventarioUtils.request(`/supplies/${supply.idinsumo}/conversions`);
            if (draft !== this.warehouseDraft || sequence !== current || !$row.closest('tbody').length) return;
            const baseUnit = draft.units.find(row => Number(row.idunidad) === Number(supply.idunidad));
            const base = baseUnit ? {...baseUnit, factor: '1'} : null;
            const alternate = Array.isArray(conversions) ? conversions.filter(row => Number(row.estado) === 2)
                .map(row => {
                    const unit = draft.units.find(unit => Number(unit.idunidad) === Number(row.idunidad));
                    return unit ? {...unit, factor: row.factor} : null;
                }).filter(Boolean) : [];
            const units = base ? [base, ...alternate] : [];
            $row.data('units', units);
            SrvInventarioUtils.options($unit, units, 'idunidad', row => `${row.clave} · ${row.nombre}`, 'Seleccionar', base?.idunidad);
            $unit.prop('disabled', false);
            setPrecision(base);
            const stock = draft.stock.find(row => Number(row.idinsumo) === Number(supply.idinsumo));
            $pending.text(`Existencia: ${SrvInventarioUtils.compactQuantity(stock?.cantidad ?? 0, supply.unidad, supply.decimales_unidad)} · Máximo: ${SrvInventarioUtils.compactQuantity(supply.cantidad_maxima, supply.unidad, supply.decimales_unidad)}`);
        });
        $unit.on('change', () => setPrecision(($row.data('units') || []).find(row => String(row.idunidad) === $unit.val())));
        $row.append($('<td>').append($('<button>', {type: 'button', class: 'btn srv-btn srv-btn-peligro', text: 'Quitar'}).on('click', () => { ++sequence; $row.remove(); })));
        $row.data({supplyInput: $supply, unitInput: $unit, quantityInput: $quantity});
        $('#ot-almacen-lineas').append($row);
    },
    async submitWarehouse() {
        const draft = this.warehouseDraft;
        if (!draft || draft.loading || draft.submitting || !this.canWarehouse(draft.type)) return;
        const returning = draft.type === 'devolucion_ot';
        const lineas = [];
        const comment = String($('#ot-almacen-comentario').val() || '').trim();
        const notify = text => Sys_Core.UI.notify(text, 'warning');
        for (const el of $('#ot-almacen-lineas > tr').toArray()) {
            const $row = $(el);
            const supply = $row.data('supply');
            const unit = $row.data('unitInput').val();
            const quantity = $row.data('quantityInput').val();
            if (!supply || !unit || !quantity || Number(quantity) <= 0) return notify('Completa insumo, unidad y cantidad de cada línea.');
            if (returning && (Number(quantity) > Number(supply.cantidad_pendiente) || lineas.some(line => line.idlinea_origen === supply.idlinea))) return notify('Revisa el pendiente y selecciona cada salida una sola vez.');
            if (!returning) {
                const selectedUnit = ($row.data('units') || []).find(row => String(row.idunidad) === String(unit));
                if (!selectedUnit) return notify('Selecciona una unidad válida.');
                const base = SrvInventarioVales.converted(quantity, selectedUnit.factor);
                if (base == null || Number(base) <= 0) return notify('Captura una cantidad válida.');
                if (lineas.some(line => String(line.idinsumo) === String(supply.idinsumo))) return notify('Selecciona cada insumo una sola vez.');
                if (Number(base) > Number(supply.cantidad_maxima)) return notify('Excede lo autorizado; solicita un adicional');
                if (Number(base) > Number(supply.cantidad_pendiente) && !comment) return notify('Captura un comentario para surtir más de lo pendiente.');
            }
            lineas.push({idinsumo: supply.idinsumo, idunidad_capturada: unit, cantidad_capturada: quantity,
                ...(returning ? {idlinea_origen: supply.idlinea} : {})});
        }
        if (!lineas.length) return notify('Agrega al menos una línea.');
        const idalmacen = $('#ot-almacen-id').val();
        const idtecnico = $('#ot-almacen-tecnico').val();
        if (!idalmacen || (!returning && !idtecnico)) return notify('Completa el almacén y el receptor.');
        const payload = {operacion_uuid: draft.uuid, tipo: draft.type, idorden: this.id, idalmacen, lineas,
            ...(returning ? {} : {idtecnico}), ...(comment ? {motivo_texto: comment} : {})};
        draft.submitting = true;
        const $button = $('#ot-almacen-guardar').prop('disabled', true);
        const $inputs = $('#form-ot-almacen .modal-body :input:enabled').prop('disabled', true);
        const result = await SrvInventarioUtils.request('/movements', {method: 'POST', payload});
        draft.submitting = false;
        $button.prop('disabled', false);
        $inputs.prop('disabled', false);
        if (!result) return;
        bootstrap.Modal.getInstance(document.getElementById('modal-ot-almacen'))?.hide();
        this.warehouseDraft = null;
        await this.loadList();
        await this.selectOrder(this.id);
    },
};

$(function () { SrvInventarioSupply.init(); });
