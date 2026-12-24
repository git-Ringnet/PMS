<?php

declare(strict_types=1);

/**
 * Clean, idempotent, zero-PII UAT fixture seeder for moved-room RoomNight parity
 * across ARRIVING_ROOMS (tpl#1), DUE_IN_ROOMS, DEPARTING_ROOMS (tpl#3), and DUE_OUT_ROOMS.
 *
 * Modeled directly on the customer's GAL34 / AGODA 05/09/2026 -> 09/09/2026 case so QA can
 * visually verify all 8 scenarios immediately in the browser on pms_hkt1:
 *  - S1 (Control — unmoved):        2 normal overnight rooms (05/09 16:33 -> 09/09 12:00, 4 nights, Rate 750,000, BF=1, 2/0)
 *  - S2 (Full move same-day):       Room A (status=100, 05/09 -> 05/09, 0n) -> Room B (status=1, 05/09 -> 09/09, 4n) => RoomNight = 4
 *  - S3 (Full move next-day):       Room A (status=100, 05/09 -> 06/09, 1n) -> Room B (status=1, 06/09 -> 09/09, 3n) => RoomNight = 4
 *  - S4 (3-hop move):               Room A (1n) -> Room B (1n) -> Room C (2n, 05/09 -> 06/09 -> 07/09 -> 09/09)      => RoomNight = 4
 *  - S5 (Partial move next-day):    Source A (status=1, move_room=NULL, 4n, 1 adult) + Target B (status=1, 06/09..09/09, actual_arrival=05/09, 3n, 1 adult) => RoomNight = 4 on BOTH A & B
 *  - S6 (Full move + Early CO):     Room A (status=100, 05/09 -> 06/09, 1n) -> Room B (status=2, 06/09 -> 07/09 10:30, 1n) => RoomNight = 2
 *  - S7 (Merge move 2 -> 1):        Room M1 + Room M2 (status=100, 05/09, move_room=T) -> Room T (status=1, 05/09 -> 09/09, 2 guests) => RoomNight = 4 (primary), NULL (secondary when p_show_main_guest=0)
 *  - S8 (Control — Day-Use):        Unmoved Day-Use (05/09 11:00 -> 05/09 16:20, is_day_use=1, 0n) => RoomNight = 0 (renders '0', NOT blank)
 *
 * Usage (from backend/):
 *   php database/testing/seed_uat_moved_room_nights.php
 *   php database/testing/seed_uat_moved_room_nights.php --database=mysql_hkt1
 *   php database/testing/seed_uat_moved_room_nights.php --database=mysql_hkt1 --clean
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

$args = array_slice($argv, 1);
$cleanOnly = in_array('--clean', $args, true);
$connectionName = 'mysql_hkt1';
$overrideDbName = null;

foreach ($args as $arg) {
    if (str_starts_with($arg, '--database=')) {
        $val = trim(substr($arg, 11));
        if ($val !== '') {
            if (config("database.connections.{$val}") !== null) {
                $connectionName = $val;
            } else {
                $overrideDbName = $val;
            }
        }
    } elseif (str_starts_with($arg, '--db=')) {
        $val = trim(substr($arg, 5));
        if ($val !== '') {
            $overrideDbName = $val;
        }
    }
}

if ($overrideDbName !== null) {
    $baseCfg = DB::connection($connectionName)->getConfig();
    $baseCfg['database'] = $overrideDbName;
    config(['database.connections.uatmv' => $baseCfg]);
    $db = DB::connection('uatmv');
    $targetLabel = "{$connectionName} ({$overrideDbName})";
} else {
    $db = DB::connection($connectionName);
    $resolvedDbName = (string) ($db->getConfig()['database'] ?? $connectionName);
    $targetLabel = "{$connectionName} ({$resolvedDbName})";
}

$PREFIX = 'UATMV_';
$COMPANY_CODE = 'UATMV_AGODA_TEST';

/**
 * Remove all UATMV_* records cleanly in strict child-before-parent FK order.
 */
