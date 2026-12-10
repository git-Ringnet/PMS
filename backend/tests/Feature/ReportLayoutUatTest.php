<?php

namespace Tests\Feature;

use App\Models\Template;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\TotalRevenueDataAdapter;
use App\Services\TemplateRendererService;
use Tests\TestCase;

class ReportLayoutUatTest extends TestCase
{
    public function test_total_revenue_legend_exports_with_entries_and_preserves_drill_attributes(): void
    {
        $reference = require database_path('report_templates/total_revenue_reference.php');
        $layout = require database_path('report_templates/report_layout_uat_20261203.php');
        $config = json_decode(file_get_contents(database_path('report_templates/report_layout_uat_20261203.json')), true, flags: JSON_THROW_ON_ERROR);
        $data = app(TotalRevenueDataAdapter::class)->adapt([
            'parameters' => ['p_from_date' => '2026-08-01', 'p_to_date' => '2026-08-27'],
            'rows' => [[
                'period_code' => 'DAY',
                'business_date' => '2026-08-22',
                'service_id' => 'RM',
                'department_id' => 'FO',
                'is_room_bill' => 1,
                'amount' => 95000,
            ]],
        ]);
        $template = new Template(['page_size' => 'A4', 'page_orientation' => 'landscape']);
        $css = $reference->css().$layout->stylesheet($config['templates']['TOTAL_REVENUE_REFERENCE'], $config['column_widths']);
        $html = app(TemplateRendererService::class)->render($reference->html(), $css, $data);

        $this->assertNotEmpty($data['revenue']['chart_legend']);
        $this->assertStringContainsString('@supports (display: grid)', $html);
        $this->assertStringContainsString('data-pms-drill="{', $html);

        $pdf = app(ReportExportService::class)->download('pdf', $template, $data, $html, 'TOTAL_REVENUE');

        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }
}
