<?php

declare(strict_types=1);

/**
 * Clean, idempotent, zero-PII UAT fixture seeder for Waves 1–3 report pagination,
 * paper breaks, print, PDF export, and legacy parity verification.
 *
 * Scenarios seeded (all synthetic UATPAG_* identifiers, zero real PII):
 *  1. ARRIVING_ROOMS (tpl#1) & DEPARTING_ROOMS (tpl#3):
 *     35 arriving rooms across 6 bookings / 3 companies on sysDate+6 (05/09/2026 on pms_hkt1)
 *     departing sysDate+9 (08/09/2026), varied room classes, special requests, notes, and
 *     multi-guest rooms (57 total guest rows) -> 3+ pages.
 *  2. CHECKED_IN_GUESTS (tpl#2) & CHECKED_OUT_GUESTS (tpl#17):
 *     - 20 checked-in rooms on sysDate (status=1) including 4 rooms with 4 guests each and
 *       1 giant group room with 18 guests (64 total guest rows) to exercise ENGINE-06
 *       data-merge-key="RentalRoomId" across page breaks.
 *     - 15 checked-out rooms on sysDate-1 (status=2) with 2–3 guests each (37 total rows)
 *       across Vietnamese, Foreign, and Other nationalities.
 *  3. VIP_GUESTS (tpl#44 — R17 GuestType colspan):
 *     30 VIP guests across 3 distinct VIP types (VIP 1, VIP 2, VIP 3) staying across
 *     uatArrDate-1..uatDepDate+1 (overlaps uatArrDate..uatDepDate without polluting
 *     ARRIVING_ROOMS/DEPARTING_ROOMS) -> 2+ pages.
 *  4. NO_SHOW_BY_DAY (tpl#15 — 14-col colgroup & tfoot):
 *     28 late_checkins rows across 3 consecutive dates (sysDate-3..sysDate-1) with both
 *     Charge (linked RM room_night_bills) and No Charge rows -> 2–3 multi-page groups.
 *  5. UNPAID_SERVICE_BILLS (tpl#48 — 100% colgroup & .report-detail-band):
 *     32 unpaid service_bills + service_bill_details on sysDate across 4 service codes
 *     (RM, MB, LA, FB) -> 2–3 pages with per-service subtotals and grand total.
 *  6. RECEPTION_CASHIER_SHIFT (tpl#55 — R15 A4 portrait + keep-together) &
 *     DEPOSITS_SUMMARY (tpl#57 — A4 landscape + 13-col colgroup):
 *     42 FO payment rows on sysDate across CA, CD, BT, AC, VO:
 *     - 28 Deposit rows (pack2='DPR', next-month departure so p_option=1 matches, mix of
 *       Chưa sử dụng & Đã sử dụng) -> 2–3 A4 landscape pages in DEPOSITS_SUMMARY.
 *     - 10 Cashier (Thu Ngân, incl. AC City Ledger) + 4 Refund (Hoàn Trả, amount < 0) rows
 *       -> 42 rows across 5 payment methods in RECEPTION_CASHIER_SHIFT (2–3 A4 portrait pages
 *       + currency allocation + City Ledger table + signatures).
 *  7. CANCELLED_BOOKINGS (tpl#10 — A4 landscape & .booking-grid):
 *     20 cancelled bookings (status=3, booking_cancel_logs cancel_type='booking' on sysDate)
 *     with 32 cancelled rooms (1–2 per booking) -> multi-page in both summary & room-detail modes.
 *  8. MANAGEMENT_REVENUE_STATISTICS (tpl#75 — 31-day horizontal chunking) &
 *     TOTAL_REVENUE (tpl#65 — SVG pie chart):
 *     Daily service_bills + service_bill_details + room_night_bills across a full 31-day
 *     window (startOfMonth..+30d, i.e., 2026-08-01..2026-08-31 on pms_hkt1) covering
 *     RM/BF(split), RF, MB, LA, BR, EB, LO, PU, RB, BF(standalone), FB -> 35 columns in
 *     MANAGEMENT_REVENUE_STATISTICS and multi-page table + colorful SVG pie chart in TOTAL_REVENUE.
 *
 * Usage (from backend/):
 *   php database/testing/seed_uat_report_pagination_waves1_to_3.php
 *   php database/testing/seed_uat_report_pagination_waves1_to_3.php --database=mysql_hkt1
 *   php database/testing/seed_uat_report_pagination_waves1_to_3.php --database=mysql_hkt1 --clean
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
    config(['database.connections.uatpag' => $baseCfg]);
    $db = DB::connection('uatpag');
    $targetLabel = "{$connectionName} ({$overrideDbName})";
} else {
    $db = DB::connection($connectionName);
    $resolvedDbName = (string) ($db->getConfig()['database'] ?? $connectionName);
    $targetLabel = "{$connectionName} ({$resolvedDbName})";
}

$PREFIX = 'UATPAG_';
$PAY_ID_MIN = 9945000;
$PAY_ID_MAX = 9949999;
$PAY_NOSHOW_ID = 9948001;
$PAY_REV31_ID = 9949001;

/**
 * Remove all UATPAG_* records cleanly in strict child-before-parent FK order.
 */
