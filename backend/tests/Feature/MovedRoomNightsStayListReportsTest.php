<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Template;
use App\Services\Reports\ArrivingRoomsSummaryService;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

final class MovedRoomNightsStayListReportsTest extends TestCase
{
    private const MIGRATION = 'migrations/2026_12_23_150000_fix_moved_room_nights_in_stay_list_reports.php';

    /** @var list<string> */
    private const PROCEDURES = [
        'rpt_arriving_rooms',
        'rpt_due_in_rooms',
        'rpt_departing_rooms',
        'rpt_due_out_rooms',
    ];

    public function test_migration_file_contains_mysql8_safe_chain_ranking_and_reversible_down(): void
    {
        $path = database_path(self::MIGRATION);
        $this->assertFileExists($path);

        $source = (string) file_get_contents($path);
        $this->assertNotSame('', $source);

        foreach (self::PROCEDURES as $proc) {
            $this->assertStringContainsString($proc, $source, "Migration must update {$proc}.");
        }

        $this->assertMatchesRegularExpression('/public\s+function\s+up\s*\(/i', $source);
        $this->assertMatchesRegularExpression('/public\s+function\s+down\s*\(/i', $source);

        $migration = require $path;
        $this->assertTrue(method_exists($migration, 'up'), 'Migration must define up().');
        $this->assertTrue(method_exists($migration, 'down'), 'Migration must define down().');

        $sqlBuilders = [
            'rpt_arriving_rooms' => 'arrivingRoomsProcedureSql',
            'rpt_due_in_rooms' => 'dueInRoomsProcedureSql',
            'rpt_departing_rooms' => 'departingRoomsProcedureSql',
            'rpt_due_out_rooms' => 'dueOutRoomsProcedureSql',
        ];

        foreach ($sqlBuilders as $proc => $methodName) {
            $this->assertTrue(
                method_exists($migration, $methodName),
                "Migration must expose {$methodName}() for {$proc}."
            );

            $ref = new ReflectionMethod($migration, $methodName);
            $upSql = (string) $ref->invoke($migration, false);
            $downSql = (string) $ref->invoke($migration, true);

            $this->assertStringContainsString("CREATE PROCEDURE `{$proc}`", $upSql, "up() SQL must recreate {$proc}.");
            $this->assertStringContainsString('chain_ranked', $upSql, "{$proc} up() SQL must use chain_ranked CTE.");
            $this->assertStringContainsString('ROW_NUMBER() OVER', $upSql, "{$proc} up() SQL must use ROW_NUMBER() OVER.");
            $this->assertStringNotContainsString("'0000-00-00'", $upSql, "{$proc} up() SQL must not use '0000-00-00' literals.");
            $this->assertStringNotContainsString(
                "COALESCE(CAST(node_arrival AS CHAR), '')",
                $upSql,
                "{$proc} up() SQL must not cast node_arrival via GROUP_CONCAT string coercion."
            );
            $this->assertMatchesRegularExpression(
                '/YEAR\s*\([^)]+\)\s*>\s*0/i',
                $upSql,
                "{$proc} up() SQL must guard invalid zero-dates with YEAR(...) > 0."
            );

            $this->assertStringContainsString("CREATE PROCEDURE `{$proc}`", $downSql, "down() SQL must restore {$proc}.");
        }
    }

