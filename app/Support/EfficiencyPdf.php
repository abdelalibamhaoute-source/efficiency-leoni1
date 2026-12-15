<?php

namespace App\Support;

/**
 * Rapports PDF de l'efficience : statistiques (indicateurs, comparaison des équipes, graphiques)
 * et historique des calculs (tableau paginé).
 */
class EfficiencyPdf
{
    private const NAVY = '002857';
    private const APRICOT = 'E79E6B';
    private const GREY = '5B6470';
    private const LIGHT = 'F3F5F8';
    private const GRID = 'E4E7EC';
    private const GREEN = '2E7D32';
    private const RED = 'B42318';
    private const BOTTOM = 790.0;

    /**
     * @param  array{subtitle: string, generated: string, kpis: array, teams: array, trend: array}  $data
     */
    public static function statistics(array $data): string
    {
        $pdf = new SimplePdf();
        self::page($pdf, $data['generated']);

        $y = 40.0;
        $pdf->text(40, $y, 'Efficience LEONI : statistiques', 18, true, self::NAVY);
        $y += 22;
        $pdf->text(40, $y, $data['subtitle'], 9, false, self::GREY);
        $y += 24;

        $pdf->text(40, $y, 'Indicateurs', 12, true, self::NAVY);
        $y += 16;

        foreach (array_values($data['kpis']) as $i => [$label, $value, $unit]) {
            $x = 40 + ($i % 2) * 262;
            $cy = $y + intdiv($i, 2) * 50;
            $pdf->rect($x, $cy, 253, 44, self::LIGHT);
            $pdf->text($x + 10, $cy + 16, $label, 8, false, self::GREY);
            $pdf->text($x + 10, $cy + 36, self::formatValue($value, $unit), 15, true, self::NAVY);
        }

        $y += (int) ceil(count($data['kpis']) / 2) * 50 + 14;

        if ($data['teams'] !== []) {
            $y = self::ensure($pdf, $y, 60, $data['generated']);
            $pdf->text(40, $y, 'Comparaison des équipes', 12, true, self::NAVY);
            $y += 16;
            $pdf->rect(40, $y, 515, 18, self::NAVY);

            foreach ([[48, 'Équipe', 'left'], [290, 'Calculs', 'right'], [370, 'Efficience', 'right'], [450, 'Objectif', 'right'], [530, 'Écart (pts)', 'right']] as [$x, $label, $align]) {
                $pdf->text($x, $y + 12, $label, 8, true, 'FFFFFF', $align);
            }

            $y += 18;

            foreach ($data['teams'] as $i => $team) {
                $y = self::ensure($pdf, $y, 16, $data['generated']);

                if ($i % 2 === 0) {
                    $pdf->rect(40, $y, 515, 16, self::LIGHT);
                }

                $gap = round($team['efficiency'] - $team['objective'], 2);
                $pdf->text(48, $y + 11, self::shorten((string) $team['name'], 40), 8);
                $pdf->text(290, $y + 11, (string) $team['count'], 8, false, '000000', 'right');
                $pdf->text(370, $y + 11, self::num($team['efficiency']), 8, false, '000000', 'right');
                $pdf->text(450, $y + 11, self::num($team['objective']), 8, false, '000000', 'right');
                $pdf->text(530, $y + 11, ($gap > 0 ? '+' : '') . self::num($gap), 8, true, $gap >= 0 ? self::GREEN : self::RED, 'right');
                $y += 16;
            }

            $y += 16;
            $y = self::ensure($pdf, $y, 200, $data['generated']);
            self::bars($pdf, 40, $y, 515, 185, 'Efficience et objectif par équipe (%)', array_column($data['teams'], 'name'), [
                ['Efficience moyenne', self::NAVY, array_column($data['teams'], 'efficiency')],
                ['Objectif moyen', self::APRICOT, array_column($data['teams'], 'objective')],
            ]);
            $y += 195;
        }

        if ($data['trend']['labels'] !== []) {
            $y = self::ensure($pdf, $y, 210, $data['generated']);
            self::lines($pdf, 40, $y, 515, 200, 'Évolution par jour (%)', $data['trend']['labels'], [
                ['Efficience moyenne', self::NAVY, $data['trend']['efficiency'], false],
                ['Objectif moyen', self::APRICOT, $data['trend']['objective'], true],
            ]);
        }

        return $pdf->output();
    }

