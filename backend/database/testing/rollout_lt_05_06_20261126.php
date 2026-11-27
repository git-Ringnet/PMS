<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$backupDirectory = realpath($argv[1] ?? '');
$privateRoot = realpath(storage_path('app/private'));
if (! $backupDirectory || ! $privateRoot || ! str_starts_with($backupDirectory, $privateRoot.DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Cần đường dẫn backup private hợp lệ.');
}

$databases = ['pms_hkt1', 'pms_hkt2', 'pms_hkt3', 'pms_hkt4', 'pms_data', 'pms_db'];
$migrations = [
    '2026_11_26_200000_exclude_restored_bookings_from_cancellation_report',
    '2026_11_26_210000_exclude_empty_transport_placeholder_from_report',
];
$paths = array_map(static fn (string $name): string => 'database/migrations/'.$name.'.php', $migrations);

foreach ($databases as $database) {
    $backupPath = $backupDirectory.DIRECTORY_SEPARATOR.$database.'.json';
    if (! is_file($backupPath)) {
        throw new RuntimeException("Thiếu backup {$database}.");
    }
    $backup = json_decode((string) file_get_contents($backupPath), true, 512, JSON_THROW_ON_ERROR);
    if (($backup['database'] ?? null) !== $database
        || ! isset($backup['procedures']['rpt_cancelled_bookings'], $backup['procedures']['rpt_transportation'])) {
        throw new RuntimeException("Backup procedure chưa hợp lệ tại {$database}.");
    }

    $connectionName = 'mysql_'.substr($database, 4);
    App\Services\TenantDatabaseService::registerDynamicConnection($connectionName, $database);
    $connection = Illuminate\Support\Facades\DB::connection($connectionName);
    if ($connection->getDatabaseName() !== $database
        || $connection->table('report_definitions')->whereIn('code', ['CANCELLED_BOOKINGS', 'TRANSPORTATION'])->count() !== 2) {
        throw new RuntimeException("Sai database hoặc thiếu báo cáo tại {$database}.");
    }

    $existing = $connection->table('migrations')->whereIn('migration', $migrations)->count();
    if ($existing === 1) {
        throw new RuntimeException("Hai migration đã áp dụng dở tại {$database}.");
    }

    Illuminate\Support\Facades\DB::setDefaultConnection($connectionName);
    if ($existing === 0) {
        $exit = Illuminate\Support\Facades\Artisan::call('migrate', [
            '--database' => $connectionName,
            '--path' => $paths,
            '--force' => true,
        ]);
        if ($exit !== 0) {
            throw new RuntimeException("Migration thất bại tại {$database}: ".Illuminate\Support\Facades\Artisan::output());
        }
    }

    if ($connection->table('migrations')->whereIn('migration', $migrations)->count() !== 2) {
        throw new RuntimeException("Thiếu migration tại {$database}.");
    }
    $connection->select('CALL rpt_cancelled_bookings(?, ?, ?, ?, ?)', ['2026-08-20', '2026-08-20', 0, 'CancelDate', null]);
    $connection->select('CALL rpt_transportation(?, ?, ?)', ['2026-08-20', '2026-08-20', 0]);
    echo "VERIFIED {$database} migrations=2/2 procedures=2/2\n";
}
