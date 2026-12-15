<?php

namespace App\Services\Reports;

use App\Models\Template;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Writer\Word2007;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    private const TC_BC_LT_11_CODES = [
        'DEPOSITS_SALE',
        'SALES_INVOICES',
        'TOTAL_REVENUE',
        'CANCELLED_INVOICES_PAYMENTS',
        'DAILY_FRONTDESK',
        'MANAGEMENT_REVENUE_STATISTICS',
        'NATIONALITY_STATISTICS',
        'ACCOMMODATION_REGISTER_DK14',
        'ACCOMMODATION_REPORT_DK13',
        'BOOKING_LOG_BY_TIME',
        'STARLET_ROOM_FORECAST',
        'SERVICE_REVENUE_DETAIL',
    ];

    public function __construct(private readonly ReportSpreadsheetExportService $spreadsheetExporter) {}

    public function download(string $format, Template $template, array $data, string $html, string $reportCode): Response|StreamedResponse
    {
        $fileBase = Str::lower($reportCode).'_'.now()->format('Ymd_His');
        $normalizedCode = strtoupper(trim($reportCode));
        $wordHtml = in_array($normalizedCode, self::TC_BC_LT_11_CODES, true) ? $html : '';

        return match ($format) {
            'pdf' => $this->pdf($template, $html, $fileBase, $normalizedCode),
            'xlsx' => $this->spreadsheet($template, $data, $html, $fileBase),
            'docx' => $this->word($template, $data, $fileBase, $wordHtml, $normalizedCode),
        };
    }

    private function pdf(Template $template, string $html, string $fileBase, string $reportCode = ''): Response
    {
        if (in_array($reportCode, self::TC_BC_LT_11_CODES, true)) {
            $html = $this->preparePdfHtmlForTcBcLt11($html, $reportCode);
        }

        if (substr_count($html, '<tr') > 400) {
            @ini_set('memory_limit', '1024M');
            @set_time_limit(120);
            $html = $this->splitLargeTablesForPdf($html);
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($this->paperName($template->page_size), $template->page_orientation === 'landscape' ? 'landscape' : 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$fileBase.'.pdf"',
        ]);
    }

    private function preparePdfHtmlForTcBcLt11(string $html, string $reportCode = ''): string
    {
        $normalized = preg_replace(
            '/font-family\s*:\s*[^;}"]*(?:Arial|Helvetica|Roboto)[^;}"]*/i',
            'font-family: "DejaVu Sans", sans-serif',
            $html
        ) ?? $html;

        if ($reportCode === 'TOTAL_REVENUE') {
            $normalized = $this->rasterizeSvgDataImagesForTotalRevenue($normalized);
        }

        $pdfCss = <<<'CSS'
<style id="tc-bc-lt-11-pdf-override">
body, body *, table, th, td, div, span, p, h1, h2, h3, b, strong {
    font-family: "DejaVu Sans", sans-serif !important;
}
.hotel-header, .report-header-grid {
    display: table !important;
    width: 100% !important;
    table-layout: fixed !important;
}
.hotel-header > div, .report-header-grid > div {
    display: table-cell !important;
    vertical-align: top !important;
}
.tr-meta, .tr-fees, .tr-legend {
    display: table !important;
}
.tr-legend tbody {
    display: table-row-group !important;
}
.tr-chart {
    display: block !important;
    text-align: center !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
}
.tr-chart-image {
    display: inline-block !important;
    vertical-align: middle !important;
    margin-right: 16px !important;
}
.tr-legend {
    display: inline-table !important;
    vertical-align: middle !important;
}
table {
    display: table !important;
    border-collapse: collapse !important;
}
thead {
    display: table-header-group;
}
tr {
    page-break-inside: avoid;
    break-inside: avoid;
}
.pms-group-header, .pms-subgroup-header {
    page-break-after: avoid;
    break-after: avoid;
}
</style>
CSS;

        if (str_contains($normalized, '</head>')) {
            return str_replace('</head>', $pdfCss."\n</head>", $normalized);
        }

        return $pdfCss.$normalized;
    }

    /**
     * Splits oversized HTML tables into smaller table chunks so DomPDF avoids OOM on 700+ row reports.
     */
    private function splitLargeTablesForPdf(string $html, int $chunkSize = 150): string
    {
        return (new ReportPdfTableChunker())->split($html, $chunkSize);
    }

    private function spreadsheet(Template $template, array $data, string $html, string $fileBase): StreamedResponse
    {
        if (trim($html) !== '') {
            try {
                return $this->spreadsheetExporter->download($template, $html, $fileBase);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $this->legacySpreadsheet($template, $data, $fileBase);
    }

    /**
     * Compatibility fallback for templates without rendered HTML or a legacy
     * malformed template. Existing Excel downloads remain available.
     */
    private function legacySpreadsheet(Template $template, array $data, string $fileBase): StreamedResponse
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');
        $sheet->getPageSetup()
            ->setOrientation($template->page_orientation === 'landscape' ? \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE : \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(match (strtoupper((string) $template->page_size)) {
                'A3' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A3,
                'A5' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A5,
                'LETTER' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_LETTER,
                'LEGAL' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_LEGAL,
                default => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4,
            });
        $sheet->getPageMargins()
            ->setTop(($template->margin_top ?? 10) / 25.4)
            ->setBottom(($template->margin_bottom ?? 10) / 25.4)
            ->setLeft(($template->margin_left ?? 10) / 25.4)
            ->setRight(($template->margin_right ?? 10) / 25.4);
        $sheet->setCellValue('A1', (string) ($data['report']['name'] ?? $template->name));
        $sheet->mergeCells('A1:Z1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $fields = $this->fields($data);
        $numericFields = [];
        foreach ($data['fields'] ?? [] as $definition) {
            if (! is_array($definition) || ! isset($definition['name'])) {
                continue;
            }
            if (in_array(strtolower((string) ($definition['type'] ?? '')), ['integer', 'int', 'decimal', 'numeric', 'float', 'double', 'number'], true)) {
                $numericFields[$definition['name']] = true;
            }
        }
        foreach ($fields as $index => $field) {
            $column = $index + 1;
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column).'3';
            $sheet->setCellValue($cell, $field);
            $sheet->getStyle($cell)->getFont()->setBold(true);
        }
        foreach ($data['rows'] ?? [] as $rowIndex => $row) {
            foreach ($fields as $columnIndex => $field) {
                $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 4);
                $value = $row[$field] ?? '';
                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValueExplicit($cell, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                } elseif (isset($numericFields[$field])
                    && preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.([0-9]{1,8}))?$/', (string) $value, $matches)
                    && strlen(preg_replace('/[^0-9]/', '', (string) $value) ?? '') <= 15) {
                    $sheet->setCellValueExplicit($cell, (float) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                    $decimals = strlen($matches[1] ?? '');
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0'.($decimals ? '.'.str_repeat('0', $decimals) : ''));
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
        }
        foreach (range(1, max(1, count($fields))) as $column) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, $fileBase.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function word(Template $template, array $data, string $fileBase, string $wordHtml, string $reportCode = ''): StreamedResponse
    {
        // Keep XML 1.0 text valid without pre-escaping or altering data keys.
        $xmlText = static fn ($value): string => preg_replace(
            '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            mb_scrub((string) $value, 'UTF-8')
        ) ?? '';
        $word = new PhpWord();
        $section = $word->addSection($this->wordPageSettings($template));
        $section->addText($xmlText($data['report']['name'] ?? $template->name), ['bold' => true, 'size' => 14], ['alignment' => 'center']);
        $section->addText($xmlText('Ngày xuất: '.($data['report']['generated_at'] ?? '')), ['size' => 9], ['alignment' => 'right']);

        $renderedHtml = $reportCode === 'NATIONALITY_STATISTICS'
            ? $this->appendNationalityWordTables($section, $wordHtml, $xmlText)
            : $this->appendTcBcLt11WordDocument($section, $wordHtml, $xmlText);

        if (! $renderedHtml) {
            $fields = $this->fields($data);
            $table = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 60]);
            $table->addRow();
            $labels = [];
            foreach ($data['fields'] ?? [] as $field) {
                if (is_array($field) && isset($field['name'])) {
                    $labels[$field['name']] = $field['label'] ?? $field['name'];
                }
            }
            foreach ($fields as $field) {
                $table->addCell()->addText($xmlText($labels[$field] ?? $field), ['bold' => true, 'size' => 8]);
            }
            foreach ($data['rows'] ?? [] as $row) {
                $table->addRow();
                foreach ($fields as $field) {
                    $table->addCell()->addText($xmlText($row[$field] ?? ''), ['size' => 8]);
                }
            }
        }

        return response()->streamDownload(function () use ($word) {
            $previousEscaping = \PhpOffice\PhpWord\Settings::isOutputEscapingEnabled();
            try {
                \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
                (new Word2007($word))->save('php://output');
            } finally {
                \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled($previousEscaping);
            }
        }, $fileBase.'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    private function appendTcBcLt11WordDocument(Section $section, string $html, callable $xmlText): bool
    {
        if (trim($html) === '') {
            return false;
        }

        $document = new DOMDocument();
        if (! $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return false;
        }

        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " period ") or contains(concat(" ", normalize-space(@class), " "), " tr-period ") or contains(concat(" ", normalize-space(@class), " "), " tr-window ") or contains(concat(" ", normalize-space(@class), " "), " srd-period ") or @id="deposits_sale_period"]') as $periodNode) {
            $periodText = trim(preg_replace('/\s+/u', ' ', $periodNode->textContent) ?? '');
            if ($periodText !== '') {
                $section->addText($xmlText($periodText), ['size' => 9], ['alignment' => 'center']);
            }
        }

        $tablesRendered = 0;
        $nodes = $xpath->query('//h2 | //*[@id="deposits_sale_allocation_title"] | //div[contains(concat(" ", normalize-space(@class), " "), " starlet-notes ")] | //div[contains(concat(" ", normalize-space(@class), " "), " tr-notes ")] | //div[contains(concat(" ", normalize-space(@class), " "), " tr-chart-image ")] | //table');
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            $classes = ' '.$node->getAttribute('class').' ';
            if (str_contains($classes, ' tr-chart-image ')) {
                $pngBinary = $this->extractTotalRevenuePiePngBinary($document->saveHTML($node) ?: '');
                if ($pngBinary !== null) {
                    $section->addTextBreak();
                    $section->addImage($pngBinary, ['width' => 135, 'height' => 135, 'alignment' => 'center']);
                }
                continue;
            }
            if ($tag === 'h2' || $node->getAttribute('id') === 'deposits_sale_allocation_title') {
                $heading = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
                if ($heading !== '') {
                    $section->addTextBreak();
                    $section->addText($xmlText($heading), ['bold' => true, 'size' => 11], ['alignment' => 'center']);
                }
                continue;
            }
            if (str_contains($classes, ' starlet-notes ') || str_contains($classes, ' tr-notes ')) {
                foreach ($xpath->query('./div | ./p', $node) as $lineNode) {
                    $lineText = trim(preg_replace('/\s+/u', ' ', $lineNode->textContent) ?? '');
                    if ($lineText !== '') {
                        $section->addText($xmlText($lineText), ['size' => 8]);
                    }
                }
                continue;
            }
            if (str_contains($classes, ' tr-meta ')
                || $xpath->query('ancestor::*[@id="deposits_sale_hotel_header"]', $node)->length > 0) {
                continue;
            }

            $rows = $xpath->query('./thead/tr | ./tbody/tr | ./tfoot/tr | ./tr', $node);
            if ($rows->length === 0) {
                continue;
            }

            if ($tablesRendered > 0) {
                $section->addTextBreak();
            }
            $tablesRendered++;

            $isSignatureTable = str_contains($classes, ' signature-grid ')
                || $xpath->query('ancestor::*[@id="deposits_sale_signatures"]', $node)->length > 0;
            $tableStyle = $isSignatureTable
                ? ['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 45]
                : ['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 45];
            $table = $section->addTable($tableStyle);
            $activeRowSpans = [];

            foreach ($rows as $rowNode) {
                if (! $rowNode instanceof DOMElement) {
                    continue;
                }
                $parentName = strtolower((string) $rowNode->parentNode?->nodeName);
                $rowClasses = ' '.$rowNode->getAttribute('class').' ';
                $isHeader = $parentName === 'thead';
                $isTotalOrGroup = $parentName === 'tfoot'
                    || str_contains($rowClasses, ' pms-group-header ')
                    || str_contains($rowClasses, ' pms-subgroup-header ')
                    || str_contains($rowClasses, ' pms-group-footer ')
                    || str_contains($rowClasses, ' pms-subgroup-footer ')
                    || str_contains($rowClasses, ' report-total-row ')
                    || str_contains($rowClasses, ' report-grand-total-row ')
                    || str_contains($rowClasses, ' tr-sum-row ')
                    || str_contains($rowClasses, ' tr-group-row ')
                    || str_contains($rowClasses, ' srd-total ')
                    || str_contains($rowClasses, ' deposit-total-row ')
                    || str_contains($rowClasses, ' allocation-total ')
                    || str_contains($rowClasses, ' allocation-total-row ')
                    || str_contains($rowClasses, ' day-subtotal-row ');

                $table->addRow(null, ['tblHeader' => $isHeader, 'cantSplit' => true]);
                $colIdx = 0;

                $consumeSpans = static function () use (&$colIdx, &$activeRowSpans, $table, $isHeader, $isTotalOrGroup, $isSignatureTable): void {
                    while (isset($activeRowSpans[$colIdx]) && $activeRowSpans[$colIdx]['left'] > 0) {
                        $spanWidth = $activeRowSpans[$colIdx]['span'];
                        $spanStyle = ['vMerge' => 'continue', 'gridSpan' => $spanWidth, 'valign' => 'center'];
                        if (! $isSignatureTable && ($isHeader || $isTotalOrGroup)) {
                            $spanStyle['bgColor'] = $isHeader ? 'D9DEEA' : 'F8FAFC';
                        }
                        $table->addCell(null, $spanStyle)->addText('');
                        $activeRowSpans[$colIdx]['left']--;
                        if ($activeRowSpans[$colIdx]['left'] === 0) {
                            unset($activeRowSpans[$colIdx]);
                        }
                        $colIdx += $spanWidth;
                    }
                };

                foreach ($rowNode->childNodes as $cell) {
                    if (! $cell instanceof DOMElement || ! in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                        continue;
                    }
                    $consumeSpans();

                    $colSpan = max(1, (int) $cell->getAttribute('colspan'));
                    $rowSpan = max(1, (int) $cell->getAttribute('rowspan'));
                    $cellClasses = ' '.$cell->getAttribute('class').' ';
                    $cellStyleAttr = strtolower($cell->getAttribute('style'));
                    $text = $xmlText(trim(preg_replace('/\s+/u', ' ', $cell->textContent) ?? ''));
                    $isNumber = $cell->getAttribute('data-pms-value-type') === 'number'
                        || str_contains($cellClasses, ' num ')
                        || str_contains($cellClasses, ' number ');

                    $cellStyle = ['gridSpan' => $colSpan, 'valign' => 'center'];
                    if ($rowSpan > 1) {
                        $cellStyle['vMerge'] = 'restart';
                        $activeRowSpans[$colIdx] = ['left' => $rowSpan - 1, 'span' => $colSpan];
                    }
                    if (! $isSignatureTable && ($isHeader || $isTotalOrGroup || str_contains($cellClasses, ' srd-group '))) {
                        $cellStyle['bgColor'] = $isHeader ? 'D9DEEA' : 'F8FAFC';
                    }

                    $alignment = 'left';
                    if ($isHeader || $isSignatureTable || str_contains($cellClasses, ' center ') || str_contains($cellStyleAttr, 'text-align: center')) {
                        $alignment = 'center';
                    } elseif ($isNumber || str_contains($cellClasses, ' right ') || str_contains($cellStyleAttr, 'text-align: right')) {
                        $alignment = 'right';
                    }

                    $bold = $isHeader || $isTotalOrGroup || $isSignatureTable
                        || str_contains($cellClasses, ' bold ')
                        || str_contains($cellClasses, ' subtotal ')
                        || str_contains($cellClasses, ' srd-group ');

                    $table->addCell(null, $cellStyle)->addText(
                        $text,
                        ['name' => 'Arial', 'size' => 8, 'bold' => $bold],
                        ['alignment' => $alignment]
                    );
                    $colIdx += $colSpan;
                }
                $consumeSpans();
            }
        }

        return $tablesRendered > 0;
    }

    private function appendNationalityWordTables(Section $section, string $html, callable $xmlText): bool
    {
        if ($html === '') {
            return false;
        }

        $document = new DOMDocument();
        if (! $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return false;
        }

        $xpath = new DOMXPath($document);
        $tables = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " nationality-table ")]');
        foreach ($tables as $index => $element) {
            if ($index > 0) {
                $section->addTextBreak();
            }
            $table = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 45]);
            foreach ($xpath->query('./thead/tr | ./tbody/tr | ./tfoot/tr | ./tr', $element) as $row) {
                $header = $row->parentNode->nodeName === 'thead';
                $total = $row->parentNode->nodeName === 'tfoot';
                $table->addRow(null, ['tblHeader' => $header, 'cantSplit' => true]);
                foreach ($row->childNodes as $cell) {
                    if (! $cell instanceof DOMElement || ! in_array($cell->tagName, ['td', 'th'], true)) {
                        continue;
                    }
                    $span = max(1, (int) $cell->getAttribute('colspan'));
                    $text = $xmlText(trim($cell->textContent));
                    $number = $cell->getAttribute('data-pms-value-type') === 'number';
                    $style = ['gridSpan' => $span, 'valign' => 'center'];
                    if ($header || $total) {
                        $style['bgColor'] = $header ? 'E2E8F0' : 'F8FAFC';
                    }
                    $alignment = $header ? 'center' : ($number ? 'right' : 'left');
                    $table->addCell(null, $style)->addText($text, ['name' => 'Arial', 'size' => 8, 'bold' => $header || $total], ['alignment' => $alignment]);
                }
            }
        }

        return $tables->length > 0;
    }

    /**
     * DomPDF ignores SVGs (both inline <svg> and data:image/svg+xml); convert TOTAL_REVENUE pies to GD PNGs.
     */
    private function rasterizeSvgDataImagesForTotalRevenue(string $html): string
    {
        $html = preg_replace_callback(
            '/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/i',
            function (array $matches): string {
                $svg = base64_decode($matches[1], true);
                $png = is_string($svg) ? $this->renderPieSvgToPng($svg) : null;

                return $png !== null ? 'data:image/png;base64,'.base64_encode($png) : $matches[0];
            },
            $html
        ) ?? $html;

        return preg_replace_callback(
            '/<svg\b[^>]*class="[^"]*total-revenue-pie[^"]*"[^>]*>.*?<\/svg>/is',
            function (array $matches): string {
                $png = $this->renderPieSvgToPng($matches[0]);
                if ($png === null) {
                    return $matches[0];
                }

                return '<img class="total-revenue-pie" width="180" height="180" alt="Cơ cấu doanh thu" src="data:image/png;base64,'.base64_encode($png).'">';
            },
            $html
        ) ?? $html;
    }

    private function extractTotalRevenuePiePngBinary(string $fragment): ?string
    {
        if (preg_match('/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/i', $fragment, $matches)) {
            $svg = base64_decode($matches[1], true);

            return is_string($svg) ? $this->renderPieSvgToPng($svg) : null;
        }
        if (preg_match('/<svg\b[^>]*class="[^"]*total-revenue-pie[^"]*"[^>]*>.*?<\/svg>/is', $fragment, $matches)) {
            return $this->renderPieSvgToPng($matches[0]);
        }
        if (preg_match('/data:image\/png;base64,([A-Za-z0-9+\/=]+)/i', $fragment, $matches)) {
            $png = base64_decode($matches[1], true);

            return is_string($png) ? $png : null;
        }

        return null;
    }

    private function renderPieSvgToPng(string $svg): ?string
    {
        if (! function_exists('imagecreatetruecolor') || ! str_contains($svg, 'total-revenue-pie')) {
            return null;
        }

        $size = 360;
        $target = 180;
        $cx = 180.0;
        $cy = 180.0;
        $r = 160.0;
        $canvas = imagecreatetruecolor($size, $size);
        if ($canvas === false) {
            return null;
        }
        $thumb = null;
        try {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);

            $allocateHex = static function ($img, string $hex): int {
                $clean = ltrim($hex, '#');
                if (strlen($clean) === 3) {
                    $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
                }
                $rgb = strlen($clean) === 6 ? array_map('hexdec', str_split($clean, 2)) : [229, 231, 235];

                return imagecolorallocate($img, (int) $rgb[0], (int) $rgb[1], (int) $rgb[2]);
            };

            $drawn = false;
            if (preg_match_all('/<path\b[^>]*d="M\s*([0-9.eE+-]+)\s+([0-9.eE+-]+)\s+L\s*([0-9.eE+-]+)\s+([0-9.eE+-]+)\s+A\s*[0-9.eE+-]+\s+[0-9.eE+-]+\s+0\s+([01])\s+1\s+([0-9.eE+-]+)\s+([0-9.eE+-]+)\s+Z"[^>]*fill="(#[0-9a-fA-F]{3,6})"/i', $svg, $paths, PREG_SET_ORDER)) {
                foreach ($paths as $path) {
                    $ocx = (float) $path[1];
                    $ocy = (float) $path[2];
                    $a1 = atan2((float) $path[4] - $ocy, (float) $path[3] - $ocx);
                    $a2 = atan2((float) $path[7] - $ocy, (float) $path[6] - $ocx);
                    $largeArc = (int) $path[5];
                    while ($a2 < $a1) {
                        $a2 += 2 * M_PI;
                    }
                    if ($largeArc === 1 && ($a2 - $a1) < M_PI) {
                        $a2 += 2 * M_PI;
                    }
                    $span = max(0.001, $a2 - $a1);
                    $steps = max(4, (int) ceil(rad2deg($span) / 2));
                    $points = [$cx, $cy];
                    for ($i = 0; $i <= $steps; $i++) {
                        $theta = $a1 + ($span * $i / $steps);
                        $points[] = $cx + $r * cos($theta);
                        $points[] = $cy + $r * sin($theta);
                    }
                    imagefilledpolygon($canvas, $points, $allocateHex($canvas, $path[8]));
                    imagepolygon($canvas, $points, $white);
                    $drawn = true;
                }
            } elseif (preg_match('/<circle\b[^>]*fill="(#[0-9a-fA-F]{3,6})"/i', $svg, $circle)) {
                imagefilledellipse($canvas, (int) $cx, (int) $cy, (int) ($r * 2), (int) ($r * 2), $allocateHex($canvas, $circle[1]));
                $drawn = true;
            }

            if (! $drawn) {
                return null;
            }

            $thumb = imagecreatetruecolor($target, $target);
            if ($thumb === false) {
                return null;
            }
            imagecopyresampled($thumb, $canvas, 0, 0, 0, 0, $target, $target, $size, $size);
            ob_start();
            imagepng($thumb);

            return ob_get_clean() ?: null;
        } finally {
            imagedestroy($canvas);
            if ($thumb !== null && $thumb !== false) {
                imagedestroy($thumb);
            }
        }
    }

    private function fields(array $data): array
    {
        return array_values(array_filter(array_map(fn ($field) => is_array($field) ? ($field['name'] ?? null) : $field, $data['fields'] ?? [])))
            ?: array_keys($data['rows'][0] ?? []);
    }

    private function paperName(?string $pageSize): string
    {
        return in_array(strtolower((string) $pageSize), ['a3', 'a4', 'a5', 'letter', 'legal'], true) ? strtolower((string) $pageSize) : 'a4';
    }

    private function wordPageSettings(Template $template): array
    {
        $dimensions = match (strtoupper((string) $template->page_size)) {
            'A3' => [297, 420], 'A5' => [148, 210], 'LETTER' => [215.9, 279.4], 'LEGAL' => [215.9, 355.6], default => [210, 297],
        };
        if ($template->page_orientation === 'landscape') $dimensions = array_reverse($dimensions);

        return [
            'pageSizeW' => Converter::cmToTwip($dimensions[0] / 10),
            'pageSizeH' => Converter::cmToTwip($dimensions[1] / 10),
            'marginTop' => Converter::cmToTwip(($template->margin_top ?? 10) / 10),
            'marginBottom' => Converter::cmToTwip(($template->margin_bottom ?? 10) / 10),
            'marginLeft' => Converter::cmToTwip(($template->margin_left ?? 10) / 10),
            'marginRight' => Converter::cmToTwip(($template->margin_right ?? 10) / 10),
        ];
    }
}
