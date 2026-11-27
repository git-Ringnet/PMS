<?php

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

App\Services\TenantDatabaseService::registerDynamicConnection('mysql_cancel_report_test', 'pms_reports_tc_bc_test_20261126');
Illuminate\Support\Facades\DB::setDefaultConnection('mysql_cancel_report_test');
$db = Illuminate\Support\Facades\DB::connection();

$migration = require __DIR__ . '/../migrations/2026_11_26_200000_exclude_restored_bookings_from_cancellation_report.php';
$migration->up();

$booking = $db->table('bookings')->orderBy('id')->first(['id']);
if (! $booking) {
    throw new RuntimeException('Isolated test database has no booking.');
}

$db->beginTransaction();
try {
    $db->table('bookings')->where('id', $booking->id)->update(['status' => 3]);
    $firstLog = $db->table('booking_cancel_logs')->insertGetId([
        'booking_id' => $booking->id,
        'cancel_type' => 'booking',
        'cancelled_by_user_id' => 1,
        'cancelled_at' => '2026-08-20 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $run = static fn (int $roomInfo): array => $db->select(
        'CALL rpt_cancelled_bookings(?, ?, ?, ?, ?)',
        ['2026-08-20', '2026-08-20', $roomInfo, 'CancelDate', $booking->id]
    );

    $active = $run(0);
    if (count($active) !== 1 || (int) $active[0]->CancellationId !== $firstLog) {
        throw new RuntimeException('Active cancellation must appear once.');
    }

    $db->table('bookings')->where('id', $booking->id)->update(['status' => 0]);
    if ($run(0) !== [] || $run(1) !== []) {
        throw new RuntimeException('Restored booking still appears in cancellation report.');
    }

    $db->table('bookings')->where('id', $booking->id)->update(['status' => 3]);
    $latestLog = $db->table('booking_cancel_logs')->insertGetId([
        'booking_id' => $booking->id,
        'cancel_type' => 'booking',
        'cancelled_by_user_id' => 1,
        'cancelled_at' => '2026-08-20 11:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $again = $run(0);
    if (count($again) !== 1 || (int) $again[0]->CancellationId !== $latestLog) {
        throw new RuntimeException('Re-cancelled booking must show only latest cancellation.');
    }

    echo "PASS: cancelled, restored, and re-cancelled booking in summary and room-detail modes\n";
} finally {
    $db->rollBack();
}
