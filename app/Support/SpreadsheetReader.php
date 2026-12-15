<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use RuntimeException;
use ZipArchive;

/**
 * Lit la première feuille d'un classeur .xlsx (chaînes partagées ou en ligne) ou un fichier .csv,
 * sans dépendance externe. Chaque ligne est un tableau indexé par colonne (0 = A) ; les lignes
 * vides sont conservées pour garder les numéros de ligne.
 */
class SpreadsheetReader
{
    private const RELATIONSHIPS_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @return array<int, array<int, string|float|null>> */
    public static function read(string $path, string $extension): array
    {
        return strtolower($extension) === 'csv' ? self::readCsv($path) : self::readXlsx($path);
    }

    /** @return array<int, array<int, string|null>> */
    private static function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rows = [];

        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($value) => $value === '' ? null : $value, $data);
        }

        fclose($handle);

        return $rows;
    }

    /** @return array<int, array<int, string|float|null>> */
    private static function readXlsx(string $path): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Fichier Excel illisible.');
        }

        try {
            $shared = self::sharedStrings($zip);
            $xml = $zip->getFromName(self::firstSheetPath($zip));

            if ($xml === false) {
                throw new RuntimeException('Feuille Excel introuvable.');
            }

            $dom = new DOMDocument();

            if (! $dom->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException('Feuille Excel invalide.');
            }

            $byNumber = [];

            foreach ($dom->getElementsByTagName('row') as $rowNode) {
                $cells = [];

                foreach ($rowNode->getElementsByTagName('c') as $cell) {
                    $cells[self::columnIndex($cell->getAttribute('r'))] = self::cellValue($cell, $shared);
                }

                $number = (int) $rowNode->getAttribute('r');
                $byNumber[$number > 0 ? $number - 1 : count($byNumber)] = $cells;
            }

            if ($byNumber === []) {
                return [];
            }

            $rows = [];

            for ($i = 0; $i <= max(array_keys($byNumber)); $i++) {
                $rows[$i] = $byNumber[$i] ?? [];
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /** @return array<int, string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $dom = new DOMDocument();
        $dom->loadXML($xml, LIBXML_NONET);

        $strings = [];

        foreach ($dom->getElementsByTagName('si') as $item) {
            $text = '';

            foreach ($item->getElementsByTagName('t') as $node) {
                $text .= $node->textContent;
            }

            $strings[] = $text;
        }

        return $strings;
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $relations = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $relations === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $book = new DOMDocument();
        $book->loadXML($workbook, LIBXML_NONET);
        $sheet = $book->getElementsByTagName('sheet')->item(0);
        $rid = $sheet instanceof DOMElement ? $sheet->getAttributeNS(self::RELATIONSHIPS_NS, 'id') : '';

        $rels = new DOMDocument();
        $rels->loadXML($relations, LIBXML_NONET);

        foreach ($rels->getElementsByTagName('Relationship') as $relation) {
            if ($relation->getAttribute('Id') === $rid) {
                $target = ltrim($relation->getAttribute('Target'), '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function columnIndex(string $reference): int
    {
        preg_match('/^[A-Z]+/', strtoupper($reference), $match);
        $index = 0;

        foreach (str_split($match[0] ?? 'A') as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /** @param array<int, string> $shared */
    private static function cellValue(DOMElement $cell, array $shared): string|float|null
    {
        $type = $cell->getAttribute('t');

        if ($type === 'inlineStr') {
            $text = '';

            foreach ($cell->getElementsByTagName('t') as $node) {
                $text .= $node->textContent;
            }

            return $text === '' ? null : $text;
        }

        $raw = $cell->getElementsByTagName('v')->item(0)?->textContent;

        if ($raw === null || $raw === '') {
            return null;
        }

        return match ($type) {
            's' => $shared[(int) $raw] ?? null,
            'str', 'e' => $raw,
            'b' => $raw === '1' ? 'VRAI' : 'FAUX',
            default => is_numeric($raw) ? (float) $raw : $raw,
        };
    }
}