    public function test_all_moved_room_scenarios_return_non_null_exact_nights_across_four_procedures(): void
    {
        $db = $this->hktMysqlConnection();

        $db->beginTransaction();
        try {
            $fixture = $this->seedMovedRoomScenarios($db);
            $bookingId = $fixture['booking_id'];
            $expected = $fixture['expected'];
            $rooms = $fixture['rooms'];

            $arriving = $this->indexByRentalRoomId(
                $this->callArrivingRooms($db, '2026-09-05', '2026-09-05', $bookingId, 1)
            );
            $dueIn = $this->indexByRentalRoomId(
                $this->callDueInRooms($db, '2026-09-05', '2026-09-05', $bookingId, 1)
            );
            $departing = $this->indexByRentalRoomId(
                $this->callDepartingRooms($db, '2026-09-05', '2026-09-09', $bookingId, 1)
            );
            $dueOut = $this->indexByRentalRoomId(
                $this->callDueOutRooms($db, '2026-09-05', '2026-09-09', $bookingId, 1)
            );

            $this->assertCount(count($expected), $arriving, 'rpt_arriving_rooms row count mismatch.');
            $this->assertCount(count($expected), $dueIn, 'rpt_due_in_rooms row count mismatch.');
            $this->assertCount(count($expected), $departing, 'rpt_departing_rooms row count mismatch.');
            $this->assertCount(count($expected), $dueOut, 'rpt_due_out_rooms row count mismatch.');

            foreach ($expected as $roomId => $spec) {
                foreach ([
                    'rpt_arriving_rooms' => $arriving,
                    'rpt_due_in_rooms' => $dueIn,
                    'rpt_departing_rooms' => $departing,
                    'rpt_due_out_rooms' => $dueOut,
                ] as $proc => $indexed) {
                    $this->assertArrayHasKey(
                        $roomId,
                        $indexed,
                        "{$proc} missing expected room {$roomId} ({$spec['label']})."
                    );
                    $this->assertCount(
                        1,
                        $indexed[$roomId],
                        "{$proc} must return exactly 1 deterministic row for {$roomId} ({$spec['label']})."
                    );

                    $row = $indexed[$roomId][0];
                    $this->assertRoomNight(
                        $spec['nights'],
                        $row['RoomNight'] ?? null,
                        "{$proc} {$roomId} ({$spec['label']})"
                    );
                }

                // Verify Room column: original room in arriving/due_in, leaf room in departing/due_out.
                $this->assertSame(
                    $spec['arriving_room'],
                    (string) ($arriving[$roomId][0]['Room'] ?? ''),
                    "rpt_arriving_rooms Room mismatch for {$roomId} ({$spec['label']})."
                );
                $this->assertSame(
                    $spec['arriving_room'],
                    (string) ($dueIn[$roomId][0]['Room'] ?? ''),
                    "rpt_due_in_rooms Room mismatch for {$roomId} ({$spec['label']})."
                );
                $this->assertSame(
                    $spec['departing_room'],
                    (string) ($departing[$roomId][0]['Room'] ?? ''),
                    "rpt_departing_rooms Room mismatch for {$roomId} ({$spec['label']})."
                );
                $this->assertSame(
                    $spec['departing_room'],
                    (string) ($dueOut[$roomId][0]['Room'] ?? ''),
                    "rpt_due_out_rooms Room mismatch for {$roomId} ({$spec['label']})."
                );

                // Verify 32-column contract and legacy DATEDIFF(DepartureDate, ArrivalDate) invariant on rpt_arriving_rooms.
                $arrRow = $arriving[$roomId][0];
                $this->assertCount(
                    32,
                    $arrRow,
                    "rpt_arriving_rooms must return exactly 32 columns for {$roomId}."
                );

                $arrDateStr = substr((string) ($arrRow['ArrivalDate'] ?? ''), 0, 10);
                $depDateStr = substr((string) ($arrRow['DepartureDate'] ?? ''), 0, 10);
                $arrDt = DateTimeImmutable::createFromFormat('!d/m/Y', $arrDateStr);
                $depDt = DateTimeImmutable::createFromFormat('!d/m/Y', $depDateStr);
                $this->assertInstanceOf(DateTimeImmutable::class, $arrDt, "Invalid ArrivalDate '{$arrDateStr}' for {$roomId}.");
                $this->assertInstanceOf(DateTimeImmutable::class, $depDt, "Invalid DepartureDate '{$depDateStr}' for {$roomId}.");

                if ($roomId === 'TESTMV_03') {
                    // Unmoved late check-in retains ActutalNumOfDays = 1 despite same-day dates.
                    $this->assertSame(1, (int) $arrRow['RoomNight']);
                } else {
                    $dateDiff = (int) $arrDt->diff($depDt)->format('%r%a');
                    $this->assertSame(
                        $dateDiff,
                        (int) $arrRow['RoomNight'],
                        "rpt_arriving_rooms legacy DATEDIFF invariant broken for {$roomId} ({$spec['label']}): Arrival={$arrDateStr}, Departure={$depDateStr}."
                    );
                }
            }

            // Explicit Scenario 4 check: same-day full move shows A in arriving/due_in and B in departing/due_out.
            $this->assertSame($rooms[3]['room_number'], (string) $arriving['TESTMV_04B'][0]['Room']);
            $this->assertSame($rooms[3]['room_number'], (string) $dueIn['TESTMV_04B'][0]['Room']);
            $this->assertSame($rooms[4]['room_number'], (string) $departing['TESTMV_04B'][0]['Room']);
            $this->assertSame($rooms[4]['room_number'], (string) $dueOut['TESTMV_04B'][0]['Room']);

            // Explicit Scenario 7 check: partial move next-day reports 05/09 -> 09/09 with RoomNight = 4.
            $this->assertStringStartsWith('05/09/2026', (string) $arriving['TESTMV_07B'][0]['ArrivalDate']);
            $this->assertStringStartsWith('09/09/2026', (string) $arriving['TESTMV_07B'][0]['DepartureDate']);

            // Explicit Scenario 9 check: early checkout move appears on 07/09 in departing/due_out with RoomNight = 2.
            $depDay07 = $this->indexByRentalRoomId(
                $this->callDepartingRooms($db, '2026-09-07', '2026-09-07', $bookingId, 1)
            );
            $dueOutDay07 = $this->indexByRentalRoomId(
                $this->callDueOutRooms($db, '2026-09-07', '2026-09-07', $bookingId, 1)
            );
            $this->assertArrayHasKey('TESTMV_09B', $depDay07);
            $this->assertArrayHasKey('TESTMV_09B', $dueOutDay07);
            $this->assertRoomNight(2, $depDay07['TESTMV_09B'][0]['RoomNight'], 'Scenario 9 departing on 07/09');
            $this->assertRoomNight(2, $dueOutDay07['TESTMV_09B'][0]['RoomNight'], 'Scenario 9 due_out on 07/09');
        } finally {
            $db->rollBack();
        }
    }

