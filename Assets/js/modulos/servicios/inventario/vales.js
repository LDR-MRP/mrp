const SrvInventarioVales = {
    newTypes: ['inventario_inicial', 'compra', 'ajuste_positivo', 'ajuste_negativo', 'traspaso', 'salida_centro_consumo', 'devolucion_proveedor'],
    reasonTypes: ['ajuste_positivo', 'ajuste_negativo', 'devolucion_proveedor'],
    catalogs: {},
    filters: {},
    cursor: null,
    loaded: 0,
    sequence: 0,
    detailSequence: 0,
    catalogSequence: 0,
    stockSequence: 0,
    detail: null,
    draft: null,
    reverseDraft: null,
    saving: false,
    reversing: false,
    init() {
        $('#inv-vale-filters').on('submit', e => { e.preventDefault(); this.load(); });
        $('#inv-vale-more').on('click', () => this.load(true));
        $('#inv-vale-new').on('click', () => this.openNew());
        $('#inv-vale-reverse').on('click', () => this.openReverse());
        $('#inv-vale-type, #inv-vale-warehouse').on('change', () => this.configureHeader());
        $('#inv-vale-reason').on('change', () => this.configureMotive());
        $('#inv-vale-add-line').on('click', () => this.addLine());
        $('#inv-vale-form').on('submit', e => { e.preventDefault(); this.save(); });
        $('#inv-reverse-form').on('submit', e => { e.preventDefault(); this.reverse(); });
        $('#inv-vale-modal').on('hide.bs.modal', e => { if (this.saving) e.preventDefault(); });
        $('#inv-reverse-modal').on('hide.bs.modal', e => { if (this.reversing) e.preventDefault(); });
        $('#inv-vale-modal').on('hidden.bs.modal', () => {
            this.draft?.cancelUserSearch?.();
            this.draft?.provider?.cancel();
            this.draft = null;
            ++this.stockSequence;
        });
        $('#inv-reverse-modal').on('hidden.bs.modal', () => { this.reverseDraft = null; });
        SrvInventario.onTab('vales', () => this.loadCatalogs());
    },
    modal(id) { return bootstrap.Modal.getOrCreateInstance(document.getElementById(id)); },
    get type() { return $('#inv-vale-type').val(); },
    get warehouse() { return $('#inv-vale-warehouse').val(); },
    requiresProvider(type) { return ['compra', 'devolucion_proveedor'].includes(type); },
    find(catalog, key, value) { return (this.catalogs[catalog] || []).find(row => String(row[key]) === String(value)); },
    name(catalog, key, id) { return SrvInventario.catalogName(this.catalogs[catalog] || [], key, id); },
    types(keys) { return keys.map(key => ({key, label: SrvInventario.movementLabel(key)})); },
    active(catalog) { return (this.catalogs[catalog] || []).filter(row => SrvInventario.active(row)); },
    async loadCatalogs() {
        const sequence = ++this.catalogSequence;
        ++this.sequence;
        $('#inv-vale-new, #inv-vale-more').addClass('d-none');
        $('#inv-vale-filters :input').prop('disabled', true);
        SrvInventario.message($('#inv-vale-body'), 6, 'Cargando catálogos…');
        const keys = ['warehouses', 'supplies', 'units', 'consumption-centers', 'reasons'];
        const results = await Promise.all(keys.map(key => SrvInventario.request(`/${key}`)));
        if (sequence !== this.catalogSequence) return;
        $('#inv-vale-filters :input').prop('disabled', false);
        if (results.some(rows => !Array.isArray(rows))) { SrvInventario.message($('#inv-vale-body'), 6, 'No se pudieron cargar los catálogos. Vuelve a la pestaña para reintentar.'); return; }
        keys.forEach((key, i) => { this.catalogs[key] = results[i]; });
        const $warehouse = $('#inv-vale-filter-warehouse');
        const $supply = $('#inv-vale-filter-supply');
        const $type = $('#inv-vale-filter-type');
        SrvInventario.options($warehouse, this.catalogs.warehouses, 'idalmacen', row => SrvInventario.catalogLabel(row), 'Todos', $warehouse.val());
        SrvInventario.options($supply, this.catalogs.supplies, 'idinsumo', row => SrvInventario.catalogLabel(row), 'Todos', $supply.val());
        SrvInventario.options($type, this.types([...this.newTypes, 'salida_ot', 'devolucion_ot', 'reverso']), 'key', row => row.label, 'Todos', $type.val());
        $('#inv-vale-new').toggleClass('d-none', !SrvInventario.can('w'));
        this.load();
    },
    async load(more = false) {
        if (more && this.cursor == null) return;
        const sequence = ++this.sequence;
        const $body = $('#inv-vale-body');
        const $more = $('#inv-vale-more').prop('disabled', true);
        if (!more) {
            this.filters = Object.fromEntries($('#inv-vale-filters').serializeArray().map(({name, value}) => [name, value]));
            this.cursor = null;
            this.loaded = 0;
            $more.addClass('d-none');
            SrvInventario.message($body, 6, 'Cargando vales…');
        }
        const data = await SrvInventario.request(SrvInventario.query('/movements', {...this.filters, cursor: this.cursor, limit: 50}));
        if (sequence !== this.sequence) return;
        $more.prop('disabled', false);
        if (!data || !Array.isArray(data.items)) {
            if (!more) SrvInventario.message($body, 6, 'No se pudieron cargar los vales.');
            return;
        }
        if (!more) $body.empty();
        data.items.forEach(row => {
            const $row = SrvInventario.row([row.folio, SrvFechas.utc(row.created_at), SrvInventario.documentLabel(row),
                this.name('warehouses', 'idalmacen', row.idalmacen), this.name('warehouses', 'idalmacen', row.idalmacen_destino)]);
            $row.append($('<td>').append(SrvInventario.button('Ver detalle', () => this.show(row.iddocumento))));
            $body.append($row);
        });
        this.loaded += data.items.length;
        this.cursor = data.next_cursor ?? null;
        $more.toggleClass('d-none', this.cursor === null);
        $('#inv-vale-status').text(`${this.loaded} vale(s) cargado(s)`);
        if (!this.loaded) SrvInventario.message($body, 6, 'Sin vales para mostrar.');
    },
    async show(id) {
        const sequence = ++this.detailSequence;
        this.detail = null;
        $('#inv-vale-detail').removeClass('d-none');
        $('#inv-vale-detail-title').text('Detalle del vale');
        $('#inv-vale-detail-status').text('Cargando detalle…').attr('class', 'srv-chip srv-chip-info');
        $('#inv-vale-reverse').addClass('d-none');
        $('#inv-vale-detail-data, #inv-vale-detail-links, #inv-vale-detail-head, #inv-vale-detail-lines, #inv-vale-detail-total').empty();
        const row = await SrvInventario.request(`/movements/${encodeURIComponent(id)}`);
        if (sequence !== this.detailSequence) return;
        if (!row) { $('#inv-vale-detail-status').text('No se pudo cargar el vale.'); return; }
        this.renderDetail(row);
        document.getElementById('inv-vale-detail').scrollIntoView({block: 'nearest'});
    },
    canReverse(row) {
        return !!row && row.serie !== 'R' && row.iddocumento_reverso == null
            && this.newTypes.includes(row.tipo) && SrvInventario.can('u');
    },
    total(row) {
        // Los importes históricos son DECIMAL(14,2) firmados; sumar centavos evita redondeos intermedios.
        return (row.lineas || []).reduce((cents, line) => cents + Math.round(Number(line.importe) * 100), 0) / 100;
    },
    renderDetail(row) {
        ++this.detailSequence;
        this.detail = row;
        $('#inv-vale-detail').removeClass('d-none');
        const movement = SrvInventario.movementLabel(row.tipo);
        const type = movement.charAt(0).toLocaleLowerCase('es-MX') + movement.slice(1);
        $('#inv-vale-detail-title').text(`${row.serie === 'R' ? 'Reverso de' : 'Vale de'} ${type} · ${row.folio}`);
        const reversed = row.iddocumento_reverso != null;
        $('#inv-vale-detail-status').text(reversed ? 'Reversado' : 'Aplicado').attr('class', `srv-chip srv-chip-${reversed ? 'cancelado' : 'hecho'}`);
        $('#inv-vale-reverse').toggleClass('d-none', !this.canReverse(row));
        const $links = $('#inv-vale-detail-links').empty();
        if (row.iddocumento_revertido != null) $links.append(SrvInventario.button('Ver vale original', () => this.show(row.iddocumento_revertido)));
        if (reversed) $links.append(SrvInventario.button('Ver reverso', () => this.show(row.iddocumento_reverso)));
        const fields = [
            ['Fecha', SrvFechas.utc(row.created_at)], ['Almacén', row.almacen], ['Almacén destino', row.almacen_destino],
            ['Proveedor', row.proveedor], ['Registró', row.registrado_por ?? (row.created_by != null ? `Usuario #${row.created_by}` : '—')],
            ['Referencia', row.referencia], ['Centro de consumo', row.idcentro == null ? null : this.name('consumption-centers', 'idcentro', row.idcentro)],
            ['Técnico receptor', row.idtecnico == null ? null : row.tecnico ?? '—'], ['Motivo', row.idmotivo == null ? null : this.name('reasons', 'idmotivo', row.idmotivo)],
            ['Comentario', row.motivo_texto], ['Orden de servicio (ID)', row.idorden]
        ];
        const $detail = $('#inv-vale-detail-data').empty();
        fields.filter(([, value]) => value != null && value !== '').forEach(([label, value]) =>
            $detail.append($('<div>').append($('<dt>').text(label), $('<dd>').text(value))));
        this.renderDetailLines(row);
    },
    renderDetailLines(row) {
        const lines = row.lineas || [];
        const converted = lines.some(line => Number(line.factor_usado) !== 1);
        const labels = ['Insumo', ...(converted ? ['Captura', 'Factor'] : []), converted ? 'Cantidad base' : 'Cantidad',
            'Costo unitario base', 'Importe', 'Existencia después', 'Valor después', 'Costo promedio después'];
        const $head = $('#inv-vale-detail-head').empty();
        labels.forEach((label, index) => {
            const $th = $('<th>', {scope: 'col', class: index ? 'text-end' : ''}).text(label);
            if (index >= labels.length - 3) $th.attr('title', 'Saldo del almacén después de este movimiento');
            $head.append($th);
        });
        const $lines = $('#inv-vale-detail-lines').empty();
        // En traspasos se conservan ambos saldos bajo un encabezado por almacén.
        const groups = new Map();
        lines.forEach(line => {
            if (!groups.has(line.idalmacen)) groups.set(line.idalmacen, []);
            groups.get(line.idalmacen).push(line);
        });
        groups.forEach(items => {
            if (groups.size > 1) $lines.append($('<tr>').append($('<th>', {colspan: labels.length, scope: 'rowgroup', class: 'srv-tenue'}).text(items[0].almacen)));
            items.forEach(line => {
                const quantity = value => SrvInventario.compactQuantity(value, line.unidad, line.decimales_unidad);
                const values = [
                    `${line.clave} · ${line.descripcion}`,
                    ...(converted ? [SrvInventario.compactQuantity(line.cantidad_capturada, line.unidad_capturada, line.decimales_unidad_capturada),
                        SrvInventario.formatNumber(line.factor_usado, 6, false, 0)] : []),
                    quantity(line.cantidad_base), SrvInventario.money(line.costo_unitario_base), SrvInventario.money(line.importe),
                    quantity(line.existencia_resultante), SrvInventario.money(line.valor_resultante), SrvInventario.money(line.promedio_resultante)
                ];
                $lines.append($('<tr>').append(values.map((value, index) => $('<td>', {class: index ? 'text-end' : ''}).text(value))));
            });
        });
        $('#inv-vale-detail-total').empty().append($('<tr>').append(
            $('<th>', {scope: 'row', colspan: labels.length - 4}).text('Total del vale'),
            $('<td>', {class: 'text-end fw-semibold'}).text(SrvInventario.money(this.total(row))),
            $('<td>', {colspan: 3})
        ));
    },
    openNew() {
        if (!SrvInventario.can('w') || !this.catalogs.warehouses || this.saving) return;
        const draft = {uuid: SrvInventario.uuid(), lines: [], conversions: new Map(), stock: null, stockLoading: false, nextLine: 0};
        this.draft = draft;
        $('#inv-vale-form')[0].reset();
        $('#inv-vale-lines').empty();
        SrvInventario.options($('#inv-vale-type'), this.types(this.newTypes), 'key', row => row.label, 'Seleccionar tipo');
        const warehouses = this.active('warehouses');
        SrvInventario.options($('#inv-vale-warehouse'), warehouses, 'idalmacen', row => SrvInventario.catalogLabel(row), 'Seleccionar almacén');
        SrvInventario.options($('#inv-vale-receiver'), [], 'id', user => user.nombre);
        $('#inv-vale-receiver-search').off('input').val('');
        $('#inv-vale-receiver-status').text('');
        draft.cancelUserSearch = SrvInventario.bindUserSearch($('#inv-vale-receiver-search'), $('#inv-vale-receiver'), $('#inv-vale-receiver-status'));
        draft.provider = SrvProveedores.create($('#inv-vale-provider-group'), {required: true});
        this.configureHeader();
        this.addLine();
        this.modal('inv-vale-modal').show();
    },
    group(id, visible) {
        const $group = $(`#inv-vale-${id}-group`).toggleClass('d-none', !visible);
        $group.find(':input').prop('disabled', !visible);
        $group.find('[name]').prop('required', visible && id !== 'motive');
    },
    configureHeader() {
        if (!this.draft) return;
        const type = this.type;
        const warehouse = this.find('warehouses', 'idalmacen', this.warehouse);
        const samePlant = row => warehouse && String(row.plantaid) === String(warehouse.plantaid);
        this.group('dest', type === 'traspaso');
        this.group('center', type === 'salida_centro_consumo');
        this.group('receiver', type === 'salida_centro_consumo');
        const requiresProvider = this.requiresProvider(type);
        $('#inv-vale-provider-group').toggleClass('d-none', !requiresProvider);
        this.draft.provider.setUrl(requiresProvider && warehouse ? `/api/v1/service-inventory/warehouses/${warehouse.idalmacen}/providers` : '');
        this.group('reason', this.reasonTypes.includes(type));
        this.group('motive', this.reasonTypes.includes(type));
        if (type !== 'salida_centro_consumo') this.draft.cancelUserSearch?.();
        const $dest = $('#inv-vale-dest');
        const $center = $('#inv-vale-center');
        const $reason = $('#inv-vale-reason');
        SrvInventario.options($dest, this.active('warehouses').filter(row => samePlant(row) && String(row.idalmacen) !== this.warehouse), 'idalmacen', row => SrvInventario.catalogLabel(row), 'Seleccionar', $dest.val());
        SrvInventario.options($center, this.active('consumption-centers').filter(samePlant), 'idcentro', row => SrvInventario.catalogLabel(row), 'Seleccionar', $center.val());
        SrvInventario.options($reason, this.active('reasons').filter(row => row.aplica_a === type), 'idmotivo', row => SrvInventario.catalogLabel(row), 'Seleccionar', $reason.val());
        this.configureMotive();
        this.loadDraftStock();
    },
    configureMotive() {
        const reason = this.find('reasons', 'idmotivo', $('#inv-vale-reason').val());
        const required = this.reasonTypes.includes(this.type) && Number(reason?.requiere_texto) === 1;
        $('#inv-vale-motive').prop('required', required);
        $('label[for="inv-vale-motive"]').text(`Comentario${required ? ' *' : ''}`);
    },
    async loadDraftStock() {
        const draft = this.draft;
        const sequence = ++this.stockSequence;
        draft.stock = null;
        draft.stockLoading = this.type === 'ajuste_positivo' && !!this.warehouse;
        this.updateCosts();
        if (!draft.stockLoading) return;
        const rows = await SrvInventario.request(SrvInventario.query('/stock', {idalmacen: this.warehouse}));
        if (draft !== this.draft || sequence !== this.stockSequence) return;
        draft.stockLoading = false;
        if (Array.isArray(rows)) draft.stock = rows;
        this.updateCosts();
    },
    costMode(line) {
        if (['compra', 'inventario_inicial'].includes(this.type)) return 'required';
        if (this.type !== 'ajuste_positivo') return 'none';
        if (!this.draft.stock || !line.supply.val()) return 'optional';
        const row = this.draft.stock.find(item => String(item.idinsumo) === line.supply.val());
        return !row || Number(row.cantidad) === 0 ? 'required' : 'none';
    },
    updateCosts() {
        if (!this.draft) return;
        const type = this.type;
        const hint = ['compra', 'inventario_inicial'].includes(type) ? 'Captura el costo por unidad de captura.'
            : type === 'ajuste_positivo' ? 'El costo se captura cuando el insumo no tiene existencia. Con existencia se utiliza el promedio actual.'
                : type ? 'El costo se calcula con las existencias y el promedio del almacén.' : '';
        $('#inv-vale-cost-hint').text(this.draft.stockLoading ? 'Consultando existencias para el ajuste…' : hint);
        this.draft.lines.forEach(line => {
            const mode = this.costMode(line);
            line.cost.prop('disabled', mode === 'none').prop('required', mode === 'required').toggleClass('d-none', mode === 'none');
            line.costLabel.text(mode === 'none' ? 'Calculado' : mode === 'required' ? 'Obligatorio' : 'Si no hay existencia');
        });
    },
    addLine() {
        const draft = this.draft;
        if (!draft || this.saving) return;
        const id = ++draft.nextLine;
        const supply = $('<select>', {class: 'form-select', required: true, 'aria-label': `Insumo ${id}`});
        const unit = $('<select>', {class: 'form-select', required: true, 'aria-label': `Unidad de captura ${id}`});
        const quantity = $('<input>', {class: 'form-control', type: 'text', inputmode: 'decimal', maxlength: 15, required: true, pattern: '[0-9]{1,10}(\\.[0-9]{1,4})?', 'aria-label': `Cantidad ${id}`});
        const cost = $('<input>', {class: 'form-control', type: 'text', inputmode: 'decimal', maxlength: 15, pattern: '[0-9]{1,10}(\\.[0-9]{1,4})?', 'aria-label': `Costo unitario ${id}`});
        const base = $('<span>').text('—');
        const costLabel = $('<span>', {class: 'srv-tenue'});
        SrvInventario.options(supply, this.active('supplies'), 'idinsumo', row => SrvInventario.catalogLabel(row));
        SrvInventario.options(unit, [], 'idunidad', row => row.label);
        const $row = $('<tr>').append($('<td>').append(supply), $('<td>').append(unit), $('<td>').append(quantity), $('<td>').append(base), $('<td>').append(cost, costLabel));
        const line = {supply, unit, quantity, cost, costLabel, base, row: $row, units: [], sequence: 0, loading: false};
        $row.append($('<td>').append(SrvInventario.button('Quitar', () => {
            ++line.sequence;
            draft.lines = draft.lines.filter(item => item !== line);
            $row.remove();
        })));
        draft.lines.push(line);
        $('#inv-vale-lines').append($row);
        supply.on('change', () => { this.loadUnits(line); this.updateCosts(); });
        unit.on('change', () => this.preview(line));
        quantity.on('input', () => this.preview(line));
        this.updateCosts();
    },
    async loadUnits(line) {
        const draft = this.draft;
        const sequence = ++line.sequence;
        const supply = this.find('supplies', 'idinsumo', line.supply.val());
        line.units = [];
        line.loading = !!supply;
        SrvInventario.options(line.unit, [], 'idunidad', row => row.label, supply ? 'Cargando…' : 'Seleccionar');
        line.unit.prop('disabled', !!supply);
        this.preview(line);
        if (!supply) return;
        const base = this.find('units', 'idunidad', supply.idunidad);
        if (base && SrvInventario.active(base)) line.units.push({...base, factor: '1', label: `${base.clave} · ${base.nombre} (base)`});
        const key = String(supply.idinsumo);
        let conversions = draft.conversions.get(key);
        if (!conversions) {
            conversions = SrvInventario.request(`/supplies/${key}/conversions`);
            draft.conversions.set(key, conversions);
        }
        const rows = await conversions;
        if (!Array.isArray(rows)) draft.conversions.delete(key);
        if (draft !== this.draft || sequence !== line.sequence) return;
        (Array.isArray(rows) ? rows : []).filter(row => SrvInventario.active(row)).forEach(row => {
            const unit = this.find('units', 'idunidad', row.idunidad);
            if (unit && SrvInventario.active(unit)) line.units.push({...unit, factor: row.factor, label: `${unit.clave} · ${unit.nombre}`});
        });
        line.loading = false;
        SrvInventario.options(line.unit, line.units, 'idunidad', row => row.label, 'Seleccionar', base?.idunidad);
        line.unit.prop('disabled', false);
        this.preview(line);
    },
    converted(quantity, factor) {
        const decimal = value => {
            const match = /^(\d+)(?:\.(\d+))?$/.exec(String(value));
            return match ? {integer: BigInt(match[1] + (match[2] || '')), scale: (match[2] || '').length} : null;
        };
        const captured = decimal(quantity);
        const conversion = decimal(factor);
        if (!captured || !conversion) return null;
        const product = captured.integer * conversion.integer;
        const scale = captured.scale + conversion.scale;
        const divisor = 10n ** BigInt(Math.max(scale - 4, 0));
        const rounded = scale > 4 ? (product + divisor / 2n) / divisor : product * 10n ** BigInt(4 - scale);
        const digits = rounded.toString().padStart(5, '0');
        return `${digits.slice(0, -4)}.${digits.slice(-4)}`;
    },
    preview(line) {
        const unit = line.units.find(row => String(row.idunidad) === line.unit.val());
        const supply = this.find('supplies', 'idinsumo', line.supply.val());
        const base = supply ? this.find('units', 'idunidad', supply.idunidad) : null;
        const converted = unit ? this.converted(line.quantity.val(), unit.factor) : null;
        line.base.text(converted !== null && base ? SrvInventario.quantity(converted, base.clave, base.decimales) : '—');
        const decimals = Number(unit?.decimales ?? 4);
        line.quantity.attr('pattern', decimals ? `[0-9]{1,10}(\\.[0-9]{1,${decimals}})?` : '[0-9]{1,10}');
    },
    payload(draft) {
        const header = Object.fromEntries($('#inv-vale-form').serializeArray().filter(({value}) => value !== '').map(({name, value}) => [name, value]));
        if (this.requiresProvider(header.tipo)) header.idproveedor_mrp = draft.provider.value();
        else delete header.idproveedor_mrp;
        return {...header, operacion_uuid: draft.uuid, lineas: draft.lines.map(line => ({
            idinsumo: line.supply.val(), idunidad_capturada: line.unit.val(), cantidad_capturada: line.quantity.val(),
            costo_capturado: line.cost.prop('disabled') || line.cost.val() === '' ? null : line.cost.val()
        }))};
    },
    async confirmVariation(error) {
        const $body = $('<div>');
        const supply = this.find('supplies', 'idinsumo', error.idinsumo);
        $body.append($('<p>').text(supply ? SrvInventario.catalogLabel(supply) : `Insumo ID ${error.idinsumo}`));
        [['Promedio anterior', SrvInventario.money(error.promedio_anterior, 4)], ['Promedio nuevo', SrvInventario.money(error.promedio_nuevo, 4)], ['Umbral de variación', `${error.umbral_variacion_pct} %`]].forEach(([label, value]) => $body.append($('<p>', {class: 'mb-1'}).text(`${label}: ${value}`)));
        return Swal.fire({title: 'Confirmar variación de costo', html: $body[0], icon: 'warning', showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Volver'});
    },
    async save() {
        const draft = this.draft;
        if (!draft || this.saving || !SrvInventario.can('w')) return;
        if (this.requiresProvider(this.type) && !draft.provider.value()) {
            Sys_Core.UI.notify('Selecciona el proveedor del vale.', 'warning');
            return;
        }
        if (!draft.lines.length || draft.lines.some(line => line.loading) || draft.stockLoading) {
            Sys_Core.UI.alert('Datos pendientes', 'Agrega al menos un insumo y espera a que terminen las consultas.', 'warning');
            return;
        }
        const payload = this.payload(draft);
        const $enabled = $('#inv-vale-form :input:enabled').prop('disabled', true);
        this.saving = true;
        let result = null;
        try {
            let variation = null;
            result = await SrvInventario.request('/movements', {method: 'POST', payload, onError: xhr => {
                const errors = xhr.responseJSON?.errors;
                if (xhr.status === 422 && errors?.requiere_confirmacion === true) { variation = errors; return true; }
                return false;
            }});
            if (variation) {
                const confirmation = await this.confirmVariation(variation);
                if (confirmation.isConfirmed) result = await SrvInventario.request('/movements', {method: 'POST', payload: {...payload, confirmar_variacion: true}});
            }
        } finally {
            this.saving = false;
            $enabled.prop('disabled', false);
        }
        if (!result) {
            if (this.type === 'ajuste_positivo') this.loadDraftStock();
            return;
        }
        this.modal('inv-vale-modal').hide();
        Sys_Core.UI.notify('Vale registrado.', 'success');
        this.load();
        this.renderDetail(result);
    },
    openReverse() {
        const row = this.detail;
        if (!this.canReverse(row)) return;
        this.reverseDraft = {id: row.iddocumento, uuid: SrvInventario.uuid()};
        $('#inv-reverse-folio').text(row.folio);
        $('#inv-reverse-importe').text(`Importe del vale: ${SrvInventario.money(this.total(row))}`);
        $('#inv-reverse-reason').val('');
        this.modal('inv-reverse-modal').show();
    },
    async reverse() {
        const draft = this.reverseDraft;
        if (!draft || this.reversing || !SrvInventario.can('u')) return;
        const motive = String($('#inv-reverse-reason').val()).trim();
        if (!motive) { Sys_Core.UI.alert('Motivo obligatorio', 'Captura el motivo del reverso.', 'warning'); return; }
        this.reversing = true;
        const $enabled = $('#inv-reverse-form :input:enabled').prop('disabled', true);
        const result = await SrvInventario.request(`/movements/${draft.id}/reverse`, {method: 'POST', payload: {operacion_uuid: draft.uuid, motivo_texto: motive}});
        this.reversing = false;
        $enabled.prop('disabled', false);
        if (!result) return;
        this.modal('inv-reverse-modal').hide();
        Sys_Core.UI.notify('Reverso registrado.', 'success');
        this.load();
        this.renderDetail(result);
    }
};

$(function () { SrvInventarioVales.init(); });
