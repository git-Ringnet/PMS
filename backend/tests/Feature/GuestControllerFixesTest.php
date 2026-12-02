<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingChildBreakfastDetail;
use App\Models\BookingRoom;
use App\Models\BookingRoomChild;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomService;
use App\Models\Guest;
use App\Models\HotelConfig;
use App\Models\Permission;
use App\Models\RegistrationStatus;
use App\Models\Role;
use App\Models\RoomClass;
use App\Models\RoomRateCode;
use App\Models\SystemDateRoll;
use App\Models\User;
use App\Services\BookingRoomStayChargeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestControllerFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private RoomClass $roomClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\BookingStatusSeeder::class);
        $this->user = User::factory()->create(['username' => 'guest_fixes_test']);
        $role = Role::create([
            'code' => 'guest_fixes_test',
            'name' => 'Guest fixes test',
            'level' => 3,
            'department_scope' => 'FO',
            'is_active' => true,
        ]);
        $permission = Permission::firstOrCreate(
            ['code' => 'fo.booking.edit'],
            ['name' => 'Booking edit', 'module' => 'FO']
        );
        $role->permissions()->attach($permission->id);
        $this->user->roles()->attach($role->id);
        $this->actingAs($this->user);

        SystemDateRoll::create([
            'system_date' => '2026-08-09 00:00:00',
            'actual_date' => '2026-08-09 00:00:00',
            'shift' => '1',
            'username' => $this->user->username,
        ]);

        // The booking column stores the SP1311 business code after cutover.
        RegistrationStatus::create([
            'id' => 1,
            'booking_status_id' => 1,
            'name' => 'Guaranteed',
            'is_availability' => true,
        ]);

        $this->roomClass = RoomClass::create([
            'code' => 'GST',
            'name' => 'Guest test room',
            'is_active' => true,
        ]);
    }

    /**
     * Dòng 538: thêm khách / trẻ em vào phòng đang ở lấy ngày hệ thống (không phải ngày thực tế của máy) và có giờ đến.
     */
    private function inhouseRoomForRow538(): BookingRoom
    {
        $booking = Booking::create([
            'booking_name' => 'ROW538', 'booking_date' => '2026-08-07', 'arrival_date' => '2026-08-07',
            'departure_date' => '2026-08-12', 'num_of_days' => 5, 'status' => Booking::STATUS_CHECKIN,
            'registration_status_id' => 1, 'created_by' => 'test',
        ]);

        return BookingRoom::create([
            'booking_id' => $booking->id, 'room_class_id' => $this->roomClass->id,
            'arrival_date' => '2026-08-07', 'departure_date' => '2026-08-12', 'actual_arrival_date' => '2026-08-07',
            'rate' => 500000, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
    }

    public function test_row_538_adult_added_to_inhouse_room_gets_system_date_and_arrival_time(): void
    {
        $room = $this->inhouseRoomForRow538();

        $this->postJson("/api/booking-rooms/{$room->id}/guests", ['full_name' => 'Khach them 538'])->assertSuccessful();

        $pivot = BookingRoomGuest::where('booking_room_id', $room->id)->firstOrFail();
        $this->assertSame('2026-08-09', substr((string) $pivot->actual_arrival_date, 0, 10));
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}:\d{2}$/', (string) $pivot->actual_arrival_time);
    }

    public function test_row_538_child_added_to_inhouse_room_gets_system_date_and_arrival_time(): void
    {
        $room = $this->inhouseRoomForRow538();

        $this->postJson("/api/bookings/{$room->booking_id}/children", [
            'booking_room_id' => $room->id, 'full_name' => 'Tre them 538', 'age_group' => 'child',
        ])->assertSuccessful();

        $assignment = BookingRoomChild::where('booking_room_id', $room->id)->firstOrFail();
        $this->assertSame('2026-08-09', substr((string) $assignment->actual_arrival_date, 0, 10));
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}:\d{2}$/', (string) $assignment->actual_arrival_time);
    }

    public function test_row_538_adult_added_to_booked_room_keeps_room_arrival_date(): void
    {
        $room = $this->inhouseRoomForRow538();
        $room->update(['status' => BookingRoom::STATUS_BOOKED, 'actual_arrival_date' => null]);

        $this->postJson("/api/booking-rooms/{$room->id}/guests", ['full_name' => 'Khach phong dat'])->assertSuccessful();

        $pivot = BookingRoomGuest::where('booking_room_id', $room->id)->firstOrFail();
        $this->assertSame('2026-08-07', substr((string) $pivot->actual_arrival_date, 0, 10));
    }

    public function test_guest_screen_whitelists_history_but_init_only_creates_current_guests(): void
    {
        $booking = $this->makeBooking();
        $rooms = [];
        foreach ([
            BookingRoom::STATUS_BOOKED,
            BookingRoom::STATUS_CHECKED_IN,
            BookingRoom::STATUS_CHECKED_OUT,
            BookingRoom::STATUS_CANCELLED,
            BookingRoom::STATUS_NOSHOW,
            BookingRoom::STATUS_MOVED,
        ] as $index => $status) {
            $rooms[$status] = $this->makeRoom($booking, "G-GUEST-{$index}", $status);
        }

        $movedChild = BookingChild::create([
            'booking_id' => $booking->id,
            'booking_room_id' => $rooms[BookingRoom::STATUS_MOVED]->id,
            'full_name' => 'Moved child',
            'age_group' => 'child',
            'child_status' => 0,
        ]);
        BookingRoomChild::where('booking_child_id', $movedChild->id)
            ->where('booking_room_id', $rooms[BookingRoom::STATUS_MOVED]->id)
            ->update(['status' => BookingRoom::STATUS_MOVED]);
        BookingRoomChild::create([
            'booking_child_id' => $movedChild->id,
            'booking_room_id' => $rooms[BookingRoom::STATUS_BOOKED]->id,
            'status' => 1,
        ]);

        $response = $this->getJson("/api/bookings/{$booking->id}/guests")
            ->assertSuccessful();
        $roomIds = collect($response->json('data'))->pluck('booking_room_id')->all();
        $this->assertSame([
            $rooms[BookingRoom::STATUS_BOOKED]->id,
            $rooms[BookingRoom::STATUS_CHECKED_IN]->id,
            $rooms[BookingRoom::STATUS_CHECKED_OUT]->id,
            $rooms[BookingRoom::STATUS_NOSHOW]->id,
        ], $roomIds);

        $this->postJson("/api/bookings/{$booking->id}/init-guests")
            ->assertSuccessful();

        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $rooms[BookingRoom::STATUS_BOOKED]->id)->count());
        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $rooms[BookingRoom::STATUS_CHECKED_IN]->id)->count());
        $this->assertSame(0, BookingRoomGuest::where('booking_room_id', $rooms[BookingRoom::STATUS_CHECKED_OUT]->id)->count());
        $this->assertSame(0, BookingRoomGuest::where('booking_room_id', $rooms[BookingRoom::STATUS_NOSHOW]->id)->count());
        $this->assertSame(0, BookingRoomGuest::where('booking_room_id', $rooms[BookingRoom::STATUS_CANCELLED]->id)->count());
        $this->assertSame(0, BookingRoomGuest::where('booking_room_id', $rooms[BookingRoom::STATUS_MOVED]->id)->count());

        $this->getJson("/api/bookings/{$booking->id}/children?booking_room_id={$rooms[BookingRoom::STATUS_BOOKED]->id}")
            ->assertSuccessful()
            ->assertJsonPath('data.0.id', $movedChild->id);
    }

    public function test_guest_date_edit_removes_only_stale_unposted_rm_and_keeps_manual_and_posted_money(): void
    {
        $booking = $this->makeBooking();
        RoomRateCode::create(['Ma' => 'BAR', 'Description' => 'Bar test rate']);
        $room = $this->makeRoom($booking, 'G-GUEST-STAY', BookingRoom::STATUS_BOOKED, [
            'arrival_date' => '2026-08-09',
            'departure_date' => '2026-08-12',
            'rate' => 500000,
            'rate_code' => 'BAR',
        ]);
        $guest = Guest::create(['full_name' => 'Original guest']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id,
            'guest_id' => $guest->id,
            'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_ACTIVE,
        ]);

        $posted = $this->makeRoomService($room, '2026-08-09', 111000, true);
        $surviving = $this->makeRoomService($room, '2026-08-10', 222000, false);
        $stale = $this->makeRoomService($room, '2026-08-11', 333000, false);
        $outside = $this->makeRoomService($room, '2026-08-12', 444000, false);
        $manual = BookingRoomService::create([
            'booking_room_id' => $room->id,
            'service_code' => 'SPA',
            'service_name' => 'Manual service',
            'service_date' => '2026-08-12',
            'quantity' => 1,
            'rate' => 99000,
            'is_posted' => 0,
        ]);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'Updated guest',
            'departure_date' => '2026-08-11',
            // The detail screen sends these unchanged values on a date-only edit.
            'rate' => '500000.00',
            'rate_code' => 'BAR',
        ])->assertSuccessful();

        $this->assertSame('2026-08-11', $room->fresh()->departure_date->toDateString());
        $this->assertSame(222000.0, (float) $surviving->fresh()->rate);
        $this->assertSame(111000.0, (float) $posted->fresh()->rate);
        $this->assertNotNull(BookingRoomService::withTrashed()->find($stale->id)->deleted_at);
        $this->assertNotNull(BookingRoomService::withTrashed()->find($outside->id)->deleted_at);
        $this->assertSame(99000.0, (float) $manual->fresh()->rate);

        $historicalRoom = $this->makeRoom($booking, 'G-GUEST-HISTORY', BookingRoom::STATUS_CHECKED_OUT, [
            'departure_date' => '2026-08-11',
        ]);
        $historicalCharge = $this->makeRoomService($historicalRoom, '2026-08-12', 555000, false);
        app(BookingRoomStayChargeService::class)->synchronize($historicalRoom->fresh());
        $this->assertNull($historicalCharge->fresh()->deleted_at);
    }

    public function test_breakfast_amount_updates_detail_without_rewriting_booking_services(): void
    {
        HotelConfig::updateOrCreate(
            ['name' => 'Booking_BFChildSetServiceId'],
            ['value' => 'BD']
        );
        $booking = $this->makeBooking();
        $room = $this->makeRoom($booking, 'G-GUEST-BF', BookingRoom::STATUS_CHECKED_IN, [
            'arrival_date' => '2026-08-09',
            'departure_date' => '2026-08-11',
        ]);
        $child = BookingChild::create([
            'booking_id' => $booking->id,
            'booking_room_id' => $room->id,
            'full_name' => 'Breakfast child',
            'age_group' => 'child',
            'child_status' => 1,
        ]);
        $detail = BookingChildBreakfastDetail::create([
            'booking_child_id' => $child->id,
            'service_date' => '2026-08-09',
            'breakfast' => true,
            'is_free' => false,
            'is_extra_charge' => true,
            'is_room' => true,
            'amount' => 90000,
        ]);
        $postedDetail = BookingChildBreakfastDetail::create([
            'booking_child_id' => $child->id,
            'service_date' => '2026-08-10',
            'breakfast' => true,
            'is_free' => false,
            'is_extra_charge' => true,
            'is_room' => true,
            'amount' => 90000,
        ]);
        $note = 'Phụ thu ăn sáng trẻ em: Breakfast child';
        $projected = $this->makeBreakfastService($room, '2026-08-09', $note, 90000, false);
        $posted = $this->makeBreakfastService($room, '2026-08-10', $note, 90000, true);

        $this->getJson("/api/bookings/{$booking->id}/children")
            ->assertSuccessful()
            ->assertJsonPath('data.0.id', $child->id);

        $this->patchJson("/api/booking-children/{$child->id}/breakfast-details/{$detail->id}", [
            'amount' => 123456,
        ])->assertSuccessful();
        $this->assertSame(123456.0, (float) $detail->fresh()->amount);
        $this->assertSame(90000.0, (float) $projected->fresh()->rate);

        $this->patchJson("/api/booking-children/{$child->id}/breakfast-details/{$postedDetail->id}", [
            'amount' => 654321,
        ])->assertSuccessful();
        $this->assertSame(654321.0, (float) $postedDetail->fresh()->amount);
        $this->assertSame(90000.0, (float) $posted->fresh()->rate);
    }

    public function test_update_guest_updates_room_rate_breakfast_and_clears_rate_code(): void
    {
        $booking = $this->makeBooking();
        RoomRateCode::create(['Ma' => 'BAR', 'Description' => 'Bar test rate']);
        $room = $this->makeRoom($booking, 'G-GUEST-RATE-TEST', BookingRoom::STATUS_CHECKED_IN, [
            'arrival_date' => '2026-08-09',
            'departure_date' => '2026-08-11',
            'rate' => 650000,
            'rate_code' => 'BAR',
            'breakfast' => false,
            'extra_bed_qty' => 0,
        ]);
        $guest = Guest::create(['full_name' => 'Test Guest']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id,
            'guest_id' => $guest->id,
            'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_ACTIVE,
        ]);

        // 1. Update rate to 700k, extra_bed_qty = 1, breakfast = true, and keep rate_code BAR
        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'Test Guest',
            'rate' => 700000,
            'rate_code' => 'BAR',
            'breakfast' => true,
            'extra_bed_qty' => 1,
            'extra_bed_rate' => 200000,
        ])->assertSuccessful();

        $freshRoom = $room->fresh();
        $this->assertEquals(700000.0, (float) $freshRoom->rate);
        $this->assertEquals(700000.0, (float) $freshRoom->base_price);
        $this->assertTrue((bool) $freshRoom->breakfast);
        $this->assertEquals(1, $freshRoom->extra_bed_qty);

        // 2. Clear rate_code (empty string or null)
        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'Test Guest',
            'rate' => 700000,
            'rate_code' => '',
            'breakfast' => false,
            'extra_bed_qty' => 0,
        ])->assertSuccessful();

        $freshRoom = $room->fresh();
        $this->assertNull($freshRoom->rate_code);
        $this->assertEquals(700000.0, (float) $freshRoom->rate);
        $this->assertFalse((bool) $freshRoom->breakfast);
        $this->assertEquals(0, $freshRoom->extra_bed_qty);
    }

    private function makeBooking(array $attributes = []): Booking
    {
        return Booking::create(array_merge([
            'booking_name' => 'Guest fixes booking',
            'arrival_date' => '2026-08-09',
            'departure_date' => '2026-08-12',
            'num_of_days' => 3,
            'booking_date' => '2026-08-09',
            'created_by' => $this->user->username,
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => 1,
        ], $attributes));
    }

    private function row214InhouseRoom(): array
    {
        foreach (['fo.service.add', 'fo.service.edit', 'fo.service.view'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            Role::where('code', 'guest_fixes_test')->first()->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $department = \App\Models\Department::firstOrCreate(['code' => 'FO'], ['name' => 'Lễ tân']);
        \App\Models\HotelService::firstOrCreate(['code' => 'EB'], ['name' => 'Extra Bed', 'is_active' => true, 'price' => 200000, 'department_id' => $department->id]);
        RoomRateCode::firstOrCreate(['Ma' => 'BAR'], ['Description' => 'Bar test rate']);

        $booking = $this->makeBooking();
        $room = $this->makeRoom($booking, 'G-214', BookingRoom::STATUS_CHECKED_IN, [
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12', 'rate' => 650000, 'rate_code' => 'BAR',
            'breakfast' => true, 'extra_bed_qty' => 1, 'extra_bed_rate' => 200000,
        ]);
        $guest = Guest::create(['full_name' => 'WALKIN GUEST']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_ACTIVE]);
        foreach (['2026-08-09', '2026-08-10', '2026-08-11'] as $date) {
            BookingRoomService::create([
                'booking_room_id' => $room->id, 'service_code' => 'EB', 'service_name' => 'Extra Bed', 'service_date' => $date,
                'quantity' => 1, 'rate' => 200000, 'is_room' => 1, 'is_posted' => 0,
            ]);
        }

        return [$booking, $room, $guest];
    }

    /** Dòng 214: Thông tin đặt phòng -> Sửa giá 650k thành 700k, bỏ ăn sáng, xóa rate code -> lưu vào booking_rooms. */
    public function test_row_214_booking_detail_saves_rate_breakfast_and_clears_rate_code(): void
    {
        [, $room, $guest] = $this->row214InhouseRoom();

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'WALKIN GUEST', 'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
            'breakfast' => false, 'rate' => 700000, 'rate_code' => null, 'extra_bed_qty' => 1, 'extra_bed_rate' => 200000,
        ])->assertOk();

        $room->refresh();
        $this->assertEquals(700000, (float) $room->rate);
        $this->assertNull($room->rate_code);
        $this->assertFalse((bool) $room->breakfast);

        // Mở lại từ Sơ đồ phòng: dữ liệu phòng trả cho modal phải có ăn sáng (trước đây thiếu nên luôn hiện có ăn sáng)
        $mapRoom = new \App\Models\Room(['room_number' => '214']);
        $mapRoom->rate = (float) $room->rate;
        $mapRoom->breakfast = (bool) $room->breakfast;
        $payload = (new \App\Http\Resources\RoomResource($mapRoom))->toArray(request());
        $this->assertArrayHasKey('breakfast', $payload);
        $this->assertFalse($payload['breakfast']);
        $this->assertEquals(700000, (float) $payload['rate']);
    }

    /** Dòng 214 (note đỏ): Chi tiết thêm giường từng ngày - giá khác nhau / không kê giường phải lưu đúng từng ngày. */
    public function test_row_214_extra_bed_daily_detail_is_saved_per_day(): void
    {
        [$booking, $room] = $this->row214InhouseRoom();

        // Đúng thứ tự modal BookingDetailModal.onExtraBedSaved gọi API
        $this->putJson("/api/bookings/{$booking->id}/rooms/{$room->id}", ['extra_bed_qty' => 1, 'extra_bed_rate' => 300000])->assertSuccessful();
        foreach ([['2026-08-09', 1, 300000], ['2026-08-10', 1, 500000], ['2026-08-11', 0, 0]] as [$date, $qty, $rate]) {
            $this->postJson("/api/booking-rooms/{$room->id}/services", [
                'service_code' => 'EB', 'service_name' => 'Extra Bed', 'service_date' => $date, 'quantity' => $qty, 'rate' => $rate, 'is_room' => 1,
            ])->assertSuccessful();
        }

        $rows = BookingRoomService::where('booking_room_id', $room->id)->where('service_code', 'EB')
            ->orderBy('service_date')->get()
            ->map(fn ($s) => $s->service_date->toDateString().':'.(float) $s->quantity.'x'.(float) $s->rate)->all();
        $this->assertSame(['2026-08-09:1x300000', '2026-08-10:1x500000', '2026-08-11:0x0'], $rows);
    }

    public function test_row_214_reopening_room_map_and_services_returns_saved_values(): void
    {
        [$booking, $room, $guest] = $this->row214InhouseRoom();
        $form = \App\Models\RoomForm::create(['name' => 'Audit double']);
        \App\Models\Room::create([
            'room_number' => '214', 'room_class_id' => $room->room_class_id,
            'room_form_id' => $form->id,
            'floor' => 2, 'room_status_code' => 'occupied_dirty',
        ]);
        $room->update(['room_number' => '214']);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'WALKIN GUEST', 'rate' => 700000, 'rate_code' => null, 'breakfast' => false,
        ])->assertSuccessful();
        // SQLite retains Eloquent's midnight suffix in DATE fields; MySQL DATE stores YYYY-MM-DD.
        \Illuminate\Support\Facades\DB::table('booking_rooms')->where('id', $room->id)->update([
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
        ]);
        $map = $this->getJson('/api/rooms?date=2026-08-09')->assertSuccessful();
        $saved = collect($map->json('data'))->firstWhere('room_number', '214');
        $this->assertNotNull($saved);
        $this->assertEquals(700000, (float) $saved['rate']);
        $this->assertFalse($saved['breakfast']);
        $this->assertEmpty($saved['rate_code']);

        $this->putJson("/api/bookings/{$booking->id}/rooms/{$room->id}", [
            'extra_bed_qty' => 1, 'extra_bed_rate' => 300000,
        ])->assertSuccessful();
        foreach ([['2026-08-09', 1, 300000], ['2026-08-10', 1, 500000], ['2026-08-11', 0, 0]] as [$date, $qty, $rate]) {
            $this->postJson("/api/booking-rooms/{$room->id}/services", [
                'service_code' => 'EB', 'service_name' => 'Extra Bed', 'service_date' => $date,
                'quantity' => $qty, 'rate' => $rate, 'is_room' => 1,
            ])->assertSuccessful();
        }
        $services = $this->getJson("/api/booking-rooms/{$room->id}/services")->assertSuccessful();
        $nights = collect($services->json('data'))->where('service_code', 'EB')
            ->sortBy('service_date')->map(fn ($s) => \Carbon\Carbon::parse($s['service_date'])
                ->setTimezone(config('app.timezone'))->toDateString().':'.(float) $s['quantity'].'x'.(float) $s['rate'])->values()->all();
        $this->assertSame(['2026-08-09:1x300000', '2026-08-10:1x500000', '2026-08-11:0x0'], $nights);
    }

    private function makeRoom(Booking $booking, string $id, int $status, array $attributes = []): BookingRoom
    {
        return BookingRoom::create(array_merge([
            'id' => $id,
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'arrival_date' => '2026-08-09',
            'departure_date' => '2026-08-12',
            'adults' => 1,
            'status' => $status,
            'rate' => 500000,
        ], $attributes));
    }

    private function makeRoomService(BookingRoom $room, string $date, int $rate, bool $posted): BookingRoomService
    {
        return BookingRoomService::create([
            'booking_room_id' => $room->id,
            'service_code' => 'RM',
            'service_name' => 'Room charge',
            'service_date' => $date,
            'quantity' => 1,
            'rate' => $rate,
            'is_room' => 1,
            'is_posted' => $posted ? 1 : 0,
        ]);
    }

    private function makeBreakfastService(BookingRoom $room, string $date, string $note, int $rate, bool $posted): BookingRoomService
    {
        return BookingRoomService::create([
            'booking_room_id' => $room->id,
            'service_code' => 'BD',
            'service_name' => $note,
            'service_date' => $date,
            'quantity' => 1,
            'rate' => $rate,
            'note' => $note,
            'is_room' => 1,
            'is_posted' => $posted ? 1 : 0,
        ]);
    }

    /**
     * Row 397: "Thông tin phòng" price edit only updates booking_rooms.rate
     * and base_price; it never inserts or rewrites nightly room charges.
     */
    public function test_room_info_price_edit_does_not_touch_booking_room_services(): void
    {
        $booking = $this->makeBooking();
        $room = $this->makeRoom($booking, 'G-GUEST-397', BookingRoom::STATUS_BOOKED, [
            'arrival_date' => '2026-08-09',
            'departure_date' => '2026-08-12',
            'rate' => 500000,
        ]);
        $guest = Guest::create(['full_name' => 'Rate guest']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id,
            'guest_id' => $guest->id,
            'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_ACTIVE,
        ]);
        $customNight = $this->makeRoomService($room, '2026-08-10', 450000, false);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'Rate guest',
            'rate' => 800000,
        ])->assertSuccessful();

        $fresh = $room->fresh();
        $this->assertEquals(800000.0, (float) $fresh->rate);
        $this->assertEquals(800000.0, (float) $fresh->base_price);
        $this->assertSame(1, BookingRoomService::where('booking_room_id', $room->id)->count());
        $this->assertSame(450000.0, (float) $customNight->fresh()->rate);
    }

    public function test_room_info_update_saves_room_note_without_touching_booking_note(): void
    {
        $booking = $this->makeBooking(['note' => 'Original booking note']);
        $room = $this->makeRoom($booking, 'G-GUEST-NOTE', BookingRoom::STATUS_BOOKED, [
            'note' => 'Old room note',
        ]);
        $guest = Guest::create(['full_name' => 'Note guest']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id,
            'guest_id' => $guest->id,
            'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_ACTIVE,
        ]);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", [
            'full_name' => 'Note guest',
            'room_note' => 'Updated room note for room 101',
        ])->assertSuccessful();

        $this->assertSame('Updated room note for room 101', $room->fresh()->note);
        $this->assertSame('Original booking note', $booking->fresh()->note);
    }

    /**
     * Dòng 303: bấm sao để đổi khách chính trong phòng.
     */
    private function roomWithTwoAdultsForRow303(): array
    {
        $room = $this->inhouseRoomForRow538();
        $primary = Guest::create(['full_name' => 'Khach chinh 303']);
        $other = Guest::create(['full_name' => 'Khach phu 303']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $primary->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $other->id, 'is_primary' => false, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);

        return [$room, $primary, $other];
    }

    public function test_row_303_set_primary_guest_swaps_primary_in_room(): void
    {
        [$room, $primary, $other] = $this->roomWithTwoAdultsForRow303();

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$other->id}/primary")->assertSuccessful();

        $flags = BookingRoomGuest::where('booking_room_id', $room->id)->pluck('is_primary', 'guest_id');
        $this->assertTrue((bool) $flags[$other->id]);
        $this->assertFalse((bool) $flags[$primary->id]);
    }

    public function test_row_303_checked_out_or_unknown_guest_cannot_become_primary(): void
    {
        [$room, $primary, $other] = $this->roomWithTwoAdultsForRow303();
        BookingRoomGuest::where('booking_room_id', $room->id)->where('guest_id', $other->id)
            ->update(['status' => BookingRoomGuest::STATUS_CHECKED_OUT]);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$other->id}/primary")->assertStatus(422);
        $this->putJson("/api/booking-rooms/{$room->id}/guests/999999/primary")->assertStatus(404);

        $this->assertTrue((bool) BookingRoomGuest::where('booking_room_id', $room->id)->where('guest_id', $primary->id)->value('is_primary'));
    }

    // Dòng 556 (note 01/12): đổi khách chính thì bill đã post giữ nguyên chủ cũ, không nhân đôi sang khách mới.
    public function test_row_556_changing_primary_keeps_posted_services_and_bills_with_the_previous_primary(): void
    {
        [$room, $primary, $other] = $this->roomWithTwoAdultsForRow303();
        $bill = \App\Models\ServiceBill::create([
            'Date' => '2026-08-09 00:00:00', 'OpenTime' => '10:00', 'Guest' => $primary->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'TO', 'DescriptionServive' => 'Vé tham quan 105', 'Amount' => 200000,
            'RegisterId1' => $room->booking_id, 'RentalRoomId1' => $room->id, 'CustomerId1' => $primary->id,
            'RegisterID2' => $room->booking_id, 'RentalRoomId2' => $room->id, 'CustomerId2' => null,
            'Edit' => 0, 'Status' => 1, 'Username' => $this->user->username,
        ]);
        $posted = BookingRoomService::create([
            'booking_room_id' => $room->id, 'guest_id' => null, 'service_bill_id' => $bill->Ma, 'service_code' => 'TO',
            'service_date' => '2026-08-09', 'quantity' => 1, 'rate' => 200000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 1,
        ]);
        $planned = BookingRoomService::create([
            'booking_room_id' => $room->id, 'guest_id' => null, 'service_code' => 'TO',
            'service_date' => '2026-08-10', 'quantity' => 1, 'rate' => 200000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 0,
        ]);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$other->id}/primary")->assertSuccessful();

        $this->assertSame((string) $primary->id, (string) $posted->fresh()->guest_id, 'Dịch vụ đã post ở lại khách chính cũ');
        $this->assertSame((string) $primary->id, (string) $bill->fresh()->CustomerId2, 'Bill đã post ở lại khách chính cũ');
        $this->assertNull($planned->fresh()->guest_id, 'Dịch vụ dự kiến chưa post theo khách chính mới');
    }
}
