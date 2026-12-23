<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\DesignerTemplateCompiler;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportPdfTableChunker;
use App\Services\TemplateRendererService;
use DOMDocument;
use DOMXPath;
use ReflectionMethod;
use Tests\TestCase;

class ReportPaginationAndExportEngineTest extends TestCase
{
    private function dom(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $doc;
    }

    public function test_engine03_pdf_uses_print_media_zeroes_body_padding_and_outputs_valid_pdf(): void
    {
        $exportService = app(ReportExportService::class);
        $prepare = new ReflectionMethod($exportService, 'preparePdfHtml');

        $renderer = app(TemplateRendererService::class);
        $html = $renderer->render(
            '<div class="report-detail-band"><table><thead><tr><th>Phòng</th></tr></thead><tbody><tr><td>101</td></tr></tbody></table></div>',
            'body { padding: 20mm; width: 100%; }',
            [],
            ['page_size' => 'A4', 'page_orientation' => 'portrait', 'margin_top' => 10, 'margin_right' => 10, 'margin_bottom' => 10, 'margin_left' => 10]
        );

        $prepared = $prepare->invoke($exportService, $html, 'GENERIC_REPORT');
        $this->assertStringContainsString('html, body {', $prepared);
        $this->assertStringContainsString('margin: 0 !important;', $prepared);
        $this->assertStringContainsString('padding: 0 !important;', $prepared);
        $this->assertStringContainsString('width: auto !important;', $prepared);
        $this->assertStringContainsString('max-width: none !important;', $prepared);

        $serviceSource = (string) file_get_contents(app_path('Services/Reports/ReportExportService.php'));
        $this->assertStringContainsString("\$options->set('defaultMediaType', 'print');", $serviceSource);

        $template = new Template(['name' => 'Test PDF', 'page_size' => 'A4', 'page_orientation' => 'portrait']);
        $response = $exportService->download('pdf', $template, [], $html, 'GENERIC_REPORT');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_engine08_pdf_normalizes_flex_grid_calc_svg_and_report_header_variants(): void
    {
        $exportService = app(ReportExportService::class);
        $prepare = new ReflectionMethod($exportService, 'preparePdfHtml');

        $svgBadge = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect x="0" y="0" width="40" height="40" fill="#2563eb"/><circle cx="20" cy="20" r="10" fill="#ffffff"/></svg>');

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
.logo-box { width: calc(100% - 20px); }
.booking-grid { display: grid; grid-template-columns: repeat(11, 1fr); }
.footer-signatures { display: grid; grid-template-columns: 1fr 1fr; }
.signature-grid { display: flex; justify-content: space-around; }
.report-signatures { display: flex; justify-content: space-between; }
.cashier-shift-signatures { display: flex; justify-content: space-between; }
.cashier-shift-filter-summary { display: flex; justify-content: center; gap: 20px; }
.cashier-shift-allocation { display: flex; flex-direction: column; }
.weekly-room-report-header { display: flex; justify-content: space-between; }
.tr-summary { display: flex; justify-content: space-between; }
</style>
</head>
<body>
  <div id="two_col_header" class="report-header">
    <div class="hotel-logo" style="width: calc(100% - 20px);"><img src="data:image/svg+xml;base64,{$svgBadge}" alt="Badge"></div>
    <div class="hotel-information">Info</div>
  </div>
  <div id="band_wrapper_header" class="report-header">
    <div class="hotel-header"><div class="hotel-logo">L</div><div class="hotel-information">I</div></div>
    <hr>
    <h1>TIÊU ĐỀ BÁO CÁO</h1>
    <p class="period">01/09/2026</p>
  </div>
  <div id="inline_flex_header" style="display: flex; justify-content: space-between; align-items: flex-start;">
    <div style="width: 30%;">Logo</div>
    <div style="width: 70%; text-align: right;">Meta</div>
  </div>
  <div id="vertical_flex_keep" style="display: flex; flex-direction: column;">
    <div>Line 1</div>
    <div>Line 2</div>
  </div>
  <div class="weekly-room-report-header"><div>L</div><div>R</div></div>
  <div class="booking-grid"><div><b>Mã ĐK</b><span>BK1</span></div><div><b>Tên</b><span>A</span></div></div>
  <div class="cashier-shift-filter-summary"><span>Ngày: 01/09</span><span>Ca: 1</span></div>
  <section class="cashier-shift-allocation"><h2>Phân bổ</h2></section>
  <div class="tr-summary">
    <div class="tr-notes"><div>Ghi chú</div></div>
    <table class="tr-fees"><tr><td>VAT</td><td>100</td></tr></table>
  </div>
  <div class="footer-signatures"><div>FO</div><div>F&amp;B</div></div>
  <div class="signature-grid"><div>FOM</div><div>ACC</div><div>GM</div></div>
  <div class="report-signatures"><div>Lập biểu</div><div>Giám đốc</div></div>
  <div class="cashier-shift-signatures"><div>NV</div><div>TP</div><div>KT</div></div>
</body>
</html>
HTML;

        $prepared = $prepare->invoke($exportService, $html, 'CUSTOM_NON_TOTAL_REVENUE');

        // calc() stripped to width: auto
        $this->assertStringNotContainsString('calc(100% - 20px)', $prepared);
        $this->assertStringContainsString('width: auto', $prepared);

        // #pms-pdf-override covers all required flex/grid layout selectors
        foreach ([
            '.report-header',
            '.weekly-room-report-header',
            '.booking-grid',
            '.booking-grid b, .booking-grid span',
            '.footer-signatures',
            '.signature-grid',
            '.report-signatures',
            '.cashier-shift-signatures',
            '.cashier-shift-filter-summary',
            '.cashier-shift-allocation',
            '.tr-summary',
        ] as $selector) {
            $this->assertStringContainsString($selector, $prepared);
        }

        // Generic SVG rasterization runs for non-TOTAL_REVENUE reports when GD is present
        if (function_exists('imagecreatetruecolor')) {
            $this->assertStringContainsString('data:image/png;base64,', $prepared);
            $this->assertStringNotContainsString('data:image/svg+xml;base64,', $prepared);
        }

        $doc = $this->dom($prepared);
        $xpath = new DOMXPath($doc);

        // Two-col .report-header is NOT marked block wrapper, while full band wrapper IS marked
        $twoColClass = $xpath->query('//*[@id="two_col_header"]')->item(0)?->getAttribute('class') ?? '';
        $bandClass = $xpath->query('//*[@id="band_wrapper_header"]')->item(0)?->getAttribute('class') ?? '';
        $this->assertStringNotContainsString('pms-pdf-block-wrapper', $twoColClass);
        $this->assertStringContainsString('pms-pdf-block-wrapper', $bandClass);

        // Inline horizontal flex header converted to table/table-cell, vertical column flex untouched
        $inlineFlex = $xpath->query('//*[@id="inline_flex_header"]')->item(0);
        $this->assertNotNull($inlineFlex);
        $this->assertStringContainsString('display: table', $inlineFlex->getAttribute('style'));
        $this->assertStringContainsString('table-layout: fixed', $inlineFlex->getAttribute('style'));
        $inlineChildren = $xpath->query('//*[@id="inline_flex_header"]/div');
        $this->assertSame(2, $inlineChildren->length);
        $this->assertStringContainsString('display: table-cell', $inlineChildren->item(0)->getAttribute('style'));
        $this->assertStringContainsString('display: table-cell', $inlineChildren->item(1)->getAttribute('style'));

        $verticalFlex = $xpath->query('//*[@id="vertical_flex_keep"]')->item(0);
        $this->assertStringContainsString('flex-direction: column', $verticalFlex->getAttribute('style'));
        $this->assertStringNotContainsString('display: table', $verticalFlex->getAttribute('style'));

        // .tr-summary direct <table> child wrapped in .pms-pdf-table-cell-wrap
        $this->assertSame(1, $xpath->query('//div[contains(@class,"tr-summary")]/div[contains(@class,"pms-pdf-table-cell-wrap")]/table[contains(@class,"tr-fees")]')->length);

        // Real DomPDF render succeeds cleanly
        $template = new Template(['name' => 'Layout Flex Grid Test', 'page_size' => 'A4', 'page_orientation' => 'landscape']);
        $pdf = $exportService->download('pdf', $template, [], $html, 'CUSTOM_NON_TOTAL_REVENUE');
        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
    }

    public function test_engine09_chunker_strips_duplicate_ids_avoids_orphan_group_headers_and_removes_gaps(): void
    {
        $this->assertSame(300, ReportPdfTableChunker::DEFAULT_THRESHOLD);
        $this->assertSame(150, ReportPdfTableChunker::DEFAULT_CHUNK_SIZE);

        // Build 12 rows where row 4 (index 3) and row 5 (index 4) are group + subgroup headers right at chunkSize=5 boundary.
        $rowsHtml = '';
        for ($i = 1; $i <= 3; $i++) {
            $rowsHtml .= "<tr data-idx=\"{$i}\"><td>Row {$i}</td></tr>";
        }
        $rowsHtml .= '<tr class="pms-group-header" data-pms-row-role="group-header" data-idx="4"><td>Group A</td></tr>';
        $rowsHtml .= '<tr class="pms-subgroup-header" data-pms-row-role="subgroup-header" data-idx="5"><td>Subgroup A1</td></tr>';
        for ($i = 6; $i <= 12; $i++) {
            $rowsHtml .= "<tr data-idx=\"{$i}\"><td>Row {$i}</td></tr>";
        }

        $html = '<html><body><table id="main_report_table" class="report-tbl"><colgroup id="cg1"><col style="width:100%"></colgroup><thead id="th1"><tr><th>Title</th></tr></thead><tbody id="tb1">'.$rowsHtml.'</tbody><tfoot><tr><td>Grand Total</td></tr></tfoot></table></body></html>';

        $chunked = (new ReportPdfTableChunker())->split($html, 5);
        $doc = $this->dom($chunked);
        $xpath = new DOMXPath($doc);

        $tables = $xpath->query('//table');
        $this->assertGreaterThanOrEqual(2, $tables->length);

        // Only chunk 0 keeps id="main_report_table"; continuation chunks have no id and carry continuation class + zero margins.
        $this->assertSame(1, $xpath->query('//*[@id="main_report_table"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="cg1"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="th1"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="tb1"]')->length);
        $this->assertSame($tables->length, $xpath->query('//table/colgroup')->length);
        $this->assertSame($tables->length, $xpath->query('//table/thead')->length);

        $firstTable = $tables->item(0);
        $this->assertSame('main_report_table', $firstTable->getAttribute('id'));
        $this->assertStringContainsString('margin-bottom: 0 !important;', $firstTable->getAttribute('style'));

        for ($t = 1; $t < $tables->length; $t++) {
            $tbl = $tables->item($t);
            $this->assertFalse($tbl->hasAttribute('id'));
            $this->assertStringContainsString('pms-pdf-chunk-continuation', $tbl->getAttribute('class'));
            $this->assertStringContainsString('margin-top: 0 !important;', $tbl->getAttribute('style'));
            $this->assertStringContainsString('margin-bottom: 0 !important;', $tbl->getAttribute('style'));
        }

        // Chunk 0 must stop at Row 3 so Group A (row 4) and Subgroup A1 (row 5) stay together with Row 6 in Chunk 1!
        $chunk0Rows = $xpath->query('(//table)[1]/tbody/tr');
        $this->assertSame(3, $chunk0Rows->length);
        $this->assertSame('3', $chunk0Rows->item(2)->getAttribute('data-idx'));

        $chunk1Rows = $xpath->query('(//table)[2]/tbody/tr');
        $this->assertSame('4', $chunk1Rows->item(0)->getAttribute('data-idx'));
        $this->assertSame('5', $chunk1Rows->item(1)->getAttribute('data-idx'));
        $this->assertSame('6', $chunk1Rows->item(2)->getAttribute('data-idx'));

        // All 12 rows preserved in exact order.
        $indices = [];
        foreach ($xpath->query('//tbody/tr') as $tr) {
            $indices[] = (int) $tr->getAttribute('data-idx');
        }
        $this->assertSame(range(1, 12), $indices);
    }

    public function test_engine09_export_service_chunks_reports_in_301_to_400_row_band(): void
    {
        $rows = '';
        for ($i = 1; $i <= 320; $i++) {
            $rows .= "<tr><td>{$i}</td><td>Guest {$i}</td></tr>";
        }
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><table id="big_tbl"><colgroup><col style="width:20%"><col style="width:80%"></colgroup><thead><tr><th>#</th><th>Name</th></tr></thead><tbody>'.$rows.'</tbody></table></body></html>';

        $exportService = app(ReportExportService::class);
        $template = new Template(['name' => '320 Row Report', 'page_size' => 'A4', 'page_orientation' => 'portrait']);
        $response = $exportService->download('pdf', $template, [], $html, 'LARGE_320_TEST');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());

        // Verify splitLargeTablesForPdf splits 320 rows into 3 chunks (150 + 150 + 20)
        $split = new ReflectionMethod($exportService, 'splitLargeTablesForPdf');
        $chunked = $split->invoke($exportService, $html);
        $doc = $this->dom($chunked);
        $this->assertSame(3, $doc->getElementsByTagName('table')->length);
    }

