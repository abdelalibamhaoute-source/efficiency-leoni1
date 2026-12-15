<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EfficiencyExportController extends Controller
{
    /**
     * Export Excel : statistiques, tendance par jour (avec graphique), historique et, pour
     * l'administrateur, classement des équipes (avec graphique). Mêmes filtres que le tableau de bord.
     */
    public function xlsx(Request $request): Response
    {
        $user = $request->user();

        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'status' => ['nullable', 'in:above_target,below_target'],
        ]);

        if ($user->isShiftLeader() && ! $user->team_id) {
            abort(403, 'Aucune équipe rattachée à votre compte.');
        }

        $teamId = $user->isShiftLeader() ? (int) $user->team_id : ($request->query('team_id') ? (int) $request->query('team_id') : null);
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $histories = EfficiencyHistory::query()
            ->with(['team:id,name', 'creator:id,name', 'references.productReference:id,code'])
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId))
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($dateFrom, fn ($q) => $q->whereDate('calculation_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('calculation_date', '<=', $dateTo))
            ->orderBy('calculation_date')
            ->get();

        $sheets = [
            'Statistiques' => self::statisticsSheet($histories, $teamId, $dateFrom, $dateTo),
            'Tendance' => self::trendSheet($histories),
            'Historique' => self::historySheet($histories),
        ];

        if ($user->hasRole('admin')) {
            $sheets['Classement'] = self::rankingSheet($dateFrom, $dateTo);
        }

        return response(SimpleXlsx::make($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="efficience-' . now()->format('Ymd-His') . '.xlsx"',
        ]);
    }

    private static function statisticsSheet(Collection $histories, ?int $teamId, ?string $dateFrom, ?string $dateTo): array
    {
        $count = $histories->count();
        $above = $histories->filter(fn ($h) => (float) $h->efficiency_value >= (float) $h->objective)->count();
        $teamName = $teamId ? Team::query()->whereKey($teamId)->value('name') : null;

        $period = match (true) {
            (bool) $dateFrom && (bool) $dateTo => 'du ' . Carbon::parse($dateFrom)->format('d/m/Y') . ' au ' . Carbon::parse($dateTo)->format('d/m/Y'),
            (bool) $dateFrom => 'à partir du ' . Carbon::parse($dateFrom)->format('d/m/Y'),
            (bool) $dateTo => 'jusqu’au ' . Carbon::parse($dateTo)->format('d/m/Y'),
            default => 'Toutes les périodes',
        };

        return [
            ['Indicateur', 'Valeur'],
            ['Période', $period],
            ['Équipe', $teamName ?? 'Toutes les équipes'],
            ['Total calculs', (float) $count],
            ['Efficience moyenne (%)', $count ? round((float) $histories->avg('efficiency_value'), 2) : 0.0],
            ['Meilleure efficience (%)', $count ? round((float) $histories->max('efficiency_value'), 2) : 0.0],
            ['Plus faible efficience (%)', $count ? round((float) $histories->min('efficiency_value'), 2) : 0.0],
            ['Objectif moyen (%)', $count ? round((float) $histories->avg('objective'), 2) : 0.0],
            ['Taux d’atteinte de l’objectif (%)', $count ? round(100 * $above / $count, 2) : 0.0],
        ];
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

    private static function rankingSheet(?string $dateFrom, ?string $dateTo): array
    {
        $teams = EfficiencyHistory::query()
            ->when($dateFrom, fn ($q) => $q->whereDate('calculation_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('calculation_date', '<=', $dateTo))
            ->select('team_id')
            ->selectRaw('COUNT(*) as total_calculations')
            ->selectRaw('AVG(efficiency_value) as average_efficiency')
            ->selectRaw('AVG(objective) as average_objective')
            ->with('team:id,name')
            ->groupBy('team_id')
            ->orderByDesc('average_efficiency')
            ->get();

        $rows = [['Équipe', 'Calculs', 'Efficience moyenne (%)', 'Objectif moyen (%)', 'Écart (pts)', 'Statut']];

        foreach ($teams as $row) {
            $efficiency = round((float) $row->average_efficiency, 2);
            $objective = round((float) $row->average_objective, 2);

            $rows[] = [
                $row->team?->name,
                (float) $row->total_calculations,
                $efficiency,
                $objective,
                round($efficiency - $objective, 2),
                $efficiency >= $objective ? 'Au-dessus de l’objectif' : 'Sous l’objectif',
            ];
        }

        $count = count($rows) - 1;

        return [
            'rows' => $rows,
            'charts' => $count > 0 ? [[
                'type' => 'bar',
                'title' => 'Efficience moyenne par équipe (%)',
                'categories' => ['col' => 0, 'from' => 2, 'to' => $count + 1],
                'series' => [
                    ['name' => 'Efficience moyenne (%)', 'col' => 2],
                    ['name' => 'Objectif moyen (%)', 'col' => 3],
                ],
                'anchor' => [7, 1, 15, 20],
            ]] : [],
        ];
    }
}
