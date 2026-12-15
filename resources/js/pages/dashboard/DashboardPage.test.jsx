import React from 'react';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../../api/axios';
import DashboardPage from './DashboardPage';

const authState = { isAdmin: false, user: null };

vi.mock('../../contexts/AuthContext', () => ({
    useAuth: () => authState,
}));

vi.mock('../../api/axios', () => ({
    default: { get: vi.fn() },
}));

vi.mock('../../components/dashboard/EfficiencyTrendChart', () => ({
    default: () => null,
}));

function renderDashboard() {
    return render(
        <MemoryRouter>
            <DashboardPage />
        </MemoryRouter>
    );
}

describe('DashboardPage', () => {
    beforeEach(() => {
        vi.mocked(api.get).mockReset();
        vi.mocked(api.get).mockResolvedValue({ data: { data: [] } });
        authState.isAdmin = false;
        authState.user = null;
    });

    it('propose le choix de la période et un message quand il n’y a pas de calcul', async () => {
        renderDashboard();

        expect(await screen.findByText('Aucun calcul sur cette période')).toBeInTheDocument();
        expect(screen.getByLabelText('Période')).toHaveValue('30');
    });

    it('propose l’export Excel et l’impression PDF', async () => {
        renderDashboard();

        expect(await screen.findByText('Aucun calcul sur cette période')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Excel/ })).toBeEnabled();
        expect(screen.getByRole('button', { name: 'PDF' })).toBeEnabled();
        expect(screen.getByRole('button', { name: 'PDF / Imprimer' })).toBeEnabled();
    });

    it('affiche le classement, le taux d’atteinte et les alertes pour l’administrateur', async () => {
        authState.isAdmin = true;
        authState.user = { name: 'Admin' };

        vi.mocked(api.get).mockImplementation((url) => {
            if (url === '/statistics/global') {
                return Promise.resolve({
                    data: {
                        summary: {
                            total_calculations: 4,
                            average_efficiency: 75,
                            best_efficiency: 90,
                            lowest_efficiency: 60,
                            average_objective: 80,
                            above_target_rate: 50,
                        },
                        charts: { global_trend: [] },
                    },
                });
            }

            if (url === '/statistics/teams-comparison') {
                return Promise.resolve({
                    data: {
                        comparison: [
                            { team_id: 1, team_name: 'Ligne A', total_calculations: 2, average_efficiency: 90, average_objective: 80, status: 'above_target' },
                            { team_id: 2, team_name: 'Ligne B', total_calculations: 2, average_efficiency: 60, average_objective: 80, status: 'below_target' },
                        ],
                    },
                });
            }

            if (url === '/statistics/alerts') {
                return Promise.resolve({
                    data: {
                        filters: { days: 3 },
                        teams: [{ team_id: 2, team_name: 'Ligne B', days: 3, average_efficiency: 60, average_objective: 80 }],
                    },
                });
            }

            return Promise.resolve({ data: { data: [] } });
        });

        renderDashboard();

        expect(await screen.findByText('Classement des équipes')).toBeInTheDocument();
        expect(screen.getByText('+10,00 pts')).toBeInTheDocument();
        expect(screen.getByText('-20,00 pts')).toBeInTheDocument();
        expect(screen.getByText('50,00 % au-dessus de l’objectif')).toBeInTheDocument();
        expect(screen.getByText(/Une équipe est sous l’objectif/)).toBeInTheDocument();
    });
});