    public function test_arriving_rooms_summary_and_rendered_html_never_blank_moved_room_nights(): void
    {
        $db = $this->hktMysqlConnection();

        $tplRow = $db->table('templates')->where('id', 1)->where('report', 'ARRIVING_ROOMS_STANDARD')->first()
            ?? $db->table('templates')->where('report', 'ARRIVING_ROOMS_STANDARD')->first();
        if (! $tplRow) {
            $this->markTestSkipped('Template ARRIVING_ROOMS_STANDARD not found on mysql_hkt1.');
        }

        $db->beginTransaction();
        try {
            $fixture = $this->seedMovedRoomScenarios($db);
            $bookingId = $fixture['booking_id'];
            $expected = $fixture['expected'];
            $expectedTotalNights = array_sum(array_column($expected, 'nights'));

            $rows = $this->callArrivingRooms($db, '2026-09-05', '2026-09-05', $bookingId, 1);
            $this->assertCount(count($expected), $rows);

            $summary = app(ArrivingRoomsSummaryService::class)->summarize($rows);
            $this->assertSame(count($expected), $summary['total']['qty']);
            $this->assertSame($expectedTotalNights, $summary['total']['nights']);

            $data = [
                'hotel' => ['logo' => '<div>HKT</div>', 'address' => 'Test Address'],
                'report' => ['generated_by' => 'PHPUnit', 'generated_at' => '05/09/2026'],
                'parameters' => ['p_from_date' => '05/09/2026', 'p_to_date' => '05/09/2026'],
                'rows' => $rows,
                'room_type_summary' => $summary['rows'],
                'room_type_summary_total' => $summary['total'],
            ];

            $rendered = app(TemplateRendererService::class)->render(
                (string) $tplRow->content_html,
                (string) $tplRow->css,
                $data
            );

            $dom = new DOMDocument('1.0', 'UTF-8');
            $prevLibxml = libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="utf-8" ?>'.$rendered);
            libxml_clear_errors();
            libxml_use_internal_errors($prevLibxml);

            $xpath = new DOMXPath($dom);
            $detailRows = $xpath->query('//table[contains(@class, "arrival-report-table")]//tbody//tr[count(td) = 10]');
            $this->assertNotFalse($detailRows);
            $this->assertSame(
                count($expected),
                $detailRows->length,
                'Every seeded room row must render as a 10-column detail row in ARRIVING_ROOMS_STANDARD.'
            );

            $expectedByArrivingRoom = [];
            foreach ($expected as $spec) {
                $expectedByArrivingRoom[$spec['arriving_room']] = $spec['nights'];
            }

            $renderedNightsByRoom = [];
            $renderedNightValues = [];
            foreach ($detailRows as $tr) {
                if (! $tr instanceof DOMElement) {
                    continue;
                }
                $tds = $tr->getElementsByTagName('td');
                $roomText = trim((string) $tds->item(1)?->textContent);
                $nightText = trim((string) $tds->item(6)?->textContent);

                $this->assertMatchesRegularExpression(
                    '/^\d+$/',
                    $nightText,
                    "Detail row for room '{$roomText}' must render a non-empty numeric Đêm cell (col 7), got '{$nightText}'."
                );

                $renderedNightsByRoom[$roomText] = $nightText;
                $renderedNightValues[] = $nightText;
            }

            $this->assertContains('4', $renderedNightValues, 'Rendered HTML must contain 4 nights for moved rooms.');
            $this->assertContains('0', $renderedNightValues, 'Rendered HTML must contain 0 nights for Day-Use room.');
            $this->assertContains('1', $renderedNightValues, 'Rendered HTML must contain 1 night for Late Check-In room.');
            $this->assertContains('2', $renderedNightValues, 'Rendered HTML must contain 2 nights for early-checkout moved room.');

            foreach ($expectedByArrivingRoom as $roomNo => $expNights) {
                $this->assertArrayHasKey($roomNo, $renderedNightsByRoom, "Rendered HTML missing room {$roomNo}.");
                $this->assertSame(
                    (string) $expNights,
                    $renderedNightsByRoom[$roomNo],
                    "Rendered HTML column 7 (Đêm) mismatch for room {$roomNo}."
                );
            }

            $this->assertSame(
                $expectedTotalNights,
                array_sum(array_map('intval', $renderedNightValues)),
                'Sum of rendered HTML detail Đêm cells must match room_type_summary_total.nights.'
            );

            $summaryTotalCells = $xpath->query('//table[contains(@class, "summary-table")]//tr[contains(@class, "summary-total-row")]//td');
            $this->assertNotFalse($summaryTotalCells);
            $this->assertGreaterThanOrEqual(3, $summaryTotalCells->length);
            $this->assertSame(
                (string) $expectedTotalNights,
                trim((string) $summaryTotalCells->item(2)?->textContent),
                'Summary table total Đêm cell must equal room_type_summary_total.nights.'
            );

            $templateModel = new Template([
                'name' => (string) ($tplRow->name ?? 'Báo cáo phòng đến'),
                'report' => (string) $tplRow->report,
                'page_size' => (string) ($tplRow->page_size ?? 'A4'),
                'page_orientation' => (string) ($tplRow->page_orientation ?? 'portrait'),
                'css' => (string) $tplRow->css,
                'content_html' => (string) $tplRow->content_html,
            ]);

            $sheet = app(ReportSpreadsheetExportService::class)->build($templateModel, $rendered)->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            $foundMovedRoomNight = false;
            $foundDayUseZero = false;
            $foundSummaryTotalNights = false;

            $movedOrigRoomNo = $fixture['rooms'][5]['room_number']; // Scenario 5 full move next-day
            $dayUseRoomNo = $fixture['rooms'][1]['room_number']; // Scenario 2 Day-Use

            for ($r = 1; $r <= $highestRow; $r++) {
                $colA = trim((string) $sheet->getCell("A{$r}")->getValue());
                $colB = trim((string) $sheet->getCell("B{$r}")->getValue());
                $colE = $sheet->getCell("E{$r}")->getValue();
                $colG = $sheet->getCell("G{$r}")->getValue();

                if ($colB === $movedOrigRoomNo && is_numeric($colG) && (int) $colG === 4) {
                    $foundMovedRoomNight = true;
                }
                if ($colB === $dayUseRoomNo && is_numeric($colG) && (int) $colG === 0) {
                    $foundDayUseZero = true;
                }
                if ($colA === 'Tổng Giai Đoạn' && is_numeric($colE) && (int) $colE === $expectedTotalNights) {
                    $foundSummaryTotalNights = true;
                }
            }

            $this->assertTrue($foundMovedRoomNight, "Spreadsheet export must contain moved room {$movedOrigRoomNo} with 4 nights.");
            $this->assertTrue($foundDayUseZero, "Spreadsheet export must contain Day-Use room {$dayUseRoomNo} with 0 nights.");
            $this->assertTrue($foundSummaryTotalNights, "Spreadsheet export summary total must contain {$expectedTotalNights} nights.");

            $pdfResponse = app(ReportExportService::class)->download('pdf', $templateModel, $data, $rendered, 'ARRIVING_ROOMS');
            $pdfContent = (string) $pdfResponse->getContent();
            $this->assertStringStartsWith('%PDF', $pdfContent, 'PDF export must produce a valid PDF document.');
            $this->assertGreaterThan(1000, strlen($pdfContent));
        } finally {
            $db->rollBack();
        }
    }

