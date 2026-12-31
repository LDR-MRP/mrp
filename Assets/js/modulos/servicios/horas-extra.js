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
    },
    // El mismo formulario de motivo se usa en Agenda y en Ejecución.
    openReason({title, text, times}) {
        $('#form-motivo')[0].reset();
        $('#titulo-motivo').text(title);
        $('#motivo-datos').text(text);
        $('#motivo-horario').prop('disabled', !times).toggleClass('d-none', !times);
        const work = times?.tipo === 'trabajo';
        const $extra = $('#motivo-extra').empty().toggleClass('d-none', !work);
        if (times) {
            $('#motivo-inicio').val(times.inicio.replace(' ', 'T'));
            $('#motivo-fin').val(times.fin.replace(' ', 'T'));
        }
        return work ? this.fields($extra, times.es_extra) : null;
    },
    reasonPayload(times, fields) {
        const payload = {motivo: $('#motivo-texto').val().trim()};
        if (!times) return payload;
        const dateTime = value => value.replace('T', ' ') + (value.length === 16 ? ':00' : '');
        payload.inicio = dateTime($('#motivo-inicio').val());
        payload.fin = dateTime($('#motivo-fin').val());
        if (payload.fin <= payload.inicio) {
            Sys_Core.UI.notify('El fin debe ser posterior al inicio.', 'warning');
            return null;
        }
        if (fields) {
            const extra = this.payload(fields);
            if (extra.extra_desde || extra.es_extra !== !!times.es_extra) Object.assign(payload, extra);
        }
        return payload;
    }
};
