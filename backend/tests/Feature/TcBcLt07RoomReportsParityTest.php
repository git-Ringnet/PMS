<?php

namespace Tests\Feature;

use App\Services\Reports\RoomForecastDataAdapter;
use App\Services\TemplateRendererService;
use Tests\TestCase;

class TcBcLt07RoomReportsParityTest extends TestCase
{
    public function test_template_renderer_skip_empty_group_hides_blank_headers_and_keeps_children(): void
    {
        $html = <<<'HTML'
<table>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="DayGroup">
    <tr class="pms-group-header day-hdr" data-group-level="0" data-group-field="DayGroup" data-group-skip-empty="1"><td colspan="2">Day: {{row.DayGroup}}</td></tr>
    <tr class="pms-group-header note-hdr" data-group-level="1" data-group-field="BookingNote" data-group-skip-empty="1"><td colspan="2">Note: {{row.BookingNote}}</td></tr>
    <tr class="pms-detail-row"><td>{{row.Room}}</td><td>{{row.Guest}}</td></tr>
  </tbody>
</table>
HTML;

        $rendered = app(TemplateRendererService::class)->render($html, '', [
            'rows' => [
                ['DayGroup' => '', 'BookingNote' => '', 'Room' => '101', 'Guest' => 'Guest A'],
                ['DayGroup' => '', 'BookingNote' => 'VIP late arrival', 'Room' => '102', 'Guest' => 'Guest B'],
            ],
        ]);

        $this->assertStringNotContainsString('Day:', $rendered);
        $this->assertSame(1, substr_count($rendered, 'Note:'));
        $this->assertStringContainsString('Note: VIP late arrival', $rendered);
        $this->assertStringContainsString('Guest A', $rendered);
        $this->assertStringContainsString('Guest B', $rendered);
    }

    public function test_room_forecast_data_adapter_computes_weighted_ratios_and_handles_empty(): void
    {
        $adapter = new class extends RoomForecastDataAdapter
        {
            public bool $includeOther = false;

            public function adaptWithFlag(array $data, bool $includeOther): array
            {
                $this->includeOther = $includeOther;
                $rows = array_values(array_filter($data['rows'] ?? [], 'is_array'));
                if ($rows === []) {
                    return parent::adapt($data);
                }

                $occ = array_sum(array_column($rows, 'OccRooms'));
                $hu = array_sum(array_column($rows, 'HouseUse'));
                $foc = array_sum(array_column($rows, 'FOCAll'));
                $sales = array_sum(array_column($rows, 'RoomSales'));
                $rm = array_sum(array_column($rows, 'RM'));
                $rev = array_sum(array_column($rows, 'Revenue'));
                $avail = array_sum(array_column($rows, 'RoomAvible'));
                $num = $includeOther ? $rev : $rm;

                $data['expected'] = [
                    'AvgRate' => $sales > 0 ? round($num / $sales, 0) : 0.0,
                    'AvgRate2' => ($sales - $foc) > 0 ? round($num / ($sales - $foc), 0) : 0.0,
                    'PercentOccupancy' => $avail > 0 ? round(($occ * 100.0) / $avail, 2) : 0.0,
                    'PercentOccupancy1' => $avail > 0 ? round((($occ - $hu - $foc) * 100.0) / $avail, 2) : 0.0,
                    'RevPAR' => $avail > 0 ? round($rev / $avail, 0) : 0.0,
                ];

                return $data;
            }
        };

        $rows = [
            ['OccRooms' => 10, 'HouseUse' => 1, 'FOCAll' => 1, 'RoomSales' => 9, 'RM' => 9000000, 'RMDay' => 0, 'Revenue' => 10000000, 'RoomAvible' => 20],
            ['OccRooms' => 2, 'HouseUse' => 0, 'FOCAll' => 0, 'RoomSales' => 2, 'RM' => 1000000, 'RMDay' => 0, 'Revenue' => 1000000, 'RoomAvible' => 20],
        ];

        $empty = (new RoomForecastDataAdapter())->adapt(['rows' => []]);
        $this->assertSame(0.0, $empty['forecast_totals']['AvgRate']);
        $this->assertSame(0.0, $empty['forecast_totals']['RevPAR']);

        $res = (new RoomForecastDataAdapter())->adapt(['rows' => $rows]);
        $this->assertArrayHasKey('forecast_totals', $res);
        // Unweighted average of (1,000,000 and 500,000) would be 750,000; weighted must be 909,091 (RM) or 1,000,000 (Revenue)
        $this->assertContains($res['forecast_totals']['AvgRate'], [909091.0, 1000000.0]);
        $this->assertSame(30.0, $res['forecast_totals']['PercentOccupancy']);
        $this->assertSame(25.0, $res['forecast_totals']['PercentOccupancy1']);
        $this->assertSame(275000.0, $res['forecast_totals']['RevPAR']);

        $checked = $adapter->adaptWithFlag(['rows' => $rows], false);
        $this->assertSame(1000000.0, $checked['expected']['AvgRate2']);
    }

