<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use PDO;
use Tests\TestCase;

final class HkInvoiceCorrectionRateTest extends TestCase
{
    public function test_signed_correct_expression_and_rendered_unit_rate_do_not_change_line_totals(): void
    {
        $migration = require database_path('migrations/2026_12_19_010000_fix_hk_invoice_correct_item_rates.php');
        $expr = (new \ReflectionClass($migration))->getConstant('SIGNED');
        $sqlite = new PDO('sqlite::memory:');
        $rows = $sqlite->query("
            WITH d AS (
                SELECT 1 AS id, 100000 AS Rate, -175000 AS TotalAmount
                UNION ALL SELECT 2, -100000, -175000
                UNION ALL SELECT 3, 100000, 175000
                UNION ALL SELECT 4, 100000, 0
            ), fb AS (SELECT 'Correct' AS Status UNION ALL SELECT 'Post')
            SELECT fb.Status, d.TotalAmount AS ItemTotal, {$expr}
            FROM d CROSS JOIN fb ORDER BY fb.Status, d.id
        ")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame([-100000, -100000, 100000, 100000, 100000, -100000, 100000, 100000], array_column($rows, 'ItemRate'));

        foreach (['minibar', 'laundry', 'breakage'] as $slug) {
            $provider = require database_path('report_templates/'.$slug.'_invoices_reference.php');
            $html = $provider->render([
                'rows' => [$rows[0] + [
                    'STT' => 1, 'BillMa' => 1, 'BillGroupKey' => '1', 'DetailSTT' => 1,
                    'ItemQuantity' => -2, 'ItemAmount' => -200000, 'ItemDiscount' => 25000,
                    'ItemName' => 'QA Item', 'BookingId' => 'QA71', 'Room' => '901', 'DateGroup' => '30/08/2026',
                ]],
                'parameters' => ['p_view_type' => 'correct', 'p_show_details' => true],
            ], app(TemplateRendererService::class));
            $this->assertStringContainsString('hk-invoices-detail-table', $html);
            $template = (new Template())->forceFill($provider->definition());
            $sheet = app(ReportSpreadsheetExportService::class)->build($template, $html);
            $line = collect($sheet->getActiveSheet()->toArray(null, false, false))
                ->first(fn (array $cells) => in_array('QA Item', $cells, true));
            $this->assertIsArray($line);
            foreach ([-100000, -175000, -200000, 25000] as $expected) {
                $this->assertContains($expected, array_map('intval', array_filter($line, 'is_numeric')));
            }
            $sheet->disconnectWorksheets();
        }
    }
}