    public function test_show_main_guest_zero_preserves_null_room_night_only_on_secondary_guests_and_children(): void
    {
        $db = $this->hktMysqlConnection();

        $db->beginTransaction();
        try {
            $rooms = $this->pickValidRooms($db, 2);
            $bookingId = $this->insertSyntheticBooking($db, 'TESTMV_MULTI_GUEST');

            // Moved chain: A (05/09 -> 06/09, status=100) -> B (06/09 -> 09/09, status=1)
            $this->insertBookingRoom($db, [
                'id' => 'TESTMV_MGA',
                'booking_id' => $bookingId,
                'room_number' => $rooms[0]['room_number'],
                'room_class_id' => $rooms[0]['room_class_id'],
                'arrival_date' => '2026-09-05',
                'actual_arrival_date' => '2026-09-05',
                'departure_date' => '2026-09-06',
                'CheckoutDate' => '2026-09-06',
                'NumOfDays' => 1,
                'ActutalNumOfDays' => 1,
                'adults' => 2,
                'children_qty' => 1,
                'status' => 100,
                'move_room' => 'TESTMV_MGB',
            ]);
            $this->insertBookingRoom($db, [
                'id' => 'TESTMV_MGB',
                'booking_id' => $bookingId,
                'room_number' => $rooms[1]['room_number'],
                'room_class_id' => $rooms[1]['room_class_id'],
                'arrival_date' => '2026-09-06',
                'actual_arrival_date' => '2026-09-06',
                'departure_date' => '2026-09-09',
                'CheckoutDate' => '2026-09-09',
                'NumOfDays' => 3,
                'ActutalNumOfDays' => 3,
                'adults' => 2,
                'children_qty' => 1,
                'status' => 1,
                'move_room' => null,
            ]);

            $gPrimary = $this->insertGuest($db, 'TESTMV_GP1', 'Primary Moved Guest');
            $gSecondary = $this->insertGuest($db, 'TESTMV_GS1', 'Secondary Moved Guest');
            $this->attachGuest($db, 'TESTMV_MGB', $gPrimary, 1, 1);
            $this->attachGuest($db, 'TESTMV_MGB', $gSecondary, 0, 1);

            $db->table('booking_children')->insert([
                'id' => 'TESTMV_CH1',
                'booking_id' => $bookingId,
                'booking_room_id' => 'TESTMV_MGB',
                'title' => 'Child',
                'full_name' => 'Moved Child Guest',
                'gender' => 1,
                'age_group' => 'child',
                'child_status' => 1,
            ]);
            $db->table('booking_room_children')->insert([
                'booking_child_id' => 'TESTMV_CH1',
                'booking_room_id' => 'TESTMV_MGB',
                'status' => 1,
                'actual_arrival_date' => '2026-09-05',
                'actual_checkout_date' => null,
            ]);

            $datasets = [
                'rpt_arriving_rooms' => $this->callArrivingRooms($db, '2026-09-05', '2026-09-05', $bookingId, 0),
                'rpt_due_in_rooms' => $this->callDueInRooms($db, '2026-09-05', '2026-09-05', $bookingId, 0),
                'rpt_departing_rooms' => $this->callDepartingRooms($db, '2026-09-09', '2026-09-09', $bookingId, 0),
                'rpt_due_out_rooms' => $this->callDueOutRooms($db, '2026-09-09', '2026-09-09', $bookingId, 0),
            ];

            foreach ($datasets as $proc => $rows) {
                $this->assertCount(3, $rows, "{$proc} with p_show_main_guest=0 must return primary + secondary + child rows.");

                $byFlag = [];
                foreach ($rows as $row) {
                    $flag = (int) $row['IsMainGuest'];
                    $byFlag[$flag] = $row;
                }

                $this->assertArrayHasKey(1, $byFlag, "{$proc} missing primary guest row (IsMainGuest=1).");
                $this->assertArrayHasKey(0, $byFlag, "{$proc} missing secondary guest row (IsMainGuest=0).");
                $this->assertArrayHasKey(-1, $byFlag, "{$proc} missing child row (IsMainGuest=-1).");

                $this->assertRoomNight(4, $byFlag[1]['RoomNight'] ?? null, "{$proc} primary guest");
                $this->assertNull($byFlag[0]['RoomNight'], "{$proc} secondary guest must keep RoomNight = NULL.");
                $this->assertNull($byFlag[-1]['RoomNight'], "{$proc} child row must keep RoomNight = NULL.");
            }

            // Summary must not double-count nights across primary + secondary + child rows.
            $summary = app(ArrivingRoomsSummaryService::class)->summarize($datasets['rpt_arriving_rooms']);
            $this->assertSame(1, $summary['total']['qty']);
            $this->assertSame(4, $summary['total']['nights']);
        } finally {
            $db->rollBack();
        }
    }

