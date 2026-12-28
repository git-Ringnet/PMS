<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/**
 * Clean, removable, non-PII UAT fixture covering ALL edge cases for:
 *  - ROOM_FORECAST (rpt_room_forecast)
 *  - COMPANY_OCCUPANCY (rpt_company_occupancy)
 *  - COMPANY_OCCUPANCY_DETAIL (rpt_company_occupancy_detail)
 *
 * Usage:
 *   php database/testing/seed_uat_three_reports_parity.php --database=mysql_hkt1
 *   php database/testing/seed_uat_three_reports_parity.php --database=mysql_hkt1 --clean
 */
require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connName = 'mysql_hkt1';
$cleanOnly = false;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--database=')) {
        $connName = substr($arg, 11);
    } elseif ($arg === '--clean') {
        $cleanOnly = true;
    }
}

$allowed = ['mysql_hkt1', 'mysql_hkt2', 'mysql_hkt3', 'mysql_hkt4'];
if (! in_array($connName, $allowed, true)) {
    throw new RuntimeException("Refusing to run on connection: {$connName}");
}

$db = DB::connection($connName);
$dbName = $db->selectOne('SELECT DATABASE() AS db')->db;
echo "Target connection: {$connName} (DB={$dbName})\n";

$prefix = 'UAT3RP_';
$companyIds = [995101, 995102, 995103];
$bookingIds = range(995201, 995212);
$roomIds = array_map(static fn (int $i): string => $prefix.'RM'.$i, range(1, 14));
$guestIds = array_map(static fn (int $i): string => $prefix.'G'.$i, range(1, 14));

$clean = static function () use ($db, $companyIds, $bookingIds, $roomIds, $guestIds, $prefix): void {
    $billIds = $db->table('service_bills')
        ->whereIn('RentalRoomId1', $roomIds)
        ->orWhere('Username', $prefix.'QA')
        ->pluck('Ma')
        ->all();

    if ($billIds !== []) {
        $db->table('room_night_bills')->whereIn('bill_id', $billIds)->delete();
        $db->table('service_bill_details')->whereIn('BillServiceId', $billIds)->delete();
        $db->table('service_bills')->whereIn('Ma', $billIds)->delete();
    }

    $db->table('late_checkins')->whereIn('booking_room_id', $roomIds)->delete();
    $db->table('booking_room_services')->whereIn('booking_room_id', $roomIds)->delete();
    $db->table('booking_room_guests')->whereIn('booking_room_id', $roomIds)->delete();
    $db->table('booking_rooms')->whereIn('id', $roomIds)->delete();
    $db->table('bookings')->whereIn('id', $bookingIds)->delete();
    $db->table('guests')->whereIn('id', $guestIds)->delete();
    $db->table('room_locks')->where('reason', 'like', $prefix.'%')->delete();
    $db->table('companies')->whereIn('id', $companyIds)->delete();
    $db->table('night_audit_company_occupancy_snapshots')->whereIn('booking_id', $bookingIds)->delete();
    $db->table('night_audit_company_occupancy_daily_snapshots')->whereIn('snapshot_date', ['2026-12-23', '2026-12-24'])->delete();
    $db->table('night_audit_room_sales_forecast_snapshots')->whereIn('snapshot_date', ['2026-12-23', '2026-12-24'])->delete();
};

