<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\CustomerSource;
use App\Models\Guest;
use App\Models\Market;
use App\Models\NightAuditInhouseSnapshot;
use App\Models\NightAuditRoomSalesForecastSnapshot;
use App\Models\NightAuditRoomTypeSnapshot;
use App\Models\NightAuditRun;
use App\Models\ReportDefinition;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Services\NightAuditSnapshotService;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\Reports\SalesInvoicesDataAdapter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase3NightAuditAndReportIntegrityFixesTest extends TestCase
{
    use RefreshDatabase;

    private RoomClass $roomClass;
    private RoomForm $roomForm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'BookingStatusSeeder']);

        $this->roomClass = RoomClass::create([
            'code' => 'DLX',
            'name' => 'Deluxe',
            'is_active' => true,
        ]);
        $this->roomForm = RoomForm::create([
            'name' => 'Double',
        ]);
    }

    private function createRoom(string $number, bool $isInternal = false, string $area = 'A1'): Room
    {
        return Room::create([
            'room_number' => $number,
            'room_form_id' => $this->roomForm->id,
            'room_class_id' => $this->roomClass->id,
            'floor' => 1,
            'area' => $area,
            'is_internal' => $isInternal,
            'status' => 'available',
            'room_status_code' => 'vacant_clean',
        ]);
    }

    public function test_q1_guest_and_booking_child_preserve_gender_zero_while_defaulting_null_to_male(): void
    {
        $this->createRoom('101');
        $booking = Booking::create([
            'booking_name' => 'Gender Test',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'num_of_days' => 2,
            'booking_date' => '2026-08-01',
            'created_by' => 'tester',
        ]);

        $room = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '101',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'rate' => 1000000,
            'adults' => 1,
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);

        $infGuest = Guest::create(['title' => 'Inf', 'full_name' => 'Baby Guest', 'gender' => 0]);
        $maleGuest = Guest::create(['title' => 'Mr.', 'full_name' => 'Default Guest']);
        $femaleGuest = Guest::create(['title' => 'Ms.', 'full_name' => 'Female Guest']);
        $emptyStrFemale = Guest::create(['title' => 'Ms.', 'full_name' => 'Empty Str Female', 'gender' => '']);
        $emptyStrNoTitle = Guest::create(['full_name' => 'Empty Str No Title', 'gender' => '']);

        $this->assertSame(0, (int) $infGuest->fresh()->gender);
        $this->assertSame(1, (int) $maleGuest->fresh()->gender);
        $this->assertSame(2, (int) $femaleGuest->fresh()->gender);
        $this->assertSame(2, (int) $emptyStrFemale->fresh()->gender);
        $this->assertNull($emptyStrNoTitle->fresh()->gender);

        $infChild = BookingChild::create([
            'booking_id' => $booking->id,
            'booking_room_id' => $room->id,
            'title' => 'Inf',
            'full_name' => 'Infant Child',
            'gender' => 0,
        ]);
        $defaultChild = BookingChild::create([
            'booking_id' => $booking->id,
            'booking_room_id' => $room->id,
            'title' => 'Boy',
            'full_name' => 'Default Child',
        ]);
        $femaleChild = BookingChild::create([
            'booking_id' => $booking->id,
            'booking_room_id' => $room->id,
            'title' => 'Girl',
            'full_name' => 'Female Child',
        ]);

        $this->assertSame(0, (int) $infChild->fresh()->gender);
        $this->assertSame(1, (int) $defaultChild->fresh()->gender);
        $this->assertSame(2, (int) $femaleChild->fresh()->gender);
    }

    public function test_q11_day_use_preserves_custom_departure_time_on_checkout_time_while_overnight_keeps_noon(): void
    {
        $this->createRoom('101');
        $this->createRoom('102');
        $booking = Booking::create([
            'booking_name' => 'DayUse CheckoutTime Test',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-06',
            'num_of_days' => 1,
            'booking_date' => '2026-08-01',
            'created_by' => 'tester',
        ]);

        $dayUse = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '101',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-05',
            'arrival_time' => '09:00:00',
            'departure_time' => '17:30:00',
            'is_day_use' => true,
            'rate' => 650000,
            'adults' => 2,
            'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $overnight = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '102',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-06',
            'arrival_time' => '14:00:00',
            'departure_time' => '15:00:00',
            'is_day_use' => false,
            'rate' => 1000000,
            'adults' => 2,
            'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $this->assertSame('17:30:00', $dayUse->fresh()->CheckoutTime);
        $this->assertSame('12:00:00', $overnight->fresh()->CheckoutTime);
    }

    public function test_night_audit_snapshots_filter_internal_void_cancelled_separate_hu_foc_and_include_babies(): void
    {
        $date = Carbon::parse('2026-08-05');
        $dateStr = '2026-08-05';

        $this->createRoom('101', false, 'NORTH');
        $this->createRoom('102', false, 'NORTH');
        $this->createRoom('103', false, 'NORTH');
        $this->createRoom('901', true, 'STAFF');
        $this->createRoom('099', false, 'VIRTUAL');

        $market = Market::create(['code' => 'CORP', 'name' => 'Corporate']);
        $source = CustomerSource::create(['code' => 'DIR', 'name' => 'Direct']);

        $booking = Booking::create([
            'booking_name' => 'Audit Corp',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'num_of_days' => 2,
            'booking_date' => '2026-08-01',
            'market_id' => $market->id,
            'customer_source_id' => $source->id,
            'sales_person' => 'sale_a',
            'created_by' => 'creator_b',
            'status' => 1,
        ]);

        // Paid staying room with 2 adults, 1 child, 1 baby
        $paidRoom = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '101',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'rate' => 1000000,
            'rate_code' => 'BAR',
            'adults' => 2,
            'children_qty' => 1,
            'babies' => 1,
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);

        // HU room
        $huRoom = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '102',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'rate' => 0,
            'rate_code' => 'HU',
            'adults' => 1,
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);

        // Internal room (must be excluded from SP7000/7001/7003/7005/CO)
        $internalRoom = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '901',
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'rate' => 500000,
            'adults' => 1,
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);

        // Guests on paidRoom: 1 active, 1 cancelled (status=3), 1 already checked out on 2026-08-05
        $activeGuest = Guest::create(['full_name' => 'Active Guest', 'gender' => 2, 'guest_type' => '1']);
        $cancelledGuest = Guest::create(['full_name' => 'Cancelled Guest']);
        $leftGuest = Guest::create(['full_name' => 'Left Guest']);

        BookingRoomGuest::create([
            'booking_room_id' => $paidRoom->id,
            'guest_id' => $activeGuest->id,
            'is_primary' => true,
            'status' => 1,
            'actual_arrival_date' => '2026-08-05',
            'actual_checkout_date' => '2026-08-07',
        ]);
        BookingRoomGuest::create([
            'booking_room_id' => $paidRoom->id,
            'guest_id' => $cancelledGuest->id,
            'is_primary' => false,
            'status' => 3,
            'actual_arrival_date' => '2026-08-05',
            'actual_checkout_date' => '2026-08-07',
        ]);
        BookingRoomGuest::create([
            'booking_room_id' => $paidRoom->id,
            'guest_id' => $leftGuest->id,
            'is_primary' => false,
            'status' => 2,
            'actual_arrival_date' => '2026-08-05',
            'actual_checkout_date' => '2026-08-05',
        ]);

        // Valid RM bill for paidRoom (1,000,000)
        $billPaid = DB::table('service_bills')->insertGetId([
            'Date' => $dateStr,
            'OpenTime' => '22:00',
            'Guest' => 'Audit Corp',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Amount' => 1000000,
            'Username' => 'tester',
            'RentalRoomId1' => $paidRoom->id,
            'RegisterId1' => $booking->id,
            'Edit' => 0,
            'Status' => 1,
        ]);
        DB::table('room_night_bills')->insert([
            'bill_id' => $billPaid,
            'date' => $dateStr,
            'is_room_night' => 1,
            'rate' => 1000000,
            'rate_code' => 'BAR',
            'adult' => 2,
            'child' => 1,
            'room_type_id' => $this->roomClass->id,
        ]);

        // Valid RM bill for HU room (0)
        $billHu = DB::table('service_bills')->insertGetId([
            'Date' => $dateStr,
            'OpenTime' => '22:00',
            'Guest' => 'Audit Corp',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Amount' => 0,
            'Username' => 'tester',
            'RentalRoomId1' => $huRoom->id,
            'RegisterId1' => $booking->id,
            'Edit' => 0,
            'Status' => 1,
        ]);
        DB::table('room_night_bills')->insert([
            'bill_id' => $billHu,
            'date' => $dateStr,
            'is_room_night' => 1,
            'rate' => 0,
            'rate_code' => 'HU',
            'adult' => 1,
            'child' => 0,
            'room_type_id' => $this->roomClass->id,
        ]);

        // Void RM bill (Status=3) on paidRoom — must be ignored everywhere
        $billVoid = DB::table('service_bills')->insertGetId([
            'Date' => $dateStr,
            'OpenTime' => '22:05',
            'Guest' => 'Audit Corp',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Amount' => 999999,
            'Username' => 'tester',
            'RentalRoomId1' => $paidRoom->id,
            'RegisterId1' => $booking->id,
            'Edit' => 0,
            'Status' => 3,
        ]);
        DB::table('room_night_bills')->insert([
            'bill_id' => $billVoid,
            'date' => $dateStr,
            'is_room_night' => 1,
            'rate' => 999999,
            'rate_code' => 'BAR',
            'adult' => 1,
            'child' => 0,
            'room_type_id' => $this->roomClass->id,
        ]);

        // RM bill on internal room — must be ignored everywhere
        $billInternal = DB::table('service_bills')->insertGetId([
            'Date' => $dateStr,
            'OpenTime' => '22:10',
            'Guest' => 'Staff',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Amount' => 500000,
            'Username' => 'tester',
            'RentalRoomId1' => $internalRoom->id,
            'RegisterId1' => $booking->id,
            'Edit' => 0,
            'Status' => 1,
        ]);
        DB::table('room_night_bills')->insert([
            'bill_id' => $billInternal,
            'date' => $dateStr,
            'is_room_night' => 1,
            'rate' => 500000,
            'rate_code' => 'BAR',
            'adult' => 1,
            'child' => 0,
            'room_type_id' => $this->roomClass->id,
        ]);

        $run = NightAuditRun::create([
            'source_system_date' => $dateStr,
            'target_system_date' => '2026-08-06',
            'actual_started_at' => $dateStr.' 23:55:00',
            'actual_finished_at' => $dateStr.' 23:59:00',
            'shift' => '1',
            'username' => 'system',
            'status' => 'running',
            'idempotency_key' => 'phase3-test-run-1',
        ]);

        $service = app(NightAuditSnapshotService::class);
        $service->captureAgencyProductivity($date, $run);
        $service->captureCompanyOccupancyReport($date, $run);
        $service->captureInhouse($date, $run);
        $service->captureRoomSalesForecast($date, $run);
        $service->captureRoomType($date, $run);
        $invariantResult = $service->verifyInvariants($date, $run);

        // SP7001: paidRoom has only Active Guest (cancelled & left-today excluded), huRoom gets 1 fallback row, internalRoom excluded
        $inhouse = NightAuditInhouseSnapshot::whereDate('snapshot_date', $dateStr)->get();
        $paidInhouse = $inhouse->where('rental_room_id', $paidRoom->id)->values();
        $this->assertCount(2, $inhouse);
        $this->assertCount(1, $paidInhouse);
        $this->assertCount(0, $inhouse->where('rental_room_id', $internalRoom->id));
        $this->assertSame((string) $activeGuest->id, (string) $paidInhouse[0]->customer_id);
        $this->assertSame(2, (int) $paidInhouse[0]->gender);
        $this->assertSame('1', (string) $paidInhouse[0]->guest_type);

        // SP7003: 3 sellable rooms (101, 102, 103); 2 occ (101, 102), 1 HU, 0 FOC, RM = 1,000,000
        $forecast = NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $dateStr)->firstOrFail();
        $this->assertSame(3, (int) $forecast->room_available);
        $this->assertSame(2, (int) $forecast->occ_rooms);
        $this->assertSame(1, (int) $forecast->house_use);
        $this->assertSame(0, (int) $forecast->foc_all);
        $this->assertEquals(1000000.0, (float) $forecast->rm);

        // SP7005: room_available = 3, no_of_night = 2, revenue = 1,000,000
        $roomType = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $dateStr)->firstOrFail();
        $this->assertSame(3, (int) $roomType->room_available);
        $this->assertSame(2, (int) $roomType->no_of_night);
        $this->assertEquals(1000000.0, (float) $roomType->revenue);

        // SP7000: real market/source/area, HU=1, FOC=0, rev=1,000,000, rn=2, rev_per_rn=500,000
        $agency = DB::table('night_audit_agency_productivity_snapshots')->whereDate('snapshot_date', $dateStr)->first();
        $this->assertNotNull($agency);
        $this->assertSame($market->id, (int) $agency->market_segment_id);
        $this->assertSame((string) $source->id, (string) $agency->source_code);
        $this->assertSame('NORTH', (string) $agency->area_id);
        $this->assertSame(2, (int) $agency->room_nights);
        $this->assertSame(1, (int) $agency->house_use);
        $this->assertSame(0, (int) $agency->foc);
        $this->assertEquals(500000.0, (float) $agency->revenue_per_room_night);

        // SYS-NA-006: Company Occupancy snapshot includes babies in guest_night while keeping adult/child split
        $co = DB::table('night_audit_company_occupancy_snapshots')
            ->whereDate('snapshot_date', $dateStr)
            ->where('booking_id', $booking->id)
            ->first();
        $this->assertNotNull($co);
        // paidRoom: 2 adults + 1 child + 1 baby = 4; huRoom: 1 adult = 1 => guest_night = 5, adult_night = 3, child_night = 2
        $this->assertSame(5, (int) $co->guest_night);
        $this->assertSame(3, (int) $co->adult_night);
        $this->assertSame(2, (int) $co->child_night);

        // Invariants passed cleanly with zero warnings
        $this->assertSame([], $invariantResult['warnings']);
    }

    public function test_q5_verify_invariants_hard_throws_on_inventory_violation_and_soft_warns_on_cross_table_delta(): void
    {
        $dateStr = '2026-08-06';
        $service = app(NightAuditSnapshotService::class);
        $run = NightAuditRun::create([
            'source_system_date' => $dateStr,
            'target_system_date' => '2026-08-07',
            'actual_started_at' => $dateStr.' 23:55:00',
            'actual_finished_at' => $dateStr.' 23:59:00',
            'shift' => '1',
            'username' => 'system',
            'status' => 'running',
            'idempotency_key' => 'phase3-test-run-2',
        ]);

        // Case 1: Soft warning (forecast RM = 1,000,000 vs roomType RM = 800,000 — e.g. Master RM without room type)
        NightAuditRoomSalesForecastSnapshot::create([
            'night_audit_run_id' => $run->id,
            'snapshot_date' => $dateStr,
            'room_available' => 10,
            'ooo_room' => 0,
            'occ_rooms' => 2,
            'house_use' => 0,
            'foc_all' => 0,
            'rm' => 1000000,
            'revenue' => 1000000,
        ]);
        NightAuditRoomTypeSnapshot::create([
            'night_audit_run_id' => $run->id,
            'snapshot_date' => $dateStr,
            'room_type_id' => $this->roomClass->id,
            'room_type_code' => 'DLX',
            'room_available' => 10,
            'ooo' => 0,
            'no_of_night' => 2,
            'revenue' => 800000,
        ]);
        DB::table('night_audit_agency_productivity_snapshots')->insert([
            'night_audit_run_id' => $run->id,
            'snapshot_date' => $dateStr,
            'company_id' => 0,
            'company_name' => 'KHÁCH LẺ',
            'room_nights' => 2,
            'total_revenue' => 800000,
            'room_revenue' => 800000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Matching posted RM bill = 1,000,000
        $booking = Booking::create([
            'booking_name' => 'NoShow Delta',
            'arrival_date' => $dateStr,
            'departure_date' => '2026-08-07',
            'num_of_days' => 1,
            'booking_date' => '2026-08-01',
            'created_by' => 'tester',
        ]);
        $billId = DB::table('service_bills')->insertGetId([
            'Date' => $dateStr,
            'OpenTime' => '22:00',
            'Guest' => 'NoShow Delta',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Amount' => 1000000,
            'Username' => 'tester',
            'RegisterId1' => $booking->id,
            'Edit' => 0,
            'Status' => 1,
        ]);
        DB::table('room_night_bills')->insert([
            'bill_id' => $billId,
            'date' => $dateStr,
            'is_room_night' => 1,
            'rate' => 1000000,
        ]);

        $result = $service->verifyInvariants(Carbon::parse($dateStr), $run);
        $this->assertTrue($result['forecast_verified']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertStringContainsString('SP7005', $result['warnings'][0]);

        // Case 2: Hard throw when HU + FOC > occ_rooms
        NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $dateStr)->update([
            'occ_rooms' => 1,
            'house_use' => 1,
            'foc_all' => 1,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('HU');
        $service->verifyInvariants(Carbon::parse($dateStr), $run);
    }

    public function test_sales_invoices_adapter_maps_tm_to_cash_while_keeping_on_unallocated(): void
    {
        $adapter = new SalesInvoicesDataAdapter();
        $adapted = $adapter->adapt([
            'rows' => [
                [
                    'BillID' => '601',
                    'PaymentID' => '1001',
                    'InvoiceDateFormatted' => '05/08/2026',
                    'Amount' => 750000,
                    'Cash' => 0,
                    'Card' => 0,
                    'Voucher' => 0,
                    'City' => 0,
                    'DPCash' => 0,
                    'DPCard' => 0,
                    'PaymentMethod' => 'TM',
                ],
                [
                    'BillID' => '602',
                    'PaymentID' => '1002',
                    'InvoiceDateFormatted' => '05/08/2026',
                    'Amount' => 300000,
                    'Cash' => 0,
                    'Card' => 0,
                    'Voucher' => 0,
                    'City' => 0,
                    'DPCash' => 0,
                    'DPCard' => 0,
                    'PaymentMethod' => 'ON',
                ],
                [
                    'BillID' => '603',
                    'PaymentID' => '1003',
                    'InvoiceDateFormatted' => '05/08/2026',
                    'Amount' => 450000,
                    'Cash' => 0,
                    'Card' => 0,
                    'Voucher' => 0,
                    'City' => 0,
                    'DPCash' => 0,
                    'DPCard' => 0,
                    'PaymentMethod' => 'CK',
                ],
            ],
        ]);

        $this->assertEquals(750000.0, (float) $adapted['rows'][0]['Cash']);
        $this->assertEquals(0.0, (float) $adapted['rows'][0]['Card']);
        $this->assertEquals(0.0, (float) $adapted['rows'][1]['Cash']);
        $this->assertEquals(0.0, (float) $adapted['rows'][1]['Card']);
        $this->assertEquals(450000.0, (float) $adapted['rows'][2]['Card']);
        $this->assertEquals(450000.0, (float) $adapted['currency_allocations'][0]['TotalAmount']);
        $this->assertEquals(0.0, (float) $adapted['currency_allocations'][2]['TotalAmount']);
    }

    public function test_enrich_expected_breakfast_does_not_square_country_total_pax_in_detail_mode(): void
    {
        $enricher = app(ReportDatasetEnricher::class);
        $report = new ReportDefinition();
        $report->code = 'EXPECTED_BREAKFAST';

        // Detail mode (rpt_expected_breakfast_2): 3 guest rows in the same room each carry room TotalPax = 3
        $detail = $enricher->enrich($report, [
            'rows' => [
                ['DetailRoom' => 'Phòng 101', 'Nationality' => 'VIỆT NAM', 'TotalPax' => 3, 'IsDetailRow' => 1],
                ['DetailRoom' => 'Phòng 101', 'Nationality' => 'VIỆT NAM', 'TotalPax' => 3, 'IsDetailRow' => 1],
                ['DetailRoom' => 'Phòng 101', 'Nationality' => 'HÀN QUỐC', 'TotalPax' => 3, 'IsDetailRow' => 1],
            ],
        ]);

        $this->assertSame(3, $detail['totals']['CountryTotalPax']);
        $this->assertSame('VIỆT NAM', $detail['country_summary'][0]['Nationality']);
        $this->assertSame(2, $detail['country_summary'][0]['Quantity']);
        $this->assertSame('HÀN QUỐC', $detail['country_summary'][1]['Nationality']);
        $this->assertSame(1, $detail['country_summary'][1]['Quantity']);

        // Summary mode (rpt_expected_breakfast_1): 1 row per room sums TotalPax
        $summary = $enricher->enrich($report, [
            'rows' => [
                ['BookingCode' => 'BK1', 'IsBreakfast' => 1, 'DetailRoom' => 'Phòng 101', 'Nationality' => 'VIỆT NAM', 'TotalPax' => 3],
                ['BookingCode' => 'BK2', 'IsBreakfast' => 1, 'DetailRoom' => 'Phòng 102', 'Nationality' => 'HÀN QUỐC', 'TotalPax' => 2],
            ],
        ]);

        $this->assertSame(5, $summary['totals']['CountryTotalPax']);
    }

    public function test_room_management_report_service_joins_payments_by_payment_id(): void
    {
        $content = (string) file_get_contents(app_path('Services/RoomManagementReportService.php'));
        $this->assertStringContainsString('p.payment_id = sb.PaymentId', $content);
        $this->assertStringNotContainsString('p.id = sb.PaymentId', $content);
        $this->assertStringContainsString('COALESCE(p.status, 0) NOT IN (3, 4)', $content);
    }

    public function test_phase3_sp_migration_covers_20_sps_without_touching_items_and_noops_on_sqlite(): void
    {
        $path = database_path('migrations/2026_12_22_200000_fix_phase3_report_procedures_parity_and_safety.php');
        $this->assertFileExists($path);

        $migration = require $path;
        $patches = $migration->procedurePatches();

        $this->assertCount(20, $patches);
        $this->assertArrayNotHasKey('rpt_company_occupancy_items', $patches);

        foreach ($patches as $sp => $pairs) {
            foreach ($pairs as $idx => [$before, $after, $expected]) {
                $this->assertGreaterThan(0, $expected, "{$sp}#{$idx}");
                $this->assertFalse(str_contains($after, $before), "Overlap (after contains before) in {$sp}#{$idx}");
                $this->assertFalse(str_contains($before, $after), "Overlap (before contains after) in {$sp}#{$idx}");
            }
        }

        // Safe SQLite no-op
        $migration->up();
        $migration->down();
    }
}
