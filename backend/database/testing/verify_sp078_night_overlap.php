<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = Illuminate\Support\Facades\DB::connection();
if ($db->getDatabaseName() !== 'pms_reports_tc_bc_test_20261126') {
    throw new RuntimeException('Chỉ chạy trên DB test báo cáo cô lập.');
}

foreach ([['2026-09-05', '2026-09-05', 1], ['2026-09-05', '2026-09-06', 2]] as [$from, $to, $expected]) {
    $rows = $db->select('CALL rpt_company_occupancy_detail(?, ?, ?, ?, ?, ?, ?)', [
        $from, $to, '', '', '', '', '',
    ]);
    $row = collect($rows)->firstWhere('BookingCode', 'GAL9105');
    if (! $row || (int) $row->NoOfNight !== $expected || (int) $row->RoomNight !== $expected) {
        throw new RuntimeException("Sai số đêm công suất chi tiết {$from}..{$to}.");
    }
}
echo "PASS isolated_sp078_night_overlap cases=2/2\n";
