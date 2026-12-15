<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Support\EfficiencyPdf;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EfficiencyExportController extends Controller
{
    /**
     * Export Excel : statistiques, tendance, comparaison des équipes (administrateur) et historique.
     */
    public function xlsx(Request $request): Response
    {
        $filters = $this->filters($request);
        $histories = $this->histories($filters);

        $sheets = [
            'Statistiques' => self::statisticsSheet($histories, $filters),
            'Tendance' => self::trendSheet($histories),
        ];

        if ($filters['admin']) {
            $sheets['Comparaison'] = self::comparisonSheet($filters['dateFrom'], $filters['dateTo']);
        }

        $sheets['Historique'] = self::historySheet($histories);

        return response(SimpleXlsx::make($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="efficience-' . now()->format('Ymd-His') . '.xlsx"',
        ]);
    }

    /**
     * Export PDF : rapport des statistiques (par défaut) ou tableau de l'historique (type=history).
     */
    public function pdf(Request $request): Response
    {
        $filters = $this->filters($request);
        $histories = $this->histories($filters);
        $generated = now()->format('d/m/Y H:i');

        $body = $request->query('type') === 'history'
            ? EfficiencyPdf::history(self::pdfHistoryRows($histories), self::subtitle($filters), $generated)
            : EfficiencyPdf::statistics([
                'subtitle' => self::subtitle($filters),
                'generated' => $generated,
                'kpis' => self::kpis($histories),
                'teams' => $filters['admin'] ? self::teamStats($filters['dateFrom'], $filters['dateTo'])['rows'] : [],
                'trend' => self::trend($histories),
            ]);

        return response($body, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="efficience-' . now()->format('Ymd-His') . '.pdf"',
        ]);
    }

    /** @return array{team: ?int, dateFrom: ?string, dateTo: ?string, status: ?string, search: ?string, admin: bool} */
    private function filters(Request $request): array
    {
        $user = $request->user();

        $request->validate([
            'type' => ['nullable', 'in:statistics,history'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'status' => ['nullable', 'in:above_target,below_target'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        if ($user->isShiftLeader() && ! $user->team_id) {
            abort(403, 'Aucune équipe rattachée à votre compte.');
        }

        $search = trim((string) $request->query('search', ''));

        return [
            'team' => $user->isShiftLeader()
                ? (int) $user->team_id
                : ($request->query('team_id') ? (int) $request->query('team_id') : null),
            'dateFrom' => $request->query('date_from') ?: null,
            'dateTo' => $request->query('date_to') ?: null,
            'status' => $request->query('status') ?: null,
            'search' => $search !== '' ? $search : null,
            'admin' => $user->hasRole('admin'),
        ];
    }

    private function histories(array $filters): Collection
    {
        return EfficiencyHistory::query()
            ->with(['team:id,name', 'creator:id,name', 'references.productReference:id,code'])
            ->when($filters['team'], fn ($q, $team) => $q->where('team_id', $team))
            ->when($filters['status'], fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'], fn ($q, $search) => $q->where(function ($q) use ($search) {
                $q->whereHas('team', fn ($t) => $t->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('references.productReference', fn ($p) => $p->where('code', 'like', "%{$search}%"));
            }))
            ->when($filters['dateFrom'], fn ($q, $from) => $q->whereDate('calculation_date', '>=', $from))
            ->when($filters['dateTo'], fn ($q, $to) => $q->whereDate('calculation_date', '<=', $to))
            ->orderBy('calculation_date')
            ->get();
    }

    private static function periodLabel(array $filters): string
    {
        $from = $filters['dateFrom'];
        $to = $filters['dateTo'];

        return match (true) {
            (bool) $from && (bool) $to => 'Du ' . Carbon::parse($from)->format('d/m/Y') . ' au ' . Carbon::parse($to)->format('d/m/Y'),
            (bool) $from => 'À partir du ' . Carbon::parse($from)->format('d/m/Y'),
            (bool) $to => 'Jusqu’au ' . Carbon::parse($to)->format('d/m/Y'),
            default => 'Toutes les périodes',
        };
    }

    private static function teamLabel(array $filters): string
    {
        if (! $filters['team']) {
            return 'Toutes les équipes';
        }

        return (string) (Team::query()->whereKey($filters['team'])->value('name') ?? 'Équipe inconnue');
    }

    private static function subtitle(array $filters): string
    {
        return self::periodLabel($filters) . ' · ' . self::teamLabel($filters);
    }

    private static function inRange($query, ?string $from, ?string $to)
    {
        return $query
            ->when($from, fn ($q) => $q->whereDate('calculation_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('calculation_date', '<=', $to));
    }

    /** @return array{rows: array<int, array{name: string, count: int, efficiency: float, objective: float}>, global: float} */
    private static function teamStats(?string $from, ?string $to): array
    {
        $teams = self::inRange(EfficiencyHistory::query(), $from, $to)
            ->select('team_id')
            ->selectRaw('COUNT(*) as total_calculations')
            ->selectRaw('AVG(efficiency_value) as average_efficiency')
            ->selectRaw('AVG(objective) as average_objective')
            ->with('team:id,name')
            ->groupBy('team_id')
            ->orderByDesc('average_efficiency')
            ->get();

        return [
            'rows' => $teams->map(fn ($row) => [
                'name' => (string) ($row->team?->name ?? ''),
                'count' => (int) $row->total_calculations,
                'efficiency' => round((float) $row->average_efficiency, 2),
                'objective' => round((float) $row->average_objective, 2),
            ])->values()->all(),
            'global' => round((float) self::inRange(EfficiencyHistory::query(), $from, $to)->avg('efficiency_value'), 2),
        ];
    }

    /** @return array<int, array{0: string, 1: float|null, 2: string}> libellé, valeur, unité */
    private static function kpis(Collection $histories): array
    {
        $count = $histories->count();
        $above = $histories->filter(fn ($h) => (float) $h->efficiency_value >= (float) $h->objective)->count();

        return [
            ['Total calculs', (float) $count, 'count'],
            ['Efficience moyenne', $count ? round((float) $histories->avg('efficiency_value'), 2) : null, 'percent'],
            ['Meilleure efficience', $count ? round((float) $histories->max('efficiency_value'), 2) : null, 'percent'],
            ['Plus faible efficience', $count ? round((float) $histories->min('efficiency_value'), 2) : null, 'percent'],
            ['Objectif moyen', $count ? round((float) $histories->avg('objective'), 2) : null, 'percent'],
            ['Taux d’atteinte de l’objectif', $count ? round(100 * $above / $count, 2) : null, 'percent'],
        ];
    }

    private static function trend(Collection $histories): array
    {
        $days = $histories
            ->groupBy(fn ($h) => substr((string) $h->calculation_date, 0, 10))
            ->sortKeys();

        $trend = ['labels' => [], 'efficiency' => [], 'objective' => []];

        foreach ($days as $day => $items) {
            $trend['labels'][] = Carbon::parse($day)->format('d/m');
            $trend['efficiency'][] = round((float) $items->avg('efficiency_value'), 2);
            $trend['objective'][] = round((float) $items->avg('objective'), 2);
        }

        return $trend;
    }

    private static function pdfHistoryRows(Collection $histories): array
    {
        return $histories->map(fn ($h) => [
            'date' => $h->calculation_date?->format('d/m/Y H:i') ?? '',
            'team' => (string) ($h->team?->name ?? ''),
            'refs' => $h->references->map(fn ($r) => $r->productReference?->code)->filter()->implode(', '),
            'efficiency' => (float) $h->efficiency_value,
            'objective' => (float) $h->objective,
            'above' => $h->status === 'above_target',
        ])->values()->all();
    }

    private static function statisticsSheet(Collection $histories, array $filters): array
    {
        $rows = [
            ['cells' => ['Indicateur', 'Valeur'], 'bold' => true],
            ['Période', self::periodLabel($filters)],
            ['Équipe', self::teamLabel($filters)],
        ];

        foreach (self::kpis($histories) as [$label, $value]) {
            $rows[] = [$label, $value];
        }

        return $rows;
    }

    private static function trendSheet(Collection $histories): array
    {
        $days = $histories
            ->groupBy(fn ($h) => substr((string) $h->calculation_date, 0, 10))
            ->sortKeys();

        $rows = [['Date', 'Efficience moyenne (%)', 'Objectif moyen (%)']];

        foreach ($days as $day => $items) {
            $rows[] = [
                Carbon::parse($day)->format('d/m/Y'),
                round((float) $items->avg('efficiency_value'), 2),
                round((float) $items->avg('objective'), 2),
            ];
        }

        $count = count($rows) - 1;

        return [
            'rows' => $rows,
            'charts' => $count > 0 ? [[
                'type' => 'line',
                'title' => 'Évolution de l’efficience par jour',
                'categories' => ['col' => 0, 'from' => 2, 'to' => $count + 1],
                'series' => [
                    ['name' => 'Efficience moyenne (%)', 'col' => 1],
                    ['name' => 'Objectif moyen (%)', 'col' => 2],
                ],
                'anchor' => [4, 1, 13, 20],
            ]] : [],
        ];
    }

    private static function comparisonSheet(?string $from, ?string $to): array
    {
        $stats = self::teamStats($from, $to);
        $global = $stats['global'];

        $rows = [
            ['cells' => ['Comparaison des équipes'], 'bold' => true],
            ['cells' => ['Équipe', 'Calculs', 'Efficience moyenne (%)', 'Objectif moyen (%)', 'Écart vs objectif (pts)', 'Écart vs moyenne globale (pts)', 'Statut'], 'bold' => true],
        ];

        $teamFirst = count($rows) + 1;

        foreach ($stats['rows'] as $team) {
            $rows[] = [
                $team['name'],
                (float) $team['count'],
                $team['efficiency'],
                $team['objective'],
                round($team['efficiency'] - $team['objective'], 2),
                round($team['efficiency'] - $global, 2),
                $team['efficiency'] >= $team['objective'] ? 'Au-dessus de l’objectif' : 'Sous l’objectif',
            ];
        }

        $teamLast = count($rows);

        if ($from && $to) {
            $days = (int) Carbon::parse($from)->diffInDays(Carbon::parse($to), true) + 1;
            $previousTo = Carbon::parse($from)->subDay();
            $previousFrom = $previousTo->copy()->subDays($days - 1);
            $before = collect(self::teamStats($previousFrom->toDateString(), $previousTo->toDateString())['rows'])->keyBy('name');

            $rows[] = [];
            $rows[] = ['cells' => ['Comparaison avec la période précédente (du ' . $previousFrom->format('d/m/Y') . ' au ' . $previousTo->format('d/m/Y') . ')'], 'bold' => true];
            $rows[] = ['cells' => ['Équipe', 'Efficience période précédente (%)', 'Efficience période actuelle (%)', 'Évolution (pts)'], 'bold' => true];

            foreach ($stats['rows'] as $team) {
                $previous = $before->get($team['name'])['efficiency'] ?? null;
                $rows[] = [
                    $team['name'],
                    $previous,
                    $team['efficiency'],
                    $previous === null ? null : round($team['efficiency'] - $previous, 2),
                ];
            }
        }

        $names = array_column($stats['rows'], 'name');
        $daily = self::inRange(EfficiencyHistory::query()->with('team:id,name'), $from, $to)
            ->get(['team_id', 'calculation_date', 'efficiency_value', 'objective']);

        $matrixHeader = count($rows);
        $rows[] = ['cells' => array_merge(['Date'], $names, ['Objectif moyen (%)']), 'bold' => true];
        $matrixFirst = count($rows) + 1;

        foreach ($daily->groupBy(fn ($h) => substr((string) $h->calculation_date, 0, 10))->sortKeys() as $day => $items) {
            $cells = [Carbon::parse($day)->format('d/m/Y')];

            foreach ($names as $name) {
                $team = $items->filter(fn ($h) => $h->team?->name === $name);
                $cells[] = $team->isEmpty() ? null : round((float) $team->avg('efficiency_value'), 2);
            }

            $cells[] = round((float) $items->avg('objective'), 2);
            $rows[] = ['cells' => $cells];
        }

        $matrixLast = count($rows);
        $charts = [];

        if ($teamLast >= $teamFirst) {
            $charts[] = [
                'type' => 'bar',
                'title' => 'Écart à l’objectif par équipe (pts)',
                'categories' => ['col' => 0, 'from' => $teamFirst, 'to' => $teamLast],
                'series' => [['name' => 'Écart vs objectif (pts)', 'col' => 4]],
                'anchor' => [8, 1, 16, 19],
            ];
        }

        if ($matrixLast >= $matrixFirst) {
            $series = [];

            foreach ($names as $i => $name) {
                $series[] = ['name' => $name, 'col' => $i + 1];
            }

            $series[] = ['name' => 'Objectif moyen (%)', 'col' => count($names) + 1];
            $width = count($names) + 2;

            $charts[] = [
                'type' => 'line',
                'title' => 'Évolution de l’efficience par équipe (%)',
                'categories' => ['col' => 0, 'from' => $matrixFirst, 'to' => $matrixLast],
                'series' => $series,
                'anchor' => [max(9, $width + 1), $matrixHeader, max(17, $width + 9), $matrixHeader + 22],
            ];
        }

        return ['rows' => $rows, 'charts' => $charts];
    }

    private static function historySheet(Collection $histories): array
    {
        $rows = [[
            'Date', 'Équipe', 'Référence(s)', 'Quantité', 'Opérateurs', 'Temps de travail (h)',
            'Temps gamme total (h)', 'Objectif (%)', 'Efficience (%)', 'Statut', 'Créé par',
        ]];

        foreach ($histories as $history) {
            $rows[] = [
                $history->calculation_date?->format('d/m/Y H:i'),
                $history->team?->name,
                $history->references->map(fn ($reference) => $reference->productReference?->code)->filter()->implode(', '),
                (float) $history->quantity_total,
                (float) $history->operator_count,
                (float) $history->work_time,
                (float) $history->total_gamme_time,
                (float) $history->objective,
                (float) $history->efficiency_value,
                $history->status === 'above_target' ? 'Au-dessus de l’objectif' : 'Sous l’objectif',
                $history->creator?->name,
            ];
        }

        return $rows;
    }
}
