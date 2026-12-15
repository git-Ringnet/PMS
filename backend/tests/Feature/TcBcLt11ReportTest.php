<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BookingRoomServiceController;
use App\Http\Controllers\Api\ReportDefinitionController;
use App\Models\ReportDefinition;
use App\Models\ServiceBill;
use App\Models\Template;
use App\Models\User;
use App\Services\Reports\DepositsSaleDataAdapter;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\Reports\TotalRevenueDataAdapter;
use App\Services\RoomAvailabilityService;
use App\Services\TemplateRendererService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use ReflectionMethod;
use Tests\TestCase;

class TcBcLt11ReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tc11_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('tc11_test');
        DB::statement('CREATE TABLE report_definitions (id INTEGER PRIMARY KEY, code TEXT, parameter_ui_schema TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE report_data_sources (id INTEGER PRIMARY KEY, object_name TEXT, field_schema TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE templates (id INTEGER PRIMARY KEY, report TEXT, content_html TEXT, content_json TEXT, css TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE report_definition_template (report_definition_id INTEGER, template_id INTEGER)');
    }

    public function test_filter_defaults_and_sources_apply_only_to_the_assigned_reports(): void
    {
        $old = [['name' => 'p_from_date', 'control' => 'date', 'default' => 'current_date']];
        $original = [...$old, ['name' => 'p_guest_type', 'control' => 'text', 'default' => '']];
        DB::table('report_definitions')->insert([
            ['id' => 1, 'code' => 'NATIONALITY_STATISTICS', 'parameter_ui_schema' => json_encode($original)],
            ['id' => 2, 'code' => 'MANAGEMENT_REVENUE_STATISTICS', 'parameter_ui_schema' => json_encode($old)],
        ]);
        $migration = require database_path('migrations/2026_12_15_110000_align_frontdesk_report_dates_tc_bc_lt_11.php');
        $migration->up();
        $changed = json_decode(DB::table('report_definitions')->where('id', 1)->value('parameter_ui_schema'), true);
        $this->assertSame('$today', $changed[0]['default']);
        $this->assertSame('report-guest-types', $changed[1]['options_source']);
        $this->assertSame(json_encode($old), DB::table('report_definitions')->where('id', 2)->value('parameter_ui_schema'));
        $migration->down();
        $this->assertSame($original, json_decode(DB::table('report_definitions')->where('id', 1)->value('parameter_ui_schema'), true));
    }

    public function test_371_renders_booking_cell_and_subtotals_and_leaves_shared_templates_unchanged(): void
    {
        $code = 'SERVICE_REVENUE_DETAIL';
        $definition = (require database_path('report_templates/service_revenue_detail_reference.php'))->definition();
        $template = [
            'report' => $code.'_REFERENCE',
            'content_html' => $definition['content_html'],
            'content_json' => json_encode($definition['content_json']),
            'css' => $definition['css'],
        ];
        DB::table('templates')->insert([['id' => 1] + $template, ['id' => 2] + $template]);
        DB::table('report_definitions')->insert([['id' => 1, 'code' => $code], ['id' => 2, 'code' => 'SUMMARY_SERVICE_INVOICES']]);
        DB::table('report_definition_template')->insert([
            ['template_id' => 1, 'report_definition_id' => 1],
            ['template_id' => 2, 'report_definition_id' => 1],
            ['template_id' => 2, 'report_definition_id' => 2],
        ]);

        $migration = require database_path('migrations/2026_12_15_112000_align_frontdesk_report_templates_tc_bc_lt_11.php');
        $migration->up();
        $updated = DB::table('templates')->find(1);
        $table = json_decode($updated->content_json, true)['detail'][0];
        $this->assertSame('table', $table['type']);
        $this->assertSame(['BillDate', 'ServiceName'], array_column($table['groups'], 'field'));
        $this->assertCount(17, $table['columns']);
        $migration->up();
        $this->assertSame($updated->content_html, DB::table('templates')->find(1)->content_html);
        $this->assertSame($template['content_html'], DB::table('templates')->find(2)->content_html);

        $controller = app(ReportDefinitionController::class);
        $markBooking = new ReflectionMethod($controller, 'markBookingReferences');
        $markup = $markBooking->invoke($controller, $updated->content_html, new ReportDefinition(['code' => $code]));
        $data = app(TotalRevenueDataAdapter::class)->adaptDetail(['rows' => [
            ['BillDate' => '12/12/2026', 'BookingCode' => 'BK123', 'CheckoutRoomId' => 'RR1', 'ServiceName' => 'Giặt là', 'Amount' => 160000],
            ['BillDate' => '12/12/2026', 'BookingCode' => 'BK123', 'CheckoutRoomId' => '', 'ServiceName' => 'Tiền phòng', 'Amount' => 340000],
        ]]);
        $html = app(TemplateRendererService::class)->render($markup, $updated->css, $data);
        $this->assertStringContainsString('data-pms-booking="BK123" data-pms-target="checkout" data-pms-room="RR1"', $html);
        $this->assertStringNotContainsString('data-pms-booking="<', $html);
        $this->assertStringContainsString('Ngày: 12/12/2026', $html);
        $this->assertStringContainsString('Tổng doanh thu theo ngày', $html);
        $this->assertEquals(500000, array_sum(array_column($data['service_summary'], 'Amount')));

        $migration->down();
        $this->assertSame($template['content_html'], DB::table('templates')->find(1)->content_html);
        $this->assertSame(json_decode($template['content_json'], true), json_decode(DB::table('templates')->find(1)->content_json, true));
    }

    public function test_354_counts_breakfast_only_once_in_fb_subtotal_and_preserves_detail_columns(): void
    {
        $result = app(TotalRevenueDataAdapter::class)->adapt(['rows' => [[
            'period_code' => 'DAY', 'business_date' => '2026-09-01', 'department_id' => 'FB',
            'service_id' => 'BD', 'is_room_bill' => 0, 'amount' => 90000,
        ]]]);
        $day = $result['revenue']['days'][0];
        $this->assertEquals(90000, $day['BF']);
        $this->assertEquals(90000, $day['Others']);
        $this->assertEquals(90000, $day['FB']);
        $this->assertEquals(90000, $day['Total']);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $result['revenue']['chart_image']);
    }

    public function test_354_and_371_keep_money_as_numeric_excel_cells_with_the_original_fraction(): void
    {
        $renderer = app(TemplateRendererService::class);
        $exporter = app(ReportSpreadsheetExportService::class);
        $marker = '/* pms-number-format:en-us-decimal */';
        $dataset = app(TotalRevenueDataAdapter::class)->adapt([
            'parameters' => ['p_amount_type' => 'NOT_VAT'],
            'rows' => [
                ['period_code' => 'DAY', 'business_date' => '2026-09-01', 'department_id' => 'FO',
                    'service_id' => 'RM', 'is_room_bill' => 1, 'amount' => '1180.00', 'original_rate' => '1000.125'],
                ['period_code' => 'DAY', 'business_date' => '2026-09-01', 'department_id' => 'FO',
                    'service_id' => 'RM', 'is_room_bill' => 1, 'amount' => '2.00', 'original_rate' => '1.125'],
            ],
        ]);
        $this->assertEqualsWithDelta(1001.25, $dataset['revenue']['sum']['Total'], 0.00001);
        $markup = <<<'HTML'
<table><tbody><tr>
<td data-pms-value-type="number">{{revenue.sum.Total|number}}</td>
<td data-pms-value-type="number">{{row.OriginalRate|number}}</td>
<td data-pms-value-type="number">{{row.Amount|number}}</td>
</tr></tbody></table>
HTML;
        $dataset['row'] = ['OriginalRate' => '1.125', 'Amount' => '-42.625'];
        $html = $renderer->render($markup, $marker, $dataset);
        $this->assertStringContainsString('>1,001.25</td>', $html);
        $this->assertStringContainsString('>1.125</td>', $html);
        $sheet = $exporter->build(new Template(['css' => $marker]), $html)->getActiveSheet();
        $numberCells = array_values(array_filter($sheet->getCellCollection()->getCoordinates(), fn ($cell) =>
            $sheet->getCell($cell)->getDataType() === DataType::TYPE_NUMERIC
        ));
        $this->assertCount(3, $numberCells);
        $this->assertSame([1001.25, 1.125, -42.625], array_map(fn ($cell) => $sheet->getCell($cell)->getValue(), $numberCells));
        $sheet->setCellValue('D10', '=SUM('.implode(',', $numberCells).')');
        $this->assertEqualsWithDelta(959.75, $sheet->getCell('D10')->getCalculatedValue(), 0.00001);

        $legacy = '/* pms-number-format:legacy-comma */';
        $oldHtml = $renderer->render($markup, $legacy, $dataset);
        $this->assertStringContainsString('>1,001</td>', $oldHtml);
        $oldSheet = $exporter->build(new Template(['css' => $legacy]), $oldHtml)->getActiveSheet();
        $oldValues = array_map(fn ($cell) => $oldSheet->getCell($cell)->getValue(), $oldSheet->getCellCollection()->getCoordinates());
        $this->assertContains(1001.0, $oldValues);
    }

    public function test_355_negative_line_records_operation_details_without_changing_its_origin(): void
    {
        $operator = new User(['username' => 'cashier-confirmation']);
        $operator->id = 7;
        $this->actingAs($operator);
        $this->travelTo(Carbon::parse('2026-12-15 13:44:36'));
        $availability = $this->mock(RoomAvailabilityService::class);
        $availability->shouldReceive('getSystemDate')->once()->andReturn(Carbon::parse('2026-12-14'));
        $negative = new ServiceBill([
            'Date' => '2026-12-08 00:00:00', 'OpenTime' => '16:53', 'Username' => 'original-cashier',
            'CreatedUser' => 'original-cashier', 'Amount' => -90000, 'RegisterId1' => 11,
            'RegisterID2' => 12, 'Pack1' => '291', 'Status' => 4,
        ]);
        $controller = new BookingRoomServiceController($availability);
        (new ReflectionMethod($controller, 'stampReversalLineAtSystemDate'))->invoke($controller, $negative);
        $this->assertSame('2026-12-14 00:00:00', $negative->Date);
        $this->assertSame('13:44', $negative->OpenTime);
        $this->assertSame('cashier-confirmation', $negative->Username);
        $this->assertSame('cashier-confirmation', $negative->CreatedUser);
        $this->assertSame(7, $negative->user_id);
        $this->assertSame('291', $negative->Pack1);
        $this->assertEquals(-90000, $negative->Amount);
        $this->assertSame(12, $negative->RegisterID2);
    }

    public function test_370_updates_starlet_print_and_designer_templates_together(): void
    {
        $code = 'STARLET_ROOM_FORECAST';
        $reference = require database_path('report_templates/starlet_room_forecast_reference.php');
        DB::table('report_definitions')->insert(['id' => 1, 'code' => $code]);
        DB::table('templates')->insert([
            'id' => 1, 'report' => $code.'_REFERENCE', 'content_html' => $reference->html(),
            'content_json' => json_encode($reference->blocks()), 'css' => $reference->css(),
        ]);
        DB::table('report_definition_template')->insert(['template_id' => 1, 'report_definition_id' => 1]);

        $migration = require database_path('migrations/2026_12_15_112000_align_frontdesk_report_templates_tc_bc_lt_11.php');
        $migration->up();
        $result = DB::table('templates')->find(1);
        $designer = json_decode($result->content_json, true);
        $columns = $designer['detail'][0]['columns'];
        $this->assertSame(['row.SeriRooms', 'row.ALOS'], array_column(array_slice($columns, -2), 'value'));
        $this->assertCount(count($columns), $designer['detail'][0]['customRows'][0]['cells']);
        $this->assertStringContainsString('<th>SERI</th><th>ALOS</th>', $result->content_html);
        $migration->up();
        $this->assertSame($result->content_html, DB::table('templates')->find(1)->content_html);
        $migration->down();
        $rolledBack = DB::table('templates')->find(1);
        $this->assertSame($reference->html(), $rolledBack->content_html);
        $this->assertSame($reference->blocks(), json_decode($rolledBack->content_json, true));
    }

    public function test_368_prints_increases_and_decreases_as_separate_guest_counts(): void
    {
        $reference = require database_path('report_templates/accommodation_report_dk13_reference.php');
        $original = $reference->definition();
        DB::table('report_definitions')->insert(['id' => 1, 'code' => 'ACCOMMODATION_REPORT_DK13']);
        DB::table('templates')->insert([
            'id' => 1, 'report' => $original['report'], 'content_html' => $original['content_html'],
            'content_json' => json_encode($original['content_json']), 'css' => $original['css'],
        ]);
        DB::table('report_definition_template')->insert(['template_id' => 1, 'report_definition_id' => 1]);

        $migration = require database_path('migrations/2026_12_15_112000_align_frontdesk_report_templates_tc_bc_lt_11.php');
        $migration->up();
        $template = DB::table('templates')->find(1);
        $blocks = json_decode($template->content_json, true);
        $this->assertSame(['Quốc Tịch', 'Số Lượt Khách Lưu Trú', 'Tăng', 'Giảm', 'Ghi Chú'], array_column($blocks['detail'][0]['columns'], 'header'));
        $html = app(TemplateRendererService::class)->render($template->content_html, $template->css, ['rows' => [
            ['Nationality' => 'Chưa xác định', 'NumGuestCurrent' => 1, 'IncreaseCount' => 1, 'DecreaseCount' => null],
            ['Nationality' => 'VNM', 'NumGuestCurrent' => 9, 'IncreaseCount' => null, 'DecreaseCount' => 47],
        ]]);
        $this->assertStringContainsString('<th>Tăng</th><th>Giảm</th>', $html);
        $this->assertMatchesRegularExpression('/<tfoot>.*?>10<\/td>.*?>1<\/td>.*?>47<\/td>.*?<\/tfoot>/s', $html);
        $migration->down();
        $this->assertSame($original['content_html'], DB::table('templates')->find(1)->content_html);
        $this->assertSame($original['content_json'], json_decode(DB::table('templates')->find(1)->content_json, true));
    }

    public function test_366_previews_and_exports_the_same_three_tables(): void
    {
        $reference = require database_path('report_templates/nationality_statistics_reference.php');
        $data = app(ReportDatasetEnricher::class)->enrich(new ReportDefinition(['code' => 'NATIONALITY_STATISTICS']), [
            'rows' => [
                ['RowKind' => 'COUNTRY', 'FirstNameNationality' => 'Vietnam', 'Quantity' => 1, 'GuestNight' => 0],
                ['RowKind' => 'PROVINCE', 'FirstNameNationality' => 'Vietnam - Hà Nội', 'Quantity' => 1, 'GuestNight' => 0],
                ['RowKind' => 'GUEST', 'GuestNight' => 0, 'GuestDetails' => json_encode([
                    'GuestName' => 'Khách giả lập <test>', 'IdentityNumber' => '001234',
                ])],
            ],
        ]);
        $this->assertCount(1, $data['rows']);
        $this->assertCount(1, $data['guest_details']);
        $html = app(TemplateRendererService::class)->render($reference->guestTablesHtml(), $reference->css(), $data);
        $this->assertStringContainsString('Khách giả lập &lt;test&gt;', $html);
        $template = new Template(['name' => 'Báo cáo 366', 'css' => $reference->css()]);
        $sheet = app(ReportSpreadsheetExportService::class)->build($template, $html)->getActiveSheet();
        $idCell = collect($sheet->getCellCollection()->getCoordinates())->first(fn ($cell) => $sheet->getCell($cell)->getValue() === '001234');
        $this->assertNotNull($idCell);
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($idCell)->getDataType());

        $response = app(ReportExportService::class)->download('docx', $template, $data, $html, 'NATIONALITY_STATISTICS');
        $path = tempnam(sys_get_temp_dir(), 'pms-tc11-word-');
        $archive = new \ZipArchive();
        $opened = false;
        try {
            ob_start();
            try {
                $response->sendContent();
                $content = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            file_put_contents($path, $content);
            $opened = $archive->open($path) === true;
            $this->assertTrue($opened);
            $word = $archive->getFromName('word/document.xml');
            $this->assertSame(3, substr_count($word, '<w:tbl>'));
            $this->assertStringContainsString('Khách giả lập &lt;test&gt;', $word);
            $this->assertStringContainsString('001234', $word);
            $this->assertStringContainsString('Vietnam - Hà Nội', $word);
        } finally {
            if ($opened) {
                $archive->close();
            }
            unlink($path);
        }
    }

    public function test_367_keeps_thirteen_columns_in_print_and_designer(): void
    {
        $code = 'ACCOMMODATION_REGISTER_DK14';
        $reference = require database_path('report_templates/accommodation_register_dk14_reference.php');
        $original = $reference->definition();
        DB::table('report_definitions')->insert(['id' => 1, 'code' => $code]);
        DB::table('templates')->insert([
            'id' => 1, 'report' => $original['report'], 'content_html' => $original['content_html'],
            'content_json' => json_encode($original['content_json']), 'css' => $original['css'],
        ]);
        DB::table('report_definition_template')->insert(['template_id' => 1, 'report_definition_id' => 1]);

        $migration = require database_path('migrations/2026_12_15_112000_align_frontdesk_report_templates_tc_bc_lt_11.php');
        $migration->up();
        $template = DB::table('templates')->find(1);
        $designer = json_decode($template->content_json, true);
        $this->assertCount(13, $designer['detail'][0]['columns']);
        $body = app(TemplateRendererService::class)->render($template->content_html, $template->css, [
            'summary' => ['row_count' => 1],
            'rows' => [['FemaleBirthday' => '12/03/2000', 'ArrivalStamp' => '13:35 28/08/2026', 'IdentityDocument' => '001234']],
        ]);
        $this->assertStringContainsString('13:35 28/08/2026', $body);
        $this->assertStringContainsString('>001234</td>', $body);
        $this->assertMatchesRegularExpression('/<tfoot>.*?colspan="12".*?>1<\/td>.*?<\/tfoot>/s', $body);
        $migration->down();
        $this->assertSame($original['content_html'], DB::table('templates')->find(1)->content_html);
    }

    public function test_352_removes_only_a_leading_copy_of_the_booking_code_from_guest_label(): void
    {
        $result = app(DepositsSaleDataAdapter::class)->adapt(['rows' => [
            ['BookingCode' => 'BK101', 'GuestInfo' => 'BK101 - Khách thử'],
            ['BookingCode' => 'BK101', 'GuestInfo' => 'BK1011 - Khách thử'],
            ['BookingCode' => '101', 'GuestInfo' => '101 - Khách thử'],
        ]]);
        $this->assertSame(['Khách thử', 'BK1011 - Khách thử', '101 - Khách thử'], array_column($result['rows'], 'GuestInfo'));
    }

    public function test_352_uses_payment_method_name_in_html_and_designer_and_rolls_back_cleanly(): void
    {
        $definition = (require database_path('report_templates/deposits_sale_reference.php'))->definition();
        DB::table('report_definitions')->insert(['id' => 1, 'code' => 'DEPOSITS_SALE']);
        DB::table('templates')->insert([
            'id' => 1, 'report' => 'DEPOSITS_SALE_REFERENCE', 'content_html' => $definition['content_html'],
            'content_json' => json_encode($definition['content_json']), 'css' => $definition['css'],
        ]);
        DB::table('report_definition_template')->insert(['template_id' => 1, 'report_definition_id' => 1]);

        $migration = require database_path('migrations/2026_12_15_112000_align_frontdesk_report_templates_tc_bc_lt_11.php');
        $migration->up();
        $template = DB::table('templates')->find(1);
        $blocks = json_decode($template->content_json, true, flags: JSON_THROW_ON_ERROR);
        $table = collect($blocks['detail'])->firstWhere('id', 'deposits_sale_table');
        $this->assertContains('row.PaymentMethodName', array_column($table['columns'], 'value'));
        $this->assertStringContainsString('>Hình Thức Thanh Toán</th>', $template->content_html);
        $this->assertStringContainsString('{{row.PaymentMethodName}}', $template->content_html);
        $migration->up();
        $this->assertSame($template->content_json, DB::table('templates')->find(1)->content_json);
        $migration->down();
        $this->assertSame($definition['content_html'], DB::table('templates')->find(1)->content_html);
        $this->assertSame($definition['content_json'], json_decode(DB::table('templates')->find(1)->content_json, true));
    }

    public function test_352_merges_currency_allocations_across_cashiers_and_keeps_six_columns(): void
    {
        $result = app(DepositsSaleDataAdapter::class)->adapt([
            'rows' => [
                ['PaymentMethod' => 'CA', 'PaymentMethodName' => 'Cash', 'Username' => 'sale1', 'CashAmount' => 0, 'DepositAmount' => 500000, 'PositiveAmount' => 500000, 'RefundAmount' => 0, 'Amount' => 500000],
                ['PaymentMethod' => 'CA', 'PaymentMethodName' => 'Cash', 'Username' => 'sale2', 'CashAmount' => 0, 'DepositAmount' => 300000, 'PositiveAmount' => 300000, 'RefundAmount' => 0, 'Amount' => 300000],
            ],
        ]);
        $this->assertCount(1, $result['currency_allocations']);
        $this->assertEquals(800000.0, $result['currency_allocations'][0]['DepositAmount']);

        $definition = (require database_path('report_templates/deposits_sale_reference.php'))->definition();
        DB::table('report_definitions')->insert(['id' => 1, 'code' => 'DEPOSITS_SALE', 'parameter_ui_schema' => '[]']);
        DB::table('templates')->insert([
            'id' => 1, 'report' => 'DEPOSITS_SALE_REFERENCE', 'content_html' => $definition['content_html'],
            'content_json' => json_encode($definition['content_json']), 'css' => $definition['css'],
        ]);
        DB::table('report_definition_template')->insert(['template_id' => 1, 'report_definition_id' => 1]);
        (require database_path('migrations/2026_12_15_112000_align_frontdesk_report_templates_tc_bc_lt_11.php'))->up();
        $m2 = require database_path('migrations/2026_12_15_121000_align_tc_bc_lt_11_templates_and_pdf_word.php');
        $m2->up();

        $updated = DB::table('templates')->find(1);
        $blocks = json_decode($updated->content_json, true);
        $alloc = collect($blocks['detail'])->firstWhere('id', 'deposits_sale_allocation');
        $this->assertCount(6, $alloc['columns']);
        $this->assertNotContains('item.CashierCode', array_column($alloc['columns'], 'value'));
        $this->assertStringNotContainsString('Mã Thu Ngân', $updated->content_html);

        $m2->down();
        $this->assertStringContainsString('Mã Thu Ngân', DB::table('templates')->find(1)->content_html);
    }

    public function test_353_splits_bank_transfer_and_credit_card_allocations_accurately(): void
    {
        $adapted = app(\App\Services\Reports\SalesInvoicesDataAdapter::class)->adapt([
            'rows' => [
                [
                    'BillID' => '1', 'PaymentID' => '1', 'InvoiceDateFormatted' => '10/12/2026',
                    'Amount' => 1000000, 'Cash' => 0, 'Card' => 1000000,
                    'BankCard' => 600000, 'CreditCard' => 400000,
                    'DPBankCard' => 0, 'DPCreditCard' => 0, 'PaymentMethod' => 'BT,CD',
                ],
            ],
        ]);
        $alloc = collect($adapted['currency_allocations'])->keyBy('Method');
        $this->assertEquals(600000.0, $alloc['Bank transfer/ Chuyển khoản']['CashierAmount']);
        $this->assertEquals(400000.0, $alloc['Credit Card/ Cà thẻ']['CashierAmount']);
    }

    public function test_365_and_370_apply_defaults_enrich_starlet_totals_and_preserve_decimals(): void
    {
        $mgmtParams = [['name' => 'p_from_date', 'control' => 'date', 'default' => 'current_date']];
        DB::table('report_definitions')->insert([
            ['id' => 1, 'code' => 'MANAGEMENT_REVENUE_STATISTICS', 'parameter_ui_schema' => json_encode($mgmtParams)],
            ['id' => 2, 'code' => 'STARLET_ROOM_FORECAST', 'parameter_ui_schema' => '[]'],
        ]);
        $m1 = require database_path('migrations/2026_12_15_120000_fix_tc_bc_lt_11_procedures_and_metadata.php');
        $m1->up();
        $updatedParams = json_decode(DB::table('report_definitions')->find(1)->parameter_ui_schema, true);
        $this->assertSame('$today', $updatedParams[0]['default']);
        $m1->down();
        $this->assertSame('current_date', json_decode(DB::table('report_definitions')->find(1)->parameter_ui_schema, true)[0]['default']);

        $enriched = app(ReportDatasetEnricher::class)->enrich(new ReportDefinition(['code' => 'STARLET_ROOM_FORECAST']), [
            'rows' => [
                ['InventoryAvailable' => 100, 'OccRooms' => 50, 'HouseUse' => 10, 'PaidOcc' => 40, 'TotalPax' => 100, 'RMRev' => 40000000],
            ],
        ]);
        $this->assertEquals(50.0, $enriched['starlet_totals']['PercentOcc']);
        $this->assertEquals(1000000.0, $enriched['starlet_totals']['AvgRate']);
        $this->assertEquals(400000.0, $enriched['starlet_totals']['RevPAR']);
        $this->assertEquals(0.5, $enriched['starlet_totals']['ALOS']);
    }

    public function test_tc_bc_lt_11_pdf_embeds_dejavu_and_docx_exports_structured_tables(): void
    {
        $template = new Template(['name' => 'Báo cáo 355', 'page_size' => 'A4', 'page_orientation' => 'landscape']);
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:Arial,Helvetica,sans-serif}</style></head><body><h1>BÁO CÁO HỦY</h1><table class="t"><thead><tr><th rowspan="2">STT</th><th colspan="2">Thông Tin Tạo</th></tr><tr><th>Ngày</th><th>Tổng</th></tr></thead><tbody><tr><td>1</td><td>10/12/2026</td><td data-pms-value-type="number">150,000</td></tr></tbody></table><table class="signature-grid"><tbody><tr><td>FOM</td><td>ACC</td><td>GM</td></tr></tbody></table></body></html>';

        $pdf = app(ReportExportService::class)->download('pdf', $template, ['rows' => []], $html, 'CANCELLED_INVOICES_PAYMENTS')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('DejaVuSans', $pdf);

        $docxResp = app(ReportExportService::class)->download('docx', $template, ['rows' => []], $html, 'CANCELLED_INVOICES_PAYMENTS');
        $path = tempnam(sys_get_temp_dir(), 'pms-tc11-355-');
        $archive = new \ZipArchive();
        try {
            ob_start();
            try {
                $docxResp->sendContent();
                $bytes = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            file_put_contents($path, $bytes);
            $this->assertTrue($archive->open($path) === true);
            $xml = $archive->getFromName('word/document.xml');
            $this->assertSame(2, substr_count($xml, '<w:tbl>'));
            $this->assertStringContainsString('Thông Tin Tạo', $xml);
            $this->assertStringContainsString('150,000', $xml);
        } finally {
            @$archive->close();
            @unlink($path);
        }
    }

    public function test_130000_updates_352_354_369_and_exports_354_pie_chart_in_pdf_and_docx(): void
    {
        $bkRef = (require database_path('report_templates/booking_log_by_time_reference.php'))->definition();
        DB::table('report_definitions')->insert([
            [
                'id' => 1,
                'code' => 'DEPOSITS_SALE',
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_payment_method', 'control' => 'select', 'options' => [['label' => 'Tất cả', 'value' => ''], ['label' => 'Tiền mặt', 'value' => 'CA']]],
                ]),
            ],
            ['id' => 2, 'code' => 'TOTAL_REVENUE', 'parameter_ui_schema' => '[]'],
            ['id' => 3, 'code' => 'BOOKING_LOG_BY_TIME', 'parameter_ui_schema' => '[]'],
        ]);
        DB::table('templates')->insert([
            [
                'id' => 1,
                'report' => 'TOTAL_REVENUE_REFERENCE',
                'content_html' => '<tr class="tr-sum-row"><td class="center" data-pms-value-type="number" data-pms-xl-mig="015500">{{revenue.sum.Label}}</td></tr>',
                'content_json' => '{}',
                'css' => '',
            ],
            [
                'id' => 2,
                'report' => $bkRef['report'],
                'content_html' => $bkRef['content_html'],
                'content_json' => json_encode($bkRef['content_json']),
                'css' => $bkRef['css'],
            ],
        ]);
        DB::table('report_definition_template')->insert([
            ['report_definition_id' => 2, 'template_id' => 1],
            ['report_definition_id' => 3, 'template_id' => 2],
        ]);

        (require database_path('migrations/2026_12_15_121000_align_tc_bc_lt_11_templates_and_pdf_word.php'))->up();
        $m130000 = require database_path('migrations/2026_12_15_130000_complete_tc_bc_lt_11_full_parity.php');
        $m130000->up();
        $m130000->up();

        $depSchema = json_decode((string) DB::table('report_definitions')->where('id', 1)->value('parameter_ui_schema'), true);
        $this->assertContains('CL', array_column($depSchema[0]['options'], 'value'));

        $tpl354 = DB::table('templates')->find(1);
        $this->assertStringContainsString('<td class="center" data-pms-value-type="string" data-pms-xl-mig="015500">{{revenue.sum.Label}}</td>', $tpl354->content_html);

        $tpl369 = DB::table('templates')->find(2);
        $this->assertStringContainsString('<td class="center" data-pms-value-type="string">{{row.Breakfast}}</td>', $tpl369->content_html);
        $bkJson = json_decode((string) $tpl369->content_json, true);
        $bfCol = collect($bkJson['detail'][0]['columns'])->firstWhere('value', 'row.Breakfast');
        $this->assertSame('center', $bfCol['align']);
        $this->assertArrayNotHasKey('format', $bfCol);

        $rendered369 = app(TemplateRendererService::class)->render($tpl369->content_html, $tpl369->css, [
            'rows' => [['STT' => 1, 'Breakfast' => 'BF', 'RoomType' => 'DLX (1)']],
            'parameters' => ['p_start_date' => '2026-08-29', 'p_end_date' => '2026-08-29'],
            'hotel' => ['name' => 'H', 'address' => 'A', 'logo' => ''],
            'report' => ['generated_by' => 'admin', 'generated_at' => '29/08/2026'],
            'summary' => ['row_count' => 1],
        ]);
        $this->assertStringContainsString('<td class="center" data-pms-value-type="string">BF</td>', $rendered369);

        // Verify TOTAL_REVENUE SVG pie chart renders into GD PNG inside PDF & DOCX
        $trAdapter = app(TotalRevenueDataAdapter::class);
        $trData = $trAdapter->adapt([
            'rows' => [
                ['period_code' => 'DAY', 'business_date' => '2026-08-29', 'department_id' => 'FO', 'service_id' => 'RM', 'is_room_bill' => 1, 'amount' => 1000000],
                ['period_code' => 'DAY', 'business_date' => '2026-08-29', 'department_id' => 'HK', 'service_id' => 'LA', 'is_room_bill' => 0, 'amount' => 250000],
            ],
        ], ['p_from_date' => '2026-08-29', 'p_to_date' => '2026-08-29']);
        $trRef = (require database_path('report_templates/total_revenue_reference.php'))->definition();
        $trHtml = app(TemplateRendererService::class)->render($trRef['content_html'], $trRef['css'], $trData);
        $trTpl = new Template(['name' => 'Báo cáo Tổng doanh thu', 'page_size' => 'A4', 'page_orientation' => 'landscape']);

        $exportService = app(ReportExportService::class);
        $preparedHtml = (new ReflectionMethod($exportService, 'preparePdfHtmlForTcBcLt11'))
            ->invoke($exportService, $trHtml, 'TOTAL_REVENUE');
        $this->assertMatchesRegularExpression('/src="data:image\/png;base64,([A-Za-z0-9+\/=]+)"/', $preparedHtml);
        preg_match('/src="data:image\/png;base64,([A-Za-z0-9+\/=]+)"/', $preparedHtml, $pngMatch);
        $pngBinary = base64_decode($pngMatch[1], true);
        $this->assertIsString($pngBinary);
        $gdImg = @imagecreatefromstring($pngBinary);
        $this->assertNotFalse($gdImg);
        $this->assertSame(180, imagesx($gdImg));
        $this->assertSame(180, imagesy($gdImg));
        // Sample inside slice 1 (1 o'clock) & confirm colored pie pixel (#3fa7c7) is drawn, not blank white
        $sampleRgb = imagecolorat($gdImg, 130, 50);
        $this->assertNotSame(0xFFFFFF, $sampleRgb & 0xFFFFFF);
        imagedestroy($gdImg);

        $trPdf = $exportService->download('pdf', $trTpl, $trData, $trHtml, 'TOTAL_REVENUE')->getContent();
        $this->assertStringStartsWith('%PDF-', $trPdf);
        $this->assertStringContainsString('DejaVuSans', $trPdf);

        $trDocxResp = $exportService->download('docx', $trTpl, $trData, $trHtml, 'TOTAL_REVENUE');
        $docxPath = tempnam(sys_get_temp_dir(), 'pms-tc11-354-');
        $zip = new \ZipArchive();
        try {
            ob_start();
            try {
                $trDocxResp->sendContent();
                $docxBytes = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            file_put_contents($docxPath, $docxBytes);
            $this->assertTrue($zip->open($docxPath) === true);
            $this->assertNotFalse($zip->getFromName('word/media/section_image1.png'));
        } finally {
            @$zip->close();
            @unlink($docxPath);
        }

        $m130000->down();
        $depSchemaAfterDown = json_decode((string) DB::table('report_definitions')->where('id', 1)->value('parameter_ui_schema'), true);
        $this->assertNotContains('CL', array_column($depSchemaAfterDown[0]['options'], 'value'));
        $this->assertStringContainsString('<td class="num" data-pms-value-type="number">{{row.Breakfast|number}}</td>', DB::table('templates')->find(2)->content_html);
    }

    public function test_140000_fixes_371_srd_html_with_xl_attrs_and_369_colgroup_cleanly(): void
    {
        $bkRef = (require database_path('report_templates/booking_log_by_time_reference.php'))->definition();
        DB::table('report_definitions')->insert([
            ['id' => 1, 'code' => 'SERVICE_REVENUE_DETAIL', 'parameter_ui_schema' => '[]'],
            ['id' => 2, 'code' => 'BOOKING_LOG_BY_TIME', 'parameter_ui_schema' => '[]'],
        ]);

        $srdLegacyXlHtml = '<table class="srd-table"><colgroup><col style="width:3%"><col style="width:4%"><col style="width:6%"><col style="width:5%"><col style="width:4%"><col style="width:11%"><col style="width:6%"><col style="width:6%"><col style="width:14%"><col style="width:6.5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:6.5%"><col style="width:4%"><col style="width:4%"><col style="width:5%"><col style="width:4.5%"></colgroup><tbody class="pms-grouped-rows" data-source="rows" data-group-by="BillDate" data-subgroup-by="ServiceName"><tr class="pms-group-header"><td colspan="17" class="srd-group" data-pms-value-type="string" data-pms-xl-mig="015500">Dịch vụ: {{row.ServiceName}}</td></tr><tr class="pms-detail-row"><td colspan="17">{{row.BookingCode}}</td></tr></tbody></table><table class="srd-outlets"><tbody><tr class="pms-detail-row" data-source="outlet_summary"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{item.OutletName}}</td></tr></tbody></table>';
        $srdJson = json_encode(['detail' => [[
            'id' => 'service_revenue_detail_table',
            'columns' => [['header' => 'Outlet', 'value' => 'row.OutletName', 'width' => '4.5%']],
        ]]]);

        DB::table('templates')->insert([
            [
                'id' => 1,
                'report' => 'SERVICE_REVENUE_DETAIL_REFERENCE',
                'content_html' => $srdLegacyXlHtml,
                'content_json' => $srdJson,
                'css' => '',
            ],
            [
                'id' => 2,
                'report' => $bkRef['report'],
                'content_html' => $bkRef['content_html'],
                'content_json' => json_encode($bkRef['content_json']),
                'css' => $bkRef['css'],
            ],
        ]);
        DB::table('report_definition_template')->insert([
            ['report_definition_id' => 1, 'template_id' => 1],
            ['report_definition_id' => 2, 'template_id' => 2],
        ]);

        (require database_path('migrations/2026_12_15_121000_align_tc_bc_lt_11_templates_and_pdf_word.php'))->up();
        $m140000 = require database_path('migrations/2026_12_15_140000_fix_tc_bc_lt_11_live_audit_gaps.php');
        $m140000->up();
        $m140000->up();

        $srdAfter = DB::table('templates')->find(1);
        $this->assertStringContainsString('<col style="width:4%"></colgroup>', $srdAfter->content_html);
        $this->assertStringContainsString('Ngày: {{row.BillDate}}', $srdAfter->content_html);
        $this->assertStringContainsString('data-source="service_summary"', $srdAfter->content_html);
        $this->assertStringContainsString('{{item.ServiceName}}', $srdAfter->content_html);
        $this->assertSame('4%', json_decode($srdAfter->content_json, true)['detail'][0]['columns'][0]['width']);

        $bkAfter = DB::table('templates')->find(2);
        preg_match_all('/width\s*:\s*([0-9.]+)%/i', $bkAfter->content_html, $bkWidths);
        $this->assertEquals(100.0, array_sum(array_map('floatval', $bkWidths[1])));
        $bkCol = collect(json_decode($bkAfter->content_json, true)['detail'][0]['columns'])->firstWhere('value', 'row.CompanyName');
        $this->assertSame('8%', $bkCol['width']);

        $m140000->down();
        $srdRolledBack = DB::table('templates')->find(1);
        $this->assertStringContainsString('<col style="width:4.5%"></colgroup>', $srdRolledBack->content_html);
        $this->assertStringContainsString('data-source="outlet_summary"', $srdRolledBack->content_html);
        $this->assertStringNotContainsString('Ngày: {{row.BillDate}}', $srdRolledBack->content_html);
        $bkRolledBack = DB::table('templates')->find(2);
        $this->assertStringContainsString('<col style="width:8.5%"><col style="width:3.5%">', $bkRolledBack->content_html);
    }

    public function test_369_marks_booking_id_only_for_booking_log_by_time(): void
    {
        $controller = app(ReportDefinitionController::class);
        $method = new ReflectionMethod($controller, 'markBookingReferences');
        $method->setAccessible(true);

        $bkLog = new ReportDefinition(['code' => 'BOOKING_LOG_BY_TIME']);
        $other = new ReportDefinition(['code' => 'SALES_INVOICES']);

        $marked = $method->invoke($controller, '<td class="center" data-pms-value-type="string">{{row.BookingID}}</td>', $bkLog);
        $this->assertStringContainsString('<span class="pms-booking-ref" data-pms-booking="{{row.BookingID}}">{{row.BookingID}}</span>', $marked);

        $unchangedOther = $method->invoke($controller, '<td>{{row.BookingID}}</td>', $other);
        $this->assertSame('<td>{{row.BookingID}}</td>', $unchangedOther);

        $stillMarkedLowerId = $method->invoke($controller, '<td>{{row.BookingId}}</td>', $other);
        $this->assertStringContainsString('data-pms-booking="{{row.BookingId}}"', $stillMarkedLowerId);
    }
}
