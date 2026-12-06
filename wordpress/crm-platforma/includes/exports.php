<?php
/**
 * Izvoz u Excel (XLSX, bez spoljnih biblioteka) i PDF (tFPDF, UTF-8).
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/** Tekst koji bi Excel protumačio kao formulu dobija apostrof ispred. */
function excel_safe(mixed $value): mixed
{
    return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

function xml(string $text): string
{
    return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function column_letter(int $index): string
{
    $letters = '';
    for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
        $letters = chr(65 + ($n - 1) % 26) . $letters;
    }
    return $letters;
}

/**
 * Jedan radni list. $rows: niz redova, red je niz vrednosti; $bold: indeksi
 * redova koji se ispisuju podebljano.
 */
function build_xlsx(array $rows, array $bold = [], array $widths = []): string
{
    if (!class_exists('ZipArchive')) {
        throw invalid(__('Server nema PHP proširenje „zip“, potrebno za Excel izvoz. Obratite se hostingu.', 'crm-platforma'));
    }
    $sheet = '';
    foreach ($rows as $r => $values) {
        $cells = '';
        foreach (array_values($values) as $c => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $ref = column_letter($c) . ($r + 1);
            $style = in_array($r, $bold, true) ? ' s="1"' : '';
            $cells .= is_int($value) || is_float($value)
                ? "<c r=\"$ref\"$style><v>$value</v></c>"
                : "<c r=\"$ref\"$style t=\"inlineStr\"><is><t xml:space=\"preserve\">" . xml((string) excel_safe((string) $value)) . '</t></is></c>';
        }
        $sheet .= '<row r="' . ($r + 1) . "\">$cells</row>";
    }
    $cols = '';
    foreach ($widths as $i => $w) {
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"$w\" customWidth=\"1\"/>";
    }
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Izveštaj" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . ($cols ? "<cols>$cols</cols>" : '') . "<sheetData>$sheet</sheetData></worksheet>",
    ];
    $path = (string) tempnam(get_temp_dir(), 'crm-xlsx');
    $zip = new \ZipArchive();
    $zip->open($path, \ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    $data = (string) file_get_contents($path);
    @unlink($path);
    return $data;
}

function report_xlsx(array $report, array $meta): string
{
    $rows = [[$report['title']], [$meta['org']], [$meta['filters']], ['Generisano: ' . $meta['generated']], []];
    $header = count($rows);
    $rows[] = array_column($report['columns'], 'label');
    foreach ($report['rows'] as $r) {
        $rows[] = array_map(static fn($c) => $r[$c['key']] ?? null, $report['columns']);
    }
    $bold = [0, $header];
    if ($report['total']) {
        $bold[] = count($rows);
        $rows[] = array_map(static fn($c) => $report['total'][$c['key']] ?? null, $report['columns']);
    }
    if ($report['note']) {
        $rows[] = [];
        $rows[] = [$report['note']];
    }
    $widths = [];
    foreach ($report['columns'] as $i => $c) {
        $longest = max(mb_strlen($c['label']), ...array_map(static fn($r) => mb_strlen((string) ($r[$c['key']] ?? '')), $report['rows'] ?: [[]]));
        $widths[$i] = min(max($longest + 2, 12), 50);
    }
    return build_xlsx($rows, $bold, $widths);
}

function load_tfpdf(): void
{
    if (!class_exists('tFPDF')) {
        require_once CRM_PLATFORMA_DIR . 'vendor/tfpdf/font/unifont/ttfonts.php';
        require_once CRM_PLATFORMA_DIR . 'vendor/tfpdf/tfpdf.php';
    }
}

function report_pdf(array $report, array $meta): string
{
    if (!defined('_SYSTEM_TTFONTS')) {
        define('_SYSTEM_TTFONTS', CRM_PLATFORMA_DIR . 'vendor/tfpdf/font/unifont/');
    }
    if (!defined('FPDF_FONTPATH')) {
        define('FPDF_FONTPATH', CRM_PLATFORMA_DIR . 'vendor/tfpdf/font/');
    }
    load_tfpdf();
    $wide = count($report['columns']) > 4;
    $pdf = new \tFPDF($wide ? 'L' : 'P', 'mm', 'A4');
    $pdf->SetMargins(14, 14, 14);
    $pdf->SetAutoPageBreak(true, 14);
    $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
    $pdf->AddPage();
    $width = $pdf->GetPageWidth() - 28;
    $pdf->SetFont('DejaVu', '', 15);
    $pdf->MultiCell($width, 7, $report['title']);
    $pdf->SetFont('DejaVu', '', 9);
    $pdf->SetTextColor(85, 85, 85);
    foreach ([$meta['org'], $meta['filters'], 'Generisano: ' . $meta['generated']] as $line) {
        $pdf->MultiCell($width, 4.6, $line);
    }
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(3);

    // Prva kolona je šira; brojčane su uske i poravnate desno.
    $weights = array_map(static fn($c, $i) => !empty($c['numeric']) ? 1 : ($i === 0 ? 2.4 : 1.6), $report['columns'], array_keys($report['columns']));
    $sum = array_sum($weights);
    $widths = array_map(static fn($w) => $w / $sum * $width, $weights);
    $line = 4.6;
    $draw = static function (array $cells, bool $bold) use ($pdf, $widths, $report, $line) {
        $pdf->SetFont('DejaVu', '', $bold ? 9 : 8.5);
        $lines = 1;
        foreach ($cells as $i => $text) {
            $lines = max($lines, (int) ceil(max($pdf->GetStringWidth($text), 1) / max($widths[$i] - 3, 1)) + substr_count($text, "\n"));
        }
        $height = $lines * $line + 2;
        if ($pdf->GetY() + $height > $pdf->GetPageHeight() - 14) {
            $pdf->AddPage();
        }
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        if ($bold) {
            $pdf->SetFillColor(241, 243, 245);
            $pdf->Rect($x, $y, array_sum($widths), $height, 'F');
        }
        foreach ($cells as $i => $text) {
            $pdf->SetXY($x + array_sum(array_slice($widths, 0, $i)) + 1.5, $y + 1);
            $pdf->MultiCell($widths[$i] - 3, $line, $text, 0, !empty($report['columns'][$i]['numeric']) ? 'R' : 'L');
        }
        $pdf->SetDrawColor(217, 221, 226);
        $pdf->Line($x, $y + $height, $x + array_sum($widths), $y + $height);
        $pdf->SetXY($x, $y + $height);
    };
    $draw(array_column($report['columns'], 'label'), true);
    if (!$report['rows']) {
        $pdf->Ln(2);
        $pdf->SetFont('DejaVu', '', 9);
        $pdf->MultiCell($width, 5, 'Nema podataka za izabrane filtere.');
    }
    foreach ($report['rows'] as $r) {
        $draw(array_map(static fn($c) => (string) ($r[$c['key']] ?? ''), $report['columns']), false);
    }
    if ($report['total']) {
        $draw(array_map(static fn($c) => (string) ($report['total'][$c['key']] ?? ''), $report['columns']), true);
    }
    if ($report['note']) {
        $pdf->Ln(3);
        $pdf->SetFont('DejaVu', '', 8);
        $pdf->SetTextColor(85, 85, 85);
        $pdf->MultiCell($width, 4.2, $report['note']);
    }
    return $pdf->Output('S');
}
