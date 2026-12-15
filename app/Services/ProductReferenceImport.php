<?php

namespace App\Services;

use App\Models\ProductReference;
use App\Support\SpreadsheetReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Import des références produit depuis un fichier Excel ou CSV : détection des colonnes
 * (par en-tête, sinon par contenu), validation ligne par ligne, aperçu, puis enregistrement.
 */
class ProductReferenceImport
{
    private const CODE_HEADERS = ['reference', 'ref', 'code', 'nom', 'designation', 'article', 'produit'];
    private const TIME_HEADERS = ['temps de gamme', 'temps gamme', 'gamme', 'tg', 'temps'];
    private const MAX_PREVIEW_ROWS = 2000;

    /** @return array{mapping: array<string, string>, method: string, summary: array<string, int>, rows: array<int, array<string, mixed>>, truncated: bool} */
    public function analyze(string $path, string $extension): array
    {
        $parsed = $this->parse($path, $extension);

        return [
            'mapping' => $parsed['mapping'],
            'method' => $parsed['method'],
            'summary' => $this->summary($parsed['items']),
            'rows' => array_slice($parsed['items'], 0, self::MAX_PREVIEW_ROWS),
            'truncated' => count($parsed['items']) > self::MAX_PREVIEW_ROWS,
        ];
    }

    /** @return array{summary: array<string, int>, applied: array{created: int, updated: int}} */
    public function commit(string $path, string $extension): array
    {
        $parsed = $this->parse($path, $extension);
        $applied = ['created' => 0, 'updated' => 0];

        DB::transaction(function () use ($parsed, &$applied) {
            foreach ($parsed['items'] as $item) {
                if ($item['status'] === 'create') {
                    ProductReference::create([
                        'code' => $item['code'],
                        'gamme_time' => $item['gamme_time'],
                        'is_active' => true,
                    ]);
                    $applied['created']++;
                } elseif ($item['status'] === 'update') {
                    ProductReference::query()
                        ->where('code', $item['code'])
                        ->update(['gamme_time' => $item['gamme_time']]);
                    $applied['updated']++;
                }
            }
        });

        return ['summary' => $this->summary($parsed['items']), 'applied' => $applied];
    }

    /** @return array{mapping: array<string, string>, method: string, items: array<int, array<string, mixed>>} */
    private function parse(string $path, string $extension): array
    {
        $sheet = SpreadsheetReader::read($path, $extension);
        [$headerIndex, $codeCol, $timeCol, $method] = $this->detect($sheet);

        if ($codeCol === null || $timeCol === null) {
            throw new RuntimeException('Colonnes introuvables : il faut une colonne « référence » et une colonne « temps de gamme ».');
        }

        $items = [];
        $seen = [];

        foreach (array_slice($sheet, $headerIndex + 1) as $index => $row) {
            $rawCode = $row[$codeCol] ?? null;
            $rawTime = $row[$timeCol] ?? null;

            if ($this->isBlank($rawCode) && $this->isBlank($rawTime)) {
                continue;
            }

            $code = $this->cleanCode($rawCode);
            $time = $this->toNumber($rawTime);
            $item = [
                'line' => $headerIndex + 2 + $index,
                'code' => $code,
                'gamme_time' => $time,
                'status' => 'valid',
                'message' => null,
            ];

            if ($code === '') {
                $item = $this->reject($item, 'Référence manquante');
            } elseif (mb_strlen($code) > 255) {
                $item = $this->reject($item, 'Référence trop longue (255 caractères maximum)');
            } elseif ($time === null) {
                $item = $this->reject($item, 'Temps de gamme invalide (nombre attendu)');
            } elseif ($time < 0.01 || $time > 999999.99) {
                $item = $this->reject($item, 'Temps de gamme hors limites (0,01 à 999 999,99)');
            } elseif (isset($seen[$code])) {
                $item = $this->reject($item, 'Référence en double dans le fichier (ligne ' . $seen[$code] . ')');
            } else {
                $seen[$code] = $item['line'];
            }

            $items[] = $item;
        }

        $codes = array_values(array_unique(array_column(
            array_filter($items, fn ($item) => $item['status'] === 'valid'),
            'code'
        )));

        $existing = $codes === []
            ? collect()
            : ProductReference::query()->whereIn('code', $codes)->get()->keyBy('code');

        foreach ($items as $i => $item) {
            if ($item['status'] !== 'valid') {
                continue;
            }

            $reference = $existing->get($item['code']);

            if ($reference === null) {
                $items[$i]['status'] = 'create';

                continue;
            }

            $items[$i]['status'] = round((float) $reference->gamme_time, 2) === round($item['gamme_time'], 2)
                ? 'unchanged'
                : 'update';
        }

        return [
            'mapping' => $this->mapping($sheet, $headerIndex, $codeCol, $timeCol, $method),
            'method' => $method,
            'items' => $items,
        ];
    }

