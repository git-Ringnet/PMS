<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\HotelSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dòng 561 (note 01/12): đổi hoặc xóa mã tiền tố đăng ký trong Cấu hình khách sạn thì mọi màn hình
 * phải hiện đúng tiền tố mới, không được quay về tiền tố mặc định (GAL).
 */
class BookingPrefixRow561Test extends TestCase
{
    use RefreshDatabase;

    private function booking(): Booking
    {
        $this->actingAs(\App\Models\User::factory()->create(['username' => 'row561']));
        $this->seed(\Database\Seeders\BookingStatusSeeder::class);

        return Booking::create([
            'booking_name' => 'Row 561', 'booking_date' => '2026-08-10', 'arrival_date' => '2026-08-10',
            'departure_date' => '2026-08-11', 'created_by' => 'row561',
        ]);
    }

    public function test_changed_prefix_is_used_in_the_booking_code(): void
    {
        HotelSetting::query()->delete();
        HotelSetting::create(['hotel_name' => 'Hotel', 'prefix_booking_id' => 'abc']);
        $booking = $this->booking();

        $this->assertSame('ABC' . $booking->id, $booking->booking_code);
    }

    public function test_cleared_prefix_gives_a_booking_code_without_any_prefix(): void
    {
        HotelSetting::query()->delete();
        HotelSetting::create(['hotel_name' => 'Hotel', 'prefix_booking_id' => null]);
        $booking = $this->booking();

        $this->assertSame((string) $booking->id, (string) $booking->booking_code);
        $this->assertSame('', HotelSetting::bookingCodePrefix());
    }

    public function test_default_prefix_is_only_used_when_the_hotel_has_no_settings_yet(): void
    {
        HotelSetting::query()->delete();

        $this->assertSame('GAL', HotelSetting::bookingCodePrefix());
    }

    // Báo cáo SQL cũ ghép trực tiếp hs.prefix_booking_id (hoặc COALESCE(..., 'GAL')): xóa tiền tố phải lưu chuỗi rỗng, không để NULL.
    public function test_clearing_the_prefix_stores_an_empty_string_not_null(): void
    {
        HotelSetting::query()->delete();
        $setting = HotelSetting::create(['hotel_name' => 'Hotel', 'prefix_booking_id' => 'GAL']);

        $setting->update(['prefix_booking_id' => null]);
        $this->assertSame('', $setting->fresh()->getRawOriginal('prefix_booking_id'));

        $setting->update(['prefix_booking_id' => '  ']);
        $this->assertSame('', $setting->fresh()->getRawOriginal('prefix_booking_id'));

        $setting->update(['prefix_booking_id' => ' nv ']);
        $this->assertSame('nv', $setting->fresh()->getRawOriginal('prefix_booking_id'));
    }
}
