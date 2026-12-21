<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ReportDefinition;
use App\Services\Reports\DepositsSaleDataAdapter;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\TemplateRendererService;
use Tests\TestCase;

final class TcBcLt44ReportsParityTest extends TestCase
{
    public function test_wave1_to_wave5_migrations_never_touch_excluded_company_occupancy(): void
    {
        $files = [
            'migrations/2026_12_19_200000_fix_tc44_wave1_wave2_wave3_parity.php',
            'migrations/2026_12_19_210000_fix_tc44_wave4_wave5_parity.php',
            'migrations/2026_12_19_220000_polish_tc44_templates.php',
        ];
        foreach ($files as $rel) {
            $content = (string) file_get_contents(database_path($rel));
            $this->assertNotSame('', $content, $rel);
            $this->assertStringNotContainsString('company_occupancy', strtolower($content), $rel);
            $this->assertStringNotContainsString('database_domains', $content, $rel);
            $this->assertStringContainsString('DB::connection($this->getConnection())', $content, $rel);
        }
    }

    public function test_wave1_wave2_wave3_migration_contains_expected_parity_and_metadata_rules(): void
    {
        $sql = (string) file_get_contents(database_path('migrations/2026_12_19_200000_fix_tc44_wave1_wave2_wave3_parity.php'));

        // Task 516
        $this->assertStringContainsString('rpt_expected_room_revenue_night_audit', $sql);
        $this->assertStringContainsString('COALESCE(rnb.is_room_night, 0) IN (0, 1)', $sql);
        $this->assertStringContainsString("COALESCE(bf_s.ServiceId, 'RM') <> 'RM'", $sql);

        // Task 609 & 590
        $this->assertStringContainsString("COALESCE(p.pack2, '') = 'DPR'", $sql);
        $this->assertStringContainsString("'default' => 'MR'", $sql);
        $this->assertStringContainsString("'ui_only' => false", $sql);

        // Task 611
        $this->assertStringContainsString("' - R:'", $sql);
        $this->assertStringContainsString('CAST(duong.Date AS DATE) BETWEEN v_from AND v_to', $sql);
        $this->assertStringContainsString('COALESCE(duong.amount, 0) < 0 AND COALESCE(am.amount, 0) > 0', $sql);
        $this->assertStringContainsString('or am.reversal_ref = duong.id', strtolower($sql));

        // R324 & R327
        $this->assertStringContainsString('rpt_inhouse_guests', $sql);
        $this->assertStringContainsString('rpt_vip_guests', $sql);
        $this->assertStringContainsString('COALESCE(br.CheckoutDate,', $sql);
    }

    public function test_wave4_wave5_migration_contains_daily_summary_starlet_and_master_transfer_rules(): void
    {
        $sql = (string) file_get_contents(database_path('migrations/2026_12_19_210000_fix_tc44_wave4_wave5_parity.php'));

        $this->assertStringContainsString('NightAuditReport_RoomRevenue', $sql);
        $this->assertStringContainsString('EB,EI,EP,ER,UP,KI,LO,RM,TB,NB,NS', $sql);
        $this->assertStringContainsString('v_date < v_system_date OR COALESCE(br1.status, br2.status, 0) NOT IN (3, 4)', $sql);
        $this->assertStringContainsString("LOWER(COALESCE(rl.unlock_username, '')) = 'system'", $sql);
        $this->assertStringContainsString('rpt_reception_revenue_army', $sql);
        $this->assertStringContainsString('rpt_summary_service_invoices', $sql);
        $this->assertStringContainsString('sb.RegisterId1 <> NULLIF(sb.RegisterID2, 0)', $sql);
    }

