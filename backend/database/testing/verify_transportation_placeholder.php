<?php

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

App\Services\TenantDatabaseService::registerDynamicConnection('mysql_transport_report_test', 'pms_reports_tc_bc_test_20261126');
Illuminate\Support\Facades\DB::setDefaultConnection('mysql_transport_report_test');
$db = Illuminate\Support\Facades\DB::connection();

$migration = require __DIR__ . '/../migrations/2026_11_26_210000_exclude_empty_transport_placeholder_from_report.php';
$migration->up();

$booking = $db->table('bookings')->orderBy('id')->first(['id']);
if (! $booking) {
    throw new RuntimeException('Isolated test database has no booking.');
}

$placeholder = [
    'type' => 'Đón', 'vehicle' => '7 Seater car', 'code' => '',
    'date' => '2026-08-20', 'time' => '12:00', 'price' => 0,
    'location' => '', 'note' => '',
];
$run = static fn (): array => $db->select(
    'CALL rpt_transportation(?, ?, ?)',
    ['2026-08-20', '2026-08-20', 0]
);

$db->beginTransaction();
try {
    $db->table('bookings')->where('id', $booking->id)->update(['shuttle_info' => json_encode([$placeholder], JSON_UNESCAPED_UNICODE)]);
    $empty = array_filter($run(), static fn ($row) => $row->BookingId === $booking->id || str_ends_with($row->BookingId, (string) $booking->id));
    if ($empty !== []) {
        throw new RuntimeException('Untouched transportation placeholder appears in report.');
    }

    $placeholder['location'] = 'Sân bay';
    $db->table('bookings')->where('id', $booking->id)->update(['shuttle_info' => json_encode([$placeholder], JSON_UNESCAPED_UNICODE)]);
    $filled = array_filter($run(), static fn ($row) => $row->BookingId === $booking->id || str_ends_with($row->BookingId, (string) $booking->id));
    if (count($filled) !== 1) {
        throw new RuntimeException('Filled transportation row must appear once.');
    }

    echo "PASS: untouched transportation placeholder excluded; filled row retained\n";
} finally {
    $db->rollBack();
}