    /**
     * @param  array<int, array{date: string, team: string, refs: string, efficiency: float, objective: float, above: bool}>  $rows
     */
    public static function history(array $rows, string $subtitle, string $generated): string
    {
        $pdf = new SimplePdf();
        self::page($pdf, $generated);

        $y = 40.0;
        $pdf->text(40, $y, 'Efficience LEONI : historique des calculs', 16, true, self::NAVY);
        $y += 20;
        $pdf->text(40, $y, $subtitle . ' · ' . count($rows) . ' calcul(s)', 9, false, self::GREY);
        $y += 22;
        $y = self::historyHeader($pdf, $y);

        foreach ($rows as $i => $row) {
            if ($y + 14 > self::BOTTOM) {
                self::page($pdf, $generated);
                $y = self::historyHeader($pdf, 40.0);
            }

            if ($i % 2 === 0) {
                $pdf->rect(40, $y, 515, 13, self::LIGHT);
            }

            $pdf->text(44, $y + 9, $row['date'], 7);
            $pdf->text(134, $y + 9, self::shorten($row['team'], 18), 7);
            $pdf->text(244, $y + 9, self::shorten($row['refs'], 26), 7);
            $pdf->text(414, $y + 9, self::num($row['efficiency']), 7, false, '000000', 'right');
            $pdf->text(470, $y + 9, self::num($row['objective']), 7, false, '000000', 'right');
            $pdf->text(478, $y + 9, $row['above'] ? 'Atteint' : 'Non atteint', 7, true, $row['above'] ? self::GREEN : self::RED);
            $y += 13;
        }

        return $pdf->output();
    }

    private static function historyHeader(SimplePdf $pdf, float $y): float
    {
        $pdf->rect(40, $y, 515, 16, self::NAVY);

        foreach ([[44, 'Date', 'left'], [134, 'Équipe', 'left'], [244, 'Référence(s)', 'left'], [414, 'Efficience', 'right'], [470, 'Objectif', 'right'], [478, 'Statut', 'left']] as [$x, $label, $align]) {
            $pdf->text($x, $y + 11, $label, 7, true, 'FFFFFF', $align);
        }

        return $y + 16;
    }

    private static function page(SimplePdf $pdf, string $generated): void
    {
        $pdf->newPage();
        $pdf->text(40, 822, 'Généré le ' . $generated . '   ·   Page ' . $pdf->pageCount(), 7, false, self::GREY);
    }

    private static function ensure(SimplePdf $pdf, float $y, float $needed, string $generated): float
    {
        if ($y + $needed <= self::BOTTOM) {
            return $y;
        }

        self::page($pdf, $generated);

        return 50.0;
    }

    private static function formatValue(?float $value, string $unit): string
    {
        if ($value === null) {
            return '-';
        }

        return $unit === 'percent' ? self::num($value) . ' %' : (string) (int) $value;
    }

    private static function num(float $value): string
    {
        return number_format($value, 2, ',', '');
    }