    public function test_checked_in_and_checked_out_guests_merge_room_note_and_honor_toggles(): void
    {
        $renderer = app(TemplateRendererService::class);

        $rows = [
            [
                'ArrivalDateGroup' => '', 'ArrivalDateLabel' => '02/09/2026',
                'CheckoutDateGroup' => '', 'CheckoutDateDisplay' => '02/09/2026',
                'BookingGroupKey' => '18', 'BookingName' => 'THAO VY',
                'BookingNote' => 'Ghi chú đoàn VIP', 'RoomNote' => 'abc def',
                'RentalRoomId' => 'R102', 'BookingCodeDisplay' => 'GAL18',
                'RoomDisplay' => '102', 'RoomTypeDisplay' => 'DLXD',
                'BookingNameDisplay' => 'THAO VY', 'GuestName' => 'Guest 1',
                'ArrivalDate' => '02/09/2026 14:00', 'DepartureDate' => '03/09/2026 12:00',
                'NumOfDays' => 1, 'NumOfDaysDisplay' => '1', 'Nationality' => 'VNM',
                'IsVietnamese' => 1, 'IsForeign' => 0, 'IsOther' => 0,
            ],
            [
                'ArrivalDateGroup' => '', 'ArrivalDateLabel' => '02/09/2026',
                'CheckoutDateGroup' => '', 'CheckoutDateDisplay' => '02/09/2026',
                'BookingGroupKey' => '18', 'BookingName' => 'THAO VY',
                'BookingNote' => 'Ghi chú đoàn VIP', 'RoomNote' => 'abc def',
                'RentalRoomId' => 'R102', 'BookingCodeDisplay' => '',
                'RoomDisplay' => '', 'RoomTypeDisplay' => '',
                'BookingNameDisplay' => '', 'GuestName' => 'Guest 2',
                'ArrivalDate' => '02/09/2026 14:00', 'DepartureDate' => '03/09/2026 12:00',
                'NumOfDays' => 1, 'NumOfDaysDisplay' => '', 'Nationality' => 'USA',
                'IsVietnamese' => 0, 'IsForeign' => 1, 'IsOther' => 0,
            ],
        ];

        foreach (['checked_in_guests_reference.php', 'checked_out_guests_reference.php'] as $file) {
            $tpl = require database_path('report_templates/'.$file);
            $html = $tpl->html();

            $withFlags = $renderer->render($html, $tpl->css(), [
                'hotel' => ['address' => 'Test', 'logo' => ''],
                'report' => ['generated_by' => 'Admin', 'generated_at' => '02/09/2026'],
                'parameters' => ['p_from_date' => '02/09/2026', 'p_to_date' => '02/09/2026', 'p_show_booking' => 1, 'p_show_note' => 1],
                'rows' => $rows,
            ]);

            $this->assertStringContainsString('Tên ĐK: THAO VY', $withFlags, $file);
            $this->assertStringContainsString('Tổng số đêm', $withFlags, $file);
            $this->assertStringContainsString('Ghi chú đoàn VIP', $withFlags, $file);
            $this->assertStringContainsString('rowspan="2"', $withFlags, $file);
            $this->assertStringContainsString('data-pms-merged-continuation="1"', $withFlags, $file);
            $this->assertSame(1, substr_count($withFlags, '>GAL18</td>'), $file);
            $this->assertStringNotContainsString('{{', $withFlags, $file);

            $withoutFlags = $renderer->render($html, $tpl->css(), [
                'hotel' => ['address' => 'Test', 'logo' => ''],
                'report' => ['generated_by' => 'Admin', 'generated_at' => '02/09/2026'],
                'parameters' => ['p_from_date' => '02/09/2026', 'p_to_date' => '02/09/2026', 'p_show_booking' => 0, 'p_show_note' => 0],
                'rows' => $rows,
            ]);

            $this->assertStringNotContainsString('Tên ĐK: THAO VY', $withoutFlags, $file);
            $this->assertStringNotContainsString('Ghi chú đoàn VIP', $withoutFlags, $file);
        }
    }

