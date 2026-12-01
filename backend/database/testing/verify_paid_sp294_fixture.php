<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = Illuminate\Support\Facades\DB::connection();
if ($db->getDatabaseName() !== 'pms_reports_tc_bc_test_20261126') {
    throw new RuntimeException('Chỉ chạy trên DB test báo cáo cô lập.');
}

$db->beginTransaction();
try {
    $db->table('payments')->where('id', 9403)->update([
        'booking_id' => null,
        'company_id' => 1,
        'amount' => 1000000,
        'legacy_id' => 999999999,
        'legacy_pack5' => '0',
    ]);
    $rows = $db->select('CALL rpt_paid_company_debts_legacy_army_v2(?, ?, ?, ?, ?, ?)', [
        '2026-08-21 00:00:00', '2026-08-23 23:59:59', 1, null, 0, 0,
    ]);
    $row = collect($rows)->firstWhere('DebtRowKey', 9403);
    if (! $row) {
        throw new RuntimeException('Thiếu dòng công nợ fixture 9403.');
    }
    $checks = [
        'BookingId' => $row->BookingId === 'GAL9102',
        'CompanyId' => (int) $row->CompanyId === 3,
        'RemainAmount' => (float) $row->RemainAmount === -500000.0,
        'RemainAmountForTotal' => (float) $row->RemainAmountForTotal === -500000.0,
        'IsPaidMarker' => $row->IsPaidMarker === '',
    ];
    foreach ($checks as $name => $passed) {
        if (! $passed) {
            throw new RuntimeException("Sai kiểm tra {$name}.");
        }
    }
    echo 'PASS isolated_sp294_fixture checks='.count($checks).'/'.count($checks).PHP_EOL;
} finally {
    $db->rollBack();
}