    public function test_zero_date_root_handling_never_produces_null_room_night(): void
    {
        $db = $this->hktMysqlConnection();
        $origSqlMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS m')->m ?? '');

        $db->beginTransaction();
        try {
            $rooms = $this->pickValidRooms($db, 4);
            $bookingId = $this->insertSyntheticBooking($db, 'TESTMV_ZERO_DATE');

            // Temporarily relax NO_ZERO_DATE / NO_ZERO_IN_DATE inside transaction to seed legacy-imported '0000-00-00' rows.
            $db->statement("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");

            // Chain Z1: root has actual_arrival_date = '0000-00-00', valid arrival_date = 05/09; leaf departs 09/09.
            $this->insertBookingRoom($db, [
                'id' => 'TESTMV_Z1A',
                'booking_id' => $bookingId,
                'room_number' => $rooms[0]['room_number'],
                'room_class_id' => $rooms[0]['room_class_id'],
                'arrival_date' => '2026-09-05',
                'actual_arrival_date' => '0000-00-00',
                'departure_date' => '2026-09-06',
                'CheckoutDate' => '2026-09-06',
                'NumOfDays' => 1,
                'ActutalNumOfDays' => 1,
                'status' => 100,
                'move_room' => 'TESTMV_Z1B',
            ]);
            $this->insertBookingRoom($db, [
                'id' => 'TESTMV_Z1B',
                'booking_id' => $bookingId,
                'room_number' => $rooms[1]['room_number'],
                'room_class_id' => $rooms[1]['room_class_id'],
                'arrival_date' => '2026-09-06',
                'actual_arrival_date' => '2026-09-06',
                'departure_date' => '2026-09-09',
                'CheckoutDate' => '2026-09-09',
                'NumOfDays' => 3,
                'ActutalNumOfDays' => 3,
                'status' => 1,
                'move_room' => null,
            ]);

            // Chain Z2: root actual_arrival_date = '0000-00-00' AND leaf actual_arrival_date/CheckoutDate = '0000-00-00'.
            $this->insertBookingRoom($db, [
                'id' => 'TESTMV_Z2A',
                'booking_id' => $bookingId,
                'room_number' => $rooms[2]['room_number'],
                'room_class_id' => $rooms[2]['room_class_id'],
                'arrival_date' => '2026-09-05',
                'actual_arrival_date' => '0000-00-00',
                'departure_date' => '2026-09-06',
                'CheckoutDate' => '0000-00-00',
                'NumOfDays' => 1,
                'ActutalNumOfDays' => 1,
                'status' => 100,
                'move_room' => 'TESTMV_Z2B',
            ]);
            $this->insertBookingRoom($db, [
                'id' => 'TESTMV_Z2B',
                'booking_id' => $bookingId,
                'room_number' => $rooms[3]['room_number'],
                'room_class_id' => $rooms[3]['room_class_id'],
                'arrival_date' => '2026-09-06',
                'actual_arrival_date' => '0000-00-00',
                'departure_date' => '2026-09-09',
                'CheckoutDate' => '0000-00-00',
                'NumOfDays' => 3,
                'ActutalNumOfDays' => 3,
                'status' => 1,
                'move_room' => null,
            ]);

            // Restore strict session sql_mode BEFORE invoking the 4 stored procedures.
            $db->statement('SET SESSION sql_mode = ?', [$origSqlMode]);

            $g1 = $this->insertGuest($db, 'TESTMV_GZ1', 'ZeroDate Guest 1');
            $g2 = $this->insertGuest($db, 'TESTMV_GZ2', 'ZeroDate Guest 2');
            $this->attachGuest($db, 'TESTMV_Z1B', $g1, 1, 1);
            $this->attachGuest($db, 'TESTMV_Z2B', $g2, 1, 1);

            $datasets = [
                'rpt_arriving_rooms' => $this->indexByRentalRoomId(
                    $this->callArrivingRooms($db, '2026-09-05', '2026-09-05', $bookingId, 1)
                ),
                'rpt_due_in_rooms' => $this->indexByRentalRoomId(
                    $this->callDueInRooms($db, '2026-09-05', '2026-09-05', $bookingId, 1)
                ),
                'rpt_departing_rooms' => $this->indexByRentalRoomId(
                    $this->callDepartingRooms($db, '2026-09-09', '2026-09-09', $bookingId, 1)
                ),
                'rpt_due_out_rooms' => $this->indexByRentalRoomId(
                    $this->callDueOutRooms($db, '2026-09-09', '2026-09-09', $bookingId, 1)
                ),
            ];

            foreach ($datasets as $proc => $indexed) {
                foreach (['TESTMV_Z1B', 'TESTMV_Z2B'] as $leafId) {
                    $this->assertArrayHasKey($leafId, $indexed, "{$proc} must return {$leafId} despite legacy zero-date.");
                    $this->assertRoomNight(
                        4,
                        $indexed[$leafId][0]['RoomNight'] ?? null,
                        "{$proc} zero-date chain {$leafId}"
                    );
                }
            }
        } finally {
            $db->rollBack();
            $db->statement('SET SESSION sql_mode = ?', [$origSqlMode]);
        }
    }

    // -------------------------------------------------------------------------
    // Fixtures & Helpers
    // -------------------------------------------------------------------------

    private function hktMysqlConnection(): ConnectionInterface
    {
        $db = DB::connection('mysql_hkt1');
        try {
            $db->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL mysql_hkt1 is not reachable: '.$e->getMessage());
        }

        foreach (self::PROCEDURES as $proc) {
            $exists = $db->selectOne(
                'SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = ? AND routine_name = ?',
                ['PROCEDURE', $proc]
            );
            if (! $exists) {
                $this->markTestSkipped("Stored procedure {$proc} does not exist on mysql_hkt1.");
            }
        }

        return $db;
    }

    /**
     * @return list<array{room_number: string, room_class_id: int}>
     */
    private function pickValidRooms(ConnectionInterface $db, int $needed): array
    {
        $query = $db->table('rooms')->whereRaw("room_number NOT LIKE '0%'");
        if ($db->getSchemaBuilder()->hasColumn('rooms', 'is_internal')) {
            $query->where('is_internal', 0);
        }

        $rows = $query
            ->orderBy('orders')
            ->orderBy('room_number')
            ->limit($needed)
            ->get(['room_number', 'room_class_id']);

        if ($rows->count() < $needed) {
            $this->markTestSkipped("Need at least {$needed} non-internal rooms on mysql_hkt1.");
        }

        return $rows->map(static fn ($r): array => [
            'room_number' => (string) $r->room_number,
            'room_class_id' => (int) $r->room_class_id,
        ])->values()->all();
    }

