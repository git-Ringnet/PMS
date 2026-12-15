<?php

namespace Tests\Feature;

use App\Models\Template;
use App\Services\Reports\ArrivingRoomsSummaryService;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use Tests\TestCase;

class RoomReports582583592ParityTest extends TestCase
{
    public function test_incremental_parity_migration_preserves_sql_and_layout_contracts(): void
    {
        $sqlMigration = file_get_contents(database_path('migrations/2026_12_15_100000_fix_room_reports_582_583_592_parity.php'));

        $this->assertNotFalse($sqlMigration);
        $this->assertStringContainsString('chain_room_ids', $sqlMigration);
        $this->assertStringContainsString('FIND_IN_SET(brsr.booking_room_id', $sqlMigration);
        $this->assertStringContainsString('LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)', $sqlMigration);
        $this->assertStringContainsString('COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id', $sqlMigration);
        $this->assertStringContainsString('WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)', $sqlMigration);
        $this->assertStringContainsString('COALESCE(br.CheckoutTime, br.departure_time)', $sqlMigration);
        $this->assertStringContainsString('LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id', $sqlMigration);
        $this->assertStringContainsString('overflow-wrap: break-word; word-break: normal;', $sqlMigration);
        $this->assertStringContainsString('<tr class="overall-total-row">', $sqlMigration);
    }

    public function test_arriving_rooms_summary_and_aligned_period_totals_render_and_export(): void
    {
        $rows = [
            [
                'ArrivalDateGroup' => '02/09/2026',
                'BookingCode' => 'BK9001',
                'BookingId' => 9001,
                'RentalRoomId' => 'RR_MOVE_1',
                'Room' => '105',
                'RoomTypeCode' => 'SUPD',
                'GuestName' => 'Mr. GUEST ALPHA',
                'ArrivalDate' => '02/09/2026 - 14:15',
                'DepartureDate' => '06/09/2026 - 11:25',
                'RoomNight' => 4,
                'Adult' => 2,
                'Child' => 2,
                'AdultChild' => '2 / 2',
                'Rate' => 1200000,
                'Special' => 'BF, HM',
                'CompanyId' => 1,
                'Company' => 'HKT Travel',
                'Note' => 'Moved 2x',
                'Phone' => '0900000001',
            ],
            [
                'ArrivalDateGroup' => '02/09/2026',
                'BookingCode' => 'BK9001',
                'BookingId' => 9001,
                'RentalRoomId' => 'RR_MOVE_1',
                'Room' => null,
                'RoomTypeCode' => null,
                'GuestName' => 'Ms. GUEST BETA',
                'ArrivalDate' => '02/09/2026 - 14:15',
                'DepartureDate' => '06/09/2026 - 11:25',
                'RoomNight' => null,
                'Adult' => null,
                'Child' => null,
                'AdultChild' => null,
                'Rate' => null,
                'Special' => null,
                'CompanyId' => 1,
                'Company' => 'HKT Travel',
                'Note' => 'Moved 2x',
                'Phone' => '0900000002',
            ],
        ];

        $summary = app(ArrivingRoomsSummaryService::class)->summarize($rows);
        $this->assertSame(1, $summary['total']['qty']);
        $this->assertSame(4, $summary['total']['nights']);
        $this->assertSame('2 / 2', $summary['total']['guests']);

        $htmlTemplate = <<<'HTML'
<table class="arrival-report-table">
  <thead><tr><th>Mã ĐK</th><th>Phòng</th><th>Loại Phòng</th><th>Tên Khách</th><th>Ngày Đến</th><th>Ngày Đi</th><th>Đêm</th><th>N.Lớn T.Em</th><th>Giá Phòng</th><th>Yêu Cầu Đặc Biệt</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-by="ArrivalDateGroup" data-subgroup-by="CompanyId" data-subsubgroup-by="BookingId">
    <tr class="pms-detail-row"><td>{{row.BookingCode}}</td><td>{{row.Room}}</td><td>{{row.RoomTypeCode}}</td><td>{{row.GuestName}}</td><td>{{row.ArrivalDate}}</td><td>{{row.DepartureDate}}</td><td data-pms-value-type="number">{{row.RoomNight}}</td><td>{{row.AdultChild}}</td><td data-pms-value-type="number">{{row.Rate|number}}</td><td>{{row.Special}}</td></tr>
  </tbody>
</table>
<table class="overall-total-table">
  <colgroup><col style="width: 9%;"><col style="width: 7%;"><col style="width: 8%;"><col style="width: 12%;"><col style="width: 14%;"><col style="width: 14%;"><col style="width: 6%;"><col style="width: 8%;"><col style="width: 10%;"><col style="width: 12%;"></colgroup>
  <tbody><tr><td class="group-total-label">Tổng Giai Đoạn</td><td class="group-total-value" data-pms-value-type="number">{{room_type_summary_total.qty}}</td><td colspan="5"></td><td class="group-total-value" data-pms-value-type="string">{{room_type_summary_total.guests}}</td><td colspan="2"></td></tr></tbody>
</table>
HTML;
        $css = '/* pms-number-format:legacy-comma */ .arrival-report-table, .overall-total-table { width: 100%; border-collapse: collapse; table-layout: fixed; }';
        $data = [
            'parameters' => ['p_from_date' => '2026-09-02', 'p_to_date' => '2026-09-02'],
            'rows' => $rows,
            'room_type_summary' => $summary['rows'],
            'room_type_summary_total' => $summary['total'],
        ];

        $rendered = app(TemplateRendererService::class)->render($htmlTemplate, $css, $data);
        $this->assertStringContainsString('<colgroup>', $rendered);
        $this->assertStringContainsString('1,200,000', $rendered);
        $this->assertStringContainsString('BF, HM', $rendered);

        $template = new Template(['name' => 'Phòng đến', 'page_size' => 'A4', 'page_orientation' => 'portrait', 'css' => $css]);
        $pdf = app(ReportExportService::class)->download('pdf', $template, $data, $rendered, 'ARRIVING_ROOMS')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);

