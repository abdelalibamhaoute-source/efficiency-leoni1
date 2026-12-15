const numberFormat = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Écart à l’objectif, par exemple « +2,50 pts » ou « -3,40 pts ». */
export function formatGap(value) {
    const rounded = Math.round(Number(value) * 100) / 100;
    const sign = rounded > 0 ? '+' : rounded < 0 ? '-' : '';

    return `${sign}${numberFormat.format(Math.abs(rounded))} pts`;
}

export function teamStatusLabel(status) {
    return status === 'above_target' ? 'Au-dessus de l’objectif' : 'Sous l’objectif';
}
