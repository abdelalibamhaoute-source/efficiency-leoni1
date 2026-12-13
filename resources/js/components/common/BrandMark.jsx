import React from 'react';

const LOGO_FILES = {
    dark: '/images/leoni-logo.png',
    light: '/images/leoni-logo-white.png',
};

/**
 * Logo LEONI officiel. "dark" : bleu, pour fond clair. "light" : blanc, pour fond foncé.
 */
export default function BrandMark({ variant = 'dark', className = '' }) {
    return <img src={LOGO_FILES[variant] || LOGO_FILES.dark} alt="LEONI" className={className} />;
}