$db->beginTransaction();
try {
    $clean();
    if ($cleanOnly) {
        $db->commit();
        echo "Cleaned all {$prefix}* UAT rows.\n";
        exit(0);
    }

    // Read real valid room numbers, market IDs, source IDs from target branch DB
    $roomRows = $db->table('rooms')
        ->where('is_internal', 0)
        ->where('room_number', 'not like', '0%')
        ->orderBy('room_number')
        ->limit(15)
        ->get(['room_number', 'room_class_id', 'area']);
    if ($roomRows->count() < 12) {
        throw new RuntimeException('Not enough physical rooms in branch DB for UAT fixture.');
    }
    $internalRoom = $db->table('rooms')->where('is_internal', 1)->first(['room_number', 'room_class_id']);
    $virtualRoom = $db->table('rooms')->where('room_number', 'like', '0%')->first(['room_number', 'room_class_id']);

    $markets = $db->table('markets')->orderBy('id')->limit(2)->pluck('id')->all();
    $sources = $db->table('customer_sources')->orderBy('id')->limit(2)->pluck('id')->all();
    $marketA = $markets[0] ?? null;
    $marketB = $markets[1] ?? $marketA;
    $sourceA = $sources[0] ?? null;
    $sourceB = $sources[1] ?? $sourceA;

    // Dates relative to system date 2026-12-25 (past=2026-12-24, today=2026-12-25, future=2026-12-26)
    $past = '2026-12-24';
    $today = '2026-12-25';
    $future = '2026-12-26';
    $outFuture = '2026-12-27';

    $db->table('hotel_configs')->updateOrInsert(['name' => 'operationdate'], ['value' => '2026-12-01', 'updated_at' => now()]);
    $db->table('system_date_rolls')->updateOrInsert(
        ['system_date' => $today],
        ['actual_date' => $today, 'shift' => '1', 'username' => $prefix.'QA']
    );

    // Companies chosen so CompanyCode order != CompanyName order (tests CompanyCode, BookingId sort!)
    $db->table('companies')->insert([
        ['id' => 995101, 'code' => $prefix.'Z', 'name' => 'AAA Alpha Travel (UAT)', 'market_id' => $marketA],
        ['id' => 995102, 'code' => $prefix.'A', 'name' => 'ZZZ Zeta Corp (UAT)', 'market_id' => $marketB],
        ['id' => 995103, 'code' => $prefix.'M', 'name' => 'MMM Mid Agency (UAT)', 'market_id' => $marketA],
    ]);

    $makeBooking = static function (int $bid, int $cid, ?int $mkt, ?int $src, string $name, string $arr, string $dep, int $status = 1, string $sales = 'qa_sale1') use ($db, $prefix): void {
        $db->table('bookings')->insert([
            'id' => $bid,
            'company_id' => $cid,
            'market_id' => $mkt,
            'customer_source_id' => $src,
            'registration_status_id' => 1,
            'status' => $status,
            'booking_name' => $prefix.$name,
            'booking_date' => $arr,
            'arrival_date' => $arr,
            'departure_date' => $dep,
            'sales_person' => $sales,
            'created_by' => $sales,
        ]);
    };

    $makeRoom = static function (int $idx, int $bid, object $rm, string $arr, string $dep, array $extra = []) use ($db, $prefix): string {
        $rid = $prefix.'RM'.$idx;
        $gid = $prefix.'G'.$idx;
        $days = max(0, (int) round((strtotime($dep) - strtotime($arr)) / 86400));
        $db->table('booking_rooms')->insert($extra + [
            'id' => $rid,
            'booking_id' => $bid,
            'room_number' => $rm->room_number,
            'room_class_id' => $rm->room_class_id,
            'original_room_class_id' => $rm->room_class_id,
            'arrival_date' => $arr,
            'departure_date' => $dep,
            'CheckoutDate' => $dep,
            'ActutalNumOfDays' => $days,
            'NumOfDays' => $days,
            'status' => 1,
            'rate' => 1000000,
            'rate_code' => 'BAR',
            'adults' => 2,
            'children_qty' => 0,
            'babies' => 0,
            'breakfast' => 1,
            'is_day_use' => 0,
        ]);
        $db->table('guests')->insert([
            'id' => $gid,
            'full_name' => $prefix.'Guest '.$idx,
            'nationality_code' => $idx % 2 === 0 ? 'VNM' : 'JPN',
        ]);
        $db->table('booking_room_guests')->insert([
            'booking_room_id' => $rid,
            'guest_id' => $gid,
            'status' => $extra['status'] ?? 1,
            'is_primary' => 1,
        ]);
        return $rid;
    };

    $postBill = static function (string $rid, int $bid, string $date, string $svc, float $amt, ?int $isRoomNight = null, float $bfAmt = 0, string $dept = 'FO', string $rateCode = 'BAR', int $adults = 2) use ($db, $prefix): int {
        $ma = $db->table('service_bills')->insertGetId([
            'Date' => $date,
            'OpenTime' => '23:00',
            'Guest' => $prefix.'QA',
            'DepartmentId' => $dept,
            'ServiceId' => $svc,
            'Username' => $prefix.'QA',
            'Amount' => $amt,
            'TotalAmount0' => $amt,
            'RentalRoomId1' => $rid,
            'RentalRoomId2' => $rid,
            'RegisterId1' => $bid,
            'RegisterID2' => $bid,
            'Status' => 1,
            'Edit' => 0,
        ], 'Ma');
        $db->table('service_bill_details')->insert([
            'BillServiceId' => $ma,
            'Ma' => 1,
            'DepartmentId' => $dept,
            'ServiceId' => $svc,
            'Amount' => $amt,
            'OriginalAmount' => $amt,
            'OriginalRate' => $amt,
            'Quantity' => 1,
            'TaxAmount' => 0,
            'ServiceChargeAmount' => 0,
        ]);
        if ($isRoomNight !== null) {
            $db->table('room_night_bills')->insert([
                'bill_id' => $ma,
                'date' => $date,
                'is_room_night' => $isRoomNight,
                'adult' => $adults,
                'child' => 0,
                'breakfast' => $bfAmt > 0 ? 1 : 0,
                'breakfast_amount' => $bfAmt,
                'rate_code' => $rateCode,
                'rate' => $amt,
            ]);
        }
        return $ma;
    };

    // --- 1. Past posted normal stay + BF + EB + CN + FB + Other (ZCOMP, mktA, srcA) ---
    $makeBooking(995201, 995101, $marketA, $sourceA, 'PastNormal', $past, $future, 1, 'qa_sale1');
    $r1 = $makeRoom(1, 995201, $roomRows[0], $past, $future, ['rate' => 1200000, 'breakfast' => 1, 'extra_bed_qty' => 1, 'extra_bed_rate' => 250000]);
    $postBill($r1, 995201, $past, 'RM', 1200000, 1, 150000, 'FO', 'BAR', 2);
    $postBill($r1, 995201, $past, 'EB', 250000, null, 0, 'FO');
    $postBill($r1, 995201, $past, 'CN', 180000, null, 0, 'FO');
    $postBill($r1, 995201, $past, 'FB', 400000, null, 0, 'FB');
    $postBill($r1, 995201, $past, 'LA', 90000, null, 0, 'FO');

    // --- 2. Past & Today No-Show Status=4 with charged RM bill (ACOMP, mktB, srcB) ---
    // MUST keep 600,000 revenue in ALL 3 reports, OccRooms/RoomNight = 0!
    $makeBooking(995202, 995102, $marketB, $sourceB, 'NoShowCharged', $past, $past, 4, 'qa_sale1');
    $r2 = $makeRoom(2, 995202, $roomRows[1], $past, $past, ['status' => 4, 'rate' => 600000, 'breakfast' => 0]);
    $postBill($r2, 995202, $past, 'RM', 600000, 1, 0, 'FO', 'BAR', 2);

    // --- 3. Cancelled booking Status=3 (MUST be completely excluded!) ---
    $makeBooking(995203, 995101, $marketA, $sourceA, 'Cancelled', $today, $future, 3, 'qa_sale2');
    $makeRoom(3, 995203, $roomRows[2], $today, $future, ['status' => 3, 'rate' => 999000]);

    // --- 4. Unposted Day Use today (IsRoomNightRoomDayUse toggle test!) ---
    $makeBooking(995204, 995102, $marketB, $sourceB, 'DayUseUnposted', $today, $today, 1, 'qa_sale2');
    $makeRoom(4, 995204, $roomRows[3], $today, $today, ['is_day_use' => 1, 'rate' => 450000, 'breakfast' => 0, 'adults' => 1]);

    // --- 5. Posted Day Use today with is_room_night=0 (MUST NOT double-count!) ---
    $makeBooking(995205, 995103, $marketA, $sourceB, 'DayUsePosted', $today, $today, 2, 'qa_sale1');
    $r5 = $makeRoom(5, 995205, $roomRows[4], $today, $today, ['is_day_use' => 1, 'status' => 2, 'rate' => 500000, 'breakfast' => 0, 'adults' => 1]);
    $postBill($r5, 995205, $today, 'RM', 500000, 0, 0, 'FO', 'BAR', 1);

    // --- 6. FOC room today/future (rate_code=FOC, rate=0) ---
    $makeBooking(995206, 995103, $marketA, $sourceA, 'FocRoom', $today, $outFuture, 1, 'qa_sale1');
    $makeRoom(6, 995206, $roomRows[5], $today, $outFuture, ['rate_code' => 'FOC', 'rate' => 0, 'breakfast' => 0, 'adults' => 2]);

    // --- 7. HU room today/future (rate_code=HU, rate=0) ---
    $makeBooking(995207, 995101, $marketA, $sourceA, 'HuRoom', $today, $outFuture, 1, 'qa_sale2');
    $makeRoom(7, 995207, $roomRows[6], $today, $outFuture, ['rate_code' => 'HU', 'rate' => 0, 'breakfast' => 0, 'adults' => 1]);

    // --- 8. Moved room chain (src status=100 -> dst status=1; arrival count must be 1 on $today, not 2!) ---
    $makeBooking(995208, 995102, $marketB, $sourceA, 'MoveChain', $today, $outFuture, 1, 'qa_sale1');
    $r8dst = $prefix.'RM9';
    $makeRoom(8, 995208, $roomRows[7], $today, $future, ['status' => 100, 'move_room' => $r8dst, 'rate' => 800000]);
    $makeRoom(9, 995208, $roomRows[8], $future, $outFuture, ['status' => 1, 'rate' => 800000]);

    // --- 9. Future unposted stay with RM + EB + CN (tests EB/ER double-count fix!) ---
    $makeBooking(995209, 995102, $marketB, $sourceB, 'FutureErEb', $future, $outFuture, 0, 'qa_sale2');
    $r10 = $makeRoom(10, 995209, $roomRows[9], $future, $outFuture, ['status' => 0, 'rate' => 1000000, 'extra_bed_qty' => 1, 'extra_bed_rate' => 200000, 'breakfast' => 1]);
    $db->table('booking_room_services')->insert([
        ['booking_room_id' => $r10, 'service_code' => 'RM', 'service_date' => $future, 'quantity' => 1, 'rate' => 1000000, 'total_amount' => 1000000],
        ['booking_room_id' => $r10, 'service_code' => 'EB', 'service_date' => $future, 'quantity' => 1, 'rate' => 200000, 'total_amount' => 200000],
        ['booking_room_id' => $r10, 'service_code' => 'CN', 'service_date' => $future, 'quantity' => 1, 'rate' => 150000, 'total_amount' => 150000],
    ]);

    // --- 10. Late Check-in (uncharged on $today, actual arrival $future) ---
    $makeBooking(995210, 995103, $marketA, $sourceB, 'LateCheckIn', $today, $outFuture, 0, 'qa_sale1');
    $r11 = $makeRoom(11, 995210, $roomRows[10], $today, $outFuture, ['status' => 0, 'rate' => 900000, 'breakfast' => 0]);
    $db->table('late_checkins')->insert([
        'booking_room_id' => $r11,
        'late_checkin_date' => $today,
        'actual_arrival_date' => $future,
        'late_checkin_time' => '00:30',
        'reason' => $prefix.'Late',
        'status' => 1,
        'username' => $prefix.'QA',
        'shift' => '1',
    ]);

    // --- 11. Internal room (MUST be excluded!) ---
    if ($internalRoom) {
        $makeBooking(995211, 995101, $marketA, $sourceA, 'InternalExcluded', $today, $future, 1, 'qa_sale1');
        $makeRoom(12, 995211, $internalRoom, $today, $future, ['rate' => 777000]);
    }

    // --- 12. Virtual room 0% (MUST be excluded!) ---
    if ($virtualRoom) {
        $makeBooking(995212, 995101, $marketA, $sourceA, 'VirtualExcluded', $today, $future, 1, 'qa_sale1');
        $makeRoom(13, 995212, $virtualRoom, $today, $future, ['rate' => 888000]);
    }

    // --- OOO Lock on physical roomRows[11] covering $today..$future ---
    $db->table('room_locks')->insert([
        'room_number' => $roomRows[11]->room_number,
        'lock_type' => 'OOO',
        'start_date' => $today.' 08:00:00',
        'end_date' => $future.' 18:00:00',
        'status' => 'active',
        'is_active' => 1,
        'reason' => $prefix.'OOO maintenance',
    ]);

    $db->commit();
    echo "Seeded {$prefix}* UAT fixture successfully on {$dbName} (period {$past}..{$outFuture}).\n";
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
