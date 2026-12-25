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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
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
            'xlsx' => $normalizedCode === 'SALESPERSON_REVENUE_SUMMARY'
                ? $this->exportSalespersonTwoSheetXlsx($template, $data, $fileBase)
                : $this->spreadsheet($template, $data, $html, $fileBase),
            'docx' => $this->word($template, $data, $fileBase, $wordHtml, $normalizedCode),
        };
    }

    private function pdf(Template $template, string $html, string $fileBase, string $reportCode = ''): Response
    {
        $html = $this->preparePdfHtml($html, $reportCode);

        if (substr_count($html, '<tr') > ReportPdfTableChunker::DEFAULT_THRESHOLD) {
            @ini_set('memory_limit', '1024M');
            @set_time_limit(120);
            $html = $this->splitLargeTablesForPdf($html);
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('defaultMediaType', 'print');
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
        return $this->preparePdfHtml($html, $reportCode);
    }

    private function preparePdfHtml(string $html, string $reportCode = ''): string
    {
        $normalized = preg_replace(
            '/font-family\s*:\s*[^;}"]*(?:Arial|Helvetica|Roboto|Times New Roman|Times|Tahoma|Calibri|Verdana|Segoe UI)[^;}"]*/i',
            'font-family: "DejaVu Sans", sans-serif',
            $html
        ) ?? $html;

        // DomPDF cannot parse CSS calc() widths (e.g., Designer logo wrappers with width: calc(100% - 20px)).
        $normalized = preg_replace('/(?<![-\w])width\s*:\s*calc\([^;}"\']+\)/i', 'width: auto', $normalized) ?? $normalized;

        if (stripos($normalized, 'data:image/svg+xml') !== false || stripos($normalized, '<svg') !== false) {
            $normalized = $this->rasterizeSvgImagesForPdf($normalized);
        }

        $normalized = $this->normalizePdfDomLayouts($normalized);

        $pdfCss = <<<'CSS'
<style id="pms-pdf-override">
html, body {
    margin: 0 !important;
    padding: 0 !important;
    width: auto !important;
    max-width: none !important;
}
body, body *, table, th, td, div, span, p, h1, h2, h3, b, strong {
    font-family: "DejaVu Sans", sans-serif !important;
}
.hotel-header, .report-header-grid, .hotel-header-band, .report-header, .weekly-room-report-header, .tr-header {
    display: table !important;
    width: 100% !important;
    table-layout: fixed !important;
}
.hotel-header > div, .report-header-grid > div, .hotel-header-band > div, .report-header > div, .weekly-room-report-header > div, .tr-header > div {
    display: table-cell !important;
    vertical-align: top !important;
}
.report-header.pms-pdf-block-wrapper {
    display: block !important;
    width: auto !important;
}
.report-header.pms-pdf-block-wrapper > div {
    display: block !important;
}
.report-header.pms-pdf-block-wrapper > .hotel-header {
    display: table !important;
    width: 100% !important;
    table-layout: fixed !important;
}
.booking-grid {
    display: table !important;
    width: 100% !important;
    table-layout: fixed !important;
}
.booking-grid > div {
    display: table-cell !important;
    vertical-align: top !important;
}
.booking-grid b, .booking-grid span {
    display: block !important;
}
.signatures, .footer-signatures, .signature-grid, .report-signatures, .cashier-shift-signatures {
    display: table !important;
    width: 100% !important;
    table-layout: fixed !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
}
.signatures > span, .signatures > div,
.footer-signatures > div, .footer-signatures > span,
.signature-grid > div, .signature-grid > span,
.report-signatures > div, .report-signatures > span,
.cashier-shift-signatures > div, .cashier-shift-signatures > span {
    display: table-cell !important;
    text-align: center !important;
    vertical-align: top !important;
    width: auto !important;
}
.cashier-shift-filter-summary {
    display: block !important;
    text-align: center !important;
}
.cashier-shift-filter-summary > span {
    display: inline-block !important;
    margin: 0 10px !important;
}
.cashier-shift-allocation {
    display: block !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
}
.tr-summary {
    display: table !important;
    width: 100% !important;
    table-layout: fixed !important;
}
.tr-summary > div {
    display: table-cell !important;
    vertical-align: top !important;
}
.pms-pdf-table-cell-wrap > table.tr-fees {
    width: 100% !important;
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
.tr-chart[data-pms-page-before="1"] {
    page-break-before: always !important;
    break-before: page !important;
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
table.pms-pdf-chunk-continuation {
    margin-top: 0 !important;
    margin-bottom: 0 !important;
}
thead {
    display: table-header-group;
}
tr {
    page-break-inside: avoid;
    break-inside: avoid;
}
.pms-group-header, .pms-subgroup-header, .pms-subsubgroup-header, .pms-subsubgroup-note,
tr[data-pms-row-role="group-header"], tr[data-pms-row-role="subgroup-header"], tr[data-pms-row-role="subsubgroup-header"], tr[data-pms-row-role="subsubgroup-note"] {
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
     * Converts DomPDF-incompatible inline flex containers, disambiguates full-band `.report-header`
     * wrappers, and wraps direct child tables inside flex summaries so CSS table-cell layout stays intact.
     */
    private function normalizePdfDomLayouts(string $html): string
    {
        if (! preg_match('/display\s*:\s*(?:inline-)?flex|report-header|tr-summary|tr-header/i', $html)) {
            return $html;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded) {
            return $html;
        }

        $xpath = new DOMXPath($document);
        $changed = false;

        // 1. Disambiguate band-wrapper `.report-header` (containing `.hotel-header`, h1, hr, p, or table)
        //    from 2-column flex `.report-header` (direct children `.hotel-logo` + `.hotel-information`).
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " report-header ")]') as $headerNode) {
            if (! $headerNode instanceof DOMElement) {
                continue;
            }
            $isBandWrapper = false;
            foreach ($headerNode->childNodes as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }
                $childTag = strtolower($child->tagName);
                $childClasses = ' '.trim($child->getAttribute('class')).' ';
                if (in_array($childTag, ['h1', 'h2', 'h3', 'hr', 'p', 'table'], true) || str_contains($childClasses, ' hotel-header ')) {
                    $isBandWrapper = true;
                    break;
                }
            }
            if ($isBandWrapper) {
                $this->appendDomClass($headerNode, 'pms-pdf-block-wrapper');
                $changed = true;
            }
        }

        // 2. Wrap direct child `<table>` elements inside `.tr-summary` / `.tr-header` in a `<div>`
        //    so converting the container to `display: table` never turns `<table>` into `display: table-cell`.
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " tr-summary ") or contains(concat(" ", normalize-space(@class), " "), " tr-header ")]') as $flexBox) {
            if (! $flexBox instanceof DOMElement) {
                continue;
            }
            foreach (iterator_to_array($flexBox->childNodes) as $child) {
                if (! $child instanceof DOMElement || strtolower($child->tagName) !== 'table') {
                    continue;
                }
                $wrapper = $document->createElement('div');
                $wrapper->setAttribute('class', 'pms-pdf-table-cell-wrap');
                $childClasses = ' '.trim($child->getAttribute('class')).' ';
                if (str_contains($childClasses, ' tr-fees ')) {
                    $wrapper->setAttribute('style', 'width: 24%;');
                }
                $flexBox->insertBefore($wrapper, $child);
                $wrapper->appendChild($child);
                $changed = true;
            }
        }

        // 3. Convert horizontal inline-flex containers (e.g., 2-col header wrappers & inline signature rows)
        //    to DomPDF-safe `display: table` with `display: table-cell` children.
        foreach ($xpath->query('//*[@style]') as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($element->tagName);
            if (! in_array($tag, ['div', 'section', 'header', 'footer'], true)) {
                continue;
            }
            $style = $element->getAttribute('style');
            if (! preg_match('/\bdisplay\s*:\s*(?:inline-)?flex\b/i', $style)) {
                continue;
            }
            if (preg_match('/\bflex-direction\s*:\s*column/i', $style)) {
                continue;
            }

            $directChildren = [];
            foreach ($element->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $directChildren[] = $child;
                }
            }
            if (count($directChildren) < 2) {
                continue;
            }

            $newStyle = preg_replace('/\bdisplay\s*:\s*(?:inline-)?flex\b/i', 'display: table', $style) ?? $style;
            $newStyle = rtrim(trim($newStyle), ';');
            if (! preg_match('/\bwidth\s*:/i', $newStyle)) {
                $newStyle .= '; width: 100%';
            }
            if (! preg_match('/\btable-layout\s*:/i', $newStyle)) {
                $newStyle .= '; table-layout: fixed';
            }
            $element->setAttribute('style', $newStyle.';');
            $this->appendDomClass($element, 'pms-pdf-flex-table');

            foreach ($directChildren as $child) {
                if (strtolower($child->tagName) === 'table') {
                    $wrapper = $document->createElement('div');
                    $wrapper->setAttribute('class', 'pms-pdf-table-cell-wrap');
                    $wrapper->setAttribute('style', 'display: table-cell; vertical-align: top;');
                    $element->insertBefore($wrapper, $child);
                    $wrapper->appendChild($child);
                    continue;
                }
                $childStyle = rtrim(trim($child->getAttribute('style')), ';');
                $childStyle = preg_replace('/\bdisplay\s*:\s*[^;]+/i', '', $childStyle) ?? $childStyle;
                $childStyle = trim($childStyle, "; \t\n\r");
                $prefix = $childStyle !== '' ? $childStyle.'; ' : '';
                $child->setAttribute('style', $prefix.'display: table-cell; vertical-align: top;');
            }
            $changed = true;
        }

        if (! $changed) {
            return $html;
        }

        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $document->removeChild($node);
            }
        }

        return $document->saveHTML() ?: $html;
    }

    private function appendDomClass(DOMElement $element, string $className): void
    {
        $existing = trim($element->getAttribute('class'));
        $tokens = $existing === '' ? [] : preg_split('/\s+/', $existing);
        if (! is_array($tokens)) {
            $tokens = [];
        }
        if (! in_array($className, $tokens, true)) {
            $tokens[] = $className;
            $element->setAttribute('class', implode(' ', $tokens));
        }
    }

    /**
     * Safely rasterize SVG data URIs (both TOTAL_REVENUE pies and generic basic SVG shapes)
     * into PNG data URIs for DomPDF without throwing when GD is unavailable.
     */
    private function rasterizeSvgImagesForPdf(string $html): string
    {
        try {
            $html = $this->rasterizeSvgDataImagesForTotalRevenue($html);
        } catch (\Throwable) {
            // Keep original markup if pie rasterization fails.
        }

        if (! function_exists('imagecreatetruecolor')) {
            return $html;
        }

        try {
            $html = preg_replace_callback(
                '/data:image\/svg\+xml;(?:charset=[^;,]+;)?base64,([A-Za-z0-9+\/=%]+)/i',
                function (array $matches): string {
                    $svg = base64_decode(rawurldecode($matches[1]), true);
                    $png = is_string($svg) ? $this->renderBasicSvgToPng($svg) : null;

                    return $png !== null ? 'data:image/png;base64,'.base64_encode($png) : $matches[0];
                },
                $html
            ) ?? $html;

            $html = preg_replace_callback(
                '/data:image\/svg\+xml(?:;charset=[^;,]+)?(?:;utf8)?,([^"\'\)\s>]+)/i',
                function (array $matches): string {
                    if (stripos($matches[0], ';base64,') !== false) {
                        return $matches[0];
                    }
                    $svg = rawurldecode($matches[1]);
                    $png = $this->renderBasicSvgToPng($svg);

                    return $png !== null ? 'data:image/png;base64,'.base64_encode($png) : $matches[0];
                },
                $html
            ) ?? $html;
        } catch (\Throwable) {
            return $html;
        }

        return $html;
    }

    private function renderBasicSvgToPng(string $svg): ?string
    {
        if (! function_exists('imagecreatetruecolor') || stripos($svg, '<svg') === false) {
            return null;
        }

        $width = 180;
        $height = 180;
        if (preg_match('/viewBox="[\d.\s-]*\s+[\d.\s-]*\s+([\d.]+)\s+([\d.]+)"/i', $svg, $vb)) {
            $width = max(16, min(1200, (int) round((float) $vb[1])));
            $height = max(16, min(1200, (int) round((float) $vb[2])));
        } else {
            if (preg_match('/\bwidth="([\d.]+)/i', $svg, $wm)) {
                $width = max(16, min(1200, (int) round((float) $wm[1])));
            }
            if (preg_match('/\bheight="([\d.]+)/i', $svg, $hm)) {
                $height = max(16, min(1200, (int) round((float) $hm[1])));
            }
        }

        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return null;
        }

        try {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);

            $allocateHex = static function ($img, string $hex): int {
                $clean = ltrim(trim($hex), '#');
                if (strlen($clean) === 3) {
                    $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
                }
                $rgb = strlen($clean) === 6 ? array_map('hexdec', str_split($clean, 2)) : [100, 116, 139];

                return imagecolorallocate($img, (int) $rgb[0], (int) $rgb[1], (int) $rgb[2]);
            };

            $drawn = false;
            if (preg_match_all('/<rect\b([^>]*)\/?>/i', $svg, $rects)) {
                foreach ($rects[1] as $attrs) {
                    $x = preg_match('/\bx="([\d.-]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : 0;
                    $y = preg_match('/\by="([\d.-]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : 0;
                    $w = preg_match('/\bwidth="([\d.]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : $width;
                    $h = preg_match('/\bheight="([\d.]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : $height;
                    $fill = preg_match('/\bfill="(#[0-9a-fA-F]{3,6})"/i', $attrs, $m) ? $m[1] : null;
                    if ($fill !== null && $w > 0 && $h > 0) {
                        imagefilledrectangle($canvas, $x, $y, $x + $w, $y + $h, $allocateHex($canvas, $fill));
                        $drawn = true;
                    }
                }
            }
            if (preg_match_all('/<circle\b([^>]*)\/?>/i', $svg, $circles)) {
                foreach ($circles[1] as $attrs) {
                    $cx = preg_match('/\bcx="([\d.-]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : (int) ($width / 2);
                    $cy = preg_match('/\bcy="([\d.-]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : (int) ($height / 2);
                    $r = preg_match('/\br="([\d.]+)"/i', $attrs, $m) ? (int) round((float) $m[1]) : 0;
                    $fill = preg_match('/\bfill="(#[0-9a-fA-F]{3,6})"/i', $attrs, $m) ? $m[1] : null;
                    if ($fill !== null && $r > 0) {
                        imagefilledellipse($canvas, $cx, $cy, $r * 2, $r * 2, $allocateHex($canvas, $fill));
                        $drawn = true;
                    }
                }
            }

            if (! $drawn) {
                return null;
            }

            ob_start();
            imagepng($canvas);

            return ob_get_clean() ?: null;
        } finally {
            imagedestroy($canvas);
        }
    }

    /**
     * Splits oversized HTML tables into smaller table chunks so DomPDF avoids OOM on 300+ row reports.
     */
    private function splitLargeTablesForPdf(string $html, int $chunkSize = ReportPdfTableChunker::DEFAULT_CHUNK_SIZE): string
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

    private function exportSalespersonTwoSheetXlsx(Template $template, array $data, string $fileBase): StreamedResponse
    {
        $spreadsheet = $this->buildSalespersonTwoSheetWorkbook($template, $data);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileBase.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function buildSalespersonTwoSheetWorkbook(Template $template, array $data): Spreadsheet
    {
        $params = is_array($data['parameters'] ?? null) ? $data['parameters'] : [];
        $fromDate = $this->formatDisplayDate($params['p_from_date'] ?? '');
        $toDate = $this->formatDisplayDate($params['p_to_date'] ?? '');
        $filterMode = (string) ($params['p_filter_mode'] ?? '1');
        $modeLabel = in_array(strtolower($filterMode), ['2', 'stay', 'room_night'], true)
            ? 'Theo đêm phòng ở'
            : 'Theo ngày đến';
        $periodLine = sprintf('Từ ngày: %s - Đến ngày: %s | Chế độ lọc: %s', $fromDate, $toDate, $modeLabel);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Roboto')->setSize(10);

        // Sheet 1: Tổng hợp
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Tổng hợp');
        $this->populateSalespersonSummarySheet($summarySheet, $template, $data, $periodLine);

        // Sheet 2: Chi tiết
        $detailSheet = $spreadsheet->createSheet();
        $detailSheet->setTitle('Chi tiết');
        $this->populateSalespersonDetailSheet($detailSheet, $template, $data, $periodLine);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function populateSalespersonSummarySheet(Worksheet $sheet, Template $template, array $data, string $periodLine): void
    {
        $headers = [
            'Người Bán',
            'Đêm Phòng',
            'Phòng Miễn Phí',
            'Công Suất (%)',
            'Giá Phòng Trung Bình (Không FOC Và Giảm Giá)',
            'Giá Phòng Trung Bình',
            'Doanh Thu',
            'Doanh Thu Không Bao Gồm Thuế',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers)); // H

        $sheet->setCellValue('A1', 'BÁO CÁO DOANH THU THEO NGƯỜI BÁN');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValue('A2', $periodLine);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '334155']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(6);

        $headerRow = 4;
        foreach ($headers as $idx => $label) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$col}{$headerRow}", $label, DataType::TYPE_STRING);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
        $currentRow = $headerRow + 1;

        $sumRoomNights = 0.0;
        $sumFoc = 0.0;
        $sumTotalRev = 0.0;
        $sumRevWithoutTax = 0.0;
        $sumRoomRev = 0.0;
        $sumOriginalAmount = 0.0;
        $sumOccRate = 0.0;
        $weightedActualAdrNum = 0.0;
        $weightedRackAdrNum = 0.0;
        $weightedPaidNights = 0.0;
        $hasRoomRev = false;
        $hasOriginalAmount = false;
        $capacity = 0.0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $salesperson = trim((string) ($row['SalesPersonName'] ?? $row['SalesPersonCode'] ?? '')) ?: 'Chưa phân công';
            $rn = (float) ($row['RoomNights'] ?? 0);
            $foc = (float) ($row['FocRoomNights'] ?? 0);
            $hu = (float) ($row['HuRoomNights'] ?? 0);
            $paid = max(0.0, $rn - $foc - $hu);
            $occRate = (float) ($row['OccupancyRate'] ?? 0);
            $rackAdr = (float) ($row['RackADR'] ?? 0);
            $actualAdr = (float) ($row['ActualADR'] ?? 0);
            $totalRev = (float) ($row['TotalRevenue'] ?? 0);
            $revWithoutTax = (float) ($row['RevWithoutTax'] ?? $totalRev);

            $sumRoomNights += $rn;
            $sumFoc += $foc;
            $sumTotalRev += $totalRev;
            $sumRevWithoutTax += $revWithoutTax;
            $sumOccRate += $occRate;
            $weightedActualAdrNum += $actualAdr * $rn;
            $weightedRackAdrNum += $rackAdr * $paid;
            $weightedPaidNights += $paid;
            if (array_key_exists('RoomRevenue', $row)) {
                $hasRoomRev = true;
                $sumRoomRev += (float) ($row['RoomRevenue'] ?? 0);
            }
            if (array_key_exists('OriginalAmount', $row)) {
                $hasOriginalAmount = true;
                $sumOriginalAmount += (float) ($row['OriginalAmount'] ?? 0);
            }
            if ($capacity <= 0 && isset($row['RoomAvailable']) && is_numeric($row['RoomAvailable'])) {
                $capacity = (float) $row['RoomAvailable'];
            }

            $sheet->setCellValueExplicit("A{$currentRow}", $salesperson, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$currentRow}", $rn, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("C{$currentRow}", $foc, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("D{$currentRow}", $occRate / 100.0, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("E{$currentRow}", $rackAdr, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("F{$currentRow}", $actualAdr, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("G{$currentRow}", $totalRev, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("H{$currentRow}", $revWithoutTax, DataType::TYPE_NUMERIC);

            $sheet->getStyle("B{$currentRow}:C{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("D{$currentRow}")->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle("E{$currentRow}:H{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');

            $sheet->getStyle("A{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getRowDimension($currentRow)->setRowHeight(20);
            $currentRow++;
        }

        $totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];
        $totalRoomNights = array_key_exists('RoomNights', $totals) ? (float) $totals['RoomNights'] : $sumRoomNights;
        $totalFoc = array_key_exists('FocRoomNights', $totals) ? (float) $totals['FocRoomNights'] : $sumFoc;
        $totalOccRate = array_key_exists('OccupancyRate', $totals)
            ? (float) $totals['OccupancyRate']
            : ($capacity > 0 ? round(($sumRoomNights * 100.0) / $capacity, 2) : round($sumOccRate, 2));
        $totalRackAdr = array_key_exists('RackADR', $totals)
            ? (float) $totals['RackADR']
            : ($weightedPaidNights > 0
                ? round(($hasOriginalAmount ? $sumOriginalAmount : $weightedRackAdrNum) / $weightedPaidNights, 0)
                : 0.0);
        $totalActualAdr = array_key_exists('ActualADR', $totals)
            ? (float) $totals['ActualADR']
            : ($sumRoomNights > 0
                ? round(($hasRoomRev ? $sumRoomRev : $weightedActualAdrNum) / $sumRoomNights, 0)
                : 0.0);
        $totalRev = array_key_exists('TotalRevenue', $totals) ? (float) $totals['TotalRevenue'] : round($sumTotalRev, 0);
        $totalRevWithoutTax = array_key_exists('RevWithoutTax', $totals) ? (float) $totals['RevWithoutTax'] : round($sumRevWithoutTax, 0);

        $sheet->setCellValueExplicit("A{$currentRow}", 'Tổng cộng', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("B{$currentRow}", $totalRoomNights, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("C{$currentRow}", $totalFoc, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("D{$currentRow}", $totalOccRate / 100.0, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("E{$currentRow}", $totalRackAdr, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("F{$currentRow}", $totalActualAdr, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("G{$currentRow}", $totalRev, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("H{$currentRow}", $totalRevWithoutTax, DataType::TYPE_NUMERIC);

        $sheet->getStyle("B{$currentRow}:C{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("D{$currentRow}")->getNumberFormat()->setFormatCode('0.00%');
        $sheet->getStyle("E{$currentRow}:H{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');

        $sheet->getStyle("A{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($currentRow)->setRowHeight(22);

        $this->finalizeSalespersonSheetLayout($sheet, $template, count($headers), $currentRow);
    }

    private function populateSalespersonDetailSheet(Worksheet $sheet, Template $template, array $data, string $periodLine): void
    {
        $headers = [
            'Người Bán',
            'Mã ĐK',
            'Tên Đăng Ký',
            'Công Ty',
            'Phân Loại Khách',
            'Ngày Đến',
            'Ngày Đi',
            'Đêm Phòng',
            'Người Tạo',
            'Giá Phòng Trung Bình (Không FOC Và Giảm Giá)',
            'Giá Phòng Trung Bình',
            'Doanh Thu Phòng',
            'Doanh Thu F&B',
            'Doanh Thu Khác',
            'Doanh Thu',
            'Người Lớn',
            'Trẻ Em',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers)); // Q

        $sheet->setCellValue('A1', 'CHI TIẾT DOANH THU THEO NGƯỜI BÁN');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValue('A2', $periodLine);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '334155']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(6);

        $headerRow = 4;
        foreach ($headers as $idx => $label) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$col}{$headerRow}", $label, DataType::TYPE_STRING);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        $detailRows = is_array($data['detail_rows'] ?? null) ? $data['detail_rows'] : [];
        $currentRow = $headerRow + 1;

        $sumRoomNights = 0.0;
        $sumPaidNights = 0.0;
        $weightedRackNum = 0.0;
        $sumRoomRev = 0.0;
        $sumFbRev = 0.0;
        $sumOtherRev = 0.0;
        $sumTotalRev = 0.0;
        $sumAdults = 0.0;
        $sumChildren = 0.0;

        foreach ($detailRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $salesperson = trim((string) ($row['SalesPersonName'] ?? $row['SalesPersonCode'] ?? '')) ?: 'Chưa phân công';
            $bookingCode = (string) ($row['BookingCode'] ?? '');
            $bookingName = (string) ($row['BookingName'] ?? '');
            $companyName = (string) ($row['CompanyName'] ?? '');
            $marketSegment = (string) ($row['MarketSegment'] ?? '');
            $arrivalDate = $this->formatDisplayDate($row['ArrivalDate'] ?? '');
            $departureDate = $this->formatDisplayDate($row['DepartureDate'] ?? '');
            $rn = (float) ($row['RoomNights'] ?? 0);
            $foc = (float) ($row['FocRoomNights'] ?? 0);
            $hu = (float) ($row['HuRoomNights'] ?? 0);
            $paid = max(0.0, $rn - $foc - $hu);
            $creator = (string) ($row['UserCreatedName'] ?? $row['UserCreated'] ?? '');
            $arrOriginal = (float) ($row['ArrOriginal'] ?? $row['RackADR'] ?? 0);
            $arr = (float) ($row['Arr'] ?? $row['ActualADR'] ?? 0);
            $roomRev = (float) ($row['RoomRevenue'] ?? 0);
            $fbRev = (float) ($row['FbRevenue'] ?? 0);
            $otherRev = (float) ($row['OtherRevenue'] ?? 0);
            $totalRev = (float) ($row['TotalRevenue'] ?? 0);
            $adults = (float) ($row['Adults'] ?? 0);
            $children = (float) ($row['Children'] ?? 0);

            $sumRoomNights += $rn;
            $sumPaidNights += $paid;
            $weightedRackNum += $arrOriginal * $paid;
            $sumRoomRev += $roomRev;
            $sumFbRev += $fbRev;
            $sumOtherRev += $otherRev;
            $sumTotalRev += $totalRev;
            $sumAdults += $adults;
            $sumChildren += $children;

            $sheet->setCellValueExplicit("A{$currentRow}", $salesperson, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$currentRow}", $bookingCode, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$currentRow}", $bookingName, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$currentRow}", $companyName, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$currentRow}", $marketSegment, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$currentRow}", $arrivalDate, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$currentRow}", $departureDate, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("H{$currentRow}", $rn, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("I{$currentRow}", $creator, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("J{$currentRow}", $arrOriginal, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("K{$currentRow}", $arr, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("L{$currentRow}", $roomRev, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("M{$currentRow}", $fbRev, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("N{$currentRow}", $otherRev, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("O{$currentRow}", $totalRev, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("P{$currentRow}", $adults, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("Q{$currentRow}", $children, DataType::TYPE_NUMERIC);

            $sheet->getStyle("H{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("J{$currentRow}:Q{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');

            $sheet->getStyle("A{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C{$currentRow}:D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("E{$currentRow}:G{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("I{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("J{$currentRow}:Q{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getRowDimension($currentRow)->setRowHeight(20);
            $currentRow++;
        }

        $detailTotals = is_array($data['detail_totals'] ?? null) ? $data['detail_totals'] : [];
        $totalRackAdr = array_key_exists('RackADR', $detailTotals)
            ? (float) $detailTotals['RackADR']
            : ($sumPaidNights > 0 ? round($weightedRackNum / $sumPaidNights, 0) : 0.0);
        $totalActualAdr = array_key_exists('ActualADR', $detailTotals)
            ? (float) $detailTotals['ActualADR']
            : ($sumRoomNights > 0 ? round($sumRoomRev / $sumRoomNights, 0) : 0.0);

        $sheet->setCellValueExplicit("A{$currentRow}", 'Tổng cộng', DataType::TYPE_STRING);
        $sheet->mergeCells("A{$currentRow}:G{$currentRow}");
        $sheet->setCellValueExplicit("H{$currentRow}", $sumRoomNights, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("I{$currentRow}", '', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("J{$currentRow}", $totalRackAdr, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("K{$currentRow}", $totalActualAdr, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("L{$currentRow}", round($sumRoomRev, 0), DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("M{$currentRow}", round($sumFbRev, 0), DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("N{$currentRow}", round($sumOtherRev, 0), DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("O{$currentRow}", round($sumTotalRev, 0), DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("P{$currentRow}", $sumAdults, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit("Q{$currentRow}", $sumChildren, DataType::TYPE_NUMERIC);

        $sheet->getStyle("H{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("J{$currentRow}:Q{$currentRow}")->getNumberFormat()->setFormatCode('#,##0');

        $sheet->getStyle("A{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("J{$currentRow}:Q{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($currentRow)->setRowHeight(22);

        $this->finalizeSalespersonSheetLayout($sheet, $template, count($headers), $currentRow);
    }

    private function finalizeSalespersonSheetLayout(Worksheet $sheet, Template $template, int $columnCount, int $lastRow): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($columnCount);
        for ($colIdx = 1; $colIdx <= $columnCount; $colIdx++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colIdx))->setAutoSize(true);
        }

        $sheet->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setPrintArea("A1:{$lastCol}{$lastRow}");

        $sheet->getPageMargins()
            ->setTop(($template->margin_top ?? 10) / 25.4)
            ->setBottom(($template->margin_bottom ?? 10) / 25.4)
            ->setLeft(($template->margin_left ?? 10) / 25.4)
            ->setRight(($template->margin_right ?? 10) / 25.4);
    }

    private function formatDisplayDate(mixed $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $matches)) {
            return "{$matches[3]}/{$matches[2]}/{$matches[1]}";
        }

        return $raw;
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
                    || str_contains($rowClasses, ' pms-subsubgroup-header ')
                    || str_contains($rowClasses, ' pms-group-footer ')
                    || str_contains($rowClasses, ' pms-subgroup-footer ')
                    || str_contains($rowClasses, ' pms-subsubgroup-footer ')
                    || str_contains($rowClasses, ' pms-group-custom-row ')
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
        return TotalRevenuePieRasterizer::rasterizeSvgDataImages($html);
    }

    private function extractTotalRevenuePiePngBinary(string $fragment): ?string
    {
        return TotalRevenuePieRasterizer::pngFromHtmlFragment($fragment);
    }

    private function renderPieSvgToPng(string $svg): ?string
    {
        return TotalRevenuePieRasterizer::renderPieSvgToPng($svg);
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
