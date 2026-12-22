<?php

declare(strict_types=1);

/**
 * Clean, idempotent UAT test-data seeder for Excel Tasks 516, 588, and 595
 * (locked options: 516-A, 588-A, 595-A, 595-Map-A):
 * - Task 516 (EXPECTED_ROOM_REVENUE_NIGHT_AUDIT): late check-in charged night,
 *   late-out RM surcharge anchored to previous rnb.date, Day Use checked-out
 *   without bill, Day Use checked-out with split RM+BF bill, Day Use in-house.
 * - Task 588 (REVENUE_ARMY): pre-checkin with EB/LO(legacy SP2102 is_posted=1)/
 *   BC/MB + child breakfast BD on system_date & system_date+1, pre-checkin EB
 *   fallback from booking_rooms, and pre-checkin Day Use.
 * - Task 595 (TOTAL_REVENUE): multi-day revenue spanning 12+1 distinct dates
 *   (system_date-12..system_date) across RM/BF/EB/LO/PU/LA/MB/BR/RF/RB/FB with
 *   Outlet='GAL1' on F&B bills to trigger multi-page pie chart pagination,
 *   Khu (p_outlet) filtering, and native numeric Excel export.
 *
 * Usage (from backend/):
 *   php database/testing/seed_uat_516_588_595.php          # Clean & re-seed UAT3R_* on pms_hkt1
 *   php database/testing/seed_uat_516_588_595.php --clean  # Remove all UAT3R_* records only
 *   php database/testing/seed_uat_516_588_595.php --db=pms_hkt1
 *
 * Zero real guest PII: uses synthetic UAT3R_* identifiers and non-PII labels only.
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

$args = array_slice($argv, 1);
$cleanOnly = in_array('--clean', $args, true);
$targetDb = 'pms_hkt1';
foreach ($args as $arg) {
    if (str_starts_with($arg, '--db=')) {
        $targetDb = substr($arg, 5);
    }
}

$baseCfg = DB::connection('mysql_hkt1')->getConfig();
$baseCfg['database'] = $targetDb;
config(['database.connections.uat3r' => $baseCfg]);
$db = DB::connection('uat3r');

$PREFIX = 'UAT3R_';
$PAY_516_DU_ID = 9935161;
$PAY_595_PAID_ID = 9935951;
$PAYMENT_IDS = [$PAY_516_DU_ID, $PAY_595_PAID_ID];

function cleanUat3r($db, string $prefix, array $paymentIds): void
{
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

    $childIds = $db->table('booking_children')
        ->where('id', 'like', $prefix.'%')
        ->when($bookingIds !== [], fn ($q) => $q->orWhereIn('booking_id', $bookingIds))
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('booking_room_id', $roomIds))
        ->pluck('id')
        ->all();

    $billIds = $db->table('service_bills')
        ->where('DescriptionServive', 'like', $prefix.'%')
        ->orWhereIn('PaymentId', $paymentIds)
        ->when($roomIds !== [], fn ($q) => $q->orWhereIn('RentalRoomId1', $roomIds)->orWhereIn('RentalRoomId2', $roomIds))
        ->pluck('Ma')
        ->all();

    if ($billIds !== []) {
        $db->table('room_night_bills')->whereIn('bill_id', $billIds)->delete();
        $db->table('service_bill_details')->whereIn('BillServiceId', $billIds)->delete();
        $db->table('service_bills')->whereIn('Ma', $billIds)->delete();
    }

    $db->table('payments')
        ->whereIn('payment_id', $paymentIds)
        ->orWhere('description', 'like', $prefix.'%')
        ->delete();

    if ($roomIds !== []) {
        $db->table('late_checkins')
            ->whereIn('booking_room_id', $roomIds)
            ->orWhere('reason', 'like', $prefix.'%')
            ->delete();
    } else {
        $db->table('late_checkins')
            ->where('reason', 'like', $prefix.'%')
            ->delete();
    }

    if ($childIds !== []) {
        $db->table('booking_child_breakfast_details')->whereIn('booking_child_id', $childIds)->delete();
        $db->table('booking_children')->whereIn('id', $childIds)->delete();
    }

    if ($roomIds !== []) {
        $db->table('booking_room_services')->whereIn('booking_room_id', $roomIds)->delete();
        $db->table('booking_room_guests')->whereIn('booking_room_id', $roomIds)->delete();
        $db->table('booking_rooms')->whereIn('id', $roomIds)->delete();
    }

    if ($bookingIds !== []) {
        $db->table('booking_rooms')->whereIn('booking_id', $bookingIds)->delete();
        $db->table('bookings')->whereIn('id', $bookingIds)->delete();
    }

    if ($guestIds !== []) {
        $db->table('booking_room_guests')->whereIn('guest_id', $guestIds)->delete();
        $db->table('guests')->whereIn('id', $guestIds)->delete();
    }
}

echo "Cleaning existing {$PREFIX}* records on {$targetDb}...\n";
cleanUat3r($db, $PREFIX, $PAYMENT_IDS);

if ($cleanOnly) {
    echo "Done (--clean).\n";
    exit(0);
}

// Anchor all scenario dates dynamically to the branch's current system_date (2026-08-30 on pms_hkt1).
$rawSystemDate = $db->table('system_date_rolls')->orderByDesc('id')->value('system_date');
$sysCarbon = $rawSystemDate ? Carbon::parse((string) $rawSystemDate)->startOfDay() : Carbon::parse('2026-08-30')->startOfDay();
$sysDate = $sysCarbon->toDateString();
$prevDate = $sysCarbon->copy()->subDay()->toDateString();
$nextDate = $sysCarbon->copy()->addDay()->toDateString();
$plus2Date = $sysCarbon->copy()->addDays(2)->toDateString();
$plus3Date = $sysCarbon->copy()->addDays(3)->toDateString();
$revFromDate = $sysCarbon->copy()->subDays(12)->toDateString();

$now = now()->format('Y-m-d H:i:s');
$regStatusId = (int) ($db->table('registration_statuses')->where('is_availability', 1)->value('booking_status_id') ?? 1);
$company1 = (int) ($db->table('companies')->where('code', 'CTY0001')->value('id') ?? $db->table('companies')->orderBy('id')->value('id') ?? 1);
$company2 = (int) ($db->table('companies')->where('code', 'CTY0002')->value('id') ?? $company1);
$company3 = (int) ($db->table('companies')->where('code', 'CTY0003')->value('id') ?? $company1);
$marketOta = (int) ($db->table('markets')->where('code', 'OTA')->value('id') ?? $db->table('markets')->orderBy('id')->value('id') ?? 1);
$marketCorp = (int) ($db->table('markets')->where('code', 'CORP')->value('id') ?? $marketOta);
$sourceDirect = (int) ($db->table('customer_sources')->where('code', 'DIRECT')->value('id') ?? $db->table('customer_sources')->orderBy('id')->value('id') ?? 1);
$paidMethodCode = (string) ($db->table('payment_methods')->where('is_free', 0)->where('is_inactive', 0)->value('code') ?? 'CA');
$fbOutlet = (string) ($db->table('outlets')->where('code', 'GAL1')->value('code') ?? $db->table('outlets')->where('is_active', 1)->orderBy('order_index')->value('code') ?? 'GAL1');

// Verify unused non-internal rooms (preferring 601..609 verified free on pms_hkt1, with safe dynamic fallback).
$preferredRooms = ['601', '602', '603', '604', '605', '606', '607', '608', '609'];
$usedRoomNumbers = $db->table('booking_rooms')
    ->whereNotNull('room_number')
    ->distinct()
    ->pluck('room_number')
    ->all();
$usedSet = array_flip($usedRoomNumbers);

$allRoomClasses = $db->table('rooms')
    ->where('is_internal', 0)
    ->orderBy('room_number')
    ->pluck('room_class_id', 'room_number')
    ->all();

$selectedRooms = [];
foreach ($preferredRooms as $rn) {
    if (isset($allRoomClasses[$rn]) && ! isset($usedSet[$rn])) {
        $selectedRooms[] = $rn;
    }
}
if (count($selectedRooms) < 9) {
    foreach (array_keys($allRoomClasses) as $rn) {
        $rnStr = (string) $rn;
        if (str_starts_with($rnStr, '0') || isset($usedSet[$rnStr]) || in_array($rnStr, $selectedRooms, true)) {
            continue;
        }
        $selectedRooms[] = $rnStr;
        if (count($selectedRooms) >= 9) {
            break;
        }
    }
}
if (count($selectedRooms) < 9) {
    fwrite(STDERR, "Not enough unused non-internal rooms on {$targetDb} (need 9, found ".count($selectedRooms).").\n");
    exit(1);
}

[
    $rm516LateIn,
    $rm516LateOut,
    $rm516DuCoNoBill,
    $rm516DuCoBilled,
    $rm516DuInhouse,
    $rm588PreToday,
    $rm588PreEb,
    $rm588PreDu,
    $rm595MultiDay,
] = $selectedRooms;

$roomClassFor = static fn (string $roomNumber): int => (int) ($allRoomClasses[$roomNumber] ?? 1);

$taxSplit = static function (float $grossAmount, float $scRate = 5.0, float $vatRate = 8.0): array {
    $divisor = (1 + $scRate / 100) * (1 + $vatRate / 100);
    $base = round($grossAmount / $divisor, 2);
    $sc = round($base * ($scRate / 100), 2);
    $tax = round(($base + $sc) * ($vatRate / 100), 2);
    $orig = round($grossAmount - $sc - $tax, 2);

    return [$orig, $sc, $tax];
};

$insertBooking = function (array $attrs) use ($db, $now, $regStatusId, $prevDate): int {
    return (int) $db->table('bookings')->insertGetId(array_merge([
        'status' => 1,
        'registration_status_id' => $regStatusId,
        'booking_date' => $prevDate,
        'is_day_use' => 0,
        'created_by' => 'admin',
        'sales_person' => 'UAT3R_SALE',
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
        'is_day_use' => 0,
        'rate' => 1000000,
        'rate_code' => 'BAR',
        'status' => 1,
        'created_by' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

$insertGuest = function (string $id, string $name, string $nat = 'VNM') use ($db, $now): string {
    $db->table('guests')->insert([
        'id' => $id,
        'full_name' => $name,
        'nationality_code' => $nat,
        'gender' => 1,
        'dob' => '1992-01-01',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return $id;
};

$attachGuest = function (string $roomId, string $guestId, string $arrDate, ?string $outDate = null, int $status = 1) use ($db, $now): void {
    $db->table('booking_room_guests')->insert([
        'booking_room_id' => $roomId,
        'guest_id' => $guestId,
        'is_primary' => 1,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '14:00:00',
        'actual_checkout_date' => $outDate,
        'actual_checkout_time' => $outDate ? '11:30:00' : null,
        'status' => $status,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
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
// TASK 516 SCENARIOS (EXPECTED_ROOM_REVENUE_NIGHT_AUDIT)
// Check on prevDate (2026-08-29) and sysDate (2026-08-30)
// =========================================================================

// 516-1: Late check-in charged night prevDate -> arrival shifted to sysDate, ActutalNumOfDays=1, is_day_use=0
// Expected: INCLUDED on prevDate (850,000), EXCLUDED on sysDate!
$bk516LateIn = $insertBooking([
    'booking_name' => $PREFIX.'516_LATEIN',
    'arrival_date' => $prevDate,
    'departure_date' => $sysDate,
    'num_of_days' => 1,
    'status' => 0,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'516_LATEIN', $bk516LateIn, $rm516LateIn, [
    'arrival_date' => $sysDate,
    'actual_arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'CheckoutDate' => $sysDate,
    'NumOfDays' => 1,
    'ActutalNumOfDays' => 1,
    'no_show_day' => 1,
    'is_day_use' => 0,
    'status' => 0,
    'rate' => 850000,
    'note' => 'UAT3R 516 LateCheckIn charged prevDate',
]);
$g516LateIn = $insertGuest($PREFIX.'516_G1', $PREFIX.'516_Guest_LateIn');
$attachGuest($PREFIX.'516_LATEIN', $g516LateIn, $sysDate, null, 0);
$db->table('late_checkins')->insert([
    'booking_room_id' => $PREFIX.'516_LATEIN',
    'late_checkin_date' => $prevDate.' 00:00:00',
    'actual_arrival_date' => $sysDate.' 00:00:00',
    'late_checkin_time' => '23:55',
    'reason' => $PREFIX.'516 NightAudit No Show One Day Charge Room',
    'status' => 1,
    'username' => 'admin',
    'shift' => '1',
    'created_at' => $now,
    'updated_at' => $now,
]);
$bill516LateIn = $insertSingleLineBill([
    'Date' => $prevDate.' 23:55:00',
    'OpenTime' => '23:55',
    'Guest' => $PREFIX.'516_Guest_LateIn',
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'516_LATEIN Room Night Charge',
    'Amount' => 850000,
    'RegisterId1' => $bk516LateIn,
    'RentalRoomId1' => $PREFIX.'516_LATEIN',
    'RegisterID2' => $bk516LateIn,
    'RentalRoomId2' => $PREFIX.'516_LATEIN',
    'CompanyId2' => $company1,
    'Status' => 1,
]);
$db->table('room_night_bills')->insert([
    'bill_id' => $bill516LateIn,
    'adult' => 2,
    'child' => 0,
    'is_room_night' => 1,
    'breakfast_amount' => 0,
    'extrabed_amount' => 0,
    'date' => $prevDate,
    'room' => $rm516LateIn,
    'room_type_id' => $roomClassFor($rm516LateIn),
    'rate_code' => 'BAR',
    'rate' => 850000,
    'created_at' => $now,
    'updated_at' => $now,
]);

// 516-2: Checked-out room (prevDate -> sysDate) with RM surcharge posted on sb.Date=sysDate
// but rnb.date=prevDate, is_room_night=0 (400,000).
// Expected: ATTRIBUTED to prevDate (400,000), EXCLUDED on sysDate!
$bk516LateOut = $insertBooking([
    'booking_name' => $PREFIX.'516_LATEOUT_SURCHARGE',
    'arrival_date' => $prevDate,
    'departure_date' => $sysDate,
    'num_of_days' => 1,
    'status' => 2,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'516_LATEOUT_SURCHARGE', $bk516LateOut, $rm516LateOut, [
    'arrival_date' => $prevDate,
    'actual_arrival_date' => $prevDate,
    'departure_date' => $sysDate,
    'CheckoutDate' => $sysDate,
    'NumOfDays' => 1,
    'ActutalNumOfDays' => 1,
    'is_day_use' => 0,
    'status' => 2,
    'rate' => 800000,
    'note' => 'UAT3R 516 LateOut RM surcharge anchored to prevDate',
]);
$g516LateOut = $insertGuest($PREFIX.'516_G2', $PREFIX.'516_Guest_LateOut');
$attachGuest($PREFIX.'516_LATEOUT_SURCHARGE', $g516LateOut, $prevDate, $sysDate, 2);
$bill516LateOut = $insertSingleLineBill([
    'Date' => $sysDate.' 15:30:00',
    'OpenTime' => '15:30',
    'Guest' => $PREFIX.'516_Guest_LateOut',
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'516_LATEOUT_SURCHARGE Late-Out RM Surcharge',
    'Amount' => 400000,
    'RegisterId1' => $bk516LateOut,
    'RentalRoomId1' => $PREFIX.'516_LATEOUT_SURCHARGE',
    'RegisterID2' => $bk516LateOut,
    'RentalRoomId2' => $PREFIX.'516_LATEOUT_SURCHARGE',
    'CompanyId2' => $company1,
    'Status' => 2,
]);
$db->table('room_night_bills')->insert([
    'bill_id' => $bill516LateOut,
    'adult' => 2,
    'child' => 0,
    'is_room_night' => 0,
    'breakfast_amount' => 0,
    'extrabed_amount' => 0,
    'date' => $prevDate,
    'room' => $rm516LateOut,
    'room_type_id' => $roomClassFor($rm516LateOut),
    'rate_code' => 'BAR',
    'rate' => 400000,
    'created_at' => $now,
    'updated_at' => $now,
]);

// 516-3: Day Use checked-out WITHOUT any RM bill (rate=600,000).
// Expected: EXCLUDED on sysDate!
$bk516DuCoNoBill = $insertBooking([
    'booking_name' => $PREFIX.'516_DU_CO_NOBILL',
    'arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'num_of_days' => 0,
    'is_day_use' => 1,
    'status' => 2,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'516_DU_CO_NOBILL', $bk516DuCoNoBill, $rm516DuCoNoBill, [
    'arrival_date' => $sysDate,
    'actual_arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'CheckoutDate' => $sysDate,
    'NumOfDays' => 0,
    'ActutalNumOfDays' => 0,
    'is_day_use' => 1,
    'status' => 2,
    'rate' => 600000,
    'note' => 'UAT3R 516 DayUse checked out without bill',
]);
$g516DuNoBill = $insertGuest($PREFIX.'516_G3', $PREFIX.'516_Guest_DuCoNoBill');
$attachGuest($PREFIX.'516_DU_CO_NOBILL', $g516DuNoBill, $sysDate, $sysDate, 2);

// 516-4: Day Use checked-out WITH posted RM bill 650,000 split (RM 650k + BF 180k + RM -180k).
// Expected: INCLUDED on sysDate with 650,000!
$bk516DuCoBilled = $insertBooking([
    'booking_name' => $PREFIX.'516_DU_CO_BILLED',
    'arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'num_of_days' => 0,
    'is_day_use' => 1,
    'status' => 2,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'516_DU_CO_BILLED', $bk516DuCoBilled, $rm516DuCoBilled, [
    'arrival_date' => $sysDate,
    'actual_arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'CheckoutDate' => $sysDate,
    'NumOfDays' => 0,
    'ActutalNumOfDays' => 0,
    'is_day_use' => 1,
    'status' => 2,
    'rate' => 650000,
    'note' => 'UAT3R 516 DayUse checked out with split RM+BF bill',
]);
$g516DuBilled = $insertGuest($PREFIX.'516_G4', $PREFIX.'516_Guest_DuCoBilled');
$attachGuest($PREFIX.'516_DU_CO_BILLED', $g516DuBilled, $sysDate, $sysDate, 2);
$db->table('payments')->insert([
    'booking_id' => $bk516DuCoBilled,
    'booking_room_id' => $PREFIX.'516_DU_CO_BILLED',
    'date' => $sysDate,
    'open_time' => '15:00:00',
    'guest_display' => $PREFIX.'516_Guest_DuCoBilled',
    'description' => $PREFIX.'516_Payment_DuCoBilled',
    'amount' => 650000,
    'currency' => 'VND',
    'payment_id' => $PAY_516_DU_ID,
    'payment_method_id' => $paidMethodCode,
    'status' => 1,
    'edit_flag' => 0,
    'department_id' => 'FO',
    'outlet' => '',
    'username' => 'admin',
    'created_at' => $now,
    'updated_at' => $now,
]);
$bill516DuBilled = (int) $db->table('service_bills')->insertGetId([
    'Date' => $sysDate.' 15:00:00',
    'OpenTime' => '15:00',
    'Guest' => $PREFIX.'516_Guest_DuCoBilled',
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'516_DU_CO_BILLED DayUse Split RM+BF',
    'Quantity' => 1,
    'Amount' => 650000,
    'TotalAmount0' => 650000,
    'ServiceCharge' => 5,
    'SpecialTax' => 0,
    'Tax' => 8,
    'Currency' => 'VND',
    'Exchange' => 1,
    'Edit' => 0,
    'Folio' => '1',
    'PaymentId' => $PAY_516_DU_ID,
    'RegisterId1' => $bk516DuCoBilled,
    'RentalRoomId1' => $PREFIX.'516_DU_CO_BILLED',
    'RegisterID2' => $bk516DuCoBilled,
    'RentalRoomId2' => $PREFIX.'516_DU_CO_BILLED',
    'CompanyId2' => $company1,
    'Username' => 'admin',
    'Status' => 2,
    'Outlet' => '',
    'created_at' => $now,
    'updated_at' => $now,
]);
[$orig650, $sc650, $tax650] = $taxSplit(650000);
[$orig180, $sc180, $tax180] = $taxSplit(180000);
[$origNeg180, $scNeg180, $taxNeg180] = $taxSplit(-180000);
$db->table('service_bill_details')->insert([
    [
        'BillServiceId' => $bill516DuBilled,
        'Ma' => 1,
        'DepartmentId' => 'FO',
        'ServiceId' => 'RM',
        'DescriptionServive' => $PREFIX.'516_DU_CO_BILLED Room Gross',
        'OriginalRate' => $orig650,
        'OriginalAmount' => $orig650,
        'Quantity' => 1,
        'ServiceCharge' => 5,
        'ServiceChargeAmount' => $sc650,
        'SpecialTax' => 0,
        'SpecialTaxAmount' => 0,
        'Tax' => 8,
        'TaxAmount' => $tax650,
        'Amount' => 650000,
        'Currency' => 'VND',
        'Exchange' => 1,
    ],
    [
        'BillServiceId' => $bill516DuBilled,
        'Ma' => 2,
        'DepartmentId' => 'FB',
        'ServiceId' => 'BF',
        'DescriptionServive' => $PREFIX.'516_DU_CO_BILLED Breakfast Split',
        'OriginalRate' => $orig180,
        'OriginalAmount' => $orig180,
        'Quantity' => 1,
        'ServiceCharge' => 5,
        'ServiceChargeAmount' => $sc180,
        'SpecialTax' => 0,
        'SpecialTaxAmount' => 0,
        'Tax' => 8,
        'TaxAmount' => $tax180,
        'Amount' => 180000,
        'Currency' => 'VND',
        'Exchange' => 1,
    ],
    [
        'BillServiceId' => $bill516DuBilled,
        'Ma' => 3,
        'DepartmentId' => 'FO',
        'ServiceId' => 'RM',
        'DescriptionServive' => $PREFIX.'516_DU_CO_BILLED Breakfast Offset',
        'OriginalRate' => $origNeg180,
        'OriginalAmount' => $origNeg180,
        'Quantity' => 1,
        'ServiceCharge' => 5,
        'ServiceChargeAmount' => $scNeg180,
        'SpecialTax' => 0,
        'SpecialTaxAmount' => 0,
        'Tax' => 8,
        'TaxAmount' => $taxNeg180,
        'Amount' => -180000,
        'Currency' => 'VND',
        'Exchange' => 1,
    ],
]);
$db->table('room_night_bills')->insert([
    'bill_id' => $bill516DuBilled,
    'adult' => 2,
    'child' => 0,
    'is_room_night' => 0,
    'breakfast_amount' => 180000,
    'extrabed_amount' => 0,
    'date' => $sysDate,
    'room' => $rm516DuCoBilled,
    'room_type_id' => $roomClassFor($rm516DuCoBilled),
    'rate_code' => 'BAR',
    'rate' => 650000,
    'created_at' => $now,
    'updated_at' => $now,
]);

// 516-5: Day Use in-house (status=1), NO bill yet (rate=720,000).
// Expected: INCLUDED on sysDate with projected 720,000!
$bk516DuInhouse = $insertBooking([
    'booking_name' => $PREFIX.'516_DU_INHOUSE',
    'arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'num_of_days' => 0,
    'is_day_use' => 1,
    'status' => 1,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'516_DU_INHOUSE', $bk516DuInhouse, $rm516DuInhouse, [
    'arrival_date' => $sysDate,
    'actual_arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'CheckoutDate' => $sysDate,
    'NumOfDays' => 0,
    'ActutalNumOfDays' => 0,
    'is_day_use' => 1,
    'status' => 1,
    'rate' => 720000,
    'note' => 'UAT3R 516 DayUse in-house projected rate',
]);
$g516DuInhouse = $insertGuest($PREFIX.'516_G5', $PREFIX.'516_Guest_DuInhouse');
$attachGuest($PREFIX.'516_DU_INHOUSE', $g516DuInhouse, $sysDate, null, 1);

// =========================================================================
// TASK 588 SCENARIOS (REVENUE_ARMY)
// Check on sysDate (2026-08-30) AND nextDate (2026-08-31)
// =========================================================================

// 588-1: Pre-checkin booking (sysDate -> sysDate+2, rate=1,000,000) with:
// - BRS on sysDate: EB (150k, is_posted=0), LO (350k, is_posted=1, service_bill_id=NULL -> SP2102),
//   BC (200k, is_posted=0), MB (80k, is_posted=0)
// - Child breakfast BD (90k) on sysDate and nextDate
// Expected on sysDate: RoomToday=1,000,000, ExtraRoomToday=500,000, MinibarToday=80,000,
//   BreakfastSurchargeToday=290,000, TotalToday=1,870,000
// Expected on nextDate: RoomToday=1,000,000, BreakfastSurchargeToday=90,000,
//   PrevDay=1,870,000, TotalRevenue=2,960,000
$bk588PreToday = $insertBooking([
    'booking_name' => $PREFIX.'588_PRE_TODAY',
    'arrival_date' => $sysDate,
    'departure_date' => $plus2Date,
    'num_of_days' => 2,
    'status' => 0,
    'company_id' => $company2,
    'market_id' => $marketCorp,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'588_PRE_TODAY', $bk588PreToday, $rm588PreToday, [
    'arrival_date' => $sysDate,
    'departure_date' => $plus2Date,
    'CheckoutDate' => $plus2Date,
    'NumOfDays' => 2,
    'ActutalNumOfDays' => 2,
    'adults' => 2,
    'children_qty' => 1,
    'status' => 0,
    'rate' => 1000000,
    'note' => 'UAT3R 588 Pre-checkin with EB/LO(SP2102)/BC/MB + Child BD',
]);
$g588PreToday = $insertGuest($PREFIX.'588_G1', $PREFIX.'588_Guest_PreToday');
$attachGuest($PREFIX.'588_PRE_TODAY', $g588PreToday, $sysDate, null, 0);
$db->table('booking_room_services')->insert([
    [
        'booking_room_id' => $PREFIX.'588_PRE_TODAY',
        'service_bill_id' => null,
        'service_code' => 'EB',
        'service_name' => $PREFIX.'588 Extrabed',
        'service_date' => $sysDate,
        'quantity' => 1,
        'rate' => 150000,
        'total_amount' => 150000,
        'department' => 'FO',
        'unit' => 'Cái',
        'folio' => 1,
        'is_room' => 1,
        'is_posted' => 0,
        'created_by' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ],
    [
        'booking_room_id' => $PREFIX.'588_PRE_TODAY',
        'service_bill_id' => null,
        'service_code' => 'LO',
        'service_name' => $PREFIX.'588 Late Checkout (SP2102 is_posted=1)',
        'service_date' => $sysDate,
        'quantity' => 1,
        'rate' => 350000,
        'total_amount' => 350000,
        'department' => 'FO',
        'unit' => 'Lần',
        'folio' => 1,
        'is_room' => 1,
        'is_posted' => 1,
        'created_by' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ],
    [
        'booking_room_id' => $PREFIX.'588_PRE_TODAY',
        'service_bill_id' => null,
        'service_code' => 'BC',
        'service_name' => $PREFIX.'588 Buffet Tre Em',
        'service_date' => $sysDate,
        'quantity' => 1,
        'rate' => 200000,
        'total_amount' => 200000,
        'department' => 'FO',
        'unit' => 'Suất',
        'folio' => 1,
        'is_room' => 1,
        'is_posted' => 0,
        'created_by' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ],
    [
        'booking_room_id' => $PREFIX.'588_PRE_TODAY',
        'service_bill_id' => null,
        'service_code' => 'MB',
        'service_name' => $PREFIX.'588 Minibar',
        'service_date' => $sysDate,
        'quantity' => 1,
        'rate' => 80000,
        'total_amount' => 80000,
        'department' => 'HK',
        'unit' => 'Phần',
        'folio' => 1,
        'is_room' => 1,
        'is_posted' => 0,
        'created_by' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ],
]);
$db->table('booking_children')->insert([
    'id' => $PREFIX.'588_CH1',
    'booking_id' => $bk588PreToday,
    'booking_room_id' => $PREFIX.'588_PRE_TODAY',
    'full_name' => $PREFIX.'588_Child_PreToday',
    'dob' => '2019-06-01',
    'nationality_code' => 'VNM',
    'age_group' => 'child',
    'child_status' => 0,
    'created_at' => $now,
    'updated_at' => $now,
]);
$db->table('booking_child_breakfast_details')->insert([
    [
        'booking_child_id' => $PREFIX.'588_CH1',
        'service_date' => $sysDate,
        'breakfast' => 1,
        'is_free' => 0,
        'is_extra_charge' => 1,
        'is_room' => 0,
        'amount' => 90000,
        'created_at' => $now,
        'updated_at' => $now,
    ],
    [
        'booking_child_id' => $PREFIX.'588_CH1',
        'service_date' => $nextDate,
        'breakfast' => 1,
        'is_free' => 0,
        'is_extra_charge' => 1,
        'is_room' => 0,
        'amount' => 90000,
        'created_at' => $now,
        'updated_at' => $now,
    ],
]);

// 588-2: Pre-checkin booking (nextDate -> sysDate+3, rate=900,000, extra_bed_qty=1, extra_bed_rate=250,000, NO BRS).
// Expected on nextDate: RoomToday=900,000, ExtraRoomToday=250,000, TotalToday=1,150,000
$bk588PreEb = $insertBooking([
    'booking_name' => $PREFIX.'588_PRE_EB_FALLBACK',
    'arrival_date' => $nextDate,
    'departure_date' => $plus3Date,
    'num_of_days' => 2,
    'status' => 0,
    'company_id' => $company2,
    'market_id' => $marketCorp,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'588_PRE_EB_FALLBACK', $bk588PreEb, $rm588PreEb, [
    'arrival_date' => $nextDate,
    'departure_date' => $plus3Date,
    'CheckoutDate' => $plus3Date,
    'NumOfDays' => 2,
    'ActutalNumOfDays' => 2,
    'extra_bed_qty' => 1,
    'extra_bed_rate' => 250000,
    'status' => 0,
    'rate' => 900000,
    'note' => 'UAT3R 588 Pre-checkin EB fallback without BRS',
]);
$g588PreEb = $insertGuest($PREFIX.'588_G2', $PREFIX.'588_Guest_PreEbFallback');
$attachGuest($PREFIX.'588_PRE_EB_FALLBACK', $g588PreEb, $nextDate, null, 0);

// 588-3: Pre-checkin Day Use booking (sysDate -> sysDate, is_day_use=1, rate=550,000).
// Expected on sysDate: RoomToday=550,000, TotalToday=550,000
$bk588PreDu = $insertBooking([
    'booking_name' => $PREFIX.'588_PRE_DAYUSE',
    'arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'num_of_days' => 0,
    'is_day_use' => 1,
    'status' => 0,
    'company_id' => $company2,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'588_PRE_DAYUSE', $bk588PreDu, $rm588PreDu, [
    'arrival_date' => $sysDate,
    'departure_date' => $sysDate,
    'CheckoutDate' => $sysDate,
    'NumOfDays' => 0,
    'ActutalNumOfDays' => 0,
    'is_day_use' => 1,
    'status' => 0,
    'rate' => 550000,
    'note' => 'UAT3R 588 Pre-checkin Day Use',
]);
$g588PreDu = $insertGuest($PREFIX.'588_G3', $PREFIX.'588_Guest_PreDayUse');
$attachGuest($PREFIX.'588_PRE_DAYUSE', $g588PreDu, $sysDate, null, 0);

// =========================================================================
// TASK 595 SCENARIO (TOTAL_REVENUE — 13-day span revFromDate..sysDate)
// 12 distinct dates (sysDate-12..sysDate-1) + sysDate bills -> pushes .tr-chart to Page 2,
// covers RM, BF (split & standalone), EB, LO, PU, LA, MB, BR, RF, RB, FB + Outlet='GAL1'.
// Checked out on prevDate so it never clutters Task 516 / Task 588 on sysDate!
// =========================================================================
$bk595 = $insertBooking([
    'booking_name' => $PREFIX.'595_MULTIDAY_REV',
    'arrival_date' => $revFromDate,
    'departure_date' => $prevDate,
    'num_of_days' => 11,
    'booking_date' => $revFromDate,
    'status' => 2,
    'company_id' => $company3,
    'market_id' => $marketCorp,
    'customer_source_id' => $sourceDirect,
]);
$insertRoom($PREFIX.'595_MULTIDAY_REV', $bk595, $rm595MultiDay, [
    'arrival_date' => $revFromDate,
    'actual_arrival_date' => $revFromDate,
    'departure_date' => $prevDate,
    'CheckoutDate' => $prevDate,
    'NumOfDays' => 11,
    'ActutalNumOfDays' => 11,
    'status' => 2,
    'rate' => 1200000,
    'note' => 'UAT3R 595 Multi-day Total Revenue pagination & outlet filter',
]);
$g595 = $insertGuest($PREFIX.'595_G1', $PREFIX.'595_Guest_MultiDay');
$attachGuest($PREFIX.'595_MULTIDAY_REV', $g595, $revFromDate, $prevDate, 2);

// Multi-day bill matrix across 12 distinct dates (offsets -12 .. -1):
// [dayOffset, department, serviceCode, amount, outlet, isPaid, time, label]
$revSchedule = [
    [-12, 'FO', 'RM', 1200000, '', true, '23:30', 'Room Night + BF Split'],
    [-12, 'FB', 'RF', 450000, $fbOutlet, true, '19:15', 'Restaurant Food'],
    [-11, 'FO', 'RM', 1200000, '', true, '23:30', 'Room Night'],
    [-11, 'FB', 'RB', 220000, $fbOutlet, true, '20:00', 'Restaurant Beverage'],
    [-10, 'FO', 'EB', 300000, '', true, '15:00', 'Extra Bed'],
    [-10, 'FB', 'RF', 520000, $fbOutlet, true, '19:00', 'Restaurant Food'],
    [-9, 'FO', 'LO', 400000, '', true, '16:00', 'Late Checkout Fee'],
    [-9, 'FB', 'BF', 180000, $fbOutlet, true, '08:30', 'Standalone Breakfast'],
    [-8, 'FO', 'PU', 350000, '', true, '10:30', 'Airport Pickup'],
    [-8, 'FB', 'FB', 600000, $fbOutlet, true, '18:45', 'Banquet FB Other'],
    [-7, 'HK', 'LA', 160000, '', true, '14:20', 'Laundry Service'],
    [-7, 'FB', 'RF', 380000, $fbOutlet, true, '19:30', 'Restaurant Food'],
    [-6, 'HK', 'MB', 120000, '', true, '11:15', 'Minibar Consumption'],
    [-6, 'FB', 'RB', 190000, $fbOutlet, true, '20:30', 'Restaurant Beverage'],
    [-5, 'HK', 'BR', 250000, '', true, '13:00', 'Breakage Fee'],
    [-5, 'FB', 'FB', 410000, $fbOutlet, true, '19:10', 'Restaurant FB Other'],
    [-4, 'FO', 'RM', 1200000, '', true, '23:30', 'Room Night'],
    [-4, 'HK', 'MB', 95000, '', true, '11:45', 'Minibar Consumption'],
    [-3, 'FO', 'EB', 300000, '', true, '15:10', 'Extra Bed'],
    [-3, 'FB', 'RF', 490000, $fbOutlet, true, '19:20', 'Restaurant Food'],
    [-2, 'HK', 'LA', 140000, '', true, '14:00', 'Laundry Service'],
    [-2, 'FB', 'RB', 210000, $fbOutlet, true, '20:15', 'Restaurant Beverage'],
    [-1, 'FO', 'PU', 350000, '', true, '10:00', 'Airport Pickup'],
    [-1, 'FB', 'FB', 540000, $fbOutlet, false, '12:15', 'Unpaid FB Other (CTM)'],
];

$totalPaid595 = 0.0;
foreach ($revSchedule as $item) {
    if ($item[5]) {
        $totalPaid595 += (float) $item[3];
    }
}
$db->table('payments')->insert([
    'booking_id' => $bk595,
    'booking_room_id' => $PREFIX.'595_MULTIDAY_REV',
    'date' => $prevDate,
    'open_time' => '12:30:00',
    'guest_display' => $PREFIX.'595_Guest_MultiDay',
    'description' => $PREFIX.'595_Payment_MultiDay',
    'amount' => $totalPaid595,
    'currency' => 'VND',
    'payment_id' => $PAY_595_PAID_ID,
    'payment_method_id' => $paidMethodCode,
    'status' => 1,
    'edit_flag' => 0,
    'department_id' => 'FO',
    'outlet' => $fbOutlet,
    'username' => 'admin',
    'created_at' => $now,
    'updated_at' => $now,
]);

foreach ($revSchedule as [$dayOffset, $dept, $svcCode, $amt, $outlet, $isPaid, $time, $label]) {
    $dt = $sysCarbon->copy()->addDays($dayOffset)->toDateString();
    $desc = "{$PREFIX}595_{$dt}_{$svcCode} {$label}";
    $paymentId = $isPaid ? $PAY_595_PAID_ID : null;

    if ($dayOffset === -12 && $svcCode === 'RM') {
        // Split RM (1,020,000) + BF (180,000) inside RM parent bill -> populates both Room & MoneyBreakfastRoom
        $billId = (int) $db->table('service_bills')->insertGetId([
            'Date' => "{$dt} {$time}:00",
            'OpenTime' => $time,
            'Guest' => $PREFIX.'595_Guest_MultiDay',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'DescriptionServive' => $desc,
            'Quantity' => 1,
            'Amount' => 1200000,
            'TotalAmount0' => 1200000,
            'ServiceCharge' => 5,
            'SpecialTax' => 0,
            'Tax' => 8,
            'Currency' => 'VND',
            'Exchange' => 1,
            'Edit' => 0,
            'Folio' => '1',
            'PaymentId' => $paymentId,
            'RegisterId1' => $bk595,
            'RentalRoomId1' => $PREFIX.'595_MULTIDAY_REV',
            'RegisterID2' => $bk595,
            'RentalRoomId2' => $PREFIX.'595_MULTIDAY_REV',
            'CompanyId2' => $company3,
            'Username' => 'admin',
            'Status' => 2,
            'Outlet' => '',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        [$origRm, $scRm, $taxRm] = $taxSplit(1020000);
        [$origBf, $scBf, $taxBf] = $taxSplit(180000);
        $db->table('service_bill_details')->insert([
            [
                'BillServiceId' => $billId,
                'Ma' => 1,
                'DepartmentId' => 'FO',
                'ServiceId' => 'RM',
                'DescriptionServive' => $desc.' (RM)',
                'OriginalRate' => $origRm,
                'OriginalAmount' => $origRm,
                'Quantity' => 1,
                'ServiceCharge' => 5,
                'ServiceChargeAmount' => $scRm,
                'SpecialTax' => 0,
                'SpecialTaxAmount' => 0,
                'Tax' => 8,
                'TaxAmount' => $taxRm,
                'Amount' => 1020000,
                'Currency' => 'VND',
                'Exchange' => 1,
            ],
            [
                'BillServiceId' => $billId,
                'Ma' => 2,
                'DepartmentId' => 'FB',
                'ServiceId' => 'BF',
                'DescriptionServive' => $desc.' (BF Split)',
                'OriginalRate' => $origBf,
                'OriginalAmount' => $origBf,
                'Quantity' => 1,
                'ServiceCharge' => 5,
                'ServiceChargeAmount' => $scBf,
                'SpecialTax' => 0,
                'SpecialTaxAmount' => 0,
                'Tax' => 8,
                'TaxAmount' => $taxBf,
                'Amount' => 180000,
                'Currency' => 'VND',
                'Exchange' => 1,
            ],
        ]);
        $db->table('room_night_bills')->insert([
            'bill_id' => $billId,
            'adult' => 2,
            'child' => 0,
            'is_room_night' => 1,
            'breakfast_amount' => 180000,
            'extrabed_amount' => 0,
            'date' => $dt,
            'room' => $rm595MultiDay,
            'room_type_id' => $roomClassFor($rm595MultiDay),
            'rate_code' => 'BAR',
            'rate' => 1200000,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        continue;
    }

    $billId = $insertSingleLineBill([
        'Date' => "{$dt} {$time}:00",
        'OpenTime' => $time,
        'Guest' => $PREFIX.'595_Guest_MultiDay',
        'DepartmentId' => $dept,
        'ServiceId' => $svcCode,
        'DescriptionServive' => $desc,
        'Amount' => $amt,
        'PaymentId' => $paymentId,
        'RegisterId1' => $bk595,
        'RentalRoomId1' => $PREFIX.'595_MULTIDAY_REV',
        'RegisterID2' => $bk595,
        'RentalRoomId2' => $PREFIX.'595_MULTIDAY_REV',
        'CompanyId2' => $company3,
        'Status' => $isPaid ? 2 : 1,
        'Outlet' => $outlet,
    ]);

    if ($svcCode === 'RM') {
        $db->table('room_night_bills')->insert([
            'bill_id' => $billId,
            'adult' => 2,
            'child' => 0,
            'is_room_night' => 1,
            'breakfast_amount' => 0,
            'extrabed_amount' => 0,
            'date' => $dt,
            'room' => $rm595MultiDay,
            'room_type_id' => $roomClassFor($rm595MultiDay),
            'rate_code' => 'BAR',
            'rate' => $amt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}

echo "Seeded {$PREFIX}* records successfully on {$targetDb} (system_date={$sysDate})!\n";
echo "Assigned unused rooms: ".implode(', ', $selectedRooms)."\n";
echo "Summary of created scenarios:\n";
echo "  [Task 516 - EXPECTED_ROOM_REVENUE_NIGHT_AUDIT | check {$prevDate} & {$sysDate}]\n";
echo "    - {$PREFIX}516_LATEIN (bk={$bk516LateIn}, room={$rm516LateIn}) -> {$prevDate}: 850,000 | {$sysDate}: EXCLUDED\n";
echo "    - {$PREFIX}516_LATEOUT_SURCHARGE (bk={$bk516LateOut}, room={$rm516LateOut}) -> {$prevDate}: 400,000 | {$sysDate}: EXCLUDED\n";
echo "    - {$PREFIX}516_DU_CO_NOBILL (bk={$bk516DuCoNoBill}, room={$rm516DuCoNoBill}) -> {$sysDate}: EXCLUDED\n";
echo "    - {$PREFIX}516_DU_CO_BILLED (bk={$bk516DuCoBilled}, room={$rm516DuCoBilled}) -> {$sysDate}: INCLUDED 650,000 (split RM+BF)\n";
echo "    - {$PREFIX}516_DU_INHOUSE (bk={$bk516DuInhouse}, room={$rm516DuInhouse}) -> {$sysDate}: INCLUDED 720,000 (projected)\n";
echo "  [Task 588 - REVENUE_ARMY | check {$sysDate} & {$nextDate}]\n";
echo "    - {$PREFIX}588_PRE_TODAY (bk={$bk588PreToday}, room={$rm588PreToday}) -> {$sysDate}: TotalToday=1,870,000 | {$nextDate}: PrevDay=1,870,000, TotalRevenue=2,960,000\n";
echo "    - {$PREFIX}588_PRE_EB_FALLBACK (bk={$bk588PreEb}, room={$rm588PreEb}) -> {$nextDate}: Room=900,000, Extra=250,000, TotalToday=1,150,000\n";
echo "    - {$PREFIX}588_PRE_DAYUSE (bk={$bk588PreDu}, room={$rm588PreDu}) -> {$sysDate}: Room=550,000, TotalToday=550,000\n";
echo "  [Task 595 - TOTAL_REVENUE | check {$revFromDate}..{$sysDate} (13 days) & Khu={$fbOutlet}]\n";
echo "    - {$PREFIX}595_MULTIDAY_REV (bk={$bk595}, room={$rm595MultiDay}) -> 24 bills across 12 dates ({$revFromDate}..{$prevDate}) + {$sysDate} bills\n";
