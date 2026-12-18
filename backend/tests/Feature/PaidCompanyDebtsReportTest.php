<?php

namespace Tests\Feature;

use App\Services\Reports\PaidCompanyDebtsDataAdapter;
use Tests\TestCase;

class PaidCompanyDebtsReportTest extends TestCase
{
    private function template(): object
    {
        return require database_path('report_templates/paid_company_debts_reference.php');
    }

    public function test_migration_file_contains_valid_procedure_and_configuration(): void
    {
        $path = database_path('migrations/2026_09_16_190000_create_paid_company_debts_report.php');
        $this->assertFileExists($path);

        $sql = file_get_contents($path);
        $this->assertStringContainsString('CREATE PROCEDURE rpt_paid_company_debts', $sql);
        $this->assertStringContainsString('payments AS p', $sql);
        $this->assertStringContainsString('payment_debt_settlements AS s', $sql);
        $this->assertStringContainsString("p.payment_method_id = 'AC'", $sql);
        $this->assertStringContainsString('p_view_type', $sql);
        $this->assertStringContainsString('p_group_by_company', $sql);
        $this->assertStringContainsString('PAID_COMPANY_DEBTS_REFERENCE', $sql);
    }

    public function test_paid_company_debts_template_definition_and_blocks(): void
    {
        $template = $this->template();
        $definition = $template->definition();
        $blocks = $template->blocks();
        $tableBlock = $blocks['detail'][0];
        $pmSummaryBlock = $blocks['detail'][2];

        $this->assertSame('PAID_COMPANY_DEBTS_REFERENCE', $definition['report']);
        $this->assertSame('Báo cáo công nợ đã thanh toán', $definition['name']);
        $this->assertSame('A4', $definition['page_size']);
        $this->assertSame('landscape', $definition['page_orientation']);
        $this->assertSame('int', $definition['data_contract']['parameters']['p_is_fb']);
        $this->assertTrue($tableBlock['hasTwoTierHeader']);
        $this->assertSame('Thông Tin Công Nợ', $tableBlock['topHeader'][0]['content']);
        $this->assertSame('Thông Tin Thanh Toán', $tableBlock['topHeader'][1]['content']);
        $this->assertSame(10, $tableBlock['topHeader'][0]['colspan']);
        $this->assertSame(6, $tableBlock['topHeader'][1]['colspan']);
        $this->assertSame('#d9dde7', $tableBlock['topHeader'][0]['style']['backgroundColor']);
        $this->assertSame('#d9dde7', $tableBlock['topHeader'][1]['style']['backgroundColor']);

        $this->assertCount(16, $tableBlock['columns']);
        $this->assertSame('Mã Đăng Ký', $tableBlock['columns'][0]['header']);
        $this->assertSame('Phòng', $tableBlock['columns'][1]['header']);
        $this->assertSame('Tên Đăng Ký', $tableBlock['columns'][2]['header']);
        $this->assertSame('Ngày Đến', $tableBlock['columns'][3]['header']);
        $this->assertSame('Ngày Đi', $tableBlock['columns'][4]['header']);
        $this->assertSame('Tổng Tiền', $tableBlock['columns'][5]['header']);
        $this->assertSame('HTTT', $tableBlock['columns'][6]['header']);
        $this->assertSame('Ngày Công Nợ', $tableBlock['columns'][7]['header']);
        $this->assertSame('Nhân Viên', $tableBlock['columns'][8]['header']);
        $this->assertSame('Đã trả', $tableBlock['columns'][9]['header']);
        $this->assertSame('Ngày Thanh Toán', $tableBlock['columns'][10]['header']);
        $this->assertSame('Tổng Tiền Thanh Toán', $tableBlock['columns'][11]['header']);
        $this->assertSame('HTTT', $tableBlock['columns'][12]['header']);
        $this->assertSame('Còn Lại', $tableBlock['columns'][13]['header']);
        $this->assertSame('Nhân Viên', $tableBlock['columns'][14]['header']);
        $this->assertSame('Ghi Chú', $tableBlock['columns'][15]['header']);

        $this->assertSame('DateGroup', $tableBlock['groups'][0]['field']);
        $this->assertSame('CompanyName', $tableBlock['groups'][1]['field']);
        $grandTotalCells = $tableBlock['customRows'][2]['cells'];
        $this->assertSame('totals.DebtAmount', $grandTotalCells[1]['binding']);
        $this->assertSame('totals.PaidAmount', $grandTotalCells[3]['binding']);
        $this->assertSame('totals.RemainingAmount', $grandTotalCells[5]['binding']);

        $this->assertSame('payment_method_summary', $pmSummaryBlock['dataSource']);
        $this->assertSame('HTTT', $pmSummaryBlock['columns'][0]['header']);
        $this->assertSame('Tổng Tiền', $pmSummaryBlock['columns'][1]['header']);
    }