    /** @return array{0: int, 1: int|null, 2: int|null, 3: string} ligne d'en-tête (-1 si aucune), colonne code, colonne temps, méthode */
    private function detect(array $sheet): array
    {
        foreach (array_slice($sheet, 0, 10) as $index => $row) {
            $codeCol = null;
            $timeCol = null;

            foreach ($row as $col => $value) {
                if (! is_string($value)) {
                    continue;
                }

                $normalized = $this->normalize($value);

                if ($codeCol === null && $this->matches($normalized, self::CODE_HEADERS)) {
                    $codeCol = $col;
                } elseif ($timeCol === null && $this->matches($normalized, self::TIME_HEADERS)) {
                    $timeCol = $col;
                }
            }

            if ($codeCol !== null && $timeCol !== null) {
                return [$index, $codeCol, $timeCol, 'en-tête'];
            }
        }

        [$codeCol, $timeCol] = $this->byContent($sheet);

        return [-1, $codeCol, $timeCol, 'contenu'];
    }

    /** @return array{0: int|null, 1: int|null} colonne texte (code) et colonne numérique (temps) */
    private function byContent(array $sheet): array
    {
        $text = [];
        $numbers = [];

        foreach ($sheet as $row) {
            foreach ($row as $col => $value) {
                if ($this->isBlank($value)) {
                    continue;
                }

                if ($this->toNumber($value) !== null) {
                    $numbers[$col] = ($numbers[$col] ?? 0) + 1;
                } elseif (is_string($value)) {
                    $text[$col] = ($text[$col] ?? 0) + 1;
                }
            }
        }

        $codeCol = $text === [] ? null : array_search(max($text), $text, true);
        $timeNumbers = array_diff_key($numbers, $codeCol === null ? [] : [$codeCol => true]);
        $timeCol = $timeNumbers === [] ? null : array_search(max($timeNumbers), $timeNumbers, true);

        return [$codeCol === false ? null : $codeCol, $timeCol === false ? null : $timeCol];
    }

    /** @return array<string, string> */
    private function mapping(array $sheet, int $headerIndex, int $codeCol, int $timeCol, string $method): array
    {
        if ($method === 'en-tête') {
            return [
                'code' => (string) ($sheet[$headerIndex][$codeCol] ?? ''),
                'gamme_time' => (string) ($sheet[$headerIndex][$timeCol] ?? ''),
            ];
        }

        return [
            'code' => 'colonne ' . $this->columnLetter($codeCol),
            'gamme_time' => 'colonne ' . $this->columnLetter($timeCol),
        ];
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function reject(array $item, string $message): array
    {
        $item['status'] = 'error';
        $item['message'] = $message;

        return $item;
    }

    /** @param array<int, array<string, mixed>> $items @return array<string, int> */
    private function summary(array $items): array
    {
        $summary = ['total' => count($items), 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($items as $item) {
            $summary[$item['status']]++;
        }

        return $summary;
    }

    private function normalize(string $value): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', Str::ascii($value)) ?? ''));
    }

    /** @param array<int, string> $keywords */
    private function matches(string $normalized, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if ($normalized === $keyword || (strlen($keyword) > 3 && str_contains($normalized, $keyword))) {
                return true;
            }
        }

        return false;
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function toNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $clean = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($value));
        $clean = str_replace(',', '.', $clean);

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function cleanCode(mixed $value): string
    {
        if (is_float($value) && floor($value) == $value) {
            return (string) (int) $value;
        }

        return trim(preg_replace('/\s+/u', ' ', (string) ($value ?? '')) ?? '');
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $number = $index + 1;

        while ($number > 0) {
            $letter = chr(65 + (($number - 1) % 26)) . $letter;
            $number = intdiv($number - 1, 26);
        }

        return $letter;
    }
}
