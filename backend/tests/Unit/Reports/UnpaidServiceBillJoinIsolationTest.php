<?php

namespace Tests\Unit\Reports;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UnpaidServiceBillJoinIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('CONCAT', fn (...$values) => in_array(null, $values, true) ? null : implode('', $values));
        $pdo->sqliteCreateFunction('DATE_FORMAT', fn ($date, $format) => $date === null ? null : date('d-m-Y', strtotime($date)));
        $pdo->sqliteCreateFunction('FIND_IN_SET', fn ($value, $list) => in_array($value, explode(',', $list ?? ''), true) ? 1 : 0);
        foreach ([
            'CREATE TABLE service_bills (Ma INTEGER, Date TEXT, RefId TEXT, PaymentId INTEGER, RegisterID2 INTEGER, RentalRoomId1 INTEGER, RentalRoomId2 INTEGER, CustomerId2 INTEGER, DescriptionServive TEXT, Status INTEGER, Username TEXT, OpenTime TEXT, ServiceId TEXT, Amount NUMERIC, TotalAmount0 NUMERIC, Tax NUMERIC, SpecialTax NUMERIC, ServiceCharge NUMERIC, Edit INTEGER, DepartmentId TEXT, Outlet TEXT)',
            'CREATE TABLE service_bill_details (BillServiceId INTEGER, DescriptionServive TEXT, Amount NUMERIC)',
            'CREATE TABLE booking_rooms (id INTEGER, booking_id INTEGER, arrival_date TEXT, departure_date TEXT, room_number TEXT)',
            'CREATE TABLE bookings (id INTEGER, company_id INTEGER, booking_name TEXT, arrival_date TEXT, departure_date TEXT)',
            'CREATE TABLE guests (id INTEGER, full_name TEXT)',
            'CREATE TABLE companies (id INTEGER, code TEXT, name TEXT, trading_name TEXT)',
            'CREATE TABLE hotel_services (code TEXT, name TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }
        DB::table('booking_rooms')->insert([
            ['id' => 11, 'booking_id' => 101, 'arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03', 'room_number' => '11'],
            ['id' => 12, 'booking_id' => 102, 'arrival_date' => '2026-06-02', 'departure_date' => '2026-06-04', 'room_number' => '12'],
        ]);
        DB::table('bookings')->insert([['id' => 101, 'booking_name' => 'Original'], ['id' => 102, 'booking_name' => 'Current']]);
        DB::table('hotel_services')->insert(['code' => 'LA', 'name' => 'Test service']);
    }

    private function bill(int $id, array $overrides = [], bool $detail = true): void
    {
        DB::table('service_bills')->insert(array_replace([
            'Ma' => $id, 'Date' => '2026-06-02', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12,
            'ServiceId' => 'LA', 'Edit' => 0, 'Amount' => 100, 'TotalAmount0' => 100,
            'Tax' => 0, 'SpecialTax' => 0, 'ServiceCharge' => 0,
        ], $overrides));
        if ($detail) {
            DB::table('service_bill_details')->insert(['BillServiceId' => $id, 'DescriptionServive' => 'Test detail', 'Amount' => 100]);
        }
    }

    private function rows(): array
    {
        $migration = require database_path('migrations/2026_11_30_163000_align_unpaid_service_bill_legacy_joins.php');
        $sql = $migration->procedureSql();
        $sql = substr($sql, strpos($sql, '    WITH'));
        $sql = preg_replace('/;\s*END\s*$/', '', $sql);
        // SQLite date CAST differs; DATE() preserves the MySQL date comparison here.
        $sql = str_replace('CAST(hddv.Date AS DATE)', 'DATE(hddv.Date)', $sql);
        return DB::select(strtr($sql, [
            'v_division' => "'TEST-'", 'v_from' => "'2026-06-01'", 'v_to' => "'2026-06-30'",
            'p_sort_by' => "'Ma'", 'p_sort_type' => "'ASC'", 'p_user' => "''",
            'p_department' => "''", 'p_service' => "''", 'p_company' => "''", 'p_outlet' => "''",
        ]));
    }

    public function test_missing_details_and_unknown_services_are_excluded_without_duplicating_moved_rooms(): void
    {
        $this->bill(100);
        $this->bill(101, [], false);
        $this->bill(102, ['RentalRoomId2' => null]);
        $this->bill(103, ['ServiceId' => 'UNKNOWN']);
        $this->bill(104, ['PaymentId' => 1]);
        $this->bill(105, ['Edit' => 1]);
        $before = DB::table('service_bills')->orderBy('Ma')->get();
        $rows = $this->rows();
        $this->assertSame([100, 102], array_column($rows, 'Ma'));
        $this->assertSame('TEST-102_R:12', $rows[0]->BookingId);
        $this->assertSame('02-06-2026', $rows[0]->ArrivalDate);
        $this->assertSame('', $rows[1]->ArrivalDate);
        $this->assertEquals($before, DB::table('service_bills')->orderBy('Ma')->get());
    }

    public function test_header_amount_is_not_reallocated_across_details_or_replaced_when_zero(): void
    {
        $this->bill(200);
        DB::table('service_bill_details')->insert([
            ['BillServiceId' => 200, 'DescriptionServive' => 'Second', 'Amount' => 20],
            ['BillServiceId' => 200, 'DescriptionServive' => 'Third', 'Amount' => 30],
        ]);
        $rows = $this->rows();
        $this->assertCount(3, $rows);
        // sp_046 itself repeats header-derived amounts per detail; preserve that contract.
        $this->assertEquals([100, 100, 100], array_column($rows, 'OriginalRate'));
        DB::table('service_bills')->where('Ma', 200)->update(['TotalAmount0' => 0]);
        $this->assertEquals([0, 0, 0], array_column($this->rows(), 'OriginalRate'));
    }
}
