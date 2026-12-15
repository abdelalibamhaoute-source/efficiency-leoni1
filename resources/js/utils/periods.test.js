import { describe, expect, it } from 'vitest';
import { PERIOD_OPTIONS, periodToRange } from './periods';

describe('periodToRange', () => {
    const today = new Date(2026, 11, 13, 10, 30);

    it('aujourd’hui : le même jour au début et à la fin', () => {
        expect(periodToRange('today', today)).toEqual({ date_from: '2026-12-13', date_to: '2026-12-13' });
    });

    it('7 derniers jours : inclut aujourd’hui', () => {
        expect(periodToRange('7', today)).toEqual({ date_from: '2026-12-07', date_to: '2026-12-13' });
    });

    it('30 derniers jours : commence 29 jours avant aujourd’hui', () => {
        expect(periodToRange('30', today)).toEqual({ date_from: '2026-11-14', date_to: '2026-12-13' });
    });

    it('tout : aucune borne', () => {
        expect(periodToRange('all', today)).toEqual({ date_from: '', date_to: '' });
    });

    it('propose les périodes dans l’ordre attendu', () => {
        expect(PERIOD_OPTIONS.map((option) => option.value)).toEqual(['today', '7', '30', 'all']);
    });
});
