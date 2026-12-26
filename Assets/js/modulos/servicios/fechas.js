// created_at y otros sellos de MySQL se guardan en UTC; las horas de taller ya son locales.
const SrvFechas = {
    formatter: new Intl.DateTimeFormat('es-MX', {
        timeZone: 'America/Mexico_City', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    }),
    utc(value) {
        if (!value) return '—';
        const timestamp = String(value).trim().replace(' ', 'T');
        const date = new Date(/(?:Z|[+-]\d{2}:?\d{2})$/i.test(timestamp) ? timestamp : timestamp + 'Z');
        if (Number.isNaN(date.getTime())) return '—';
        const parts = Object.fromEntries(this.formatter.formatToParts(date).map(part => [part.type, part.value]));
        return `${parts.day}/${parts.month}/${parts.year} ${parts.hour}:${parts.minute}`;
    },
    local(value) {
        const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(value ?? ''));
        return match ? `${match[3]}/${match[2]}/${match[1]} ${match[4]}:${match[5]}` : '—';
    },
    date(value) {
        const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value ?? ''));
        return match ? `${match[3]}/${match[2]}/${match[1]}` : '—';
    }
};
