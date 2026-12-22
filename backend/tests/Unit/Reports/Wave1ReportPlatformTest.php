<?php

namespace Tests\Unit\Reports;

use App\Http\Controllers\Api\ReportDefinitionController;
use App\Models\ReportDefinition;
use App\Models\Template;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

class Wave1ReportPlatformTest extends TestCase
{
    public function test_pdf_export_uses_dejavu_sans_for_all_reports_not_only_tc11(): void
    {
        $service = app(ReportExportService::class);
        $method = new ReflectionMethod($service, 'preparePdfHtml');

        $rawHtml = '<!doctype html><html><head><style>body { font-family: Arial, sans-serif; }</style></head><body><div class="hotel-header"><div>Logo</div><div>Địa chỉ: Nha Trang</div></div></body></html>';
        foreach (['COMPANY_OCCUPANCY', 'DUE_OUT_ROOMS', 'TWO_PERIOD_REVENUE', 'SALESPERSON_REVENUE_SUMMARY'] as $code) {
            $prepared = $method->invoke($service, $rawHtml, $code);
            $this->assertStringContainsString('DejaVu Sans', $prepared, $code);
            $this->assertStringContainsString('id="pms-pdf-override"', $prepared, $code);
            $this->assertStringContainsString('display: table !important;', $prepared, $code);
        }
    }

    public function test_spreadsheet_exporter_enables_numeric_and_percent_cells_by_default_and_protects_codes(): void
    {
        $exporter = app(ReportSpreadsheetExportService::class);
        $html = <<<'HTML'
<!doctype html><html><body>
<table>
  <thead><tr><th>Mã ĐK</th><th>Phòng</th><th>Công Suất</th><th>Doanh Thu</th><th>SĐT</th></tr></thead>
  <tbody>
    <tr>
      <td data-pms-booking="BK001">BK001</td>
      <td>0102</td>
      <td style="text-align: right">14.53%</td>
      <td style="text-align: right">1,250,500.5</td>
      <td>0901234567</td>
    </tr>
  </tbody>
</table>
</body></html>
HTML;

        $sheet = $exporter->build(new Template(['name' => 'DefaultNumeric']), $html)->getActiveSheet();

        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        $this->assertSame('BK001', $sheet->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertSame('0102', $sheet->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('C2')->getDataType());
        $this->assertEqualsWithDelta(0.1453, (float) $sheet->getCell('C2')->getValue(), 0.00001);
        $this->assertSame('0.00%', $sheet->getStyle('C2')->getNumberFormat()->getFormatCode());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('D2')->getDataType());
        $this->assertEqualsWithDelta(1250500.5, (float) $sheet->getCell('D2')->getValue(), 0.0001);
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('E2')->getDataType());
        $this->assertSame('0901234567', $sheet->getCell('E2')->getValue());

