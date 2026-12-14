/**
 * Formatage pour l'affichage.
 *
 * Une date de calcul est saisie en heure locale de l'usine et renvoyée par le serveur sans fuseau
 * (ex. 2026-12-13T13:31:00) : elle est affichée telle quelle, sans aucune conversion, car les
 * données de fuseau du navigateur et du serveur peuvent différer. Les dates avec fuseau restent
 * converties à l'heure de Casablanca.
 */
export const APP_LOCALE = 'fr-MA';
export const APP_TIME_ZONE = 'Africa/Casablanca';

const NAIVE_DATE_TIME = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::\d{2}(?:\.\d+)?)?$/;

export function formatDateTime(value) {
    if (!value) {
        return '-';
    }

    const naive = NAIVE_DATE_TIME.exec(String(value));

    if (naive) {
        const [, year, month, day, hours, minutes] = naive;

        return `${day}/${month}/${year} ${hours}:${minutes}`;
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

/** Date d'axe de graphique : 2026-12-13 → 13/12. */
export function formatAxisDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value ?? ''));

    return match ? `${match[3]}/${match[2]}` : String(value ?? '');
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

/** Date saisie (AAAA-MM-JJ) affichée en JJ/MM/AAAA. */
export function formatDateOnly(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value ?? ''));

    return match ? `${match[3]}/${match[2]}/${match[1]}` : '-';
}

/** Valeur d'un champ datetime-local : heure locale du navigateur, sans fuseau (AAAA-MM-JJTHH:mm). */
export function toLocalDateTimeInput(date = new Date()) {
    const pad = (n) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Libellé d'infobulle : une date ISO devient JJ/MM/AAAA, les autres libellés restent tels quels. */
export function formatLabelOrDate(value) {
    return /^\d{4}-\d{2}-\d{2}$/.test(String(value ?? '')) ? formatDateOnly(value) : String(value ?? '');
}

/** Valeur d'infobulle : entier sans décimales, sinon deux décimales à la française. */
export function formatTooltipValue(value, name) {
    const numeric = Number(value);
    const text = Number.isInteger(numeric) ? formatNumber(numeric, 0) : formatNumber(numeric, 2);

    return [text, name];
}