    public function test_data_adapter_computes_payment_method_summary_and_totals(): void
    {
        $adapter = new PaidCompanyDebtsDataAdapter();
        $adapted = $adapter->adapt([
            'rows' => [
                [
                    'DebtRowKey' => 1,
                    'AmountCN' => 20495000,
                    'AmountTT' => 20495000,
                    'PaymentMethodTT' => 'BT',
                ],
                [
                    'DebtRowKey' => 2,
                    'AmountCN' => 3600000,
                    'AmountTT' => 3600000,
                    'PaymentMethodTT' => 'BT',
                ],
            ],
        ]);

        $this->assertArrayHasKey('payment_method_summary', $adapted);
        $this->assertCount(1, $adapted['payment_method_summary']);
        $this->assertSame('BT', $adapted['payment_method_summary'][0]['Method']);
        $this->assertEquals(24095000, $adapted['payment_method_summary'][0]['Amount']);

        $this->assertEquals(24095000, $adapted['totals']['DebtAmount']);
        $this->assertEquals(24095000, $adapted['totals']['PaidAmount']);
        $this->assertEquals(0, $adapted['totals']['RemainingAmount']);
    }

    public function test_data_adapter_preserves_legacy_overpayment_balance(): void
    {
        $adapted = (new PaidCompanyDebtsDataAdapter())->adapt([
            'rows' => [
                ['DebtRowKey' => 1, 'AmountCN' => 100000, 'AmountTT' => 120000, 'PaymentMethodTT' => 'BT'],
            ],
        ]);

        $this->assertSame(-20000.0, $adapted['totals']['RemainingAmount']);
    }

    public function test_paid_company_debts_template_renders_properly(): void
    {
        $rendered = $this->template()->render([
            'hotel' => ['address' => '66 Hàn Mặc Tử, Quy Nhơn', 'logo' => '<div>Logo</div>'],
            'report' => ['generated_by' => 'Admin', 'generated_at' => '13/07/2026'],
            'parameters' => ['p_from_date' => '05/07/2026', 'p_to_date' => '06/07/2026'],
            'rows' => [
                [
                    'DebtRowKey' => 48,
                    'BookingId' => '48',
                    'Room' => '',
                    'BookingName' => 'Anh Dũng',
                    'ArrivalDate' => '02/07/2026',
                    'DepartureDate' => '05/07/2026',
                    'AmountCN' => 20495000,
                    'PaymentMethodCN' => 'AC',
                    'DateCN' => '05/07/2026',
                    'UserCN' => 'Võ Anh Khánh',
                    'IsPaidMarker' => '☑',
                    'DateTT' => '05/07/2026',
                    'AmountTT' => 20495000,
                    'PaymentMethodTT' => 'BT',
                    'RemainAmount' => 0,
                    'UserTT' => 'Võ Anh Khánh',
                    'Description' => 'NGUYỄN VĂN DŨNG (NGUYỄN BÍ THƯ TỈNH TRẢ NỢ)',
                    'Company' => 'Nguyễn bí thư thành ủy Quy Nhơn',
                    'CompanyName' => 'Nguyễn bí thư thành ủy Quy Nhơn',
                    'DateGroup' => '05/07/2026',
                    'CompanyTotalDebt' => 20495000,
                    'CompanyTotalPaid' => 20495000,
                    'CompanyRemaining' => 0,
                    'DateTotalDebt' => 20495000,
                    'DateTotalPaid' => 20495000,
                    'DateRemaining' => 0,
                ],
            ],
            'payment_method_summary' => [
                ['Method' => 'BT', 'Amount' => 20495000],
            ],
            'totals' => [
                'DebtAmount' => 20595000,
                'PaidAmount' => 20595000,
                'RemainingAmount' => 0,
            ],
        ]);

        $this->assertStringContainsString('BÁO CÁO CÔNG NỢ ĐÃ THANH TOÁN', $rendered);
        $this->assertStringContainsString('Thông Tin Công Nợ', $rendered);
        $this->assertStringContainsString('Thông Tin Thanh Toán', $rendered);
        $this->assertStringContainsString('05/07/2026', $rendered);
        $this->assertStringContainsString('Nguyễn bí thư thành ủy Quy Nhơn', $rendered);
        $this->assertStringContainsString('20.495.000', $rendered);
        $this->assertStringContainsString('20.595.000', $rendered);
        $this->assertStringContainsString('BT', $rendered);
        $this->assertStringContainsString('BẢNG KÊ HÌNH THỨC THANH TOÁN', $rendered);
        $this->assertStringNotContainsString('{{', $rendered);
    }

