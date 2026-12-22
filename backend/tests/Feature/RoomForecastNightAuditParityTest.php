<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomService;
use App\Models\HotelConfig;
use App\Models\NightAuditRoomSalesForecastSnapshot;
use App\Models\NightAuditRoomTypeSnapshot;
use App\Models\NightAuditRun;
use App\Models\RegistrationStatus;
use App\Models\ReportDataSource;
use App\Models\ReportDefinition;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\RoomLock;
use App\Models\RoomNightBill;
use App\Models\ServiceBill;
use App\Models\StandardRate;
use App\Models\SystemDateRoll;
use App\Models\User;
use App\Services\NightAuditSnapshotService;
use App\Services\Reports\ReportDataExecutorService;
use App\Services\Reports\ReportProcedureCatalogService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

class RoomForecastNightAuditParityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'SystemConfigurationSeeder']);
        $this->artisan('db:seed', ['--class' => 'DepartmentSeeder']);
        $this->artisan('db:seed', ['--class' => 'HotelDefinitionSeeder']);
        $this->artisan('db:seed', ['--class' => 'SpecialRequestSeeder']);
        $this->artisan('db:seed', ['--class' => 'SystemDateRollSeeder']);
        $this->artisan('db:seed', ['--class' => 'SystemDefinitionSeeder']);
        $this->artisan('db:seed', ['--class' => 'BookingStatusSeeder']);

        $this->user = User::factory()->create(['username' => 'hkt_auditor']);
        $role = Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super Administrator', 'level' => 1]);
        $this->user->roles()->attach($role);
    }

    public function test_post_bills_skips_non_availability_cancelled_noshow_future_and_due_out_rooms(): void
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $prevDateStr = Carbon::parse($sysDateStr)->subDay()->toDateString();
        $nextDateStr = Carbon::parse($sysDateStr)->addDay()->toDateString();
        $depDateStr = Carbon::parse($sysDateStr)->addDays(2)->toDateString();

        $waitingStatus = RegistrationStatus::create([
            'booking_status_id' => 99,
            'name' => 'Waiting Non-Avail',
            'is_availability' => 0,
        ]);

        foreach (['201', '202', '203', '204', '205'] as $rn) {
            Room::updateOrCreate(['room_number' => $rn], [
                'room_class_id' => 1,
                'room_form_id' => 1,
                'floor' => '2',
                'room_status_code' => 'occupied_ready',
            ]);
        }

        $createBookingRoom = static function (
            string $id,
            ?string $roomNumber,
            string $arrival,
            string $departure,
            int $bookingStatus = 1,
            int $regStatusId = 1,
            float $rate = 1000000
        ) use ($sysDateStr): BookingRoom {
            $booking = Booking::create([
                'booking_name' => 'Parity ' . $id,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'num_of_days' => max(1, Carbon::parse($arrival)->diffInDays(Carbon::parse($departure))),
                'booking_date' => $sysDateStr,
                'created_by' => 'admin',
                'status' => $bookingStatus,
                'registration_status_id' => $regStatusId,
            ]);

            return BookingRoom::create([
                'id' => $id,
                'booking_id' => $booking->id,
                'room_class_id' => 1,
                'room_number' => $roomNumber,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'status' => BookingRoom::STATUS_CHECKED_IN,
                'rate' => $rate,
            ]);
        };

        $validRoom = $createBookingRoom('G8000001', '201', $sysDateStr, $depDateStr, 1, 1, 1000000);
        $waitingRoom = $createBookingRoom('G8000002', '202', $sysDateStr, $depDateStr, 1, (int) $waitingStatus->booking_status_id, 1000000);
        $cancelledRoom = $createBookingRoom('G8000003', '203', $sysDateStr, $depDateStr, Booking::STATUS_DELETED, 1, 1000000);
        $noshowRoom = $createBookingRoom('G8000004', '204', $sysDateStr, $depDateStr, Booking::STATUS_NO_SHOW, 1, 1000000);
        $futureRoom = $createBookingRoom('G8000005', '205', $nextDateStr, $depDateStr, 1, 1, 1000000);
        // Unassigned due-out overnight room (would slip past PRE_CHECK when room_number is null)
        $dueOutUnassigned = $createBookingRoom('G8000006', null, $prevDateStr, $sysDateStr, 1, 1, 1000000);

        $this->actingAs($this->user)->postJson('/api/night-audit/run', [
            'occupied_to_dirty' => true,
            'empty_to_inspect' => true,
        ])->assertSuccessful();

        $rmBillCount = static fn (BookingRoom $r): int => ServiceBill::where('RentalRoomId1', $r->id)
            ->where('ServiceId', 'RM')
            ->whereDate('Date', $sysDateStr)
            ->count();

        $this->assertSame(1, $rmBillCount($validRoom));
        $this->assertSame(0, $rmBillCount($waitingRoom));
        $this->assertSame(0, $rmBillCount($cancelledRoom));
        $this->assertSame(0, $rmBillCount($noshowRoom));
        $this->assertSame(0, $rmBillCount($futureRoom));
        $this->assertSame(0, $rmBillCount($dueOutUnassigned));
    }

    public function test_manual_auto_room_charge_preserves_zero_foc_hu_and_missing_day_use_config_defaults_to_zero(): void
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $depDateStr = Carbon::parse($sysDateStr)->addDays(2)->toDateString();

        $standardRate = (float) StandardRate::where('room_class_id', 1)->value('room_price');
        $this->assertGreaterThan(0, $standardRate);

        // Remove IsRoomNightRoomDayUse config to verify missing-key fallback defaults to 0 (matching SPs)
        HotelConfig::query()->whereRaw('LOWER(name) = ?', ['isroomnightroomdayuse'])->delete();

        $makeRoom = function (
            string $id,
            string $rn,
            float $rate,
            ?string $rateCode,
            float $basePrice,
            bool $isDayUse = false,
            ?float $serviceRate = null
        ) use ($sysDateStr, $depDateStr): BookingRoom {
            Room::updateOrCreate(['room_number' => $rn], [
                'room_class_id' => 1,
                'room_form_id' => 1,
                'floor' => '3',
                'room_status_code' => 'occupied_ready',
            ]);
            $dep = $isDayUse ? $sysDateStr : $depDateStr;
            $booking = Booking::create([
                'booking_name' => 'Manual ' . $id,
                'arrival_date' => $sysDateStr,
                'departure_date' => $dep,
                'num_of_days' => $isDayUse ? 0 : 2,
                'booking_date' => $sysDateStr,
                'created_by' => 'admin',
                'registration_status_id' => 1,
            ]);
            $room = BookingRoom::create([
                'id' => $id,
                'booking_id' => $booking->id,
                'room_class_id' => 1,
                'room_number' => $rn,
                'arrival_date' => $sysDateStr,
                'departure_date' => $dep,
                'is_day_use' => $isDayUse,
                'status' => BookingRoom::STATUS_CHECKED_IN,
                'rate' => $rate,
                'rate_code' => $rateCode,
                'base_price' => $basePrice,
            ]);
            if ($serviceRate !== null) {
                BookingRoomService::create([
                    'booking_room_id' => $room->id,
                    'service_code' => 'RM',
                    'service_name' => 'Dịch vụ phòng nghỉ',
                    'service_date' => $sysDateStr,
                    'quantity' => 1,
                    'rate' => $serviceRate,
                    'folio' => 1,
                    'is_room' => 1,
                    'is_posted' => 0,
                ]);
            }

            return $room;
        };

        $zeroPlain = $makeRoom('G8100001', '301', 0, null, 950000);
        $focRoom = $makeRoom('G8100002', '302', 0, 'FOC', 950000, false, 700000);
        $huRoom = $makeRoom('G8100003', '303', 600000, 'HU_STAFF', 950000, false, 600000);
        $dayUseDefaultZero = $makeRoom('G8100004', '304', 450000, 'BAR', 450000, true);

        foreach ([$zeroPlain, $focRoom, $huRoom, $dayUseDefaultZero] as $room) {
            $this->actingAs($this->user)
                ->postJson('/api/booking-room-services/post-room-charge', [
                    'booking_room_id' => $room->id,
                    'booking_id' => $room->booking_id,
                    'date_from' => $sysDateStr,
                    'date_to' => $sysDateStr,
                    'mode' => 'auto',
                ])
                ->assertSuccessful();
        }

        $billAmount = static fn (BookingRoom $r): float => (float) ServiceBill::where('RentalRoomId1', $r->id)
            ->where('ServiceId', 'RM')
            ->value('Amount');

        $this->assertSame(0.0, $billAmount($zeroPlain));
        $this->assertSame(0.0, $billAmount($focRoom));
        $this->assertSame(0.0, $billAmount($huRoom));
        $this->assertSame(450000.0, $billAmount($dayUseDefaultZero));

        $dayUseBillId = ServiceBill::where('RentalRoomId1', $dayUseDefaultZero->id)->where('ServiceId', 'RM')->value('Ma');
        $this->assertSame(0, (int) RoomNightBill::where('bill_id', $dayUseBillId)->value('is_room_night'));

        // Now explicitly enable IsRoomNightRoomDayUse = '1' and verify Day-Use room gets is_room_night = 1
        HotelConfig::create([
            'name' => 'IsRoomNightRoomDayUse',
            'value' => '1',
            'description' => 'Count day-use as room night',
            'is_visible' => true,
        ]);
        $dayUseEnabled = $makeRoom('G8100005', '305', 450000, 'BAR', 450000, true);
        $this->actingAs($this->user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $dayUseEnabled->id,
                'booking_id' => $dayUseEnabled->booking_id,
                'date_from' => $sysDateStr,
                'date_to' => $sysDateStr,
                'mode' => 'auto',
            ])
            ->assertSuccessful();
        $enabledBillId = ServiceBill::where('RentalRoomId1', $dayUseEnabled->id)->where('ServiceId', 'RM')->value('Ma');
        $this->assertSame(1, (int) RoomNightBill::where('bill_id', $enabledBillId)->value('is_room_night'));
    }

    public function test_snapshot_service_filters_non_day_use_class_and_excludes_early_manual_unlock_with_future_wall_clock(): void
    {
        $closingDate = '2026-09-05';
        $futureWallClock = '2026-12-22 10:00:00';

        HotelConfig::query()->whereRaw('LOWER(name) = ?', ['frmooo_definelockbytime'])->delete();
        HotelConfig::create([
            'name' => 'FrmOOO_DefineLockByTime',
            'value' => '23:59',
            'description' => 'Cutoff',
            'is_visible' => true,
        ]);

        // Clear seeded rooms so inventory assertions are exact
        RoomLock::query()->delete();
        Room::query()->delete();
        RoomClass::query()->delete();

        $form = RoomForm::first() ?? RoomForm::create(['name' => 'Double', 'max_adults' => 2]);
        $dlx = RoomClass::create([
            'name' => 'Deluxe',
            'code' => 'DLX',
            'color' => '#dbeafe',
            'is_active' => true,
            'legacy_is_day_use' => 1,
        ]);
        $notUse = RoomClass::create([
            'name' => 'Not Use',
            'code' => 'NOTUSE',
            'color' => '#e2e8f0',
            'is_active' => true,
        ]);
        \Illuminate\Support\Facades\DB::table('room_classes')
            ->where('id', $notUse->id)
            ->update(['legacy_is_day_use' => 0]);

        $this->assertTrue(Schema::hasColumn('room_classes', 'legacy_is_day_use'));

        foreach (['401', '402', '403', '404'] as $rn) {
            Room::create([
                'room_number' => $rn,
                'room_class_id' => $dlx->id,
                'room_form_id' => $form->id,
                'floor' => '4',
                'is_internal' => 0,
                'room_status_code' => 'vacant_ready',
            ]);
        }
        foreach (['991', '992'] as $rn) {
            Room::create([
                'room_number' => $rn,
                'room_class_id' => $notUse->id,
                'room_form_id' => $form->id,
                'floor' => '9',
                'is_internal' => 0,
                'room_status_code' => 'vacant_ready',
            ]);
        }

        // OOO on NOTUSE room -> must be excluded from both inventory and OOO count
        RoomLock::create([
            'room_number' => '991',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Active',
            'is_active' => 1,
            'reason' => 'NOTUSE class OOO',
        ]);

        // Room 401: manually unlocked early on business date 2026-09-05 10:00 while wall-clock was 2026-12-22 10:00
        // (exact pattern created by RoomLockController::bulkUnlock / destroy when system_date lags real date!) -> NOT OOO
        RoomLock::create([
            'room_number' => '401',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 10:00:00',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'admin',
            'unlocked_at' => $futureWallClock,
            'reason' => 'Manually unlocked early before cutoff',
        ]);

        // Room 402: auto-unlocked by Night Audit (unlock_username = 'system') -> COUNTED as OOO
        RoomLock::create([
            'room_number' => '402',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:59',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'system',
            'unlocked_at' => $futureWallClock,
            'reason' => 'Auto unlocked at Night Audit',
        ]);

        // Room 403: manually unlocked AT cutoff (23:59:00 >= 23:59:00) -> COUNTED as OOO
        RoomLock::create([
            'room_number' => '403',
            'start_date' => $closingDate . ' 00:00:00',
            'end_date' => $closingDate . ' 23:59:00',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'admin',
            'unlocked_at' => $closingDate . ' 23:59:00',
            'reason' => 'Unlocked exactly at cutoff',
        ]);

        $run = NightAuditRun::create([
            'source_system_date' => $closingDate,
            'target_system_date' => '2026-09-06',
            'actual_started_at' => $closingDate . ' 23:55:00',
            'actual_finished_at' => $closingDate . ' 23:59:00',
            'shift' => '1',
            'username' => 'system',
            'status' => 'running',
            'idempotency_key' => 'hkt-ooo-parity-1',
        ]);

        $service = app(NightAuditSnapshotService::class);
        $dateCarbon = Carbon::parse($closingDate);
        $service->captureAgencyProductivity($dateCarbon, $run);
        $service->captureCompanyOccupancyReport($dateCarbon, $run);
        $service->captureInhouse($dateCarbon, $run);
        $service->captureRoomSalesForecast($dateCarbon, $run);
        $service->captureRoomType($dateCarbon, $run);

        $forecast = NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $closingDate)->firstOrFail();
        $this->assertSame(2, (int) $forecast->ooo_room);
        $this->assertSame(2, (int) $forecast->room_available);

        $dlxSnap = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $closingDate)
            ->where('room_type_id', $dlx->id)
            ->firstOrFail();
        $this->assertSame(4, (int) $dlxSnap->inventory);
        $this->assertSame(2, (int) $dlxSnap->ooo);
        $this->assertSame(2, (int) $dlxSnap->room_available);

        $notUseSnap = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $closingDate)
            ->where('room_type_id', $notUse->id)
            ->firstOrFail();
        $this->assertSame(0, (int) $notUseSnap->inventory);
        $this->assertSame(0, (int) $notUseSnap->ooo);
        $this->assertSame(0, (int) $notUseSnap->room_available);

        $this->assertSame(
            (int) $forecast->room_available,
            (int) NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $closingDate)->sum('room_available')
        );

        $companySnap = \Illuminate\Support\Facades\DB::table('night_audit_company_occupancy_daily_snapshots')
            ->whereDate('snapshot_date', $closingDate)
            ->first();
        $this->assertNotNull($companySnap);
        $this->assertSame(4, (int) $companySnap->total_rooms);
        $this->assertSame(2, (int) $companySnap->ooo_rooms);
        $this->assertSame(2, (int) $companySnap->room_available);

        $invariants = $service->verifyInvariants($dateCarbon, $run);
        $this->assertTrue($invariants['forecast_verified']);
        $this->assertSame(2, (int) $invariants['room_available']);
        $this->assertSame([], $invariants['warnings']);
    }

    public function test_migration_2026_12_22_210000_structure_and_sqlite_noop(): void
    {
        $migration = require database_path('migrations/2026_12_22_210000_fix_room_forecast_night_audit_parity_and_inhouse_guests.php');
        $patches = $migration->procedurePatches();

        $this->assertSame(
            [
                'rpt_room_forecast',
                'rpt_weekly_room_report',
                'rpt_inhouse_guests',
                'rpt_inhouse_rooms',
                'rpt_expected_breakfast_1',
                'rpt_expected_breakfast_2',
            ],
            array_keys($patches)
        );

        foreach ($patches as $proc => $entries) {
            $this->assertNotEmpty($entries, "Empty patches for {$proc}");
            foreach ($entries as $idx => [$before, $after, $expected]) {
                $this->assertNotSame($before, $after, "No-op patch #{$idx} in {$proc}");
                $this->assertGreaterThanOrEqual(1, $expected, "Invalid count #{$idx} in {$proc}");
                $this->assertFalse(
                    str_contains($after, $before) || str_contains($before, $after),
                    "Overlapping anchor #{$idx} in {$proc}"
                );
            }
        }

        // Safe no-op on SQLite test connection
        $migration->up();
        $migration->down();
        $this->assertTrue(true);
    }

    public function test_report_executor_fills_missing_optional_params_from_sample_parameters(): void
    {
        $catalog = Mockery::mock(ReportProcedureCatalogService::class);

        $captured = [];
        $executor = new class($catalog, $captured) extends ReportDataExecutorService
        {
            public array $capturedBindings = [];

            public function __construct(ReportProcedureCatalogService $catalog, array &$captured)
            {
                parent::__construct($catalog);
                $this->capturedBindings = &$captured;
            }

            public function executeProcedure(
                string $objectName,
                array $parameterSchema,
                array $parameters,
                ?int $maxRows = null,
                ?string $connectionName = null
            ): array {
                $ref = new \ReflectionMethod(ReportDataExecutorService::class, 'prepareBindings');
                $this->capturedBindings = $ref->invoke($this, $parameterSchema, $parameters);

                return ['parameters' => $parameters, 'rows' => [], 'summary' => ['row_count' => 0, 'truncated' => false], 'fields' => []];
            }
        };

        $source = new ReportDataSource([
            'code' => 'INHOUSE_GUESTS',
            'source_type' => 'procedure',
            'object_name' => 'rpt_inhouse_guests',
            'is_active' => true,
            'parameter_schema' => [
                ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'required' => true],
                ['name' => 'p_actual', 'mode' => 'IN', 'data_type' => 'tinyint', 'required' => false],
            ],
            'sample_parameters' => [
                'p_from_date' => '2026-09-05',
                'p_actual' => 0,
            ],
        ]);

        // Omitting optional p_actual fills from sample_parameters (0) without throwing
        $result = $executor->executeSource($source, ['p_from_date' => '2026-09-06']);
        $this->assertSame(0, $result['parameters']['p_actual']);
        $this->assertSame(['2026-09-06', 0], $executor->capturedBindings[1]);

        // Omitting required p_from_date still throws InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing report parameter: p_from_date.');
        $executor->executeSource($source, ['p_actual' => 1]);
    }

    public function test_charge_noshow_and_manual_auto_zero_rate_with_charge_percent(): void
    {
        $sysDateStr = Carbon::parse(SystemDateRoll::latest('id')->first()->system_date)->toDateString();
        $depDateStr = Carbon::parse($sysDateStr)->addDays(2)->toDateString();

        $makeRoom = function (
            string $id,
            string $rn,
            float $rate,
            ?string $rateCode,
            float $basePrice,
            int $status,
            ?float $serviceRate = null
        ) use ($sysDateStr, $depDateStr): BookingRoom {
            Room::updateOrCreate(['room_number' => $rn], [
                'room_class_id' => 1, 'room_form_id' => 1, 'floor' => '5', 'room_status_code' => 'vacant_ready',
            ]);
            $booking = Booking::create([
                'booking_name' => 'NoShow ' . $id,
                'arrival_date' => $sysDateStr,
                'departure_date' => $depDateStr,
                'num_of_days' => 2,
                'booking_date' => $sysDateStr,
                'created_by' => 'admin',
                'registration_status_id' => 1,
            ]);
            $room = BookingRoom::create([
                'id' => $id,
                'booking_id' => $booking->id,
                'room_class_id' => 1,
                'room_number' => $rn,
                'arrival_date' => $sysDateStr,
                'departure_date' => $depDateStr,
                'status' => $status,
                'rate' => $rate,
                'rate_code' => $rateCode,
                'base_price' => $basePrice,
            ]);
            if ($serviceRate !== null) {
                BookingRoomService::create([
                    'booking_room_id' => $room->id,
                    'service_code' => 'RM',
                    'service_name' => 'Dịch vụ phòng nghỉ',
                    'service_date' => $sysDateStr,
                    'quantity' => 1,
                    'rate' => $serviceRate,
                    'folio' => 1,
                    'is_room' => 1,
                    'is_posted' => 0,
                ]);
            }

            return $room;
        };

        $nsFoc = $makeRoom('G8200001', '501', 500000, 'FOC_VIP', 900000, 4);
        $nsZero = $makeRoom('G8200002', '502', 0, null, 900000, 4);
        $nsHu = $makeRoom('G8200003', '503', 500000, 'HU', 900000, 4);
        $paidZeroNight = $makeRoom('G8200004', '504', 800000, 'BAR', 800000, BookingRoom::STATUS_CHECKED_IN, 0);
        $halfCharge = $makeRoom('G8200005', '505', 800000, 'BAR', 800000, BookingRoom::STATUS_CHECKED_IN);

        foreach ([$nsFoc, $nsZero, $nsHu] as $nsRoom) {
            $this->actingAs($this->user)
                ->postJson("/api/bookings/{$nsRoom->booking_id}/rooms/{$nsRoom->id}/charge-noshow", [
                    'date_from' => $sysDateStr,
                    'date_to' => $sysDateStr,
                    'rate' => 0,
                    'auto_rate' => true,
                    'is_room_night' => 0,
                    'description' => 'Phí noshow test',
                ])
                ->assertSuccessful();
        }

        $this->actingAs($this->user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $paidZeroNight->id,
                'booking_id' => $paidZeroNight->booking_id,
                'date_from' => $sysDateStr,
                'date_to' => $sysDateStr,
                'mode' => 'auto',
            ])
            ->assertSuccessful();

        $this->actingAs($this->user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $halfCharge->id,
                'booking_id' => $halfCharge->booking_id,
                'date_from' => $sysDateStr,
                'date_to' => $sysDateStr,
                'mode' => 'auto',
                'charge_percent' => 50,
            ])
            ->assertSuccessful();

        $amt = static fn (BookingRoom $r): float => (float) ServiceBill::where('RentalRoomId1', $r->id)->where('ServiceId', 'RM')->value('Amount');
        $this->assertSame(0.0, $amt($nsFoc));
        $this->assertSame(0.0, $amt($nsZero));
        $this->assertSame(0.0, $amt($nsHu));
        $this->assertSame(0.0, $amt($paidZeroNight));
        $this->assertSame(400000.0, $amt($halfCharge));
    }

    public function test_ooo_leading_clock_skew_and_metadata_patch_covers_custom_templates(): void
    {
        // 1. Leading system_date > wall-clock (e.g. UAT rolled to 2027-01-10 while now() = 2026-12-22):
        //    unlocked_at < start_date must NOT retroactively drop earlier locked nights (2027-01-08, 2027-01-09),
        //    while end_date = 2027-01-10 10:00:00 still excludes 2027-01-10.
        HotelConfig::query()->whereRaw('LOWER(name) = ?', ['frmooo_definelockbytime'])->delete();
        HotelConfig::create(['name' => 'FrmOOO_DefineLockByTime', 'value' => '23:59', 'description' => 'Cutoff', 'is_visible' => true]);

        RoomLock::query()->delete();
        Room::query()->delete();
        RoomClass::query()->delete();

        $form = RoomForm::first() ?? RoomForm::create(['name' => 'Double', 'max_adults' => 2]);
        $dlx = RoomClass::create(['name' => 'Deluxe', 'code' => 'DLX', 'color' => '#dbeafe', 'is_active' => true]);
        Room::create(['room_number' => '601', 'room_class_id' => $dlx->id, 'room_form_id' => $form->id, 'floor' => '6', 'is_internal' => 0, 'room_status_code' => 'vacant_ready']);

        RoomLock::create([
            'room_number' => '601',
            'start_date' => '2027-01-08 00:00:00',
            'end_date' => '2027-01-10 10:00:00',
            'lock_type' => 'OOO',
            'status' => 'Done',
            'is_active' => 2,
            'unlock_username' => 'admin',
            'unlocked_at' => '2026-12-22 10:00:00',
            'reason' => 'Forward-rolled UAT manual unlock',
        ]);

        $service = app(NightAuditSnapshotService::class);
        $refOoo = new \ReflectionMethod($service, 'countOooRoomsForDate');
        $this->assertSame(1, $refOoo->invoke($service, '2027-01-08'));
        $this->assertSame(1, $refOoo->invoke($service, '2027-01-09'));
        $this->assertSame(0, $refOoo->invoke($service, '2027-01-10'));

        // 2. Metadata patch & rollback covers standard + custom templates linked to INHOUSE_GUESTS
        $ds = ReportDataSource::create([
            'code' => 'INHOUSE_GUESTS',
            'name' => 'Inhouse Guests',
            'source_type' => 'procedure',
            'schema_name' => 'pms_test',
            'object_name' => 'rpt_inhouse_guests',
            'is_active' => true,
            'parameter_schema' => [
                ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'position' => 1, 'required' => true],
                ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'position' => 2, 'required' => true],
            ],
            'sample_parameters' => ['p_from_date' => '2026-09-05', 'p_to_date' => '2026-09-05'],
        ]);
        $def = ReportDefinition::create([
            'code' => 'INHOUSE_GUESTS',
            'name' => 'Danh sách khách ở',
            'report_data_source_id' => $ds->id,
            'parameter_ui_schema' => [
                ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date'],
                ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'date'],
            ],
        ]);
        $stdTplId = DB::table('templates')->insertGetId([
            'name' => 'Standard Inhouse Guests',
            'report' => 'INHOUSE_GUESTS_STANDARD',
            'report_data_source_id' => $ds->id,
            'parameter_defaults' => json_encode(['p_from_date' => '2026-09-05']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $customTplId = DB::table('templates')->insertGetId([
            'name' => 'Custom Cloned Inhouse Guests',
            'report' => 'INHOUSE_GUESTS_CUSTOM_CLONE',
            'report_data_source_id' => $ds->id,
            'parameter_defaults' => json_encode(['p_from_date' => '2026-09-05']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_22_210000_fix_room_forecast_night_audit_parity_and_inhouse_guests.php');
        $migration->patchInhouseGuestsMetadata(false);

        $ds->refresh();
        $def->refresh();
        $this->assertContains('p_actual', array_column($ds->parameter_schema, 'name'));
        $this->assertSame(0, (int) ($ds->sample_parameters['p_actual'] ?? -1));
        $this->assertContains('p_actual', array_column($def->parameter_ui_schema, 'name'));
        $this->assertSame(0, json_decode((string) DB::table('templates')->where('id', $stdTplId)->value('parameter_defaults'), true)['p_actual'] ?? -1);
        $this->assertSame(0, json_decode((string) DB::table('templates')->where('id', $customTplId)->value('parameter_defaults'), true)['p_actual'] ?? -1);

        // Rollback removes p_actual cleanly from both standard and custom templates
        $migration->patchInhouseGuestsMetadata(true);
        $ds->refresh();
        $def->refresh();
        $this->assertNotContains('p_actual', array_column($ds->parameter_schema, 'name'));
        $this->assertArrayNotHasKey('p_actual', $ds->sample_parameters ?? []);
        $this->assertNotContains('p_actual', array_column($def->parameter_ui_schema, 'name'));
        $this->assertArrayNotHasKey('p_actual', json_decode((string) DB::table('templates')->where('id', $stdTplId)->value('parameter_defaults'), true));
        $this->assertArrayNotHasKey('p_actual', json_decode((string) DB::table('templates')->where('id', $customTplId)->value('parameter_defaults'), true));
    }
}