function cleanUatMoved(ConnectionInterface $db, string $prefix): array
{
    return $db->transaction(static function () use ($db, $prefix): array {
    $deleted = [];

    $bookingIds = $db->table('bookings')
        ->where('booking_name', 'like', $prefix.'%')
        ->pluck('id')
        ->all();

    $roomIds = $db->table('booking_rooms')
        ->where('id', 'like', $prefix.'%')
        ->when($bookingIds !== [], fn ($q) => $q->orWhereIn('booking_id', $bookingIds))
        ->pluck('id')
        ->all();

    $guestIds = $db->table('guests')
        ->where('id', 'like', $prefix.'%')
        ->orWhere('full_name', 'like', $prefix.'%')
        ->pluck('id')
        ->all();

    $companyIds = $db->table('companies')
        ->where('code', 'like', $prefix.'%')
        ->orWhere('name', 'like', $prefix.'%')
        ->pluck('id')
        ->all();

    $billIds = $db->table('service_bills')
        ->where('DescriptionServive', 'like', $prefix.'%')
        ->orWhere('Guest', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('RentalRoomId1', $roomIds)->orWhereIn('RentalRoomId2', $roomIds))
        ->when($bookingIds !== [], fn ($q) => $q->orWhereIn('RegisterId1', $bookingIds)->orWhereIn('RegisterID2', $bookingIds))
        ->pluck('Ma')
        ->all();

    // 1. Billing children -> service_bills
    if ($billIds !== []) {
        $deleted['room_night_bills'] = $db->table('room_night_bills')->whereIn('bill_id', $billIds)->delete();
        $deleted['service_bill_details'] = $db->table('service_bill_details')->whereIn('BillServiceId', $billIds)->delete();
        $deleted['service_bills'] = $db->table('service_bills')->whereIn('Ma', $billIds)->delete();
    } else {
        $deleted['room_night_bills'] = 0;
        $deleted['service_bill_details'] = 0;
        $deleted['service_bills'] = 0;
    }

    // 2. Payments (must precede bookings/rooms/guests/companies because FKs are ON DELETE SET NULL)
    $deleted['payments'] = $db->table('payments')
        ->where('description', 'like', $prefix.'%')
        ->orWhere('guest_display', 'like', $prefix.'%')
        ->when($bookingIds !== [], fn ($q) => $q->orWhereIn('booking_id', $bookingIds))
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->when($guestIds !== [], fn ($q) => $q->orWhereIn('guest_id', $guestIds))
        ->delete();

    // 3. Cancel logs (must precede bookings/rooms because FKs are ON DELETE SET NULL)
    $deleted['booking_cancel_logs'] = $db->table('booking_cancel_logs')
        ->where('note', 'like', $prefix.'%')
        ->when($bookingIds !== [], fn ($q) => $q->orWhereIn('booking_id', $bookingIds))
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->delete();

    // 4. Late checkins / Do-not-move locks / Room special requests / Room services
    $deleted['late_checkins'] = $db->table('late_checkins')
        ->where('reason', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->delete();

    $deleted['room_do_not_move_locks'] = $roomIds !== []
        ? $db->table('room_do_not_move_locks')->whereIn('booking_room_id', $roomIds)->delete()
        : 0;

    $deleted['booking_room_special_requests'] = $db->table('booking_room_special_requests')
        ->where('note', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->delete();

    $deleted['booking_room_services'] = $db->table('booking_room_services')
        ->where('service_name', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->when($guestIds !== [], fn ($q) => $q->orWhereIn('guest_id', $guestIds))
        ->delete();

    // 5. Booking room guests (must precede guests because guest_id FK is RESTRICT)
    if ($roomIds !== [] || $guestIds !== []) {
        $deleted['booking_room_guests'] = $db->table('booking_room_guests')
            ->where(function ($q) use ($roomIds, $guestIds): void {
                if ($roomIds !== []) {
                    $q->whereIn('booking_room_id', $roomIds);
                }
                if ($guestIds !== []) {
                    $roomIds !== [] ? $q->orWhereIn('guest_id', $guestIds) : $q->whereIn('guest_id', $guestIds);
                }
            })
            ->delete();
    } else {
        $deleted['booking_room_guests'] = 0;
    }

    // 6. Booking rooms -> Bookings -> Guests -> Synthetic Companies
    $deleted['booking_rooms'] = ($roomIds !== [] || $bookingIds !== [])
        ? $db->table('booking_rooms')
            ->where(function ($q) use ($roomIds, $bookingIds): void {
                if ($roomIds !== []) {
                    $q->whereIn('id', $roomIds);
                }
                if ($bookingIds !== []) {
                    $roomIds !== [] ? $q->orWhereIn('booking_id', $bookingIds) : $q->whereIn('booking_id', $bookingIds);
                }
            })
            ->delete()
        : 0;

    $deleted['bookings'] = $bookingIds !== []
        ? $db->table('bookings')->whereIn('id', $bookingIds)->delete()
        : 0;

    $deleted['guests'] = $guestIds !== []
        ? $db->table('guests')->whereIn('id', $guestIds)->delete()
        : 0;

    $deleted['companies'] = $companyIds !== []
        ? $db->table('companies')
            ->whereIn('id', $companyIds)
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('bookings')
                    ->whereColumn('bookings.company_id', 'companies.id');
            })
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('payments')
                    ->whereColumn('payments.company_id', 'companies.id');
            })
            ->delete()
        : 0;

    return $deleted;
    });
}

echo "Cleaning existing {$PREFIX}* records on {$targetLabel}...\n";
$cleanedCounts = cleanUatMoved($db, $PREFIX);
$totalCleaned = array_sum($cleanedCounts);
echo "Cleaned {$totalCleaned} rows across ".count(array_filter($cleanedCounts))." tables.\n";

if ($cleanOnly) {
    echo "Done (--clean).\n";
    exit(0);
}

// =========================================================================
// 1. FIXED UAT STAY WINDOW (MODELED ON GAL34 / AGODA 05/09 -> 09/09/2026)
// =========================================================================
$rawSystemDate = $db->table('system_date_rolls')->orderByDesc('id')->value('system_date');
$sysDate = $rawSystemDate
    ? Carbon::parse((string) $rawSystemDate)->toDateString()
    : '2026-08-30';

$arrDate = '2026-09-05';
$moveDay1 = '2026-09-06';
$moveDay2 = '2026-09-07'; // Also Early Checkout date for Scenario 6
$depDate = '2026-09-09';
$bookDate = $sysDate < $arrDate ? $sysDate : '2026-09-04';

$conflictWindowStart = '2026-09-04';
$conflictWindowEnd = '2026-09-10';
$now = now()->format('Y-m-d H:i:s');

// =========================================================================
// 2. RESOLVE LIVE MASTER DATA FROM TARGET CONNECTION
// =========================================================================
$regStatusAvail = (int) ($db->table('registration_statuses')
    ->where('is_availability', 1)
    ->orderBy('id')
    ->value('booking_status_id') ?? 1);

$markets = $db->table('markets')->orderBy('id')->pluck('id', 'code')->all();
$marketOta = (int) ($markets['OTA'] ?? reset($markets) ?: 1);

$sources = $db->table('customer_sources')->orderBy('id')->pluck('id', 'code')->all();
$sourceDirect = (int) ($sources['DIRECT'] ?? reset($sources) ?: 1);
$sourceAgoda = (int) ($sources['AGODA'] ?? $sourceDirect);

$bookingPrefix = trim((string) ($db->table('hotel_settings')->orderBy('id')->value('prefix_booking_id') ?? ''));
if ($bookingPrefix === '') {
    $bookingPrefix = 'BK';
}

