<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Template;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\Reports\TotalRevenueDataAdapter;
use App\Services\TemplateRendererService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

final class Tasks516588595ReportsFixTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php';

    /**
     * Test 1 — Static Architecture & MySQL 8 Safety Audit on the Tasks 516/588/595 migration.
     */
    public function test_migration_architecture_and_mysql8_safety_audit(): void
    {
        $path = database_path(self::MIGRATION);
        $this->assertFileExists($path, 'Migration file for Tasks 516/588/595 must exist.');

        $source = (string) file_get_contents($path);
        $this->assertNotSame('', $source);

        // Single-connection pattern: must use DB::connection($this->getConnection()) and never loop branches.
        $this->assertStringContainsString('DB::connection($this->getConnection())', $source);
        $this->assertStringNotContainsString('database_domains', $source);
        foreach (['mysql_hkt1', 'mysql_hkt2', 'mysql_hkt3', 'mysql_hkt4'] as $branchConn) {
            $this->assertStringNotContainsString($branchConn, $source, "Migration must not hardcode branch connection {$branchConn}.");
        }

        // Extract the up() SQL body of all 3 stored procedures and assert READS SQL DATA.
        $expectedRevSql = $this->extractUpProcedureSql($source, 'rpt_expected_room_revenue_night_audit');
        $revenueArmySql = $this->extractUpProcedureSql($source, 'rpt_revenue_army');
        $totalRevSql = $this->extractUpProcedureSql($source, 'rpt_total_revenue');

        foreach ([
            'rpt_expected_room_revenue_night_audit' => $expectedRevSql,
            'rpt_revenue_army' => $revenueArmySql,
            'rpt_total_revenue' => $totalRevSql,
        ] as $procName => $procSql) {
            $this->assertMatchesRegularExpression(
                '/\bREADS\s+SQL\s+DATA\b/i',
                $procSql,
                "{$procName} must declare READS SQL DATA."
            );
        }

        // MySQL 8 Safety Linter on rpt_revenue_army.
        $cleanArmy = $this->stripSqlComments($revenueArmySql);
        $cleanTotalRev = $this->stripSqlComments($totalRevSql);

        // 1. ZERO CREATE TEMPORARY TABLE ... AS SELECT/WITH (MySQL 8 GTID Error 1786).
        $this->assertSame(
            0,
            preg_match('/CREATE\s+TEMPORARY\s+TABLE\b[^;]*\bAS\s+(?:SELECT|WITH)\b/i', $cleanArmy),
            'rpt_revenue_army must not contain CREATE TEMPORARY TABLE ... AS SELECT/WITH (GTID Error 1786).'
        );

        // 2. ZERO temporary table reopen within any single SQL statement (MySQL 8 Error 1137).
        preg_match_all('/\b(tmp_ra_[a-z0-9_]+)\b/i', $cleanArmy, $tmpMatches);
        $tempTables = array_values(array_unique(array_map('strtolower', $tmpMatches[1] ?? [])));
        $this->assertNotEmpty($tempTables, 'rpt_revenue_army should declare tmp_ra_* temporary tables.');

        $statements = array_filter(array_map('trim', explode(';', $cleanArmy)), static fn (string $s): bool => $s !== '');
        foreach ($statements as $stmt) {
            // Exclude DDL statements (DROP TEMPORARY TABLE / CREATE TEMPORARY TABLE).
            if (preg_match('/\b(?:DROP|CREATE)\s+TEMPORARY\s+TABLE\b/i', $stmt) === 1) {
                continue;
            }

            $stmtWithoutStrings = preg_replace("/'(?:''|[^'])*'/", "''", $stmt) ?? $stmt;
            $referencedTemps = [];
            foreach ($tempTables as $tempTable) {
                $count = preg_match_all('/\b'.preg_quote($tempTable, '/').'\b/i', $stmtWithoutStrings);
                $this->assertLessThanOrEqual(
                    1,
                    $count,
                    "MySQL 8 Error 1137 violation: '{$tempTable}' referenced {$count} times in one statement:\n{$stmt}"
                );
                if ($count === 1) {
                    $referencedTemps[] = $tempTable;
                }
            }

            // Guard against CTE-mediated temp table reopen (CTE wrapping a tmp_ra_* referenced >1 time).
            if ($referencedTemps !== [] && preg_match('/\bWITH\s+(?:RECURSIVE\s+)?/i', $stmtWithoutStrings) === 1) {
                preg_match_all('/(?:WITH\s+(?:RECURSIVE\s+)?|,)\s*`?([a-z_][a-z0-9_]*)`?\s+AS\s*\(/i', $stmtWithoutStrings, $cteMatches);
                foreach ($cteMatches[1] ?? [] as $cteName) {
                    $cteOccurrences = preg_match_all('/\b'.preg_quote($cteName, '/').'\b/i', $stmtWithoutStrings);
                    $this->assertLessThanOrEqual(
                        2,
                        $cteOccurrences,
                        "MySQL 8 Error 1137 CTE reopen risk: CTE '{$cteName}' in a statement using tmp_ra_* appears {$cteOccurrences} times:\n{$stmt}"
                    );
                }
            }
        }

        // 3. ZERO unsafe CAST(pm.id AS CHAR) = p.payment_method_id collation mix (MySQL 8 Error 1267).
        $this->assertSame(
            0,
            preg_match('/CAST\s*\(\s*pm\.id\s+AS\s+CHAR\s*\)\s*=\s*p\.payment_method_id/i', $cleanArmy),
            'rpt_revenue_army must not compare CAST(pm.id AS CHAR) = p.payment_method_id (MySQL 8 Error 1267).'
        );
        $this->assertSame(
            0,
            preg_match('/CAST\s*\(\s*pm\.id\s+AS\s+CHAR\s*\)\s*=\s*p\.payment_method_id/i', $cleanTotalRev),
            'rpt_total_revenue must not compare CAST(pm.id AS CHAR) = p.payment_method_id (MySQL 8 Error 1267).'
        );

        // 4. Task 588 supplementary service rules in rpt_revenue_army.
        $this->assertStringContainsStringIgnoringCase('booking_child_breakfast_details', $cleanArmy);
        $this->assertStringContainsStringIgnoringCase('extra_bed_qty', $cleanArmy);
        $this->assertMatchesRegularExpression("/'BC'/", $cleanArmy);
        $this->assertSame(
            0,
            preg_match('/COALESCE\s*\(\s*brs\.is_posted\s*,\s*0\s*\)\s*=\s*0/i', $cleanArmy),
            'rpt_revenue_army must not filter out legacy SP2102 booking_room_services rows with is_posted = 1 and service_bill_id IS NULL.'
        );
    }

    /**
     * Test 2 — Migration Template Patching, Idempotency & Reversibility (up -> up -> down -> up).
     */
    public function test_migration_patches_templates_idempotently_and_reverts_cleanly(): void
    {
        $seeded = $this->seedPreMigrationTemplates();

        $migration = require database_path(self::MIGRATION);

        // 1st up()
        $migration->up();

        $errAfter1 = DB::table('templates')->find($seeded['err_id']);
        $raAfter1 = DB::table('templates')->find($seeded['ra_id']);
        $trAfter1 = DB::table('templates')->find($seeded['tr_id']);

        $this->assertPostMigrationTemplates($errAfter1, $raAfter1, $trAfter1);

        // Snapshots created in template_versions for all 3 templates.
        foreach (['err_id', 'ra_id', 'tr_id'] as $key) {
            $this->assertGreaterThanOrEqual(
                1,
                DB::table('template_versions')->where('template_id', $seeded[$key])->count(),
                "Migration must snapshot template_versions before updating {$key}."
            );
        }
        $versionCountAfterUp1 = DB::table('template_versions')->count();

        // 2nd up() — idempotency check
        $migration->up();

        $errAfter2 = DB::table('templates')->find($seeded['err_id']);
        $raAfter2 = DB::table('templates')->find($seeded['ra_id']);
        $trAfter2 = DB::table('templates')->find($seeded['tr_id']);

        $this->assertSame($errAfter1->content_html, $errAfter2->content_html);
        $this->assertSame($errAfter1->content_json, $errAfter2->content_json);
        $this->assertSame($errAfter1->css, $errAfter2->css);

        $this->assertSame($raAfter1->content_html, $raAfter2->content_html);
        $this->assertSame($raAfter1->content_json, $raAfter2->content_json);
        $this->assertSame($raAfter1->css, $raAfter2->css);

        $this->assertSame($trAfter1->content_html, $trAfter2->content_html);
        $this->assertSame($trAfter1->content_json, $trAfter2->content_json);
        $this->assertSame($trAfter1->css, $trAfter2->css);
        $this->assertSame($versionCountAfterUp1, DB::table('template_versions')->count(), 'Idempotent 2nd up() must not insert duplicate snapshots.');

        // down() — rollback check
        $migration->down();

        $errDown = DB::table('templates')->find($seeded['err_id']);
        $raDown = DB::table('templates')->find($seeded['ra_id']);
        $trDown = DB::table('templates')->find($seeded['tr_id']);

        $errDownWidths = $this->extractColgroupWidths((string) $errDown->content_html);
        $this->assertEquals(8.0, $errDownWidths[4] ?? null, 'ArrivalDate HTML col must revert to 8%.');
        $this->assertEquals(8.0, $errDownWidths[5] ?? null, 'DepartureDate HTML col must revert to 8%.');
        $errDownCols = collect(json_decode((string) $errDown->content_json, true)['detail'][0]['columns'] ?? [])->keyBy('field');
        $this->assertSame('8%', $errDownCols['ArrivalDate']['width'] ?? null);
        $this->assertSame('8%', $errDownCols['DepartureDate']['width'] ?? null);
        $this->assertDoesNotMatchRegularExpression('/white-space\s*:\s*nowrap/i', (string) $errDown->css);

        $this->assertStringNotContainsString('Roboto', (string) $raDown->css);

        $this->assertStringNotContainsString('data-pms-keep-together', (string) $trDown->content_html);
        $this->assertStringNotContainsString('data-pms-keep-together', (string) $trDown->content_json);
        $this->assertStringContainsString('pms-number-format:en-us-decimal', (string) $trDown->css);

        // Re-apply up() after rollback
        $migration->up();

        $errAfter3 = DB::table('templates')->find($seeded['err_id']);
        $raAfter3 = DB::table('templates')->find($seeded['ra_id']);
        $trAfter3 = DB::table('templates')->find($seeded['tr_id']);
        $this->assertPostMigrationTemplates($errAfter3, $raAfter3, $trAfter3);
    }

    /**
     * Test 3A — Live MySQL Stored Procedure Execution Tests for Task 516 (rpt_expected_room_revenue_night_audit).
     */
    public function test_task_516_expected_room_revenue_stored_procedure_scenarios(): void
    {
        $db = $this->hktMysqlConnection('rpt_expected_room_revenue_night_audit');
        [$roomClassId, $rooms] = $this->pickValidRoomFixtures($db, 7);
        $prefix = (string) ($db->table('hotel_settings')->orderBy('id')->value('prefix_booking_id') ?? '');

        $day4 = '2032-05-04';
        $day5 = '2032-05-05';
        $day6 = '2032-05-06';

        $db->beginTransaction();
        try {
            $insertBooking = static function (string $name, string $arr, string $dep, int $days, int $status, int $isDayUse = 0) use ($db, $day4): int {
                return (int) $db->table('bookings')->insertGetId([
                    'booking_name' => $name,
                    'booking_date' => $day4,
                    'created_by' => 'QA516',
                    'arrival_date' => $arr,
                    'departure_date' => $dep,
                    'num_of_days' => $days,
                    'is_day_use' => $isDayUse,
                    'status' => $status,
                ]);
            };

            $insertRmBill = static function (int $bookingId, string $roomId, string $billDate, string $rnbDate, float $amount, int $isRoomNight) use ($db): void {
                $billId = (int) $db->table('service_bills')->insertGetId([
                    'Date' => $billDate.' 14:00:00',
                    'OpenTime' => '14:00',
                    'Guest' => 'QA516',
                    'DepartmentId' => 'FO',
                    'ServiceId' => 'RM',
                    'DescriptionServive' => 'Tiền phòng',
                    'Quantity' => 1,
                    'Amount' => $amount,
                    'Edit' => 0,
                    'RegisterId1' => $bookingId,
                    'RentalRoomId1' => $roomId,
                    'Username' => 'QA516',
                ], 'Ma');
                $db->table('service_bill_details')->insert([
                    'BillServiceId' => $billId,
                    'Ma' => 1,
                    'DepartmentId' => 'FO',
                    'ServiceId' => 'RM',
                    'DescriptionServive' => 'Tiền phòng',
                    'Quantity' => 1,
                    'Amount' => $amount,
                ]);
                $db->table('room_night_bills')->insert([
                    'bill_id' => $billId,
                    'date' => $rnbDate,
                    'rate' => $amount,
                    'is_room_night' => $isRoomNight,
                ]);
            };

            // 1. Room 04/05 - 05/05 after lateCheckIn (arrival_date = 05/05, departure_date = 05/05, ActutalNumOfDays = 1, is_day_use = 0) with RM charge on 04/05
            $bk1 = $insertBooking('T516_LATE_IN', $day4, $day5, 1, 1);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R1',
                'booking_id' => $bk1,
                'room_number' => $rooms[0],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day5,
                'departure_date' => $day5,
                'CheckoutDate' => $day5,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 600000,
                'status' => 1,
            ]);
            $insertRmBill($bk1, 'T516_R1', $day4, $day4, 600000, 1);

            // 2. Room 04/05 - 05/05 with surcharge RM bill (sb.Date = 05/05, rnb.date = 04/05, rnb.is_room_night = 0)
            $bk2 = $insertBooking('T516_SURCHARGE_RM', $day4, $day5, 1, 2);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R2',
                'booking_id' => $bk2,
                'room_number' => $rooms[1],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day4,
                'departure_date' => $day5,
                'CheckoutDate' => $day5,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 700000,
                'status' => 2,
            ]);
            $insertRmBill($bk2, 'T516_R2', $day5, $day4, 350000, 0);

            // 3. Day Use room (05/05 - 05/05, is_day_use = 1, status = 2 checked out, NO RM bill)
            $bk3 = $insertBooking('T516_DU_CO_NOBILL', $day5, $day5, 0, 2, 1);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R3',
                'booking_id' => $bk3,
                'room_number' => $rooms[2],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day5,
                'departure_date' => $day5,
                'CheckoutDate' => $day5,
                'ActutalNumOfDays' => 0,
                'is_day_use' => 1,
                'rate' => 500000,
                'status' => 2,
            ]);

            // 4. Day Use room (05/05 - 05/05, is_day_use = 1, status = 2 checked out, WITH posted RM bill 650,000)
            $bk4 = $insertBooking('T516_DU_CO_BILLED', $day5, $day5, 0, 2, 1);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R4',
                'booking_id' => $bk4,
                'room_number' => $rooms[3],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day5,
                'departure_date' => $day5,
                'CheckoutDate' => $day5,
                'ActutalNumOfDays' => 0,
                'is_day_use' => 1,
                'rate' => 650000,
                'status' => 2,
            ]);
            $insertRmBill($bk4, 'T516_R4', $day5, $day5, 650000, 0);

            // 5. Day Use room (05/05 - 05/05, is_day_use = 1, status = 1 in-house, NO bill)
            $bk5 = $insertBooking('T516_DU_INHOUSE', $day5, $day5, 0, 1, 1);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R5',
                'booking_id' => $bk5,
                'room_number' => $rooms[4],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day5,
                'departure_date' => $day5,
                'CheckoutDate' => $day5,
                'ActutalNumOfDays' => 0,
                'is_day_use' => 1,
                'rate' => 550000,
                'status' => 1,
            ]);

            // 6. Checked-out room (status = 2) with rnb.rate = 0
            $bk6 = $insertBooking('T516_CO_ZERO_RATE', $day5, $day6, 1, 2);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R6',
                'booking_id' => $bk6,
                'room_number' => $rooms[5],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day5,
                'departure_date' => $day6,
                'CheckoutDate' => $day6,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 0,
                'status' => 2,
            ]);
            $insertRmBill($bk6, 'T516_R6', $day5, $day5, 0, 1);

            // 7. In-house FOC room (status = 1, rate = 0)
            $bk7 = $insertBooking('T516_INHOUSE_FOC', $day5, $day6, 1, 1);
            $db->table('booking_rooms')->insert([
                'id' => 'T516_R7',
                'booking_id' => $bk7,
                'room_number' => $rooms[6],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day5,
                'departure_date' => $day6,
                'CheckoutDate' => $day6,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 0,
                'status' => 1,
            ]);

            $rowsDay5 = array_map(static fn ($r): array => (array) $r, $db->select('CALL rpt_expected_room_revenue_night_audit(?)', [$day5]));
            $rowsDay4 = array_map(static fn ($r): array => (array) $r, $db->select('CALL rpt_expected_room_revenue_night_audit(?)', [$day4]));

            $forRoom = static function (array $rows, int $bookingId, string $roomNo) use ($prefix): array {
                $expectedCode = $prefix.$bookingId;

                return array_values(array_filter(
                    $rows,
                    static fn (array $r): bool => (string) ($r['Room'] ?? '') === $roomNo
                        && (string) ($r['BookingCode'] ?? '') === $expectedCode
                ));
            };

            // Assert Scenario 1: lateCheckIn 04/05-05/05 room -> 0 rows on 05/05.
            $this->assertSame([], $forRoom($rowsDay5, $bk1, $rooms[0]), 'Scenario 1: lateCheckIn room must not generate ghost revenue on 05/05.');

            // Assert Scenario 2: surcharge RM with sb.Date=05/05 & rnb.date=04/05 -> 0 rows on 05/05, 350,000 on 04/05.
            $this->assertSame([], $forRoom($rowsDay5, $bk2, $rooms[1]), 'Scenario 2: surcharge RM bill with rnb.date=04/05 must not appear on 05/05.');
            $s2Day4 = $forRoom($rowsDay4, $bk2, $rooms[1]);
            $this->assertCount(1, $s2Day4, 'Scenario 2: surcharge RM bill must belong strictly to rnb.date=04/05.');
            $this->assertEquals(350000.0, (float) ($s2Day4[0]['RateTotal'] ?? -1));

            // Assert Scenario 3: Day Use checked out with NO RM bill -> 0 rows.
            $this->assertSame([], $forRoom($rowsDay5, $bk3, $rooms[2]), 'Scenario 3: checked-out Day Use without bill must not project room rate.');

            // Assert Scenario 4: Day Use checked out WITH posted RM bill 650,000 -> 650,000.
            $s4 = $forRoom($rowsDay5, $bk4, $rooms[3]);
            $this->assertCount(1, $s4, 'Scenario 4: checked-out Day Use with posted RM bill must appear.');
            $this->assertSame('RM', $s4[0]['ServiceId'] ?? null);
            $this->assertEquals(650000.0, (float) ($s4[0]['RateTotal'] ?? -1));

            // Assert Scenario 5: Day Use in-house without bill -> projects RoomRate 550,000.
            $s5 = $forRoom($rowsDay5, $bk5, $rooms[4]);
            $this->assertCount(1, $s5, 'Scenario 5: in-house Day Use without bill must project RoomRate.');
            $this->assertSame('RM', $s5[0]['ServiceId'] ?? null);
            $this->assertEquals(550000.0, (float) ($s5[0]['RateTotal'] ?? -1));

            // Assert Scenario 6: Checked-out room with rnb.rate = 0 -> 0 rows.
            $this->assertSame([], $forRoom($rowsDay5, $bk6, $rooms[5]), 'Scenario 6: checked-out room with 0 rate must be excluded.');

            // Assert Scenario 7: In-house FOC room (status=1, rate=0) -> appears with 0.
            $s7 = $forRoom($rowsDay5, $bk7, $rooms[6]);
            $this->assertCount(1, $s7, 'Scenario 7: in-house FOC room must still appear.');
            $this->assertSame('RM', $s7[0]['ServiceId'] ?? null);
            $this->assertEquals(0.0, (float) ($s7[0]['RateTotal'] ?? -1));
        } finally {
            $db->rollBack();
        }
    }

    /**
     * Test 3B — Live MySQL Stored Procedure Execution Tests for Task 588 (rpt_revenue_army).
     */
    public function test_task_588_revenue_army_stored_procedure_scenarios(): void
    {
        $db = $this->hktMysqlConnection('rpt_revenue_army');
        [$roomClassId, $rooms] = $this->pickValidRoomFixtures($db, 4);

        $day = '2032-06-10';
        $nextDay = '2032-06-11';

        $db->beginTransaction();
        try {
            if ($db->getSchemaBuilder()->hasTable('hotel_configs')) {
                $existingCfg = $db->table('hotel_configs')->where('name', 'Booking_BFChildSetServiceId')->first();
                if ($existingCfg) {
                    $db->table('hotel_configs')->where('name', 'Booking_BFChildSetServiceId')->update(['value' => 'BD']);
                } else {
                    $db->table('hotel_configs')->insert(['name' => 'Booking_BFChildSetServiceId', 'value' => 'BD']);
                }
            }

            // Scenario 1: Pre-checkin booking (status=0, assigned room) with EB (is_posted=0),
            // LO (is_posted=1, service_bill_id=NULL legacy SP2102 flag), BC (is_posted=0), and child breakfast BD (90,000).
            $bk1 = (int) $db->table('bookings')->insertGetId([
                'booking_name' => 'T588_PRECHECKIN_FULL',
                'booking_date' => $day,
                'created_by' => 'QA588',
                'arrival_date' => $day,
                'departure_date' => $nextDay,
                'num_of_days' => 1,
                'status' => 0,
            ]);
            $db->table('booking_rooms')->insert([
                'id' => 'T588_R1',
                'booking_id' => $bk1,
                'room_number' => $rooms[0],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day,
                'departure_date' => $nextDay,
                'CheckoutDate' => $nextDay,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 1200000,
                'status' => 0,
            ]);
            $db->table('booking_room_services')->insert([
                [
                    'booking_room_id' => 'T588_R1',
                    'service_code' => 'EB',
                    'service_name' => 'Thêm giường',
                    'service_date' => $day,
                    'quantity' => 1,
                    'rate' => 150000,
                    'total_amount' => 150000,
                    'is_posted' => 0,
                    'service_bill_id' => null,
                ],
                [
                    'booking_room_id' => 'T588_R1',
                    'service_code' => 'LO',
                    'service_name' => 'Late checkout',
                    'service_date' => $day,
                    'quantity' => 1,
                    'rate' => 350000,
                    'total_amount' => 350000,
                    'is_posted' => 1,
                    'service_bill_id' => null,
                ],
                [
                    'booking_room_id' => 'T588_R1',
                    'service_code' => 'BC',
                    'service_name' => 'Ăn sáng buffet trẻ em',
                    'service_date' => $day,
                    'quantity' => 1,
                    'rate' => 200000,
                    'total_amount' => 200000,
                    'is_posted' => 0,
                    'service_bill_id' => null,
                ],
            ]);
            $db->table('booking_children')->insert([
                'id' => 'T588_CH1',
                'booking_id' => $bk1,
                'booking_room_id' => 'T588_R1',
                'full_name' => 'Child QA588',
                'age_group' => 'child',
                'child_status' => 0,
            ]);
            $db->table('booking_child_breakfast_details')->insert([
                'booking_child_id' => 'T588_CH1',
                'service_date' => $day,
                'breakfast' => 1,
                'is_free' => 0,
                'is_extra_charge' => 1,
                'is_room' => 1,
                'amount' => 90000,
            ]);

            $res1 = array_map(static fn ($r): array => (array) $r, $db->select('CALL rpt_revenue_army(?, ?, ?)', [$day, '', (string) $bk1]));
            $this->assertCount(1, $res1, 'Scenario 1 must return 1 booking row.');
            $this->assertEquals(1200000.0, (float) ($res1[0]['RoomToday'] ?? -1));
            $this->assertEquals(500000.0, (float) ($res1[0]['ExtraRoomToday'] ?? -1), 'EB (150k) + legacy SP2102 LO (350k) must sum to 500,000.');
            $this->assertEquals(290000.0, (float) ($res1[0]['BreakfastSurchargeToday'] ?? -1), 'BC (200k) + child breakfast BD (90k) must sum to 290,000.');
            $this->assertEquals(1990000.0, (float) ($res1[0]['TotalToday'] ?? -1), 'TotalToday must equal RoomToday + 790,000.');

            // Scenario 2: Pre-checkin room with extra_bed_qty=1, extra_bed_rate=250,000 and NO EB in booking_room_services.
            $bk2 = (int) $db->table('bookings')->insertGetId([
                'booking_name' => 'T588_EB_FALLBACK',
                'booking_date' => $day,
                'created_by' => 'QA588',
                'arrival_date' => $day,
                'departure_date' => $nextDay,
                'num_of_days' => 1,
                'status' => 0,
            ]);
            $db->table('booking_rooms')->insert([
                'id' => 'T588_R2',
                'booking_id' => $bk2,
                'room_number' => $rooms[1],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day,
                'departure_date' => $nextDay,
                'CheckoutDate' => $nextDay,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 1000000,
                'extra_bed_qty' => 1,
                'extra_bed_rate' => 250000,
                'status' => 0,
            ]);

            $res2 = array_map(static fn ($r): array => (array) $r, $db->select('CALL rpt_revenue_army(?, ?, ?)', [$day, '', (string) $bk2]));
            $this->assertCount(1, $res2, 'Scenario 2 must return 1 booking row.');
            $this->assertEquals(1000000.0, (float) ($res2[0]['RoomToday'] ?? -1));
            $this->assertEquals(250000.0, (float) ($res2[0]['ExtraRoomToday'] ?? -1), 'Fallback extra_bed_qty * extra_bed_rate must populate ExtraRoomToday.');
            $this->assertEquals(1250000.0, (float) ($res2[0]['TotalToday'] ?? -1));

            // Scenario 3: Checked-out room (status=2) with unposted booking_room_services -> must NOT project unposted service.
            $bk3 = (int) $db->table('bookings')->insertGetId([
                'booking_name' => 'T588_CO_UNPOSTED',
                'booking_date' => $day,
                'created_by' => 'QA588',
                'arrival_date' => $day,
                'departure_date' => $nextDay,
                'num_of_days' => 1,
                'status' => 2,
            ]);
            $db->table('booking_rooms')->insert([
                'id' => 'T588_R3',
                'booking_id' => $bk3,
                'room_number' => $rooms[2],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day,
                'departure_date' => $nextDay,
                'CheckoutDate' => $nextDay,
                'ActutalNumOfDays' => 1,
                'is_day_use' => 0,
                'rate' => 900000,
                'status' => 2,
            ]);
            $db->table('booking_room_services')->insert([
                'booking_room_id' => 'T588_R3',
                'service_code' => 'EB',
                'service_name' => 'Thêm giường',
                'service_date' => $day,
                'quantity' => 1,
                'rate' => 180000,
                'total_amount' => 180000,
                'is_posted' => 0,
                'service_bill_id' => null,
            ]);

            $res3 = array_map(static fn ($r): array => (array) $r, $db->select('CALL rpt_revenue_army(?, ?, ?)', [$day, '', (string) $bk3]));
            if ($res3 !== []) {
                $this->assertEquals(0.0, (float) ($res3[0]['ExtraRoomToday'] ?? -1), 'Checked-out room must not project unposted services.');
                $this->assertEquals(0.0, (float) ($res3[0]['TotalToday'] ?? -1));
            } else {
                $this->assertSame([], $res3);
            }

            // Scenario 4: Active Day Use (status=0, is_day_use=1, arr=dep=2032-06-10) -> RoomToday = rate.
            $bk4 = (int) $db->table('bookings')->insertGetId([
                'booking_name' => 'T588_DAYUSE_ACTIVE',
                'booking_date' => $day,
                'created_by' => 'QA588',
                'arrival_date' => $day,
                'departure_date' => $day,
                'num_of_days' => 0,
                'is_day_use' => 1,
                'status' => 0,
            ]);
            $db->table('booking_rooms')->insert([
                'id' => 'T588_R4',
                'booking_id' => $bk4,
                'room_number' => $rooms[3],
                'room_class_id' => $roomClassId,
                'arrival_date' => $day,
                'departure_date' => $day,
                'CheckoutDate' => $day,
                'ActutalNumOfDays' => 0,
                'is_day_use' => 1,
                'rate' => 650000,
                'status' => 0,
            ]);

            $res4 = array_map(static fn ($r): array => (array) $r, $db->select('CALL rpt_revenue_army(?, ?, ?)', [$day, '', (string) $bk4]));
            $this->assertCount(1, $res4, 'Scenario 4 must return 1 active Day Use row.');
            $this->assertEquals(650000.0, (float) ($res4[0]['RoomToday'] ?? -1));
            $this->assertEquals(650000.0, (float) ($res4[0]['TotalToday'] ?? -1));
        } finally {
            $db->rollBack();
        }
    }

    /**
     * Test 4 — Task 595 Export Verification (HTML + PDF + DOCX + XLSX) with realistic 12-day dataset.
     */
    public function test_task_595_total_revenue_exports_html_pdf_docx_and_xlsx(): void
    {
        $definition = (require database_path('report_templates/total_revenue_reference.php'))->definition();

        $rows = [];
        for ($d = 1; $d <= 12; $d++) {
            $date = sprintf('2026-08-%02d', $d);
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'RM', 'department_id' => 'FO', 'is_room_bill' => 1, 'amount' => 8000000 + ($d * 150000), 'original_rate' => 7000000, 'service_charge_amount' => 400000, 'tax_amount' => 640000];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'EB', 'department_id' => 'FO', 'is_room_bill' => 0, 'amount' => 250000, 'original_rate' => 210000, 'service_charge_amount' => 12500, 'tax_amount' => 20000];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'LA', 'department_id' => 'HK', 'is_room_bill' => 0, 'amount' => 120000, 'original_rate' => 100000, 'service_charge_amount' => 6000, 'tax_amount' => 9600];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'MB', 'department_id' => 'HK', 'is_room_bill' => 0, 'amount' => 95000, 'original_rate' => 80000, 'service_charge_amount' => 4750, 'tax_amount' => 7600];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'BF', 'department_id' => 'FO', 'is_room_bill' => 1, 'amount' => 1200000, 'original_rate' => 1000000, 'service_charge_amount' => 60000, 'tax_amount' => 96000];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'RF', 'department_id' => 'FB', 'is_room_bill' => 0, 'amount' => 450000, 'original_rate' => 380000, 'service_charge_amount' => 22500, 'tax_amount' => 36000];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'SP', 'department_id' => 'FO', 'is_room_bill' => 0, 'amount' => 300000, 'original_rate' => 250000, 'service_charge_amount' => 15000, 'tax_amount' => 24000];
            $rows[] = ['period_code' => 'DAY', 'business_date' => $date, 'service_id' => 'SR', 'department_id' => 'FO', 'is_room_bill' => 0, 'amount' => 180000, 'original_rate' => 150000, 'service_charge_amount' => 9000, 'tax_amount' => 14400];
        }
        $rows[] = ['period_code' => 'MTD', 'business_date' => '', 'service_id' => 'RM', 'department_id' => 'FO', 'is_room_bill' => 1, 'amount' => 150000000, 'original_rate' => 130000000, 'service_charge_amount' => 7500000, 'tax_amount' => 12000000];
        $rows[] = ['period_code' => 'YTD', 'business_date' => '', 'service_id' => 'RM', 'department_id' => 'FO', 'is_room_bill' => 1, 'amount' => 980000000, 'original_rate' => 850000000, 'service_charge_amount' => 49000000, 'tax_amount' => 78400000];
        $rows[] = ['period_code' => 'CTM', 'business_date' => '', 'service_id' => 'RM', 'department_id' => 'FO', 'is_room_bill' => 1, 'amount' => 12500000, 'original_rate' => 10500000, 'service_charge_amount' => 625000, 'tax_amount' => 1000000];

        $data = (new TotalRevenueDataAdapter())->adapt([
            'hotel' => ['name' => 'Khách sạn Kiểm Thử', 'address' => '01 Trần Phú', 'logo' => ''],
            'report' => ['name' => $definition['name'], 'generated_by' => 'admin', 'generated_at' => '22/12/2026 09:00'],
            'parameters' => [
                'p_from_date' => '2026-08-01',
                'p_to_date' => '2026-08-12',
                'p_view_by_time' => false,
                'p_from_time' => '00:00',
                'p_to_time' => '23:59',
                'p_department' => '',
                'p_outlet' => '',
                'p_user' => '',
                'p_view_free' => false,
                'p_amount_type' => 'TOTAL',
            ],
            'rows' => $rows,
        ]);

        $html = app(TemplateRendererService::class)->render($definition['content_html'], $definition['css'], $data);

        // 1. HTML assertions
        $this->assertMatchesRegularExpression(
            '/<div[^>]*class="[^"]*\btr-chart\b[^"]*"[^>]*data-pms-keep-together="1"|<div[^>]*data-pms-keep-together="1"[^>]*class="[^"]*\btr-chart\b[^"]*"/',
            $html,
            'Rendered TOTAL_REVENUE HTML must mark .tr-chart with data-pms-keep-together="1".'
        );
        $this->assertStringContainsString('Tổng doanh thu', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $html);

        $template = new Template([
            'name' => $definition['name'],
            'page_size' => $definition['page_size'],
            'page_orientation' => $definition['page_orientation'],
            'margin_top' => $definition['margin_top'],
            'margin_right' => $definition['margin_right'],
            'margin_bottom' => $definition['margin_bottom'],
            'margin_left' => $definition['margin_left'],
            'css' => $definition['css'],
        ]);

        $exportService = app(ReportExportService::class);

        // 2. PDF export
        $pdfBytes = (string) $exportService->download('pdf', $template, $data, $html, 'TOTAL_REVENUE')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertStringContainsString('DejaVuSans', $pdfBytes);

        $tmpDir = storage_path('framework/testing');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0777, true);
        }

        // 3. DOCX export
        $docxResp = $exportService->download('docx', $template, $data, $html, 'TOTAL_REVENUE');
        $docxPath = $tmpDir.DIRECTORY_SEPARATOR.'pms-t595-'.uniqid('', true).'.docx';
        $zip = new \ZipArchive();
        try {
            ob_start();
            try {
                $docxResp->sendContent();
                $docxBytes = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $this->assertStringStartsWith('PK', $docxBytes);
            file_put_contents($docxPath, $docxBytes);
            $this->assertTrue($zip->open($docxPath) === true);
            $this->assertNotFalse($zip->getFromName('word/media/section_image1.png'), 'DOCX must embed the rasterized pie chart PNG.');
        } finally {
            @$zip->close();
            @unlink($docxPath);
        }

        // 4. XLSX export (streamed download ZIP audit + PhpSpreadsheet cell/drawing audit)
        $xlsxResp = $exportService->download('xlsx', $template, $data, $html, 'TOTAL_REVENUE');
        $xlsxPath = $tmpDir.DIRECTORY_SEPARATOR.'pms-t595-'.uniqid('', true).'.xlsx';
        $xlsxZip = new \ZipArchive();
        try {
            ob_start();
            try {
                $xlsxResp->sendContent();
                $xlsxBytes = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $this->assertStringStartsWith('PK', $xlsxBytes);
            file_put_contents($xlsxPath, $xlsxBytes);
            $this->assertTrue($xlsxZip->open($xlsxPath) === true, 'Streamed XLSX must be a valid ZIP package.');
            $this->assertNotFalse($xlsxZip->getFromName('xl/workbook.xml'));
            $this->assertNotFalse($xlsxZip->getFromName('xl/worksheets/sheet1.xml'));

            $hasPngMedia = false;
            for ($i = 0; $i < $xlsxZip->numFiles; $i++) {
                $entryName = (string) $xlsxZip->getNameIndex($i);
                if (str_starts_with($entryName, 'xl/media/') && str_ends_with(strtolower($entryName), '.png')) {
                    $hasPngMedia = true;
                    break;
                }
            }
            $this->assertTrue($hasPngMedia, 'Streamed XLSX archive must embed at least 1 rasterized chart PNG in xl/media/.');
        } finally {
            @$xlsxZip->close();
            @unlink($xlsxPath);
        }

        // Inspect exact cell types and drawings on the built workbook (avoids Windows sandbox is_readable() quirk in IOFactory::load).
        $spreadsheet = app(ReportSpreadsheetExportService::class)->build($template, $html);
        $sheet = $spreadsheet->getActiveSheet();

        $numericCells = 0;
        $stringNumberCells = 0;
        foreach ($sheet->getCellCollection()->getCoordinates() as $coord) {
            $cell = $sheet->getCell($coord);
            $type = $cell->getDataType();
            if ($type === DataType::TYPE_NUMERIC) {
                $numericCells++;
            } elseif ($type === DataType::TYPE_STRING) {
                $text = trim((string) $cell->getValue());
                if ($text !== '' && preg_match('/^-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?$/', $text) === 1) {
                    $stringNumberCells++;
                }
            }
        }

        $this->assertGreaterThan(0, $numericCells, 'XLSX must store revenue amounts as native numeric cells.');
        $this->assertSame(0, $stringNumberCells, 'XLSX must contain zero numeric amounts stored as strings.');
        $this->assertGreaterThanOrEqual(
            1,
            count($sheet->getDrawingCollection()),
            'XLSX must embed at least 1 drawing (rasterized pie chart PNG).'
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function extractUpProcedureSql(string $migrationSource, string $procedureName): string
    {
        preg_match_all(
            "/<<<(['\"]?)([A-Z_][A-Z0-9_]*)\\1[ \t]*\r?\n(.*?)\r?\n[ \t]*\\2(?=[;),\r\n])/s",
            $migrationSource,
            $matches,
            PREG_OFFSET_CAPTURE
        );

        $candidates = [];
        foreach ($matches[3] ?? [] as $match) {
            [$body, $offset] = $match;
            if (preg_match('/^\s*CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?PROCEDURE\s+`?'.preg_quote($procedureName, '/').'`?\s*\(/im', $body) === 1) {
                $before = substr($migrationSource, 0, $offset);
                $methodName = '';
                if (preg_match_all('/function\s+([a-zA-Z0-9_]+)\s*\(/', $before, $fnMatches) && ! empty($fnMatches[1])) {
                    $methodName = (string) end($fnMatches[1]);
                }
                $candidates[] = ['method' => $methodName, 'sql' => $body];
            }
        }

        foreach ($candidates as $candidate) {
            if (preg_match('/(?:^down$|down$|previous|legacy|old|rollback|revert)/i', $candidate['method']) === 0) {
                return $candidate['sql'];
            }
        }

        if ($candidates !== []) {
            return $candidates[0]['sql'];
        }

        $this->fail("Could not find CREATE PROCEDURE {$procedureName} SQL block in ".self::MIGRATION);
    }

    private function stripSqlComments(string $sql): string
    {
        return preg_replace_callback(
            "/'(?:''|[^'])*'|\/\*.*?\*\/|--[^\r\n]*/s",
            static fn (array $m): string => str_starts_with($m[0], "'") ? $m[0] : ' ',
            $sql
        ) ?? $sql;
    }

    /** @return array{err_id: int, ra_id: int, tr_id: int} */
    private function seedPreMigrationTemplates(): array
    {
        $reports = ['EXPECTED_ROOM_REVENUE_REFERENCE', 'REVENUE_ARMY_REFERENCE', 'TOTAL_REVENUE_REFERENCE'];
        $codes = ['EXPECTED_ROOM_REVENUE_NIGHT_AUDIT', 'REVENUE_ARMY', 'TOTAL_REVENUE'];

        $existingTplIds = DB::table('templates')->whereIn('report', $reports)->pluck('id')->all();
        if ($existingTplIds !== []) {
            DB::table('template_versions')->whereIn('template_id', $existingTplIds)->delete();
            DB::table('report_definition_template')->whereIn('template_id', $existingTplIds)->delete();
            DB::table('templates')->whereIn('id', $existingTplIds)->delete();
        }
        $existingDefIds = DB::table('report_definitions')->whereIn('code', $codes)->pluck('id')->all();
        if ($existingDefIds !== []) {
            DB::table('report_definition_template')->whereIn('report_definition_id', $existingDefIds)->delete();
            DB::table('report_definitions')->whereIn('id', $existingDefIds)->delete();
        }
        DB::table('report_data_sources')->whereIn('code', ['SRC_T516', 'SRC_T588', 'SRC_T595'])->delete();

        $now = now();

        $errCols = [
            ['STT', 'STT', '4%', 'center', 'text'],
            ['BookingCode', 'Mã BK', '8%', 'center', 'text'],
            ['Guest', 'Khách', '16%', 'left', 'text'],
            ['Room', 'Phòng', '6%', 'center', 'text'],
            ['ArrivalDate', 'Ngày Đến', '8%', 'center', 'text'],
            ['DepartureDate', 'Ngày Đi', '8%', 'center', 'text'],
            ['ServiceId', 'Dịch Vụ', '6%', 'center', 'text'],
            ['ServiceName', 'Mô Tả Dịch Vụ', '16%', 'left', 'text'],
            ['RateTotal', 'Tổng', '9%', 'right', 'number'],
            ['Company', 'Công Ty', '10%', 'left', 'text'],
            ['NoteBooking', 'Ghi Chú', '9%', 'left', 'text'],
        ];
        $errHtml = '<div class="report-header-band"><h1 class="report-title">BÁO CÁO DOANH THU DỰ KIẾN</h1></div><table class="expected-room-revenue-table"><colgroup>';
        foreach ($errCols as $c) {
            $errHtml .= '<col style="width:'.$c[2].'">';
        }
        $errHtml .= '</colgroup><thead><tr>';
        foreach ($errCols as $c) {
            $errHtml .= '<th>'.$c[1].'</th>';
        }
        $errHtml .= '</tr></thead><tbody><tr class="pms-detail-row" data-source="rows">';
        foreach ($errCols as $c) {
            $errHtml .= '<td>{{row.'.$c[0].($c[4] === 'number' ? '|number' : '').'}}</td>';
        }
        $errHtml .= '</tr></tbody><tfoot><tr class="pms-custom-row expected-room-revenue-grand-total"><td colspan="8">Tổng Cộng:</td><td>{{aggregate.rows.sum.RateTotal|number}}</td><td colspan="2"></td></tr></tfoot></table>';

        $errJson = [
            'header' => [],
            'detail' => [[
                'id' => 'expected_room_revenue_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'expected-room-revenue-table',
                'columns' => array_map(static fn (array $c, int $i): array => [
                    'id' => 'expected_room_revenue_column_'.$i,
                    'field' => $c[0],
                    'header' => $c[1],
                    'value' => 'row.'.$c[0],
                    'width' => $c[2],
                    'align' => $c[3],
                    'format' => $c[4],
                ], $errCols, array_keys($errCols)),
            ]],
            'footer' => [],
        ];
        $errCss = <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Roboto, "DejaVu Sans", sans-serif; color: #111; font-size: 12px; }
.expected-room-revenue-table { width: 100%; table-layout: fixed; border-collapse: collapse; border: 1px solid #aeb5c0; font-size: 12px; }
.expected-room-revenue-table th, .expected-room-revenue-table td { border: 1px solid #aeb5c0; padding: 3px 4px; vertical-align: middle; overflow-wrap: anywhere; }
.expected-room-revenue-table tbody td:nth-child(5),
.expected-room-revenue-table tbody td:nth-child(6) { text-align: center; }
CSS;

        $raHtml = '<div class="report-header-band"><h1 class="report-title">BÁO CÁO DOANH THU</h1></div><table class="revenue-army-table"><thead><tr><th>STT</th></tr></thead><tbody><tr class="pms-detail-row"><td>{{row.Index}}</td></tr></tbody></table>';
        $raJson = ['header' => [], 'detail' => [], 'footer' => []];
        $raCss = <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Arial, Helvetica, sans-serif; color: #111111; font-size: 9px; }
.revenue-army-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 8.5px; }
CSS;

        $trChartHtml = '<div class="tr-chart"><div class="tr-chart-image">{{revenue.chart_image}}</div><table class="tr-legend"><tbody><tr class="pms-detail-row" data-source="revenue.chart_legend"><td><span class="tr-swatch" style="background:{{item.Color}}"></span>{{item.Label}}: {{item.Percent}}</td></tr></tbody></table></div>';
        $trSummaryHtml = '<div class="tr-summary"><table class="tr-fees"><tr><td class="tr-fee-label">Tổng doanh thu</td><td class="num">{{revenue.sum.Total|number}}</td></tr></table></div>';
        $trHtml = '<h1 class="tr-title">BÁO CÁO TỔNG DOANH THU</h1>'.$trSummaryHtml.$trChartHtml;
        $trJson = [
            'header' => [],
            'detail' => [
                ['id' => 'total_revenue_summary', 'type' => 'text', 'content' => $trSummaryHtml],
                ['id' => 'total_revenue_chart', 'type' => 'text', 'content' => $trChartHtml],
            ],
            'footer' => [],
        ];
        // Pre-migration live DB CSS for tpl #65 including the broken 2026_12_15_112000 appendix.
        $trCss = <<<'CSS'
body { font-family: Roboto, Arial, sans-serif; color: #111827; font-size: 12px; }
.tr-chart { display: flex; justify-content: center; align-items: center; gap: 28px; margin-top: 14px; break-inside: avoid; }
.tr-legend { width: auto !important; border: 1px solid #d1d5db; border-collapse: collapse; font-size: 12px; }
.tr-legend tbody { display: grid; grid-template-columns: repeat(2, auto); column-gap: 18px; padding: 6px 8px; }

/* TC_BC_LT_11 TOTAL_REVENUE */
body, body [style*="font-family"] { font-family: Roboto, "DejaVu Sans", sans-serif !important; }
/* pms-number-format:en-us-decimal */
.tr-chart { display: table; margin: 14px auto 0; page-break-inside: avoid; } .tr-chart-image, .tr-legend { display: table-cell; vertical-align: middle; } .tr-legend tbody { display: table-row-group; }
CSS;

        $insertSet = static function (string $srcCode, string $proc, string $reportCode, string $name, string $tplReport, string $html, array $json, string $css) use ($now): int {
            $srcId = (int) DB::table('report_data_sources')->insertGetId([
                'code' => $srcCode,
                'name' => $name,
                'source_type' => 'procedure',
                'schema_name' => 'pms_test',
                'object_name' => $proc,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $defId = (int) DB::table('report_definitions')->insertGetId([
                'code' => $reportCode,
                'name' => $name,
                'report_data_source_id' => $srcId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $tplId = (int) DB::table('templates')->insertGetId([
                'group' => 'Báo cáo thống kê lễ tân',
                'name' => $name,
                'report' => $tplReport,
                'report_data_source_id' => $srcId,
                'content_html' => $html,
                'content_json' => json_encode($json, JSON_UNESCAPED_UNICODE),
                'css' => $css,
                'version' => '1.0',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('report_definition_template')->insert([
                'report_definition_id' => $defId,
                'template_id' => $tplId,
                'is_default' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $tplId;
        };

        return [
            'err_id' => $insertSet('SRC_T516', 'rpt_expected_room_revenue_night_audit', 'EXPECTED_ROOM_REVENUE_NIGHT_AUDIT', 'Báo cáo dự kiến doanh thu tiền phòng', 'EXPECTED_ROOM_REVENUE_REFERENCE', $errHtml, $errJson, $errCss),
            'ra_id' => $insertSet('SRC_T588', 'rpt_revenue_army', 'REVENUE_ARMY', 'Báo cáo doanh thu', 'REVENUE_ARMY_REFERENCE', $raHtml, $raJson, $raCss),
            'tr_id' => $insertSet('SRC_T595', 'rpt_total_revenue', 'TOTAL_REVENUE', 'Báo cáo tổng doanh thu', 'TOTAL_REVENUE_REFERENCE', $trHtml, $trJson, $trCss),
        ];
    }

    private function assertPostMigrationTemplates(object $err, object $ra, object $tr): void
    {
        // Task 516 template assertions
        $htmlWidths = $this->extractColgroupWidths((string) $err->content_html);
        $this->assertCount(11, $htmlWidths);
        $this->assertEquals(10.0, $htmlWidths[4], 'ArrivalDate col in HTML must be 10%.');
        $this->assertEquals(10.0, $htmlWidths[5], 'DepartureDate col in HTML must be 10%.');
        $this->assertEqualsWithDelta(100.0, array_sum($htmlWidths), 0.01, 'HTML colgroup widths must sum to 100%.');

        $errJson = json_decode((string) $err->content_json, true);
        $errCols = $errJson['detail'][0]['columns'] ?? [];
        $errByField = collect($errCols)->keyBy('field');
        $this->assertSame('10%', $errByField['ArrivalDate']['width'] ?? null);
        $this->assertSame('10%', $errByField['DepartureDate']['width'] ?? null);
        $jsonWidthSum = array_sum(array_map(
            static fn (array $c): float => (float) rtrim((string) ($c['width'] ?? '0'), '%'),
            $errCols
        ));
        $this->assertEqualsWithDelta(100.0, $jsonWidthSum, 0.01, 'content_json column widths must sum to 100%.');
        $this->assertMatchesRegularExpression('/white-space\s*:\s*nowrap/i', (string) $err->css);

        // Task 588 template assertions
        $this->assertStringContainsString('Roboto', (string) $ra->css);

        // Task 595 template assertions
        $keepTogetherPattern = '/<div[^>]*class="[^"]*\btr-chart\b[^"]*"[^>]*data-pms-keep-together="1"|<div[^>]*data-pms-keep-together="1"[^>]*class="[^"]*\btr-chart\b[^"]*"/';
        $this->assertMatchesRegularExpression($keepTogetherPattern, (string) $tr->content_html);

        $trJson = json_decode((string) $tr->content_json, true);
        $chartBlock = collect($trJson['detail'] ?? [])->firstWhere('id', 'total_revenue_chart');
        $this->assertNotNull($chartBlock, 'total_revenue_chart block must exist in content_json.');
        $this->assertMatchesRegularExpression($keepTogetherPattern, (string) ($chartBlock['content'] ?? ''));

        $trCss = (string) $tr->css;
        $this->assertStringContainsString('pms-number-format:en-us-decimal', $trCss);
        $this->assertMatchesRegularExpression('/\.tr-chart\s*\{[^}]*display\s*:\s*flex/is', $trCss);
        $this->assertMatchesRegularExpression('/grid-template-columns\s*:\s*repeat\(\s*2\s*,\s*auto\s*\)/i', $trCss);

        // Ensure .tr-chart display:flex takes effect (no trailing display:table override wins).
        preg_match_all('/\.tr-chart\s*\{[^}]*display\s*:\s*(table|flex)\b/is', $trCss, $displayMatches);
        $lastDisplay = strtolower((string) end($displayMatches[1]));
        $this->assertSame('flex', $lastDisplay, 'Effective .tr-chart display in Viewer/Print CSS must be flex, not table.');
    }

    /** @return list<float> */
    private function extractColgroupWidths(string $html): array
    {
        if (! preg_match('/<colgroup>(.*?)<\/colgroup>/is', $html, $cg)) {
            return [];
        }
        preg_match_all('/width\s*:\s*([0-9.]+)%/i', $cg[1], $m);

        return array_map('floatval', $m[1] ?? []);
    }

    private function hktMysqlConnection(string $requiredProcedure): ConnectionInterface
    {
        $db = DB::connection('mysql_hkt1');
        try {
            $db->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL mysql_hkt1 is not reachable: '.$e->getMessage());
        }

        $exists = $db->selectOne(
            'SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = ? AND routine_name = ?',
            ['PROCEDURE', $requiredProcedure]
        );
        if (! $exists) {
            $this->markTestSkipped("Stored procedure {$requiredProcedure} does not exist on mysql_hkt1.");
        }

        return $db;
    }

    /** @return array{0: int, 1: list<string>} */
    private function pickValidRoomFixtures(ConnectionInterface $db, int $needed): array
    {
        $roomClassId = (int) ($db->table('room_classes')->orderBy('id')->value('id') ?? 0);
        if ($roomClassId <= 0) {
            $this->markTestSkipped('No room_classes found on mysql_hkt1.');
        }

        $query = $db->table('rooms')->whereRaw("room_number NOT LIKE '0%'");
        if ($db->getSchemaBuilder()->hasColumn('rooms', 'is_internal')) {
            $query->where('is_internal', 0);
        }
        $rooms = $query->orderBy('room_number')->limit($needed)->pluck('room_number')->map(static fn ($r): string => (string) $r)->all();

        if (count($rooms) < $needed) {
            $this->markTestSkipped("Need at least {$needed} non-internal rooms on mysql_hkt1.");
        }

        return [$roomClassId, $rooms];
    }
}
