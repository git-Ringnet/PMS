<?php

namespace Tests\Unit\Reports;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReturningGuestsRevenueIsolationTest extends TestCase
{
    private function migration(): object
    {
        return require database_path('migrations/2026_11_30_161000_restore_returning_guests_revenue.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Evaluate the real SELECT with SQLite equivalents of two MySQL scalar functions.
        // MySQL procedure creation and tenant deployment remain separate integration checks.
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('CONCAT', fn (...$parts) => in_array(null, $parts, true) ? null : implode('', $parts));
        $pdo->sqliteCreateFunction('DATE_FORMAT', fn ($date, $format) => $date === null ? null : date('d-m-Y', strtotime($date)));

        foreach ([
            'CREATE TABLE guests (id INTEGER, passport_number TEXT, full_name TEXT)',
            'CREATE TABLE bookings (id INTEGER, company_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE booking_rooms (id INTEGER, booking_id INTEGER, room_number TEXT, room_class_id INTEGER, rate NUMERIC, arrival_date TEXT, departure_date TEXT, status INTEGER, deleted_at TEXT)',
            'CREATE TABLE booking_room_guests (guest_id INTEGER, booking_room_id INTEGER, actual_arrival_date TEXT, actual_checkout_date TEXT, status INTEGER)',
            'CREATE TABLE rooms (room_number TEXT, is_internal INTEGER)',
            'CREATE TABLE room_classes (id INTEGER, code TEXT)',
            'CREATE TABLE companies (id INTEGER, name TEXT)',
            'CREATE TABLE hotel_settings (id INTEGER, prefix_booking_id TEXT)',
            'CREATE TABLE service_bills (Ma INTEGER, ServiceId TEXT, RentalRoomId1 INTEGER, RentalRoomId2 INTEGER, Amount NUMERIC, Edit INTEGER)',
            'CREATE TABLE report_data_sources (id INTEGER, object_name TEXT, field_schema TEXT, updated_at TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }
        DB::table('guests')->insert(['id' => 1, 'passport_number' => 'TEST-PASSPORT', 'full_name' => 'Test guest']);
        DB::table('room_classes')->insert(['id' => 1, 'code' => 'TEST']);
        DB::table('hotel_settings')->insert(['id' => 1, 'prefix_booking_id' => 'TEST-']);
        foreach ([11 => 101, 12 => 102] as $room => $booking) {
            DB::table('bookings')->insert(['id' => $booking]);
            DB::table('booking_rooms')->insert(['id' => $room, 'booking_id' => $booking, 'room_number' => (string) $room, 'room_class_id' => 1, 'rate' => 100, 'arrival_date' => '2026-05-01', 'departure_date' => '2026-05-02', 'status' => 2]);
            DB::table('booking_room_guests')->insert(['guest_id' => 1, 'booking_room_id' => $room, 'status' => 2]);
        }
    }

    private function rows(int $stayMode = 0): array
    {
        $sql = $this->migration()->procedureSql();
        $sql = substr($sql, strpos($sql, '    WITH'));
        $sql = preg_replace('/;\s*END\s*$/', '', $sql);
        $sql = strtr($sql, ['p_from_date' => "'2026-05-01'", 'p_to_date' => "'2026-05-31'", 'p_filter_by_stay' => (string) $stayMode]);

        return DB::select($sql);
    }

    public function test_revenue_uses_original_room_for_rm_current_room_for_services_and_keeps_reversals(): void
    {
        DB::table('service_bills')->insert([
            ['Ma' => 1, 'ServiceId' => 'RM', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 100, 'Edit' => 0],
            ['Ma' => 2, 'ServiceId' => 'LA', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 30, 'Edit' => 0],
            ['Ma' => 3, 'ServiceId' => 'RM', 'RentalRoomId1' => 12, 'RentalRoomId2' => 11, 'Amount' => 50, 'Edit' => 0],
            ['Ma' => 4, 'ServiceId' => 'RM', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => -20, 'Edit' => 0],
            ['Ma' => 5, 'ServiceId' => 'LA', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 999, 'Edit' => 1],
            ['Ma' => 6, 'ServiceId' => 'LA', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 999, 'Edit' => null],
            ['Ma' => 7, 'ServiceId' => 'RM', 'RentalRoomId1' => 99, 'RentalRoomId2' => 12, 'Amount' => 999, 'Edit' => 0],
        ]);
        $billsBefore = DB::table('service_bills')->orderBy('Ma')->get();
        foreach ([0, 1] as $mode) {
            $rows = $this->rows($mode);
            $this->assertCount(2, $rows);
            $this->assertSame(['TEST-101', 'TEST-102'], array_column($rows, 'BookingId'));
            $this->assertEquals([80, 80], array_column($rows, 'Revenue'));
        }
        $this->assertEquals($billsBefore, DB::table('service_bills')->orderBy('Ma')->get());
    }

    public function test_guests_without_bills_remain_and_have_numeric_zero_revenue(): void
    {
        $rows = $this->rows();
        $this->assertCount(2, $rows);
        $this->assertSame([0, 0], array_column($rows, 'Revenue'));
        DB::table('guests')->update(['passport_number' => '']);
        $this->assertSame([], $this->rows());
    }

    public function test_metadata_patch_preserves_existing_fields_and_unrelated_sources(): void
    {
        DB::table('report_data_sources')->insert([
            ['id' => 1, 'object_name' => 'rpt_returning_guests', 'field_schema' => '[{"name":"Passport","type":"string","custom":true}]'],
            ['id' => 2, 'object_name' => 'rpt_unrelated_report', 'field_schema' => '[]'],
        ]);
        $this->migration()->syncFields();
        $fields = json_decode(DB::table('report_data_sources')->where('id', 1)->value('field_schema'), true);
        $this->assertSame(['name' => 'Passport', 'type' => 'string', 'custom' => true], $fields[0]);
        $this->assertSame(['name' => 'Revenue', 'type' => 'number', 'nullable' => false], $fields[1]);
        $this->assertSame('[]', DB::table('report_data_sources')->where('id', 2)->value('field_schema'));
        $this->migration()->syncFields();
        $this->assertCount(2, json_decode(DB::table('report_data_sources')->where('id', 1)->value('field_schema'), true));
    }
}
