<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dòng 659: điều kiện lọc riêng cho tab Phòng / tab Khách của Tìm kiếm chung. */
class GeneralSearchRow659Test extends TestCase
{
    use RefreshDatabase;

    private int $classId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['username' => 'fo_user']));
        DB::table('booking_statuses')->insert([['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 3, 'name' => 'Cancelled'], ['id' => 4, 'name' => 'No Show']]);
        DB::table('system_date_rolls')->insert(['system_date' => '2026-09-03', 'actual_date' => '2026-09-03', 'shift' => '1', 'username' => 'fo_user', 'created_at' => now(), 'updated_at' => now()]);
        $this->classId = RoomClass::create(['code' => 'SUP', 'name' => 'Superior', 'is_active' => true])->id;
        $formId = RoomForm::create(['name' => 'Double'])->id;
        foreach (['201', '202', '301'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $formId, 'room_class_id' => $this->classId, 'floor' => (int) $number[0], 'status' => 'vacant_ready']);
        }
    }

    private function room(string $name, ?string $number, int $status = BookingRoom::STATUS_BOOKED): BookingRoom
    {
        $booking = Booking::create([
            'booking_name' => $name, 'booking_date' => '2026-09-01', 'arrival_date' => '2026-09-03', 'departure_date' => '2026-09-05',
            'status' => Booking::STATUS_RESERVATION, 'created_by' => 'fo_user',
        ]);

        return BookingRoom::create([
            'booking_id' => $booking->id, 'room_class_id' => $this->classId, 'room_number' => $number,
            'arrival_date' => '2026-09-03', 'departure_date' => '2026-09-05', 'rate' => 600000, 'adults' => 2, 'status' => $status,
        ]);
    }

    private function guest(BookingRoom $room, string $name, array $extra = []): Guest
    {
        $guest = Guest::create(array_merge(['full_name' => $name], $extra));
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true]);

        return $guest;
    }

    private function search(string $tab, array $query = [])
    {
        return $this->getJson('/api/general-search?' . http_build_query(['tab' => $tab, 'use_date' => 'false', 'per_page' => 200] + $query))->assertOk();
    }

    /** @return list<string> tên khách trên tab Khách */
    private function guestNames(array $query = []): array
    {
        return collect($this->search('guest', $query)->json('data.data'))->pluck('guest_name')->sort()->values()->all();
    }

    /** @return list<int> id phòng trên tab Phòng */
    private function roomIds(array $query = []): array
    {
        return collect($this->search('room', $query)->json('data.data'))->flatMap(fn ($group) => $group['rooms'])->pluck('id')->sort()->values()->all();
    }

    public function test_room_tab_filters_by_room_number(): void
    {
        $a = $this->room('Đoàn A', '201');
        $this->room('Đoàn B', '301');

        $this->assertSame([$a->id], $this->roomIds(['room_number' => '201']));
        $this->assertSame(1, $this->search('room', ['room_number' => '201'])->json('data.room_total'));
    }

    public function test_room_tab_filters_by_guest_name_and_hides_other_rooms_of_the_booking(): void
    {
        $a = $this->room('Đoàn A', '201');
        $other = BookingRoom::create(array_merge($a->only(['booking_id', 'room_class_id', 'arrival_date', 'departure_date', 'rate', 'adults', 'status']), ['room_number' => '202']));
        $this->guest($a, 'Nguyễn Văn Lọc');
        $this->guest($other, 'Trần Khác');

        $this->assertSame([$a->id], $this->roomIds(['guest_name' => 'Văn Lọc']));
    }

    public function test_guest_tab_filters_by_guest_information_for_adults_and_children(): void
    {
        $room = $this->room('Đoàn A', '201');
        $this->guest($room, 'An', ['phone' => '0901111111', 'email' => 'an@x.vn', 'passport_number' => 'P123', 'nationality_code' => 'US', 'province' => 'Huế', 'dob' => '1990-05-06']);
        $this->guest($this->room('Đoàn B', '301'), 'Bình', ['phone' => '0902222222', 'nationality_code' => 'VN']);
        BookingChild::create(['booking_id' => $room->booking_id, 'booking_room_id' => $room->id, 'full_name' => 'Cu Tí', 'age_group' => 'child', 'phone' => '0903333333', 'nationality_code' => 'JP']);

        foreach ([
            ['guest_name' => 'An'], ['guest_phone' => '090111'], ['guest_email' => 'an@'], ['guest_id_number' => 'P12'],
            ['guest_province' => 'Huế'], ['guest_dob' => '1990-05-06'], ['guest_nationality' => 'US'],
        ] as $filter) {
            $this->assertSame(['An'], $this->guestNames($filter), json_encode($filter));
        }
        $this->assertSame(['Cu Tí'], $this->guestNames(['guest_nationality' => 'JP']));
        $this->assertSame(['An', 'Cu Tí'], $this->guestNames(['room_number' => '201']));
    }

    public function test_guest_tab_does_not_list_guests_of_cancelled_rooms(): void
    {
        $this->guest($this->room('Đoàn A', '201'), 'Còn Ở');
        $this->guest($this->room('Đoàn B', '301', BookingRoom::STATUS_CANCELLED), 'Đã Hủy');

        $this->assertSame(['Còn Ở'], $this->guestNames());
        $this->assertSame(['Đã Hủy'], $this->guestNames(['stay_status' => 'cancel']));
    }

    public function test_pages_of_booking_and_room_tabs_never_repeat_or_drop_rows(): void
    {
        for ($i = 0; $i < 25; $i++) $this->room("Đoàn {$i}", null);

        foreach (['booking', 'room'] as $tab) {
            $ids = [];
            foreach ([1, 2, 3] as $page) {
                $rows = $this->search($tab, ['sort_by' => 'arrival_date', 'sort_dir' => 'desc', 'per_page' => 10, 'page' => $page])->json('data.data');
                $ids = array_merge($ids, array_column($rows, $tab === 'booking' ? 'id' : 'booking_id'));
            }
            $this->assertSame(Booking::orderByDesc('id')->pluck('id')->all(), $ids, $tab);
        }
    }
}
