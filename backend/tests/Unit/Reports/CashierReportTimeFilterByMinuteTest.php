<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\ReceptionCashierShiftDataAdapter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Lọc giờ của Thu ngân lễ tân và Đặt cọc (Module Sale) theo giờ:phút như sp_039:
 * lọc đến 13:10 phải có phiếu 13:10:43.
 */
class CashierReportTimeFilterByMinuteTest extends TestCase
{
    public function test_city_ledger_line_keeps_the_whole_last_minute(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
        });
        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('payment_debt_settlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->decimal('amount', 15, 2);
            $table->integer('edit_flag')->default(0);
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->time('open_time')->nullable();
            $table->string('payment_method_id');
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('pack2')->nullable();
            $table->decimal('amount', 15, 2);
            $table->integer('edit_flag')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        foreach (['08:59:59' => 1, '09:00:00' => 10, '13:10:00' => 100, '13:10:43' => 1000, '13:11:00' => 10000] as $time => $amount) {
            DB::table('payments')->insert(['date' => '2026-09-08', 'open_time' => $time, 'payment_method_id' => 'AC', 'amount' => $amount]);
        }

        foreach ([['09:00', '13:10'], ['09:00:00', '13:10:00']] as [$from, $to]) {
            $data = (new ReceptionCashierShiftDataAdapter)->adapt(['rows' => [], 'parameters' => [
                'p_from_date' => '2026-09-08', 'p_to_date' => '2026-09-08', 'p_from_time' => $from, 'p_to_time' => $to,
            ]]);

            $this->assertSame(1110.0, $data['city_ledger_rows'][0]['TotalAmount'] ?? null);
        }
    }

    public function test_both_procedures_compare_hours_and_minutes(): void
    {
        $dir = database_path('migrations/');
        $migration = require $dir.'2026_12_24_110000_fix_time_and_date_parsing_in_reports_on_mysql8.php';
        $patches = (fn () => $this->patches())->call($migration);

        foreach ([
            'rpt_reception_cashier_shift' => '2026_11_27_095000_align_cashier_shift_time_filter.php',
            'rpt_deposits_sale' => '2026_09_21_160000_fix_deposits_sale_group_totals_and_user_column.php',
        ] as $procedure => $file) {
            [[$from, $to]] = $patches[$procedure];
            $store = file_get_contents($dir.$file);
            $this->assertSame(1, substr_count($store, $from), $procedure);
            $this->assertStringNotContainsString($from, str_replace($from, $to, $store), $procedure);
            $this->assertStringContainsString("BETWEEN TIME_FORMAT(p_from_time, '%H:%i') AND TIME_FORMAT(p_to_time, '%H:%i')", $to);
        }
    }
}
