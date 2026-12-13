/**
 * Miroir côté client de EfficiencyCalculationService (backend) : sert uniquement à
 * l'aperçu avant envoi. Le backend reste la source de vérité enregistrée en base.
 *
 * Efficience (%) = Σ(quantité × temps gamme) / (nombre d'opérateurs × temps de travail) × 100
 */

export function computeTotalGammeTime(references) {
    return references.reduce((sum, item) => {
        const quantity = Number(item.quantity) || 0;
        const gammeTime = Number(item.gamme_time) || 0;

        return sum + quantity * gammeTime;
    }, 0);
}

export function computeEfficiency({ totalGammeTime, operatorCount, workTime, objective }) {
    const denominator = Number(operatorCount) * Number(workTime);

    if (!Number.isFinite(denominator) || denominator <= 0) {
        return { value: null, status: null };
    }

    // Même arrondi que le backend : 2 décimales avant comparaison à l'objectif.
    const raw = (Number(totalGammeTime) / denominator) * 100;
    const value = Math.round(raw * 100) / 100;
    const target = Number(objective);
    const status = Number.isFinite(target) ? (value >= target ? 'above_target' : 'below_target') : null;

    return { value, status };
}
