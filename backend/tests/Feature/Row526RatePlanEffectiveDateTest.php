<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RoomRateCode;
use App\Models\RoomRateDailyMapping;
use App\Models\RoomRatePlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Task 526 (Th note 4/12): mã giá ROH có 2 mã chi tiết TT (ngày thường) và CT (T7, CN).
 * Sửa giá CT của một loại phòng rồi lưu -> chỉ các ngày áp dụng CT từ ngày điều chỉnh (ngày hệ thống) đổi giá;
 * các ngày CT trước ngày điều chỉnh giữ giá cũ, các ngày TT không đổi.
 */
class Row526RatePlanEffectiveDateTest extends TestCase
{
    use RefreshDatabase;

    private const SYSTEM_DATE = '2026-09-03'; // T5

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['username' => 'row526_user']);
        $role = Role::create(['code' => 'row526_role', 'name' => 'Row 526', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]);
        foreach (['config.rates.edit', 'config.rates.create'] as $code) {
            $role->permissions()->attach(Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'CONFIG'])->id);
        }
        $user->roles()->attach($role->id);
        $this->actingAs($user);

        $this->rollTo(self::SYSTEM_DATE);

        RoomRateCode::create(['Ma' => 'ROH', 'IsDaily' => true]);
        RoomRatePlan::create(['RateCode' => 'ROH', 'Code' => 'TT', 'Period' => ['TT_SUPT_Twin' => 540000, 'TT_SUPD_Double' => 540000]]);
        RoomRatePlan::create(['RateCode' => 'ROH', 'Code' => 'CT', 'Period' => ['CT_SUPT_Twin' => 800000, 'CT_SUPD_Double' => 750000]]);
        // 29/08 T7, 30/08 CN (trước ngày điều chỉnh) ; 05/09 T7, 06/09 CN (sau) ; còn lại TT
        foreach ([
            '2026-08-29' => 'CT', '2026-08-30' => 'CT', '2026-08-31' => 'TT', '2026-09-01' => 'TT', '2026-09-02' => 'TT',
            '2026-09-03' => 'TT', '2026-09-04' => 'TT', '2026-09-05' => 'CT', '2026-09-06' => 'CT', '2026-09-07' => 'TT',
        ] as $date => $code) {
            RoomRateDailyMapping::create(['RateCode' => 'ROH', 'Date' => $date, 'Code' => $code]);
        }
    }

    private function rollTo(string $date): void
    {
        DB::table('system_date_rolls')->insert([
            'system_date' => $date . ' 00:00:00', 'actual_date' => $date . ' 00:00:00', 'shift' => '1', 'username' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function priceOn(string $date, string $key = 'SUPT_Twin'): ?float
    {
        $rateCode = RoomRateCode::with(['ratePlans', 'dailyMappings'])->findOrFail('ROH');
        $mapping = $rateCode->dailyMappings->first(fn ($m) => $m->Date->toDateString() === $date);
        $period = $mapping->effectivePeriod($rateCode->ratePlans->firstWhere('Code', $mapping->Code));

        return isset($period[$mapping->Code . '_' . $key]) ? (float) $period[$mapping->Code . '_' . $key] : null;
    }

    private function saveCt(int $supt): void
    {
        $this->postJson('/api/room-rate-codes/ROH/plans', [
            'Code' => 'CT',
            'Period' => ['CT_SUPT_Twin' => $supt, 'CT_SUPD_Double' => 750000],
        ])->assertSuccessful();
    }

    public function test_row_526_changing_ct_price_only_changes_ct_days_from_the_adjustment_date(): void
    {
        $this->saveCt(750000);

        $this->assertEquals(800000, $this->priceOn('2026-08-29'), 'T7 trước ngày điều chỉnh giữ giá cũ');
        $this->assertEquals(800000, $this->priceOn('2026-08-30'), 'CN trước ngày điều chỉnh giữ giá cũ');
        $this->assertEquals(750000, $this->priceOn('2026-09-05'), 'T7 từ ngày điều chỉnh lấy giá mới');
        $this->assertEquals(750000, $this->priceOn('2026-09-06'));
        $this->assertEquals(540000, $this->priceOn('2026-09-01'), 'ngày TT không đổi');
        $this->assertEquals(540000, $this->priceOn('2026-09-04'));
    }

    public function test_row_526_second_adjustment_keeps_the_first_snapshot_of_older_days(): void
    {
        $this->saveCt(750000);
        $this->rollTo('2026-09-07');
        $this->saveCt(700000);

        $this->assertEquals(800000, $this->priceOn('2026-08-29'), 'giữ giá lần đầu');
        $this->assertEquals(750000, $this->priceOn('2026-09-05'), 'ngày < lần điều chỉnh thứ 2 giữ giá lần 1');
        $this->assertEquals(750000, $this->priceOn('2026-09-06'));
    }

    public function test_row_526_saving_same_prices_does_not_snapshot(): void
    {
        $this->saveCt(800000);

        $this->assertSame(0, RoomRateDailyMapping::whereNotNull('Period')->count());
    }

    public function test_row_526_changing_the_code_of_an_old_day_drops_its_snapshot(): void
    {
        $this->saveCt(750000);
        $this->postJson('/api/room-rate-codes/ROH/daily-mappings', [
            'mode' => 'merge',
            'mappings' => [['Date' => '2026-08-29', 'Code' => 'TT']],
        ])->assertSuccessful();

        $this->assertEquals(540000, $this->priceOn('2026-08-29'), 'đổi sang TT thì lấy giá TT');
        $this->assertEquals(800000, $this->priceOn('2026-08-30'), 'ngày khác vẫn giữ giá đã chụp');
    }

    public function test_row_526_full_save_of_mappings_keeps_snapshots_of_unchanged_days(): void
    {
        $this->saveCt(750000);
        $all = RoomRateDailyMapping::where('RateCode', 'ROH')->get()
            ->map(fn ($m) => ['Date' => $m->Date->toDateString(), 'Code' => $m->Code])->all();
        $this->postJson('/api/room-rate-codes/ROH/daily-mappings', ['mappings' => $all])->assertSuccessful();

        $this->assertEquals(800000, $this->priceOn('2026-08-29'));
        $this->assertEquals(750000, $this->priceOn('2026-09-05'));
    }
}
