import React from 'react';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { AuthProvider } from '../../contexts/AuthContext';
import LoginPage from './LoginPage';

describe('LoginPage', () => {
    it('associe chaque champ à son libellé pour les lecteurs d’écran', () => {
        render(
            <MemoryRouter>
                <AuthProvider>
                    <LoginPage />
                </AuthProvider>
            </MemoryRouter>
        );

        expect(screen.getByLabelText('Adresse e-mail')).toHaveAttribute('autocomplete', 'username');
        expect(screen.getByLabelText('Mot de passe')).toHaveAttribute('type', 'password');
        expect(screen.getByRole('heading', { name: 'Efficiency Management' })).toBeInTheDocument();
    });
});
