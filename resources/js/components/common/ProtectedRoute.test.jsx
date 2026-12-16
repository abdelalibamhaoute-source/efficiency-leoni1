import React from 'react';
import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ProtectedRoute from './ProtectedRoute';

const authState = { isAuthenticated: true, loading: false, user: null };

vi.mock('../../contexts/AuthContext', () => ({
    useAuth: () => authState,
}));

describe('ProtectedRoute', () => {
    beforeEach(() => {
        authState.user = { must_change_password: true, password_expires_at: '2026-12-15T13:00:00' };
    });

    it('envoie vers le profil tant que le mot de passe temporaire n’est pas changé', () => {
        render(
            <MemoryRouter initialEntries={['/history']}>
                <Routes>
                    <Route path="/history" element={<ProtectedRoute><p>Historique</p></ProtectedRoute>} />
                    <Route path="/profile" element={<ProtectedRoute><p>Profil</p></ProtectedRoute>} />
                </Routes>
            </MemoryRouter>
        );

        expect(screen.getByText('Profil')).toBeInTheDocument();
        expect(screen.queryByText('Historique')).not.toBeInTheDocument();
        expect(screen.getByText(/Votre mot de passe est temporaire/)).toBeInTheDocument();
    });
});
