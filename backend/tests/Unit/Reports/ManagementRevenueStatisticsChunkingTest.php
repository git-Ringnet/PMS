<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ManagementRevenueStatisticsDataAdapter;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use DOMDocument;
use DOMXPath;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ManagementRevenueStatisticsChunkingTest extends TestCase
{
    private function dom(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $doc;
    }

    /**
     * @param array<int, string> $dates
     * @return array<int, array<string, mixed>>
     */
    private function sampleRows(array $dates): array
    {
        $dailyRev = [];
        $dailyOcc = [];
        $sumRev = 0;
        foreach ($dates as $idx => $iso) {
            $val = 1000000 + (($idx + 1) * 50000);
            $dailyRev[$iso] = $val;
            $dailyOcc[$iso] = 60.0 + ($idx % 10);
            $sumRev += $val;
        }

        return [
            [
                'RowOrder' => 1,
                'SectionGroup' => 'I. Doanh thu Tiền sảnh (FO Revenue)',
                'ItemCode' => 'FO-RM',
                'ItemName' => 'Doanh thu tiền phòng (Room Revenue)',
                'SelectedAmount' => $sumRev,
                'MtdAmount' => $sumRev + 5000000,
                'YtdAmount' => $sumRev + 50000000,
                'DailyValuesJson' => json_encode($dailyRev),
            ],
            [
                'RowOrder' => 2,
                'SectionGroup' => 'I. Doanh thu Tiền sảnh (FO Revenue)',
                'ItemCode' => 'FO-SUM',
                'ItemName' => 'Cộng Doanh thu Tiền sảnh (FO Revenue)',
                'SelectedAmount' => $sumRev,
                'MtdAmount' => $sumRev + 5000000,
                'YtdAmount' => $sumRev + 50000000,
                'DailyValuesJson' => json_encode($dailyRev),
            ],
            [
                'RowOrder' => 3,
                'SectionGroup' => 'VI. Chỉ số Công suất & Vận hành',
                'ItemCode' => 'KPI-08',
                'ItemName' => 'Công suất phòng (%)',
                'SelectedAmount' => 65.5,
                'MtdAmount' => 62.25,
                'YtdAmount' => 58.0,
                'DailyValuesJson' => json_encode($dailyOcc),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function dateRange(string $start, int $days): array
    {
        $dates = [];
        $dt = new \DateTimeImmutable($start);
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $dt->modify("+{$i} days")->format('Y-m-d');
        }

        return $dates;
    }

    public function test_one_to_five_days_render_as_single_fixed_table_without_chunk_headings(): void
    {
        $adapter = new ManagementRevenueStatisticsDataAdapter();

        foreach ([1, 2, 5] as $dayCount) {
            $dates = $this->dateRange('2026-09-01', $dayCount);
            $adapted = $adapter->adapt([
                'parameters' => [
                    'p_from_date' => $dates[0],
                    'p_to_date' => $dates[$dayCount - 1],
                    'p_is_not_tax' => false,
                ],
                'fields' => ['RowOrder', 'SectionGroup', 'ItemCode', 'ItemName', 'SelectedAmount', 'MtdAmount', 'YtdAmount', 'DailyValuesJson'],
                'rows' => $this->sampleRows($dates),
            ]);

            $html = $adapted['horizontal_table_html'];
            $this->assertStringStartsWith('<div class="report-detail-band">', $html);
            $this->assertStringNotContainsString('table-layout: auto', $html);
            $this->assertStringContainsString('table-layout: fixed', $html);
            $this->assertStringNotContainsString('mgmt-chunk-title', $html);
            $this->assertStringContainsString('data-pms-row-role="group-header"', $html);
            $this->assertStringContainsString('class="report-total-row"', $html);

            $doc = $this->dom($html);
            $xpath = new DOMXPath($doc);
            $this->assertSame(1, $xpath->query('//table[contains(@class,"mgmt-table")]')->length);

            $expectedNumericCols = $dayCount === 1 ? 3 : $dayCount + 3;
            $this->assertSame(1 + $expectedNumericCols, $xpath->query('//table[1]/thead/tr/th')->length);
            $this->assertSame(1 + $expectedNumericCols, $xpath->query('//table[1]/colgroup/col')->length);

            if ($dayCount === 1) {
                $this->assertStringNotContainsString('>Trong Kỳ<', $html);
            } else {
                $this->assertStringContainsString('>Trong Kỳ<', $html);
            }
        }
    }

    public function test_wide_date_ranges_chunk_horizontally_with_max_eight_numeric_cols_and_atomic_summary(): void
    {
        $adapter = new ManagementRevenueStatisticsDataAdapter();

        $cases = [
            // [days, expectedChunkNumericCounts]
            [6, [6, 3]],
            [10, [8, 5]],
            [14, [8, 6, 3]],
            [31, [8, 8, 8, 7, 3]],
        ];

        foreach ($cases as [$dayCount, $expectedCounts]) {
            $dates = $this->dateRange('2026-08-01', $dayCount);
            $adapted = $adapter->adapt([
                'parameters' => [
                    'p_from_date' => $dates[0],
                    'p_to_date' => $dates[$dayCount - 1],
                    'p_is_not_tax' => false,
                ],
                'rows' => $this->sampleRows($dates),
            ]);

            $html = $adapted['horizontal_table_html'];
            $this->assertStringStartsWith('<div class="report-detail-band">', $html);
            $this->assertStringNotContainsString('table-layout: auto', $html);

            $doc = $this->dom($html);
            $xpath = new DOMXPath($doc);

            $tables = $xpath->query('//table[contains(@class,"mgmt-table")]');
            $titles = $xpath->query('//div[contains(@class,"mgmt-chunk-title")]');
            $this->assertSame(count($expectedCounts), $tables->length, "Chunk count mismatch for {$dayCount} days");
            $this->assertSame(count($expectedCounts), $titles->length, "Chunk heading count mismatch for {$dayCount} days");

            foreach ($titles as $titleNode) {
                $this->assertStringContainsString('page-break-after: avoid', $titleNode->getAttribute('style'));
            }

            $actualCounts = [];
            for ($i = 0; $i < $tables->length; $i++) {
                $table = $tables->item($i);
                $this->assertStringContainsString('table-layout: fixed', $table->getAttribute('style'));

                $ths = $xpath->query('./thead/tr/th', $table);
                $this->assertSame('Khoản Mục / Chỉ Tiêu', trim($ths->item(0)->textContent));
                $numericCols = $ths->length - 1;
                $this->assertLessThanOrEqual(8, $numericCols, "Chunk {$i} exceeded 8 numeric cols");
                $actualCounts[] = $numericCols;

                // Colgroup widths sum to 100%
                $cols = $xpath->query('./colgroup/col', $table);
                $this->assertSame($ths->length, $cols->length);
                $sumWidth = 0.0;
                foreach ($cols as $col) {
                    preg_match('/width\s*:\s*([\d.]+)%/i', $col->getAttribute('style'), $m);
                    $sumWidth += (float) ($m[1] ?? 0);
                }
                $this->assertEqualsWithDelta(100.0, $sumWidth, 0.05, "Colgroup width sum mismatch on chunk {$i}");

                // Every chunk repeats group headers with data-pms-row-role="group-header" and colspan matching total cols
                $groupRows = $xpath->query('./tbody/tr[@data-pms-row-role="group-header"]', $table);
                $this->assertSame(2, $groupRows->length);
                foreach ($groupRows as $gRow) {
                    $this->assertStringContainsString('pms-group-header', $gRow->getAttribute('class'));
                    $td = $xpath->query('./td', $gRow)->item(0);
                    $this->assertSame((string) $ths->length, $td->getAttribute('colspan'));
                }

                // Every chunk repeats total row
                $this->assertSame(1, $xpath->query('./tbody/tr[contains(@class,"report-total-row")]', $table)->length);

                // Summary columns Trong Kỳ / MTD / YTD must NEVER appear before the final chunk
                $headerLabels = [];
                foreach ($ths as $th) {
                    $headerLabels[] = trim($th->textContent);
                }
                if ($i < $tables->length - 1) {
                    $this->assertNotContains('Trong Kỳ', $headerLabels);
                    $this->assertNotContains('Lũy Kế Tháng (MTD)', $headerLabels);
                    $this->assertNotContains('Lũy Kế Năm (YTD)', $headerLabels);
                } else {
                    $this->assertContains('Trong Kỳ', $headerLabels);
                    $this->assertContains('Lũy Kế Tháng (MTD)', $headerLabels);
                    $this->assertContains('Lũy Kế Năm (YTD)', $headerLabels);
                }
            }

            $this->assertSame($expectedCounts, $actualCounts, "Numeric column partition mismatch for {$dayCount} days");
        }
    }

    public function test_31_day_chunked_report_exports_cleanly_to_pdf_docx_and_xlsx(): void
    {
        $dates = $this->dateRange('2026-08-01', 31);
        $adapter = new ManagementRevenueStatisticsDataAdapter();
        $enriched = $adapter->adapt([
            'parameters' => [
                'p_from_date' => '2026-08-01',
                'p_to_date' => '2026-08-31',
                'p_is_not_tax' => false,
            ],
            'fields' => ['RowOrder', 'SectionGroup', 'ItemCode', 'ItemName', 'SelectedAmount', 'MtdAmount', 'YtdAmount', 'DailyValuesJson'],
            'rows' => $this->sampleRows($dates),
            'hotel' => ['address' => '18 Tran Hung Dao', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '31/08/2026 09:00'],
        ]);

        $ref = require database_path('report_templates/management_revenue_statistics_reference.php');
        $def = $ref->definition();
        $template = new Template([
            'name' => $def['name'],
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
        ]);

        $rendered = app(TemplateRendererService::class)->render($def['content_html'], $def['css'], $enriched);

        $pdf = app(ReportExportService::class)->download('pdf', $template, $enriched, $rendered, 'MANAGEMENT_REVENUE_STATISTICS');
        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $docx = app(ReportExportService::class)->download('docx', $template, $enriched, $rendered, 'MANAGEMENT_REVENUE_STATISTICS');
        $this->assertSame(200, $docx->getStatusCode());
        ob_start();
        $docx->sendContent();
        $docxBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $docxBytes);

        $spreadsheet = app(ReportSpreadsheetExportService::class)->build($template, $rendered);
        ob_start();
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
        $xlsxBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $xlsxBytes);
    }
}
