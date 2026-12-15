import React, { useEffect, useState } from 'react';
import { FaFileExcel, FaFilePdf, FaPrint, FaSyncAlt } from 'react-icons/fa';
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
import { formatGap, teamStatusLabel } from '../../utils/ranking';
import { PERIOD_OPTIONS, periodToRange } from '../../utils/periods';
import { downloadFile } from '../../utils/download';
import '../../styles/print.css';

const ALERT_DAYS = 3;

function formatTime(date) {
    if (!date) {
        return '-';
    }

    return new Intl.DateTimeFormat('fr-MA', { hour: '2-digit', minute: '2-digit' }).format(date);
}

function TeamAlerts({ alerts }) {
    const days = alerts.filters?.days ?? ALERT_DAYS;
    const teams = alerts.teams || [];

    if (teams.length === 0) {
        return (
            <div className="alert alert-success" role="status">
                Aucune équipe sous l’objectif sur les {days} derniers jours.
            </div>
        );
    }

    return (
        <div className="alert alert-warning" role="alert">
            <p className="fw-semibold mb-2">
                {teams.length === 1 ? 'Une équipe est sous l’objectif' : `${teams.length} équipes sont sous l’objectif`} depuis {days} jours consécutifs :
            </p>
            <ul className="mb-0">
                {teams.map((team) => (
                    <li key={team.team_id}>
                        <strong>{team.team_name}</strong> : efficience moyenne {formatPercent(team.average_efficiency)} pour un objectif de {formatPercent(team.average_objective)}
                    </li>
                ))}
            </ul>
        </div>
    );
}

function TeamRanking({ rows }) {
    return (
        <div className="card mb-4">
            <div className="card-body">
                <h2 className="h5 fw-bold mb-3">Classement des équipes</h2>

                {rows.length === 0 ? (
                    <p className="text-muted mb-0">Aucune équipe n’a de calcul sur cette période.</p>
                ) : (
                    <div className="table-responsive">
                        <table className="table table-hover align-middle mb-0">
                            <caption className="visually-hidden">Équipes classées par efficience moyenne</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Rang</th>
                                    <th scope="col">Équipe</th>
                                    <th scope="col" className="text-end">Calculs</th>
                                    <th scope="col" className="text-end">Efficience moyenne</th>
                                    <th scope="col" className="text-end">Objectif moyen</th>
                                    <th scope="col" className="text-end">Écart</th>
                                    <th scope="col">Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row, index) => (
                                    <tr key={row.team_id}>
                                        <td>{index + 1}</td>
                                        <td className="fw-semibold">{row.team_name}</td>
                                        <td className="text-end">{row.total_calculations}</td>
                                        <td className="text-end">{formatPercent(row.average_efficiency)}</td>
                                        <td className="text-end">{formatPercent(row.average_objective)}</td>
                                        <td className="text-end">{formatGap(row.average_efficiency - row.average_objective)}</td>
                                        <td>
                                            <span className={`badge ${row.status === 'above_target' ? 'text-bg-success' : 'text-bg-danger'}`}>
                                                {teamStatusLabel(row.status)}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </div>
    );
}

export default function DashboardPage() {
    const { isAdmin, user } = useAuth();

    const [period, setPeriod] = useState('30');
    const [refreshKey, setRefreshKey] = useState(0);
    const [globalStats, setGlobalStats] = useState(null);
    const [teamStats, setTeamStats] = useState(null);
    const [comparison, setComparison] = useState([]);
    const [alerts, setAlerts] = useState(null);
    const [recentHistory, setRecentHistory] = useState([]);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const [updatedAt, setUpdatedAt] = useState(null);
    const [exporting, setExporting] = useState(false);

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
                let comparisonRows = [];
                let alertsData = null;

                if (isAdmin) {
                    const [statsResponse, comparisonResponse, alertsResponse] = await Promise.all([
                        api.get('/statistics/global', { params }),
                        api.get('/statistics/teams-comparison', { params }),
                        api.get('/statistics/alerts', { params: { days: ALERT_DAYS } }),
                    ]);

                    statsData = statsResponse.data;
                    comparisonRows = comparisonResponse.data.comparison || [];
                    alertsData = alertsResponse.data;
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
                    setComparison(comparisonRows);
                    setAlerts(alertsData);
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

    async function handleExportPdf() {
        setError('');

        const range = periodToRange(period);
        const params = range.date_from ? { ...range, type: 'statistics' } : { type: 'statistics' };
        const suffix = range.date_to || 'toutes-periodes';

        try {
            await downloadFile('/exports/efficiency.pdf', params, `statistiques-${suffix}.pdf`);
        } catch (err) {
            setError('Export PDF impossible. Réessayez dans quelques instants.');
        }
    }

    async function handleExport() {
        setExporting(true);
        setError('');

        const range = periodToRange(period);
        const params = range.date_from ? range : {};
        const suffix = range.date_to || 'toutes-periodes';

        try {
            await downloadFile('/exports/efficiency.xlsx', params, `efficience-${suffix}.xlsx`);
        } catch (err) {
            setError('Export Excel impossible. Réessayez dans quelques instants.');
        } finally {
            setExporting(false);
        }
    }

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

                            <div className="d-flex flex-wrap align-items-center gap-2 no-print">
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

                                <button
                                    type="button"
                                    className="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-2"
                                    onClick={handleExport}
                                    disabled={loading || exporting}
                                >
                                    <FaFileExcel aria-hidden="true" />
                                    <span>{exporting ? 'Export…' : 'Excel'}</span>
                                </button>

                                <button
                                    type="button"
                                    className="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-2"
                                    onClick={handleExportPdf}
                                    disabled={loading}
                                >
                                    <FaFilePdf aria-hidden="true" />
                                    <span>PDF</span>
                                </button>

                                <button
                                    type="button"
                                    className="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-2"
                                    onClick={() => window.print()}
                                    disabled={loading}
                                >
                                    <FaPrint aria-hidden="true" />
                                    <span>PDF / Imprimer</span>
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
                        {isAdmin && alerts && <TeamAlerts alerts={alerts} />}

                        <div className="row g-3 mb-4">
                            <div className="col-md-6 col-xl-3">
                                <AnimatedCard delay={0.05}>
                                    <KpiCard
                                        title="Total calculs"
                                        value={summary?.total_calculations ?? 0}
                                        subtitle={`${formatPercent(summary?.above_target_rate ?? 0)} au-dessus de l’objectif`}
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

                        {isAdmin && (
                            <AnimatedCard delay={0.28}>
                                <TeamRanking rows={comparison} />
                            </AnimatedCard>
                        )}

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
