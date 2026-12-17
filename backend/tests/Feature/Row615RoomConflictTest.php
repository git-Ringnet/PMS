<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\RegistrationStatus;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dòng 615: giao phòng nhanh phải biết phòng đã có đăng ký khác (kể cả khách đến ngày mai) hay đang bị khóa. */
class Row615RoomConflictTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\BookingStatusSeeder::class);
        $this->seed(\Database\Seeders\SystemDefinitionSeeder::class);
        $this->actingAs(User::factory()->withRole('super_admin')->create(['username' => 'row615_user']));

        $class = RoomClass::create(['code' => 'DX615', 'name' => 'Deluxe 615', 'is_active' => true]);
        $form = RoomForm::first() ?? RoomForm::create(['name' => 'Double']);
        Room::create(['room_number' => '304', 'room_class_id' => $class->id, 'room_form_id' => $form->id, 'floor' => 3, 'status' => 'vacant_ready']);

        $booking = Booking::create([
            'booking_name' => 'Khách đến ngày mai', 'booking_date' => '2026-11-04',
            'arrival_date' => '2026-11-05', 'departure_date' => '2026-11-08', 'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => (int) RegistrationStatus::where('is_availability', true)->value('booking_status_id'),
            'created_by' => 'row615_user',
        ]);
        BookingRoom::create([
            'booking_id' => $booking->id, 'room_number' => '304', 'room_class_id' => $class->id,
            'arrival_date' => '2026-11-05', 'departure_date' => '2026-11-08', 'rate' => 500000, 'status' => BookingRoom::STATUS_BOOKED,
        ]);
    }

    private function conflict(string $arrival, string $departure): array
    {
        return $this->getJson('/api/availability/room-conflict?' . http_build_query([
            'room_number' => '304', 'arrival_date' => $arrival, 'departure_date' => $departure,
        ]))->assertSuccessful()->json();
    }

    public function test_stay_running_into_tomorrows_booking_is_reported_as_conflict(): void
    {
        $result = $this->conflict('2026-11-04', '2026-11-06');
        $this->assertTrue($result['conflict']);
    }

    public function test_one_night_before_tomorrows_arrival_is_free(): void
    {
        $result = $this->conflict('2026-11-04', '2026-11-05');
        $this->assertFalse($result['conflict']);
    }
}
