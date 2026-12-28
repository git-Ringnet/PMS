<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ReportDefinitionController;
use App\Models\ReportDefinition;
use App\Models\Template;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use ReflectionMethod;
use Tests\TestCase;

class TcBcLt01And04ParityReportTest extends TestCase
{
    public function test_mark_booking_references_wires_checkout_links_for_debt_and_service_bill_reports(): void
    {
        $controller = app(ReportDefinitionController::class);
        $method = new ReflectionMethod($controller, 'markBookingReferences');
        $method->setAccessible(true);

        $paidHtml = $method->invoke($controller, '<td>{{row.BookingId}}</td>', new ReportDefinition(['code' => 'PAID_COMPANY_DEBTS']));
        $this->assertStringContainsString('data-pms-booking="{{row.BookingId}}"', $paidHtml);
        $this->assertStringContainsString('data-pms-target="checkout"', $paidHtml);
        $this->assertStringContainsString('data-pms-room="{{row.CheckoutRoomId}}"', $paidHtml);

        $summaryHtml = $method->invoke($controller, '<td>{{row.BookingCode}}</td>', new ReportDefinition(['code' => 'SUMMARY_SERVICE_INVOICES']));
        $this->assertStringContainsString('data-pms-booking="{{row.BookingCode}}"', $summaryHtml);
        $this->assertStringContainsString('data-pms-target="checkout"', $summaryHtml);
        $this->assertStringContainsString('data-pms-room="{{row.CheckoutRoomId}}"', $summaryHtml);

        $unpaidHtml = $method->invoke($controller, '<td>{{row.BookingId}}</td>', new ReportDefinition(['code' => 'UNPAID_SERVICE_BILLS']));
        $this->assertStringContainsString('data-pms-booking="{{row.CheckoutBookingCode}}"', $unpaidHtml);
        $this->assertStringContainsString('data-pms-target="checkout"', $unpaidHtml);
        $this->assertStringContainsString('data-pms-room="{{row.CheckoutRoomId}}"', $unpaidHtml);
    }

    /** Dòng 649: nhấp đúp Mã ĐK hoặc Phòng mở hóa đơn của đăng ký hoặc của đúng phòng. */
    public function test_departure_revenue_opens_checkout_of_booking_or_room(): void
    {
        $controller = app(ReportDefinitionController::class);
        $method = new ReflectionMethod($controller, 'markBookingReferences');
        $method->setAccessible(true);
        $html = (require database_path('report_templates/revenue_by_departure_date_reference.php'))->html();
        $marked = $method->invoke($controller, $html, new ReportDefinition(['code' => 'REVENUE_BY_DEPARTURE_DATE']));

        $link = '<span class="pms-booking-ref" data-pms-booking="{{row.CodeBooking}}" data-pms-target="checkout" data-pms-room="{{row.CheckoutRoomId}}">';
        $this->assertStringContainsString($link.'{{row.CodeBooking}}</span>', $marked);
        $this->assertStringContainsString($link.'{{row.RoomNumber}}</span>', $marked);
    }

