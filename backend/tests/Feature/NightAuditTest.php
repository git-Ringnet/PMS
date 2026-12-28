<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\User;
use App\Models\RegistrationStatus;
use App\Models\SystemDateRoll;
use App\Models\HotelSetting;
use App\Models\HotelConfig;
use App\Models\HotelService;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomLock;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\RoomNightBill;
use App\Models\BookingRoomService;
use App\Models\LateCheckin;
use App\Models\NoshowLog;
use App\Models\NightAuditRun;
use App\Models\NightAuditRunStep;
use App\Models\NightAuditAgencyProductivitySnapshot;
use App\Models\NightAuditInhouseSnapshot;
use App\Models\NightAuditRoomSalesForecastSnapshot;
use App\Models\NightAuditRoomTypeSnapshot;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Carbon\Carbon;

class NightAuditTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->artisan('db:seed', ['--class' => 'SystemConfigurationSeeder']);
        $this->artisan('db:seed', ['--class' => 'DepartmentSeeder']);
        $this->artisan('db:seed', ['--class' => 'HotelDefinitionSeeder']);
        $this->artisan('db:seed', ['--class' => 'SpecialRequestSeeder']);
        $this->artisan('db:seed', ['--class' => 'SystemDateRollSeeder']);
        $this->artisan('db:seed', ['--class' => 'SystemDefinitionSeeder']);
        $this->artisan('db:seed', ['--class' => 'BookingStatusSeeder']);

        $this->user = User::factory()->create(['username' => 'test_auditor']);
        $role = Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super Administrator', 'level' => 1]);
        $this->user->roles()->attach($role);
    }

    /**
     * Test quét phòng check status
     */
    public function test_row_511_check_status_returns_last_roll_time_of_today()
    {
        $this->actingAs($this->user)->getJson('/api/night-audit/check-status')
            ->assertJsonPath('data.already_rolled_today', SystemDateRoll::whereDate('actual_date', Carbon::today())->exists());

        SystemDateRoll::create(['system_date' => '2026-09-11', 'actual_date' => Carbon::today()->setTime(8, 15), 'shift' => '1', 'username' => 'test_auditor']);
        SystemDateRoll::create(['system_date' => '2026-09-12', 'actual_date' => Carbon::today()->setTime(9, 5, 33), 'shift' => '1', 'username' => 'test_auditor']);

        $this->actingAs($this->user)->getJson('/api/night-audit/check-status')
            ->assertJsonPath('data.already_rolled_today', true)
            ->assertJsonPath('data.last_rolled_at', Carbon::today()->setTime(9, 5, 33)->format('Y-m-d H:i:s'));
    }

    public function test_night_audit_realtime_signals_carry_branch_code()
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\NightAuditUpdated::class]);

        $this->actingAs($this->user)
            ->postJson('/api/night-audit/run', ['occupied_to_dirty' => false, 'empty_to_inspect' => false])
            ->assertSuccessful();

        $branchCode = strtoupper((string) config('database_domains.default_branch_code', 'HKT1'));
        $events = \Illuminate\Support\Facades\Event::dispatched(\App\Events\NightAuditUpdated::class)->map(fn ($args) => $args[0]);
        $this->assertEqualsCanonicalizing(['started', 'progress', 'completed'], $events->pluck('status')->unique()->values()->all());
        $this->assertSame([$branchCode], $events->pluck('branch_code')->unique()->values()->all());
    }

    public function test_check_status_returns_pending_checkins_and_checkouts()
    {
        // Lấy ngày hệ thống hiện tại
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        // Tạo phòng pending checkin (arrival <= system_date, status = 0)
        $booking = Booking::create([
            'booking_name' => 'NGUYEN VAN A',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        $bookingRoom = BookingRoom::create([
            'id' => 'G1000001',
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'room_number' => '101',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_BOOKED, // Booked
            'rate' => 500000,
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/night-audit/check-status');

        $response->assertSuccessful()
            ->assertJsonPath('data.pending_checkins_count', 1)
            ->assertJsonPath('data.pending_checkouts_count', 0);
    }

    private function createUnassignedArrival(string $id, string $sysDateStr): BookingRoom
    {
        $booking = Booking::create([
            'booking_name' => 'KHACH CHUA GAN PHONG',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        return BookingRoom::create([
            'id' => $id,
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'room_number' => null,
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_BOOKED,
            'rate' => 500000,
        ]);
    }

    /**
     * Dòng 259: phòng đến = ngày hệ thống nhưng chưa gán số phòng vẫn phải chặn sang ngày.
     */
    public function test_unassigned_arrival_today_blocks_night_audit_until_processed()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $room = $this->createUnassignedArrival('G1000259', $sysDateStr);

        $this->actingAs($this->user)->getJson('/api/night-audit/check-status')
            ->assertSuccessful()
            ->assertJsonPath('data.pending_checkins_count', 1)
            ->assertJsonPath('data.pending_checkins.0.id', $room->id)
            ->assertJsonPath('data.pending_checkins.0.room_number', 'Chưa gán');

        $blocked = $this->actingAs($this->user)->postJson('/api/night-audit/run', ['occupied_to_dirty' => false, 'empty_to_inspect' => false]);
        $this->assertFalse($blocked->isSuccessful());
        $this->assertStringContainsString('1 phòng chưa check-in', (string) $blocked->json('message'));
        $this->assertSame($sysDateStr, Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString());

        // Dời ngày đến (Late check-in) cho phòng chưa gán -> sang ngày được
        $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $room->id, 'charge_option' => 'no_charge', 'reason' => 'Late Check-in',
        ])->assertSuccessful();

        $this->actingAs($this->user)->getJson('/api/night-audit/check-status')->assertJsonPath('data.pending_checkins_count', 0);
        $this->actingAs($this->user)->postJson('/api/night-audit/run', ['occupied_to_dirty' => false, 'empty_to_inspect' => false])
            ->assertSuccessful();
    }

    /**
     * Dòng 259: Noshow được phòng đến chưa gán số phòng.
     */
    public function test_unassigned_arrival_can_be_marked_no_show()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $room = $this->createUnassignedArrival('G1000260', $sysDateStr);

        $this->actingAs($this->user)->postJson('/api/night-audit/no-show', [
            'booking_room_id' => $room->id, 'charge_option' => 'no_charge',
        ])->assertSuccessful();

        $this->actingAs($this->user)->getJson('/api/night-audit/check-status')->assertJsonPath('data.pending_checkins_count', 0);
    }

    /**
     * Test phòng đã chuyển (status = 100 / STATUS_MOVED) không bị tính vào pending_checkins và không chặn sang ngày
     */
    public function test_moved_room_status_100_is_ignored_by_check_status_and_run_audit()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        $booking = Booking::create([
            'booking_name' => 'NGUYEN VAN B',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        // Phòng đã chuyển (status = 100), đến hôm nay
        BookingRoom::create([
            'id' => 'G1000099',
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'room_number' => '101',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_MOVED, // 100
            'rate' => 500000,
        ]);

        // 1. check-status phải trả về 0 pending checkins
        $response = $this->actingAs($this->user)->getJson('/api/night-audit/check-status');
        $response->assertSuccessful()
            ->assertJsonPath('data.pending_checkins_count', 0)
            ->assertJsonPath('data.pending_checkouts_count', 0);

        // 2. run night audit phải thành công bình thường (không bị exception chặn)
        $runResponse = $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => false,
            'empty_to_inspect' => false,
        ]);
        $runResponse->assertSuccessful();
    }

    /**
     * Test Late Check-in (Noshow One Day)
     */
    public function test_late_check_in_moves_date_and_creates_log()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        $booking = Booking::create([
            'booking_name' => 'NGUYEN VAN A',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        $bookingRoom = BookingRoom::create([
            'id' => 'G1000002',
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_BOOKED,
            'rate' => 500000,
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $bookingRoom->id,
            'charge_option' => 'room_only',
            'reason' => 'Late checkin test'
        ]);

        $response->assertSuccessful();

        // Kiểm tra booking_room đã dời ngày đến sang hôm sau
        $updatedRoom = BookingRoom::find($bookingRoom->id);
        $nextDateStr = Carbon::parse($sysDateStr)->addDay()->toDateString();
        $this->assertEquals($nextDateStr, $updatedRoom->arrival_date->toDateString());
        $this->assertEquals(1, $updatedRoom->no_show_day);

        // Kiểm tra log trong late_checkins
        $this->assertDatabaseHas('late_checkins', [
            'booking_room_id' => $bookingRoom->id,
            'username' => $this->user->username,
        ]);

        // Kiểm tra đã post bill
        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $bookingRoom->id,
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => null,
            'ServiceId' => 'RM',
            'Amount' => 500000
        ]);
    }

    /**
     * Dòng 529: phòng có ngày đến = ngày đi = ngày hệ thống (0 đêm) không được noshow one day
     * vì dời ngày đến sang hôm sau sẽ làm ngày đến lớn hơn ngày đi; chỉ được noshow by stage.
     */
    public function test_row_529_zero_night_room_cannot_late_check_in_but_other_rooms_still_can()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $booking = Booking::create([
            'booking_name' => 'NGAY 529', 'arrival_date' => $sysDateStr, 'departure_date' => $sysDateStr,
            'num_of_days' => 0, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $zeroNight = BookingRoom::create([
            'id' => 'G1000529', 'booking_id' => $booking->id, 'room_class_id' => 1,
            'arrival_date' => $sysDateStr, 'departure_date' => $sysDateStr,
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 500000,
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $zeroNight->id, 'charge_option' => 'room_only', 'reason' => 'test 529',
        ]);

        $response->assertStatus(422)->assertJsonPath('code', 'zero_night_late_checkin');
        $this->assertStringContainsString('Noshow', $response->json('message'));
        $fresh = BookingRoom::find($zeroNight->id);
        $this->assertSame($sysDateStr, $fresh->arrival_date->toDateString(), 'ngày đến không bị dời');
        $this->assertDatabaseMissing('late_checkins', ['booking_room_id' => $zeroNight->id]);
        $this->assertDatabaseMissing('service_bills', ['RentalRoomId1' => $zeroNight->id]);

        // Phòng 1 đêm vẫn noshow one day được
        $oneNight = BookingRoom::create([
            'id' => 'G1000530', 'booking_id' => $booking->id, 'room_class_id' => 1,
            'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDay()->toDateString(),
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 500000,
        ]);
        $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $oneNight->id, 'charge_option' => 'no_charge', 'reason' => 'test 529',
        ])->assertSuccessful();
    }

    public function test_row_529_zero_night_room_no_show_by_stage_with_charge_posts_one_room_bill_on_arrival_date()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $booking = Booking::create([
            'booking_name' => 'NGAY 529 STAGE', 'arrival_date' => $sysDateStr, 'departure_date' => $sysDateStr,
            'num_of_days' => 0, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        foreach (['531', '532'] as $no) {
            Room::updateOrCreate(['room_number' => $no], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '5', 'room_status_code' => 'vacant_ready']);
        }
        $room = BookingRoom::create([
            'id' => 'G1000531', 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => '531',
            'arrival_date' => $sysDateStr, 'departure_date' => $sysDateStr,
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 540000,
        ]);

        $this->actingAs($this->user)->postJson('/api/night-audit/no-show', [
            'booking_room_id' => $room->id, 'charge_option' => 'room_only', 'reason' => 'test 529 stage',
        ])->assertSuccessful();

        // Phòng 0 đêm chọn charge: thu 1 lần tiền phòng vào ngày đến, không để log "Charge Room" mà không có bill.
        $bills = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->get();
        $this->assertCount(1, $bills);
        $this->assertSame($sysDateStr, Carbon::parse($bills[0]->Date)->toDateString());
        $this->assertEquals(540000, (float) $bills[0]->Amount);
        $this->assertSame('Dịch vụ phòng nghỉ noshow 531', $bills[0]->DescriptionServive);

        // Không charge thì vẫn không có bill
        $free = BookingRoom::create([
            'id' => 'G1000532', 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => '532',
            'arrival_date' => $sysDateStr, 'departure_date' => $sysDateStr,
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 540000,
        ]);
        $this->actingAs($this->user)->postJson('/api/night-audit/no-show', [
            'booking_room_id' => $free->id, 'charge_option' => 'no_charge', 'reason' => 'test 529 stage',
        ])->assertSuccessful();
        $this->assertDatabaseMissing('service_bills', ['RentalRoomId1' => $free->id]);
    }

    /**
     * Test Noshow hoàn toàn giải phóng phòng
     */
    public function test_row_503_full_charge_no_show_posts_child_breakfast_surcharge_for_every_night()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        Room::updateOrCreate(['room_number' => '111'], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '1', 'room_status_code' => 'vacant_ready']);
        $department = Department::where('code', 'FO')->firstOrFail();
        $childService = HotelService::updateOrCreate(['code' => 'BD'], ['name' => 'Phụ thu ăn sáng trẻ em', 'price' => 90000, 'department_id' => $department->id]);
        $department->hotelServices()->syncWithoutDetaching([$childService->id => ['description' => 'Phụ thu ăn sáng trẻ em']]);
        HotelConfig::updateOrCreate(['name' => 'Booking_BFChildSetServiceId'], ['value' => 'BD']);

        $departure = Carbon::parse($sysDateStr)->addDays(2)->toDateString();
        $booking = Booking::create([
            'booking_name' => 'KHACH 503', 'arrival_date' => $sysDateStr, 'departure_date' => $departure,
            'num_of_days' => 2, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $bookingRoom = BookingRoom::create([
            'id' => 'G5030001', 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => '111',
            'arrival_date' => $sysDateStr, 'departure_date' => $departure, 'status' => BookingRoom::STATUS_BOOKED,
            'rate' => 500000, 'adults' => 2, 'breakfast' => 1, 'children_qty' => 1,
        ]);
        $child = \App\Models\BookingChild::create(['id' => 'BC5031', 'booking_id' => $booking->id, 'booking_room_id' => $bookingRoom->id, 'full_name' => 'Tre 503', 'age_group' => 'child', 'child_status' => 1]);
        foreach ([$sysDateStr, Carbon::parse($sysDateStr)->addDay()->toDateString()] as $night) {
            \App\Models\BookingChildBreakfastDetail::create(['booking_child_id' => $child->id, 'service_date' => $night, 'breakfast' => true, 'is_free' => false, 'is_extra_charge' => true, 'is_room' => true, 'amount' => 90000]);
        }

        $this->actingAs($this->user)->postJson('/api/night-audit/no-show', [
            'booking_room_id' => $bookingRoom->id, 'charge_option' => 'all_charged', 'reason' => 'Noshow full charge',
        ])->assertSuccessful();

        // 2 đêm tiền phòng + 2 đêm phụ thu ăn sáng trẻ em (90k/đêm).
        $this->assertSame(2, ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'RM')->count());
        $childBills = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'BD')->get();
        $this->assertCount(2, $childBills);
        $this->assertEquals(180000, (float) $childBills->sum('Amount'));
    }

    /** Dòng 503 (note 3/12): noshow tính phí tất cả -> dịch vụ setup theo phòng và phụ thu ăn sáng trẻ em đều về master. */
    public function test_row_503_full_charge_no_show_posts_room_folio_services_to_master()
    {
        [$bookingRoom, $sysDateStr] = $this->makeRow503Room('G5030002', 'BC5032', '112');

        $this->actingAs($this->user)->postJson('/api/night-audit/no-show', [
            'booking_room_id' => $bookingRoom->id, 'charge_option' => 'all_charged', 'reason' => 'Noshow full charge',
        ])->assertSuccessful();

        $bills = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->get();
        $this->assertSame(2, $bills->where('ServiceId', 'EB')->count(), 'giường phụ 2 đêm');
        $this->assertSame(2, $bills->where('ServiceId', 'BD')->count(), 'phụ thu ăn sáng trẻ em 2 đêm');
        $this->assertSame([], $bills->whereNotNull('RentalRoomId2')->pluck('ServiceId')->values()->all(), 'mọi bill phải về master');
    }

    /** Dòng 503 (note 3/12): noshow one day (late check-in) tính phí tất cả -> dịch vụ setup theo phòng cũng về master. */
    public function test_row_503_full_charge_late_check_in_posts_room_folio_services_to_master()
    {
        [$bookingRoom, $sysDateStr] = $this->makeRow503Room('G5030003', 'BC5033', '113');

        $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $bookingRoom->id, 'charge_option' => 'all_charged', 'reason' => 'Late full charge',
        ])->assertSuccessful();

        $bills = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->get();
        $this->assertSame(1, $bills->where('ServiceId', 'EB')->count(), 'giường phụ đêm ngày đến');
        $this->assertSame([], $bills->whereNotNull('RentalRoomId2')->pluck('ServiceId')->values()->all(), 'mọi bill phải về master');
    }

    /** Dòng 503 (note 8/12): late check-in tính phí tất cả phải post phụ thu ăn sáng trẻ em của đêm noshow về master, như noshow. */
    public function test_row_503_full_charge_late_check_in_posts_child_breakfast_surcharge_to_master()
    {
        [$bookingRoom, $sysDateStr] = $this->makeRow503Room('G5030004', 'BC5034', '114');

        $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $bookingRoom->id, 'charge_option' => 'all_charged', 'reason' => 'Late full charge',
        ])->assertSuccessful();

        $childBills = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'BD')->get();
        $this->assertCount(1, $childBills, 'chỉ đêm noshow (ngày hệ thống) được tính');
        $this->assertSame($sysDateStr, Carbon::parse($childBills->first()->Date)->toDateString());
        $this->assertEquals(90000, (float) $childBills->first()->Amount);
        $this->assertNull($childBills->first()->RentalRoomId2, 'phụ thu ăn sáng trẻ em về master như tiền phòng');
        $this->assertNull(ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'RM')->first()->RentalRoomId2);
    }

    /** Dòng 503 (note 8/12): late check-in chỉ tính phòng / không tính phí thì không post phụ thu ăn sáng trẻ em. */
    public function test_row_503_room_only_late_check_in_does_not_post_child_breakfast_surcharge()
    {
        [$bookingRoom] = $this->makeRow503Room('G5030005', 'BC5035', '115');

        $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $bookingRoom->id, 'charge_option' => 'room_only', 'reason' => 'Late room only',
        ])->assertSuccessful();

        $this->assertSame(0, ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'BD')->count());
    }

    private function makeRow503Room(string $id, string $childId, string $roomNumber): array
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        Room::updateOrCreate(['room_number' => $roomNumber], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '1', 'room_status_code' => 'vacant_ready']);
        $department = Department::where('code', 'FO')->firstOrFail();
        $childService = HotelService::updateOrCreate(['code' => 'BD'], ['name' => 'Phụ thu ăn sáng trẻ em', 'price' => 90000, 'department_id' => $department->id]);
        $bedService = HotelService::updateOrCreate(['code' => 'EB'], ['name' => 'Giường phụ', 'price' => 200000, 'department_id' => $department->id]);
        $department->hotelServices()->syncWithoutDetaching([$childService->id => ['description' => 'Phụ thu ăn sáng trẻ em'], $bedService->id => ['description' => 'Giường phụ']]);
        HotelConfig::updateOrCreate(['name' => 'Booking_BFChildSetServiceId'], ['value' => 'BD']);

        $departure = Carbon::parse($sysDateStr)->addDays(2)->toDateString();
        $booking = Booking::create([
            'booking_name' => 'KHACH 503 MASTER', 'arrival_date' => $sysDateStr, 'departure_date' => $departure,
            'num_of_days' => 2, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $bookingRoom = BookingRoom::create([
            'id' => $id, 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => $roomNumber,
            'arrival_date' => $sysDateStr, 'departure_date' => $departure, 'status' => BookingRoom::STATUS_BOOKED,
            'rate' => 500000, 'adults' => 2, 'breakfast' => 1, 'children_qty' => 1,
        ]);
        $child = \App\Models\BookingChild::create(['id' => $childId, 'booking_id' => $booking->id, 'booking_room_id' => $bookingRoom->id, 'full_name' => 'Tre 503', 'age_group' => 'child', 'child_status' => 1]);
        foreach ([$sysDateStr, Carbon::parse($sysDateStr)->addDay()->toDateString()] as $night) {
            \App\Models\BookingChildBreakfastDetail::create(['booking_child_id' => $child->id, 'service_date' => $night, 'breakfast' => true, 'is_free' => false, 'is_extra_charge' => true, 'is_room' => true, 'amount' => 90000]);
            BookingRoomService::create([
                'booking_room_id' => $bookingRoom->id, 'service_code' => 'EB', 'service_name' => 'Giường phụ', 'service_date' => $night,
                'quantity' => 1, 'rate' => 200000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 0,
            ]);
        }

        return [$bookingRoom, $sysDateStr];
    }

    public function test_no_show_cancels_room_and_releases_physical_room()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        // Tạo phòng vật lý
        $room = Room::updateOrCreate(
            ['room_number' => '102'],
            [
                'room_class_id' => 1,
                'room_form_id' => 1,
                'floor' => '1',
                'room_status_code' => 'occupied_dirty',
                'status' => 'dirty'
            ]
        );

        $booking = Booking::create([
            'booking_name' => 'NGUYEN VAN A',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        $bookingRoom = BookingRoom::create([
            'id' => 'G1000003',
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'room_number' => '102',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_BOOKED,
            'rate' => 500000,
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/no-show', [
            'booking_room_id' => $bookingRoom->id,
            'charge_option' => 'no_charge',
            'reason' => 'Noshow test'
        ]);

        $response->assertSuccessful();

        // BookingRoom status = 4 (No show)
        $this->assertEquals(4, BookingRoom::find($bookingRoom->id)->status);

        // Room status = vacant_ready
        $this->assertEquals('vacant_ready', Room::where('room_number', '102')->first()->room_status_code);

        // Log noshow
        $this->assertDatabaseHas('noshow_logs', [
            'booking_room_id' => $bookingRoom->id,
        ]);
    }

    public function test_row_415_480_night_audit_splits_child_breakfast_without_surcharge_from_room_charge()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        Room::updateOrCreate(['room_number' => '310'], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '3', 'room_status_code' => 'occupied_ready']);
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 180000]);
        $booking = Booking::create([
            'booking_name' => 'KHACH 415', 'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $bookingRoom = BookingRoom::create([
            'id' => 'G4150001', 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => '310',
            'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 2000000, 'adults' => 3, 'breakfast' => 1, 'children_qty' => 2,
        ]);
        // Trẻ 1: ăn sáng KHÔNG phụ phí 100k -> tách từ tiền phòng.
        $free = \App\Models\BookingChild::create(['id' => 'BC4151', 'booking_id' => $booking->id, 'booking_room_id' => $bookingRoom->id, 'full_name' => 'Tre 1', 'age_group' => 'child', 'child_status' => 1]);
        \App\Models\BookingChildBreakfastDetail::create(['booking_child_id' => $free->id, 'service_date' => $sysDateStr, 'breakfast' => true, 'is_free' => false, 'is_extra_charge' => false, 'is_room' => true, 'amount' => 100000]);
        // Trẻ 2: có phụ phí -> đi bill phụ thu riêng, KHÔNG tách từ tiền phòng.
        $surcharge = \App\Models\BookingChild::create(['id' => 'BC4152', 'booking_id' => $booking->id, 'booking_room_id' => $bookingRoom->id, 'full_name' => 'Tre 2', 'age_group' => 'child', 'child_status' => 1]);
        \App\Models\BookingChildBreakfastDetail::create(['booking_child_id' => $surcharge->id, 'service_date' => $sysDateStr, 'breakfast' => true, 'is_free' => false, 'is_extra_charge' => true, 'is_room' => true, 'amount' => 90000]);

        $this->actingAs($this->user)->postJson('/api/night-audit/run', ['occupied_to_dirty' => false, 'empty_to_inspect' => false])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'RM')->firstOrFail();
        $bf = ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('ServiceId', 'BF')->firstOrFail();
        // 3 người lớn x 180k + 1 trẻ không phụ phí 100k = 640k (trước đây chỉ tách 540k).
        $this->assertEquals(640000, (float) $bf->Amount);
        $this->assertEquals(4, (int) $bf->Quantity);
        $minus = ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('ServiceId', 'RM')->where('Amount', '<', 0)->firstOrFail();
        $this->assertEquals(-640000, (float) $minus->Amount);
        $this->assertEquals(640000, (float) RoomNightBill::where('bill_id', $bill->Ma)->value('breakfast_amount'));
    }

    public function test_row_415_child_breakfast_is_not_split_when_a_separate_setup_service_row_exists()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        Room::updateOrCreate(['room_number' => '312'], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '3', 'room_status_code' => 'occupied_ready']);
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 180000]);
        $department = Department::where('code', 'FO')->firstOrFail();
        // Dịch vụ danh mục "Ăn sáng trẻ em" mã BD nhưng thông số trỏ sang mã khác (ZZ): chế độ bill riêng theo booking_room_services.
        HotelService::updateOrCreate(['code' => 'BD'], ['name' => 'Phụ thu ăn sáng trẻ em', 'price' => 90000, 'department_id' => $department->id]);
        HotelConfig::updateOrCreate(['name' => 'Booking_BFChildSetServiceId'], ['value' => 'ZZ']);

        $makeRoom = function (string $id, string $number) use ($sysDateStr) {
            $booking = Booking::create([
                'booking_name' => 'KHACH ' . $id, 'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
                'num_of_days' => 2, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
            ]);
            Room::updateOrCreate(['room_number' => $number], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '3', 'room_status_code' => 'occupied_ready']);
            $room = BookingRoom::create([
                'id' => $id, 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => $number,
                'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
                'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 2000000, 'adults' => 3, 'breakfast' => 1, 'children_qty' => 1,
            ]);
            $child = \App\Models\BookingChild::create(['id' => 'BC' . substr($id, -4), 'booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Tre', 'age_group' => 'child', 'child_status' => 1]);
            \App\Models\BookingChildBreakfastDetail::create(['booking_child_id' => $child->id, 'service_date' => $sysDateStr, 'breakfast' => true, 'is_free' => false, 'is_extra_charge' => false, 'is_room' => true, 'amount' => 100000]);

            return $room;
        };
        $withSetupRow = $makeRoom('G4151001', '312');
        $withoutSetupRow = $makeRoom('G4151002', '313');
        BookingRoomService::create([
            'booking_room_id' => $withSetupRow->id, 'service_code' => 'ZZ', 'service_name' => 'Ăn sáng trẻ em', 'service_date' => $sysDateStr,
            'quantity' => 1, 'rate' => 100000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 0,
        ]);

        $this->actingAs($this->user)->postJson('/api/night-audit/run', ['occupied_to_dirty' => false, 'empty_to_inspect' => false])->assertSuccessful();

        $breakfastOf = fn ($room) => (float) ServiceBillDetail::whereIn('BillServiceId', ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->pluck('Ma'))
            ->where('ServiceId', 'BF')->value('Amount');
        // Có dòng ở booking_room_services: về bill phòng theo bảng đó, KHÔNG tách ăn sáng trẻ từ tiền phòng (chỉ 3 người lớn).
        $this->assertEquals(540000, $breakfastOf($withSetupRow));
        // Không có dòng và không phụ phí: tách từ tiền phòng (3 người lớn + trẻ).
        $this->assertEquals(640000, $breakfastOf($withoutSetupRow));
    }

    /**
     * Dòng 540 (note 22/11): tiền phòng của phòng late check-in có charge mô tả "Dịch vụ phòng nghỉ noshow 102"
     * (tên dịch vụ + noshow + số phòng), cả trên bill lẫn chi tiết bill.
     */
    public function test_row_540_late_check_in_charge_description_is_service_name_noshow_room_number()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        Room::updateOrCreate(['room_number' => '112'], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '1', 'room_status_code' => 'vacant_ready']);
        $booking = Booking::create([
            'booking_name' => 'KHACH 540', 'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $bookingRoom = BookingRoom::create([
            'id' => 'G5400001', 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => '112',
            'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 500000, 'adults' => 2,
        ]);

        $this->actingAs($this->user)->postJson('/api/night-audit/late-check-in', [
            'booking_room_id' => $bookingRoom->id, 'charge_option' => 'room_only', 'reason' => 'Late checkin 540',
        ])->assertSuccessful();

        $expected = HotelService::where('code', 'RM')->firstOrFail()->name . ' noshow 112';
        $bill = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'RM')->firstOrFail();
        $this->assertSame($expected, $bill->DescriptionServive);
        $detail = ServiceBillDetail::where('BillServiceId', $bill->Ma)->orderBy('Ma')->firstOrFail();
        $this->assertSame($expected, $detail->DescriptionServive);
    }

    /**
     * Dòng 540 (note 22/11): màn hình Sang ngày không tính đăng ký có tình trạng không ảnh hưởng phòng (is_availability=0).
     */
    public function test_row_540_night_audit_status_excludes_registration_status_without_availability()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        \Illuminate\Support\Facades\DB::table('booking_statuses')->insertOrIgnore([['id' => 29, 'name' => 'Waiting']]);
        RegistrationStatus::updateOrCreate(['booking_status_id' => 29], ['name' => 'Waiting', 'is_availability' => false, 'bk_definite' => 1]);
        $make = function (string $id, string $name, ?int $statusId) use ($sysDateStr) {
            $booking = Booking::create([
                'booking_name' => $name, 'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDay()->toDateString(),
                'num_of_days' => 1, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => $statusId,
            ]);

            return BookingRoom::create([
                'id' => $id, 'booking_id' => $booking->id, 'room_class_id' => 1, 'arrival_date' => $sysDateStr,
                'departure_date' => Carbon::parse($sysDateStr)->addDay()->toDateString(), 'status' => BookingRoom::STATUS_BOOKED, 'rate' => 500000,
            ]);
        };
        $make('G5400101', 'WAITING 540', 29);
        $kept = $make('G5400102', 'GUARANTEED 540', 1);

        $data = $this->actingAs($this->user)->getJson('/api/night-audit/check-status')->assertOk()->json('data');

        $this->assertSame([$kept->id], collect($data['pending_checkins'])->pluck('id')->all());
        $this->assertSame(1, $data['pending_checkins_count']);
    }

    public function test_row_416_night_audit_room_charge_details_use_service_descriptions()
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        Room::updateOrCreate(['room_number' => '309'], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '3', 'room_status_code' => 'occupied_ready']);
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 100000]);
        $booking = Booking::create([
            'booking_name' => 'KHACH 416', 'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $bookingRoom = BookingRoom::create([
            'id' => 'G4160001', 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => '309',
            'arrival_date' => $sysDateStr, 'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 600000, 'adults' => 2, 'breakfast' => 1,
        ]);
        $roomDescription = HotelService::where('code', 'RM')->firstOrFail()->billDescription('309', 'FO');
        $breakfastDescription = HotelService::where('code', 'BF')->firstOrFail()->billDescription('309', 'FO');

        $this->actingAs($this->user)->postJson('/api/night-audit/run', ['occupied_to_dirty' => false, 'empty_to_inspect' => false])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'RM')->firstOrFail();
        $details = ServiceBillDetail::where('BillServiceId', $bill->Ma)->orderBy('Ma')->get();
        $this->assertCount(3, $details);
        // RM: giống mô tả dịch vụ (vd "Dịch vụ phòng nghỉ - Phòng 309"), không dùng lý do "Tự động post tiền phòng - Sang ngày".
        $this->assertSame($roomDescription, $details[0]->DescriptionServive);
        // BF: mô tả dịch vụ ăn sáng + số phòng.
        $this->assertSame('BF', $details[1]->ServiceId);
        $this->assertSame($breakfastDescription, $details[1]->DescriptionServive);
        // RM âm: cùng mô tả với dòng BF.
        $this->assertLessThan(0, (float) $details[2]->Amount);
        $this->assertSame($breakfastDescription, $details[2]->DescriptionServive);
    }

    /**
     * Test Sang ngày chính thức
     */
    public function test_run_night_audit_rolls_date_and_posts_charge()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        // Tạo phòng vật lý
        $room = Room::updateOrCreate(
            ['room_number' => '103'],
            [
                'room_class_id' => 1,
                'room_form_id' => 1,
                'floor' => '1',
                'room_status_code' => 'occupied_ready',
            ]
        );

        // Tạo booking in-house
        $booking = Booking::create([
            'booking_name' => 'NGUYEN VAN A',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        $bookingRoom = BookingRoom::create([
            'id' => 'G1000004',
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'room_number' => '103',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_CHECKED_IN, // In house
            'rate' => 600000,
        ]);
        $booking->update(['is_master_room_rate' => true]);
        // Dòng 543 (note 01/12): bill tự động chuyển về master, Guest = tên khách phát sinh của mã phòng thuê 1.
        $roomGuest = Guest::create(['full_name' => 'TRAN THI KHACH 103']);
        BookingRoomGuest::create(['booking_room_id' => $bookingRoom->id, 'guest_id' => $roomGuest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);

        $department = Department::where('code', 'FO')->firstOrFail();
        HotelService::where('code', 'RM')->update([
            'service_charge' => 5, 'special_tax' => 1, 'tax' => 8,
        ]);
        HotelService::where('code', 'BF')->update([
            'service_charge' => 3, 'special_tax' => 2, 'tax' => 10,
        ]);
        $childBreakfast = HotelService::updateOrCreate(
            ['code' => 'BD'],
            [
                'name' => 'Phụ thu ăn sáng trẻ em', 'price' => 90000,
                'service_charge' => 4, 'special_tax' => 2, 'tax' => 9,
                'department_id' => $department->id,
            ]
        );
        $department->hotelServices()->syncWithoutDetaching([
            $childBreakfast->id => ['description' => 'Phụ thu ăn sáng trẻ em'],
        ]);
        HotelConfig::updateOrCreate(
            ['name' => 'Booking_BFChildSetServiceId'],
            ['value' => 'BD']
        );
        $setupService = BookingRoomService::create([
            'booking_room_id' => $bookingRoom->id,
            'service_code' => 'BD',
            'service_name' => 'Phụ thu ăn sáng trẻ em',
            'service_date' => $sysDateStr,
            'quantity' => 1,
            'rate' => 90000,
            'folio' => 1,
            'is_room' => 1,
            'is_posted' => 0,
            'note' => 'Phụ thu ăn sáng trẻ em: Child 1',
        ]);

        // Chạy sang ngày
        $response = $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => true,
            'empty_to_inspect' => true
        ]);

        $response->assertSuccessful();

        // Verify ngày hệ thống mới
        $newRoll = SystemDateRoll::latest('id')->first();
        $nextDateStr = Carbon::parse($sysDateStr)->addDay()->toDateString();
        $this->assertEquals($nextDateStr, Carbon::parse($newRoll->system_date)->toDateString());

        // Verify tiền phòng đã post
        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $bookingRoom->id,
            'Guest' => 'TRAN THI KHACH 103',
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => null,
            'ServiceId' => 'RM',
            'Amount' => 600000,
            'ServiceCharge' => 5,
            'SpecialTax' => 1,
            'Tax' => 8,
        ]);
        $roomBill = ServiceBill::where('RentalRoomId1', $bookingRoom->id)->where('ServiceId', 'RM')->firstOrFail();
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $roomBill->Ma, 'ServiceId' => 'RM',
            'ServiceCharge' => 5, 'SpecialTax' => 1, 'Tax' => 8,
        ]);

        $setupService->refresh();
        $this->assertDatabaseHas('service_bills', [
            'Ma' => $setupService->service_bill_id,
            'ServiceId' => 'BD',
            'DescriptionServive' => 'Phụ thu ăn sáng trẻ em - Child 1',
            'ServiceCharge' => 4,
            'SpecialTax' => 2,
            'Tax' => 9,
        ]);
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $setupService->service_bill_id,
            'ServiceId' => 'BD',
            'DescriptionServive' => 'Phụ thu ăn sáng trẻ em - Child 1',
            'ServiceCharge' => 4,
            'SpecialTax' => 2,
            'Tax' => 9,
        ]);

        // Verify room status changed to occupied_dirty (12)
        $this->assertEquals('occupied_dirty', Room::where('room_number', '103')->first()->room_status_code);
    }

    /**
     * Row 371: the nightly RM rate set up in booking_room_services is what the
     * night audit charges, including a 0 VND night, not the room rate.
     */
    public function test_run_night_audit_charges_rate_set_in_room_services_including_zero(): void
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $nextDateStr = Carbon::parse($sysDateStr)->addDay()->toDateString();
        $departure = Carbon::parse($sysDateStr)->addDays(3)->toDateString();

        $makeRoom = function (string $id, string $number, float $roomRate, ?float $nightRate, ?string $rateCode = null, float $basePrice = 0) use ($sysDateStr, $departure) {
            Room::updateOrCreate(['room_number' => $number], [
                'room_class_id' => 1, 'room_form_id' => 1, 'floor' => '1', 'room_status_code' => 'occupied_ready',
            ]);
            $booking = Booking::create([
                'booking_name' => 'Row 371 ' . $id, 'arrival_date' => $sysDateStr, 'departure_date' => $departure,
                'num_of_days' => 3, 'booking_date' => $sysDateStr, 'created_by' => 'admin', 'registration_status_id' => 1,
            ]);
            $room = BookingRoom::create([
                'id' => $id, 'booking_id' => $booking->id, 'room_class_id' => 1, 'room_number' => $number,
                'arrival_date' => $sysDateStr, 'departure_date' => $departure,
                'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => $roomRate,
                'rate_code' => $rateCode, 'base_price' => $basePrice,
            ]);
            if ($nightRate !== null) {
                BookingRoomService::create([
                    'booking_room_id' => $room->id, 'service_code' => 'RM', 'service_name' => 'Dịch vụ phòng nghỉ',
                    'service_date' => $sysDateStr, 'quantity' => 1, 'rate' => $nightRate,
                    'folio' => 1, 'is_room' => 1, 'is_posted' => 0,
                ]);
            }

            return $room;
        };

        $freeNight = $makeRoom('G3710001', '111', 540000, 0);                        // first night set to 0
        $discounted = $makeRoom('G3710002', '112', 540000, 300000);                  // night set below the room rate
        $plain = $makeRoom('G3710003', '113', 540000, null);                         // no nightly row: room rate
        $explicitZero = $makeRoom('G3710004', '114', 0, 0);                          // explicit 0 on both room and night: stays 0 (no StandardRate fallback)
        $focWithBase = $makeRoom('G3710005', '115', 0, null, 'FOC', 850000);         // FOC with base_price > 0: stays 0
        $focPrefix = $makeRoom('G3710006', '116', 540000, 540000, 'FOC_OWNER', 850000); // FOC* prefix: stays 0
        $huRoom = $makeRoom('G3710007', '117', 0, null, 'HU', 850000);               // HU with base_price > 0: stays 0

        $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => true, 'empty_to_inspect' => true,
        ])->assertSuccessful();

        $amount = fn (BookingRoom $room) => (float) ServiceBill::where('RentalRoomId1', $room->id)
            ->where('ServiceId', 'RM')->whereDate('Date', $sysDateStr)->value('Amount');

        $this->assertSame(0.0, $amount($freeNight));
        $this->assertSame(300000.0, $amount($discounted));
        $this->assertSame(540000.0, $amount($plain));
        // HKT feedback 22/12: explicit 0 VND rooms, FOC*, and HU* must NEVER fall back to base_price/StandardRate.
        $standardRate = (float) \App\Models\StandardRate::where('room_class_id', 1)->value('room_price');
        $this->assertGreaterThan(0, $standardRate);
        $this->assertSame(0.0, $amount($explicitZero));
        $this->assertSame(0.0, $amount($focWithBase));
        $this->assertSame(0.0, $amount($focPrefix));
        $this->assertSame(0.0, $amount($huRoom));
        $this->assertSame(1, ServiceBill::where('RentalRoomId1', $freeNight->id)->where('ServiceId', 'RM')->count());
        $this->assertSame($nextDateStr, Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString());
    }

    public function test_split_old_services_recalculates_breakfast_details_and_skips_vat_bill()
    {
        $systemDate = Carbon::parse(SystemDateRoll::latest('id')->value('system_date'))->startOfDay();
        $serviceDate = $systemDate->copy()->subDay();
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 100000]);
        // Không thuế phí để đơn giá chưa thuế = 100.000 (trường hợp có thuế phí xem test riêng).
        HotelService::where('code', 'BF')->update(['service_charge' => 0, 'special_tax' => 0, 'tax' => 0]);

        $booking = Booking::create([
            'booking_name' => 'Khách test tách dịch vụ', 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'num_of_days' => 2,
            'booking_date' => $serviceDate, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $room = BookingRoom::create([
            'id' => 'G1999001', 'booking_id' => $booking->id, 'room_class_id' => 1,
            'room_number' => '901', 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 600000, 'adults' => 3, 'breakfast' => true,
        ]);

        $bill = $this->makeRoomNightBill($booking, $room, $serviceDate, null);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 600000, 'Amount' => 600000]);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 450000, 'Amount' => 450000]);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -450000, 'Amount' => -450000]);

        // Mỗi bill một đêm riêng: 1 đêm chỉ có 1 bill tiền phòng (nhiều bill cùng đêm = bill đã chia folio).
        $vatBill = $this->makeRoomNightBill($booking, $room, $serviceDate->copy()->subDay(), 99);
        ServiceBillDetail::create(['BillServiceId' => $vatBill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 600000, 'Amount' => 600000]);
        ServiceBillDetail::create(['BillServiceId' => $vatBill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 450000, 'Amount' => 450000, 'VatNumber' => 'VAT-001']);
        ServiceBillDetail::create(['BillServiceId' => $vatBill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -450000, 'Amount' => -450000]);
        // Dữ liệu cũ không có SP3004 vẫn phải tách lại được từ SP3000/SP3001.
        $legacyBill = $this->makeRoomNightBill($booking, $room, $serviceDate->copy()->subDays(2), null, false);
        ServiceBillDetail::create(['BillServiceId' => $legacyBill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 600000, 'Amount' => 600000]);
        ServiceBillDetail::create(['BillServiceId' => $legacyBill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 450000, 'Amount' => 450000]);
        ServiceBillDetail::create(['BillServiceId' => $legacyBill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -450000, 'Amount' => -450000]);
        // Giá BF cũ 150k x 3 = 450k; sau điều chỉnh còn 100k và 2 người lớn.
        $room->update(['adults' => 2]);
        $postedDate = RoomNightBill::findOrFail($bill->Ma)->date->toDateString();

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => Carbon::parse($postedDate)->subDays(2)->toDateString(), 'to_date' => $postedDate,
        ]);
        $response->assertSuccessful()->assertJsonPath('data.updated', 2)->assertJsonPath('data.skipped_vat', 1);

        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'Amount' => 200000]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'OriginalRate' => 100000, 'Quantity' => 2]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 3, 'Amount' => -200000]);
        $this->assertDatabaseHas('room_night_bills', ['bill_id' => $bill->Ma, 'adult' => 2, 'breakfast_amount' => 200000]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $legacyBill->Ma, 'Ma' => 2, 'Amount' => 200000, 'OriginalRate' => 100000, 'Quantity' => 2]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $vatBill->Ma, 'Ma' => 2, 'Amount' => 450000, 'VatNumber' => 'VAT-001']);
    }

    private function addRow552Guests(BookingRoom $room, string $checkoutDate): void
    {
        $arrival = $room->arrival_date->toDateString();
        $a = Guest::create(['full_name' => 'Khach A 552']);
        $b = Guest::create(['full_name' => 'Khach B 552']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $a->id, 'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN, 'actual_arrival_date' => $arrival]);
        // Khách B check out sớm: số khách hiện tại của phòng chỉ còn 1.
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $b->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_arrival_date' => $arrival,
            'actual_checkout_date' => $checkoutDate, 'actual_checkout_time' => '10:00:00']);
    }

    public function test_row_552_split_old_services_counts_guests_who_stayed_that_night_not_current_guests()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999552', '952', 1);
        // Đêm của bill = $postedDate; khách B ở đủ đêm đó (check out sau đêm này) dù hiện phòng chỉ còn 1 khách.
        $this->addRow552Guests($room, Carbon::parse($postedDate)->addDay()->toDateString());

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful();

        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'Quantity' => 2, 'Amount' => 200000]);
        $this->assertDatabaseHas('room_night_bills', ['bill_id' => $bill->Ma, 'adult' => 2, 'breakfast_amount' => 200000]);
    }

    public function test_row_552_split_old_services_ignores_guest_who_already_left_before_that_night()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999553', '953', 1);
        // Khách B đã check out trong ngày của đêm này (không ở đêm đó) -> chỉ còn 1 khách.
        $this->addRow552Guests($room, $postedDate);

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful();

        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'Quantity' => 1, 'Amount' => 100000]);
    }

    public function test_row_552_split_old_services_counts_child_by_booking_room_children_stay()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999554', '954', 1);
        $stayed = \App\Models\BookingChild::create(['id' => 'BC5521', 'booking_id' => $room->booking_id, 'booking_room_id' => $room->id, 'full_name' => 'Tre o du dem', 'age_group' => 'child', 'child_status' => 1]);
        $left = \App\Models\BookingChild::create(['id' => 'BC5522', 'booking_id' => $room->booking_id, 'booking_room_id' => $room->id, 'full_name' => 'Tre da roi', 'age_group' => 'child', 'child_status' => 1]);
        foreach ([$stayed, $left] as $child) {
            \App\Models\BookingChildBreakfastDetail::create(['booking_child_id' => $child->id, 'service_date' => $postedDate, 'breakfast' => true, 'is_free' => false, 'is_extra_charge' => false, 'is_room' => true, 'amount' => 50000]);
        }
        // Trẻ 1 check out sau đêm này (vẫn tính); trẻ 2 đã check out trong ngày của đêm này (không tính).
        \App\Models\BookingRoomChild::updateOrCreate(['booking_child_id' => $stayed->id, 'booking_room_id' => $room->id], ['status' => 2, 'actual_arrival_date' => $room->arrival_date->toDateString(), 'actual_checkout_date' => Carbon::parse($postedDate)->addDay()->toDateString()]);
        \App\Models\BookingRoomChild::updateOrCreate(['booking_child_id' => $left->id, 'booking_room_id' => $room->id], ['status' => 2, 'actual_arrival_date' => $room->arrival_date->toDateString(), 'actual_checkout_date' => $postedDate]);

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful();

        // 1 người lớn x 100k + 1 trẻ ở đủ đêm 50k = 150k, 2 suất.
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'Quantity' => 2, 'Amount' => 150000]);
    }

    public function test_split_old_services_does_not_touch_cancelled_or_transferred_bills()
    {
        $systemDate = Carbon::parse(SystemDateRoll::latest('id')->value('system_date'))->startOfDay();
        $serviceDate = $systemDate->copy()->subDay();
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 100000]);

        $booking = Booking::create([
            'booking_name' => 'Khách test tách bill đã chuyển', 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'num_of_days' => 2,
            'booking_date' => $serviceDate, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $room = BookingRoom::create([
            'id' => 'G1999002', 'booking_id' => $booking->id, 'room_class_id' => 1,
            'room_number' => '902', 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 600000, 'adults' => 2, 'breakfast' => true,
        ]);

        // Bill gốc đã chuyển đi (Edit = 1, Status = 4): chi tiết phải giữ nguyên để triệt tiêu với dòng âm.
        $moved = $this->makeRoomNightBill($booking, $room, $serviceDate, null, false);
        $moved->update(['Edit' => 1, 'Status' => 4]);
        ServiceBillDetail::create(['BillServiceId' => $moved->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 600000, 'Amount' => 600000]);
        ServiceBillDetail::create(['BillServiceId' => $moved->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 150000, 'Amount' => 300000]);
        ServiceBillDetail::create(['BillServiceId' => $moved->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -300000, 'Amount' => -300000]);
        $postedDate = Carbon::parse($moved->Date)->toDateString();

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful()->assertJsonPath('data.updated', 0);

        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $moved->Ma, 'Ma' => 2, 'Amount' => 300000]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $moved->Ma, 'Ma' => 3, 'Amount' => -300000]);
    }

    public function test_split_old_services_keeps_posted_night_audit_snapshot()
    {
        $systemDate = Carbon::parse(SystemDateRoll::latest('id')->value('system_date'))->startOfDay();
        $serviceDate = $systemDate->copy()->subDay();
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 100000]);

        $booking = Booking::create([
            'booking_name' => 'Khách test giữ audit đêm cũ', 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'num_of_days' => 2,
            'booking_date' => $serviceDate, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $room = BookingRoom::create([
            'id' => 'G1999003', 'booking_id' => $booking->id, 'room_class_id' => 1,
            'room_number' => '903', 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 600000, 'adults' => 3, 'breakfast' => true,
        ]);
        $bill = $this->makeRoomNightBill($booking, $room, $serviceDate, null);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 650000, 'Amount' => 650000]);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 150000, 'Amount' => 450000]);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -450000, 'Amount' => -450000]);

        // Sau đêm đã audit: phòng đổi số phòng/giá; đêm cũ vẫn phải giữ phòng, giá lúc post.
        Room::updateOrCreate(['room_number' => '999'], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '9', 'room_status_code' => 'occupied_ready']);
        $room->update(['room_number' => '999', 'rate' => 900000]);
        $postedDate = RoomNightBill::findOrFail($bill->Ma)->date->toDateString();

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful()->assertJsonPath('data.updated', 1);

        $this->assertDatabaseHas('room_night_bills', [
            'bill_id' => $bill->Ma, 'room' => '903', 'room_type_id' => 1, 'rate' => 600000,
            'adult' => 3, 'breakfast' => 3, 'breakfast_amount' => 300000,
        ]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'Amount' => 300000]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $bill->Ma, 'Ma' => 1, 'Amount' => 650000]);
    }

    public function test_split_old_services_stores_breakfast_rate_before_tax_like_night_audit()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999004', '904', 2);
        HotelService::where('code', 'BF')->update(['service_charge' => 5, 'special_tax' => 0, 'tax' => 8]);

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful()->assertJsonPath('data.updated', 1);

        // 200.000 gồm 5% phí + 8% VAT -> chưa thuế phí 176.366,84 -> đơn giá 88.183,42/khách.
        $breakfast = ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('ServiceId', 'BF')->firstOrFail();
        $this->assertEqualsWithDelta(200000, (float) $breakfast->Amount, 0.001);
        $this->assertEqualsWithDelta(88183.42, (float) $breakfast->OriginalRate, 0.01);
        $this->assertEqualsWithDelta(2, (float) $breakfast->Quantity, 0.001);
    }

    public function test_split_old_services_skips_noshow_night_bills()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999005', '905', 2, false);
        $room->update(['status' => BookingRoom::STATUS_NOSHOW]);

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful()->assertJsonPath('data.updated', 0);

        $this->assertSame(0, ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('ServiceId', 'BF')->count());
        $this->assertSame(1, ServiceBillDetail::where('BillServiceId', $bill->Ma)->count());
    }

    public function test_split_old_services_skips_one_day_noshow_night()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999006', '906', 2, false);
        LateCheckin::create([
            'booking_room_id' => $room->id, 'late_checkin_date' => $postedDate . ' 00:00:00',
            'actual_arrival_date' => Carbon::parse($postedDate)->addDay()->toDateTimeString(),
            'late_checkin_time' => '23:00', 'reason' => 'NightAudit No Show One Day Charge Room', 'status' => 1, 'username' => 'admin', 'shift' => '1',
        ]);

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful()->assertJsonPath('data.updated', 0);

        $this->assertSame(0, ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('ServiceId', 'BF')->count());
    }

    public function test_split_old_services_counts_breakfast_once_for_master_bill_split_by_folio()
    {
        [$room, $bill, $postedDate] = $this->makeSplitScenario('G1999007', '907', 2);
        // Bill Master đã chia folio theo số tiền 400.000 / 200.000 (chi tiết chia theo tỷ lệ).
        $bill->update(['Amount' => 400000]);
        $part = $bill->replicate();
        $part->Amount = 200000; $part->Folio = '2';
        $part->save();
        ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', 1)->update(['Amount' => 400000]);
        ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', 2)->update(['Amount' => 200000]);
        ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', 3)->update(['Amount' => -200000]);
        ServiceBillDetail::create(['BillServiceId' => $part->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 600000, 'Amount' => 200000]);
        ServiceBillDetail::create(['BillServiceId' => $part->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 150000, 'Amount' => 100000]);
        ServiceBillDetail::create(['BillServiceId' => $part->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -100000, 'Amount' => -100000]);

        $this->actingAs($this->user)->postJson('/api/night-audit/split-old-services', [
            'from_date' => $postedDate, 'to_date' => $postedDate,
        ])->assertSuccessful()->assertJsonPath('data.updated', 2);

        // Đêm này ăn sáng 2 x 100.000 = 200.000, chia theo tỷ lệ tiền phòng 2/3 - 1/3; không nhân đôi.
        $breakfastTotal = (float) ServiceBillDetail::whereIn('BillServiceId', [$bill->Ma, $part->Ma])->where('ServiceId', 'BF')->sum('Amount');
        $this->assertEqualsWithDelta(200000, $breakfastTotal, 0.01);
        $this->assertEqualsWithDelta(-200000, (float) ServiceBillDetail::whereIn('BillServiceId', [$bill->Ma, $part->Ma])->where('ServiceId', 'RM')->where('Amount', '<', 0)->sum('Amount'), 0.01);
        $this->assertEqualsWithDelta(66666.67, (float) ServiceBillDetail::where('BillServiceId', $part->Ma)->where('ServiceId', 'BF')->value('Amount'), 0.01);
        $this->assertDatabaseHas('room_night_bills', ['bill_id' => $bill->Ma, 'breakfast_amount' => 200000, 'breakfast' => 2]);
    }

    /** Phòng có ăn sáng, bill đêm hôm trước đã post; trả về [room, bill, ngày post]. */
    private function makeSplitScenario(string $roomId, string $roomNumber, int $adults, bool $withBreakfastLines = true): array
    {
        $systemDate = Carbon::parse(SystemDateRoll::latest('id')->value('system_date'))->startOfDay();
        $serviceDate = $systemDate->copy()->subDay();
        HotelSetting::query()->firstOrFail()->update(['breakfast_adult_rate' => 100000]);
        HotelService::where('code', 'BF')->update(['service_charge' => 0, 'special_tax' => 0, 'tax' => 0]);
        Room::updateOrCreate(['room_number' => $roomNumber], ['room_class_id' => 1, 'room_form_id' => 1, 'floor' => '9', 'room_status_code' => 'occupied_ready']);

        $booking = Booking::create([
            'booking_name' => 'Khách test tách ' . $roomNumber, 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'num_of_days' => 2,
            'booking_date' => $serviceDate, 'created_by' => 'admin', 'registration_status_id' => 1,
        ]);
        $room = BookingRoom::create([
            'id' => $roomId, 'booking_id' => $booking->id, 'room_class_id' => 1,
            'room_number' => $roomNumber, 'arrival_date' => $serviceDate,
            'departure_date' => $systemDate->copy()->addDay(), 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 600000, 'adults' => $adults, 'breakfast' => true,
        ]);
        $bill = $this->makeRoomNightBill($booking, $room, $serviceDate, null);
        ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => 600000, 'Amount' => 600000]);
        if ($withBreakfastLines) {
            ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'OriginalRate' => 150000, 'Amount' => 300000]);
            ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'OriginalRate' => -300000, 'Amount' => -300000]);
        }

        return [$room, $bill, RoomNightBill::findOrFail($bill->Ma)->date->toDateString()];
    }

    private function makeRoomNightBill(Booking $booking, BookingRoom $room, Carbon $date, ?int $vatId, bool $createMetadata = true): ServiceBill
    {
        $bill = ServiceBill::create([
            'Date' => $date, 'OpenTime' => '12:00', 'Guest' => $booking->booking_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Quantity' => 1, 'Amount' => 600000,
            'Currency' => 'VND', 'Exchange' => 1, 'VatId' => $vatId, 'Folio' => '1',
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'RegisterID2' => $booking->id,
            'RentalRoomId2' => $room->id, 'Username' => 'admin', 'Status' => 1,
        ]);
        if ($createMetadata) RoomNightBill::create([
            'bill_id' => $bill->Ma, 'adult' => 3, 'is_room_night' => 1,
            'date' => $date->toDateString(), 'room' => $room->room_number, 'room_type_id' => $room->room_class_id,
            'breakfast' => 3, 'breakfast_amount' => 450000, 'rate' => 600000,
        ]);
        return $bill;
    }

    /**
     * Test Night Audit tạo đủ run record, 13 steps, và các snapshot SP7000, SP7001, SP7003, SP7005
     */
    public function test_night_audit_creates_run_and_all_13_steps_and_snapshots()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        Room::updateOrCreate(
            ['room_number' => '201'],
            [
                'room_class_id' => 1,
                'room_form_id' => 1,
                'floor' => '2',
                'room_status_code' => 'occupied_ready',
            ]
        );

        $booking = Booking::create([
            'booking_name' => 'KHACH DOAN CONG TY A',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'booking_date' => $sysDateStr,
            'created_by' => 'admin',
            'registration_status_id' => 1,
        ]);

        BookingRoom::create([
            'id' => 'G2000001',
            'booking_id' => $booking->id,
            'room_class_id' => 1,
            'room_number' => '201',
            'arrival_date' => $sysDateStr,
            'departure_date' => Carbon::parse($sysDateStr)->addDays(2)->toDateString(),
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 800000,
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => false,
            'empty_to_inspect'  => false,
        ]);

        $response->assertSuccessful();

        $run = NightAuditRun::whereDate('source_system_date', $sysDateStr)->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertEquals('succeeded', $run->status);

        // Kiểm tra đúng 13 bước trong Step log
        $steps = NightAuditRunStep::where('run_id', $run->id)->orderBy('step_order')->get();
        $this->assertCount(13, $steps);

        // SP7002 và SP7004 phải ở trạng thái skipped_unconfigured
        $sp7002Step = $steps->firstWhere('step_code', 'SNAPSHOT_SP7002');
        $this->assertNotNull($sp7002Step);
        $this->assertEquals('skipped_unconfigured', $sp7002Step->status);

        $sp7004Step = $steps->firstWhere('step_code', 'SNAPSHOT_SP7004');
        $this->assertNotNull($sp7004Step);
        $this->assertEquals('skipped_unconfigured', $sp7004Step->status);

        // Các bước còn lại phải succeeded
        $succeededSteps = $steps->where('status', 'succeeded');
        $this->assertCount(11, $succeededSteps);

        // Kiểm tra các bảng snapshot có dữ liệu
        $this->assertDatabaseHas('night_audit_agency_productivity_snapshots', [
            'night_audit_run_id' => $run->id,
        ]);
        $this->assertDatabaseHas('night_audit_company_occupancy_daily_snapshots', [
            'night_audit_run_id' => $run->id,
            'snapshot_date'      => $sysDateStr,
        ]);
        $this->assertDatabaseHas('night_audit_company_occupancy_snapshots', [
            'night_audit_run_id' => $run->id,
            'snapshot_date'      => $sysDateStr,
        ]);
        $this->assertDatabaseHas('night_audit_inhouse_snapshots', [
            'night_audit_run_id' => $run->id,
            'room'               => '201',
        ]);
        $this->assertDatabaseHas('night_audit_room_sales_forecast_snapshots', [
            'night_audit_run_id' => $run->id,
        ]);
        $this->assertDatabaseHas('night_audit_room_type_snapshots', [
            'night_audit_run_id' => $run->id,
        ]);
    }

    /**
     * Test Rollback toàn diện khi xảy ra lỗi giữa chừng trong transaction:
     * Bills không commit, ngày hệ thống không đổi, run status là failed.
     */
    public function test_night_audit_rolls_back_everything_on_failure_and_marks_run_failed()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        $initialRollCount = SystemDateRoll::count();

        // Mock service để gây lỗi cố ý tại bước SNAPSHOT_SP7005
        $mockService = \Mockery::mock(\App\Services\NightAuditSnapshotService::class)->makePartial();
        $mockService->shouldReceive('captureRoomType')
            ->once()
            ->andThrow(new \RuntimeException('Giả lập lỗi I/O CSDL khi tạo snapshot SP7005'));
        $this->app->instance(\App\Services\NightAuditSnapshotService::class, $mockService);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => false,
            'empty_to_inspect'  => false,
        ]);

        $response->assertStatus(500);

        // Run phải được ghi nhận trạng thái failed
        $failedRun = NightAuditRun::latest('id')->first();
        $this->assertNotNull($failedRun);
        $this->assertEquals('failed', $failedRun->status);
        $this->assertStringContainsString('Giả lập lỗi I/O', $failedRun->error_message);

        // Step SNAPSHOT_SP7005 phải đánh dấu failed
        $failedStep = NightAuditRunStep::where('run_id', $failedRun->id)
            ->where('step_code', 'SNAPSHOT_SP7005')
            ->first();
        $this->assertNotNull($failedStep);
        $this->assertEquals('failed', $failedStep->status);

        // Rollback: Số lượng system_date_rolls không bị tăng thêm
        $this->assertEquals($initialRollCount, SystemDateRoll::count());

        // Rollback: Không có snapshot nào bị commit dở dang
        $this->assertDatabaseMissing('night_audit_room_sales_forecast_snapshots', [
            'night_audit_run_id' => $failedRun->id,
        ]);
        $this->assertDatabaseMissing('night_audit_agency_productivity_snapshots', [
            'night_audit_run_id' => $failedRun->id,
        ]);
    }

    /**
     * Test Chống chạy đồng thời (Concurrency check - HTTP 409 Conflict)
     */
    public function test_night_audit_concurrency_blocks_simultaneous_run()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        // Giả lập một run đang chạy hợp lệ (mới bắt đầu 1 phút trước)
        NightAuditRun::create([
            'source_system_date' => $sysDateStr,
            'target_system_date' => Carbon::parse($sysDateStr)->addDay()->toDateString(),
            'actual_started_at'  => now()->subMinute(),
            'shift'              => 1,
            'username'           => 'other_user',
            'status'             => 'running',
            'idempotency_key'    => 'test_concurrency_token',
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => false,
            'empty_to_inspect'  => false,
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    /**
     * Test Chống chạy trùng (Idempotency - HTTP 409 khi ngày này đã sang ngày thành công)
     */
    public function test_night_audit_idempotency_prevents_duplicate_runs()
    {
        $latest = SystemDateRoll::latest('id')->first();
        $sysDateStr = Carbon::parse($latest->system_date)->toDateString();

        // Giả lập một run đã hoàn tất thành công cho ngày này
        NightAuditRun::create([
            'source_system_date' => $sysDateStr,
            'target_system_date' => Carbon::parse($sysDateStr)->addDay()->toDateString(),
            'actual_started_at'  => now()->subHour(),
            'actual_finished_at' => now()->subMinutes(55),
            'shift'              => 1,
            'username'           => 'admin',
            'status'             => 'succeeded',
            'idempotency_key'    => 'test_idempotency_token',
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => false,
            'empty_to_inspect'  => false,
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    /**
     * Test Bảo mật PII trong Inhouse Snapshot (toSafeArray)
     */
    public function test_inhouse_snapshot_masks_pii_for_unauthorized_users()
    {
        $snapshot = new NightAuditInhouseSnapshot([
            'guest_name' => 'NGUYEN VAN TEST',
            'passport'   => 'B1234567',
            'phone'      => '0912345678',
            'email'      => 'test@example.com',
            'address'    => '123 Đường ABC, Hà Nội',
            'room'       => '301',
        ]);

        // 1. Không có quyền xem PII -> các trường nhạy cảm phải bị che bằng '***'
        $safeArray = $snapshot->toSafeArray(canViewPii: false);
        $this->assertEquals('***', $safeArray['passport']);
        $this->assertEquals('***', $safeArray['phone']);
        $this->assertEquals('***', $safeArray['email']);
        $this->assertEquals('***', $safeArray['address']);
        $this->assertEquals('301', $safeArray['room']); // Trường không nhạy cảm giữ nguyên

        // 2. Có quyền xem PII -> giữ nguyên giá trị gốc
        $fullArray = $snapshot->toSafeArray(canViewPii: true);
        $this->assertEquals('B1234567', $fullArray['passport']);
        $this->assertEquals('0912345678', $fullArray['phone']);
        $this->assertEquals('test@example.com', $fullArray['email']);
    }
}

