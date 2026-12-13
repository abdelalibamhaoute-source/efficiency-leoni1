import React from 'react';
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import BrandMark from './BrandMark';

describe('BrandMark', () => {
    it('affiche le logo bleu sur fond clair', () => {
        render(<BrandMark variant="dark" />);

        expect(screen.getByRole('img', { name: 'LEONI' })).toHaveAttribute('src', '/images/leoni-logo.png');
    });

    it('affiche le logo blanc sur fond foncé', () => {
        render(<BrandMark variant="light" />);

        expect(screen.getByRole('img', { name: 'LEONI' })).toHaveAttribute('src', '/images/leoni-logo-white.png');
    });
});
