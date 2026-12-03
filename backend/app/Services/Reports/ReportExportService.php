<?php

namespace App\Services\Reports;

use App\Models\Template;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Writer\Word2007;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    public function __construct(private readonly ReportSpreadsheetExportService $spreadsheetExporter) {}

    public function download(string $format, Template $template, array $data, string $html, string $reportCode): Response|StreamedResponse
    {
        $fileBase = Str::lower($reportCode).'_'.now()->format('Ymd_His');

        return match ($format) {
            'pdf' => $this->pdf($template, $html, $fileBase),
            'xlsx' => $this->spreadsheet($template, $data, $html, $fileBase),
            'docx' => $this->word($template, $data, $fileBase),
        };
    }

    private function pdf(Template $template, string $html, string $fileBase): Response
    {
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

    private function word(Template $template, array $data, string $fileBase): StreamedResponse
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

        $fields = $this->fields($data);
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 60]);
        $table->addRow();
        $labels = [];
        foreach ($data['fields'] ?? [] as $field) {
            if (is_array($field) && isset($field['name'])) {
                $labels[$field['name']] = $field['label'] ?? $field['name'];
            }
        }
        foreach ($fields as $field) $table->addCell()->addText($xmlText($labels[$field] ?? $field), ['bold' => true, 'size' => 8]);
        foreach ($data['rows'] ?? [] as $row) {
            $table->addRow();
            foreach ($fields as $field) $table->addCell()->addText($xmlText($row[$field] ?? ''), ['size' => 8]);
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
