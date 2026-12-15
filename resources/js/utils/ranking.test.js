import { describe, expect, it } from 'vitest';
import { formatGap, teamStatusLabel } from './ranking';

describe('formatGap', () => {
    it('affiche un écart positif avec le signe plus', () => {
        expect(formatGap(2.5)).toBe('+2,50 pts');
    });

    it('affiche un écart négatif avec le signe moins', () => {
        expect(formatGap(-3.4)).toBe('-3,40 pts');
    });

    it('affiche zéro sans signe', () => {
        expect(formatGap(0)).toBe('0,00 pts');
    });
});

describe('teamStatusLabel', () => {
    it('distingue les équipes au-dessus et en dessous de l’objectif', () => {
        expect(teamStatusLabel('above_target')).toBe('Au-dessus de l’objectif');
        expect(teamStatusLabel('below_target')).toBe('Sous l’objectif');
    });
});