// =========================================================================
// 3. SAFE ROOM ALLOCATOR (ZERO OVERLAP ON 2026-09-04..2026-09-10 WITH NON-UATMV_ STAYS)
// =========================================================================
$allRooms = $db->table('rooms')
    ->where('is_internal', 0)
    ->whereRaw("room_number NOT LIKE '0%'")
    ->orderByRaw('COALESCE(orders, 999999) ASC, CAST(room_number AS UNSIGNED) ASC, room_number ASC')
    ->get(['room_number', 'room_class_id'])
    ->all();

$roomClassMap = [];
$orderedRoomNumbers = [];
foreach ($allRooms as $rm) {
    $rn = (string) $rm->room_number;
    $roomClassMap[$rn] = (int) $rm->room_class_id;
    $orderedRoomNumbers[] = $rn;
}

// Exclude any room numbers already occupied on 2026-09-04..2026-09-10 by non-UATMV_ stays (incl. UATPAG_*)
$existingStays = $db->table('booking_rooms')
    ->whereNull('deleted_at')
    ->whereNotNull('room_number')
    ->where('id', 'not like', $PREFIX.'%')
    ->whereNotIn('status', [3, 4])
    ->get(['room_number', 'arrival_date', 'actual_arrival_date', 'departure_date', 'CheckoutDate'])
    ->all();

$everUsedRooms = [];
$occupiedInWindow = [];
foreach ($existingStays as $stay) {
    $rn = (string) $stay->room_number;
    $everUsedRooms[$rn] = true;

    $arrCandidates = array_values(array_filter([
        $stay->arrival_date ? substr((string) $stay->arrival_date, 0, 10) : null,
        $stay->actual_arrival_date ? substr((string) $stay->actual_arrival_date, 0, 10) : null,
    ]));
    $start = $arrCandidates !== [] ? min($arrCandidates) : '';

    $depCandidates = array_values(array_filter([
        $stay->departure_date ? substr((string) $stay->departure_date, 0, 10) : null,
        $stay->CheckoutDate ? substr((string) $stay->CheckoutDate, 0, 10) : null,
    ]));
    $end = $depCandidates !== [] ? max($depCandidates) : $start;

    if ($start !== '' && $end !== '' && $start <= $conflictWindowEnd && $conflictWindowStart <= $end) {
        $occupiedInWindow[$rn] = true;
    }
}

$pickedSet = [];
$allocateRooms = function (int $count) use (
    $orderedRoomNumbers,
    $everUsedRooms,
    $occupiedInWindow,
    &$pickedSet,
    $conflictWindowStart,
    $conflictWindowEnd,
    $targetLabel
): array {
    $picked = [];

    // Pass 1: Completely unused rooms (neither in DB nor yet picked in this run)
    foreach ($orderedRoomNumbers as $rn) {
        if (isset($everUsedRooms[$rn]) || isset($occupiedInWindow[$rn]) || isset($pickedSet[$rn])) {
            continue;
        }
        $picked[] = $rn;
        $pickedSet[$rn] = true;
        if (count($picked) >= $count) {
            return $picked;
        }
    }

    // Pass 2: Fallback — any non-internal room free across 2026-09-04..2026-09-10
    foreach ($orderedRoomNumbers as $rn) {
        if (isset($occupiedInWindow[$rn]) || isset($pickedSet[$rn])) {
            continue;
        }
        $picked[] = $rn;
        $pickedSet[$rn] = true;
        if (count($picked) >= $count) {
            return $picked;
        }
    }

    fwrite(
        STDERR,
        "Not enough free non-internal rooms on {$targetLabel} for window {$conflictWindowStart}..{$conflictWindowEnd} (need {$count}, found ".count($picked).").\n"
    );
    exit(1);
};

// Allocate 17 distinct free physical rooms (1 per segment across all 8 scenarios)
$pool = $allocateRooms(17);
$rS1_1 = $pool[0];
$rS1_2 = $pool[1];
$rS2_A = $pool[2];
$rS2_B = $pool[3];
$rS3_A = $pool[4];
$rS3_B = $pool[5];
$rS4_A = $pool[6];
$rS4_B = $pool[7];
$rS4_C = $pool[8];
$rS5_A = $pool[9];
$rS5_B = $pool[10];
$rS6_A = $pool[11];
$rS6_B = $pool[12];
$rS7_M1 = $pool[13];
$rS7_M2 = $pool[14];
$rS7_T = $pool[15];
$rS8_DU = $pool[16];

// =========================================================================
// 4. INSERT HELPERS
// =========================================================================
$roomClassFor = static fn (string $roomNumber): int => (int) ($roomClassMap[$roomNumber] ?? 1);

