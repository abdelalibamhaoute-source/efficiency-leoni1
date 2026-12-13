/**
 * Palette officielle LEONI : Prussian Blue (#002857, #012756) et Apricot (#E79E6B).
 * Recharts exige des valeurs littérales (pas de var()) : elles doivent rester alignées
 * sur les variables --leoni-* de resources/css/app.css.
 */
export const BRAND = Object.freeze({
    primary: '#002857',
    primaryHover: '#012756',
    navy: '#001a3a',
    accent: '#e79e6b',
    success: '#2e7d32',
    danger: '#c62828',
    warning: '#b45309',
    muted: '#5b6470',
    grid: '#d9e1ec',
});

export const KPI_GRADIENTS = Object.freeze({
    primary: 'linear-gradient(135deg, #001a3a 0%, #002857 100%)',
    success: 'linear-gradient(135deg, #1b5e20 0%, #2e7d32 100%)',
    warning: 'linear-gradient(135deg, #8a4b00 0%, #b45309 100%)',
    danger: 'linear-gradient(135deg, #8e1b1b 0%, #c62828 100%)',
});
