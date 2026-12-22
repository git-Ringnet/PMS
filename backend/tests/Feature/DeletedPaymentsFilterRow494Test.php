<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dòng 494 (note 21/12): lọc "Đã xoá" trên Hóa đơn hiện cả thanh toán đã xóa. */
class DeletedPaymentsFilterRow494Test extends TestCase
{
    use RefreshDatabase;

    public function test_billing_list_returns_deleted_payments_without_reversal_and_transferred_lines(): void
    {
        $this->seed(\Database\Seeders\BookingStatusSeeder::class);
        $this->actingAs(User::factory()->create(['username' => 'deleted_payment_user']));
        $booking = Booking::create([
            'booking_name' => 'Deleted payment', 'booking_date' => '2026-09-03',
            'arrival_date' => '2026-09-03', 'departure_date' => '2026-09-04',
            'status' => Booking::STATUS_CHECKIN, 'created_by' => 'deleted_payment_user',
        ]);
        $make = fn (array $attributes) => Payment::create($attributes + [
            'booking_id' => $booking->id, 'date' => '2026-09-03', 'amount' => 100000, 'currency' => 'VND',
            'payment_method_id' => 'CA', 'edit_flag' => 0, 'status' => 1, 'folio_id' => 1, 'description' => 'Deposit',
        ]);
        // Mỗi lần xóa / chuyển: dòng âm đối trừ + dòng gốc bị xóa mềm, trỏ reversal_ref qua lại.
        $cancel = function (int $status, string $reversalDescription) use ($make): Payment {
            $original = $make([]);
            $reversal = $make([
                'amount' => -100000, 'edit_flag' => 1, 'status' => $status === 1 ? 3 : $status,
                'reversal_ref' => $original->id, 'description' => $reversalDescription,
            ]);
            $original->update(['edit_flag' => 1, 'status' => $status, 'reversal_ref' => $reversal->id]);
            $original->delete();

            return $original;
        };

        $active = $make([]);
        $deleted = $cancel(Payment::STATUS_DELETED, 'Deposit Correct: nhầm');
        $cancel(Payment::STATUS_TRANSFERRED, 'Deposit (BK_1=>R_101)');
        $legacyDeleted = $cancel(1, '[REVERSAL] Deposit');
        $cancel(1, '[TRANSFER OUT BK_1=>R_101] Deposit');

        $row = $this->getJson('/api/bookings?with_billing=true')->assertSuccessful()->json('data.0');

        $this->assertSame([$deleted->id, $legacyDeleted->id], array_column($row['deleted_payments'], 'id'));
        $this->assertContains($active->id, array_column($row['payments'], 'id'));
        $this->assertNotContains($deleted->id, array_column($row['payments'], 'id'));
        $this->assertArrayNotHasKey('deleted_payments', $this->getJson('/api/bookings')->json('data.0'));
    }
}
