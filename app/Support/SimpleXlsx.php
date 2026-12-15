<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Génère un classeur .xlsx sans dépendance externe : en-têtes en gras, cellules numériques
 * et graphiques natifs (courbes et colonnes).
 *
 * Une feuille est soit une liste de lignes, soit ['rows' => [...], 'charts' => [...]].
 * Un graphique : type (line|bar), title, categories (col, from, to), series (name, col),
 * anchor (colonne et ligne de début et de fin, à partir de 0). from et to sont des numéros de ligne Excel.
 */
class SimpleXlsx
{
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const CT_SHEET = 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml';
    private const CT_CHART = 'application/vnd.openxmlformats-officedocument.drawingml.chart+xml';
    private const CT_DRAWING = 'application/vnd.openxmlformats-officedocument.drawing+xml';
    private const XML_HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    /** Couleurs des séries : bleu LEONI, abricot LEONI, gris, vert. */
    private const PALETTE = ['002857', 'E79E6B', '5B6470', '2E7D32'];

    /**
     * @param  array<string, array<int, array<int, mixed>>|array{rows: array, charts?: array}>  $sheets
     */
    public static function make(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le fichier Excel.');
        }

        $overrides = [];
        $chartNo = 0;
        $sheetNo = 0;

        foreach ($sheets as $name => $sheet) {
            $sheetNo++;
            [$rows, $charts] = self::normalize($sheet);
            $chartFiles = [];

            foreach ($charts as $chart) {
                $chartNo++;
                $chartFiles[] = $chartNo;
                $zip->addFromString("xl/charts/chart{$chartNo}.xml", self::chart($chart, $rows, (string) $name));
                $overrides[] = ["/xl/charts/chart{$chartNo}.xml", self::CT_CHART];
            }

            $zip->addFromString("xl/worksheets/sheet{$sheetNo}.xml", self::sheet($rows, $charts !== []));
            $overrides[] = ["/xl/worksheets/sheet{$sheetNo}.xml", self::CT_SHEET];

            if ($charts !== []) {
                $zip->addFromString("xl/worksheets/_rels/sheet{$sheetNo}.xml.rels", self::relationships([
                    ['rId1', self::NS_REL . '/drawing', "../drawings/drawing{$sheetNo}.xml"],
                ]));
                $zip->addFromString("xl/drawings/drawing{$sheetNo}.xml", self::drawing($charts));
                $overrides[] = ["/xl/drawings/drawing{$sheetNo}.xml", self::CT_DRAWING];

                $drawingRels = [];

                foreach ($chartFiles as $j => $no) {
                    $drawingRels[] = ['rId' . ($j + 1), self::NS_REL . '/chart', "../charts/chart{$no}.xml"];
                }

                $zip->addFromString("xl/drawings/_rels/drawing{$sheetNo}.xml.rels", self::relationships($drawingRels));
            }
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes($overrides));
        $zip->addFromString('_rels/.rels', self::relationships([
            ['rId1', self::NS_REL . '/officeDocument', 'xl/workbook.xml'],
        ]));
        $zip->addFromString('xl/workbook.xml', self::workbook(array_map('strval', array_keys($sheets))));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels($sheetNo));
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->close();

        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    /** @return array{0: array, 1: array} lignes et graphiques */
    private static function normalize(array $sheet): array
    {
        if (array_is_list($sheet)) {
            return [$sheet, []];
        }

        return [$sheet['rows'] ?? [], $sheet['charts'] ?? []];
    }

    /** @return array<int, mixed> cellules d'une ligne (liste simple ou ['cells' => [...], 'bold' => bool]) */
    private static function cellsOf(array $row): array
    {
        return array_key_exists('cells', $row) ? array_values($row['cells']) : array_values($row);
    }

    private static function isBold(array $row, int $index): bool
    {
        return array_key_exists('cells', $row) ? (bool) ($row['bold'] ?? false) : $index === 0;
    }

    private static function cellAt(array $rows, int $index, int $col): mixed
    {
        return self::cellsOf($rows[$index] ?? [])[$col] ?? null;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function column(int $index): string
    {
        $name = '';
        $index++;

        while ($index > 0) {
            $name = chr(65 + (($index - 1) % 26)) . $name;
            $index = intdiv($index - 1, 26);
        }

        return $name;
    }

    private static function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }

    private static function cell(string $ref, mixed $value, bool $bold): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $style = $bold ? ' s="1"' : '';

        if (is_int($value) || is_float($value)) {
            return "<c r=\"{$ref}\"{$style}><v>" . self::number($value) . '</v></c>';
        }

        return "<c r=\"{$ref}\"{$style} t=\"inlineStr\"><is><t xml:space=\"preserve\">"
            . self::esc((string) $value) . '</t></is></c>';
    }

    private static function sheet(array $rows, bool $hasDrawing): string
    {
        $width = max([1, ...array_map(fn ($row) => count(self::cellsOf($row)), $rows)]);
        $data = '';

        foreach ($rows as $r => $row) {
            $cells = '';
            $bold = self::isBold($row, $r);

            foreach (self::cellsOf($row) as $c => $value) {
                $cells .= self::cell(self::column($c) . ($r + 1), $value, $bold);
            }

            $data .= '<row r="' . ($r + 1) . '">' . $cells . '</row>';
        }

        return self::XML_HEAD
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="' . self::NS_REL . '">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols><col min="1" max="' . $width . '" width="24" customWidth="1"/></cols>'
            . '<sheetData>' . $data . '</sheetData>'
            . ($hasDrawing ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';
    }

    private static function range(string $sheet, int $col, int $from, int $to): string
    {
        $c = self::column($col);

        return "'" . str_replace("'", "''", $sheet) . "'!" . '$' . $c . '$' . $from . ':' . '$' . $c . '$' . $to;
    }

    private static function chart(array $spec, array $rows, string $sheetName): string
    {
        $cat = $spec['categories'];
        $from = (int) $cat['from'];
        $to = (int) $cat['to'];
        $n = $to - $from + 1;

        $catPts = '';

        for ($i = 0; $i < $n; $i++) {
            $catPts .= '<c:pt idx="' . $i . '"><c:v>' . self::esc((string) (self::cellAt($rows, $from - 1 + $i, (int) $cat['col']) ?? '')) . '</c:v></c:pt>';
        }

        $categories = '<c:cat><c:strRef><c:f>' . self::range($sheetName, (int) $cat['col'], $from, $to) . '</c:f>'
            . '<c:strCache><c:ptCount val="' . $n . '"/>' . $catPts . '</c:strCache></c:strRef></c:cat>';

        $series = '';

        foreach ($spec['series'] as $i => $s) {
            $pts = '';

            for ($k = 0; $k < $n; $k++) {
                $v = self::cellAt($rows, $from - 1 + $k, (int) $s['col']);

                if (is_int($v) || is_float($v)) {
                    $pts .= '<c:pt idx="' . $k . '"><c:v>' . self::number($v) . '</c:v></c:pt>';
                }
            }

            $color = self::PALETTE[$i % count(self::PALETTE)];
            $look = $spec['type'] === 'line'
                ? '<c:spPr><a:ln w="28575" cap="rnd"><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill>'
                    . ($i > 0 ? '<a:prstDash val="dash"/>' : '') . '<a:round/></a:ln></c:spPr>'
                    . '<c:marker><c:symbol val="circle"/><c:size val="6"/><c:spPr><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill></c:spPr></c:marker>'
                : '<c:spPr><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill></c:spPr>';

            $series .= '<c:ser><c:idx val="' . $i . '"/><c:order val="' . $i . '"/>'
                . '<c:tx><c:v>' . self::esc((string) $s['name']) . '</c:v></c:tx>'
                . $look
                . $categories
                . '<c:val><c:numRef><c:f>' . self::range($sheetName, (int) $s['col'], $from, $to) . '</c:f>'
                . '<c:numCache><c:formatCode>General</c:formatCode><c:ptCount val="' . $n . '"/>' . $pts . '</c:numCache></c:numRef></c:val>'
                . ($spec['type'] === 'line' ? '<c:smooth val="0"/>' : '')
                . '</c:ser>';
        }

        $plot = $spec['type'] === 'bar'
            ? '<c:barChart><c:barDir val="col"/><c:grouping val="clustered"/><c:varyColors val="0"/>' . $series
                . '<c:gapWidth val="150"/><c:axId val="500001"/><c:axId val="500002"/></c:barChart>'
            : '<c:lineChart><c:grouping val="standard"/><c:varyColors val="0"/>' . $series
                . '<c:marker val="1"/><c:axId val="500001"/><c:axId val="500002"/></c:lineChart>';

        $axes = '<c:catAx><c:axId val="500001"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/>'
            . '<c:axPos val="b"/><c:numFmt formatCode="General" sourceLinked="1"/><c:majorTickMark val="out"/>'
            . '<c:minorTickMark val="none"/><c:tickLblPos val="low"/><c:crossAx val="500002"/><c:crosses val="autoZero"/>'
            . '<c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/><c:noMultiLvlLbl val="0"/></c:catAx>'
            . '<c:valAx><c:axId val="500002"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/>'
            . '<c:axPos val="l"/><c:majorGridlines/><c:numFmt formatCode="General" sourceLinked="1"/>'
            . '<c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            . '<c:crossAx val="500001"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>';

        return self::XML_HEAD
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="' . self::NS_REL . '">'
            . '<c:roundedCorners val="0"/>'
            . '<c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:r><a:t>' . self::esc((string) $spec['title'])
            . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            . '<c:autoTitleDeleted val="0"/>'
            . '<c:plotArea><c:layout/>' . $plot . $axes . '</c:plotArea>'
            . '<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend>'
            . '<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/>'
            . '</c:chart></c:chartSpace>';
    }

    private static function drawing(array $charts): string
    {
        $anchors = '';

        foreach (array_values($charts) as $j => $chart) {
            [$c1, $r1, $c2, $r2] = $chart['anchor'];

            $anchors .= '<xdr:twoCellAnchor>'
                . '<xdr:from><xdr:col>' . $c1 . '</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $r1 . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
                . '<xdr:to><xdr:col>' . $c2 . '</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $r2 . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="' . ($j + 2) . '" name="Graphique ' . ($j + 1) . '"/>'
                . '<xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
                . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
                . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
                . '<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="rId' . ($j + 1) . '"/>'
                . '</a:graphicData></a:graphic></xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor>';
        }

        return self::XML_HEAD
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="' . self::NS_REL . '">'
            . $anchors . '</xdr:wsDr>';
    }

    /** @param  array<int, array{0: string, 1: string, 2: string}>  $items  identifiant, type, cible */
    private static function relationships(array $items): string
    {
        $rels = '';

        foreach ($items as [$id, $type, $target]) {
            $rels .= '<Relationship Id="' . $id . '" Type="' . $type . '" Target="' . self::esc($target) . '"/>';
        }

        return self::XML_HEAD
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
    }

    private static function workbook(array $names): string
    {
        $sheets = '';

        foreach (array_values($names) as $i => $name) {
            $sheets .= '<sheet name="' . self::esc($name) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }

        return self::XML_HEAD
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="' . self::NS_REL . '">'
            . '<sheets>' . $sheets . '</sheets></workbook>';
    }

    private static function workbookRels(int $count): string
    {
        $items = [];

        for ($i = 1; $i <= $count; $i++) {
            $items[] = ['rId' . $i, self::NS_REL . '/worksheet', "worksheets/sheet{$i}.xml"];
        }

        $items[] = ['rId' . ($count + 1), self::NS_REL . '/styles', 'styles.xml'];

        return self::relationships($items);
    }

    /** @param  array<int, array{0: string, 1: string}>  $overrides  chemin de la pièce, type */
    private static function contentTypes(array $overrides): string
    {
        $parts = '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

        foreach ($overrides as [$part, $type]) {
            $parts .= '<Override PartName="' . $part . '" ContentType="' . $type . '"/>';
        }

        return self::XML_HEAD
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' . $parts . '</Types>';
    }

    private static function styles(): string
    {
        return self::XML_HEAD
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
