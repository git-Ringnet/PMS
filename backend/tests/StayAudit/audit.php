<?php

// Only run via run.py. No access to a configured PMS instance.
use App\Support\ReportProcedurePatch;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$directory = getenv('STAY_AUDIT_DATA');
if (! $directory || ! is_dir($directory) || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'stay_audit') {
    throw new RuntimeException('Use run.py for a private MariaDB instance');
}
$port = (int) getenv('DB_PORT');
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', getenv('DB_PASSWORD'));
if (realpath($pdo->query('SELECT @@datadir')->fetchColumn()) !== realpath($directory)) {
    throw new RuntimeException('Unexpected server');
}
$pdo->exec('CREATE DATABASE stay_audit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$dbConfig = config('database.connections.mysql');
$dbConfig['url'] = null;
$dbConfig['unix_socket'] = '';
$dbConfig['collation'] = 'utf8mb4_unicode_ci';
foreach (array_keys(config('database.connections')) as $alias) {
    config(["database.connections.$alias" => $dbConfig]);
    DB::purge($alias);
}
$db = DB::connection();
if ($db->getDatabaseName() !== 'stay_audit' || realpath($db->selectOne('SELECT @@datadir AS dir')->dir) !== realpath($directory)) {
    throw new RuntimeException('Wrong audit database');
}
function migrationFor(string $prefix): object
{
    $files = glob(database_path("migrations/$prefix*.php"));
    if (count($files) !== 1) {
        throw new RuntimeException("Ambiguous migration $prefix");
    }

    return require $files[0];
}

function fromMigration(string $prefix, string $method, ...$args): mixed
{
    $m = migrationFor($prefix);

    return (new ReflectionMethod($m, $method))->invoke($m, ...$args);
}

try {
    // Only the original table definitions needed by these procedures.
    $db->statement('SET FOREIGN_KEY_CHECKS=0');
    foreach ([
        '2026_06_11_000001_create_hotel', '2026_06_11_000002', '2026_06_11_000003', '2026_06_11_000005',
        '2026_06_11_031121_create_hotel', '2026_06_11_100005', '2026_06_12_050000', '2026_06_12_110000', '2026_06_15_120000',
        '2026_07_06_140000', '2026_07_08_100000', '2026_07_08_100001', '2026_07_08_100003',
        '2026_07_08_100004', '2026_07_08_100006', '2026_07_08_200002', '2026_07_28_160001', '2026_07_29_000001',
        '2026_08_03_000001', '2026_08_04_100000', '2026_08_05_090000', '2026_08_24_120000', '2026_08_25_170000_add_stay',
        '2026_09_04_100000_preserve', '2026_09_04_110000', '2026_09_10_250000', '2026_09_14_120000', '2026_09_16_120000_expand', '2026_09_28_130000', '2026_09_29_121000', '2026_12_14_110000_add_legacy',
    ] as $prefix) {
        migrationFor($prefix)->up();
    }
    fromMigration('2026_12_19_120000', 'updateInhouseRooms');
    fromMigration('2026_12_19_120000', 'updateCheckedInGuests');
    fromMigration('2026_12_19_120000', 'updateCheckedOutGuests');
    fromMigration('2026_11_27_106000', 'fixInhouseGuests', $db);
    $guestProc = 'rpt_inhouse_guests';
    (new ReportProcedurePatch)->apply([$guestProc => fromMigration('2026_12_08_014000', 'patches')[$guestProc]], false);
    fromMigration('2026_12_19_200000', 'patchProcedures', false);
    foreach (['expectedBreakfast1Sql', 'expectedBreakfast2Sql', 'expectedBreakfastWrapperSql', 'roomForecastSql', 'weeklyRoomReportSql'] as $method) {
        $db->unprepared(fromMigration('2026_12_19_110000', $method));
    }
    fromMigration('2026_12_22_200000', 'patchProcedures', false);
    fromMigration('2026_12_22_210000', 'patchProcedures', false);
    if (in_array('--schema', $argv, true)) {
        foreach ($db->select("SELECT table_name, GROUP_CONCAT(column_name) AS cols FROM information_schema.columns
              WHERE table_schema = DATABASE() AND is_nullable='NO' AND column_default IS NULL AND extra NOT LIKE '%auto_increment%'
              GROUP BY table_name") as $row) {
            echo $row->table_name.' '.$row->cols.PHP_EOL;
        }
    } else {
        require __DIR__.'/compare.php';
    }
} catch (Throwable $e) {
    fwrite(STDERR, ($prefix ?? '').' '.substr($e->getMessage(), 0, 800).' '.$e->getFile().':'.$e->getLine().PHP_EOL);
    exit(1);
}
