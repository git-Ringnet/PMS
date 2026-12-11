<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingChildBreakfastDetail;
use App\Models\BookingRoom;
use App\Models\BookingRoomService;
use App\Models\Guest;
use App\Models\Permission;
use App\Models\BookingRoomGuest;
use App\Models\Room;
use App\Models\RoomRateCode;
use App\Models\RoomRatePlan;
use App\Models\StandardRate;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\ServiceBill;
use App\Models\HotelConfig;
use App\Models\RegistrationStatus;
use App\Models\Role;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dòng 526: đổi giá/mã giá ở popup thông tin phòng, nâng hạng thì giá từng đêm phải theo. */
class Row526RateChangeNightsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected RoomClass $roomClass;
    protected Room $room101;
    protected Room $room102;
    protected Room $room103;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['username' => 'admin_test']);
        $moveRole = Role::firstOrCreate(
            ['code' => 'fo_manager'],
            ['name' => 'Trưởng lễ tân', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]
        );
        $movePermission = Permission::firstOrCreate(
            ['code' => 'fo.room.move'],
            ['name' => 'Chuyển phòng', 'module' => 'FO']
        );
        $moveRole->permissions()->syncWithoutDetaching([$movePermission->id]);
        $this->user->roles()->attach($moveRole->id);
        $this->actingAs($this->user);

        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
            ['id' => 100, 'name' => 'Chuyển phòng'],
        ]);

        SystemDateRoll::create([
            'system_date' => '2026-07-14 00:00:00',
            'actual_date' => '2026-07-14 00:00:00',
            'shift'       => '1',
            'username'    => 'admin_test',
        ]);

        $roomForm = RoomForm::create(['name' => 'Standard Form']);
        $this->roomClass = RoomClass::create([
            'code'      => 'STD',
            'name'      => 'Standard Class',
            'is_active' => true,
        ]);

        // 101 (Available / Ready)
        $this->room101 = Room::create([
            'room_number'   => '101',
            'room_class_id' => $this->roomClass->id,
            'room_form_id'  => $roomForm->id,
            'floor'         => 1,
            'status'        => 'available',
        ]);

        // 102 (Dirty)
        $this->room102 = Room::create([
            'room_number'   => '102',
            'room_class_id' => $this->roomClass->id,
            'room_form_id'  => $roomForm->id,
            'floor'         => 1,
            'status'        => 'dirty',
        ]);

        // 103 (Occupied)
        $this->room103 = Room::create([
            'room_number'   => '103',
            'room_class_id' => $this->roomClass->id,
            'room_form_id'  => $roomForm->id,
            'floor'         => 1,
            'status'        => 'occupied',
        ]);
    }

    /** Phòng 3 đêm 14-16/07, mỗi đêm đã lưu 900.000; mã ROH theo ngày: 14 TT 540k, 15 CT 750k, 16 TT. */
    private function makeStay(int $status): array
    {
        $form = RoomForm::firstOrFail();
        StandardRate::create(['room_class_id' => $this->roomClass->id, 'room_form_id' => $form->id, 'room_price' => 900000]);
        RoomRateCode::create(['Ma' => 'ROH', 'IsDaily' => true]);
        RoomRateCode::create(['Ma' => 'FIX', 'IsDaily' => false]);
        RoomRatePlan::create(['RateCode' => 'ROH', 'Code' => 'TT', 'Period' => ['TT_STD_Standard Form' => 540000]]);
        RoomRatePlan::create(['RateCode' => 'ROH', 'Code' => 'CT', 'Period' => ['CT_STD_Standard Form' => 750000]]);
        foreach (['2026-07-14' => 'TT', '2026-07-15' => 'CT', '2026-07-16' => 'TT'] as $date => $code) {
            DB::table('room_rate_daily_mappings')->insert(['RateCode' => 'ROH', 'Date' => $date, 'Code' => $code]);
        }
        foreach (['fo.room.move', 'fo.booking.edit', 'fo.guest.edit'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            Role::where('code', 'fo_manager')->first()->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $booking = Booking::create([
            'booking_name' => 'Khách 526', 'booking_date' => '2026-07-10', 'arrival_date' => '2026-07-14', 'departure_date' => '2026-07-17',
            'created_by' => 'admin_test', 'updated_by' => 'admin_test', 'status' => $status,
        ]);
        $room = BookingRoom::create([
            'booking_id' => $booking->id, 'room_number' => '101', 'room_class_id' => $this->roomClass->id,
            'arrival_date' => '2026-07-14', 'departure_date' => '2026-07-17', 'rate' => 900000, 'base_price' => 900000, 'status' => $status,
        ]);
        $guest = Guest::create(['full_name' => 'Khách 526']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true, 'status' => $status]);
        foreach (['2026-07-14', '2026-07-15', '2026-07-16'] as $date) {
            BookingRoomService::create([
                'booking_room_id' => $room->id, 'service_code' => 'RM', 'service_name' => 'RM', 'service_date' => $date,
                'quantity' => 1, 'rate' => 900000, 'is_posted' => 0,
            ]);
        }

        return [$booking, $room, $guest];
    }

    private function nights(BookingRoom $room): array
    {
        return BookingRoomService::where('booking_room_id', $room->id)->where('service_code', 'RM')->orderBy('service_date')
            ->pluck('rate')->map(fn ($rate) => (int) $rate)->all();
    }

    public function test_detail_popup_switching_to_daily_rate_code_prices_each_night(): void
    {
        [, $room, $guest] = $this->makeStay(BookingRoom::STATUS_CHECKED_IN);
        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", ['full_name' => 'Khách 526', 'rate' => 540000, 'rate_code' => 'ROH'])->assertSuccessful();

        $this->assertSame([540000, 750000, 540000], $this->nights($room));
        $this->assertSame('ROH', $room->fresh()->rate_code);
        $this->assertEquals(540000, $room->fresh()->rate);
    }

    public function test_detail_popup_switching_to_fixed_rate_code_still_uses_the_entered_rate(): void
    {
        [, $room, $guest] = $this->makeStay(BookingRoom::STATUS_CHECKED_IN);
        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}", ['full_name' => 'Khách 526', 'rate' => 600000, 'rate_code' => 'FIX'])->assertSuccessful();

        $this->assertSame([600000, 600000, 600000], $this->nights($room));
    }

    public function test_upgrade_with_new_price_saves_rate_code_and_every_night(): void
    {
        [$booking, $room] = $this->makeStay(BookingRoom::STATUS_BOOKED);
        $url = "/api/bookings/{$booking->id}/rooms/{$room->id}/upgrade";

        $this->patchJson($url, ['room_class_id' => $this->roomClass->id])->assertSuccessful();
        $this->assertSame([900000, 900000, 900000], $this->nights($room), 'Không đổi giá thì giữ giá cũ');

        $this->patchJson($url, ['room_class_id' => $this->roomClass->id, 'rate' => 1500000, 'rate_code' => 'FIX'])->assertSuccessful();
        $this->assertSame([1500000, 1500000, 1500000], $this->nights($room));
        $this->assertSame('FIX', $room->fresh()->rate_code);

        $this->patchJson($url, ['room_class_id' => $this->roomClass->id, 'rate' => 540000, 'rate_code' => 'ROH'])->assertSuccessful();
        $this->assertSame([540000, 750000, 540000], $this->nights($room));
        $this->assertSame('ROH', $room->fresh()->rate_code);
    }

    private function move(Booking $booking, BookingRoom $room, Guest $guest, array $data): BookingRoom
    {
        $this->room102->update(['status' => 'available', 'room_status_code' => 'vacant_ready', 'clean_status' => 'clean']);
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$room->id}/move", array_merge([
            'move_type' => 'available', 'target_room_number' => '102', 'reason' => 'Đổi phòng',
            'selected_guest_ids' => [$guest->id], 'is_change_rate' => true,
        ], $data))->assertSuccessful();

        return BookingRoom::where('room_number', '102')->firstOrFail();
    }

    public static function stayStatuses(): array
    {
        return ['đang ở' => [BookingRoom::STATUS_CHECKED_IN], 'đăng ký' => [BookingRoom::STATUS_BOOKED]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stayStatuses')]
    public function test_move_with_new_price_changes_every_night(int $status): void
    {
        $new = $this->move(...[...$this->makeStay($status), ['rate' => 600000, 'rate_code' => 'FIX']]);

        $this->assertSame([600000, 600000, 600000], $this->nights($new));
        $this->assertEquals(600000, $new->rate);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stayStatuses')]
    public function test_move_with_daily_rate_code_prices_each_night(int $status): void
    {
        $new = $this->move(...[...$this->makeStay($status), ['rate' => 540000, 'rate_code' => 'ROH']]);

        $this->assertSame([540000, 750000, 540000], $this->nights($new));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stayStatuses')]
    public function test_move_changing_only_extra_bed_keeps_each_night_price(int $status): void
    {
        [$booking, $room, $guest] = $this->makeStay($status);
        BookingRoomService::where('booking_room_id', $room->id)->whereDate('service_date', '2026-07-15')->update(['rate' => 1200000]);
        $new = $this->move($booking, $room, $guest, ['rate' => 900000, 'rate_code' => '', 'extra_bed_qty' => 1, 'extra_bed_rate' => 200000]);

        $this->assertSame([900000, 1200000, 900000], $this->nights($new));
    }

    public function test_move_keeps_posted_night(): void
    {
        [$booking, $room, $guest] = $this->makeStay(BookingRoom::STATUS_BOOKED);
        BookingRoomService::where('booking_room_id', $room->id)->whereDate('service_date', '2026-07-14')->update(['is_posted' => 1]);
        $new = $this->move($booking, $room, $guest, ['rate' => 600000]);

        $this->assertSame([900000, 600000, 600000], $this->nights($new));
    }

    public function test_merge_with_new_price_changes_nights_of_the_target_room(): void
    {
        [$booking, $room, $guest] = $this->makeStay(BookingRoom::STATUS_CHECKED_IN);
        $target = BookingRoom::create([
            'booking_id' => $booking->id, 'room_number' => '103', 'room_class_id' => $this->roomClass->id,
            'arrival_date' => '2026-07-14', 'departure_date' => '2026-07-16', 'rate' => 900000, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
        foreach (['2026-07-14', '2026-07-15'] as $date) {
            BookingRoomService::create(['booking_room_id' => $target->id, 'service_code' => 'RM', 'service_name' => 'RM', 'service_date' => $date, 'quantity' => 1, 'rate' => 900000, 'is_posted' => 0]);
        }
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$room->id}/move", [
            'move_type' => 'merge', 'target_room_number' => '103', 'reason' => 'Gộp phòng', 'selected_guest_ids' => [$guest->id],
            'is_change_rate' => true, 'rate' => 600000, 'confirm_exceed_capacity' => true,
        ])->assertSuccessful();

        $this->assertSame([600000, 600000], $this->nights($target));
    }
}
