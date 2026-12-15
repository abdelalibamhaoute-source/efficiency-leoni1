<?php

namespace App\Support;

/**
 * Génère un PDF sans dépendance externe : texte (Helvetica, WinAnsi), lignes, rectangles et courbes.
 * Coordonnées en points, origine en haut à gauche, format A4 portrait (595 x 842).
 */
class SimplePdf
{
    private const HEIGHT = 842;

    /** @var array<int, string> flux de contenu, un par page */
    private array $streams = [];

    public function newPage(): void
    {
        $this->streams[] = '';
    }

    public function pageCount(): int
    {
        return count($this->streams);
    }

    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, string $color = '000000', string $align = 'left'): void
    {
        $encoded = self::encode($text);
        $width = strlen($encoded) * $size * ($bold ? 0.55 : 0.5);

        if ($align === 'right') {
            $x -= $width;
        } elseif ($align === 'center') {
            $x -= $width / 2;
        }

        $this->add(sprintf(
            'BT /%s %.2f Tf %s rg %.2f %.2f Td (%s) Tj ET',
            $bold ? 'F2' : 'F1',
            $size,
            self::color($color),
            $x,
            self::flip($y),
            self::escape($encoded)
        ));
    }

    public function rect(float $x, float $y, float $width, float $height, string $fill): void
    {
        $this->add(sprintf('%s rg %.2f %.2f %.2f %.2f re f', self::color($fill), $x, self::flip($y + $height), $width, $height));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '999999', float $width = 0.5): void
    {
        $this->add(sprintf('%s RG %.2f w %.2f %.2f m %.2f %.2f l S', self::color($color), $width, $x1, self::flip($y1), $x2, self::flip($y2)));
    }

    /** @param array<int, array{0: float, 1: float}> $points */
    public function polyline(array $points, string $color, float $width = 1.5, bool $dashed = false): void
    {
        if (count($points) < 2) {
            return;
        }

        $path = '';

        foreach ($points as $i => [$x, $y]) {
            $path .= sprintf('%.2f %.2f %s ', $x, self::flip($y), $i === 0 ? 'm' : 'l');
        }

        $this->add(sprintf(
            '%s RG %.2f w %s%sS [] 0 d',
            self::color($color),
            $width,
            $dashed ? '[4 3] 0 d ' : '',
            $path
        ));
    }

    public function output(): string
    {
        $pageCount = max(1, count($this->streams));
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $kids = [];

        for ($i = 0; $i < $pageCount; $i++) {
            $pageNo = 5 + 2 * $i;
            $contentNo = $pageNo + 1;
            $stream = $this->streams[$i] ?? '';
            $kids[] = "{$pageNo} 0 R";
            $objects[$pageNo] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
                . "/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentNo} 0 R >>";
            $objects[$contentNo] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count {$pageCount} >>";
        ksort($objects);

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($out);
            $out .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($out);
        $size = max(array_keys($objects)) + 1;
        $out .= "xref\n0 {$size}\n0000000000 65535 f \n";

        for ($n = 1; $n < $size; $n++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$n] ?? 0);
        }

        return $out . "trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function add(string $operators): void
    {
        $this->streams[count($this->streams) - 1] .= $operators . "\n";
    }

    private static function flip(float $y): float
    {
        return self::HEIGHT - $y;
    }

    private static function color(string $hex): string
    {
        return sprintf(
            '%.3f %.3f %.3f',
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255
        );
    }

    private static function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
