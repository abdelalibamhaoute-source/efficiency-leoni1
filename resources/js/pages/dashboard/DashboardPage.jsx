import React, { useEffect, useState } from 'react';
import { FaSyncAlt } from 'react-icons/fa';
import { Link } from 'react-router-dom';
import api from '../../api/axios';
import AlertMessage from '../../components/common/AlertMessage';
import AnimatedCard from '../../components/common/AnimatedCard';
import EmptyState from '../../components/common/EmptyState';
import LoaderOverlay from '../../components/common/LoaderOverlay';
import PageWrapper from '../../components/common/PageWrapper';
import EfficiencyTrendChart from '../../components/dashboard/EfficiencyTrendChart';
import KpiCard from '../../components/dashboard/KpiCard';
import RecentHistoryTable from '../../components/dashboard/RecentHistoryTable';
import { useAuth } from '../../contexts/AuthContext';
import { formatPercent } from '../../utils/formatters';
import { PERIOD_OPTIONS, periodToRange } from '../../utils/periods';

function formatTime(date) {
    if (!date) {
        return '-';
    }

    return new Intl.DateTimeFormat('fr-MA', { hour: '2-digit', minute: '2-digit' }).format(date);
}

export default function DashboardPage() {
    const { isAdmin, user } = useAuth();

    const [period, setPeriod] = useState('30');
    const [refreshKey, setRefreshKey] = useState(0);
    const [globalStats, setGlobalStats] = useState(null);
    const [teamStats, setTeamStats] = useState(null);
    const [recentHistory, setRecentHistory] = useState([]);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const [updatedAt, setUpdatedAt] = useState(null);

    useEffect(() => {
        let cancelled = false;

        const loadDashboard = async () => {
            setLoading(true);
            setError('');

            const range = periodToRange(period);
            const params = range.date_from ? range : {};

            try {
                const historyResponse = await api.get('/efficiency-histories', {
                    params: { page: 1, ...params },
                });

                let statsData = null;

                if (isAdmin) {
                    const statsResponse = await api.get('/statistics/global', { params });
                    statsData = statsResponse.data;
                } else if (user?.team?.id) {
                    const statsResponse = await api.get(`/statistics/teams/${user.team.id}`, { params });
                    statsData = statsResponse.data;
                }

                if (cancelled) {
                    return;
                }

                setRecentHistory(historyResponse.data.data || []);

                if (isAdmin) {
                    setGlobalStats(statsData);
                } else {
                    setTeamStats(statsData);
                }

                setUpdatedAt(new Date());
            } catch (err) {
                if (!cancelled) {
                    setError('Erreur lors du chargement du tableau de bord.');
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        };

        loadDashboard();

        return () => {
            cancelled = true;
        };
    }, [isAdmin, user, period, refreshKey]);

    const summary = isAdmin ? globalStats?.summary : teamStats?.summary;

    const trendData = isAdmin
        ? globalStats?.charts?.global_trend || []
        : teamStats?.charts?.efficiency_trend || [];

    const hasData = (summary?.total_calculations ?? 0) > 0;
    const periodLabel = PERIOD_OPTIONS.find((option) => option.value === period)?.label ?? '';

    return (
        <PageWrapper>
            <div>
                <div className="page-hero">
                    <div className="soft-panel">
                        <div className="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h1 className="page-section-title">Tableau de bord</h1>
                                <p className="page-section-subtitle">
                                    {isAdmin
                                        ? 'Vue globale de performance de toutes les équipes.'
                                        : `Vue de performance de votre équipe${user?.team?.name ? ` — ${user.team.name}` : ''}.`}
                                </p>
                            </div>

                            <div className="d-flex flex-wrap align-items-center gap-2">
                                <label htmlFor="dashboard-period" className="form-label mb-0 fw-semibold">
                                    Période
                                </label>
                                <select
                                    id="dashboard-period"
                                    className="form-select w-auto"
                                    value={period}
                                    onChange={(event) => setPeriod(event.target.value)}
                                >
                                    {PERIOD_OPTIONS.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>

                                <button
                                    type="button"
                                    className="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2"
                                    onClick={() => setRefreshKey((key) => key + 1)}
                                    disabled={loading}
                                >
                                    <FaSyncAlt aria-hidden="true" />
                                    <span>Actualiser</span>
                                </button>
                            </div>
                        </div>

                        <p className="text-muted small mb-0 mt-2">
                            Période affichée : {periodLabel}. Dernière mise à jour à {formatTime(updatedAt)}.
                        </p>
                    </div>
                </div>

                <AlertMessage type="danger" message={error} />

                {loading ? (
                    <LoaderOverlay text="Chargement du tableau de bord..." />
                ) : (
                    <>
                        <div className="row g-3 mb-4">
                            <div className="col-md-6 col-xl-3">
                                <AnimatedCard delay={0.05}>
                                    <KpiCard
                                        title="Total calculs"
                                        value={summary?.total_calculations ?? 0}
                                        subtitle="Nombre total de calculs"
                                        accent="primary"
                                    />
                                </AnimatedCard>
                            </div>

                            <div className="col-md-6 col-xl-3">
                                <AnimatedCard delay={0.1}>
                                    <KpiCard
                                        title="Moyenne efficience"
                                        value={formatPercent(summary?.average_efficiency ?? 0)}
                                        subtitle="Performance moyenne"
                                        accent="success"
                                    />
                                </AnimatedCard>
                            </div>

                            <div className="col-md-6 col-xl-3">
                                <AnimatedCard delay={0.15}>
                                    <KpiCard
                                        title="Meilleure efficience"
                                        value={formatPercent(summary?.best_efficiency ?? 0)}
                                        subtitle="Valeur maximale"
                                        accent="warning"
                                    />
                                </AnimatedCard>
                            </div>

                            <div className="col-md-6 col-xl-3">
                                <AnimatedCard delay={0.2}>
                                    <KpiCard
                                        title="Plus faible efficience"
                                        value={formatPercent(summary?.lowest_efficiency ?? 0)}
                                        subtitle="Valeur minimale"
                                        accent="danger"
                                    />
                                </AnimatedCard>
                            </div>
                        </div>

                        <div className="row g-4 mb-4">
                            <div className="col-12">
                                <AnimatedCard delay={0.25}>
                                    {hasData ? (
                                        <EfficiencyTrendChart
                                            data={trendData}
                                            title={
                                                isAdmin
                                                    ? 'Évolution globale de l’efficience'
                                                    : 'Évolution de l’efficience de votre équipe'
                                            }
                                        />
                                    ) : (
                                        <div className="card">
                                            <div className="card-body">
                                                <EmptyState
                                                    title="Aucun calcul sur cette période"
                                                    description="Choisissez une autre période ou enregistrez un premier calcul."
                                                />
                                                <div className="text-center mt-2">
                                                    <Link to="/calculations" className="btn btn-primary">
                                                        Calculer l’efficience
                                                    </Link>
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                </AnimatedCard>
                            </div>
                        </div>

                        <AnimatedCard delay={0.3}>
                            <RecentHistoryTable rows={recentHistory} />
                            <div className="text-end mt-2">
                                <Link to="/history" className="btn btn-link btn-sm">
                                    Voir tout l’historique
                                </Link>
                            </div>
                        </AnimatedCard>
                    </>
                )}
            </div>
        </PageWrapper>
    );
}
