<?php

namespace Tests\Feature;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Company;
use App\Models\CustomerSource;
use App\Models\Market;
use App\Models\Permission;
use App\Models\RegistrationStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 580 (07/12): người đặt phòng (bảng bookers) và thông tin người liên hệ của booking (bookings.contact_*).
 */
class Row580BookerContactTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['SystemConfigurationSeeder', 'DepartmentSeeder', 'HotelDefinitionSeeder', 'SpecialRequestSeeder', 'SystemDateRollSeeder', 'SystemDefinitionSeeder', 'BookingStatusSeeder'] as $seeder) {
            $this->artisan('db:seed', ['--class' => $seeder]);
        }

        $this->user = User::factory()->create(['username' => 'row580_user']);
        $role = Role::create(['code' => 'row580_role', 'name' => 'Row 580', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]);
        foreach (['fo.booking.create', 'fo.booking.edit'] as $code) {
            $role->permissions()->attach(Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO'])->id);
        }
        $this->user->roles()->attach($role->id);
    }

    private function makeBooking(?Booker $booker, array $contact = []): Booking
    {
        $status = RegistrationStatus::where('booking_status_id', 20)->firstOrFail();

        return Booking::create(array_merge([
            'booking_name' => 'KHACH 580',
            'arrival_date' => now()->toDateString(),
            'departure_date' => now()->addDays(2)->toDateString(),
            'num_of_days' => 2,
            'registration_status_id' => $status->booking_status_id,
            'status' => Booking::STATUS_RESERVATION,
            'booking_date' => now()->toDateString(),
            'created_by' => $this->user->username,
            'company_id' => Company::firstOrCreate(['name' => 'Cong ty 580'])->id,
            'market_id' => (Market::first() ?? Market::create(['name' => 'Market 580', 'code' => 'M580']))->id,
            'customer_source_id' => (CustomerSource::first() ?? CustomerSource::create(['name' => 'Source 580', 'code' => 'S580']))->id,
            'booker_id' => $booker?->id,
            'contact_name' => $booker?->name,
            'contact_email' => $booker?->email,
            'contact_phone' => $booker?->phone,
        ], $contact));
    }

    public function test_row_580_quick_add_booker_returns_created_booker_for_the_registration_screen(): void
    {
        $res = $this->actingAs($this->user)->postJson('/api/bookers', [
            'name' => 'Nguyen Van 580', 'email' => 'nv580@example.com', 'phone' => '0905580580',
        ])->assertCreated();

        $this->assertSame('Nguyen Van 580', $res->json('data.name'));
        $this->assertDatabaseHas('bookers', ['id' => $res->json('data.id'), 'phone' => '0905580580']);
    }

    public function test_row_580_saving_registration_updates_booking_contact_columns(): void
    {
        $booker = Booker::create(['name' => 'Tran Thi A', 'email' => 'a@example.com', 'phone' => '0901']);
        $booking = $this->makeBooking(null);

        $this->actingAs($this->user)->putJson("/api/bookings/{$booking->id}", [
            'booking_name' => $booking->booking_name,
            'arrival_date' => $booking->arrival_date->toDateString(),
            'departure_date' => $booking->departure_date->toDateString(),
            'registration_status_id' => $booking->registration_status_id,
            'company_id' => $booking->company_id,
            'market_id' => $booking->market_id,
            'customer_source_id' => $booking->customer_source_id,
            'booker_id' => $booker->id,
            'contact_name' => 'Tran Thi A',
            'contact_email' => 'lienhe@example.com',
            'contact_phone' => '0909999999',
        ])->assertSuccessful();

        $booking->refresh();
        $this->assertSame($booker->id, (int) $booking->booker_id);
        $this->assertSame('Tran Thi A', $booking->contact_name);
        $this->assertSame('lienhe@example.com', $booking->contact_email);
        $this->assertSame('0909999999', $booking->contact_phone);
    }

    public function test_row_580_editing_booker_updates_contact_columns_of_its_bookings(): void
    {
        $booker = Booker::create(['name' => 'Le Van B', 'email' => 'b@example.com', 'phone' => '0902']);
        $linked = $this->makeBooking($booker);
        $other = $this->makeBooking(Booker::create(['name' => 'Khac', 'email' => 'k@example.com', 'phone' => '0903']));

        $this->actingAs($this->user)->putJson("/api/bookers/{$booker->id}", [
            'name' => 'Le Van B (moi)', 'email' => 'b.moi@example.com', 'phone' => '0912',
        ])->assertSuccessful();

        $linked->refresh();
        $this->assertSame('Le Van B (moi)', $linked->contact_name);
        $this->assertSame('b.moi@example.com', $linked->contact_email);
        $this->assertSame('0912', $linked->contact_phone);
        $this->assertSame('Khac', $other->fresh()->contact_name, 'booking của người đặt khác không đổi');
    }

    public function test_row_580_editing_booker_keeps_contact_value_typed_separately_on_the_booking(): void
    {
        $booker = Booker::create(['name' => 'Pham C', 'email' => 'c@example.com', 'phone' => '0904']);
        // Lễ tân đã sửa riêng số điện thoại liên hệ của booking này.
        $booking = $this->makeBooking($booker, ['contact_phone' => '0988888888', 'contact_email' => null]);

        $this->actingAs($this->user)->putJson("/api/bookers/{$booker->id}", [
            'name' => 'Pham C', 'email' => 'c.moi@example.com', 'phone' => '0914',
        ])->assertSuccessful();

        $booking->refresh();
        $this->assertSame('0988888888', $booking->contact_phone, 'số đã sửa riêng trên booking giữ nguyên');
        $this->assertSame('c.moi@example.com', $booking->contact_email, 'ô liên hệ trống thì lấy theo người đặt');
        $this->assertSame('Pham C', $booking->contact_name);
    }
}
