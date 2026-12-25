<?php

namespace Tests\Feature;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use Tests\TestCase;

class Reports562563566582584DesignerTest extends TestCase
{
    public function test_housekeeping_invoice_and_free_reference_providers_render_summary_and_detail_modes(): void
    {
        $renderer = app(TemplateRendererService::class);
        $excelService = app(ReportSpreadsheetExportService::class);

        $cases = [
            ['file' => 'minibar_invoices_reference.php', 'title' => 'BÁO CÁO HÓA ĐƠN MINIBAR', 'free' => false],
            ['file' => 'laundry_invoices_reference.php', 'title' => 'BÁO CÁO HÓA ĐƠN GIẶT ỦI', 'free' => false],
            ['file' => 'breakage_invoices_reference.php', 'title' => 'BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ', 'free' => false],
            ['file' => 'minibar_free_invoices_reference.php', 'title' => 'BÁO CÁO HÓA ĐƠN MINIBAR MIỄN PHÍ', 'free' => true],
            ['file' => 'laundry_free_invoices_reference.php', 'title' => 'BÁO CÁO HÓA ĐƠN GIẶT ỦI MIỄN PHÍ', 'free' => true],
            ['file' => 'breakage_free_invoices_reference.php', 'title' => 'BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ MIỄN PHÍ', 'free' => true],
        ];

        foreach ($cases as $case) {
            $provider = require database_path('report_templates/'.$case['file']);
            $def = $provider->definition();

            $this->assertNotEmpty($def['content_json']['detail'] ?? []);
            $this->assertSame($case['title'], strip_tags($def['content_json']['header'][2]['content'] ?? ''));

            // 1. Summary mode (Xem chi tiết = false)
            $viewType = $case['free'] ? 'free' : 'all';
            $summaryHtml = $provider->render([
                'rows' => [
                    [
                        'STT' => 1, 'BillMa' => 10, 'BillGroupKey' => '10',
                        'BookingId' => 'BK100', 'Room' => '501', 'Guest' => 'Khách A',
                        'DescriptionServive' => 'Dịch vụ', 'Product' => '* Bia - 2* Nước - 1',
                        'TotalAmount' => 80000, 'DiscountAmount' => 5000, 'NetAmount' => 75000,
                        'PaymentID' => 'TT1', 'BillNote' => '', 'Username' => 'admin',
                        'Ca' => '1', 'HTTT' => 'CL', 'DateGroup' => '15/05/2026', 'Status' => $case['free'] ? 'Free' : 'Post',
                        'ProductItems' => json_encode([
                            ['Product' => 'Bia', 'Quantity' => 2, 'TotalAmount' => 55000],
                            ['Product' => 'Nước', 'Quantity' => 1, 'TotalAmount' => 20000],
                        ]),
                        'ReportTotalAmount' => 100000, 'ReportDiscountAmount' => 5000, 'ReportNetAmount' => 95000,
                    ],
                    [
                        'STT' => 2, 'BillMa' => 11, 'BillGroupKey' => '11',
                        'BookingId' => 'BK101', 'Room' => '502', 'Guest' => 'Khách B',
                        'DescriptionServive' => 'Miễn phí', 'Product' => '* Soda - 1',
                        'TotalAmount' => 20000, 'DiscountAmount' => 0, 'NetAmount' => 20000,
                        'PaymentID' => 'TT2', 'BillNote' => '', 'Username' => 'nb01',
                        'Ca' => '2', 'HTTT' => 'CL', 'DateGroup' => '15/05/2026', 'Status' => 'Free',
                        'ProductItems' => json_encode([
                            ['Product' => 'Soda', 'Quantity' => 1, 'TotalAmount' => 20000],
                        ]),
                        'ReportTotalAmount' => 100000, 'ReportDiscountAmount' => 5000, 'ReportNetAmount' => 95000,
                    ],
                ],
                'parameters' => [
                    'p_from_date' => '15/05/2026',
                    'p_to_date' => '15/05/2026',
                    'p_view_type' => $viewType,
                    'p_show_details' => false,
                ],
                'hotel' => ['logo' => '', 'address' => 'Address'],
                'report' => ['generated_by' => 'Demo', 'generated_at' => '15/05/2026'],
            ], $renderer);

            $body = preg_replace('~.*<body[^>]*>(.*)</body>.*~s', '$1', $summaryHtml);
            $this->assertStringContainsString('hk-invoices-summary-table', $body);
            $this->assertStringNotContainsString('hk-invoices-detail-table', $body);
            $this->assertStringContainsString("Bia - 2\nNước - 1", $body);
            $this->assertStringNotContainsString('* Bia', $body);

            if ($case['free']) {
                $this->assertStringContainsString('Mã Thanh Toán', $body);
                $this->assertStringContainsString('>HTTT<', $body);
                $this->assertStringNotContainsString('>Ca<', $body);
            } else {
                $this->assertStringContainsString('Tình Trạng', $body);
                $this->assertStringContainsString('>Ca<', $body);
            }

            // 2. Detail mode (Xem chi tiết = true)
            $detailHtml = $provider->render([
                'rows' => [
                    [
                        'STT' => 1, 'DetailSTT' => 1, 'BillMa' => 10, 'BillGroupKey' => '10',
                        'BookingId' => 'BK100', 'Room' => '501', 'Guest' => 'Khách A',
                        'CorrectReason' => '(Correct : sai ngày)', 'Username' => 'admin', 'OpenTime' => '10:15',
                        'DateGroup' => '15/05/2026', 'Status' => $case['free'] ? 'Free' : 'Post',
                        'ItemName' => 'Bia Tiger', 'ItemQuantity' => 2, 'ItemRate' => 30000,
                        'ItemAmount' => 60000, 'ItemDiscount' => -5000, 'ItemTotal' => 55000,
                        'ProductItems' => json_encode([
                            ['Product' => 'Bia Tiger', 'Quantity' => 2, 'TotalAmount' => 55000],
                            ['Product' => 'Nước suối', 'Quantity' => 1, 'TotalAmount' => 20000],
                        ]),
                        'ReportTotalAmount' => 80000, 'ReportDiscountAmount' => -5000, 'ReportNetAmount' => 75000,
                    ],
                    [
                        'STT' => 1, 'DetailSTT' => 2, 'BillMa' => 10, 'BillGroupKey' => '10',
                        'BookingId' => 'BK100', 'Room' => '501', 'Guest' => 'Khách A',
                        'CorrectReason' => '(Correct : sai ngày)', 'Username' => 'admin', 'OpenTime' => '10:15',
                        'DateGroup' => '15/05/2026', 'Status' => $case['free'] ? 'Free' : 'Post',
                        'ItemName' => 'Nước suối', 'ItemQuantity' => 1, 'ItemRate' => 20000,
                        'ItemAmount' => 20000, 'ItemDiscount' => 0, 'ItemTotal' => 20000,
                        'ProductItems' => json_encode([
                            ['Product' => 'Bia Tiger', 'Quantity' => 2, 'TotalAmount' => 55000],
                            ['Product' => 'Nước suối', 'Quantity' => 1, 'TotalAmount' => 20000],
                        ]),
                        'ReportTotalAmount' => 80000, 'ReportDiscountAmount' => -5000, 'ReportNetAmount' => 75000,
                    ],
                ],
                'parameters' => [
                    'p_from_date' => '15/05/2026',
                    'p_to_date' => '15/05/2026',
                    'p_view_type' => $case['free'] ? 'free' : 'correct',
                    'p_show_details' => true,
                ],
                'hotel' => ['logo' => '', 'address' => 'Address'],
                'report' => ['generated_by' => 'Demo', 'generated_at' => '15/05/2026'],
            ], $renderer);

            $detailBody = preg_replace('~.*<body[^>]*>(.*)</body>.*~s', '$1', $detailHtml);
            $this->assertStringContainsString('hk-invoices-detail-table', $detailBody);
            $this->assertStringNotContainsString('hk-invoices-summary-table', $detailBody);
            $this->assertStringContainsString('>Sản phẩm<', $detailBody);
            $this->assertStringContainsString('BookingID:', $detailBody);
            $this->assertStringContainsString('501', $detailBody);
            $this->assertStringContainsString('10:15', $detailBody);
            $this->assertSame(1, substr_count($detailBody, 'invoice-subtotal-row'));
            $this->assertSame(1, substr_count($detailBody, 'invoice-total-row'));
            if (! $case['free']) {
                $this->assertStringContainsString('(Correct : sai ngày)', $detailBody);
            }

            // Excel numeric export preserves native numeric cells
            $tplModel = new Template(['report' => $def['report'], 'name' => $def['name'], 'css' => $def['css']]);
            $sheet = $excelService->build($tplModel, $detailHtml)->getActiveSheet();
            $numericValues = [];
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $v = $cell->getValue();
                    if (is_int($v) || is_float($v)) {
                        $numericValues[] = $v;
                    }
                }
            }
            $this->assertContains(30000.0, $numericValues);
            $this->assertContains(75000.0, $numericValues);
            $this->assertContains(-5000.0, $numericValues);
        }
    }

    public function test_housekeeping_product_reports_sync_to_8_columns_including_laundry_free_with_standard_rate_and_amount_totals(): void
    {
        $renderer = app(TemplateRendererService::class);

        foreach ([
            'minibar_invoices_by_product_reference.php',
            'laundry_invoices_by_product_reference.php',
            'breakage_invoices_by_product_reference.php',
        ] as $file) {
            $provider = require database_path('report_templates/'.$file);
            $blocks = $provider->blocks();

            // Uses Designer dynamic tables for both sale & free, zero raw HTML text tables
            $this->assertSame('table', $blocks['detail'][0]['type']);
            $this->assertSame('table', $blocks['detail'][1]['type']);
            $this->assertCount(8, $blocks['detail'][1]['columns']);
            $this->assertSame('row.StandardRate', $blocks['detail'][1]['columns'][3]['value']);

            $freeHtml = $provider->render([
                'rows' => [[
                    'ID' => 1, 'DateGroup' => '15/05/2026', 'ProductTypeId' => 10, 'ProductType' => 'Đồ giặt',
                    'Product' => 'Áo Sơ Mi', 'Currency' => 'VND', 'Rate' => 0, 'StandardRate' => 50000,
                    'Quantity' => 2, 'Amount' => 100000, 'DiscountAmount' => 100000, 'Total' => 0,
                ]],
                'parameters' => [
                    'p_from_date' => '15/05/2026',
                    'p_to_date' => '15/05/2026',
                    'p_freeitem' => true,
                    'p_group_by_date' => true,
                ],
                'hotel' => ['logo' => '', 'address' => 'Address'],
                'report' => ['generated_by' => 'Demo', 'generated_at' => '15/05/2026'],
            ], $renderer);

            $body = preg_replace('~.*<body[^>]*>(.*)</body>.*~s', '$1', $freeHtml);
            preg_match_all('~<th\b[^>]*>(.*?)</th>~s', $body, $ths);
            $this->assertCount(8, $ths[1]);
            $this->assertSame('Đơn Giá', $ths[1][3]);
            $this->assertSame('Thành tiền', $ths[1][5]);
            $this->assertSame('Giảm Giá', $ths[1][6]);
            $this->assertSame('Tổng tiền', $ths[1][7]);
            $this->assertStringContainsString('50,000', $body);
            $this->assertSame(2, substr_count($body, 'product-subtotal-row'));
            $this->assertSame(1, substr_count($body, 'product-total-row'));
            $this->assertGreaterThanOrEqual(4, substr_count($body, '100,000'));
        }
    }

    public function test_company_debt_has_single_grand_total_footer_and_gray_bold_styles_and_arriving_has_no_grand_total(): void
    {
        $renderer = app(TemplateRendererService::class);

        $debtProvider = require database_path('report_templates/company_debt_reference.php');
        $debtDef = $debtProvider->definition();
        $customRows = $debtDef['content_json']['detail'][0]['customRows'] ?? [];
        $companyTotals = array_values(array_filter($customRows, static fn (array $r): bool => ($r['scope'] ?? '') === 'group' && ($r['id'] ?? '') === 'company_debt_company_total'));
        $this->assertCount(0, $companyTotals);

        $debtHtml = $debtProvider->render([
            'rows' => [
                [
                    'BookingId' => 'BK1', 'Room' => '101', 'CompanyId' => 1, 'CompanyName' => 'Cty 1',
                    'ArrivalDate' => '01/05/2026', 'DepartureDate' => '02/05/2026', 'Description' => 'Room',
                    'TotalAmount' => 400000, 'Date' => '01/05/2026', 'DateGroup' => '01/05/2026',
                    'Username' => 'admin', 'PaidMarker' => '', 'MaxDebt' => 1000000, 'RemainingAmount' => 300000,
                    'SettlementDetails' => [['Date' => '01/05/2026', 'PaymentMethod' => 'TM', 'Reference' => 'TT1', 'Amount' => 100000, 'Username' => 'admin']],
                ],
                [
                    'BookingId' => 'BK2', 'Room' => '102', 'CompanyId' => 2, 'CompanyName' => 'Cty 2',
                    'ArrivalDate' => '01/05/2026', 'DepartureDate' => '02/05/2026', 'Description' => 'Room',
                    'TotalAmount' => 600000, 'Date' => '01/05/2026', 'DateGroup' => '01/05/2026',
                    'Username' => 'admin', 'PaidMarker' => '', 'MaxDebt' => 2000000, 'RemainingAmount' => 600000,
                    'SettlementDetails' => [],
                ],
            ],
            'company_summary' => [
                ['CompanyName' => 'Cty 1', 'TotalAmount' => 400000, 'PaidAmount' => 100000, 'RemainingAmount' => 300000],
                ['CompanyName' => 'Cty 2', 'TotalAmount' => 600000, 'PaidAmount' => 0, 'RemainingAmount' => 600000],
            ],
            'totals' => ['TotalAmount' => 1000000, 'PaidAmount' => 100000, 'RemainingAmount' => 900000],
            'parameters' => ['p_from_date' => '01/05/2026', 'p_to_date' => '01/05/2026', 'p_group_by_date' => true, 'p_show_settlements' => true],
            'hotel' => ['logo' => '', 'address' => 'Address'],
            'report' => ['generated_by' => 'Admin', 'generated_date' => '01/05/2026'],
        ], $renderer);

        $debtBody = preg_replace('~.*<body[^>]*>(.*)</body>.*~s', '$1', $debtHtml);
        $this->assertSame(1, substr_count($debtBody, 'company-total-row'));
        $this->assertSame(1, substr_count($debtBody, 'settlement-header-row'));
        $this->assertStringContainsString('1,000,000', $debtBody);
        $this->assertStringContainsString('.settlement-header-row td { background: #e2e8f0 !important; font-weight: 700 !important;', $debtHtml);
        $this->assertStringContainsString('.company-total-row td', $debtHtml);

        $arrivingSource = file_get_contents(database_path('report_templates/arriving_rooms_reference.php'));
        $this->assertIsString($arrivingSource);
        $this->assertStringNotContainsString('arrival_grand_total', $arrivingSource);
        $this->assertStringNotContainsString('Tổng số dòng:', $arrivingSource);
    }

    public function test_migration_updates_all_hk_company_debt_and_arriving_templates_and_procedures(): void
    {
        $migrationPath = database_path('migrations/2026_12_16_100000_complete_reports_562_563_566_584_582.php');
        $this->assertFileExists($migrationPath);

        $source = file_get_contents($migrationPath);
        $this->assertIsString($source);
        $this->assertStringContainsString('p_show_details TINYINT', $source);
        $this->assertStringContainsString('DetailSTT', $source);
        $this->assertStringContainsString('BillGroupKey', $source);
        $this->assertStringContainsString('ItemDiscount', $source);
        $this->assertStringContainsString('StandardRate', $source);
        $this->assertStringContainsString('COMPANY_DEBT_LEGACY_DTX_V3', $source);
        $this->assertStringContainsString('ARRIVING_ROOMS_STANDARD', $source);
        $this->assertStringContainsString('arrival_grand_total', $source);

        $repairMigrationPath = database_path('migrations/2026_12_16_120000_fix_company_debt_summary_maxdebt_and_pdf_layouts.php');
        $this->assertFileExists($repairMigrationPath);

        $repairSource = file_get_contents($repairMigrationPath);
        $this->assertIsString($repairSource);
        $this->assertStringContainsString('COALESCE(NULLIF(c.max_debt, 0), c.legacy_re_credit_limit, 0) AS MaxDebt', $repairSource);
        $this->assertStringContainsString('repairCompanyDebtTemplates', $repairSource);
        $this->assertStringContainsString('syncHousekeepingPdfCssAndHtml', $repairSource);
    }
}