    private static function shorten(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<int, array{0: string, 1: string, 2: array}>  $series  nom, couleur, valeurs
     */
    private static function bars(SimplePdf $pdf, float $x, float $y, float $w, float $h, string $title, array $labels, array $series): void
    {
        $pdf->text($x, $y + 10, $title, 10, true, self::NAVY);

        $px = $x + 36;
        $py = $y + 30;
        $pw = $w - 46;
        $ph = $h - 70;

        $values = [0.0];

        foreach ($series as $s) {
            foreach ($s[2] as $v) {
                $values[] = (float) $v;
            }
        }

        $top = max(10.0, ceil(max($values) / 10) * 10);

        for ($t = 0; $t <= 5; $t++) {
            $gy = $py + $ph - $ph * $t / 5;
            $pdf->line($px, $gy, $px + $pw, $gy, self::GRID, 0.5);
            $pdf->text($px - 6, $gy + 3, self::num($top * $t / 5), 7, false, self::GREY, 'right');
        }

        $group = $pw / max(count($labels), 1);
        $bar = min(28.0, $group * 0.32);

        foreach ($labels as $i => $label) {
            $gx = $px + $i * $group;

            foreach ($series as $s => $serie) {
                $v = $serie[2][$i] ?? null;

                if ($v === null) {
                    continue;
                }

                $hBar = $ph * min((float) $v, $top) / $top;
                $pdf->rect($gx + $group * 0.18 + $s * ($bar + 2), $py + $ph - $hBar, $bar, $hBar, $serie[1]);
            }

            $pdf->text($gx + $group / 2, $py + $ph + 12, self::shorten((string) $label, 14), 7, false, self::GREY, 'center');
        }

        foreach ($series as $s => $serie) {
            $lx = $x + 36 + $s * 150;
            $pdf->rect($lx, $y + $h - 10, 8, 8, $serie[1]);
            $pdf->text($lx + 12, $y + $h - 3, $serie[0], 8, false, self::GREY);
        }
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<int, array{0: string, 1: string, 2: array, 3: bool}>  $series  nom, couleur, valeurs, pointillé
     */
    private static function lines(SimplePdf $pdf, float $x, float $y, float $w, float $h, string $title, array $labels, array $series): void
    {
        $pdf->text($x, $y + 10, $title, 10, true, self::NAVY);

        $px = $x + 36;
        $py = $y + 30;
        $pw = $w - 46;
        $ph = $h - 70;

        $all = [];

        foreach ($series as $s) {
            foreach ($s[2] as $v) {
                if ($v !== null) {
                    $all[] = (float) $v;
                }
            }
        }

        $lo = $all !== [] ? max(0.0, floor(min($all) / 10) * 10 - 10) : 0.0;
        $hi = $all !== [] ? max($lo + 10, ceil(max($all) / 10) * 10 + 5) : 100.0;

        for ($t = 0; $t <= 4; $t++) {
            $gy = $py + $ph - $ph * $t / 4;
            $pdf->line($px, $gy, $px + $pw, $gy, self::GRID, 0.5);
            $pdf->text($px - 6, $gy + 3, self::num($lo + ($hi - $lo) * $t / 4), 7, false, self::GREY, 'right');
        }

        $n = count($labels);
        $xAt = fn (int $i): float => $n <= 1 ? $px + $pw / 2 : $px + $i * $pw / ($n - 1);
        $yAt = fn (float $v): float => $py + $ph - $ph * ($v - $lo) / ($hi - $lo);
        $step = max(1, (int) ceil($n / 12));

        foreach ($labels as $i => $label) {
            if ($i % $step === 0) {
                $pdf->text($xAt($i), $py + $ph + 12, (string) $label, 7, false, self::GREY, 'center');
            }
        }

        foreach ($series as $s => $serie) {
            $points = [];

            foreach ($serie[2] as $i => $v) {
                if ($v !== null) {
                    $points[] = [$xAt($i), $yAt((float) $v)];
                }
            }

            $pdf->polyline($points, $serie[1], 1.6, $serie[3]);

            foreach ($points as [$dx, $dy]) {
                $pdf->rect($dx - 2, $dy - 2, 4, 4, $serie[1]);
            }

            $lx = $x + 36 + $s * 150;
            $pdf->rect($lx, $y + $h - 10, 8, 8, $serie[1]);
            $pdf->text($lx + 12, $y + $h - 3, $serie[0], 8, false, self::GREY);
        }
    }
}
