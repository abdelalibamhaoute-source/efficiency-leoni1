/**
 * Formatage pour l'affichage. Les dates sont toujours affichées à l'heure de Casablanca,
 * indépendamment du fuseau du navigateur (usine au Maroc, données saisies en heure locale).
 */
export const APP_LOCALE = 'fr-MA';
export const APP_TIME_ZONE = 'Africa/Casablanca';

export function formatDateTime(value) {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '-';
    }

    return new Intl.DateTimeFormat(APP_LOCALE, {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: APP_TIME_ZONE,
    }).format(date);
}

export function formatNumber(value, decimals = 2) {
    const numericValue = Number(value ?? 0);
    const safeValue = Number.isFinite(numericValue) ? numericValue : 0;

    return new Intl.NumberFormat(APP_LOCALE, {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(safeValue);
}

export function formatPercent(value, decimals = 2) {
    return `${formatNumber(value, decimals)} %`;
}
