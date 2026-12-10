<?php

namespace Tests\Unit\Reports;

use App\Services\TemplateRendererService;
use Tests\TestCase;

class PmsFrontdeskFeedbackTemplateTest extends TestCase
{
    public function test_service_invoice_summary_renders_the_secondary_dataset(): void
    {
        $template = (require database_path('report_templates/summary_service_invoices_reference.php'))->definition();
        $html = app(TemplateRendererService::class)->render($template['content_html'], $template['css'], [
            'rows' => [],
            'service_summary' => [['Label' => 'Doanh thu kiểm thử', 'Amount' => 42]],
        ]);

        $this->assertMatchesRegularExpression(
            '/<table class="summary-service-summary-table".*?<td[^>]*>Doanh thu kiểm thử<\/td>\s*<td[^>]*>42<\/td>/s',
            $html,
        );
    }

    public function test_cashier_company_option_changes_the_main_table_and_its_totals_spans(): void
    {
        $template = (require database_path('report_templates/reception_cashier_shift_reference.php'))->definition();
        foreach ([0 => 10, 1 => 11] as $showCompany => $columnCount) {
            $html = app(TemplateRendererService::class)->render($template['content_html'], $template['css'], [
                'parameters' => ['p_show_company' => $showCompany],
                'rows' => [[
                    'Company' => 'Công ty kiểm thử',
                    'Amount' => 42,
                    'Deposit' => 0,
                    'PaymentMethodGroup' => 'CA',
                ]],
            ]);

            $this->assertSame(1, preg_match('/<table class="cashier-shift-main-table"[^>]*>(.*?)<\/table>/s', $html, $table));
            $this->assertSame($columnCount, preg_match_all('/<th\b/i', $table[1]));
            $this->assertSame((bool) $showCompany, str_contains($table[1], 'Công ty kiểm thử'));
            $this->assertStringContainsString('colspan="'.$columnCount.'"', $table[1]);
        }
    }
}