        // Explicit opt-out restores string cells
        $optOutSheet = $exporter->build(new Template(['css' => '/* pms-excel-numeric:off */']), $html)->getActiveSheet();
        $this->assertSame(DataType::TYPE_STRING, $optOutSheet->getCell('D2')->getDataType());
    }

    public function test_two_period_revenue_marks_register_id2_with_checkout_room_attributes(): void
    {
        $controller = app(ReportDefinitionController::class);
        $method = new ReflectionMethod($controller, 'markBookingReferences');

        $html = '<td>{{row.RegisterID2}}</td>';
        $marked = $method->invoke($controller, $html, new ReportDefinition(['code' => 'TWO_PERIOD_REVENUE']));

        $this->assertStringContainsString(
            '<span class="pms-booking-ref" data-pms-booking="{{row.RegisterID2}}" data-pms-target="checkout" data-pms-room="{{row.CheckoutRoomId}}">{{row.RegisterID2}}</span>',
            $marked
        );

        // Other reports must not accidentally wrap RegisterID2
        $other = $method->invoke($controller, $html, new ReportDefinition(['code' => 'COMPANY_OCCUPANCY']));
        $this->assertSame($html, $other);
    }

    public function test_salesperson_revenue_summary_exports_two_sheets_with_numeric_and_percent_cells(): void
    {
        $service = app(ReportExportService::class);
        $template = new Template([
            'name' => 'Báo cáo doanh thu theo người bán',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 4,
            'margin_right' => 4,
        ]);

        $data = [
            'parameters' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-11', 'p_filter_mode' => 2],
            'rows' => [
                [
                    'SalesPersonCode' => 'KD2',
                    'SalesPersonName' => 'Nguyễn Kinh Doanh',
                    'RoomNights' => 10,
                    'FocRoomNights' => 1,
                    'HuRoomNights' => 0,
                    'OccupancyRate' => 11.49,
                    'RackADR' => 800000,
                    'ActualADR' => 720000,
                    'RoomRevenue' => 7200000,
                    'OriginalAmount' => 7200000,
                    'TotalRevenue' => 7500000,
                    'RevWithoutTax' => 6944444,
                    'RoomAvailable' => 87,
                ],
            ],
            'detail_rows' => [
                [
                    'SalesPersonCode' => 'KD2',
                    'SalesPersonName' => 'Nguyễn Kinh Doanh',
                    'BookingCode' => 'BK9001',
                    'BookingName' => 'UAT Group',
                    'CompanyName' => 'UAT Travel',
                    'MarketSegment' => 'TA',
                    'ArrivalDate' => '01/09/2026',
                    'DepartureDate' => '11/09/2026',
                    'RoomNights' => 10,
                    'FocRoomNights' => 1,
                    'HuRoomNights' => 0,
                    'UserCreated' => 'admin',
                    'UserCreatedName' => 'Quản trị viên',
                    'RackADR' => 800000,
                    'ActualADR' => 720000,
                    'RoomRevenue' => 7200000,
                    'FbRevenue' => 100000,
                    'OtherRevenue' => 200000,
                    'TotalRevenue' => 7500000,
                    'Adults' => 18,
                    'Children' => 2,
                ],
            ],
            'totals' => [
                'OccupancyRate' => 11.49,
                'RoomNights' => 10,
                'FocRoomNights' => 1,
                'RackADR' => 800000,
                'ActualADR' => 720000,
                'TotalRevenue' => 7500000,
                'RevWithoutTax' => 6944444,
            ],
        ];

        $spreadsheet = $service->buildSalespersonTwoSheetWorkbook($template, $data);
        $this->assertSame(['Tổng hợp', 'Chi tiết'], $spreadsheet->getSheetNames());

        $summary = $spreadsheet->getSheetByName('Tổng hợp');
        $this->assertSame('Người Bán', $summary->getCell('A4')->getValue());
        $this->assertSame('Doanh Thu Không Bao Gồm Thuế', $summary->getCell('H4')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $summary->getCell('B5')->getDataType());
        $this->assertSame(10.0, (float) $summary->getCell('B5')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $summary->getCell('D5')->getDataType());
        $this->assertEqualsWithDelta(0.1149, (float) $summary->getCell('D5')->getValue(), 0.00001);
        $this->assertSame('0.00%', $summary->getStyle('D5')->getNumberFormat()->getFormatCode());

        $detail = $spreadsheet->getSheetByName('Chi tiết');
        $this->assertSame('Người Bán', $detail->getCell('A4')->getValue());
        $this->assertSame('Mã ĐK', $detail->getCell('B4')->getValue());
        $this->assertSame('Trẻ Em', $detail->getCell('Q4')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $detail->getCell('B5')->getDataType());
        $this->assertSame('BK9001', $detail->getCell('B5')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $detail->getCell('O5')->getDataType());
        $this->assertSame(7500000.0, (float) $detail->getCell('O5')->getValue());

        // Must NOT contain Spa or Showroom columns
        $headers = [];
        for ($c = 'A'; $c <= 'Q'; $c++) {
            $headers[] = strtolower((string) $detail->getCell($c.'4')->getValue());
        }
        foreach ($headers as $header) {
            $this->assertStringNotContainsString('spa', $header);
            $this->assertStringNotContainsString('showroom', $header);
        }

        // Streamed download must produce valid XLSX ZIP archive with 2 sheets
        $response = $service->download('xlsx', $template, $data, '', 'SALESPERSON_REVENUE_SUMMARY');
        ob_start();
        $response->sendContent();
        $binary = ob_get_clean();
        $this->assertStringStartsWith('PK', $binary);

        $tmp = tempnam(sys_get_temp_dir(), 'pms-sp-');
        file_put_contents($tmp, $binary);
        $zip = new \ZipArchive();
        try {
            $this->assertTrue($zip->open($tmp) === true);
            $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
            $this->assertNotFalse($zip->locateName('xl/worksheets/sheet2.xml'));
            $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
            $this->assertStringContainsString('Tổng hợp', $workbookXml);
            $this->assertStringContainsString('Chi tiết', $workbookXml);
        } finally {
            $zip->close();
            @unlink($tmp);
        }
    }

    public function test_template_renderer_unifies_number_formatting_and_hotel_info_font_size(): void
    {
        $renderer = app(TemplateRendererService::class);
        $html = $renderer->render(
            '<div class="report-header"><div class="hotel-information">Info</div></div><p>{{row.IntVal|number}}|{{row.DecVal|number}}|{{row.PctVal|percent}}</p>',
            '',
            ['row' => ['IntVal' => 1234567, 'DecVal' => 14636734.96, 'PctVal' => 14.5]]
        );

        $this->assertStringContainsString('1,234,567|14,636,734.96|14.50%', $html);
        $this->assertStringContainsString('font-size: 10.5px !important;', $html);
    }
}