$insertBooking = function (array $attrs) use ($db, $now, $regStatusAvail, $bookDate, $marketOta, $sourceAgoda): int {
    return (int) $db->table('bookings')->insertGetId(array_merge([
        'status' => 1,
        'registration_status_id' => $regStatusAvail,
        'booking_date' => $bookDate,
        'is_git' => 1,
        'is_day_use' => 0,
        'breakfast_included' => 1,
        'market_id' => $marketOta,
        'customer_source_id' => $sourceAgoda,
        'created_by' => 'admin',
        'sales_person' => 'UATMV_SALE',
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

// Keep every booking_rooms.id <= 20 chars because booking_rooms.move_room is VARCHAR(20).
$insertRoom = function (string $id, int $bookingId, string $roomNumber, array $attrs) use ($db, $now, $roomClassFor): void {
    $rcId = $roomClassFor($roomNumber);
    $rate = (float) ($attrs['rate'] ?? 750000);

    $db->table('booking_rooms')->insert(array_merge([
        'id' => $id,
        'booking_id' => $bookingId,
        'room_number' => $roomNumber,
        'room_class_id' => $rcId,
        'original_room_class_id' => (string) $rcId,
        'adults' => 2,
        'children_qty' => 0,
        'babies' => 0,
        'extra_bed_qty' => 0,
        'extra_bed_rate' => 0,
        'breakfast' => 1,
        'is_day_use' => 0,
        'rate' => $rate,
        'base_price' => $rate,
        'rate_code' => 'AGODA',
        'status' => 1,
        'move_room' => null,
        'created_by' => 'admin',
        'updated_by' => 'admin',
        'check_in_user' => 'admin',
        'check_out_user' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

$insertGuest = function (string $id, string $fullName, array $attrs = []) use ($db, $now): string {
    $db->table('guests')->insert(array_merge([
        'id' => $id,
        'full_name' => $fullName,
        'title' => 'Mr',
        'nationality_code' => 'VNM',
        'gender' => 1,
        'dob' => '1990-05-15',
        'guest_type' => null,
        'phone' => null,
        'email' => null,
        'passport_number' => null,
        'id_number' => null,
        'address' => null,
        'guest_status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));

    return $id;
};

$attachGuest = function (string $roomId, string $guestId, array $attrs = []) use ($db, $now): void {
    $db->table('booking_room_guests')->insert(array_merge([
        'booking_room_id' => $roomId,
        'guest_id' => $guestId,
        'is_primary' => 1,
        'actual_arrival_date' => null,
        'actual_arrival_time' => null,
        'actual_checkout_date' => null,
        'actual_checkout_time' => null,
        'checkin_by' => 'admin',
        'checkout_by' => null,
        'breakfast' => 1,
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

// =========================================================================
// 5. SEED COMPANY, BOOKINGS, AND ALL 8 SCENARIOS ATOMICALLY
// =========================================================================
$companyId = 0;
$bkMovesId = 0;
$bkDayUseId = 0;

$db->transaction(function () use (
    $db,
    $COMPANY_CODE,
    $marketOta,
    $sourceAgoda,
    $arrDate,
    $moveDay1,
    $moveDay2,
    $depDate,
    $now,
    $rS1_1,
    $rS1_2,
    $rS2_A,
    $rS2_B,
    $rS3_A,
    $rS3_B,
    $rS4_A,
    $rS4_B,
    $rS4_C,
    $rS5_A,
    $rS5_B,
    $rS6_A,
    $rS6_B,
    $rS7_M1,
    $rS7_M2,
    $rS7_T,
    $rS8_DU,
    $insertBooking,
    $insertRoom,
    $insertGuest,
    $attachGuest,
    &$companyId,
    &$bkMovesId,
    &$bkDayUseId
): void {
    // Synthetic company UATMV_AGODA_TEST (reuse if still present, else create)
    $existingCompanyId = $db->table('companies')->where('code', $COMPANY_CODE)->value('id');
    if ($existingCompanyId !== null) {
        $companyId = (int) $existingCompanyId;
    } else {
        $companyId = (int) $db->table('companies')->insertGetId([
            'code' => $COMPANY_CODE,
            'name' => $COMPANY_CODE,
            'trading_name' => $COMPANY_CODE,
            'customer_source_id' => $sourceAgoda,
            'market_id' => $marketOta,
            'sync_acc' => 0,
            'max_debt' => 0,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    // Booking 1: UATMV_BK_MOVES (05/09/2026 -> 09/09/2026, Scenarios 1–7)
    $bkMovesId = $insertBooking([
        'booking_name' => 'UATMV_BK_MOVES',
        'arrival_date' => $arrDate,
        'departure_date' => $depDate,
        'num_of_days' => 4,
        'status' => 1,
        'is_git' => 1,
        'is_day_use' => 0,
        'breakfast_included' => 1,
        'company_id' => $companyId,
        'note' => 'UATMV_ Moved-room RoomNight parity fixture (modeled on GAL34 / AGODA 05/09 -> 09/09)',
    ]);

    // Booking 2: UATMV_BK_DAYUSE (05/09/2026 -> 05/09/2026, Scenario 8)
    $bkDayUseId = $insertBooking([
        'booking_name' => 'UATMV_BK_DAYUSE',
        'arrival_date' => $arrDate,
        'departure_date' => $arrDate,
        'num_of_days' => 0,
        'status' => 2,
        'is_git' => 0,
        'is_day_use' => 1,
        'breakfast_included' => 0,
        'company_id' => $companyId,
        'note' => 'UATMV_ Day-Use 0-night control fixture (05/09 11:00 -> 16:20)',
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 1: Control — Unmoved (2 overnight rooms, 05/09 16:33 -> 09/09 12:00, 4 nights)
    // Mirrors GAL34 rooms 107 & 108
    // ---------------------------------------------------------------------
    foreach ([['UATMV_S1_R1', $rS1_1, '1'], ['UATMV_S1_R2', $rS1_2, '2']] as [$roomId, $rn, $idx]) {
        $insertRoom($roomId, $bkMovesId, $rn, [
            'arrival_date' => $arrDate,
            'actual_arrival_date' => $arrDate,
            'arrival_time' => '16:33:00',
            'departure_date' => $depDate,
            'planned_departure_date' => $depDate,
            'CheckoutDate' => $depDate,
            'departure_time' => '12:00:00',
            'CheckoutTime' => '12:00:00',
            'NumOfDays' => 4,
            'ActutalNumOfDays' => 4,
            'adults' => 2,
            'children_qty' => 0,
            'rate' => 750000,
            'breakfast' => 1,
            'status' => 1,
            'note' => "UATMV_S1 Control unmoved #{$idx} (05/09 -> 09/09, 4 nights)",
        ]);

        $gMain = $insertGuest("UATMV_G_S1_{$idx}A", "UATMV_S1_Control_{$idx}_Main", ['title' => 'Mr', 'gender' => 1]);
        $gSub = $insertGuest("UATMV_G_S1_{$idx}B", "UATMV_S1_Control_{$idx}_Sub", ['title' => 'Ms', 'gender' => 2]);
        $attachGuest($roomId, $gMain, [
            'is_primary' => 1,
            'actual_arrival_date' => $arrDate,
            'actual_arrival_time' => '16:33:00',
            'actual_checkout_date' => $depDate,
            'actual_checkout_time' => '12:00:00',
            'status' => 1,
        ]);
        $attachGuest($roomId, $gSub, [
            'is_primary' => 0,
            'actual_arrival_date' => $arrDate,
            'actual_arrival_time' => '16:33:00',
            'actual_checkout_date' => $depDate,
            'actual_checkout_time' => '12:00:00',
            'status' => 1,
        ]);
    }

    // ---------------------------------------------------------------------
    // SCENARIO 2: Full move same-day (05/09 -> 05/09)
    // Room A (status=100, move_room=UATMV_S2_B, 0n) -> Room B (status=1, 05/09..09/09, 4n) => RoomNight = 4
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S2_A', $bkMovesId, $rS2_A, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '15:45:00',
        'departure_date' => $arrDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $arrDate,
        'departure_time' => '17:10:00',
        'CheckoutTime' => '17:10:00',
        'NumOfDays' => 0,
        'ActutalNumOfDays' => 0,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S2_B',
        'reason' => 'UATMV_S2 Same-day room move',
        'note' => "UATMV_S2 Full move same-day -> {$rS2_B}",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S2_B', $bkMovesId, $rS2_B, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '17:10:00',
        'departure_date' => $depDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $depDate,
        'departure_time' => '12:00:00',
        'CheckoutTime' => '12:00:00',
        'NumOfDays' => 4,
        'ActutalNumOfDays' => 4,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 1,
        'move_room' => null,
        'note' => "UATMV_S2 From Room {$rS2_A}, old arrival date: 05-09-2026 (same-day move, 4 nights)",
    ]);

    $gS2Main = $insertGuest('UATMV_G_S2_1', 'UATMV_S2_SameDay_Main', ['title' => 'Mr', 'gender' => 1]);
    $gS2Sub = $insertGuest('UATMV_G_S2_2', 'UATMV_S2_SameDay_Sub', ['title' => 'Ms', 'gender' => 2]);
    foreach ([$gS2Main, $gS2Sub] as $gId) {
        $attachGuest('UATMV_S2_A', $gId, [
            'is_primary' => 0,
            'actual_arrival_date' => $arrDate,
            'actual_arrival_time' => '15:45:00',
            'actual_checkout_date' => $arrDate,
            'actual_checkout_time' => '17:10:00',
            'checkout_by' => 'admin',
            'status' => 100,
        ]);
    }
    $attachGuest('UATMV_S2_B', $gS2Main, [
        'is_primary' => 1,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '17:10:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);
    $attachGuest('UATMV_S2_B', $gS2Sub, [
        'is_primary' => 0,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '17:10:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 3: Full move next-day (05/09 -> 06/09)
    // Room A (status=100, 1n) -> Room B (status=1, 06/09..09/09, actual_arrival=05/09, 3n) => RoomNight = 4
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S3_A', $bkMovesId, $rS3_A, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '15:45:00',
        'departure_date' => $moveDay1,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $moveDay1,
        'departure_time' => '10:15:00',
        'CheckoutTime' => '10:15:00',
        'NumOfDays' => 1,
        'ActutalNumOfDays' => 1,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S3_B',
        'reason' => 'UATMV_S3 Next-day room move',
        'note' => "UATMV_S3 Full move next-day -> {$rS3_B}",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S3_B', $bkMovesId, $rS3_B, [
        'arrival_date' => $moveDay1,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '10:15:00',
        'departure_date' => $depDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $depDate,
        'departure_time' => '12:00:00',
        'CheckoutTime' => '12:00:00',
        'NumOfDays' => 3,
        'ActutalNumOfDays' => 3,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 1,
        'move_room' => null,
        'note' => "UATMV_S3 From Room {$rS3_A}, old arrival date: 05-09-2026 (next-day move, 4 nights)",
    ]);

    $gS3Main = $insertGuest('UATMV_G_S3_1', 'UATMV_S3_NextDay_Main', ['title' => 'Mr', 'gender' => 1]);
    $gS3Sub = $insertGuest('UATMV_G_S3_2', 'UATMV_S3_NextDay_Sub', ['title' => 'Ms', 'gender' => 2]);
    foreach ([$gS3Main, $gS3Sub] as $gId) {
        $attachGuest('UATMV_S3_A', $gId, [
            'is_primary' => 0,
            'actual_arrival_date' => $arrDate,
            'actual_arrival_time' => '15:45:00',
            'actual_checkout_date' => $moveDay1,
            'actual_checkout_time' => '10:15:00',
            'checkout_by' => 'admin',
            'status' => 100,
        ]);
    }
    $attachGuest('UATMV_S3_B', $gS3Main, [
        'is_primary' => 1,
        'actual_arrival_date' => $moveDay1,
        'actual_arrival_time' => '10:15:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);
    $attachGuest('UATMV_S3_B', $gS3Sub, [
        'is_primary' => 0,
        'actual_arrival_date' => $moveDay1,
        'actual_arrival_time' => '10:15:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 4: 3-hop move (05/09 -> 06/09 -> 07/09 -> 09/09)
    // Room A (1n) -> Room B (1n) -> Room C (2n) => RoomNight = 4
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S4_A', $bkMovesId, $rS4_A, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '14:20:00',
        'departure_date' => $moveDay1,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $moveDay1,
        'departure_time' => '11:00:00',
        'CheckoutTime' => '11:00:00',
        'NumOfDays' => 1,
        'ActutalNumOfDays' => 1,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S4_B',
        'reason' => 'UATMV_S4 3-hop move (hop 1 -> 2)',
        'note' => "UATMV_S4 Hop 1 -> {$rS4_B}",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S4_B', $bkMovesId, $rS4_B, [
        'arrival_date' => $moveDay1,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '11:00:00',
        'departure_date' => $moveDay2,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $moveDay2,
        'departure_time' => '13:30:00',
        'CheckoutTime' => '13:30:00',
        'NumOfDays' => 1,
        'ActutalNumOfDays' => 1,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S4_C',
        'reason' => 'UATMV_S4 3-hop move (hop 2 -> 3)',
        'note' => "UATMV_S4 Hop 2 from {$rS4_A} -> {$rS4_C}",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S4_C', $bkMovesId, $rS4_C, [
        'arrival_date' => $moveDay2,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '13:30:00',
        'departure_date' => $depDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $depDate,
        'departure_time' => '12:00:00',
        'CheckoutTime' => '12:00:00',
        'NumOfDays' => 2,
        'ActutalNumOfDays' => 2,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 1,
        'move_room' => null,
        'note' => "UATMV_S4 Hop 3 from {$rS4_A} -> {$rS4_B} -> {$rS4_C} (3-hop, 4 nights)",
    ]);

    $gS4Main = $insertGuest('UATMV_G_S4_1', 'UATMV_S4_ThreeHop_Main', ['title' => 'Mr', 'gender' => 1]);
    $gS4Sub = $insertGuest('UATMV_G_S4_2', 'UATMV_S4_ThreeHop_Sub', ['title' => 'Ms', 'gender' => 2]);
    foreach ([$gS4Main, $gS4Sub] as $gId) {
        $attachGuest('UATMV_S4_A', $gId, [
            'is_primary' => 0,
            'actual_arrival_date' => $arrDate,
            'actual_arrival_time' => '14:20:00',
            'actual_checkout_date' => $moveDay1,
            'actual_checkout_time' => '11:00:00',
            'checkout_by' => 'admin',
            'status' => 100,
        ]);
        $attachGuest('UATMV_S4_B', $gId, [
            'is_primary' => 0,
            'actual_arrival_date' => $moveDay1,
            'actual_arrival_time' => '11:00:00',
            'actual_checkout_date' => $moveDay2,
            'actual_checkout_time' => '13:30:00',
            'checkout_by' => 'admin',
            'status' => 100,
        ]);
    }
    $attachGuest('UATMV_S4_C', $gS4Main, [
        'is_primary' => 1,
        'actual_arrival_date' => $moveDay2,
        'actual_arrival_time' => '13:30:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);
    $attachGuest('UATMV_S4_C', $gS4Sub, [
        'is_primary' => 0,
        'actual_arrival_date' => $moveDay2,
        'actual_arrival_time' => '13:30:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 5: Partial move next-day (move_room = NULL on source)
    // Source A (status=1, 1 adult, 4n) + Target B (status=1, 06/09..09/09, actual_arrival=05/09, 3n, 1 adult)
    // => Expected RoomNight = 4 on BOTH Room A and Room B!
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S5_A', $bkMovesId, $rS5_A, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '15:00:00',
        'departure_date' => $depDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $depDate,
        'departure_time' => '12:00:00',
        'CheckoutTime' => '12:00:00',
        'NumOfDays' => 4,
        'ActutalNumOfDays' => 4,
        'adults' => 1,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 1,
        'move_room' => null,
        'reason' => 'UATMV_S5 Partial move next-day',
        'note' => "UATMV_S5 Partial move source (1 guest stayed, 1 moved to {$rS5_B}, 4 nights)",
    ]);
    $insertRoom('UATMV_S5_B', $bkMovesId, $rS5_B, [
        'arrival_date' => $moveDay1,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '10:45:00',
        'departure_date' => $depDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $depDate,
        'departure_time' => '12:00:00',
        'CheckoutTime' => '12:00:00',
        'NumOfDays' => 3,
        'ActutalNumOfDays' => 3,
        'adults' => 1,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 1,
        'move_room' => null,
        'note' => "UATMV_S5 From Room {$rS5_A}, old arrival date: 05-09-2026 (partial move, move_room=NULL, 4 nights)",
    ]);

    $gS5Stay = $insertGuest('UATMV_G_S5_1', 'UATMV_S5_Partial_Stay', ['title' => 'Mr', 'gender' => 1]);
    $gS5Moved = $insertGuest('UATMV_G_S5_2', 'UATMV_S5_Partial_Moved', ['title' => 'Ms', 'gender' => 2]);
    $attachGuest('UATMV_S5_A', $gS5Stay, [
        'is_primary' => 1,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '15:00:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);
    $attachGuest('UATMV_S5_A', $gS5Moved, [
        'is_primary' => 0,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '15:00:00',
        'actual_checkout_date' => $moveDay1,
        'actual_checkout_time' => '10:45:00',
        'checkout_by' => 'admin',
        'status' => 100,
    ]);
    $attachGuest('UATMV_S5_B', $gS5Moved, [
        'is_primary' => 1,
        'actual_arrival_date' => $moveDay1,
        'actual_arrival_time' => '10:45:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 6: Full move + Early Checkout on 07/09
    // Room A (status=100, 05/09 -> 06/09, 1n) -> Room B (status=2, 06/09 -> 07/09 10:30, 1n) => RoomNight = 2
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S6_A', $bkMovesId, $rS6_A, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '15:30:00',
        'departure_date' => $moveDay1,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $moveDay1,
        'departure_time' => '11:20:00',
        'CheckoutTime' => '11:20:00',
        'NumOfDays' => 1,
        'ActutalNumOfDays' => 1,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S6_B',
        'reason' => 'UATMV_S6 Move before early checkout',
        'note' => "UATMV_S6 Full move -> {$rS6_B} (later early CO 07/09)",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S6_B', $bkMovesId, $rS6_B, [
        'arrival_date' => $moveDay1,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '11:20:00',
        'departure_date' => $moveDay2,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $moveDay2,
        'departure_time' => '10:30:00',
        'CheckoutTime' => '10:30:00',
        'NumOfDays' => 3,
        'ActutalNumOfDays' => 1,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 2,
        'move_room' => null,
        'note' => "UATMV_S6 From Room {$rS6_A}, early checkout 07/09 10:30 (2 nights total)",
        'check_out_user' => 'admin',
    ]);

    $gS6Main = $insertGuest('UATMV_G_S6_1', 'UATMV_S6_EarlyCO_Main', ['title' => 'Mr', 'gender' => 1, 'guest_status' => 2]);
    $gS6Sub = $insertGuest('UATMV_G_S6_2', 'UATMV_S6_EarlyCO_Sub', ['title' => 'Ms', 'gender' => 2, 'guest_status' => 2]);
    foreach ([$gS6Main, $gS6Sub] as $gId) {
        $attachGuest('UATMV_S6_A', $gId, [
            'is_primary' => 0,
            'actual_arrival_date' => $arrDate,
            'actual_arrival_time' => '15:30:00',
            'actual_checkout_date' => $moveDay1,
            'actual_checkout_time' => '11:20:00',
            'checkout_by' => 'admin',
            'status' => 100,
        ]);
    }
    $attachGuest('UATMV_S6_B', $gS6Main, [
        'is_primary' => 1,
        'actual_arrival_date' => $moveDay1,
        'actual_arrival_time' => '11:20:00',
        'actual_checkout_date' => $moveDay2,
        'actual_checkout_time' => '10:30:00',
        'checkout_by' => 'admin',
        'status' => 2,
    ]);
    $attachGuest('UATMV_S6_B', $gS6Sub, [
        'is_primary' => 0,
        'actual_arrival_date' => $moveDay1,
        'actual_arrival_time' => '11:20:00',
        'actual_checkout_date' => $moveDay2,
        'actual_checkout_time' => '10:30:00',
        'checkout_by' => 'admin',
        'status' => 2,
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 7: Merge move — 2 source rooms -> 1 target room
    // Room M1 + Room M2 (status=100, 05/09, move_room=UATMV_S7_T) -> Room T (status=1, 05/09..09/09, 2 guests)
    // => RoomNight = 4 on primary guest row, NULL on secondary guest row when p_show_main_guest = 0
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S7_M1', $bkMovesId, $rS7_M1, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '14:15:00',
        'departure_date' => $arrDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $arrDate,
        'departure_time' => '18:00:00',
        'CheckoutTime' => '18:00:00',
        'NumOfDays' => 0,
        'ActutalNumOfDays' => 0,
        'adults' => 1,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S7_T',
        'reason' => 'UATMV_S7 Merge 2 rooms into 1',
        'note' => "UATMV_S7 Merge source M1 -> {$rS7_T}",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S7_M2', $bkMovesId, $rS7_M2, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '14:15:00',
        'departure_date' => $arrDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $arrDate,
        'departure_time' => '18:05:00',
        'CheckoutTime' => '18:05:00',
        'NumOfDays' => 0,
        'ActutalNumOfDays' => 0,
        'adults' => 1,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 100,
        'move_room' => 'UATMV_S7_T',
        'reason' => 'UATMV_S7 Merge 2 rooms into 1',
        'note' => "UATMV_S7 Merge source M2 -> {$rS7_T}",
        'check_out_user' => 'admin',
    ]);
    $insertRoom('UATMV_S7_T', $bkMovesId, $rS7_T, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '18:00:00',
        'departure_date' => $depDate,
        'planned_departure_date' => $depDate,
        'CheckoutDate' => $depDate,
        'departure_time' => '12:00:00',
        'CheckoutTime' => '12:00:00',
        'NumOfDays' => 4,
        'ActutalNumOfDays' => 4,
        'adults' => 2,
        'rate' => 750000,
        'breakfast' => 1,
        'status' => 1,
        'move_room' => null,
        'note' => "UATMV_S7 Merged target from {$rS7_M1} + {$rS7_M2} (05/09 -> 09/09, 4 nights)",
    ]);

    $gS7Main = $insertGuest('UATMV_G_S7_1', 'UATMV_S7_Merge_Main', ['title' => 'Mr', 'gender' => 1]);
    $gS7Sub = $insertGuest('UATMV_G_S7_2', 'UATMV_S7_Merge_Sub', ['title' => 'Ms', 'gender' => 2]);
    $attachGuest('UATMV_S7_M1', $gS7Main, [
        'is_primary' => 0,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '14:15:00',
        'actual_checkout_date' => $arrDate,
        'actual_checkout_time' => '18:00:00',
        'checkout_by' => 'admin',
        'status' => 100,
    ]);
    $attachGuest('UATMV_S7_M2', $gS7Sub, [
        'is_primary' => 0,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '14:15:00',
        'actual_checkout_date' => $arrDate,
        'actual_checkout_time' => '18:05:00',
        'checkout_by' => 'admin',
        'status' => 100,
    ]);
    $attachGuest('UATMV_S7_T', $gS7Main, [
        'is_primary' => 1,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '18:00:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);
    $attachGuest('UATMV_S7_T', $gS7Sub, [
        'is_primary' => 0,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '18:05:00',
        'actual_checkout_date' => $depDate,
        'actual_checkout_time' => '12:00:00',
        'status' => 1,
    ]);

    // ---------------------------------------------------------------------
    // SCENARIO 8: Control — Day-Use (0 nights)
    // Unmoved Day-Use room (05/09 11:00 -> 05/09 16:20, is_day_use=1, ActutalNumOfDays=0)
    // => Expected RoomNight = 0 (renders '0', NOT blank!)
    // ---------------------------------------------------------------------
    $insertRoom('UATMV_S8_DU', $bkDayUseId, $rS8_DU, [
        'arrival_date' => $arrDate,
        'actual_arrival_date' => $arrDate,
        'arrival_time' => '11:00:00',
        'departure_date' => $arrDate,
        'planned_departure_date' => $arrDate,
        'CheckoutDate' => $arrDate,
        'departure_time' => '16:20:00',
        'CheckoutTime' => '16:20:00',
        'NumOfDays' => 0,
        'ActutalNumOfDays' => 0,
        'adults' => 1,
        'rate' => 400000,
        'rate_code' => 'DAYUSE',
        'breakfast' => 0,
        'is_day_use' => 1,
        'status' => 2,
        'move_room' => null,
        'note' => 'UATMV_S8 Control Day-Use (05/09 11:00 -> 16:20, 0 nights)',
        'check_out_user' => 'admin',
    ]);

    $gS8 = $insertGuest('UATMV_G_S8_1', 'UATMV_S8_DayUse_Main', ['title' => 'Mr', 'gender' => 1, 'guest_status' => 2]);
    $attachGuest('UATMV_S8_DU', $gS8, [
        'is_primary' => 1,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '11:00:00',
        'actual_checkout_date' => $arrDate,
        'actual_checkout_time' => '16:20:00',
        'checkout_by' => 'admin',
        'breakfast' => 0,
        'status' => 2,
    ]);
});

// =========================================================================
// 6. PRINT UAT SUMMARY TABLE WITH EXPECTED ROOMNIGHTS & REPORT FILTERS
// =========================================================================
$bkMovesCode = "{$bookingPrefix}{$bkMovesId}";
$bkDayUseCode = "{$bookingPrefix}{$bkDayUseId}";

$summaryRows = [
    [$bkMovesCode, "{$rS1_1}, {$rS1_2}", 'S1: Control unmoved (2 overnight rooms)', '4 (each)', 'Arr/DueIn: 05/09 | Dep/DueOut: 09/09'],
    [$bkMovesCode, "{$rS2_A} -> {$rS2_B}", 'S2: Full move same-day (05/09 -> 05/09)', '4', 'Arr/DueIn: 05/09 | Dep/DueOut: 09/09'],
    [$bkMovesCode, "{$rS3_A} -> {$rS3_B}", 'S3: Full move next-day (05/09 -> 06/09)', '4', 'Arr/DueIn: 05/09 | Dep/DueOut: 09/09'],
    [$bkMovesCode, "{$rS4_A} -> {$rS4_B} -> {$rS4_C}", 'S4: 3-hop move (05/09 -> 06 -> 07 -> 09/09)', '4', 'Arr/DueIn: 05/09 | Dep/DueOut: 09/09'],
    [$bkMovesCode, "{$rS5_A} + {$rS5_B}", 'S5: Partial move next-day (move_room=NULL)', '4 (both A & B)', 'Arr/DueIn: 05/09 | Dep/DueOut: 09/09'],
    [$bkMovesCode, "{$rS6_A} -> {$rS6_B}", 'S6: Full move + Early Checkout 07/09 10:30', '2', 'Arr/DueIn: 05/09 | Dep/DueOut: 07/09'],
    [$bkMovesCode, "{$rS7_M1}+{$rS7_M2} -> {$rS7_T}", 'S7: Merge move 2->1 (1 primary + 1 sub)', '4 (main) / NULL (sub)', 'Arr/DueIn: 05/09 | Dep/DueOut: 09/09'],
    [$bkDayUseCode, $rS8_DU, 'S8: Control Day-Use (05/09 11:00 -> 16:20)', "0 (renders '0')", 'Arr/DueIn: 05/09 | Dep/DueOut: 05/09'],
];

echo "\nSeeded {$PREFIX}* moved-room RoomNight UAT fixtures on {$targetLabel}!\n";
echo "Company : {$COMPANY_CODE} (id={$companyId})\n";
echo "Bookings: {$bkMovesCode} (UATMV_BK_MOVES), {$bkDayUseCode} (UATMV_BK_DAYUSE)\n";
echo str_repeat('=', 128)."\n";
echo sprintf("%-12s | %-22s | %-44s | %-21s | %s\n", 'BOOKING', 'ROOM(S)', 'SCENARIO', 'EXPECTED ROOMNIGHT', 'REPORT DATE FILTERS (2026)');
echo str_repeat('-', 128)."\n";
foreach ($summaryRows as [$code, $roomsStr, $scenario, $expected, $filters]) {
    echo sprintf("%-12s | %-22s | %-44s | %-21s | %s\n", $code, $roomsStr, $scenario, $expected, $filters);
}
echo str_repeat('=', 128)."\n";
echo "Browser UAT quick filter: Company = {$COMPANY_CODE}\n";
echo "  - Báo cáo phòng đến / Due In  : 05/09/2026 .. 05/09/2026 -> 10 rooms (total RoomNight = 34; S8 renders '0'; p_show_main_guest=0 -> 17 rows)\n";
echo "  - Báo cáo phòng đi  / Due Out : 09/09/2026 .. 09/09/2026 ->  8 rooms (all RoomNight = 4, total = 32; S7 sub = blank/NULL when p_show_main_guest=0)\n";
echo "  - Báo cáo phòng đi  / Due Out : 07/09/2026 .. 07/09/2026 ->  1 room  (S6 early checkout, RoomNight = 2)\n";
echo "  - Báo cáo phòng đi  / Due Out : 05/09/2026 .. 05/09/2026 ->  1 room  (S8 Day-Use, RoomNight = 0 -> renders '0')\n";
echo "To clean all seeded data: php database/testing/seed_uat_moved_room_nights.php --database={$connectionName} --clean\n";