    public function test_daily_summary_reference_renders_date_header_and_bold_main_rows(): void
    {
        $ref = require database_path('report_templates/daily_summary_reference.php');
        $def = $ref->definition();
        $renderer = app(TemplateRendererService::class);
        $enricher = app(ReportDatasetEnricher::class);

        $data = $enricher->enrich(new ReportDefinition(['code' => 'DAILY_SUMMARY']), [
            'hotel' => ['name' => 'Hotel', 'address' => 'Addr', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '15/08/2026 08:00'],
            'parameters' => ['p_date' => '2026-08-15'],
            'rows' => [
                ['SortOrder' => '1-1', 'Content' => 'Tổng doanh thu', 'DateAmount' => 1000000, 'MonthAmount' => 5000000, 'PlanAmount' => null, 'Rate' => null, 'IsBold' => 1, 'CustomText' => ''],
                ['SortOrder' => '1-2', 'Content' => 'Doanh thu phòng', 'DateAmount' => 800000, 'MonthAmount' => 4000000, 'PlanAmount' => null, 'Rate' => null, 'IsBold' => 0, 'CustomText' => ''],
            ],
        ]);
        $data['parameters']['p_date'] = '15/08/2026';

        $html = $renderer->render($def['content_html'], $def['css'], $data);
        $this->assertStringContainsString('NGÀY 15/08/2026', $html);
        $this->assertStringContainsString('data-bold="1"', $html);
        $this->assertStringContainsString('data-bold="0"', $html);
        $this->assertStringContainsString('font-size:12px', $def['css']);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $html);
    }

    public function test_reception_cashier_shift_reference_aligns_totals_with_and_without_company(): void
    {
        $ref = require database_path('report_templates/reception_cashier_shift_reference.php');
        $def = $ref->definition();
        $detail = $def['content_json']['detail'] ?? [];
        $byId = [];
        foreach ($detail as $block) {
            if (isset($block['id'])) {
                $byId[$block['id']] = $block;
            }
        }

        $withCols = array_column($byId['cashier_shift_detail_table']['columns'] ?? [], 'field');
        $withoutCols = array_column($byId['cashier_shift_detail_table_without_company']['columns'] ?? [], 'field');
        $this->assertCount(11, $withCols);
        $this->assertCount(10, $withoutCols);

        foreach ($byId['cashier_shift_detail_table']['customRows'] as $row) {
            $colspans = array_column($row['cells'], 'colspan');
            $this->assertSame(11, array_sum($colspans));
            if ($row['id'] === 'cashier_shift_method_subtotal') {
                $this->assertSame([8, 1, 2], $colspans);
            }
            if ($row['id'] === 'cashier_shift_detail_grand_total') {
                $this->assertSame([2, 5, 1, 1, 2], $colspans);
            }
        }

        foreach ($byId['cashier_shift_detail_table_without_company']['customRows'] as $row) {
            $colspans = array_column($row['cells'], 'colspan');
            $this->assertSame(10, array_sum($colspans));
            if ($row['id'] === 'cashier_shift_method_subtotal') {
                $this->assertSame([7, 1, 2], $colspans);
            }
            if ($row['id'] === 'cashier_shift_detail_grand_total') {
                $this->assertSame([2, 4, 1, 1, 2], $colspans);
            }
        }

        $withoutWidths = array_sum(array_map(
            static fn (array $c): float => (float) rtrim((string) ($c['width'] ?? '0'), '%'),
            $byId['cashier_shift_detail_table_without_company']['columns']
        ));
        $this->assertEqualsWithDelta(100.0, $withoutWidths, 0.01);
        $this->assertStringContainsString('font-size: 12px', $def['css']);
    }

    public function test_deposits_sale_adapter_toggles_company_name_and_expected_rev_reference_is_12px(): void
    {
        $adapter = new DepositsSaleDataAdapter;
        $base = [
            'rows' => [[
                'BookingCode' => 'GAL10',
                'GuestInfo' => 'GAL10 - Guest A',
                'CompanyName' => 'ABC Corp',
                'PaymentMethod' => 'CA',
                'PaymentMethodName' => 'Tiền mặt',
                'Amount' => 500000,
                'DepositAmount' => 500000,
            ]],
        ];

        $with = $adapter->adapt($base + ['parameters' => ['p_show_company' => true]]);
        $without = $adapter->adapt($base + ['parameters' => ['p_show_company' => false]]);

        $this->assertSame('Guest A — ABC Corp', $with['rows'][0]['GuestInfo']);
        $this->assertSame('Guest A', $without['rows'][0]['GuestInfo']);

        $errDef = (require database_path('report_templates/expected_room_revenue_reference.php'))->definition();
        $this->assertSame('portrait', $errDef['page_orientation']);
        $this->assertStringContainsString('Roboto', $errDef['css']);
        $this->assertStringContainsString('font-size: 12px', $errDef['css']);
    }
}