    public function test_weekly_room_report_has_no_hardcoded_seven_days(): void
    {
        $tpl = require database_path('report_templates/weekly_room_report_reference.php');
        $def = $tpl->definition();
        $html = $def['content_html'];

        $this->assertStringNotContainsString('<td>7</td>', $html);
        $this->assertStringNotContainsString('trong 7 ngày', $html);
        $this->assertStringContainsString('aggregate.rows.count', $html);
    }

    public function test_tc_bc_lt_07_migrations_have_no_mysql8_temp_table_reopen(): void
    {
        $files = [
            '2026_12_18_100000_complete_tc_bc_lt_07_wave1_room_lists.php',
            '2026_12_18_110000_complete_tc_bc_lt_07_wave2_stays_and_guests.php',
            '2026_12_18_120000_complete_tc_bc_lt_07_wave3_breakfast_and_forecast.php',
            '2026_12_19_100000_seed_missing_tc_bc_lt_07_hotel_configs.php',
            '2026_12_19_110000_fix_tc_bc_lt_07_forecast_weekly_breakfast_parity.php',
            '2026_12_19_120000_fix_tc_bc_lt_07_stays_guests_room_lists_parity.php',
            '2026_12_19_130000_polish_tc_bc_lt_07_templates.php',
        ];

        $violations = [];
        foreach ($files as $file) {
            $content = file_get_contents(database_path('migrations/'.$file));
            $this->assertNotFalse($content, $file);
            preg_match_all('/CREATE\s+TEMPORARY\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $content, $m);
            foreach (array_unique($m[1]) as $table) {
                foreach (explode(';', $content) as $stmt) {
                    if (preg_match('/^\s*(--[^\n]*\n\s*)*(CREATE|DROP)\s+TEMPORARY/i', $stmt)) {
                        continue;
                    }
                    $count = preg_match_all('/\b'.preg_quote($table, '/').'\b/i', $stmt);
                    if ($count >= 2) {
                        $violations[] = "{$file}: {$table} referenced {$count} times in one statement";
                    }
                }
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function test_mark_booking_references_wraps_booking_code_display_for_drilldown(): void
    {
        $controller = app(\App\Http\Controllers\Api\ReportDefinitionController::class);
        $method = new \ReflectionMethod($controller, 'markBookingReferences');

        $html = '<td>{{row.BookingCodeDisplay}}</td><td title="{{row.BookingCodeDisplay}}">x</td>';
        $marked = $method->invoke($controller, $html);

        $this->assertStringContainsString(
            '<span class="pms-booking-ref" data-pms-booking="{{row.BookingId}}">{{row.BookingCodeDisplay}}</span>',
            $marked
        );
        $this->assertStringContainsString('title="{{row.BookingCodeDisplay}}"', $marked);
    }
}