    public function test_dataset_enricher_adapts_paid_company_debts(): void
    {
        $enricher = app(\App\Services\Reports\ReportDatasetEnricher::class);
        $definition = new \App\Models\ReportDefinition(['code' => 'PAID_COMPANY_DEBTS']);

        $result = [
            'rows' => [
                [
                    'DebtRowKey' => 1,
                    'AmountCN' => 1000000,
                    'AmountTT' => 1000000,
                    'PaymentMethodTT' => 'TM',
                    'UserCN' => 'admin',
                    'UserTT' => 'admin',
                ],
            ],
        ];

        $enriched = $enricher->enrich($definition, $result);
        $this->assertArrayHasKey('payment_method_summary', $enriched);
        $this->assertArrayHasKey('totals', $enriched);
        $this->assertSame('TM', $enriched['payment_method_summary'][0]['Method']);
        $this->assertEquals(1000000, $enriched['totals']['DebtAmount']);
    }

    public function test_unsettled_debt_rows_do_not_create_zero_other_method_summary_entry(): void
    {
        $adapted = (new PaidCompanyDebtsDataAdapter())->adapt([
            'rows' => [
                ['DebtRowKey' => 1, 'AmountCN' => 500000, 'AmountTT' => 0, 'PaymentMethodTT' => ''],
                ['DebtRowKey' => 2, 'AmountCN' => 1000000, 'AmountTT' => 1000000, 'PaymentMethodTT' => 'BT'],
            ],
        ]);

        $this->assertCount(1, $adapted['payment_method_summary']);
        $this->assertSame('BT', $adapted['payment_method_summary'][0]['Method']);
        $this->assertEquals(1500000, $adapted['totals']['DebtAmount']);
        $this->assertEquals(1000000, $adapted['totals']['PaidAmount']);
        $this->assertEquals(500000, $adapted['totals']['RemainingAmount']);
    }

    public function test_multi_settlement_debt_merges_left_ten_columns_with_rowspan(): void
    {
        $rendered = $this->template()->render([
            'hotel' => ['address' => 'Test', 'logo' => '<div>Logo</div>'],
            'report' => ['generated_by' => 'Admin', 'generated_at' => '15/08/2026'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026'],
            'rows' => [
                [
                    'DebtRowKey' => 99,
                    'BookingId' => '4800099',
                    'Room' => '101',
                    'BookingName' => 'Khách A',
                    'ArrivalDate' => '01/08/2026',
                    'DepartureDate' => '03/08/2026',
                    'AmountCN' => 2000000,
                    'PaymentMethodCN' => 'AC',
                    'DateCN' => '03/08/2026',
                    'UserCN' => 'Lễ tân 1',
                    'IsPaidMarker' => '☑',
                    'DateTT' => '05/08/2026',
                    'AmountTT' => 1200000,
                    'PaymentMethodTT' => 'TM',
                    'RemainAmount' => 800000,
                    'UserTT' => 'Kế toán 1',
                    'Description' => 'Đợt 1',
                    'Company' => 'Công ty X',
                    'CompanyName' => 'Công ty X',
                    'DateGroup' => '03/08/2026',
                    'CompanyTotalDebt' => 2000000,
                    'CompanyTotalPaid' => 2000000,
                    'CompanyRemaining' => 0,
                    'DateTotalDebt' => 2000000,
                    'DateTotalPaid' => 2000000,
                    'DateRemaining' => 0,
                ],
                [
                    'DebtRowKey' => 99,
                    'BookingId' => '4800099',
                    'Room' => '101',
                    'BookingName' => 'Khách A',
                    'ArrivalDate' => '01/08/2026',
                    'DepartureDate' => '03/08/2026',
                    'AmountCN' => 2000000,
                    'PaymentMethodCN' => 'AC',
                    'DateCN' => '03/08/2026',
                    'UserCN' => 'Lễ tân 1',
                    'IsPaidMarker' => '☑',
                    'DateTT' => '06/08/2026',
                    'AmountTT' => 800000,
                    'PaymentMethodTT' => 'BT',
                    'RemainAmount' => 0,
                    'UserTT' => 'Kế toán 2',
                    'Description' => 'Đợt 2',
                    'Company' => 'Công ty X',
                    'CompanyName' => 'Công ty X',
                    'DateGroup' => '03/08/2026',
                    'CompanyTotalDebt' => 2000000,
                    'CompanyTotalPaid' => 2000000,
                    'CompanyRemaining' => 0,
                    'DateTotalDebt' => 2000000,
                    'DateTotalPaid' => 2000000,
                    'DateRemaining' => 0,
                ],
            ],
            'payment_method_summary' => [
                ['Method' => 'BT', 'Amount' => 800000],
                ['Method' => 'TM', 'Amount' => 1200000],
            ],
            'totals' => [
                'DebtAmount' => 2000000,
                'PaidAmount' => 2000000,
                'RemainingAmount' => 0,
            ],
        ]);

        $this->assertSame(10, substr_count($rendered, 'rowspan="2"'));
        $this->assertStringContainsString('data-pms-merged-continuation="1"', $rendered);
        $this->assertSame(1, substr_count($rendered, '4800099'));
        $this->assertStringContainsString('Đợt 1', $rendered);
        $this->assertStringContainsString('Đợt 2', $rendered);
        $this->assertStringContainsString('Tổng Ngày:', $rendered);
    }
}
