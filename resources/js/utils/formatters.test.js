import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    APP_LOCALE,
    APP_TIME_ZONE,
    formatAxisDate,
    formatDateOnly,
    formatDateTime,
    formatNumber,
    formatPercent,
    toLocalDateTimeInput,
    formatLabelOrDate,
    formatTooltipValue,
} from './formatters';

afterEach(() => {
    vi.restoreAllMocks();
});

describe('formatNumber', () => {
    it('utilise la virgule décimale française', () => {
        expect(formatNumber(72.5, 2)).toMatch(/72,50/);
    });

    it('accepte les valeurs texte renvoyées par l’API', () => {
        expect(formatNumber('2.70', 2)).toMatch(/2,70/);
    });

    it('retourne zéro pour une valeur invalide', () => {
        expect(formatNumber('abc', 2)).toMatch(/0,00/);
    });
});

describe('formatPercent', () => {
    it('ajoute le symbole pourcentage', () => {
        expect(formatPercent(12.3)).toMatch(/12,30\s?%/);
    });
});

describe('formatDateTime', () => {
    it('affiche la date au format français', () => {
        expect(formatDateTime('2026-12-12T08:30:00Z')).toMatch(/12\/12\/2026/);
    });

    it('demande explicitement le fuseau de Casablanca, indépendamment du navigateur', () => {
        const spy = vi.spyOn(Intl, 'DateTimeFormat');

        formatDateTime('2026-12-12T08:30:00Z');

        expect(spy).toHaveBeenCalledWith(APP_LOCALE, expect.objectContaining({ timeZone: APP_TIME_ZONE }));
        expect(APP_TIME_ZONE).toBe('Africa/Casablanca');
    });

    it('gère les valeurs absentes ou invalides', () => {
        expect(formatDateTime(null)).toBe('-');
        expect(formatDateTime('pas une date')).toBe('-');
    });
});

describe('formatDateTime : heure saisie', () => {
    it('affiche exactement l’heure saisie, sans conversion de fuseau', () => {
        expect(formatDateTime('2026-12-13T13:31:00')).toBe('13/12/2026 13:31');
        expect(formatDateTime('2026-12-13 08:30:00')).toBe('13/12/2026 08:30');
    });
});

describe('formatAxisDate', () => {
    it('affiche les dates des axes en jour/mois', () => {
        expect(formatAxisDate('2026-12-13')).toBe('13/12');
    });
});

describe('formatDateOnly', () => {
    it('affiche une date saisie en JJ/MM/AAAA', () => {
        expect(formatDateOnly('2026-12-13')).toBe('13/12/2026');
        expect(formatDateOnly('')).toBe('-');
    });
});

describe('toLocalDateTimeInput', () => {
    it('produit la valeur d’un champ datetime-local en heure locale', () => {
        expect(toLocalDateTimeInput(new Date(2026, 11, 13, 13, 31))).toBe('2026-12-13T13:31');
    });
});

describe('formatLabelOrDate', () => {
    it('transforme une date ISO et laisse les autres libellés', () => {
        expect(formatLabelOrDate('2026-12-13')).toBe('13/12/2026');
        expect(formatLabelOrDate('caroussel 1')).toBe('caroussel 1');
    });
});

describe('formatTooltipValue', () => {
    it('affiche les décimales à la française et les entiers sans décimales', () => {
        expect(formatTooltipValue(82.6, 'Efficience')).toEqual(['82,60', 'Efficience']);
        expect(formatTooltipValue(140, 'Quantité totale')).toEqual(['140', 'Quantité totale']);
    });
});
