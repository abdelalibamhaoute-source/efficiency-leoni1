import React from 'react';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import { AuthProvider } from '../../contexts/AuthContext';
import DashboardPage from './DashboardPage';

vi.mock('../../api/axios', () => ({
    default: {
        get: vi.fn(() => Promise.resolve({ data: { data: [] } })),
    },
}));

describe('DashboardPage', () => {
    it('propose le choix de la période et un message clair quand il n’y a pas de calcul', async () => {
        render(
            <MemoryRouter>
                <AuthProvider>
                    <DashboardPage />
                </AuthProvider>
            </MemoryRouter>
        );

        expect(await screen.findByText('Aucun calcul sur cette période')).toBeInTheDocument();
        expect(screen.getByLabelText('Période')).toHaveValue('30');
    });
});
