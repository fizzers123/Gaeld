const bootstrapEl = document.getElementById('rl-bootstrap');
const timezone = (bootstrapEl ? JSON.parse(bootstrapEl.textContent) : {}).timezone ?? 'Europe/Zurich';

const timeFormat = new Intl.DateTimeFormat('de-CH', {
    timeZone: timezone,
    hour: '2-digit',
    minute: '2-digit',
});

const dateFormat = new Intl.DateTimeFormat('de-CH', {
    timeZone: timezone,
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});

export function formatTime(iso) {
    return timeFormat.format(new Date(iso));
}

export function formatDate(iso) {
    return dateFormat.format(new Date(iso));
}

export function formatMoney(amount, currency = 'CHF') {
    return new Intl.NumberFormat('de-CH', { style: 'currency', currency }).format(Number(amount));
}