    private function insertSyntheticBooking(ConnectionInterface $db, string $name): int
    {
        $availRegStatusId = $db->table('registration_statuses')
            ->where('is_availability', 1)
            ->orderBy('id')
            ->value('booking_status_id');
        $companyId = $db->table('companies')->orderBy('id')->value('id');

        return (int) $db->table('bookings')->insertGetId([
            'booking_name' => $name,
            'arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'num_of_days' => 4,
            'booking_date' => '2026-09-01',
            'status' => 1,
            'registration_status_id' => $availRegStatusId,
            'company_id' => $companyId,
            'note' => 'Synthetic moved-room nights test',
            'created_by' => 'phpunit',
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insertBookingRoom(ConnectionInterface $db, array $overrides): void
    {
        $defaults = [
            'arrival_time' => '14:00:00',
            'departure_time' => '12:00:00',
            'CheckoutTime' => null,
            'rate' => 1200000.00,
            'breakfast' => 1,
            'is_day_use' => 0,
            'adults' => 2,
            'babies' => 0,
            'children_qty' => 0,
            'extra_bed_qty' => 0,
            'extra_bed_rate' => 0.00,
            'status' => 1,
            'move_room' => null,
            'deleted_at' => null,
        ];

        $db->table('booking_rooms')->insert(array_merge($defaults, $overrides));
    }

    private function insertGuest(ConnectionInterface $db, string $id, string $fullName): string
    {
        $db->table('guests')->insert([
            'id' => $id,
            'title' => 'Mr.',
            'full_name' => $fullName,
            'gender' => 1,
            'phone' => '0900000000',
            'guest_status' => 1,
        ]);

        return $id;
    }

    private function attachGuest(
        ConnectionInterface $db,
        string $roomId,
        string $guestId,
        int $isPrimary,
        int $status,
        ?string $actualCheckoutDate = null
    ): void {
        $db->table('booking_room_guests')->insert([
            'booking_room_id' => $roomId,
            'guest_id' => $guestId,
            'is_primary' => $isPrimary,
            'status' => $status,
            'actual_arrival_date' => '2026-09-05',
            'actual_checkout_date' => $actualCheckoutDate,
        ]);
    }

    /**
     * Seeds all 12 scenarios under one synthetic booking (05/09/2026 -> 09/09/2026, 4 nights).
     *
     * @return array{
     *     booking_id: int,
     *     rooms: list<array{room_number: string, room_class_id: int}>,
     *     expected: array<string, array{nights: int, arriving_room: string, departing_room: string, label: string}>
     * }
     */
    private function seedMovedRoomScenarios(ConnectionInterface $db): array
    {
        $rooms = $this->pickValidRooms($db, 23);
        $bookingId = $this->insertSyntheticBooking($db, 'TESTMV_12_SCENARIOS');

        $expected = [];
        $guestSeq = 1;
        $bindPrimaryGuest = function (string $roomId, int $status = 1, ?string $checkoutDate = null) use ($db, &$guestSeq): void {
            $gid = sprintf('TESTMV_G%02d', $guestSeq++);
            $this->insertGuest($db, $gid, "MovedTest Guest {$roomId}");
            $this->attachGuest($db, $roomId, $gid, 1, $status, $checkoutDate);
        };

        // 1. Unmoved normal overnight room (05/09 -> 09/09, ActutalNumOfDays = 4) -> 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_01',
            'booking_id' => $bookingId,
            'room_number' => $rooms[0]['room_number'],
            'room_class_id' => $rooms[0]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 4,
            'ActutalNumOfDays' => 4,
            'is_day_use' => 0,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_01');
        $expected['TESTMV_01'] = [
            'nights' => 4,
            'arriving_room' => $rooms[0]['room_number'],
            'departing_room' => $rooms[0]['room_number'],
            'label' => 'Scenario 1: unmoved normal overnight',
        ];

        // 2. Unmoved Day-Use room (05/09 -> 05/09, is_day_use = 1, ActutalNumOfDays = 0) -> 0
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_02',
            'booking_id' => $bookingId,
            'room_number' => $rooms[1]['room_number'],
            'room_class_id' => $rooms[1]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-05',
            'CheckoutDate' => '2026-09-05',
            'NumOfDays' => 0,
            'ActutalNumOfDays' => 0,
            'is_day_use' => 1,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_02');
        $expected['TESTMV_02'] = [
            'nights' => 0,
            'arriving_room' => $rooms[1]['room_number'],
            'departing_room' => $rooms[1]['room_number'],
            'label' => 'Scenario 2: unmoved Day-Use',
        ];

        // 3. Unmoved Late Check-In room (05/09 -> 05/09, is_day_use = 0, ActutalNumOfDays = 1) -> 1
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_03',
            'booking_id' => $bookingId,
            'room_number' => $rooms[2]['room_number'],
            'room_class_id' => $rooms[2]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-05',
            'CheckoutDate' => '2026-09-05',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'is_day_use' => 0,
            'status' => 2,
        ]);
        $bindPrimaryGuest('TESTMV_03', 2, '2026-09-05');
        $expected['TESTMV_03'] = [
            'nights' => 1,
            'arriving_room' => $rooms[2]['room_number'],
            'departing_room' => $rooms[2]['room_number'],
            'label' => 'Scenario 3: unmoved Late Check-In',
        ];

        // 4. Full move same-day (A 05/09 -> B 05/09..09/09) -> 4, Room=A in arriving/due_in, Room=B in departing/due_out
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_04A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[3]['room_number'],
            'room_class_id' => $rooms[3]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-05',
            'CheckoutDate' => '2026-09-05',
            'NumOfDays' => 0,
            'ActutalNumOfDays' => 0,
            'status' => 100,
            'move_room' => 'TESTMV_04B',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_04B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[4]['room_number'],
            'room_class_id' => $rooms[4]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 4,
            'ActutalNumOfDays' => 4,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_04B');
        $expected['TESTMV_04B'] = [
            'nights' => 4,
            'arriving_room' => $rooms[3]['room_number'],
            'departing_room' => $rooms[4]['room_number'],
            'label' => 'Scenario 4: full move same-day',
        ];

        // 5. Full move next-day (A 05/09 -> B 06/09..09/09, ActutalNumOfDays = 1, 3) -> 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_05A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[5]['room_number'],
            'room_class_id' => $rooms[5]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_05B',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_05B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[6]['room_number'],
            'room_class_id' => $rooms[6]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-06',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_05B');
        $expected['TESTMV_05B'] = [
            'nights' => 4,
            'arriving_room' => $rooms[5]['room_number'],
            'departing_room' => $rooms[6]['room_number'],
            'label' => 'Scenario 5: full move next-day',
        ];

        // 6. 3-hop move chain (A 05/09 -> B 06/09 -> C 07/09..09/09, ActutalNumOfDays = 1, 1, 2) -> 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_06A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[7]['room_number'],
            'room_class_id' => $rooms[7]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_06B',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_06B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[8]['room_number'],
            'room_class_id' => $rooms[8]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-06',
            'departure_date' => '2026-09-07',
            'CheckoutDate' => '2026-09-07',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_06C',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_06C',
            'booking_id' => $bookingId,
            'room_number' => $rooms[9]['room_number'],
            'room_class_id' => $rooms[9]['room_class_id'],
            'arrival_date' => '2026-09-07',
            'actual_arrival_date' => '2026-09-07',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 2,
            'ActutalNumOfDays' => 2,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_06C');
        $expected['TESTMV_06C'] = [
            'nights' => 4,
            'arriving_room' => $rooms[7]['room_number'],
            'departing_room' => $rooms[9]['room_number'],
            'label' => 'Scenario 6: 3-hop move chain',
        ];

        // 7. Partial move next-day (move_room = NULL on source A; B has arrival_date=06/09, actual_arrival_date=05/09, ActutalNumOfDays=3) -> 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_07A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[10]['room_number'],
            'room_class_id' => $rooms[10]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 4,
            'ActutalNumOfDays' => 4,
            'status' => 1,
            'move_room' => null,
        ]);
        $bindPrimaryGuest('TESTMV_07A');
        $expected['TESTMV_07A'] = [
            'nights' => 4,
            'arriving_room' => $rooms[10]['room_number'],
            'departing_room' => $rooms[10]['room_number'],
            'label' => 'Scenario 7 source: remaining guest in A',
        ];
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_07B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[11]['room_number'],
            'room_class_id' => $rooms[11]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'status' => 1,
            'move_room' => null,
        ]);
        $bindPrimaryGuest('TESTMV_07B');
        $expected['TESTMV_07B'] = [
            'nights' => 4,
            'arriving_room' => $rooms[11]['room_number'],
            'departing_room' => $rooms[11]['room_number'],
            'label' => 'Scenario 7: partial move next-day',
        ];

        // 8. Partial move on checkout day (move_room = NULL, arrival_date=09/09, actual_arrival_date=05/09, ActutalNumOfDays=0) -> 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_08A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[12]['room_number'],
            'room_class_id' => $rooms[12]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 4,
            'ActutalNumOfDays' => 4,
            'status' => 1,
            'move_room' => null,
        ]);
        $bindPrimaryGuest('TESTMV_08A');
        $expected['TESTMV_08A'] = [
            'nights' => 4,
            'arriving_room' => $rooms[12]['room_number'],
            'departing_room' => $rooms[12]['room_number'],
            'label' => 'Scenario 8 source: remaining guest in A',
        ];
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_08B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[13]['room_number'],
            'room_class_id' => $rooms[13]['room_class_id'],
            'arrival_date' => '2026-09-09',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 0,
            'ActutalNumOfDays' => 0,
            'status' => 1,
            'move_room' => null,
        ]);
        $bindPrimaryGuest('TESTMV_08B');
        $expected['TESTMV_08B'] = [
            'nights' => 4,
            'arriving_room' => $rooms[13]['room_number'],
            'departing_room' => $rooms[13]['room_number'],
            'label' => 'Scenario 8: partial move on checkout day',
        ];

        // 9. Full move with early checkout (A 05/09 -> B 06/09, B.status=2, B.CheckoutDate=07/09, B.ActutalNumOfDays=1) -> 2
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_09A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[14]['room_number'],
            'room_class_id' => $rooms[14]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_09B',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_09B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[15]['room_number'],
            'room_class_id' => $rooms[15]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-06',
            'departure_date' => '2026-09-09',
            'planned_departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-07',
            'CheckoutTime' => '10:30:00',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 1,
            'status' => 2,
        ]);
        $bindPrimaryGuest('TESTMV_09B', 2, '2026-09-07');
        $expected['TESTMV_09B'] = [
            'nights' => 2,
            'arriving_room' => $rooms[14]['room_number'],
            'departing_room' => $rooms[15]['room_number'],
            'label' => 'Scenario 9: full move with early checkout',
        ];

        // 10. Full move with root actual_arrival_date = NULL and leaf CheckoutDate = NULL -> 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_10A',
            'booking_id' => $bookingId,
            'room_number' => $rooms[16]['room_number'],
            'room_class_id' => $rooms[16]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => null,
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_10B',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_10B',
            'booking_id' => $bookingId,
            'room_number' => $rooms[17]['room_number'],
            'room_class_id' => $rooms[17]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => null,
            'departure_date' => '2026-09-09',
            'CheckoutDate' => null,
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_10B');
        $expected['TESTMV_10B'] = [
            'nights' => 4,
            'arriving_room' => $rooms[16]['room_number'],
            'departing_room' => $rooms[17]['room_number'],
            'label' => 'Scenario 10: full move with NULL actual_arrival_date and NULL CheckoutDate',
        ];

        // 11. Merge move (2 source rooms M1, M2 both point move_room = Target.id) -> single deterministic row with 4
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_11M1',
            'booking_id' => $bookingId,
            'room_number' => $rooms[18]['room_number'],
            'room_class_id' => $rooms[18]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_11T',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_11M2',
            'booking_id' => $bookingId,
            'room_number' => $rooms[19]['room_number'],
            'room_class_id' => $rooms[19]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-06',
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 0,
            'ActutalNumOfDays' => 0,
            'status' => 100,
            'move_room' => 'TESTMV_11T',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_11T',
            'booking_id' => $bookingId,
            'room_number' => $rooms[20]['room_number'],
            'room_class_id' => $rooms[20]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-06',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'status' => 1,
        ]);
        $bindPrimaryGuest('TESTMV_11T');
        $expected['TESTMV_11T'] = [
            'nights' => 4,
            'arriving_room' => $rooms[18]['room_number'],
            'departing_room' => $rooms[20]['room_number'],
            'label' => 'Scenario 11: merge move (2 sources -> 1 target)',
        ];

        // 12. Cycle-guard test (C1.move_room = C2, C2.move_room = C1; C1.status = 100, C2.status = 1) -> 4 without loop
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_12C1',
            'booking_id' => $bookingId,
            'room_number' => $rooms[21]['room_number'],
            'room_class_id' => $rooms[21]['room_class_id'],
            'arrival_date' => '2026-09-05',
            'actual_arrival_date' => '2026-09-05',
            'departure_date' => '2026-09-06',
            'CheckoutDate' => '2026-09-06',
            'NumOfDays' => 1,
            'ActutalNumOfDays' => 1,
            'status' => 100,
            'move_room' => 'TESTMV_12C2',
        ]);
        $this->insertBookingRoom($db, [
            'id' => 'TESTMV_12C2',
            'booking_id' => $bookingId,
            'room_number' => $rooms[22]['room_number'],
            'room_class_id' => $rooms[22]['room_class_id'],
            'arrival_date' => '2026-09-06',
            'actual_arrival_date' => '2026-09-06',
            'departure_date' => '2026-09-09',
            'CheckoutDate' => '2026-09-09',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'status' => 1,
            'move_room' => 'TESTMV_12C1',
        ]);
        $bindPrimaryGuest('TESTMV_12C2');
        $expected['TESTMV_12C2'] = [
            'nights' => 4,
            'arriving_room' => $rooms[21]['room_number'],
            'departing_room' => $rooms[22]['room_number'],
            'label' => 'Scenario 12: cycle-guard (C1 <-> C2)',
        ];

        return [
            'booking_id' => $bookingId,
            'rooms' => $rooms,
            'expected' => $expected,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function callArrivingRooms(
        ConnectionInterface $db,
        string $from,
        string $to,
        int $bookingId,
        int $showMainGuest
    ): array {
        $rows = $db->select(
            'CALL rpt_arriving_rooms(?, ?, NULL, NULL, NULL, NULL, ?, ?, 1)',
            [$from, $to, $bookingId, $showMainGuest]
        );

        return array_map(static fn ($r): array => (array) $r, $rows);
    }

    /** @return list<array<string, mixed>> */
    private function callDueInRooms(
        ConnectionInterface $db,
        string $from,
        string $to,
        int $bookingId,
        int $showMainGuest
    ): array {
        $rows = $db->select(
            'CALL rpt_due_in_rooms(?, ?, NULL, NULL, ?, NULL, NULL, ?)',
            [$from, $to, $bookingId, $showMainGuest]
        );

        return array_map(static fn ($r): array => (array) $r, $rows);
    }

    /** @return list<array<string, mixed>> */
    private function callDepartingRooms(
        ConnectionInterface $db,
        string $from,
        string $to,
        int $bookingId,
        int $showMainGuest
    ): array {
        $rows = $db->select(
            'CALL rpt_departing_rooms(?, ?, NULL, NULL, NULL, NULL, ?, ?, 1, 0)',
            [$from, $to, $bookingId, $showMainGuest]
        );

        return array_map(static fn ($r): array => (array) $r, $rows);
    }

    /** @return list<array<string, mixed>> */
    private function callDueOutRooms(
        ConnectionInterface $db,
        string $from,
        string $to,
        int $bookingId,
        int $showMainGuest
    ): array {
        $rows = $db->select(
            'CALL rpt_due_out_rooms(?, ?, NULL, NULL, NULL, NULL, ?, ?)',
            [$from, $to, $bookingId, $showMainGuest]
        );

        return array_map(static fn ($r): array => (array) $r, $rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function indexByRentalRoomId(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $id = (string) ($row['RentalRoomId'] ?? '');
            $indexed[$id][] = $row;
        }

        return $indexed;
    }

    private function assertRoomNight(int $expected, mixed $actual, string $context): void
    {
        $this->assertNotNull($actual, "{$context}: RoomNight must not be NULL.");
        $this->assertNotSame('', trim((string) $actual), "{$context}: RoomNight must not be blank.");
        $this->assertTrue(
            is_int($actual) || ctype_digit((string) $actual),
            "{$context}: RoomNight must be a non-negative integer, got ".var_export($actual, true)
        );
        $this->assertSame($expected, (int) $actual, "{$context}: unexpected RoomNight value.");
    }
}
