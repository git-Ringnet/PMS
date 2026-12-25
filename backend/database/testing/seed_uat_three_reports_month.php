<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/**
 * Clean, removable, non-PII 31-day UAT fixture (2026-12-01..2026-12-31) for:
 *  - ROOM_FORECAST (rpt_room_forecast)
 *  - COMPANY_OCCUPANCY (rpt_company_occupancy)
 *  - COMPANY_OCCUPANCY_DETAIL (rpt_company_occupancy_detail)
 *
 * Usage:
 *   php database/testing/seed_uat_three_reports_month.php --database=mysql_hkt1
 *   php database/testing/seed_uat_three_reports_month.php --database=mysql_hkt1 --clean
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

$prefix = 'UAT30D_';
$companyIds = [996101, 996102, 996103, 996104];
$bookingRange = [996200, 996999];

$clean = static function () use ($db, $companyIds, $bookingRange, $prefix): void {
    $billIds = $db->table('service_bills')
        ->where('Username', $prefix.'QA')
        ->pluck('Ma')
        ->all();

    if ($billIds !== []) {
        $db->table('room_night_bills')->whereIn('bill_id', $billIds)->delete();
        $db->table('service_bill_details')->whereIn('BillServiceId', $billIds)->delete();
        $db->table('service_bills')->whereIn('Ma', $billIds)->delete();
    }

    $db->table('late_checkins')->where('booking_room_id', 'like', $prefix.'%')->delete();
    $db->table('booking_room_services')->where('booking_room_id', 'like', $prefix.'%')->delete();
    $db->table('booking_room_guests')->where('booking_room_id', 'like', $prefix.'%')->delete();
    $db->table('booking_rooms')->where('id', 'like', $prefix.'%')->delete();
    $db->table('bookings')->whereBetween('id', $bookingRange)->delete();
    $db->table('guests')->where('id', 'like', $prefix.'%')->delete();
    $db->table('room_locks')->where('reason', 'like', $prefix.'%')->delete();
    $db->table('companies')->whereIn('id', $companyIds)->delete();
};

$db->beginTransaction();
try {
    $clean();
    if ($cleanOnly) {
        $db->commit();
        echo "Cleaned all {$prefix}* 31-day UAT rows.\n";
        exit(0);
    }

    // Use rooms 15..55 to avoid colliding with UAT3RP_* rooms (0..14)
    $roomRows = $db->table('rooms')
        ->where('is_internal', 0)
        ->where('room_number', 'not like', '0%')
        ->orderBy('room_number')
        ->offset(15)
        ->limit(40)
        ->get(['room_number', 'room_class_id', 'area']);
    if ($roomRows->count() < 30) {
        throw new RuntimeException('Not enough physical rooms for 31-day UAT fixture.');
    }
    $internalRoom = $db->table('rooms')->where('is_internal', 1)->first(['room_number', 'room_class_id']);
    $virtualRoom = $db->table('rooms')->where('room_number', 'like', '0%')->first(['room_number', 'room_class_id']);

    $markets = $db->table('markets')->orderBy('id')->limit(2)->pluck('id')->all();
    $sources = $db->table('customer_sources')->orderBy('id')->limit(2)->pluck('id')->all();
    $mktA = $markets[0] ?? null;
    $mktB = $markets[1] ?? $mktA;
    $srcA = $sources[0] ?? null;
    $srcB = $sources[1] ?? $srcA;

    $systemDate = '2026-12-25';
    $db->table('hotel_configs')->updateOrInsert(['name' => 'operationdate'], ['value' => '2026-12-01', 'updated_at' => now()]);
    $db->table('system_date_rolls')->updateOrInsert(
        ['system_date' => $systemDate],
        ['actual_date' => $systemDate, 'shift' => '1', 'username' => $prefix.'QA']
    );

    $companies = [
        ['id' => 996101, 'code' => $prefix.'C1', 'name' => 'Mekong Travel 30D', 'market_id' => $mktA],
        ['id' => 996102, 'code' => $prefix.'C2', 'name' => 'Saigon Corp 30D', 'market_id' => $mktB],
        ['id' => 996103, 'code' => $prefix.'C3', 'name' => 'Hanoi Agency 30D', 'market_id' => $mktA],
        ['id' => 996104, 'code' => $prefix.'C4', 'name' => 'Danang OTA 30D', 'market_id' => $mktB],
    ];
    $db->table('companies')->insert($companies);

    $salesUsers = ['qa_sale1', 'qa_sale2'];
    $nextBid = 996200;
    $nextRoomIdx = 1;
    $stats = [
        'bookings' => 0, 'rooms' => 0, 'bills' => 0, 'noshow' => 0,
        'cancelled' => 0, 'dayuse' => 0, 'foc' => 0, 'hu' => 0, 'locks' => 0,
    ];

    $postBill = static function (string $rid, int $bid, string $date, string $svc, float $amt, ?int $isRoomNight = null, float $bfAmt = 0, string $dept = 'FO', string $rateCode = 'BAR', int $adults = 2) use ($db, $prefix, &$stats): void {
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
        $stats['bills']++;
    };

    $addBookingRoom = static function (int $bid, int $cid, ?int $mkt, ?int $src, string $name, object $rm, string $arr, string $dep, int $status, float $rate, string $rateCode, int $adults, int $children, float $bfAmt, bool $isDayUse, string $sales) use ($db, $prefix, &$nextRoomIdx, &$stats): string {
        $idx = $nextRoomIdx++;
        $rid = $prefix.'RM'.$idx;
        $gid = $prefix.'G'.$idx;
        $days = max(0, (int) round((strtotime($dep) - strtotime($arr)) / 86400));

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
        $db->table('booking_rooms')->insert([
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
            'status' => $status,
            'rate' => $rate,
            'rate_code' => $rateCode,
            'adults' => $adults,
            'children_qty' => $children,
            'babies' => 0,
            'breakfast' => $bfAmt > 0 ? 1 : 0,
            'is_day_use' => $isDayUse ? 1 : 0,
        ]);
        $db->table('guests')->insert([
            'id' => $gid,
            'full_name' => $prefix.'Guest '.$idx,
            'nationality_code' => ['VNM', 'JPN', 'KOR', 'USA'][$idx % 4],
        ]);
        $db->table('booking_room_guests')->insert([
            'booking_room_id' => $rid,
            'guest_id' => $gid,
            'status' => $status,
            'is_primary' => 1,
        ]);
        $stats['bookings']++;
        $stats['rooms']++;
        return $rid;
    };

    // Deterministic 31-day schedule: 2026-12-01..2026-12-31
    // Past days: 1..24 (bills posted for every night < 2026-12-25)
    // Future days: 25..31 (unposted stays >= 2026-12-25)
    for ($d = 1; $d <= 31; $d++) {
        $date = sprintf('2026-12-%02d', $d);
        $isPast = $date < $systemDate;
        $isFutureOrToday = ! $isPast;
        $cid = $companyIds[($d - 1) % 4];
        $mkt = ($d % 2 === 0) ? $mktB : $mktA;
        $src = ($d % 3 === 0) ? $srcB : $srcA;
        $sales = $salesUsers[$d % 2];

        // A. Normal stay (1–3 nights) starting every day
        $nights = 1 + ($d % 3); // 1, 2, or 3 nights
        $depDate = date('Y-m-d', strtotime($date." +{$nights} days"));
        $rate = 900000 + (($d % 5) * 150000);
        $bfPerNight = ($d % 2 === 1) ? 120000.0 : 0.0;
        $rmObj = $roomRows[($d * 2) % 24];
        $bid = $nextBid++;
        $status = $isPast ? (strtotime($depDate) < strtotime($systemDate) ? 2 : 1) : ($date === $systemDate ? 1 : 0);
        $rid = $addBookingRoom($bid, $cid, $mkt, $src, "Stay_D{$d}", $rmObj, $date, $depDate, $status, $rate, 'BAR', 2, $d % 2, $bfPerNight, false, $sales);

        for ($n = 0; $n < $nights; $n++) {
            $stayDay = date('Y-m-d', strtotime($date." +{$n} days"));
            if ($stayDay < $systemDate) {
                $postBill($rid, $bid, $stayDay, 'RM', $rate, 1, $bfPerNight, 'FO', 'BAR', 2);
                if ($n === 0 && $d % 3 === 0) {
                    $postBill($rid, $bid, $stayDay, 'EB', 200000, null, 0, 'FO');
                }
                if ($n === 0 && $d % 4 === 0) {
                    $postBill($rid, $bid, $stayDay, 'CN', 150000, null, 0, 'FO');
                }
                if ($n === 0 && $d % 5 === 0) {
                    $postBill($rid, $bid, $stayDay, 'FB', 350000, null, 0, 'FB');
                }
                if ($n === 0 && $d % 6 === 0) {
                    $postBill($rid, $bid, $stayDay, 'LA', 80000, null, 0, 'FO');
                }
            } elseif ($n === 0 && ($d % 3 === 0 || $d % 4 === 0)) {
                $svcRows = [
                    ['booking_room_id' => $rid, 'service_code' => 'RM', 'service_date' => $stayDay, 'quantity' => 1, 'rate' => $rate, 'total_amount' => $rate],
                ];
                if ($d % 3 === 0) {
                    $svcRows[] = ['booking_room_id' => $rid, 'service_code' => 'EB', 'service_date' => $stayDay, 'quantity' => 1, 'rate' => 200000, 'total_amount' => 200000];
                }
                if ($d % 4 === 0) {
                    $svcRows[] = ['booking_room_id' => $rid, 'service_code' => 'CN', 'service_date' => $stayDay, 'quantity' => 1, 'rate' => 150000, 'total_amount' => 150000];
                }
                $db->table('booking_room_services')->insert($svcRows);
            }
        }

        // B. FOC every 6th day (past days posted with rate=0, is_room_night=1)
        if ($d % 6 === 2) {
            $focBid = $nextBid++;
            $focDep = date('Y-m-d', strtotime($date.' +1 day'));
            $focRid = $addBookingRoom($focBid, $cid, $mkt, $src, "FOC_D{$d}", $roomRows[24], $date, $focDep, $isPast ? 2 : 1, 0, 'FOC', 2, 0, 0, false, $sales);
            if ($isPast) {
                $postBill($focRid, $focBid, $date, 'RM', 0, 1, 0, 'FO', 'FOC', 2);
            }
            $stats['foc']++;
        }

        // C. House Use every 7th day
        if ($d % 7 === 3) {
            $huBid = $nextBid++;
            $huDep = date('Y-m-d', strtotime($date.' +1 day'));
            $huRid = $addBookingRoom($huBid, $cid, $mkt, $src, "HU_D{$d}", $roomRows[25], $date, $huDep, $isPast ? 2 : 1, 0, 'HU', 1, 0, 0, false, $sales);
            if ($isPast) {
                $postBill($huRid, $huBid, $date, 'RM', 0, 1, 0, 'FO', 'HU', 1);
            }
            $stats['hu']++;
        }

        // D. Day Use every 5th day (posted is_room_night=0 in past; unposted today/future)
        if ($d % 5 === 1) {
            $duBid = $nextBid++;
            $duRid = $addBookingRoom($duBid, $cid, $mkt, $src, "DayUse_D{$d}", $roomRows[26], $date, $date, $isPast ? 2 : 1, 400000, 'BAR', 1, 0, 0, true, $sales);
            if ($isPast) {
                $postBill($duRid, $duBid, $date, 'RM', 400000, 0, 0, 'FO', 'BAR', 1);
            }
            $stats['dayuse']++;
        }

        // E. No-Show Status=4 with charged RM bill (days 4, 11, 18, 22)
        if (in_array($d, [4, 11, 18, 22], true)) {
            $nsBid = $nextBid++;
            $nsAmt = 500000 + $d * 10000;
            $nsRid = $addBookingRoom($nsBid, $cid, $mkt, $src, "NoShow_D{$d}", $roomRows[27], $date, $date, 4, $nsAmt, 'BAR', 2, 0, 0, false, $sales);
            $postBill($nsRid, $nsBid, $date, 'RM', $nsAmt, 1, 0, 'FO', 'BAR', 2);
            $stats['noshow']++;
        }

        // F. Cancelled Status=3 (days 3, 12, 20, 27) — MUST always be excluded!
        if (in_array($d, [3, 12, 20, 27], true)) {
            $cBid = $nextBid++;
            $addBookingRoom($cBid, $cid, $mkt, $src, "Cancel_D{$d}", $roomRows[28], $date, date('Y-m-d', strtotime($date.' +1 day')), 3, 999000, 'BAR', 2, 0, 0, false, $sales);
            $stats['cancelled']++;
        }

        // G. Internal & Virtual room checks on day 10 and day 28
        if (in_array($d, [10, 28], true)) {
            if ($internalRoom) {
                $iBid = $nextBid++;
                $addBookingRoom($iBid, $cid, $mkt, $src, "Internal_D{$d}", $internalRoom, $date, date('Y-m-d', strtotime($date.' +1 day')), 1, 777000, 'BAR', 1, 0, 0, false, $sales);
            }
            if ($virtualRoom) {
                $vBid = $nextBid++;
                $addBookingRoom($vBid, $cid, $mkt, $src, "Virtual_D{$d}", $virtualRoom, $date, date('Y-m-d', strtotime($date.' +1 day')), 1, 888000, 'BAR', 1, 0, 0, false, $sales);
            }
        }
    }

    // Rotating OOO locks across the month (varying RoomAvailable across days)
    $oooWindows = [
        [29, '2026-12-02', '2026-12-05'],
        [30, '2026-12-06', '2026-12-10'],
        [31, '2026-12-08', '2026-12-12'],
        [32, '2026-12-15', '2026-12-20'],
        [33, '2026-12-18', '2026-12-22'],
        [34, '2026-12-26', '2026-12-30'],
    ];
    foreach ($oooWindows as [$rIdx, $sDt, $eDt]) {
        if (! isset($roomRows[$rIdx])) {
            continue;
        }
        $db->table('room_locks')->insert([
            'room_number' => $roomRows[$rIdx]->room_number,
            'lock_type' => 'OOO',
            'start_date' => $sDt.' 08:00:00',
            'end_date' => $eDt.' 18:00:00',
            'status' => 'active',
            'is_active' => 1,
            'reason' => $prefix.'OOO '.$sDt.'..'.$eDt,
        ]);
        $stats['locks']++;
    }

    $db->commit();
    echo "Seeded {$prefix}* 31-day fixture on {$dbName}: " . json_encode($stats) . "\n";
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