function cleanUatPag(ConnectionInterface $db, string $prefix, int $payIdMin, int $payIdMax): array
{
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

    $billIds = $db->table('service_bills')
        ->where('DescriptionServive', 'like', $prefix.'%')
        ->orWhere('Guest', 'like', $prefix.'%')
        ->orWhere(function ($q) use ($payIdMin, $payIdMax, $prefix): void {
            $q->whereBetween('PaymentId', [$payIdMin, $payIdMax])
                ->where(function ($sub) use ($prefix): void {
                    $sub->where('DescriptionServive', 'like', $prefix.'%')
                        ->orWhere('Guest', 'like', $prefix.'%');
                });
        })
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('RentalRoomId1', $roomIds)->orWhereIn('RentalRoomId2', $roomIds))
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

    // 2. Payments (must precede bookings/rooms/guests because FKs are ON DELETE SET NULL)
    $deleted['payments'] = $db->table('payments')
        ->where(function ($q) use ($payIdMin, $payIdMax, $prefix): void {
            $q->whereBetween('payment_id', [$payIdMin, $payIdMax])
                ->where(function ($sub) use ($prefix): void {
                    $sub->where('description', 'like', $prefix.'%')
                        ->orWhere('guest_display', 'like', $prefix.'%');
                });
        })
        ->orWhere('description', 'like', $prefix.'%')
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

    // 4. Late checkins / No-show records
    $deleted['late_checkins'] = $db->table('late_checkins')
        ->where('reason', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->delete();

    // 5. Room special requests & room services
    $deleted['booking_room_special_requests'] = $db->table('booking_room_special_requests')
        ->where('note', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->delete();

    $deleted['booking_room_services'] = $db->table('booking_room_services')
        ->where('service_name', 'like', $prefix.'%')
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->delete();

    // 6. Booking room guests (must precede guests because guest_id FK has NO cascade)
    if ($roomIds !== [] || $guestIds !== []) {
        $deleted['booking_room_guests'] = $db->table('booking_room_guests')
            ->where(function ($q) use ($roomIds, $guestIds) {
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

    // 7. Booking rooms -> Bookings -> Guests
    $deleted['booking_rooms'] = ($roomIds !== [] || $bookingIds !== [])
        ? $db->table('booking_rooms')
            ->where(function ($q) use ($roomIds, $bookingIds) {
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

    return $deleted;
}

echo "Cleaning existing {$PREFIX}* records on {$targetLabel}...\n";
$cleanedCounts = cleanUatPag($db, $PREFIX, $PAY_ID_MIN, $PAY_ID_MAX);
$totalCleaned = array_sum($cleanedCounts);
echo "Cleaned {$totalCleaned} rows across ".count(array_filter($cleanedCounts))." tables.\n";

if ($cleanOnly) {
    echo "Done (--clean).\n";
    exit(0);
}

// =========================================================================
// 1. ANCHOR DATES DYNAMICALLY TO system_date_rolls.system_date
// =========================================================================
$rawSystemDate = $db->table('system_date_rolls')->orderByDesc('id')->value('system_date');
$sysCarbon = $rawSystemDate
    ? Carbon::parse((string) $rawSystemDate)->startOfDay()
    : Carbon::parse('2026-08-30')->startOfDay();

$sysDate = $sysCarbon->toDateString();                       // e.g. 2026-08-30
$prevDate = $sysCarbon->copy()->subDay()->toDateString();    // e.g. 2026-08-29
$coArrDate = $sysCarbon->copy()->subDays(4)->toDateString(); // e.g. 2026-08-26
$ciDepDate = $sysCarbon->copy()->addDays(3)->toDateString(); // e.g. 2026-09-02

// Scenario 1 (ARRIVING_ROOMS / DEPARTING_ROOMS): sysDate+6 = 05/09/2026 -> 08/09/2026
$uatArrCarbon = $sysCarbon->copy()->addDays(6);
$uatDepCarbon = $uatArrCarbon->copy()->addDays(3);
$uatArrDate = $uatArrCarbon->toDateString();                 // e.g. 2026-09-05 (05/09!)
$uatDepDate = $uatDepCarbon->toDateString();                 // e.g. 2026-09-08 (08/09!)

// Scenario 3 (VIP_GUESTS): stays across uatArrDate-1..uatDepDate+1 so it overlaps uatArrDate..uatDepDate
// without inflating ARRIVING_ROOMS on uatArrDate or DEPARTING_ROOMS on uatDepDate.
$vipArrDate = $uatArrCarbon->copy()->subDay()->toDateString(); // e.g. 2026-09-04
$vipDepDate = $uatDepCarbon->copy()->addDay()->toDateString(); // e.g. 2026-09-09

// Scenario 4 (NO_SHOW_BY_DAY): 3 consecutive days ending prevDate
$noShowDates = [
    $sysCarbon->copy()->subDays(3)->toDateString(), // e.g. 2026-08-27
    $sysCarbon->copy()->subDays(2)->toDateString(), // e.g. 2026-08-28
    $prevDate,                                      // e.g. 2026-08-29
];
$noShowFrom = $noShowDates[0];
$noShowTo = $noShowDates[2];

// Scenario 6 (DEPOSITS_SUMMARY p_option=1 requires payment month != booking departure month)
$depositDepSameMonth = $sysCarbon->format('Y-m') === $uatDepCarbon->format('Y-m');
$depositFallbackArrDate = $sysCarbon->copy()->addMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString();
$depositFallbackDepDate = $sysCarbon->copy()->addMonthNoOverflow()->startOfMonth()->addDays(7)->toDateString();

// Scenario 8 (MANAGEMENT_REVENUE_STATISTICS & TOTAL_REVENUE): full 31-day window
$revFromCarbon = $sysCarbon->copy()->startOfMonth();
$revToCarbon = $revFromCarbon->copy()->addDays(30); // 31 inclusive days: e.g. 2026-08-01..2026-08-31
$revFromDate = $revFromCarbon->toDateString();
$revToDate = $revToCarbon->toDateString();

$now = now()->format('Y-m-d H:i:s');

// =========================================================================
// 2. RESOLVE LIVE MASTER DATA FROM TARGET CONNECTION
// =========================================================================
$regStatusAvail = (int) ($db->table('registration_statuses')
    ->where('is_availability', 1)
    ->orderBy('id')
    ->value('booking_status_id') ?? 1);

$cancelRegStatuses = $db->table('registration_statuses')
    ->where('is_availability', 0)
    ->where(function ($q) {
        $q->where('name', 'like', '%Cancel%')
            ->orWhere('description', 'like', '%Hủy%');
    })
    ->orderBy('id')
    ->pluck('booking_status_id')
    ->map(fn ($v) => (int) $v)
    ->all();
if ($cancelRegStatuses === []) {
    $cancelRegStatuses = [$regStatusAvail];
}

$companies = $db->table('companies')
    ->orderBy('id')
    ->limit(4)
    ->pluck('id')
    ->map(fn ($v) => (int) $v)
    ->all();
if ($companies === []) {
    fwrite(STDERR, "No companies found on {$targetLabel}.\n");
    exit(1);
}
while (count($companies) < 3) {
    $companies[] = $companies[0];
}

$markets = $db->table('markets')->orderBy('id')->pluck('id', 'code')->all();
$marketOta = (int) ($markets['OTA'] ?? reset($markets) ?: 1);
$marketGit = (int) ($markets['GIT'] ?? $marketOta);
$marketCorp = (int) ($markets['CORP'] ?? $marketOta);
$marketFit = (int) ($markets['FIT'] ?? $marketOta);

$sources = $db->table('customer_sources')->orderBy('id')->pluck('id', 'code')->all();
$sourceDirect = (int) ($sources['DIRECT'] ?? reset($sources) ?: 1);
$sourceBooking = (int) ($sources['BOOKING'] ?? $sourceDirect);
$sourceAgoda = (int) ($sources['AGODA'] ?? $sourceDirect);

$specialRequestIds = $db->table('special_requests')
    ->where('is_active', 1)
    ->orderBy('sort_order')
    ->orderBy('id')
    ->pluck('id')
    ->map(fn ($v) => (int) $v)
    ->all();

$cancelReasonIds = $db->table('cancel_reasons')
    ->where('is_active', 1)
    ->orderBy('id')
    ->pluck('id')
    ->map(fn ($v) => (int) $v)
    ->all();

$vipGuestTypes = $db->table('guest_types')
    ->where(function ($q) {
        $q->whereRaw("UPPER(COALESCE(code, '')) LIKE '%VIP%'")
            ->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%VIP%'");
    })
    ->orderBy('order_index')
    ->orderBy('id')
    ->get(['id', 'code', 'name'])
    ->all();
if ($vipGuestTypes === []) {
    fwrite(STDERR, "No VIP guest_types found on {$targetLabel}.\n");
    exit(1);
}
$vipGuestTypes = array_slice($vipGuestTypes, 0, 3);

$activePaymentMethods = $db->table('payment_methods')
    ->where('is_free', 0)
    ->where('is_inactive', 0)
    ->orderBy('order')
    ->orderBy('id')
    ->pluck('code')
    ->map(fn ($v) => (string) $v)
    ->all();
if ($activePaymentMethods === []) {
    $activePaymentMethods = ['CA'];
}
$pmCash = in_array('CA', $activePaymentMethods, true) ? 'CA' : $activePaymentMethods[0];
$pmCard = in_array('CD', $activePaymentMethods, true)
    ? 'CD'
    : (in_array('CC', $activePaymentMethods, true) ? 'CC' : $pmCash);
$pmTransfer = in_array('BT', $activePaymentMethods, true)
    ? 'BT'
    : (in_array('CK', $activePaymentMethods, true) ? 'CK' : $pmCash);
$pmCityLedger = in_array('AC', $activePaymentMethods, true) ? 'AC' : $pmTransfer;
$pmVoucher = in_array('VO', $activePaymentMethods, true) ? 'VO' : $pmCash;

$fbOutlets = $db->table('outlets')
    ->where('is_active', 1)
    ->where('department_code', 'FB')
    ->orderBy('order_index')
    ->pluck('code')
    ->map(fn ($v) => (string) $v)
    ->all();
$fbOutlet1 = $fbOutlets[0] ?? 'GAL1';
$fbOutlet2 = $fbOutlets[1] ?? $fbOutlet1;

// =========================================================================
// 3. SAFE ROOM ALLOCATOR (ZERO OVERLAP WITH EXISTING NON-UATPAG_ STAYS)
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

// Existing non-UATPAG_ stays (active/checked-in/checked-out) to avoid reusing occupied rooms
$existingBookings = $db->table('booking_rooms')
    ->whereNull('deleted_at')
    ->whereNotNull('room_number')
    ->whereNotIn('status', [3, 4])
    ->get(['room_number', 'arrival_date', 'departure_date', 'CheckoutDate'])
    ->all();

$existingOccupied = []; // room_number => list<[start, end]>
$everUsedRooms = [];
foreach ($existingBookings as $eb) {
    $rn = (string) $eb->room_number;
    $everUsedRooms[$rn] = true;
    $start = (string) $eb->arrival_date;
    $end = (string) ($eb->CheckoutDate ?: $eb->departure_date ?: $start);
    $existingOccupied[$rn][] = [$start, $end];
}

// Track allocations within this run so no two active UATPAG_ stays share a room on overlapping dates
$seededRoomWindows = []; // room_number => list<[start, end]>
$globallyPicked = [];

$windowsOverlap = static function (string $s1, string $e1, string $s2, string $e2): bool {
    return $s1 <= $e2 && $s2 <= $e1;
};

$allocateRooms = function (int $count, string $fromDate, string $toDate, bool $occupiesRoom = true) use (
    $orderedRoomNumbers,
    $everUsedRooms,
    $existingOccupied,
    &$seededRoomWindows,
    &$globallyPicked,
    $windowsOverlap,
    $targetLabel
): array {
    $picked = [];

    // Pass 1: Completely unused rooms (neither in DB nor yet picked in this run)
    foreach ($orderedRoomNumbers as $rn) {
        if (isset($everUsedRooms[$rn]) || isset($globallyPicked[$rn])) {
            continue;
        }
        $picked[] = $rn;
        $globallyPicked[$rn] = true;
        if ($occupiesRoom) {
            $seededRoomWindows[$rn][] = [$fromDate, $toDate];
        }
        if (count($picked) >= $count) {
            return $picked;
        }
    }

    // Pass 2: Fallback for busy DBs — pick rooms free of any overlapping stay in [$fromDate, $toDate]
    foreach ($orderedRoomNumbers as $rn) {
        if (in_array($rn, $picked, true)) {
            continue;
        }
        $conflict = false;
        if ($occupiesRoom) {
            foreach ($existingOccupied[$rn] ?? [] as [$es, $ee]) {
                if ($windowsOverlap($fromDate, $toDate, $es, $ee)) {
                    $conflict = true;
                    break;
                }
            }
            if (! $conflict) {
                foreach ($seededRoomWindows[$rn] ?? [] as [$ss, $se]) {
                    if ($windowsOverlap($fromDate, $toDate, $ss, $se)) {
                        $conflict = true;
                        break;
                    }
                }
            }
        }
        if ($conflict) {
            continue;
        }
        $picked[] = $rn;
        if ($occupiesRoom) {
            $seededRoomWindows[$rn][] = [$fromDate, $toDate];
        }
        if (count($picked) >= $count) {
            return $picked;
        }
    }

    fwrite(STDERR, "Not enough available non-internal rooms on {$targetLabel} for window {$fromDate}..{$toDate} (need {$count}, found ".count($picked).").\n");
    exit(1);
};

// =========================================================================
// 4. INSERT HELPERS
// =========================================================================
$roomClassFor = static fn (string $roomNumber): int => (int) ($roomClassMap[$roomNumber] ?? 1);

$taxSplit = static function (float $grossAmount, float $scRate = 5.0, float $vatRate = 8.0): array {
    $divisor = (1 + $scRate / 100) * (1 + $vatRate / 100);
    $base = round($grossAmount / $divisor, 2);
    $sc = round($base * ($scRate / 100), 2);
    $tax = round(($base + $sc) * ($vatRate / 100), 2);
    $orig = round($grossAmount - $sc - $tax, 2);

    return [$orig, $sc, $tax];
};

$insertBooking = function (array $attrs) use ($db, $now, $regStatusAvail, $prevDate): int {
    return (int) $db->table('bookings')->insertGetId(array_merge([
        'status' => 0,
        'registration_status_id' => $regStatusAvail,
        'booking_date' => $prevDate,
        'is_git' => 0,
        'is_day_use' => 0,
        'breakfast_included' => 1,
        'created_by' => 'admin',
        'sales_person' => 'UATPAG_SALE',
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

$insertRoom = function (string $id, int $bookingId, string $roomNumber, array $attrs) use ($db, $now, $roomClassFor): void {
    $rcId = $roomClassFor($roomNumber);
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
        'rate' => 1150000,
        'rate_code' => 'STANDARD',
        'status' => 0,
        'created_by' => 'admin',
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
        'guest_status' => 0,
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
        'checkin_by' => null,
        'checkout_by' => null,
        'breakfast' => 1,
        'status' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

$insertSingleLineBill = function (array $billAttrs, ?array $detailOverrides = null) use ($db, $now, $taxSplit): int {
    $amount = (float) ($billAttrs['Amount'] ?? 0);
    $scRate = (float) ($billAttrs['ServiceCharge'] ?? 5.0);
    $vatRate = (float) ($billAttrs['Tax'] ?? 8.0);
    [$orig, $scAmt, $taxAmt] = $taxSplit($amount, $scRate, $vatRate);

    $billId = (int) $db->table('service_bills')->insertGetId(array_merge([
        'OpenTime' => '14:00',
        'Quantity' => 1,
        'Amount' => $amount,
        'TotalAmount0' => $amount,
        'ServiceCharge' => $scRate,
        'SpecialTax' => 0,
        'Tax' => $vatRate,
        'Currency' => 'VND',
        'Exchange' => 1,
        'Edit' => 0,
        'Folio' => '1',
        'Username' => 'admin',
        'Status' => 1,
        'Outlet' => '',
        'created_at' => $now,
        'updated_at' => $now,
    ], $billAttrs));

    $db->table('service_bill_details')->insert(array_merge([
        'BillServiceId' => $billId,
        'Ma' => 1,
        'DepartmentId' => $billAttrs['DepartmentId'],
        'ServiceId' => $billAttrs['ServiceId'],
        'DescriptionServive' => $billAttrs['DescriptionServive'],
        'OriginalRate' => $orig,
        'OriginalAmount' => $orig,
        'Quantity' => 1,
        'ServiceCharge' => $scRate,
        'ServiceChargeAmount' => $scAmt,
        'SpecialTax' => 0,
        'SpecialTaxAmount' => 0,
        'Tax' => $vatRate,
        'TaxAmount' => $taxAmt,
        'Amount' => $amount,
        'Currency' => 'VND',
        'Exchange' => 1,
    ], $detailOverrides ?? []));

    return $billId;
};

// =========================================================================
// 5. EXECUTE ALL 8 SCENARIOS ATOMICALLY IN A TRANSACTION
// =========================================================================
$stats = [];

$db->transaction(function () use (
    $db,
    $PREFIX,
    $PAY_NOSHOW_ID,
    $PAY_REV31_ID,
    $now,
    $sysDate,
    $prevDate,
    $coArrDate,
    $ciDepDate,
    $uatArrDate,
    $uatDepDate,
    $vipArrDate,
    $vipDepDate,
    $noShowDates,
    $noShowFrom,
    $noShowTo,
    $depositDepSameMonth,
    $depositFallbackArrDate,
    $depositFallbackDepDate,
    $revFromCarbon,
    $revFromDate,
    $revToDate,
    $companies,
    $marketOta,
    $marketGit,
    $marketCorp,
    $marketFit,
    $sourceDirect,
    $sourceBooking,
    $sourceAgoda,
    $cancelRegStatuses,
    $specialRequestIds,
    $cancelReasonIds,
    $vipGuestTypes,
    $pmCash,
    $pmCard,
    $pmTransfer,
    $pmCityLedger,
    $pmVoucher,
    $fbOutlet1,
    $fbOutlet2,
    $allocateRooms,
    $roomClassFor,
    $taxSplit,
    $insertBooking,
    $insertRoom,
    $insertGuest,
    $attachGuest,
    $insertSingleLineBill,
    &$stats
): void {
    $nationalities = ['VNM', 'USA', 'KOR', 'JPN', 'FRA', 'AUS', 'SGP'];

    // ---------------------------------------------------------------------
    // SCENARIO 1: ARRIVING_ROOMS (tpl#1) & DEPARTING_ROOMS (tpl#3)
    // 35 rooms across 6 bookings / 3 companies arriving uatArrDate (05/09) -> uatDepDate (08/09)
    // ---------------------------------------------------------------------
    $arrRooms = $allocateRooms(35, $uatArrDate, $uatDepDate, true);
    $arrBookingSpecs = [
        ['code' => 'BK01_HOI_NGHI', 'rooms' => 7, 'company' => $companies[0], 'market' => $marketGit, 'source' => $sourceDirect, 'is_git' => 1, 'note' => "{$PREFIX}Đoàn hội nghị 7 phòng, chuẩn bị check-in sớm và phòng liền kề"],
        ['code' => 'BK02_DOAN_A', 'rooms' => 6, 'company' => $companies[0], 'market' => $marketCorp, 'source' => $sourceDirect, 'is_git' => 1, 'note' => "{$PREFIX}Khách công tác tầng cao, yêu cầu xuất hóa đơn VAT"],
        ['code' => 'BK03_TOUR_BIEN', 'rooms' => 6, 'company' => $companies[1], 'market' => $marketGit, 'source' => $sourceBooking, 'is_git' => 1, 'note' => "{$PREFIX}Đoàn du lịch có ăn sáng buffet, đón sân bay 13:30"],
        ['code' => 'BK04_KHACH_LE', 'rooms' => 6, 'company' => $companies[1], 'market' => $marketOta, 'source' => $sourceAgoda, 'is_git' => 0, 'note' => "{$PREFIX}Khách OTA thanh toán tại lễ tân, yêu cầu giường đôi"],
        ['code' => 'BK05_LU_HANH', 'rooms' => 5, 'company' => $companies[2], 'market' => $marketGit, 'source' => $sourceBooking, 'is_git' => 1, 'note' => "{$PREFIX}Đại lý lữ hành thanh toán công nợ cuối tháng"],
        ['code' => 'BK06_DOANH_NGHIEP', 'rooms' => 5, 'company' => $companies[2], 'market' => $marketCorp, 'source' => $sourceDirect, 'is_git' => 0, 'note' => "{$PREFIX}Đoàn doanh nghiệp, sắp xếp phòng yên tĩnh cuối hành lang"],
    ];

    $arrRoomOffset = 0;
    $arrTotalGuests = 0;
    $arrCreatedRooms = []; // for linking deposits in Scenario 6
    $ratePalette = [950000, 1150000, 1350000, 1550000, 1850000, 2250000];
    $roomNotes = [
        "{$PREFIX}Phòng không hút thuốc, tầng cao",
        "{$PREFIX}Chuẩn bị thêm gối mềm và nước suối",
        "{$PREFIX}Khách đến chuyến bay VN1340 lúc 14:30",
        "{$PREFIX}Yêu cầu phòng nối thông với phòng kế bên",
        '',
    ];

    foreach ($arrBookingSpecs as $bIdx => $spec) {
        $bkId = $insertBooking([
            'booking_name' => "{$PREFIX}ARR_{$spec['code']}",
            'arrival_date' => $uatArrDate,
            'departure_date' => $uatDepDate,
            'num_of_days' => 3,
            'booking_date' => $prevDate,
            'status' => 0,
            'is_git' => $spec['is_git'],
            'company_id' => $spec['company'],
            'market_id' => $spec['market'],
            'customer_source_id' => $spec['source'],
            'note' => $spec['note'],
            'special_requests' => ($bIdx % 2 === 0) ? 'Late check-in support, high floor' : null,
        ]);

        for ($r = 0; $r < $spec['rooms']; $r++) {
            $seq = $arrRoomOffset + 1;
            $rn = $arrRooms[$arrRoomOffset++];
            $roomId = sprintf('%sARR_R%02d', $PREFIX, $seq);
            $guestCount = ($seq % 7 === 0) ? 3 : (($seq % 3 === 0) ? 2 : 1);
            $extraBed = ($guestCount === 3) ? 1 : 0;
            $childQty = ($seq % 5 === 0) ? 1 : 0;
            $rate = $ratePalette[($seq - 1) % count($ratePalette)];
            $hasBf = ($seq % 4 !== 0) ? 1 : 0;

            $insertRoom($roomId, $bkId, $rn, [
                'arrival_date' => $uatArrDate,
                'departure_date' => $uatDepDate,
                'CheckoutDate' => $uatDepDate,
                'arrival_time' => sprintf('%02d:%02d:00', 13 + ($seq % 5), ($seq * 10) % 60),
                'departure_time' => '12:00:00',
                'NumOfDays' => 3,
                'ActutalNumOfDays' => 3,
                'adults' => max(2, $guestCount),
                'children_qty' => $childQty,
                'extra_bed_qty' => $extraBed,
                'extra_bed_rate' => $extraBed > 0 ? 300000 : 0,
                'breakfast' => $hasBf,
                'rate' => $rate,
                'rate_code' => $spec['is_git'] ? 'CORP' : 'STANDARD',
                'status' => 0,
                'note' => $roomNotes[($seq - 1) % count($roomNotes)],
            ]);

            if ($specialRequestIds !== [] && ($seq % 2 === 0)) {
                $srId = $specialRequestIds[(intdiv($seq, 2) - 1) % count($specialRequestIds)];
                $db->table('booking_room_special_requests')->insert([
                    'booking_room_id' => $roomId,
                    'special_request_id' => $srId,
                    'note' => "{$PREFIX}SR_{$seq}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $primaryGuestId = null;
            $primaryGuestName = '';
            for ($g = 1; $g <= $guestCount; $g++) {
                $gSuffix = chr(64 + $g);
                $gId = sprintf('%sARR_G%02d_%s', $PREFIX, $seq, $gSuffix);
                $gName = sprintf('%sArrGuest_%02d_%s', $PREFIX, $seq, $gSuffix);
                $insertGuest($gId, $gName, [
                    'title' => ($g % 2 === 1) ? 'Mr' : 'Ms',
                    'gender' => ($g % 2 === 1) ? 1 : 2,
                    'nationality_code' => $nationalities[($seq + $g) % count($nationalities)],
                ]);
                $attachGuest($roomId, $gId, [
                    'is_primary' => $g === 1 ? 1 : 0,
                    'breakfast' => $hasBf,
                    'status' => 0,
                ]);
                if ($g === 1) {
                    $primaryGuestId = $gId;
                    $primaryGuestName = $gName;
                }
                $arrTotalGuests++;
            }

            $arrCreatedRooms[] = [
                'booking_id' => $bkId,
                'room_id' => $roomId,
                'room_number' => $rn,
                'company_id' => $spec['company'],
                'guest_id' => $primaryGuestId,
                'guest_name' => $primaryGuestName,
            ];
        }
    }
    $stats['arriving_rooms'] = ['rooms' => count($arrRooms), 'guests' => $arrTotalGuests, 'bookings' => count($arrBookingSpecs)];

    // ---------------------------------------------------------------------
    // SCENARIO 2a: CHECKED_IN_GUESTS (tpl#2 — ENGINE-06 data-merge-key='RentalRoomId')
    // 20 checked-in rooms on sysDate (status=1), incl. 4 rooms x 4 guests + 1 giant room x 18 guests
    // ---------------------------------------------------------------------
    $ciRooms = $allocateRooms(20, $sysDate, $ciDepDate, true);
    // Guest count per room (index 0..19): room #11 (idx 10) has 18 guests right in the middle
    // so the merged RentalRoomId block crosses page breaks cleanly!
    $ciGuestCounts = [2, 2, 2, 2, 2, 2, 2, 2, 4, 4, 18, 4, 4, 2, 2, 2, 2, 2, 2, 2]; // sum = 64 guests
    $ciBookings = [];
    for ($b = 1; $b <= 4; $b++) {
        $ciBookings[] = $insertBooking([
            'booking_name' => sprintf('%sCI_BK%02d_INHOUSE', $PREFIX, $b),
            'arrival_date' => $sysDate,
            'departure_date' => $ciDepDate,
            'num_of_days' => 3,
            'booking_date' => $prevDate,
            'status' => 1,
            'is_git' => ($b === 3) ? 1 : 0,
            'company_id' => $companies[($b - 1) % 3],
            'market_id' => ($b === 3) ? $marketGit : $marketFit,
            'customer_source_id' => $sourceDirect,
            'note' => sprintf('%sGhi chú booking nhận phòng nhóm %02d', $PREFIX, $b),
        ]);
    }

    $ciTotalGuests = 0;
    $ciCreatedRooms = []; // reused by Scenario 5 (UNPAID_SERVICE_BILLS) & Scenario 6 (Cashier/Refund)
    foreach ($ciRooms as $idx => $rn) {
        $seq = $idx + 1;
        $bkIdx = (int) floor($idx / 5);
        $bkId = $ciBookings[$bkIdx];
        $companyId = $companies[$bkIdx % 3];
        $roomId = sprintf('%sCI_R%02d', $PREFIX, $seq);
        $gCount = $ciGuestCounts[$idx];
        $arrTime = sprintf('%02d:%02d:00', 13 + ($idx % 4), ($idx * 7) % 60);

        $insertRoom($roomId, $bkId, $rn, [
            'arrival_date' => $sysDate,
            'actual_arrival_date' => $sysDate,
            'departure_date' => $ciDepDate,
            'CheckoutDate' => $ciDepDate,
            'arrival_time' => $arrTime,
            'departure_time' => '12:00:00',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'adults' => $gCount,
            'rate' => $ratePalette[$idx % count($ratePalette)],
            'rate_code' => 'STANDARD',
            'status' => 1,
            'check_in_user' => 'admin',
            'note' => ($gCount >= 18)
                ? "{$PREFIX}Phòng đoàn lớn 18 khách kiểm thử merge RentalRoomId qua trang"
                : sprintf('%sPhòng đang ở #%02d (%d khách)', $PREFIX, $seq, $gCount),
        ]);

        $primaryGuestId = null;
        $primaryGuestName = '';
        for ($g = 1; $g <= $gCount; $g++) {
            $gId = sprintf('%sCI_G%02d_%02d', $PREFIX, $seq, $g);
            $gName = sprintf('%sInGuest_%02d_%02d', $PREFIX, $seq, $g);
            $insertGuest($gId, $gName, [
                'title' => ($g % 2 === 1) ? 'Mr' : 'Ms',
                'gender' => ($g % 2 === 1) ? 1 : 2,
                'nationality_code' => $nationalities[($idx + $g) % count($nationalities)],
                'guest_status' => 1,
            ]);
            $attachGuest($roomId, $gId, [
                'is_primary' => $g === 1 ? 1 : 0,
                'actual_arrival_date' => $sysDate,
                'actual_arrival_time' => $arrTime,
                'checkin_by' => 'admin',
                'status' => 1,
            ]);
            if ($g === 1) {
                $primaryGuestId = $gId;
                $primaryGuestName = $gName;
            }
            $ciTotalGuests++;
        }

        $ciCreatedRooms[] = [
            'booking_id' => $bkId,
            'room_id' => $roomId,
            'room_number' => $rn,
            'company_id' => $companyId,
            'guest_id' => $primaryGuestId,
            'guest_name' => $primaryGuestName,
        ];
    }
    $stats['checked_in_guests'] = ['rooms' => count($ciRooms), 'guests' => $ciTotalGuests];

    // ---------------------------------------------------------------------
    // SCENARIO 2b: CHECKED_OUT_GUESTS (tpl#17)
    // 15 checked-out rooms on prevDate (status=2) with 2–3 guests each (37 rows)
    // ---------------------------------------------------------------------
    $coRooms = $allocateRooms(15, $coArrDate, $prevDate, true);
    $coNationalities = ['VNM', 'VNM', 'USA', 'KOR', 'JPN', 'FRA', '---'];
    $coBookings = [];
    for ($b = 1; $b <= 3; $b++) {
        $coBookings[] = $insertBooking([
            'booking_name' => sprintf('%sCO_BK%02d_CHECKEDOUT', $PREFIX, $b),
            'arrival_date' => $coArrDate,
            'departure_date' => $prevDate,
            'num_of_days' => 3,
            'booking_date' => $coArrDate,
            'status' => 2,
            'company_id' => $companies[($b - 1) % 3],
            'market_id' => $marketOta,
            'customer_source_id' => $sourceBooking,
            'note' => sprintf('%sĐoàn đã trả phòng #%02d', $PREFIX, $b),
        ]);
    }

    $coTotalGuests = 0;
    foreach ($coRooms as $idx => $rn) {
        $seq = $idx + 1;
        $bkId = $coBookings[(int) floor($idx / 5)];
        $roomId = sprintf('%sCO_R%02d', $PREFIX, $seq);
        $gCount = ($seq % 2 === 0) ? 3 : 2; // 7x3 + 8x2 = 37 rows
        $coTime = sprintf('%02d:%02d:00', 10 + ($idx % 3), ($idx * 8) % 60);

        $insertRoom($roomId, $bkId, $rn, [
            'arrival_date' => $coArrDate,
            'actual_arrival_date' => $coArrDate,
            'departure_date' => $prevDate,
            'CheckoutDate' => $prevDate,
            'arrival_time' => '14:00:00',
            'departure_time' => $coTime,
            'CheckoutTime' => $coTime,
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'adults' => $gCount,
            'rate' => $ratePalette[$idx % count($ratePalette)],
            'rate_code' => 'STANDARD',
            'status' => 2,
            'check_in_user' => 'admin',
            'check_out_user' => 'admin',
            'note' => sprintf('%sĐã hoàn tất thanh toán trả phòng #%02d', $PREFIX, $seq),
        ]);

        for ($g = 1; $g <= $gCount; $g++) {
            $gId = sprintf('%sCO_G%02d_%02d', $PREFIX, $seq, $g);
            $gName = sprintf('%sOutGuest_%02d_%02d', $PREFIX, $seq, $g);
            $insertGuest($gId, $gName, [
                'title' => ($g % 2 === 1) ? 'Mr' : 'Mrs',
                'gender' => ($g % 2 === 1) ? 1 : 2,
                'nationality_code' => $coNationalities[($idx + $g) % count($coNationalities)],
                'guest_status' => 2,
            ]);
            $attachGuest($roomId, $gId, [
                'is_primary' => $g === 1 ? 1 : 0,
                'actual_arrival_date' => $coArrDate,
                'actual_arrival_time' => '14:00:00',
                'actual_checkout_date' => $prevDate,
                'actual_checkout_time' => $coTime,
                'checkin_by' => 'admin',
                'checkout_by' => 'admin',
                'status' => 2,
            ]);
            $coTotalGuests++;
        }
    }
    $stats['checked_out_guests'] = ['rooms' => count($coRooms), 'guests' => $coTotalGuests];

    // ---------------------------------------------------------------------
    // SCENARIO 3: VIP_GUESTS (tpl#44 — R17 GuestType colspan)
    // 30 VIP guests across 3 distinct VIP types staying vipArrDate..vipDepDate
    // (overlaps uatArrDate..uatDepDate cleanly without polluting ARRIVING/DEPARTING)
    // ---------------------------------------------------------------------
    $vipRooms = $allocateRooms(30, $vipArrDate, $vipDepDate, true);
    $vipTypeCount = count($vipGuestTypes);
    $vipBookings = [];
    for ($t = 0; $t < $vipTypeCount; $t++) {
        $vt = $vipGuestTypes[$t];
        $vipBookings[$t] = $insertBooking([
            'booking_name' => sprintf('%sVIP_BK_%s', $PREFIX, preg_replace('/\s+/', '', (string) $vt->code)),
            'arrival_date' => $vipArrDate,
            'departure_date' => $vipDepDate,
            'num_of_days' => 5,
            'booking_date' => $prevDate,
            'status' => 0,
            'company_id' => $companies[$t % 3],
            'market_id' => $marketCorp,
            'customer_source_id' => $sourceDirect,
            'note' => "{$PREFIX}Chào đón khách {$vt->name} - chuẩn bị hoa quả và thiệp chào mừng",
        ]);
    }

    foreach ($vipRooms as $idx => $rn) {
        $seq = $idx + 1;
        $tIdx = $idx % $vipTypeCount;
        $vt = $vipGuestTypes[$tIdx];
        $bkId = $vipBookings[$tIdx];
        $roomId = sprintf('%sVIP_R%02d', $PREFIX, $seq);

        $insertRoom($roomId, $bkId, $rn, [
            'arrival_date' => $vipArrDate,
            'departure_date' => $vipDepDate,
            'CheckoutDate' => $vipDepDate,
            'arrival_time' => '14:00:00',
            'departure_time' => '12:00:00',
            'NumOfDays' => 5,
            'ActutalNumOfDays' => 5,
            'adults' => ($seq % 3 === 0) ? 2 : 1,
            'children_qty' => ($seq % 6 === 0) ? 1 : 0,
            'rate' => 2200000 + ($tIdx * 450000),
            'rate_code' => 'CORP',
            'status' => 0,
            'note' => sprintf('%sKhách %s ưu tiên nhận phòng nhanh', $PREFIX, $vt->name),
        ]);

        $gId = sprintf('%sVIP_G%02d', $PREFIX, $seq);
        $gName = sprintf('%sVipGuest_%s_%02d', $PREFIX, preg_replace('/\s+/', '', (string) $vt->code), $seq);
        $insertGuest($gId, $gName, [
            'title' => ($seq % 2 === 1) ? 'Mr' : 'Ms',
            'gender' => ($seq % 2 === 1) ? 1 : 2,
            'nationality_code' => $nationalities[$idx % count($nationalities)],
            'guest_type' => (string) $vt->code,
        ]);
        $attachGuest($roomId, $gId, [
            'is_primary' => 1,
            'status' => 0,
        ]);
    }
    $stats['vip_guests'] = [
        'guests' => count($vipRooms),
        'types' => array_map(fn ($t) => (string) $t->name, $vipGuestTypes),
    ];

    // ---------------------------------------------------------------------
    // SCENARIO 4: NO_SHOW_BY_DAY (tpl#15 — 14-col colgroup & tfoot)
    // 28 late_checkins rows across 3 consecutive dates (sysDate-3..sysDate-1)
    // with both Charge (RM bill + room_night_bills) and No Charge cases.
    // ---------------------------------------------------------------------
    $nsRooms = $allocateRooms(28, $noShowFrom, $sysDate, true);
    $nsPerDay = [10, 9, 9]; // sum = 28
    $nsOffset = 0;
    $nsChargedCount = 0;
    $nsUnchargedCount = 0;
    $nsTotalChargedAmount = 0.0;
    $nsFirstBkId = null;

    foreach ($noShowDates as $dIdx => $nsDate) {
        $nextDayAfterNs = Carbon::parse($nsDate)->addDay()->toDateString();
        $depAfterNs = Carbon::parse($nsDate)->addDays(2)->toDateString();
        $bkId = $insertBooking([
            'booking_name' => sprintf('%sNOSHOW_BK_D%d', $PREFIX, $dIdx + 1),
            'arrival_date' => $nsDate,
            'departure_date' => $depAfterNs,
            'num_of_days' => 2,
            'booking_date' => Carbon::parse($nsDate)->subDays(3)->toDateString(),
            'status' => 4, // No show -> isolated from ARRIVING/DEPARTING/CHECKED_IN/CHECKED_OUT
            'company_id' => $companies[$dIdx % 3],
            'market_id' => $marketOta,
            'customer_source_id' => $sourceAgoda,
            'note' => "{$PREFIX}No-show batch {$nsDate}",
        ]);
        $nsFirstBkId ??= $bkId;

        for ($i = 0; $i < $nsPerDay[$dIdx]; $i++) {
            $seq = $nsOffset + 1;
            $rn = $nsRooms[$nsOffset++];
            $roomId = sprintf('%sNS_R%02d', $PREFIX, $seq);
            $isCharged = ($i < (int) ceil($nsPerDay[$dIdx] * 0.6)); // ~60% Charge, ~40% No Charge
            $rate = $ratePalette[($seq - 1) % count($ratePalette)];

            $insertRoom($roomId, $bkId, $rn, [
                'arrival_date' => $nextDayAfterNs,
                'actual_arrival_date' => $nextDayAfterNs,
                'departure_date' => $depAfterNs,
                'CheckoutDate' => $depAfterNs,
                'NumOfDays' => 2,
                'ActutalNumOfDays' => 1,
                'no_show_day' => 1,
                'rate' => $rate,
                'rate_code' => 'STANDARD',
                'status' => 4,
                'note' => "{$PREFIX}NoShow {$nsDate} ".($isCharged ? 'Charge 1 đêm' : 'No Charge'),
            ]);

            $gId = sprintf('%sNS_G%02d', $PREFIX, $seq);
            $gName = sprintf('%sNoShowGuest_%02d', $PREFIX, $seq);
            $insertGuest($gId, $gName, ['guest_status' => 4]);
            $attachGuest($roomId, $gId, [
                'is_primary' => 1,
                'actual_arrival_date' => $nextDayAfterNs,
                'status' => 4,
            ]);

            $db->table('late_checkins')->insert([
                'booking_room_id' => $roomId,
                'late_checkin_date' => "{$nsDate} 00:00:00",
                'actual_arrival_date' => "{$nextDayAfterNs} 00:00:00",
                'late_checkin_time' => sprintf('23:%02d', 15 + ($seq % 40)),
                'reason' => $isCharged
                    ? "{$PREFIX}No-show tính phí 1 đêm phòng theo chính sách đặt cọc"
                    : "{$PREFIX}No-show miễn phí do hủy chuyến bay có xác nhận",
                'status' => $isCharged ? 1 : 0,
                'username' => 'admin',
                'shift' => (string) ($seq % 3),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($isCharged) {
                $billId = $insertSingleLineBill([
                    'Date' => "{$nsDate} 23:50:00",
                    'OpenTime' => '23:50',
                    'Guest' => $gName,
                    'DepartmentId' => 'FO',
                    'ServiceId' => 'RM',
                    'DescriptionServive' => "{$PREFIX}NS_{$seq} Phí No-Show đêm {$nsDate}",
                    'Amount' => $rate,
                    'PaymentId' => $PAY_NOSHOW_ID, // paid on noShowFrom so it does not leak into UNPAID_SERVICE_BILLS
                    'RegisterId1' => $bkId,
                    'RentalRoomId1' => $roomId,
                    'RegisterID2' => $bkId,
                    'RentalRoomId2' => $roomId,
                    'CompanyId2' => $companies[$dIdx % 3],
                    'Status' => 2,
                ]);
                $db->table('room_night_bills')->insert([
                    'bill_id' => $billId,
                    'adult' => 2,
                    'child' => 0,
                    'is_room_night' => 1,
                    'breakfast_amount' => 0,
                    'extrabed_amount' => 0,
                    'date' => $nsDate,
                    'room' => $rn,
                    'room_type_id' => $roomClassFor($rn),
                    'rate_code' => 'STANDARD',
                    'rate' => $rate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $nsChargedCount++;
                $nsTotalChargedAmount += $rate;
            } else {
                $nsUnchargedCount++;
            }
        }
    }

    // Settling payment for charged no-show bills anchored on noShowFrom (NOT sysDate -> keeps cashier shift clean)
    if ($nsChargedCount > 0) {
        $db->table('payments')->insert([
            'booking_id' => $nsFirstBkId,
            'date' => $noShowFrom,
            'open_time' => '23:55:00',
            'guest_display' => "{$PREFIX}NoShow_Settlement",
            'description' => "{$PREFIX}NoShow Charged Room Nights Settlement",
            'amount' => $nsTotalChargedAmount,
            'currency' => 'VND',
            'payment_id' => $PAY_NOSHOW_ID,
            'payment_method_id' => $pmTransfer,
            'status' => 1,
            'edit_flag' => 0,
            'department_id' => 'FO',
            'outlet' => '',
            'username' => 'admin',
            'created_by' => 'admin',
            'shift' => '0',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
    $stats['no_show_by_day'] = ['total' => $nsOffset, 'charge' => $nsChargedCount, 'no_charge' => $nsUnchargedCount];

    // ---------------------------------------------------------------------
    // SCENARIO 5: UNPAID_SERVICE_BILLS (tpl#48 — 100% colgroup & .report-detail-band)
    // 32 unpaid service_bills + service_bill_details on sysDate across RM, MB, LA, FB
    // ---------------------------------------------------------------------
    $unpaidSpecs = [
        ['svc' => 'RM', 'dept' => 'FO', 'outlet' => '', 'base' => 1050000, 'step' => 120000, 'label' => 'Tiền phòng đêm phát sinh chưa thanh toán'],
        ['svc' => 'MB', 'dept' => 'HK', 'outlet' => '', 'base' => 85000, 'step' => 25000, 'label' => 'Đồ uống Minibar phòng'],
        ['svc' => 'LA', 'dept' => 'HK', 'outlet' => '', 'base' => 140000, 'step' => 35000, 'label' => 'Dịch vụ giặt ủi nhanh'],
        ['svc' => 'FB', 'dept' => 'FB', 'outlet' => $fbOutlet1, 'base' => 320000, 'step' => 65000, 'label' => 'Hóa đơn nhà hàng ghi nợ về phòng'],
    ];

    $unpaidCount = 0;
    foreach ($unpaidSpecs as $sIdx => $spec) {
        for ($i = 0; $i < 8; $i++) {
            $roomCtx = $ciCreatedRooms[($sIdx * 5 + $i) % count($ciCreatedRooms)];
            $amt = (float) ($spec['base'] + ($i % 5) * $spec['step']);
            $hh = 8 + (($sIdx * 3 + $i) % 13);
            $mm = ($i * 7 + $sIdx * 11) % 60;
            $timeStr = sprintf('%02d:%02d', $hh, $mm);
            $outlet = ($spec['svc'] === 'FB' && $i % 2 === 1) ? $fbOutlet2 : $spec['outlet'];

            $insertSingleLineBill([
                'Date' => "{$sysDate} {$timeStr}:00",
                'OpenTime' => $timeStr,
                'Guest' => $roomCtx['guest_name'],
                'DepartmentId' => $spec['dept'],
                'ServiceId' => $spec['svc'],
                'DescriptionServive' => sprintf('%sUNPAID_%s_%02d %s (P.%s)', $PREFIX, $spec['svc'], $i + 1, $spec['label'], $roomCtx['room_number']),
                'Amount' => $amt,
                'PaymentId' => null, // UNPAID condition!
                'RegisterId1' => $roomCtx['booking_id'],
                'RentalRoomId1' => $roomCtx['room_id'],
                'CustomerId1' => $roomCtx['guest_id'],
                'CompanyId1' => $roomCtx['company_id'],
                'RegisterID2' => $roomCtx['booking_id'],
                'RentalRoomId2' => $roomCtx['room_id'],
                'CustomerId2' => $roomCtx['guest_id'],
                'CompanyId2' => $roomCtx['company_id'],
                'RefId' => sprintf('UP%s%02d', $spec['svc'], $i + 1),
                'Status' => 1,
                'Outlet' => $outlet,
                'Ca' => ($hh < 14) ? '1' : '2',
            ]);
            $unpaidCount++;
        }
    }
    $stats['unpaid_service_bills'] = ['count' => $unpaidCount, 'services' => ['RM', 'MB', 'LA', 'FB']];

    // ---------------------------------------------------------------------
    // SCENARIO 6: RECEPTION_CASHIER_SHIFT (tpl#55) & DEPOSITS_SUMMARY (tpl#57)
    // 42 FO payments on sysDate: 28 Deposits (pack2='DPR') + 10 Cashier + 4 Refunds
    // ---------------------------------------------------------------------
    $depositTargetRooms = $arrCreatedRooms;
    if ($depositDepSameMonth) {
        // Guarantee next-month departure so DEPOSITS_SUMMARY p_option=1 matches even if sysDate is early in a month
        $depBkId = $insertBooking([
            'booking_name' => "{$PREFIX}DEP_NEXTMONTH_BK",
            'arrival_date' => $depositFallbackArrDate,
            'departure_date' => $depositFallbackDepDate,
            'num_of_days' => 3,
            'booking_date' => $sysDate,
            'status' => 0,
            'company_id' => $companies[0],
            'market_id' => $marketCorp,
            'customer_source_id' => $sourceDirect,
            'note' => "{$PREFIX}Next-month booking for DEPOSITS_SUMMARY p_option=1",
        ]);
        $depRoomNo = $allocateRooms(1, $depositFallbackArrDate, $depositFallbackDepDate, true)[0];
        $depRoomId = "{$PREFIX}DEP_NM_R01";
        $insertRoom($depRoomId, $depBkId, $depRoomNo, [
            'arrival_date' => $depositFallbackArrDate,
            'departure_date' => $depositFallbackDepDate,
            'CheckoutDate' => $depositFallbackDepDate,
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'status' => 0,
        ]);
        $depGuestId = $insertGuest("{$PREFIX}DEP_NM_G01", "{$PREFIX}DepNextMonth_Guest");
        $attachGuest($depRoomId, $depGuestId, ['is_primary' => 1, 'status' => 0]);
        $depositTargetRooms = [[
            'booking_id' => $depBkId,
            'room_id' => $depRoomId,
            'room_number' => $depRoomNo,
            'company_id' => $companies[0],
            'guest_id' => $depGuestId,
            'guest_name' => "{$PREFIX}DepNextMonth_Guest",
        ]];
    }

    $depositMethods = [$pmCash, $pmCard, $pmTransfer, $pmCityLedger, $pmVoucher];
    $depositAmounts = [500000, 1000000, 1500000, 2000000, 2500000, 3000000, 3500000, 4500000];
    $depositCount = 0;

    // 6a. 28 Deposit rows (pack2='DPR', pack4=NULL) -> populates BOTH DEPOSITS_SUMMARY and RECEPTION_CASHIER_SHIFT
    for ($i = 0; $i < 28; $i++) {
        $ctx = $depositTargetRooms[$i % count($depositTargetRooms)];
        $pmCode = $depositMethods[$i % count($depositMethods)];
        $amt = (float) $depositAmounts[$i % count($depositAmounts)];
        $isUsed = ($i >= 18); // 18 'Chưa sử dụng' (payment_id=NULL) + 10 'Đã sử dụng'
        $hh = 7 + (int) floor($i / 2);
        $mm = ($i * 13) % 60;
        $shift = ($hh < 14) ? '1' : '2';

        $db->table('payments')->insert([
            'booking_id' => $ctx['booking_id'],
            'booking_room_id' => $ctx['room_id'],
            'guest_id' => $ctx['guest_id'],
            'company_id' => $ctx['company_id'],
            'date' => $sysDate,
            'open_time' => sprintf('%02d:%02d:00', $hh, $mm),
            'guest_display' => $ctx['guest_name'],
            'description' => sprintf('%sDATCOC_%02d Đặt cọc phòng %s (%s)', $PREFIX, $i + 1, $ctx['room_number'], $isUsed ? 'Đã sử dụng' : 'Chưa sử dụng'),
            'amount' => $amt,
            'currency' => 'VND',
            'pack2' => 'DPR',
            'pack4' => null,
            'payment_id' => $isUsed ? (9945001 + ($i - 18)) : null,
            'payment_method_id' => $pmCode,
            'status' => 1,
            'edit_flag' => 0,
            'department_id' => 'FO',
            'outlet' => '',
            'username' => 'admin',
            'created_by' => 'admin',
            'shift' => $shift,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $depositCount++;
    }

    // 6b. 10 Cashier ('Thu Ngân') rows across CA, CD, BT, AC (incl. 3 AC City Ledger rows)
    $cashierMethods = [$pmCash, $pmCard, $pmTransfer, $pmCityLedger, $pmCash, $pmCard, $pmTransfer, $pmCityLedger, $pmCash, $pmCityLedger];
    $cashierCount = 0;
    for ($i = 0; $i < 10; $i++) {
        $ctx = $ciCreatedRooms[$i % count($ciCreatedRooms)];
        $pmCode = $cashierMethods[$i];
        $amt = (float) (900000 + $i * 250000);
        $hh = 9 + $i;
        $mm = ($i * 17) % 60;
        $shift = ($hh < 14) ? '1' : '2';

        $db->table('payments')->insert([
            'booking_id' => $ctx['booking_id'],
            'booking_room_id' => $ctx['room_id'],
            'guest_id' => $ctx['guest_id'],
            'company_id' => $ctx['company_id'],
            'date' => $sysDate,
            'open_time' => sprintf('%02d:%02d:00', $hh, $mm),
            'guest_display' => $ctx['guest_name'],
            'description' => sprintf('%sTHUNGAN_%02d Thu tiền lưu trú phòng %s (%s)', $PREFIX, $i + 1, $ctx['room_number'], $pmCode),
            'amount' => $amt,
            'currency' => 'VND',
            'pack2' => null,
            'pack4' => null,
            'payment_id' => 9946001 + $i,
            'payment_method_id' => $pmCode,
            'status' => 1,
            'edit_flag' => 0,
            'department_id' => 'FO',
            'outlet' => '',
            'username' => 'admin',
            'created_by' => 'admin',
            'shift' => $shift,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $cashierCount++;
    }

    // 6c. 4 Refund ('Hoàn Trả', amount < 0) rows across CA, BT, CD
    $refundMethods = [$pmCash, $pmTransfer, $pmCard, $pmCash];
    $refundCount = 0;
    for ($i = 0; $i < 4; $i++) {
        $ctx = $ciCreatedRooms[(10 + $i) % count($ciCreatedRooms)];
        $pmCode = $refundMethods[$i];
        $amt = (float) -(350000 + $i * 150000);
        $hh = 15 + $i;
        $mm = 10 + $i * 12;

        $db->table('payments')->insert([
            'booking_id' => $ctx['booking_id'],
            'booking_room_id' => $ctx['room_id'],
            'guest_id' => $ctx['guest_id'],
            'company_id' => $ctx['company_id'],
            'date' => $sysDate,
            'open_time' => sprintf('%02d:%02d:00', $hh, $mm),
            'guest_display' => $ctx['guest_name'],
            'description' => sprintf('%sHOANTRA_%02d Hoàn trả tiền cọc dư phòng %s', $PREFIX, $i + 1, $ctx['room_number']),
            'amount' => $amt,
            'currency' => 'VND',
            'pack2' => null,
            'pack4' => null,
            'payment_id' => 9946101 + $i,
            'payment_method_id' => $pmCode,
            'status' => 1,
            'edit_flag' => 0,
            'department_id' => 'FO',
            'outlet' => '',
            'username' => 'admin',
            'created_by' => 'admin',
            'shift' => '2',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $refundCount++;
    }
    $stats['cashier_and_deposits'] = [
        'deposits' => $depositCount,
        'cashier' => $cashierCount,
        'refunds' => $refundCount,
        'total_payments' => $depositCount + $cashierCount + $refundCount,
    ];

    // ---------------------------------------------------------------------
    // SCENARIO 7: CANCELLED_BOOKINGS (tpl#10 — A4 landscape & .booking-grid)
    // 20 cancelled bookings (status=3, cancelled on sysDate) with 1–2 cancelled rooms each (32 rooms)
    // ---------------------------------------------------------------------
    $cnRoomCountPerBooking = [];
    for ($i = 0; $i < 20; $i++) {
        $cnRoomCountPerBooking[] = ($i % 5 < 3) ? 2 : 1; // 12x2 + 8x1 = 32 rooms
    }
    $totalCnRooms = array_sum($cnRoomCountPerBooking);
    $cnRooms = $allocateRooms($totalCnRooms, $uatArrDate, $uatDepDate, false); // cancelled rooms do not occupy inventory
    $cnRoomOffset = 0;

    for ($i = 0; $i < 20; $i++) {
        $seq = $i + 1;
        $arrFuture = Carbon::parse($sysDate)->addDays(3 + ($i % 12))->toDateString();
        $nights = 2 + ($i % 3);
        $depFuture = Carbon::parse($arrFuture)->addDays($nights)->toDateString();
        $cancelAt = sprintf('%s %02d:%02d:00', $sysDate, 8 + (int) floor($i / 2), ($i * 19) % 60);
        $reasonId = $cancelReasonIds !== [] ? $cancelReasonIds[$i % count($cancelReasonIds)] : null;
        $cancelRegStatus = $cancelRegStatuses[$i % count($cancelRegStatuses)];
        $cancelNote = sprintf('%sCANCEL_BK_%02d - Khách thay đổi kế hoạch công tác', $PREFIX, $seq);

        $bkId = $insertBooking([
            'booking_name' => sprintf('%sCANCEL_BK_%02d', $PREFIX, $seq),
            'arrival_date' => $arrFuture,
            'departure_date' => $depFuture,
            'num_of_days' => $nights,
            'booking_date' => Carbon::parse($sysDate)->subDays(5 + ($i % 7))->toDateString(),
            'status' => 3, // Deleted/Cancelled
            'registration_status_id' => $cancelRegStatus,
            'company_id' => $companies[$i % 3],
            'market_id' => ($i % 2 === 0) ? $marketOta : $marketCorp,
            'customer_source_id' => ($i % 2 === 0) ? $sourceAgoda : $sourceDirect,
            'note' => $cancelNote,
        ]);

        // Booking-level cancel log (consumed by rpt_cancelled_bookings)
        $db->table('booking_cancel_logs')->insert([
            'cancel_type' => 'booking',
            'booking_id' => $bkId,
            'booking_room_id' => null,
            'cancel_reason_id' => $reasonId,
            'note' => $cancelNote,
            'cancelled_by_user_id' => 1,
            'cancelled_by_username' => 'admin',
            'cancelled_at' => $cancelAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        for ($r = 0; $r < $cnRoomCountPerBooking[$i]; $r++) {
            $rn = $cnRooms[$cnRoomOffset++];
            $roomId = sprintf('%sCN_R%02d', $PREFIX, $cnRoomOffset);
            $rate = $ratePalette[($cnRoomOffset - 1) % count($ratePalette)];

            $insertRoom($roomId, $bkId, $rn, [
                'arrival_date' => $arrFuture,
                'departure_date' => $depFuture,
                'CheckoutDate' => $depFuture,
                'NumOfDays' => $nights,
                'ActutalNumOfDays' => $nights,
                'adults' => 2,
                'children_qty' => ($r === 1) ? 1 : 0,
                'rate' => $rate,
                'rate_code' => 'STANDARD',
                'status' => 3,
                'reason' => $cancelNote,
                'note' => $cancelNote,
            ]);

            // Room-level cancel log (consumed by MANAGEMENT_REVENUE_STATISTICS KPI-15)
            $db->table('booking_cancel_logs')->insert([
                'cancel_type' => 'room',
                'booking_id' => $bkId,
                'booking_room_id' => $roomId,
                'cancel_reason_id' => $reasonId,
                'note' => $cancelNote,
                'cancelled_by_user_id' => 1,
                'cancelled_by_username' => 'admin',
                'cancelled_at' => $cancelAt,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
    $stats['cancelled_bookings'] = ['bookings' => 20, 'rooms' => $cnRoomOffset];

    // ---------------------------------------------------------------------
    // SCENARIO 8: MANAGEMENT_REVENUE_STATISTICS (tpl#75 — 31-day horizontal chunking)
    //             & TOTAL_REVENUE (tpl#65 — SVG pie chart)
    // 31 consecutive days (revFromDate..revToDate, e.g. 2026-08-01..2026-08-31)
    // Anchor stay checkout to revFromDate+2 so it never adds an extra row to CHECKED_OUT_GUESTS on prevDate.
    // ---------------------------------------------------------------------
    $revStayDepDate = $revFromCarbon->copy()->addDays(2)->toDateString();
    $revRoom = $allocateRooms(1, $revFromDate, $revStayDepDate, true)[0];
    $revBkId = $insertBooking([
        'booking_name' => "{$PREFIX}REV31_MULTIDAY",
        'arrival_date' => $revFromDate,
        'departure_date' => $revStayDepDate,
        'num_of_days' => 2,
        'booking_date' => $revFromDate,
        'status' => 2,
        'company_id' => $companies[2],
        'market_id' => $marketCorp,
        'customer_source_id' => $sourceDirect,
        'note' => "{$PREFIX}31-day synthetic revenue fixture for horizontal chunking & SVG pie chart",
    ]);
    $revRoomId = "{$PREFIX}REV31_R01";
    $insertRoom($revRoomId, $revBkId, $revRoom, [
        'arrival_date' => $revFromDate,
        'actual_arrival_date' => $revFromDate,
        'departure_date' => $revStayDepDate,
        'CheckoutDate' => $revStayDepDate,
        'NumOfDays' => 2,
        'ActutalNumOfDays' => 2,
        'rate' => 1200000,
        'rate_code' => 'CORP',
        'status' => 2,
        'note' => "{$PREFIX}31-day revenue anchor room",
    ]);
    $revGuestId = $insertGuest("{$PREFIX}REV31_G01", "{$PREFIX}Rev31_Guest", ['guest_status' => 2]);
    $attachGuest($revRoomId, $revGuestId, [
        'is_primary' => 1,
        'actual_arrival_date' => $revFromDate,
        'actual_arrival_time' => '14:00:00',
        'actual_checkout_date' => $revStayDepDate,
        'actual_checkout_time' => '11:30:00',
        'status' => 2,
    ]);

    $extraCycle = [
        ['dept' => 'FO', 'svc' => 'EB', 'outlet' => '', 'amt' => 300000, 'label' => 'Extra Bed'],
        ['dept' => 'FO', 'svc' => 'LO', 'outlet' => '', 'amt' => 420000, 'label' => 'Late Checkout'],
        ['dept' => 'FO', 'svc' => 'PU', 'outlet' => '', 'amt' => 350000, 'label' => 'Airport Pickup'],
        ['dept' => 'FB', 'svc' => 'RB', 'outlet' => $fbOutlet1, 'amt' => 240000, 'label' => 'Restaurant Beverage'],
        ['dept' => 'FB', 'svc' => 'BF', 'outlet' => $fbOutlet1, 'amt' => 180000, 'label' => 'Standalone Breakfast'],
        ['dept' => 'FB', 'svc' => 'FB', 'outlet' => $fbOutlet2, 'amt' => 460000, 'label' => 'FB Other Service'],
    ];

    $revBillCount = 0;
    $revTotalPaid = 0.0;

    for ($day = 0; $day < 31; $day++) {
        $dt = $revFromCarbon->copy()->addDays($day)->toDateString();
        $isUnpaidCtmSample = ($dt === $prevDate); // 1 unpaid bill on prevDate for TOTAL_REVENUE CTM row without touching sysDate UNPAID_SERVICE_BILLS

        // Bill 1: RM parent bill split into RM + BF detail lines + room_night_bills
        $rmGross = (float) (1100000 + ($day % 5) * 100000);
        $bfPart = 180000.0;
        $rmPart = $rmGross - $bfPart;
        [$origRm, $scRm, $taxRm] = $taxSplit($rmPart);
        [$origBf, $scBf, $taxBf] = $taxSplit($bfPart);

        $rmBillId = (int) $db->table('service_bills')->insertGetId([
            'Date' => "{$dt} 23:30:00",
            'OpenTime' => '23:30',
            'Guest' => "{$PREFIX}Rev31_Guest",
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'DescriptionServive' => "{$PREFIX}REV31_{$dt}_RM Room Night + BF Split",
            'Quantity' => 1,
            'Amount' => $rmGross,
            'TotalAmount0' => $rmGross,
            'ServiceCharge' => 5,
            'SpecialTax' => 0,
            'Tax' => 8,
            'Currency' => 'VND',
            'Exchange' => 1,
            'Edit' => 0,
            'Folio' => '1',
            'PaymentId' => $PAY_REV31_ID,
            'RegisterId1' => $revBkId,
            'RentalRoomId1' => $revRoomId,
            'RegisterID2' => $revBkId,
            'RentalRoomId2' => $revRoomId,
            'CompanyId2' => $companies[2],
            'Username' => 'admin',
            'Status' => 2,
            'Outlet' => '',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $db->table('service_bill_details')->insert([
            [
                'BillServiceId' => $rmBillId,
                'Ma' => 1,
                'DepartmentId' => 'FO',
                'ServiceId' => 'RM',
                'DescriptionServive' => "{$PREFIX}REV31_{$dt}_RM (Room)",
                'OriginalRate' => $origRm,
                'OriginalAmount' => $origRm,
                'Quantity' => 1,
                'ServiceCharge' => 5,
                'ServiceChargeAmount' => $scRm,
                'SpecialTax' => 0,
                'SpecialTaxAmount' => 0,
                'Tax' => 8,
                'TaxAmount' => $taxRm,
                'Amount' => $rmPart,
                'Currency' => 'VND',
                'Exchange' => 1,
            ],
            [
                'BillServiceId' => $rmBillId,
                'Ma' => 2,
                'DepartmentId' => 'FB',
                'ServiceId' => 'BF',
                'DescriptionServive' => "{$PREFIX}REV31_{$dt}_BF (Breakfast Split)",
                'OriginalRate' => $origBf,
                'OriginalAmount' => $origBf,
                'Quantity' => 1,
                'ServiceCharge' => 5,
                'ServiceChargeAmount' => $scBf,
                'SpecialTax' => 0,
                'SpecialTaxAmount' => 0,
                'Tax' => 8,
                'TaxAmount' => $taxBf,
                'Amount' => $bfPart,
                'Currency' => 'VND',
                'Exchange' => 1,
            ],
        ]);
        $db->table('room_night_bills')->insert([
            'bill_id' => $rmBillId,
            'adult' => 2,
            'child' => 0,
            'is_room_night' => 1,
            'breakfast_amount' => $bfPart,
            'extrabed_amount' => 0,
            'date' => $dt,
            'room' => $revRoom,
            'room_type_id' => $roomClassFor($revRoom),
            'rate_code' => 'CORP',
            'rate' => $rmGross,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $revTotalPaid += $rmGross;
        $revBillCount++;

        // Bill 2: Restaurant Food (RF) at FB Outlet
        $rfAmt = (float) (360000 + ($day % 4) * 60000);
        $insertSingleLineBill([
            'Date' => "{$dt} 19:15:00",
            'OpenTime' => '19:15',
            'Guest' => "{$PREFIX}Rev31_Guest",
            'DepartmentId' => 'FB',
            'ServiceId' => 'RF',
            'DescriptionServive' => "{$PREFIX}REV31_{$dt}_RF Restaurant Food",
            'Amount' => $rfAmt,
            'PaymentId' => $PAY_REV31_ID,
            'RegisterId1' => $revBkId,
            'RentalRoomId1' => $revRoomId,
            'RegisterID2' => $revBkId,
            'RentalRoomId2' => $revRoomId,
            'CompanyId2' => $companies[2],
            'Status' => 2,
            'Outlet' => $fbOutlet1,
        ]);
        $revTotalPaid += $rfAmt;
        $revBillCount++;

        // Bill 3: Housekeeping (MB / LA / BR rotation)
        $hkSvc = ($day % 5 === 0) ? 'BR' : (($day % 2 === 0) ? 'MB' : 'LA');
        $hkAmt = ($hkSvc === 'BR') ? 220000.0 : (($hkSvc === 'MB') ? 115000.0 : 165000.0);
        $insertSingleLineBill([
            'Date' => "{$dt} 14:30:00",
            'OpenTime' => '14:30',
            'Guest' => "{$PREFIX}Rev31_Guest",
            'DepartmentId' => 'HK',
            'ServiceId' => $hkSvc,
            'DescriptionServive' => "{$PREFIX}REV31_{$dt}_{$hkSvc} Housekeeping Service",
            'Amount' => $hkAmt,
            'PaymentId' => $PAY_REV31_ID,
            'RegisterId1' => $revBkId,
            'RentalRoomId1' => $revRoomId,
            'RegisterID2' => $revBkId,
            'RentalRoomId2' => $revRoomId,
            'CompanyId2' => $companies[2],
            'Status' => 2,
            'Outlet' => '',
        ]);
        $revTotalPaid += $hkAmt;
        $revBillCount++;

        // Bill 4: Rotating FO/FB extra service (EB, LO, PU, RB, BF standalone, FB other)
        $ex = $extraCycle[$day % count($extraCycle)];
        $exPaid = ! $isUnpaidCtmSample;
        $insertSingleLineBill([
            'Date' => "{$dt} 16:45:00",
            'OpenTime' => '16:45',
            'Guest' => "{$PREFIX}Rev31_Guest",
            'DepartmentId' => $ex['dept'],
            'ServiceId' => $ex['svc'],
            'DescriptionServive' => "{$PREFIX}REV31_{$dt}_{$ex['svc']} {$ex['label']}",
            'Amount' => (float) $ex['amt'],
            'PaymentId' => $exPaid ? $PAY_REV31_ID : null,
            'RegisterId1' => $revBkId,
            'RentalRoomId1' => $revRoomId,
            'RegisterID2' => $revBkId,
            'RentalRoomId2' => $revRoomId,
            'CompanyId2' => $companies[2],
            'Status' => $exPaid ? 2 : 1,
            'Outlet' => $ex['outlet'],
        ]);
        if ($exPaid) {
            $revTotalPaid += (float) $ex['amt'];
        }
        $revBillCount++;
    }

    // Settling payment for 31-day revenue anchored on revFromDate (NOT sysDate -> keeps cashier shift clean)
    $db->table('payments')->insert([
        'booking_id' => $revBkId,
        'booking_room_id' => $revRoomId,
        'guest_id' => $revGuestId,
        'company_id' => $companies[2],
        'date' => $revFromDate,
        'open_time' => '12:00:00',
        'guest_display' => "{$PREFIX}Rev31_Guest",
        'description' => "{$PREFIX}REV31 Paid Revenue Settlement ({$revFromDate}..{$revToDate})",
        'amount' => $revTotalPaid,
        'currency' => 'VND',
        'payment_id' => $PAY_REV31_ID,
        'payment_method_id' => $pmTransfer,
        'status' => 1,
        'edit_flag' => 0,
        'department_id' => 'FO',
        'outlet' => $fbOutlet1,
        'username' => 'admin',
        'created_by' => 'admin',
        'shift' => '1',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $stats['revenue_31d'] = ['days' => 31, 'bills' => $revBillCount, 'paid_total' => $revTotalPaid];
});

// =========================================================================
// 6. PRINT UAT SUMMARY TABLE WITH EXACT REPORT PARAMETERS
// =========================================================================
$fmtVi = static fn (string $iso): string => Carbon::parse($iso)->format('d/m/Y');

echo "\nSeeded {$PREFIX}* Waves 1–3 report pagination UAT fixtures on {$targetLabel} (system_date={$sysDate})!\n";
echo str_repeat('=', 116)."\n";
echo sprintf("%-30s | %-6s | %-25s | %s\n", 'REPORT CODE', 'TPL', 'DATE WINDOW (dd/mm/yyyy)', 'KEY PARAMETERS & EXPECTED ROWS');
echo str_repeat('-', 116)."\n";
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'ARRIVING_ROOMS',
    'tpl#1',
    $fmtVi($uatArrDate).' .. '.$fmtVi($uatArrDate),
    "p_show_main_guest=1 -> {$stats['arriving_rooms']['rooms']} rooms / 6 bk (p_show_main_guest=0 -> {$stats['arriving_rooms']['guests']} guests)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'DEPARTING_ROOMS',
    'tpl#3',
    $fmtVi($uatDepDate).' .. '.$fmtVi($uatDepDate),
    "p_show_main_guest=1 -> {$stats['arriving_rooms']['rooms']} rooms / 6 bk (p_show_main_guest=0 -> {$stats['arriving_rooms']['guests']} guests)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'CHECKED_IN_GUESTS',
    'tpl#2',
    $fmtVi($sysDate).' .. '.$fmtVi($sysDate),
    "{$stats['checked_in_guests']['rooms']} rooms / {$stats['checked_in_guests']['guests']} guest rows (incl. 4x4 & 1x18 merged RentalRoomId)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'CHECKED_OUT_GUESTS',
    'tpl#17',
    $fmtVi($prevDate).' .. '.$fmtVi($prevDate),
    "{$stats['checked_out_guests']['rooms']} rooms / {$stats['checked_out_guests']['guests']} guest rows (VN / Foreign / Other)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'VIP_GUESTS',
    'tpl#44',
    $fmtVi($uatArrDate).' .. '.$fmtVi($uatDepDate),
    "p_guest_type=0 -> {$stats['vip_guests']['guests']} VIP guests (".implode(', ', $stats['vip_guests']['types']).')'
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'NO_SHOW_BY_DAY',
    'tpl#15',
    $fmtVi($noShowFrom).' .. '.$fmtVi($noShowTo),
    "p_type=2 -> {$stats['no_show_by_day']['total']} rows across 3 days ({$stats['no_show_by_day']['charge']} Charge, {$stats['no_show_by_day']['no_charge']} No Charge)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'UNPAID_SERVICE_BILLS',
    'tpl#48',
    $fmtVi($sysDate).' .. '.$fmtVi($sysDate),
    "{$stats['unpaid_service_bills']['count']} unpaid bills across 4 services (RM, MB, LA, FB)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'RECEPTION_CASHIER_SHIFT',
    'tpl#55',
    $fmtVi($sysDate).' .. '.$fmtVi($sysDate),
    "p_department=FO, p_view_deposit=1 -> {$stats['cashier_and_deposits']['total_payments']} rows ({$stats['cashier_and_deposits']['cashier']} Thu Ngân, {$stats['cashier_and_deposits']['deposits']} Đặt cọc, {$stats['cashier_and_deposits']['refunds']} Hoàn Trả, AC City Ledger)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'DEPOSITS_SUMMARY',
    'tpl#57',
    $fmtVi($sysDate).' .. '.$fmtVi($sysDate),
    "p_option=1 (or 3) -> {$stats['cashier_and_deposits']['deposits']} deposit rows (18 Chưa sử dụng, 10 Đã sử dụng)"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'CANCELLED_BOOKINGS',
    'tpl#10',
    $fmtVi($sysDate).' .. '.$fmtVi($sysDate),
    "p_view_type=CancelDate -> p_show_room_info=0: {$stats['cancelled_bookings']['bookings']} bookings | p_show_room_info=1: {$stats['cancelled_bookings']['rooms']} rooms"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'MANAGEMENT_REVENUE_STATISTICS',
    'tpl#75',
    $fmtVi($revFromDate).' .. '.$fmtVi($revToDate),
    "31 daily columns (35 cols total -> horizontal chunking) from {$stats['revenue_31d']['bills']} daily bills"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'TOTAL_REVENUE',
    'tpl#65',
    $fmtVi($revFromDate).' .. '.$fmtVi($revToDate),
    "31 daily rows + MTD/YTD/CTM + colorful SVG pie chart (Outlets: {$fbOutlet1}, {$fbOutlet2})"
);
echo sprintf(
    "%-30s | %-6s | %-25s | %s\n",
    'STARLET_ROOM_FORECAST',
    'tpl#74',
    $fmtVi($noShowFrom).' .. '.$fmtVi($vipDepDate),
    'Covers checked-in, arriving, departing, VIP, and no-show forecast windows'
);
echo str_repeat('=', 116)."\n";
echo "To clean all seeded data: php database/testing/seed_uat_report_pagination_waves1_to_3.php --database={$connectionName} --clean\n";