        $sheet = app(ReportSpreadsheetExportService::class)->build($template, $rendered)->getActiveSheet();
        $totalRow = collect(range(1, $sheet->getHighestRow()))->first(
            fn (int $r): bool => trim((string) $sheet->getCell("A{$r}")->getValue()) === 'Tổng Giai Đoạn'
        );
        $this->assertNotNull($totalRow);
        $this->assertSame(1.0, $sheet->getCell("B{$totalRow}")->getValue());
        $this->assertSame('2 / 2', $sheet->getCell("H{$totalRow}")->getValue());
    }

    public function test_departing_rooms_and_cancelled_rooms_render_totals_and_exports_cleanly(): void
    {
        $departingHtml = <<<'HTML'
<table class="departure-report-table">
  <thead><tr><th>Mã ĐK</th><th>Phòng</th><th>Loại Phòng</th><th>Tên Khách</th><th>Ngày Đến</th><th>Ngày Đi</th><th>Đêm</th><th>Thêm Giường</th><th>N.Lớn / T.Em</th><th class="rate-col rate-visible-{{parameters.p_show_room_rate}}">Giá Phòng</th><th class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}}">Dịch Vụ</th><th>Yêu Cầu Đặc Biệt</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-by="DepartureDateGroup" data-subgroup-by="CompanyId" data-subsubgroup-by="BookingId">
    <tr class="pms-detail-row"><td>{{row.BookingCode}}</td><td>{{row.Room}}</td><td>{{row.RoomTypeCode}}</td><td>{{row.GuestName}}</td><td>{{row.ArrivalDate}}</td><td>{{row.DepartureDate}}</td><td data-pms-value-type="number">{{row.RoomNight}}</td><td data-pms-value-type="number">{{row.ExtraBed}}</td><td>{{row.AdultInfantChild}}</td><td class="rate-col rate-visible-{{parameters.p_show_room_rate}}" data-pms-value-type="number">{{row.Rate|number}}</td><td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}}" data-pms-value-type="number">{{row.AmountServices|number}}</td><td>{{row.Special}}</td></tr>
  </tbody>
  <tfoot><tr class="overall-total-row"><td class="group-total-label">Tổng Giai Đoạn</td><td class="group-total-value" data-pms-value-type="number">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td><td colspan="4"></td><td class="group-total-value" data-pms-value-type="number">{{aggregate.rows.sum.RoomNight|number}}</td><td></td><td class="group-total-value" data-pms-value-type="string">{{aggregate.rows.sum.Adult|number}} / {{aggregate.rows.sum.InfantChild|number}}</td><td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value" data-pms-value-type="number">{{aggregate.rows.sum.Rate|number}}</td><td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value" data-pms-value-type="number">{{aggregate.rows.sum.AmountServices|number}}</td><td></td></tr></tfoot>
