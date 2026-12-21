<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\HotelConfig;
use App\Models\NightAuditRoomSalesForecastSnapshot;
use App\Models\NightAuditRoomTypeSnapshot;
use App\Models\NightAuditRun;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\RoomLock;
use App\Services\NightAuditSnapshotService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NightAuditRoomLockSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private function createRun(string $date, string $key): NightAuditRun
    {
        return NightAuditRun::create([
            'source_system_date' => $date,
            'target_system_date' => Carbon::parse($date)->addDay()->toDateString(),
            'actual_started_at' => $date . ' 23:55:00',
            'actual_finished_at' => $date . ' 23:59:00',
            'shift' => '1',
            'username' => 'system',
            'status' => 'running',
            'idempotency_key' => $key,
        ]);
    }

    private function createRoom(string $roomNumber, int $roomClassId, int $roomFormId, int $isInternal = 0): void
    {
        Room::create([
            'room_number' => $roomNumber,
            'room_class_id' => $roomClassId,
            'room_form_id' => $roomFormId,
            'max_guests' => 2,
            'floor' => '1',
            'extra_beds_limit' => 0,
            'grid_row' => 0,
            'grid_column' => 0,
            'is_internal' => $isInternal,
            'room_status_code' => 'vacant_ready',
        ]);
    }

    public function test_capture_snapshots_counts_auto_unlocked_and_filters_ooo_locks(): void
    {
        $closingDate = '2026-12-10';
        $prevDate = '2026-12-09';
        $nextDate = '2026-12-11';

        HotelConfig::query()->whereRaw('LOWER(name) = ?', ['frmooo_definelockbytime'])->delete();
        HotelConfig::create([
            'name' => 'FrmOOO_DefineLockByTime',
            'value' => '23:59',
            'description' => 'Test cutoff',
            'is_visible' => true,
        ]);

        $form = RoomForm::create(['name' => 'Double', 'max_adults' => 2]);
        $dlx = RoomClass::create(['name' => 'Deluxe', 'code' => 'DLX', 'color' => '#dbeafe', 'is_active' => true]);
        $sup = RoomClass::create(['name' => 'Superior', 'code' => 'SUP', 'color' => '#dcfce7', 'is_active' => true]);

        // DLX: 7 physical rooms (101..106, 108) + 1 internal (107) + 1 virtual (010)
        foreach (['101', '102', '103', '104', '105', '106', '108'] as $rn) {
            $this->createRoom($rn, $dlx->id, $form->id, 0);
        }
        $this->createRoom('107', $dlx->id, $form->id, 1);
        $this->createRoom('010', $dlx->id, $form->id, 0);

        // SUP: 2 physical rooms (201, 202)
        $this->createRoom('201', $sup->id, $form->id, 0);
        $this->createRoom('202', $sup->id, $form->id, 0);

        // 1. 1-night OOO auto-unlocked by Night Audit -> MUST be counted
        RoomLock::create([
            'room_number' => '101',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'system',
            'unlocked_at' => $nextDate . ' 00:05:00',
            'reason' => 'Auto-unlocked at Night Audit',
        ]);

        // 2. Duplicate 2 OOO locks on same room on same date -> counted ONCE
        RoomLock::create([
            'room_number' => '102',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $nextDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'Duplicate lock 1',
        ]);
        RoomLock::create([
            'room_number' => '102',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'system',
            'unlocked_at' => $closingDate . ' 23:58:00',
            'reason' => 'Duplicate lock 2',
        ]);

        // 3. Cancelled OOO lock -> NOT counted
        RoomLock::create([
            'room_number' => '103',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'cancelled',
            'is_active' => 0,
            'reason' => 'Cancelled',
        ]);

        // 4. Manually unlocked early (is_active = 0) before 23:59 -> NOT counted
        RoomLock::create([
            'room_number' => '104',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 0,
            'unlock_username' => 'admin',
            'unlocked_at' => $closingDate . ' 10:00:00',
            'reason' => 'Unlocked early',
        ]);

        // 5. Manually unlocked early (is_active = 2) before 23:59 -> NOT counted
        RoomLock::create([
            'room_number' => '105',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'admin',
            'unlocked_at' => $closingDate . ' 10:00:00',
            'reason' => 'Unlocked early runtime',
        ]);

        // 6. OOS lock -> NOT counted
        RoomLock::create([
            'room_number' => '106',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOS',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'Out of service',
        ]);

        // 7. Internal room OOO lock -> NOT counted
        RoomLock::create([
            'room_number' => '107',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'Internal',
        ]);

        // 8. Virtual room (0%) OOO lock -> NOT counted
        RoomLock::create([
            'room_number' => '010',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'Virtual',
        ]);

        // 9. Manually unlocked on previous day -> NOT counted
        RoomLock::create([
            'room_number' => '108',
            'start_date' => $prevDate . ' 00:00:00',
            'end_date' => $nextDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'admin',
            'unlocked_at' => $prevDate . ' 18:00:00',
            'reason' => 'Unlocked day before',
        ]);

        // 10. Active OOO lock on SUP 201 -> MUST be counted
        RoomLock::create([
            'room_number' => '201',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $nextDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'Active OOO',
        ]);

        $run = $this->createRun($closingDate, 'test-na-ooo-1');
        $service = app(NightAuditSnapshotService::class);
        $dateCarbon = Carbon::parse($closingDate);

        $service->captureRoomSalesForecast($dateCarbon, $run);
        $service->captureRoomType($dateCarbon, $run);

        $forecast = NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $closingDate)->firstOrFail();
        $this->assertSame(3, (int) $forecast->ooo_room);
        $this->assertSame(6, (int) $forecast->room_available);

        $dlxSnap = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $closingDate)
            ->where('room_type_id', $dlx->id)
            ->firstOrFail();
        $this->assertSame(7, (int) $dlxSnap->inventory);
        $this->assertSame(2, (int) $dlxSnap->ooo);
        $this->assertSame(5, (int) $dlxSnap->room_available);

        $supSnap = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $closingDate)
            ->where('room_type_id', $sup->id)
            ->firstOrFail();
        $this->assertSame(2, (int) $supSnap->inventory);
        $this->assertSame(1, (int) $supSnap->ooo);
        $this->assertSame(1, (int) $supSnap->room_available);
    }

    public function test_capture_snapshots_respects_legacy_end_time_cutoff_and_zero_available(): void
    {
        $closingDate = '2026-12-12';

        HotelConfig::query()->whereRaw('LOWER(name) = ?', ['frmooo_definelockbytime'])->delete();
        HotelConfig::create([
            'name' => 'FrmOOO_DefineLockByTime',
            'value' => '12:00',
            'description' => 'Custom noon cutoff',
            'is_visible' => true,
        ]);

        $form = RoomForm::create(['name' => 'Twin', 'max_adults' => 2]);
        $std = RoomClass::create(['name' => 'Standard', 'code' => 'STD', 'color' => '#fee2e2', 'is_active' => true]);

        foreach (['301', '302', '303'] as $rn) {
            $this->createRoom($rn, $std->id, $form->id, 0);
        }

        // Legacy imported SP4001 Status=2 ending before cutoff (10:00 < 12:00) -> NOT counted
        RoomLock::create([
            'room_number' => '301',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 10:00:00',
            'lock_type' => 'OOO',
            'status' => '2',
            'is_active' => 0,
            'unlocked_at' => null,
            'reason' => 'Legacy early end',
        ]);

        // Legacy imported SP4001 Status=2 ending at 23:59:59 (NULL EndTime default) -> COUNTED
        RoomLock::create([
            'room_number' => '302',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => '2',
            'is_active' => 0,
            'unlocked_at' => null,
            'reason' => 'Legacy full day end',
        ]);

        // Auto-unlocked by Night Audit even with unlocked_at time before 12:00 -> COUNTED
        RoomLock::create([
            'room_number' => '303',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'system',
            'unlocked_at' => $closingDate . ' 09:00:00',
            'reason' => 'System auto unlock before noon',
        ]);

        $run1 = $this->createRun($closingDate, 'test-na-ooo-2a');
        $service = app(NightAuditSnapshotService::class);
        $dateCarbon = Carbon::parse($closingDate);

        $service->captureRoomSalesForecast($dateCarbon, $run1);
        $forecast1 = NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $closingDate)->firstOrFail();
        $this->assertSame(2, (int) $forecast1->ooo_room);
        $this->assertSame(1, (int) $forecast1->room_available);

        // Lock remaining room 301 so all 3 rooms are OOO -> room_available = 0 without division by zero
        RoomLock::create([
            'room_number' => '301',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'Full hotel OOO',
        ]);

        $run2 = $this->createRun($closingDate, 'test-na-ooo-2b');
        $service->captureRoomSalesForecast($dateCarbon, $run2);
        $service->captureRoomType($dateCarbon, $run2);

        $forecast2 = NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $closingDate)->firstOrFail();
        $this->assertSame(3, (int) $forecast2->ooo_room);
        $this->assertSame(0, (int) $forecast2->room_available);
        $this->assertEquals(0.0, (float) $forecast2->percent_occupancy);
        $this->assertEquals(0.0, (float) $forecast2->percent_occupancy_2);

        $stdSnap = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $closingDate)
            ->where('room_type_id', $std->id)
            ->firstOrFail();
        $this->assertSame(3, (int) $stdSnap->ooo);
        $this->assertSame(0, (int) $stdSnap->room_available);
    }

    public function test_seed_missing_tc_bc_lt_07_hotel_configs_is_idempotent_and_non_overwriting(): void
    {
        $expectedKeys = [
            'revenue',
            'revenueer',
            'averageroomrateincludedothersroomrevenue',
            'isroomnightroomdayuse',
            'servicebreakfastreport',
            'includedayuseinroomrevenue',
            'operationdate',
            'breakfastratelon',
            'breakfastratechild',
            'frmooo_definelockbytime',
        ];

        $present = DB::table('hotel_configs')
            ->pluck('name')
            ->map(static fn ($n) => strtolower((string) $n))
            ->all();

        foreach ($expectedKeys as $key) {
            $this->assertContains($key, $present);
        }

        DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['revenue'])->update(['value' => 'CUSTOM']);
        DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['revenueer'])->delete();

        $migration = require database_path('migrations/2026_12_19_100000_seed_missing_tc_bc_lt_07_hotel_configs.php');
        $migration->up();

        $this->assertSame(
            'CUSTOM',
            DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['revenue'])->value('value')
        );
        $this->assertSame(
            'CN',
            DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['revenueer'])->value('value')
        );
    }
}
