// Agenda y captura manual comparten las dos formas de definir horas extra.
const SrvHorasExtra = {
    fields($container, marked = false) {
        const $mark = $('<input>', {type: 'checkbox', class: 'form-check-input me-2'}).prop('checked', marked);
        const $cut = $('<input>', {type: 'time', step: '1', class: 'form-control'}).prop('disabled', marked);
        $mark.on('change', () => {
            if ($mark.prop('checked')) $cut.val('');
            $cut.prop('disabled', $mark.prop('checked'));
        });
        $cut.on('input', () => $mark.prop('disabled', !!$cut.val()));
        $container.empty().append(
            $('<label>', {class: 'form-check mb-2'}).append($mark, document.createTextNode('Todo el tramo es hora extra')),
            $('<label>', {class: 'form-label d-block', text: 'Extra desde'}).append($cut)
        );
        return { $mark, $cut };
    },
    payload(fields) {
        if (!fields) return {};
        const cut = fields.$cut.val();
        return cut ? {extra_desde: cut} : {es_extra: fields.$mark.prop('checked')};
    }
};