    public function test_engine14_designer_compiler_emits_fixed_layout_two_tier_colspan_sync_and_keep_together(): void
    {
        $blocks = [
            'header' => [[
                'id' => 'keep_block',
                'type' => 'text',
                'keepTogether' => true,
                'content' => '<div>Keep Together Header</div>',
            ], [
                'id' => 'style_keep_block',
                'type' => 'text',
                'style' => ['pageBreakInside' => 'avoid'],
                'content' => '<div>Avoid Break Block</div>',
            ], [
                'id' => 'normal_block',
                'type' => 'text',
                'content' => '<div>Normal Block</div>',
            ]],
            'detail' => [[
                'id' => 'two_tier_tbl',
                'type' => 'table',
                'dataSource' => 'rows',
                'hasTwoTierHeader' => true,
                'topHeader' => [
                    ['label' => 'Phòng', 'colspan' => 1],
                    ['label' => 'Doanh Thu', 'colspan' => 2],
                ],
                'columns' => [
                    ['id' => 'col_room', 'header' => 'Số phòng', 'value' => 'row.Room', 'width' => '20%'],
                    ['id' => 'col_room_rev', 'header' => 'Tiền phòng', 'value' => 'row.RoomRev', 'width' => '40%', 'visibleWhen' => 'parameters.show_room_rev'],
                    ['id' => 'col_fb_rev', 'header' => 'Tiền F&B', 'value' => 'row.FbRev', 'width' => '40%', 'visibleWhen' => 'parameters.show_fb_rev'],
                ],
            ], [
                'id' => 'static_tbl',
                'type' => 'static-table',
                'columns' => [['width' => '40%'], ['width' => '60%']],
                'rows' => [[
                    'cells' => [
                        ['content' => 'Label'],
                        ['content' => 'Value'],
                    ],
                ]],
            ]],
            'footer' => [],
        ];

        $compiled = DesignerTemplateCompiler::compile($blocks);

        // Keep-together attributes + CSS emitted for both keepTogether flag and pageBreakInside: avoid style
        $this->assertMatchesRegularExpression('/<div id="keep_block"[^>]*data-pms-keep-together="1"[^>]*page-break-inside: avoid/', $compiled);
        $this->assertMatchesRegularExpression('/<div id="style_keep_block"[^>]*data-pms-keep-together="1"/', $compiled);
        $this->assertDoesNotMatchRegularExpression('/<div id="normal_block"[^>]*data-pms-keep-together="1"/', $compiled);

        // table-layout: fixed emitted on both dynamic table and static table with column widths
        $this->assertSame(2, substr_count($compiled, 'table-layout: fixed;'));
        $this->assertStringContainsString('data-pms-span-columns="col_room_rev,col_fb_rev"', $compiled);

        // End-to-end render with TemplateRendererService syncs 2-tier colspan when one column is hidden
        $renderedOneRev = app(TemplateRendererService::class)->render($compiled, '', [
            'parameters' => ['show_room_rev' => true, 'show_fb_rev' => false],
            'rows' => [['Room' => '201', 'RoomRev' => 1000, 'FbRev' => 250]],
        ]);
        $this->assertMatchesRegularExpression('/<th\b[^>]*colspan="1"[^>]*>Doanh Thu<\/th>/', $renderedOneRev);
        $this->assertStringNotContainsString('Tiền F&B', $renderedOneRev);
        $this->assertStringNotContainsString('data-pms-span-columns', $renderedOneRev);

        // When both conditional columns under "Doanh Thu" are hidden, the top-tier cell is removed completely
        $renderedNoRev = app(TemplateRendererService::class)->render($compiled, '', [
            'parameters' => ['show_room_rev' => false, 'show_fb_rev' => false],
            'rows' => [['Room' => '201', 'RoomRev' => 1000, 'FbRev' => 250]],
        ]);
        $this->assertStringNotContainsString('Doanh Thu', $renderedNoRev);
        $this->assertStringContainsString('Số phòng', $renderedNoRev);
    }
}