    public function test_paid_company_debts_rowspan_merges_in_html_and_excel_export(): void
    {
        $templateDef = (require database_path('report_templates/paid_company_debts_reference.php'))->definition();
        $renderer = app(TemplateRendererService::class);
        $enricher = app(ReportDatasetEnricher::class);

        $rawData = [
            'hotel' => ['name' => 'Khách sạn Kiểm Thử', 'address' => '01 Trần Phú', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '17/12/2026 10:00'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026'],
            'rows' => [
                [
                    'DebtRowKey' => 'DEBT-1001', 'DateGroup' => '15/08/2026', 'DateCN' => '10/08/2026', 'DateTT' => '15/08/2026',
                    'BookingId' => 'BK1001', 'Room' => '101', 'CheckoutRoomId' => 'R101', 'BookingName' => 'Đoàn A',
                    'Company' => 'Công Ty Du Lịch ABC', 'CompanyName' => 'Công Ty Du Lịch ABC',
                    'ArrivalDate' => '08/08/2026', 'DepartureDate' => '10/08/2026',
                    'AmountCN' => 5000000, 'AmountCNForTotal' => 5000000, 'AmountTT' => 2000000, 'RemainAmount' => 0,
                    'PaymentMethodCN' => 'AC', 'PaymentMethodTT' => 'BT', 'IsPaidMarker' => 'x',
                    'UserCN' => 'admin', 'UserTT' => 'admin', 'Description' => 'Đợt 1',
                ],
                [
                    'DebtRowKey' => 'DEBT-1001', 'DateGroup' => '15/08/2026', 'DateCN' => '10/08/2026', 'DateTT' => '15/08/2026',
                    'BookingId' => 'BK1001', 'Room' => '101', 'CheckoutRoomId' => 'R101', 'BookingName' => 'Đoàn A',
                    'Company' => 'Công Ty Du Lịch ABC', 'CompanyName' => 'Công Ty Du Lịch ABC',
                    'ArrivalDate' => '08/08/2026', 'DepartureDate' => '10/08/2026',
                    'AmountCN' => 5000000, 'AmountCNForTotal' => 0, 'AmountTT' => 3000000, 'RemainAmount' => 0,
                    'PaymentMethodCN' => 'AC', 'PaymentMethodTT' => 'CA', 'IsPaidMarker' => 'x',
                    'UserCN' => 'admin', 'UserTT' => 'admin', 'Description' => 'Đợt 2',
                ],
            ],
        ];

        $enriched = $enricher->enrich(new ReportDefinition(['code' => 'PAID_COMPANY_DEBTS']), $rawData);
        $html = $renderer->render($templateDef['content_html'], $templateDef['css'], $enriched);

        $this->assertStringContainsString('rowspan="2"', $html);
        $this->assertStringContainsString('data-pms-merged-continuation="1"', $html);
        $this->assertStringContainsString('Tổng:', $html);
        $this->assertStringContainsString('Tổng Ngày:', $html);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $html);

        $template = new Template([
            'name' => $templateDef['name'],
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6, 'margin_bottom' => 6, 'margin_left' => 5, 'margin_right' => 5,
        ]);
        $spreadsheet = app(ReportSpreadsheetExportService::class)->build($template, $html);
        $sheet = $spreadsheet->getActiveSheet();
        $merges = $sheet->getMergeCells();

        $verticalMergeFound = false;
        foreach ($merges as $range) {
            if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $range, $m) && $m[1] === $m[3] && ((int) $m[4] - (int) $m[2]) >= 1) {
                $verticalMergeFound = true;
                break;
            }
        }
        $this->assertTrue($verticalMergeFound, 'Excel export must preserve vertical rowspan merge for multi-settlement company debts.');
    }

    public function test_enricher_and_templates_for_group_a_and_group_b_revenue_reports(): void
    {
        $enricher = app(ReportDatasetEnricher::class);
        $renderer = app(TemplateRendererService::class);

        // 1. RECEPTION_REVENUE_ARMY dynamic NameVI summary (Task 594)
        $rra = $enricher->enrich(new ReportDefinition(['code' => 'RECEPTION_REVENUE_ARMY']), [
            'hotel' => ['name' => 'Hotel', 'address' => 'Addr', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '17/12/2026'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026'],
            'rows' => [
                ['NameVI' => 'Doanh Thu Phòng', 'DisplayName' => 'RoomRevenue', 'Amount' => 1000000],
                ['NameVI' => 'Doanh Thu Khác', 'DisplayName' => 'OtherRevenue', 'Amount' => 250000],
            ],
        ]);
        $this->assertCount(2, $rra['revenue_summary']);
        $this->assertSame('Doanh Thu Khác', $rra['revenue_summary'][1]['GroupName']);
        $this->assertSame(250000.0, $rra['revenue_summary'][1]['TotalAmount']);

        // 2. DAILY_SUMMARY 2-decimal OCC + "Đã hoàn tất" + blank PlanAmount
        $dsData = $enricher->enrich(new ReportDefinition(['code' => 'DAILY_SUMMARY']), [
            'hotel' => ['name' => 'Hotel', 'address' => 'Addr', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '17/12/2026'],
            'parameters' => ['p_date' => '2026-08-15'],
            'rows' => [
                ['SortOrder' => '1-1', 'Content' => 'Tổng doanh thu', 'DateAmount' => 47151302, 'MonthAmount' => 638863786, 'PlanAmount' => 0, 'Rate' => null, 'CustomText' => ''],
                ['SortOrder' => '3-1', 'Content' => 'Công suất phòng (OCC)/%', 'DateAmount' => 97.6744, 'MonthAmount' => null, 'PlanAmount' => null, 'Rate' => null, 'CustomText' => '97.67%'],
                ['SortOrder' => '6-2', 'Content' => 'Tình trạng cơ sở vật chất', 'DateAmount' => 1, 'MonthAmount' => null, 'PlanAmount' => null, 'Rate' => null, 'CustomText' => 'Đã hoàn tất'],
            ],
        ]);
        $this->assertSame('08/2026', $dsData['parameters']['p_month_label']);
        $this->assertSame('97.67%', $dsData['rows'][1]['DateAmountDisplay']);
        $this->assertSame('Đã hoàn tất', $dsData['rows'][2]['DateAmountDisplay']);
        $this->assertSame('', $dsData['rows'][0]['PlanAmountDisplay']);

        $dsDef = (require database_path('report_templates/daily_summary_reference.php'))->definition();
        $dsHtml = $renderer->render($dsDef['content_html'], $dsDef['css'], $dsData);
        $this->assertStringContainsString('97.67%', $dsHtml);
        $this->assertStringContainsString('Đã hoàn tất', $dsHtml);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $dsHtml);

        // 3. SALESPERSON_REVENUE_SUMMARY totals + drill payload + SALESPERSON_REVENUE_DETAIL grouping
        $spSummaryData = $enricher->enrich(new ReportDefinition(['code' => 'SALESPERSON_REVENUE_SUMMARY']), [
            'hotel' => ['name' => 'Hotel', 'address' => 'Addr', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '17/12/2026'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026', 'p_filter_mode' => 1],
            'rows' => [
                [
                    'SalesPersonCode' => 'KD1', 'SalesPersonName' => 'KD1',
                    'OccupancyRate' => 25.0, 'RoomNights' => 10, 'FocRoomNights' => 1, 'HuRoomNights' => 0,
                    'GuestQty' => 20, 'ActualADR' => 1000000, 'RackADR' => 1111111,
                    'RoomRevenue' => 8000000, 'FbRevenue' => 1500000, 'OtherRevenue' => 500000,
                    'RevWithoutTax' => 9259259, 'TotalRevenue' => 10000000,
                    'OriginalAmount' => 10000000, 'RoomAvailable' => 40,
                ],
            ],
        ]);
        $this->assertEquals(10, $spSummaryData['totals']['RoomNights']);
        $this->assertEquals(1, $spSummaryData['totals']['FocRoomNights']);
        $this->assertEquals(25.0, $spSummaryData['totals']['OccupancyRate']);
        $this->assertStringContainsString('SALESPERSON_REVENUE_DETAIL', (string) $spSummaryData['rows'][0]['DrillPayload']);

        $spSumDef = (require database_path('report_templates/salesperson_revenue_summary_reference.php'))->definition();
        $spSumHtml = $renderer->render($spSumDef['content_html'], $spSumDef['css'], $spSummaryData);
        $this->assertStringContainsString('data-pms-drill=', $spSumHtml);
        $this->assertStringContainsString('Phòng Miễn Phí', $spSumHtml);
        $this->assertStringContainsString('DT Không Gồm Thuế', $spSumHtml);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $spSumHtml);

        $spDetDef = (require database_path('report_templates/salesperson_revenue_detail_reference.php'))->definition();
        $spDetHtml = $renderer->render($spDetDef['content_html'], $spDetDef['css'], [
            'hotel' => ['name' => 'Hotel', 'address' => 'Addr', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '17/12/2026'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026'],
            'rows' => [[
                'BookingCode' => 'BK9001', 'BookingName' => 'Đoàn Test', 'ArrivalDate' => '10/08/2026', 'DepartureDate' => '12/08/2026',
                'RoomNights' => 2, 'FocRoomNights' => 0, 'Adults' => 4, 'Children' => 1,
                'CompanyName' => 'Công ty X', 'MarketSegment' => 'CORP', 'ArrOriginal' => 1200000, 'Arr' => 1000000,
                'RoomRevenue' => 2000000, 'FbRevenue' => 500000, 'OtherRevenue' => 0, 'TotalRevenue' => 2500000,
                'UserCreated' => 'admin', 'SalesPersonName' => 'KD1',
            ]],
        ]);
        $this->assertStringContainsString('BK9001', $spDetHtml);
        $this->assertStringContainsString('Tổng nhóm (KD1):', $spDetHtml);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $spDetHtml);

        // 4. SUMMARY_SERVICE_INVOICES portrait A4 + 3-level group order + ServiceName + CreatedAt
        $ssiDef = (require database_path('report_templates/summary_service_invoices_reference.php'))->definition();
        $this->assertSame('portrait', $ssiDef['page_orientation']);
        $ssiHtml = $renderer->render($ssiDef['content_html'], $ssiDef['css'], [
            'hotel' => ['name' => 'Hotel', 'address' => 'Addr', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '17/12/2026'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026', 'p_group_by_date' => 1, 'p_group_by_service' => 1],
            'rows' => [[
                'BookingCode' => 'BK2001', 'RoomNumber' => '305', 'ArrivalDate' => '01/08/2026', 'DepartureDate' => '03/08/2026',
                'GuestName' => 'Nguyễn Văn B', 'ServiceName' => 'Minibar', 'Description' => 'Nước suối x2',
                'Amount' => 60000, 'PaymentMethod' => 'CA', 'CompanyName' => 'Khách lẻ', 'CreatedAt' => '01/08/2026 09:30',
                'Note' => '', 'DateGroupHeader' => '01/08/2026', 'RevenueGroupName' => 'Doanh Thu Dịch Vụ', 'ServiceGroupHeader' => 'Dịch vụ: MB - Minibar',
            ]],
            'service_summary' => [['Label' => 'Doanh Thu Dịch Vụ', 'Amount' => 60000]],
        ]);
        $this->assertStringContainsString('Tên Dịch Vụ', $ssiHtml);
        $this->assertStringContainsString('Ngày Tạo', $ssiHtml);
        $this->assertStringContainsString('Nước suối x2', $ssiHtml);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $ssiHtml);

        // 5. REVENUE_ARMY has no hardcoded Quy Nhơn
        $raDef = (require database_path('report_templates/revenue_army_reference.php'))->definition();
        $this->assertStringNotContainsString('Quy Nhơn', $raDef['content_html']);
    }

    public function test_migrations_define_expected_procedures_and_filter_contracts(): void
    {
        $m100 = file_get_contents(database_path('migrations/2026_12_17_100000_complete_tc_bc_lt_01_paid_company_debts_and_hk_tax.php'));
        $m110 = file_get_contents(database_path('migrations/2026_12_17_110000_complete_tc_bc_lt_04_group_a_hkt_tasks.php'));
        $m120 = file_get_contents(database_path('migrations/2026_12_17_120000_complete_tc_bc_lt_04_group_b_parity.php'));

        $this->assertStringContainsString('rpt_paid_company_debts_legacy_army_v2', $m100);
        $this->assertStringContainsString('CheckoutRoomId', $m100);
        $this->assertStringContainsString('housekeeping_outlets', $m100);

        $this->assertStringContainsString('rpt_reception_revenue_army', $m110);
        $this->assertStringContainsString("sb.DepartmentId IN ('FO', 'HK')", $m110);
        $this->assertStringContainsString('rpt_summary_service_invoices', $m110);
        $this->assertStringContainsString('rpt_unpaid_service_bills', $m110);
        $this->assertStringContainsString('CheckoutBookingCode', $m110);
        $this->assertStringContainsString('rpt_two_period_revenue', $m110);
        $this->assertStringContainsString('COALESCE(sb.Edit, 0) = 0', $m110);

        $this->assertStringContainsString('rpt_revenue_army', $m120);
        $this->assertStringContainsString('booking_room_services', $m120);
        $this->assertStringContainsString('rpt_revenue_by_departure_date', $m120);
        $this->assertStringContainsString('rpt_daily_summary', $m120);
        $this->assertStringContainsString('rpt_salesperson_revenue_summary', $m120);
        $this->assertStringContainsString('rpt_salesperson_revenue_detail', $m120);
    }

    public function test_pdf_xlsx_docx_exports_succeed_for_updated_templates(): void
    {
        $export = app(ReportExportService::class);
        $renderer = app(TemplateRendererService::class);
        $def = (require database_path('report_templates/salesperson_revenue_summary_reference.php'))->definition();

        $data = [
            'hotel' => ['name' => 'Hotel Test', 'address' => '01 Test', 'logo' => ''],
            'report' => ['name' => $def['name'], 'generated_by' => 'admin', 'generated_at' => '17/12/2026 10:00'],
            'parameters' => ['p_from_date' => '01/08/2026', 'p_to_date' => '31/08/2026'],
            'fields' => [['name' => 'SalesPersonCode'], ['name' => 'SalesPersonName'], ['name' => 'TotalRevenue']],
            'rows' => [[
                'SalesPersonCode' => 'KD1', 'SalesPersonName' => 'Nguyễn A', 'OccupancyRate' => 10,
                'RoomNights' => 5, 'FocRoomNights' => 0, 'GuestQty' => 10, 'ActualADR' => 1000000, 'RackADR' => 1000000,
                'RoomRevenue' => 5000000, 'FbRevenue' => 0, 'OtherRevenue' => 0, 'RevWithoutTax' => 4629630, 'TotalRevenue' => 5000000,
                'DrillPayload' => '{}',
            ]],
            'totals' => [
                'OccupancyRate' => 10, 'RoomNights' => 5, 'FocRoomNights' => 0, 'GuestQty' => 10,
                'ActualADR' => 1000000, 'RackADR' => 1000000, 'RoomRevenue' => 5000000,
                'FbRevenue' => 0, 'OtherRevenue' => 0, 'RevWithoutTax' => 4629630, 'TotalRevenue' => 5000000,
            ],
        ];
        $html = $renderer->render($def['content_html'], $def['css'], $data);
        $template = new Template([
            'name' => $def['name'], 'page_size' => 'A4', 'page_orientation' => 'landscape',
            'margin_top' => 6, 'margin_bottom' => 6, 'margin_left' => 4, 'margin_right' => 4,
        ]);

        $pdf = $export->download('pdf', $template, $data, $html, 'SALESPERSON_REVENUE_SUMMARY');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        foreach (['xlsx', 'docx'] as $format) {
            $resp = $export->download($format, $template, $data, $html, 'SALESPERSON_REVENUE_SUMMARY');
            ob_start();
            $resp->sendContent();
            $bytes = ob_get_clean();
            $this->assertStringStartsWith('PK', $bytes);
        }
    }
}