</table>
<table class="room-type-summary-table">
  <thead><tr><th>Loại Phòng</th><th>Số lượng</th><th>Đêm</th><th>N.Lớn</th><th>T.Em</th><th>Phần trăm</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode"><tr class="pms-group-footer"><td>{{row.SummaryRoomTypeCode}}</td><td data-pms-value-type="number">{{group.sum.RoomQuantity}}</td><td data-pms-value-type="number">{{group.sum.RoomNight}}</td><td data-pms-value-type="number">{{group.sum.Adult}}</td><td data-pms-value-type="number">{{group.sum.InfantChild}}</td><td>{{row.RoomTypePercent}}%</td></tr></tbody>
  <tfoot><tr class="pms-custom-row room-report-total"><td>Tổng số phòng</td><td data-pms-value-type="number">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td><td colspan="4"></td></tr></tfoot>
</table>
HTML;
        $depData = [
            'parameters' => ['p_show_room_rate' => 0, 'p_show_services_amount' => 0],
            'rows' => [
                [
                    'DepartureDateGroup' => '06/09/2026', 'BookingCode' => 'BK9002', 'BookingId' => 9002, 'CompanyId' => 1,
                    'RentalRoomId' => 'RR_DAYUSE', 'Room' => '102', 'RoomTypeCode' => 'DLXD', 'SummaryRoomTypeCode' => 'DLXD',
                    'GuestName' => 'Mr. DAYUSE', 'ArrivalDate' => '06/09/2026 - 08:14', 'DepartureDate' => '06/09/2026 - 12:15',
                    'RoomNight' => 0, 'ExtraBed' => 0, 'Adult' => 1, 'InfantChild' => 1, 'AdultInfantChild' => '1 / 1',
                    'Rate' => null, 'AmountServices' => null, 'Special' => '', 'RoomQuantity' => 1, 'RoomTypePercent' => '100.00',
                ],
                [
                    'DepartureDateGroup' => '06/09/2026', 'BookingCode' => 'BK9002', 'BookingId' => 9002, 'CompanyId' => 1,
                    'RentalRoomId' => 'RR_DAYUSE', 'Room' => null, 'RoomTypeCode' => null, 'SummaryRoomTypeCode' => 'DLXD',
                    'GuestName' => 'Ms. SECOND', 'ArrivalDate' => '06/09/2026 - 08:14', 'DepartureDate' => '06/09/2026 - 12:15',
                    'RoomNight' => null, 'ExtraBed' => null, 'Adult' => null, 'InfantChild' => null, 'AdultInfantChild' => null,
                    'Rate' => null, 'AmountServices' => null, 'Special' => null, 'RoomQuantity' => 0, 'RoomTypePercent' => '100.00',
                ],
            ],
        ];
        $depCss = '/* pms-number-format:legacy-comma */ .rate-visible-0, .services-rate-0, .services-visible-0 { display: none; }';
        $depRendered = app(TemplateRendererService::class)->render($departingHtml, $depCss, $depData);
        $this->assertStringContainsString('<tr class="overall-total-row">', $depRendered);
        $this->assertStringNotContainsString('overall-total-table', $depRendered);
        $this->assertStringContainsString('06/09/2026 - 12:15', $depRendered);

        $depSheet = app(ReportSpreadsheetExportService::class)->build(new Template(['name' => 'Phòng đi', 'css' => $depCss]), $depRendered)->getActiveSheet();
        $overallRow = collect(range(1, $depSheet->getHighestRow()))->first(
            fn (int $r): bool => trim((string) $depSheet->getCell("A{$r}")->getValue()) === 'Tổng Giai Đoạn'
        );
        $summaryTotalRow = collect(range(1, $depSheet->getHighestRow()))->first(
            fn (int $r): bool => trim((string) $depSheet->getCell("A{$r}")->getValue()) === 'Tổng số phòng'
        );
        $this->assertNotNull($overallRow);
        $this->assertNotNull($summaryTotalRow);
        $this->assertSame(1.0, $depSheet->getCell("B{$overallRow}")->getValue());
        $this->assertSame(1.0, $depSheet->getCell("C{$summaryTotalRow}")->getValue());
    }
}
