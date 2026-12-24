<?php

declare(strict_types=1);

/**
 * Clean, idempotent UAT test-data seeder for the 11 report tasks:
 * R636 (DK14), R637 (DK13), R624 (Two-Period), R525/R581 (Platform/UI),
 * R593 (Service Detail), R612 (Due Out), R630/R631 (Company Occupancy + Detail),
 * R632/R633 (Salesperson Summary + Detail).
 *
 * Usage (from backend/):
 *   php database/testing/seed_uat_11_reports.php          # Clean & re-seed UAT11_* on pms_hkt1
 *   php database/testing/seed_uat_11_reports.php --clean  # Remove all UAT11_* records only
 *   php database/testing/seed_uat_11_reports.php --db=pms_hkt1
 *
 * Zero real guest PII: uses synthetic UAT11_* identifiers and non-PII labels only.
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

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
config(['database.connections.uat11' => $baseCfg]);
$db = DB::connection('uat11');

$PREFIX = 'UAT11_';
$PAY_PAID_ID = 9911001;
$PAY_FREE_ID = 9911002;
$PAY_2P_ID = 9911003;

function cleanUat11($db, string $prefix, array $paymentIds): void
{
    $bookingIds = $db->table('bookings')
        ->where('booking_name', 'like', $prefix.'%')
        ->pluck('id')
        ->all();

    $roomIds = $db->table('booking_rooms')
        ->where('id', 'like', $prefix.'%')
        ->pluck('id')
        ->all();

    $guestIds = $db->table('guests')
        ->where('id', 'like', $prefix.'%')
        ->orWhere('full_name', 'like', $prefix.'%')
        ->pluck('id')
        ->all();

    $billIds = $db->table('service_bills')
        ->where('DescriptionServive', 'like', $prefix.'%')
        ->orWhereIn('PaymentId', $paymentIds)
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

    $db->table('sales_invoices')
        ->where('bill_id', 'like', $prefix.'%')
        ->orWhere('guest_name', 'like', $prefix.'%')
        ->delete();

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

    $db->table('room_locks')->where('reason', 'like', $prefix.'%')->delete();
}

echo "Cleaning existing {$PREFIX}* records on {$targetDb}...\n";
cleanUat11($db, $PREFIX, [$PAY_PAID_ID, $PAY_FREE_ID, $PAY_2P_ID]);

if ($cleanOnly) {
    echo "Done (--clean).\n";
    exit(0);
}

$now = now()->format('Y-m-d H:i:s');
$regStatusId = (int) ($db->table('registration_statuses')->where('is_availability', 1)->value('booking_status_id') ?? 1);
$company1 = (int) ($db->table('companies')->where('code', 'CTY0001')->value('id') ?? 1);
$company2 = (int) ($db->table('companies')->where('code', 'CTY0002')->value('id') ?? 2);
$company3 = (int) ($db->table('companies')->where('code', 'CTY0003')->value('id') ?? 3);
$marketOta = (int) ($db->table('markets')->where('code', 'OTA')->value('id') ?? 1);
$marketCorp = (int) ($db->table('markets')->where('code', 'CORP')->value('id') ?? 5);
$sourceDirect = (int) ($db->table('customer_sources')->where('code', 'DIRECT')->value('id') ?? 1);
$sourceAgoda = (int) ($db->table('customer_sources')->where('code', 'AGODA')->value('id') ?? 2);
$paidMethodCode = (string) ($db->table('payment_methods')->where('is_free', 0)->where('is_inactive', 0)->value('code') ?? 'CA');
$freeMethodCode = (string) ($db->table('payment_methods')->where('is_free', 1)->value('code') ?? 'CL');

// Free rooms verified available on pms_hkt1: 104, 110, 111, 112, 203, 204, 209, 210, 211, 212, 301, 302
$roomClasses = $db->table('rooms')
    ->whereIn('room_number', ['104', '110', '111', '112', '203', '204', '209', '210', '211', '212', '301', '302'])
    ->pluck('room_class_id', 'room_number')
    ->all();

$insertBooking = function (array $attrs) use ($db, $now, $regStatusId): int {
    return (int) $db->table('bookings')->insertGetId(array_merge([
        'status' => 1,
        'registration_status_id' => $regStatusId,
        'booking_date' => '2026-08-25',
        'created_by' => 'admin',
        'sales_person' => 'UAT11_SALE1',
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

$insertRoom = function (string $id, int $bookingId, string $roomNumber, array $attrs) use ($db, $now, $roomClasses): void {
    $rcId = (int) ($roomClasses[$roomNumber] ?? 1);
    $db->table('booking_rooms')->insert(array_merge([
        'id' => $id,
        'booking_id' => $bookingId,
        'room_number' => $roomNumber,
        'room_class_id' => $rcId,
        'original_room_class_id' => $rcId,
        'adults' => 2,
        'children_qty' => 0,
        'babies' => 0,
        'rate' => 1000000,
        'rate_code' => 'BAR',
        'status' => 1,
        'created_by' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));
};

$insertGuest = function (string $id, string $name, string $nat, array $attrs = []) use ($db, $now): string {
    $db->table('guests')->insert(array_merge([
        'id' => $id,
        'full_name' => $name,
        'nationality_code' => $nat,
        'gender' => 1,
        'dob' => '1990-01-15',
        'created_at' => $now,
        'updated_at' => $now,
    ], $attrs));

    return $id;
};

$attachGuest = function (string $roomId, string $guestId, int $isPrimary, string $arrDate, ?string $outDate = null, int $status = 1) use ($db, $now): void {
    $db->table('booking_room_guests')->insert([
        'booking_room_id' => $roomId,
        'guest_id' => $guestId,
        'is_primary' => $isPrimary,
        'actual_arrival_date' => $arrDate,
        'actual_arrival_time' => '14:00:00',
        'actual_checkout_date' => $outDate,
        'actual_checkout_time' => $outDate ? '11:00:00' : null,
        'status' => $status,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
};

// =========================================================================
// CASE 1 (R636 + R637): 3-hop room move with cancelled middle room + partial/child move
// =========================================================================
$bkMove3 = $insertBooking([
    'booking_name' => $PREFIX.'BK_MOVE_3HOP',
    'arrival_date' => '2026-08-28',
    'departure_date' => '2026-08-31',
    'num_of_days' => 3,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
    'sales_person' => 'UAT11_SALE1',
]);
// Hop 1 (checked out, moved to Hop 2) -> Hop 2 (cancelled status=3, moved to Hop 3) -> Hop 3 (in-house)
$insertRoom($PREFIX.'RM_M1', $bkMove3, '104', [
    'arrival_date' => '2026-08-28',
    'departure_date' => '2026-08-29',
    'CheckoutDate' => '2026-08-29',
    'actual_arrival_date' => '2026-08-28',
    'status' => 2,
    'move_room' => $PREFIX.'RM_M2',
]);
$insertRoom($PREFIX.'RM_M2', $bkMove3, '110', [
    'arrival_date' => '2026-08-29',
    'departure_date' => '2026-08-29',
    'CheckoutDate' => '2026-08-29',
    'actual_arrival_date' => '2026-08-29',
    'status' => 3,
    'move_room' => $PREFIX.'RM_M3',
]);
$insertRoom($PREFIX.'RM_M3', $bkMove3, '111', [
    'arrival_date' => '2026-08-29',
    'departure_date' => '2026-08-31',
    'CheckoutDate' => '2026-08-31',
    'actual_arrival_date' => '2026-08-29',
    'status' => 1,
    'move_room' => null,
]);
$gMove3 = $insertGuest($PREFIX.'G01', $PREFIX.'Guest_Move3Hop', 'VNM', ['id_number' => 'UAT11ID0001']);
$attachGuest($PREFIX.'RM_M1', $gMove3, 1, '2026-08-28', '2026-08-29', 2);
$attachGuest($PREFIX.'RM_M3', $gMove3, 1, '2026-08-29', null, 1);

// Partial guest move (no move_room link) + child without ID
$bkPartial = $insertBooking([
    'booking_name' => $PREFIX.'BK_PARTIAL_CHILD',
    'arrival_date' => '2026-08-28',
    'departure_date' => '2026-08-31',
    'num_of_days' => 3,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
    'sales_person' => 'UAT11_SALE1',
]);
$insertRoom($PREFIX.'RM_P1', $bkPartial, '112', [
    'arrival_date' => '2026-08-28',
    'departure_date' => '2026-08-31',
    'CheckoutDate' => '2026-08-31',
    'actual_arrival_date' => '2026-08-28',
    'adults' => 1,
    'children_qty' => 1,
    'status' => 1,
    'move_room' => null,
]);
$insertRoom($PREFIX.'RM_P2', $bkPartial, '203', [
    'arrival_date' => '2026-08-29',
    'departure_date' => '2026-08-31',
    'CheckoutDate' => '2026-08-31',
    'actual_arrival_date' => '2026-08-29',
    'adults' => 1,
    'children_qty' => 1,
    'status' => 1,
    'move_room' => null,
]);
$gPartialAdult = $insertGuest($PREFIX.'G02', $PREFIX.'Guest_PartialAdult', 'JPN', ['passport_number' => 'UAT11PP0002']);
$gPartialChild = $insertGuest($PREFIX.'G03', $PREFIX.'Guest_PartialChild', 'JPN', ['dob' => '2018-05-10', 'id_number' => null, 'passport_number' => null]);
$attachGuest($PREFIX.'RM_P1', $gPartialAdult, 1, '2026-08-28', '2026-08-29', 2);
$attachGuest($PREFIX.'RM_P1', $gPartialChild, 0, '2026-08-28', '2026-08-29', 2);
$attachGuest($PREFIX.'RM_P2', $gPartialAdult, 1, '2026-08-29', null, 1);
$attachGuest($PREFIX.'RM_P2', $gPartialChild, 0, '2026-08-29', null, 1);

// =========================================================================
// CASE 2 (R624): Two-period cross-month service bill (Jul bill paid in Aug)
// =========================================================================
$bk2p = $insertBooking([
    'booking_name' => $PREFIX.'BK_TWO_PERIOD',
    'arrival_date' => '2026-07-30',
    'departure_date' => '2026-08-30',
    'num_of_days' => 31,
    'status' => 2,
    'company_id' => $company2,
    'market_id' => $marketCorp,
    'customer_source_id' => $sourceDirect,
    'sales_person' => 'UAT11_SALE1',
]);
$insertRoom($PREFIX.'RM_2P', $bk2p, '204', [
    'arrival_date' => '2026-07-30',
    'departure_date' => '2026-08-30',
    'CheckoutDate' => '2026-08-30',
    'status' => 2,
    'rate' => 1500000,
]);
$inv2pId = (int) $db->table('sales_invoices')->insertGetId([
    'bill_id' => 'UAT11_2P',
    'invoice_date' => '2026-08-30 10:15:00',
    'payment_date' => '2026-08-30 10:15:00',
    'open_time' => '10:15',
    'room' => '204',
    'outlet' => 'GAL1',
    'department' => 'FO',
    'pack1' => $paidMethodCode,
    'booking_id' => $bk2p,
    'booking_room_id' => $PREFIX.'RM_2P',
    'company_id' => $company2,
    'guest_name' => $PREFIX.'Guest_TwoPeriod',
    'username' => 'admin',
    'status' => 1,
    'amount' => 1500000,
    'currency' => 'VND',
    'exchange_rate' => 1,
    'created_at' => $now,
    'updated_at' => $now,
]);
$db->table('payments')->insert([
    'booking_id' => $bk2p,
    'booking_room_id' => $PREFIX.'RM_2P',
    'date' => '2026-08-30 10:15:00',
    'open_time' => '10:15',
    'guest_display' => $PREFIX.'Guest_TwoPeriod',
    'description' => $PREFIX.'Payment_TwoPeriod',
    'amount' => 1500000,
    'currency' => 'VND',
    'payment_id' => $PAY_2P_ID,
    'invoice_id' => $inv2pId,
    'payment_method_id' => $paidMethodCode,
    'status' => 1,
    'edit_flag' => 0,
    'department_id' => 'FO',
    'outlet' => 'GAL1',
    'username' => 'admin',
    'created_at' => $now,
    'updated_at' => $now,
]);
$bill2pId = (int) $db->table('service_bills')->insertGetId([
    'Date' => '2026-07-31 23:55:00',
    'OpenTime' => '23:55',
    'Guest' => $PREFIX.'Guest_TwoPeriod',
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'Room_Charge_Jul_Paid_Aug',
    'Quantity' => 1,
    'Amount' => 1500000,
    'TotalAmount0' => 1500000,
    'ServiceCharge' => 5,
    'SpecialTax' => 0,
    'Tax' => 8,
    'Currency' => 'VND',
    'Exchange' => 1,
    'Edit' => 0,
    'Folio' => 1,
    'PaymentId' => $PAY_2P_ID,
    'InvoiceId' => $inv2pId,
    'RegisterId1' => $bk2p,
    'RentalRoomId1' => $PREFIX.'RM_2P',
    'RegisterID2' => $bk2p,
    'RentalRoomId2' => $PREFIX.'RM_2P',
    'CompanyId2' => $company2,
    'Username' => 'admin',
    'Status' => 2,
    'Outlet' => 'GAL1',
    'created_at' => $now,
    'updated_at' => $now,
]);
$db->table('service_bill_details')->insert([
    'BillServiceId' => $bill2pId,
    'Ma' => 1,
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'Room_Charge_Jul_Paid_Aug',
    'OriginalRate' => 1322751.32,
    'OriginalAmount' => 1322751.32,
    'Quantity' => 1,
    'ServiceCharge' => 5,
    'ServiceChargeAmount' => 66137.57,
    'SpecialTax' => 0,
    'SpecialTaxAmount' => 0,
    'Tax' => 8,
    'TaxAmount' => 111111.11,
    'Amount' => 1500000,
    'Currency' => 'VND',
    'Exchange' => 1,
]);

// =========================================================================
// CASE 3 (R593): Service Revenue Detail — Paid (transferred '0' guard) + Free (is_free=1)
// =========================================================================
$bkSvc = $insertBooking([
    'booking_name' => $PREFIX.'BK_SERVICE_DETAIL',
    'arrival_date' => '2026-08-29',
    'departure_date' => '2026-08-31',
    'num_of_days' => 2,
    'company_id' => $company1,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceDirect,
    'sales_person' => 'UAT11_SALE1',
]);
$insertRoom($PREFIX.'RM_SVC', $bkSvc, '209', [
    'arrival_date' => '2026-08-29',
    'departure_date' => '2026-08-31',
    'CheckoutDate' => '2026-08-31',
    'status' => 1,
]);
$db->table('payments')->insert([
    [
        'booking_id' => $bkSvc,
        'booking_room_id' => $PREFIX.'RM_SVC',
        'date' => '2026-08-30 12:30:00',
        'open_time' => '12:30',
        'guest_display' => $PREFIX.'Guest_SvcPaid',
        'description' => $PREFIX.'Payment_Svc_Paid',
        'amount' => 500000,
        'currency' => 'VND',
        'payment_id' => $PAY_PAID_ID,
        'payment_method_id' => $paidMethodCode,
        'status' => 1,
        'edit_flag' => 0,
        'department_id' => 'FB',
        'outlet' => 'GAL1',
        'username' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ],
    [
        'booking_id' => $bkSvc,
        'booking_room_id' => $PREFIX.'RM_SVC',
        'date' => '2026-08-30 12:45:00',
        'open_time' => '12:45',
        'guest_display' => $PREFIX.'Guest_SvcFree',
        'description' => $PREFIX.'Payment_Svc_Free',
        'amount' => 300000,
        'currency' => 'VND',
        'payment_id' => $PAY_FREE_ID,
        'payment_method_id' => $freeMethodCode,
        'status' => 1,
        'edit_flag' => 0,
        'department_id' => 'FB',
        'outlet' => 'GAL1',
        'username' => 'admin',
        'created_at' => $now,
        'updated_at' => $now,
    ],
]);
$billSvcPaid = (int) $db->table('service_bills')->insertGetId([
    'Date' => '2026-08-30 12:30:00',
    'OpenTime' => '12:30',
    'Guest' => $PREFIX.'Guest_SvcPaid',
    'DepartmentId' => 'FB',
    'ServiceId' => 'DN',
    'DescriptionServive' => $PREFIX.'Dinner_Paid_TransferZero',
    'Quantity' => 1,
    'Amount' => 500000,
    'TotalAmount0' => 500000,
    'ServiceCharge' => 5,
    'SpecialTax' => 0,
    'Tax' => 8,
    'Currency' => 'VND',
    'Exchange' => 1,
    'Edit' => 0,
    'Folio' => 1,
    'PaymentId' => $PAY_PAID_ID,
    'RegisterId1' => $bkSvc,
    'RentalRoomId1' => '0',
    'RegisterID2' => $bkSvc,
    'RentalRoomId2' => $PREFIX.'RM_SVC',
    'Username' => 'admin',
    'Status' => 2,
    'Outlet' => 'GAL1',
    'created_at' => $now,
    'updated_at' => $now,
]);
$db->table('service_bill_details')->insert([
    'BillServiceId' => $billSvcPaid,
    'Ma' => 1,
    'DepartmentId' => 'FB',
    'ServiceId' => 'DN',
    'DescriptionServive' => $PREFIX.'Dinner_Paid_TransferZero',
    'OriginalRate' => 440917.11,
    'OriginalAmount' => 440917.11,
    'Quantity' => 1,
    'ServiceCharge' => 5,
    'ServiceChargeAmount' => 22045.86,
    'SpecialTax' => 0,
    'SpecialTaxAmount' => 0,
    'Tax' => 8,
    'TaxAmount' => 37037.04,
    'Amount' => 500000,
    'Currency' => 'VND',
    'Exchange' => 1,
]);
$billSvcFree = (int) $db->table('service_bills')->insertGetId([
    'Date' => '2026-08-30 12:45:00',
    'OpenTime' => '12:45',
    'Guest' => $PREFIX.'Guest_SvcFree',
    'DepartmentId' => 'FB',
    'ServiceId' => 'DN',
    'DescriptionServive' => $PREFIX.'Dinner_Free_Comp',
    'Quantity' => 1,
    'Amount' => 300000,
    'TotalAmount0' => 300000,
    'ServiceCharge' => 5,
    'SpecialTax' => 0,
    'Tax' => 8,
    'Currency' => 'VND',
    'Exchange' => 1,
    'Edit' => 0,
    'Folio' => 1,
    'PaymentId' => $PAY_FREE_ID,
    'RegisterId1' => $bkSvc,
    'RentalRoomId1' => $PREFIX.'RM_SVC',
    'RegisterID2' => $bkSvc,
    'RentalRoomId2' => $PREFIX.'RM_SVC',
    'Username' => 'admin',
    'Status' => 2,
    'Outlet' => 'GAL1',
    'created_at' => $now,
    'updated_at' => $now,
]);
$db->table('service_bill_details')->insert([
    'BillServiceId' => $billSvcFree,
    'Ma' => 1,
    'DepartmentId' => 'FB',
    'ServiceId' => 'DN',
    'DescriptionServive' => $PREFIX.'Dinner_Free_Comp',
    'OriginalRate' => 264550.26,
    'OriginalAmount' => 264550.26,
    'Quantity' => 1,
    'ServiceCharge' => 5,
    'ServiceChargeAmount' => 13227.51,
    'SpecialTax' => 0,
    'SpecialTaxAmount' => 0,
    'Tax' => 8,
    'TaxAmount' => 22222.22,
    'Amount' => 300000,
    'Currency' => 'VND',
    'Exchange' => 1,
]);

// =========================================================================
// CASE 4 (R612): Due Out Room with NULL departure_time & CheckoutTime -> 12:00 fallback
// =========================================================================
$bkDueOut = $insertBooking([
    'booking_name' => $PREFIX.'BK_DUE_OUT_NULLTIME',
    'arrival_date' => '2026-08-28',
    'departure_date' => '2026-08-30',
    'num_of_days' => 2,
    'company_id' => $company2,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceAgoda,
    'sales_person' => 'UAT11_SALE1',
]);
$insertRoom($PREFIX.'RM_DUEOUT', $bkDueOut, '210', [
    'arrival_date' => '2026-08-28',
    'departure_date' => '2026-08-30',
    'CheckoutDate' => '2026-08-30',
    'arrival_time' => '14:30:00',
    'departure_time' => null,
    'CheckoutTime' => null,
    'status' => 1,
    'rate' => 1100000,
]);
$gDueOut = $insertGuest($PREFIX.'G04', $PREFIX.'Guest_DueOut', 'VNM');
$attachGuest($PREFIX.'RM_DUEOUT', $gDueOut, 1, '2026-08-28', null, 1);

// =========================================================================
// CASE 5 (R630 + R631): Past-date fallback (no snapshot) + OOO auto-unlock + KOR nationality + FOC
// =========================================================================
$bkPast = $insertBooking([
    'booking_name' => $PREFIX.'BK_PAST_FALLBACK',
    'arrival_date' => '2026-08-15',
    'departure_date' => '2026-08-17',
    'num_of_days' => 2,
    'status' => 2,
    'company_id' => $company2,
    'market_id' => $marketCorp,
    'customer_source_id' => $sourceDirect,
    'sales_person' => 'UAT11_SALE1',
]);
$insertRoom($PREFIX.'RM_PAST', $bkPast, '211', [
    'arrival_date' => '2026-08-15',
    'departure_date' => '2026-08-17',
    'CheckoutDate' => '2026-08-17',
    'status' => 2,
    'rate' => 1200000,
    'adults' => 2,
    'children_qty' => 0,
]);
$gKorean = $insertGuest($PREFIX.'G05', $PREFIX.'Guest_Korean', 'KOR', ['passport_number' => 'UAT11KR0003']);
$attachGuest($PREFIX.'RM_PAST', $gKorean, 1, '2026-08-15', '2026-08-17', 2);

$billPastId = (int) $db->table('service_bills')->insertGetId([
    'Date' => '2026-08-15 23:55:00',
    'OpenTime' => '23:55',
    'Guest' => $PREFIX.'Guest_Korean',
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'Room_Past_Fallback_20260815',
    'Quantity' => 1,
    'Amount' => 1200000,
    'TotalAmount0' => 1200000,
    'ServiceCharge' => 5,
    'SpecialTax' => 0,
    'Tax' => 8,
    'Currency' => 'VND',
    'Exchange' => 1,
    'Edit' => 0,
    'Folio' => 1,
    'RegisterId1' => $bkPast,
    'RentalRoomId1' => $PREFIX.'RM_PAST',
    'RegisterID2' => $bkPast,
    'RentalRoomId2' => $PREFIX.'RM_PAST',
    'CompanyId2' => $company2,
    'Username' => 'admin',
    'Status' => 2,
    'Outlet' => 'GAL1',
    'created_at' => $now,
    'updated_at' => $now,
]);
$db->table('service_bill_details')->insert([
    'BillServiceId' => $billPastId,
    'Ma' => 1,
    'DepartmentId' => 'FO',
    'ServiceId' => 'RM',
    'DescriptionServive' => $PREFIX.'Room_Past_Fallback_20260815',
    'OriginalRate' => 1058201.06,
    'OriginalAmount' => 1058201.06,
    'Quantity' => 1,
    'ServiceCharge' => 5,
    'ServiceChargeAmount' => 52910.05,
    'SpecialTax' => 0,
    'SpecialTaxAmount' => 0,
    'Tax' => 8,
    'TaxAmount' => 88888.89,
    'Amount' => 1200000,
    'Currency' => 'VND',
    'Exchange' => 1,
]);
$db->table('room_night_bills')->insert([
    'bill_id' => $billPastId,
    'adult' => 2,
    'child' => 0,
    'is_room_night' => 1,
    'breakfast_amount' => 0,
    'extrabed_amount' => 0,
    'date' => '2026-08-15',
    'room' => '211',
    'room_type_id' => (int) ($roomClasses['211'] ?? 1),
    'rate_code' => 'BAR',
    'rate' => 1200000,
    'created_at' => $now,
    'updated_at' => $now,
]);

// Auto-unlocked OOO room lock on 2026-08-15 (must reduce room_available by 1)
$db->table('room_locks')->insert([
    'room_number' => '301',
    'start_date' => '2026-08-15 00:00:00',
    'end_date' => '2026-08-15 23:59:59',
    'reason' => $PREFIX.'AutoUnlock_OOO_Test',
    'maintenance_percent' => 0,
    'status' => 'Done',
    'username' => 'admin',
    'lock_type' => 'OOO',
    'is_active' => 2,
    'unlock_username' => 'system',
    'unlocked_at' => '2026-08-16 00:05:00',
    'created_at' => $now,
    'updated_at' => $now,
]);

// FOC booking arriving on system date 2026-08-30
$bkFoc = $insertBooking([
    'booking_name' => $PREFIX.'BK_FOC_FRA',
    'arrival_date' => '2026-08-30',
    'departure_date' => '2026-09-01',
    'num_of_days' => 2,
    'company_id' => $company3,
    'market_id' => $marketCorp,
    'customer_source_id' => $sourceDirect,
    'sales_person' => 'UAT11_SALE1',
]);
$insertRoom($PREFIX.'RM_FOC', $bkFoc, '212', [
    'arrival_date' => '2026-08-30',
    'departure_date' => '2026-09-01',
    'CheckoutDate' => '2026-09-01',
    'status' => 1,
    'rate' => 0,
    'rate_code' => 'FOC',
    'adults' => 1,
    'children_qty' => 0,
]);
$gFrench = $insertGuest($PREFIX.'G06', $PREFIX.'Guest_French', 'FRA', ['passport_number' => 'UAT11FR0004']);
$attachGuest($PREFIX.'RM_FOC', $gFrench, 1, '2026-08-30', null, 1);

// =========================================================================
// CASE 6 (R632 + R633): Salesperson Revenue — 2 salespersons (Mode 1 vs Mode 2, Tax)
// =========================================================================
$bkSale2 = $insertBooking([
    'booking_name' => $PREFIX.'BK_SALE2_ARR30',
    'arrival_date' => '2026-08-30',
    'departure_date' => '2026-09-01',
    'num_of_days' => 2,
    'company_id' => $company2,
    'market_id' => $marketOta,
    'customer_source_id' => $sourceAgoda,
    'sales_person' => 'UAT11_SALE2',
]);
$insertRoom($PREFIX.'RM_SALE2', $bkSale2, '302', [
    'arrival_date' => '2026-08-30',
    'departure_date' => '2026-09-01',
    'CheckoutDate' => '2026-09-01',
    'status' => 1,
    'rate' => 1500000,
    'adults' => 2,
    'children_qty' => 1,
]);
$gSale2 = $insertGuest($PREFIX.'G07', $PREFIX.'Guest_Sale2', 'USA', ['passport_number' => 'UAT11US0005']);
$attachGuest($PREFIX.'RM_SALE2', $gSale2, 1, '2026-08-30', null, 1);

echo "Seeded UAT11_* records successfully on {$targetDb}!\n";
echo "Summary of created bookings:\n";
echo "  - {$PREFIX}BK_MOVE_3HOP (id={$bkMove3}) -> R636/R637 3-hop move w/ cancelled middle room\n";
echo "  - {$PREFIX}BK_PARTIAL_CHILD (id={$bkPartial}) -> R636/R637 partial guest & child move\n";
echo "  - {$PREFIX}BK_TWO_PERIOD (id={$bk2p}) -> R624 Jul bill paid in Aug (CheckoutRoomId={$PREFIX}RM_2P)\n";
echo "  - {$PREFIX}BK_SERVICE_DETAIL (id={$bkSvc}) -> R593 paid ('0' guard) + free (is_free=1)\n";
echo "  - {$PREFIX}BK_DUE_OUT_NULLTIME (id={$bkDueOut}) -> R612 NULL departure_time -> 12:00\n";
echo "  - {$PREFIX}BK_PAST_FALLBACK (id={$bkPast}) -> R630/R631 past-date 2026-08-15 + OOO 301 + KOR\n";
echo "  - {$PREFIX}BK_FOC_FRA (id={$bkFoc}) -> R630/R631/R632 FOC + FRA\n";
echo "  - {$PREFIX}BK_SALE2_ARR30 (id={$bkSale2}) -> R632/R633 UAT11_SALE2 Mode 1 vs Mode 2\n";
