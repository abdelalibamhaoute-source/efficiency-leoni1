import { describe, expect, it } from 'vitest';
import { computeEfficiency, computeTotalGammeTime } from './efficiency';

describe('computeTotalGammeTime', () => {
    it('additionne quantité × temps gamme pour chaque référence', () => {
        const total = computeTotalGammeTime([
            { quantity: '100', gamme_time: 2.5 },
            { quantity: 50, gamme_time: '1.00' },
        ]);

        expect(total).toBe(300);
    });

    it('ignore les quantités vides sans produire de NaN', () => {
        expect(computeTotalGammeTime([{ quantity: '', gamme_time: 2 }])).toBe(0);
    });
});

describe('computeEfficiency', () => {
    it('applique la formule métier', () => {
        expect(
            computeEfficiency({ totalGammeTime: 300, operatorCount: 10, workTime: 30, objective: 90 })
        ).toEqual({ value: 100, status: 'above_target' });
    });

    it('signale un résultat inférieur à l’objectif', () => {
        expect(
            computeEfficiency({ totalGammeTime: 150, operatorCount: 10, workTime: 60, objective: 90 })
        ).toEqual({ value: 25, status: 'below_target' });
    });

    it('considère l’égalité à l’objectif comme atteinte, comme le backend', () => {
        expect(
            computeEfficiency({ totalGammeTime: 9, operatorCount: 1, workTime: 10, objective: 90 })
        ).toEqual({ value: 90, status: 'above_target' });
    });

    it('ne calcule rien quand le dénominateur est nul', () => {
        expect(
            computeEfficiency({ totalGammeTime: 100, operatorCount: 0, workTime: 10, objective: 90 })
        ).toEqual({ value: null, status: null });
    });
});
