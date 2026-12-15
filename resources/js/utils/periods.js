/**
 * Périodes proposées sur le tableau de bord. Les dates sont calculées en heure locale
 * et envoyées au format AAAA-MM-JJ, comme les filtres de l'API.
 */
const pad = (n) => String(n).padStart(2, '0');

const toIsoDate = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

export const PERIOD_OPTIONS = [
    { value: 'today', label: 'Aujourd’hui' },
    { value: '7', label: '7 derniers jours' },
    { value: '30', label: '30 derniers jours' },
    { value: 'all', label: 'Tout' },
];

export function periodToRange(period, today = new Date()) {
    if (period === 'all') {
        return { date_from: '', date_to: '' };
    }

    const end = toIsoDate(today);

    if (period === 'today') {
        return { date_from: end, date_to: end };
    }

    const days = Number(period) || 1;
    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - (days - 1));

    return { date_from: toIsoDate(start), date_to: end };
}
