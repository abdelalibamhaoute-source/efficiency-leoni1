<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EfficiencyHistory;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EfficiencyExportController extends Controller
{
    /**
     * Export Excel : feuille « Historique » avec les mêmes filtres que la liste, et, pour
     * l'administrateur, feuille « Classement » des équipes sur la même période.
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

        $teamId = $user->isShiftLeader() ? $user->team_id : $request->query('team_id');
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

        $historyRows = [[
            'Date', 'Équipe', 'Référence(s)', 'Quantité', 'Opérateurs', 'Temps de travail (h)',
            'Temps gamme total (h)', 'Objectif (%)', 'Efficience (%)', 'Statut', 'Créé par',
        ]];

        foreach ($histories as $history) {
            $historyRows[] = [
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

        $sheets = ['Historique' => $historyRows];

        if ($user->hasRole('admin')) {
            $rankingRows = [['Équipe', 'Calculs', 'Efficience moyenne (%)', 'Objectif moyen (%)', 'Écart (pts)', 'Statut']];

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

            foreach ($teams as $row) {
                $efficiency = round((float) $row->average_efficiency, 2);
                $objective = round((float) $row->average_objective, 2);

                $rankingRows[] = [
                    $row->team?->name,
                    (float) $row->total_calculations,
                    $efficiency,
                    $objective,
                    round($efficiency - $objective, 2),
                    $efficiency >= $objective ? 'Au-dessus de l’objectif' : 'Sous l’objectif',
                ];
            }

            $sheets['Classement'] = $rankingRows;
        }

        return response(SimpleXlsx::make($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="efficience-' . now()->format('Ymd-His') . '.xlsx"',
        ]);
    }
}
