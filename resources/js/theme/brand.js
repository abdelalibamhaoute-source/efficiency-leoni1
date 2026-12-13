/**
 * Palette partagée. Recharts exige des valeurs littérales (pas de var()),
 * elles doivent donc rester synchronisées avec les variables --leoni-* de resources/css/app.css.
 */
export const BRAND = Object.freeze({
    primary: '#003d89',
    primaryHover: '#002f6b',
    accent: '#1f6fd1',
    success: '#2e7d32',
    danger: '#c62828',
    warning: '#b45309',
    muted: '#5b6470',
    grid: '#d9e1ec',
});

export const KPI_GRADIENTS = Object.freeze({
    primary: 'linear-gradient(135deg, #00305f 0%, #003d89 100%)',
    success: 'linear-gradient(135deg, #1b5e20 0%, #2e7d32 100%)',
    warning: 'linear-gradient(135deg, #8a4b00 0%, #b45309 100%)',
    danger: 'linear-gradient(135deg, #8e1b1b 0%, #c62828 100%)',
});
