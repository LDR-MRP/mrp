const SrvProveedores = {
    id(value) {
        return typeof value === 'string' && /^[1-9][0-9]{0,19}$/.test(value)
            && (value.length < 20 || value <= '18446744073709551615') ? value : null;
    },
    label(row) {
        return [row.razon_social || `Proveedor #${row.id}`, row.nombre_comercial, row.rfc].filter(Boolean).join(' · ');
    },
    create($container, {url = '', required = false, initial = null, placeholder = 'Seleccionar proveedor', onChange = null} = {}) {
        $container.data('providerSearch')?.cancel();
        $container.empty();
        const $search = $('<input>', {type: 'search', class: 'form-control mb-2', maxlength: 100,
            placeholder: 'Razón social, nombre comercial o RFC', 'data-proveedor-busqueda': ''});
        const $select = $('<select>', {name: 'idproveedor_mrp', class: 'form-select', required});
        const $status = $('<p>', {class: 'srv-tenue mb-2', role: 'status', 'aria-live': 'polite'});
        $container.append($('<label>', {class: 'form-label d-block'}).append($('<span>').text('Buscar proveedor'), $search),
            $('<label>', {class: 'form-label d-block mb-1'}).append($('<span>').text(required ? 'Proveedor *' : 'Proveedor'), $select), $status);

        let endpoint = url;
        let enabled = true;
        let sequence = 0;
        let timer;
        let selected = this.id(initial?.id) ? initial : null;
        let choices = [];
        const cancel = () => { ++sequence; clearTimeout(timer); };
        const sync = () => {
            $search.prop('disabled', !enabled || !endpoint);
            $select.prop('disabled', !enabled || !endpoint);
        };
        const render = rows => {
            choices = rows.filter(row => this.id(row.id));
            const hasResults = choices.length > 0;
            if (selected) {
                const current = choices.find(row => row.id === selected.id);
                if (current) selected = current;
                else choices.unshift(selected);
            }
            $select.empty().append($('<option>', {value: ''}).text(placeholder));
            choices.forEach(row => $select.append($('<option>', {value: row.id}).text(this.label(row))));
            $select.attr('size', hasResults ? Math.min(5, choices.length + 1) : 1);
            $select.val(selected?.id ?? '');
        };
        const search = immediate => {
            cancel();
            if (!enabled || !endpoint) return;
            const query = String($search.val() ?? '').trim();
            if (query && [...query].length < 2) {
                render([]);
                $status.text('Escribe al menos dos caracteres.');
                return;
            }
            render([]);
            $status.text('Buscando…');
            const current = sequence;
            const run = async () => {
                const rows = await SrvInventarioUtils.request(`${endpoint}?${new URLSearchParams({q: query})}`, {
                    external: true, onError: xhr => xhr.status !== 401
                });
                if (current !== sequence) return;
                if (!Array.isArray(rows)) {
                    $status.text('No se pudo completar la búsqueda.');
                    return;
                }
                render(rows);
                $status.text(rows.length ? (query ? `${rows.length} resultado(s)` : 'Proveedores frecuentes')
                    : 'Solicita el alta en el módulo de Proveedores');
            };
            if (immediate) run();
            else timer = setTimeout(run, 300);
        };
        $search.on('focus', () => { if (!String($search.val() ?? '').trim()) search(true); });
        $search.on('input', () => search(false));
        $select.on('change', () => {
            const id = this.id($select.val());
            selected = choices.find(row => row.id === id) ?? null;
            onChange?.(selected);
        });

        render([]);
        sync();
        const picker = {
            value: () => this.id($select.val()),
            cancel,
            setEnabled: value => {
                enabled = value;
                if (!enabled) {
                    cancel();
                    $search.val('');
                    $status.text('');
                    render([]);
                }
                sync();
            },
            setUrl: value => {
                if (endpoint !== value) {
                    cancel();
                    endpoint = value;
                    selected = null;
                    $search.val('');
                    $status.text('');
                    render([]);
                }
                sync();
            }
        };
        $container.data('providerSearch', picker);
        return picker;
    }
};
