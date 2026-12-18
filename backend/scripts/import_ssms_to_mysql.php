<?php

declare(strict_types=1);

/**
 * Import exported SQL Server (SSMS) JSON dumps into isolated MySQL test/clone databases.
 *
 * Usage:
 *   php backend/scripts/import_ssms_to_mysql.php --branch=all --export-dir=<dir>
 *   php backend/scripts/import_ssms_to_mysql.php --branch=army --target=pms_parity_clone_army --export-dir=<dir>
 *   php backend/scripts/import_ssms_to_mysql.php --branch=navy --target=pms_parity_clone_navy --export-dir=<dir> --only-snapshots
 */

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$options = getopt('', ['branch:', 'target::', 'export-dir::', 'only-snapshots']);
$branchArg = strtolower(trim((string) ($options['branch'] ?? 'all')));
$targetOverride = isset($options['target']) ? trim((string) $options['target']) : null;
$exportRoot = rtrim((string) ($options['export-dir'] ?? storage_path('app/private/ssms_export')), "\\/");
$onlySnapshots = array_key_exists('only-snapshots', $options);

$defaultTargets = [
    'army' => 'pms_parity_clone_army',
    'navy' => 'pms_parity_clone_navy',
    'dtx'  => 'pms_parity_clone_dtx',
];

$blockedSchemas = [
    'pms_system',
    'pms_hkt1',
    'pms_hkt2',
    'pms_hkt3',
    'pms_hkt4',
    'mysql',
    'information_schema',
    'performance_schema',
    'sys',
];

if ($branchArg === 'all') {
    if ($targetOverride !== null && $targetOverride !== '') {
        fwrite(STDERR, "--target cannot be combined with --branch=all.\n");
        exit(1);
    }
    $jobs = $defaultTargets;
} elseif (isset($defaultTargets[$branchArg])) {
    $jobs = [$branchArg => ($targetOverride ?: $defaultTargets[$branchArg])];
} else {
    fwrite(STDERR, "Unsupported --branch={$branchArg}. Expected army|navy|dtx|all.\n");
    exit(1);
}

$sysDb = DB::connection('mysql_system');
$sysDb->disableQueryLog();
$host = (string) ($sysDb->getConfig('host') ?? '');
if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
    fwrite(STDERR, "Refusing to run against non-local MySQL host: {$host}\n");
    exit(1);
}

// Lookup system users by lowercase username for scalar user_id fields.
$userIdByName = [];
foreach ($sysDb->table('users')->get(['id', 'username']) as $u) {
    $key = strtolower(trim((string) $u->username));
    if ($key !== '') {
        $userIdByName[$key] = (int) $u->id;
    }
}
$fallbackUserId = (int) ($sysDb->table('users')->orderBy('id')->value('id') ?? 1);

$resolveUserId = static function (?string $username) use ($userIdByName, $fallbackUserId): int {
    $key = strtolower(trim((string) $username));
    return $key !== '' && isset($userIdByName[$key]) ? $userIdByName[$key] : $fallbackUserId;
};

$str = static function ($v, ?int $maxLen = null, ?string $default = null): ?string {
    if ($v === null) {
        return $default;
    }
    $s = trim((string) $v);
    if ($s === '') {
        return $default;
    }
    if ($maxLen !== null && mb_strlen($s, 'UTF-8') > $maxLen) {
        $s = mb_substr($s, 0, $maxLen, 'UTF-8');
    }
    return $s;
};

$legacyStatisticsFlag = static function (mixed $value, string $field, int $id): ?int {
    return match (is_string($value) ? strtolower(trim($value)) : $value) {
        null, '' => null,
        false, 0, '0', 'false' => 0,
        true, 1, '1', 'true' => 1,
        default => throw new RuntimeException("Invalid {$field} value at legacy ID {$id}."),
    };
};

$dateOnly = static function ($v, ?string $default = null): ?string {
    if ($v === null) {
        return $default;
    }
    $s = trim((string) $v);
    if ($s === '') {
        return $default;
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $s, $m)) {
        return $m[1];
    }
    $ts = strtotime($s);
    return $ts !== false ? date('Y-m-d', $ts) : $default;
};

$dateTime = static function ($v, ?string $default = null): ?string {
    if ($v === null) {
        return $default;
    }
    $s = trim((string) $v);
    if ($s === '') {
        return $default;
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})/', $s, $m)) {
        return $m[1] . ' ' . $m[2];
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $s, $m)) {
        return $m[1] . ' 00:00:00';
    }
    $ts = strtotime($s);
    return $ts !== false ? date('Y-m-d H:i:s', $ts) : $default;
};

$combineDateAndTime = static function ($d, $t, string $defaultTime = '00:00:00') use ($dateOnly): ?string {
    $day = $dateOnly($d);
    if ($day === null) {
        return null;
    }
    $tm = trim((string) ($t ?? ''));
    if (preg_match('/^(\d{2}:\d{2}:\d{2})/', $tm, $m)) {
        return $day . ' ' . $m[1];
    }
    if (preg_match('/^(\d{2}:\d{2})/', $tm, $m)) {
        return $day . ' ' . $m[1] . ':00';
    }
    return $day . ' ' . $defaultTime;
};

$cleanTime = static function ($v): ?string {
    if ($v === null) {
        return null;
    }
    $s = trim((string) $v);
    if ($s === '') {
        return null;
    }
    if (preg_match('/^(\d{2}:\d{2}:\d{2})/', $s, $m)) {
        return $m[1];
    }
    if (preg_match('/^(\d{2}:\d{2})/', $s, $m)) {
        return $m[1] . ':00';
    }
    return null;
};

$hhmm = static function ($v, ?string $default = null): ?string {
    if ($v === null) {
        return $default;
    }
    $s = trim((string) $v);
    if ($s === '') {
        return $default;
    }
    if (preg_match('/^(\d{2}:\d{2})/', $s, $m)) {
        return $m[1];
    }
    return mb_substr($s, 0, 5, 'UTF-8');
};

$loadJsonTable = static function (string $dir, string $table): array {
    $files = glob($dir . DIRECTORY_SEPARATOR . $table . '_*.json') ?: [];
    sort($files, SORT_STRING);
    if (! $files) {
        $single = $dir . DIRECTORY_SEPARATOR . $table . '.json';
        if (is_file($single)) {
            $files = [$single];
        }
    }
    $rows = [];
    foreach ($files as $file) {
        $raw = (string) file_get_contents($file);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $raw = str_replace(["\r", "\n"], '', $raw);
        $raw = trim($raw);
        if ($raw === '' || $raw === '[]') {
            continue;
        }
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                $rows[] = $item;
            }
        }
    }
    return $rows;
};

$chunkInsert = static function ($db, string $table, array &$rows, int $chunkSize = 500): int {
    if (! $rows) {
        return 0;
    }
    $inserted = 0;
    $db->transaction(static function () use ($db, $table, &$rows, $chunkSize, &$inserted): void {
        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            $db->table($table)->insert($chunk);
            $inserted += count($chunk);
        }
    });
    $rows = [];
    return $inserted;
};

$streamJsonFiles = static function (string $dir, string $table): Generator {
    $files = glob($dir . DIRECTORY_SEPARATOR . $table . '_*.json') ?: [];
    sort($files, SORT_STRING);
    if (! $files) {
        $single = $dir . DIRECTORY_SEPARATOR . $table . '.json';
        if (is_file($single)) {
            $files = [$single];
        }
    }
    foreach ($files as $file) {
        $raw = (string) file_get_contents($file);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $raw = str_replace(["\r", "\n"], '', $raw);
        $raw = trim($raw);
        if ($raw === '' || $raw === '[]') {
            continue;
        }
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        unset($raw);
        if (is_array($decoded) && $decoded) {
            yield $decoded;
        }
        unset($decoded);
    }
};

$roomStatusMap = [
    1 => 'vacant_ready',
    2 => 'vacant_dirty',
    3 => 'vacant_clean',
    4 => 'ooo',
    5 => 'oos',
    6 => 'turndown',
    7 => 'housekeeping',
    8 => 'dnd',
    11 => 'occupied_ready',
    12 => 'occupied_dirty',
    13 => 'occupied_clean',
    14 => 'occupied_ooo',
    16 => 'vacant_priority',
];

$now = date('Y-m-d H:i:s');

$importLegacySnapshots = static function ($db, string $sourceDir, string $sourceKey, callable $recordStat, bool $replaceExistingLegacy) use ($loadJsonTable, $chunkInsert, $dateOnly, $str, $now): void {
    $schema = $db->getSchemaBuilder();
    $requiredTables = [
        'night_audit_runs',
        'night_audit_room_sales_forecast_snapshots',
        'night_audit_room_type_snapshots',
    ];
    foreach ($requiredTables as $tableName) {
        if (! $schema->hasTable($tableName)) {
            throw new RuntimeException("Target database is missing required snapshot table: {$tableName}");
        }
    }

    $sp7003 = $loadJsonTable($sourceDir, 'SP7003');
    $sp7005 = $loadJsonTable($sourceDir, 'SP7005');

    if ($sp7003 === [] && $sp7005 === []) {
        $recordStat('night_audit_room_sales_forecast_snapshots', 0, 0);
        $recordStat('night_audit_room_type_snapshots', 0, 0);
        return;
    }

    $legacyRunKey = 'legacy_ssms_import_snapshots';
    $existingRunId = $db->table('night_audit_runs')
        ->where('idempotency_key', $legacyRunKey)
        ->value('id');

    if ($existingRunId === null) {
        $legacyRunId = (int) $db->table('night_audit_runs')->insertGetId([
            'source_system_date' => '1970-01-01',
            'target_system_date' => '1970-01-01',
            'actual_started_at' => '1970-01-01 00:00:00',
            'actual_finished_at' => '1970-01-01 00:00:00',
            'shift' => '1',
            'username' => 'legacy_import',
            'status' => 'succeeded',
            'idempotency_key' => $legacyRunKey,
            'error_code' => null,
            'error_message' => null,
            'metadata' => json_encode([
                'source' => 'import_ssms_to_mysql',
                'branch' => $sourceKey,
                'tables' => ['SP7003', 'SP7005'],
                'notes' => 'legacy_import',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    } else {
        $legacyRunId = (int) $existingRunId;
        $db->table('night_audit_runs')
            ->where('id', $legacyRunId)
            ->update(['updated_at' => $now]);
    }

    if ($sp7003 !== []) {
        if ($replaceExistingLegacy) {
            $db->table('night_audit_room_sales_forecast_snapshots')
                ->where('night_audit_run_id', $legacyRunId)
                ->delete();
        }
        $seenDates = [];
        $fcRows = [];
        foreach ($sp7003 as $r) {
            $snapDate = $dateOnly($r['Date'] ?? null);
            if ($snapDate === null || isset($seenDates[$snapDate])) {
                continue;
            }
            $seenDates[$snapDate] = true;
            $fcRows[] = [
                'night_audit_run_id' => $legacyRunId,
                'snapshot_date' => $snapDate,
                'dep_adult' => (int) ($r['DepAdult'] ?? 0),
                'dep_child' => (int) ($r['DepChild'] ?? 0),
                'dep_rooms' => (int) ($r['DepRooms'] ?? 0),
                'arr_adult' => (int) ($r['ArrAdult'] ?? 0),
                'arr_child' => (int) ($r['ArrChild'] ?? 0),
                'arr_rooms' => (int) ($r['ArrRooms'] ?? 0),
                'occ_adult' => (int) ($r['OccAdult'] ?? 0),
                'occ_child' => (int) ($r['OccChild'] ?? 0),
                'occ_rooms' => (int) ($r['OccRooms'] ?? 0),
                'house_use' => (int) ($r['HouseUse'] ?? 0),
                'foc_all' => (int) ($r['FOCAll'] ?? 0),
                'foc' => (int) ($r['FOC'] ?? 0),
                'foc_owner' => (int) ($r['FOCOwner'] ?? 0),
                'room_sales' => (int) ($r['RoomSales'] ?? 0),
                'extra_bed' => (int) ($r['ExtraBed'] ?? 0),
                'revenue' => (float) ($r['Revenue'] ?? 0),
                'avg_rate' => (float) ($r['AvgRate'] ?? 0),
                'avg_rate_2' => (float) ($r['AvgRate2'] ?? 0),
                'room_available' => (int) ($r['RoomAvible'] ?? 0),
                'percent_occupancy' => (float) ($r['PercentOccupancy'] ?? 0),
                'percent_occupancy_2' => (float) ($r['PercentOccupancy2'] ?? 0),
                'baby_cot' => (int) ($r['BabyCot'] ?? 0),
                'rm' => (float) ($r['RM'] ?? 0),
                'eb' => (float) ($r['EB'] ?? 0),
                'er' => (float) ($r['ER'] ?? 0),
                'ooo_room' => (int) ($r['OOORoom'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('night_audit_room_sales_forecast_snapshots', count($sp7003), $chunkInsert($db, 'night_audit_room_sales_forecast_snapshots', $fcRows));
    } else {
        $recordStat('night_audit_room_sales_forecast_snapshots', 0, 0);
    }

    if ($sp7005 !== []) {
        if ($replaceExistingLegacy) {
            $db->table('night_audit_room_type_snapshots')
                ->where('night_audit_run_id', $legacyRunId)
                ->delete();
        }
        $rcIdByCode = [];
        if ($schema->hasTable('room_classes')) {
            foreach ($db->table('room_classes')->get(['id', 'code']) as $rc) {
                $codeKey = strtoupper(trim((string) ($rc->code ?? '')));
                if ($codeKey !== '' && ! isset($rcIdByCode[$codeKey])) {
                    $rcIdByCode[$codeKey] = (int) $rc->id;
                }
            }
        }
        $seenIds = [];
        $rtRows = [];
        foreach ($sp7005 as $r) {
            if (isset($r['Id']) && $r['Id'] !== null) {
                $legId = (int) $r['Id'];
                if (isset($seenIds[$legId])) {
                    continue;
                }
                $seenIds[$legId] = true;
            }
            $snapDate = $dateOnly($r['Date'] ?? null);
            if ($snapDate === null) {
                continue;
            }
            $rtCode = $str($r['RoomTypeCode'] ?? null, 100, '') ?? '';
            $codeKey = strtoupper($rtCode);
            $rtRows[] = [
                'night_audit_run_id' => $legacyRunId,
                'snapshot_date' => $snapDate,
                'room_type_id' => ($codeKey !== '' && isset($rcIdByCode[$codeKey])) ? $rcIdByCode[$codeKey] : null,
                'room_type' => $str($r['RoomType'] ?? null, 255),
                'room_type_code' => $rtCode,
                'inventory' => (int) ($r['Inventory'] ?? 0),
                'ooo' => (int) ($r['OOO'] ?? 0),
                'room_available' => (int) ($r['RoomAvailable'] ?? 0),
                'no_of_night' => (int) ($r['NoOfNight'] ?? 0),
                'adr' => (float) ($r['ADR'] ?? 0),
                'revenue' => (float) ($r['Rev'] ?? 0),
                'revenue_percent' => (float) ($r['% on Rev'] ?? 0),
                'occupancy_percent' => (float) ($r['%OCC'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('night_audit_room_type_snapshots', count($sp7005), $chunkInsert($db, 'night_audit_room_type_snapshots', $rtRows));
    } else {
        $recordStat('night_audit_room_type_snapshots', 0, 0);
    }
};

foreach ($jobs as $sourceKey => $targetDb) {
    if (in_array(strtolower($targetDb), $blockedSchemas, true) || ! preg_match('/^[a-zA-Z0-9_]+$/', $targetDb)) {
        throw new RuntimeException("Blocked or invalid target database: {$targetDb}");
    }

    $sourceDir = $exportRoot . DIRECTORY_SEPARATOR . $sourceKey;
    if (! is_dir($sourceDir)) {
        throw new RuntimeException("Export directory not found: {$sourceDir}");
    }

    $connName = 'import_target_' . $sourceKey;
    $baseConfig = Config::get('database.connections.mysql_system');
    $baseConfig['database'] = $targetDb;
    $baseConfig['strict'] = false;
    Config::set("database.connections.{$connName}", $baseConfig);
    DB::purge($connName);
    $db = DB::connection($connName);
    $db->disableQueryLog();

    $actualDb = (string) ($db->selectOne('SELECT DATABASE() AS db')->db ?? '');
    if ($actualDb !== $targetDb) {
        throw new RuntimeException("Failed selecting {$targetDb}, got {$actualDb}");
    }
    $migCount = (int) $db->table('migrations')->count();
    if ($migCount < 292) {
        throw new RuntimeException("Target {$targetDb} only has {$migCount} migrations; refusing import.");
    }

    $schema = $db->getSchemaBuilder();

    if ($onlySnapshots) {
        echo "\n============================================================\n";
        echo "Importing snapshots only [{$sourceKey}] ({$sourceDir}) -> MySQL [{$targetDb}] (migrations={$migCount})\n";
        echo "============================================================\n";
        $stats = [];
        $recordStat = static function (string $table, int $src, int $dst) use (&$stats): void {
            $stats[] = [$table, $src, $dst];
        };
        $importLegacySnapshots($db, $sourceDir, $sourceKey, $recordStat, true);
        foreach ($stats as [$t, $src, $dst]) {
            echo sprintf("  %-42s src=%7d | inserted=%7d\n", $t, $src, $dst);
        }
        continue;
    }

    if (! $schema->hasColumn('room_classes', 'legacy_is_day_use') || ! $schema->hasColumn('bookings', 'legacy_walk_in')) {
        fwrite(STDERR, "Target {$targetDb} is missing the room map statistics migration; refusing import.\n");
        exit(1);
    }

    // Validate the new mappings before clearing any target tables.
    try {
        $sp1100 = $loadJsonTable($sourceDir, 'SP1100');
        foreach ($sp1100 as &$roomClass) {
            $roomClass['IsDayUse'] = $legacyStatisticsFlag($roomClass['IsDayUse'] ?? null, 'SP1100.IsDayUse', (int) $roomClass['Ma']);
        }
        unset($roomClass);
        $sp2000 = $loadJsonTable($sourceDir, 'SP2000');
        foreach ($sp2000 as &$booking) {
            $booking['WalkIn'] = $legacyStatisticsFlag($booking['WalkIn'] ?? null, 'SP2000.WalkIn', (int) $booking['Ma']);
        }
        unset($booking);
    } catch (RuntimeException | JsonException $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }

    echo "\n============================================================\n";
    echo "Importing [{$sourceKey}] ({$sourceDir}) -> MySQL [{$targetDb}] (migrations={$migCount})\n";
    echo "============================================================\n";

    // Tables to clear before loading (preserving migrations, modules, report_*, templates*, booking_statuses, branches*)
    $clearOrder = [
        'night_audit_company_occupancy_snapshots',
        'night_audit_company_occupancy_daily_snapshots',
        'night_audit_room_sales_forecast_snapshots',
        'night_audit_room_sales_forecast_detail_snapshots',
        'night_audit_room_type_snapshots',
        'night_audit_inhouse_snapshots',
        'night_audit_run_steps',
        'night_audit_runs',
        'housekeeping_service_bill_details',
        'housekeeping_service_bills',
        'payment_debt_settlements',
        'sales_invoices',
        'payments',
        'room_night_bills',
        'service_bill_details',
        'service_bills',
        'room_status_change_logs',
        'room_do_not_move_locks',
        'room_locks',
        'noshow_logs',
        'late_checkins',
        'booking_cancel_logs',
        'booking_room_special_requests',
        'booking_room_services',
        'booking_child_breakfast_details',
        'booking_room_children',
        'booking_children',
        'booking_room_guests',
        'guests',
        'booking_rooms',
        'bookings',
        'products',
        'product_categories',
        'housekeeping_outlets',
        'outlets',
        'room_rate_daily_mappings',
        'room_rate_plans',
        'room_rate_codes',
        'registration_statuses',
        'special_requests',
        'cancel_reasons',
        'shifts',
        'units_of_measure',
        'currencies',
        'payment_methods',
        'companies',
        'bookers',
        'customer_sources',
        'markets',
        'department_hotel_service',
        'hotel_services',
        'departments',
        'standard_rates',
        'rooms',
        'room_forms',
        'room_classes',
        'room_class_groups',
        'system_date_rolls',
        'hotel_settings',
    ];

    $db->statement('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($clearOrder as $t) {
        $db->table($t)->truncate();
    }

    $stats = [];
    $recordStat = static function (string $table, int $src, int $dst) use (&$stats): void {
        $stats[] = [$table, $src, $dst];
    };

    try {
        // 1. hotel_settings (SP1322)
        $sp1322 = $loadJsonTable($sourceDir, 'SP1322');
        $hsRows = [];
        foreach ($sp1322 as $i => $r) {
            $hsRows[] = [
                'id' => $i + 1,
                'first_name' => $str($r['FirstName'] ?? null, 255),
                'hotel_name' => $str($r['HotelName'] ?? null, 255, 'Hotel'),
                'hotel_name1' => $str($r['HotelName1'] ?? null, 255),
                'address' => $str($r['Address'] ?? null),
                'address1' => $str($r['Address1'] ?? null),
                'phone' => $str($r['Phone'] ?? null, 255),
                'fax' => $str($r['Fax'] ?? null, 255),
                'email' => $str($r['Email'] ?? null, 255),
                'website' => $str($r['Website'] ?? null, 255),
                'account' => $str($r['Account'] ?? null, 255),
                'bank_code' => $str($r['BankCode'] ?? null, 255),
                'bank' => $str($r['Bank'] ?? null, 255),
                'tax_code' => $str($r['TaxCode'] ?? null, 255),
                'account_name' => $str($r['AccoundName'] ?? null, 255),
                'serial' => $str($r['Serial'] ?? null, 255),
                'invoice_number' => $str($r['InvoiceNumber'] ?? null, 255),
                'invoice_number_length' => $r['InvoiceNumberLength'] !== null ? (int) $r['InvoiceNumberLength'] : null,
                'form_no' => $str($r['FormNo'] ?? null, 255),
                'breakfast_adult_rate' => (float) ($r['BreakfastAdultRate'] ?? 0),
                'breakfast_child_rate' => (float) ($r['BreakfastChildRate'] ?? 0),
                'extra_bed_rate' => (float) ($r['ExtraBedRate'] ?? 0),
                'room_number' => $r['RoomNumber'] !== null ? (int) $r['RoomNumber'] : null,
                'division' => $str($r['Division'] ?? null, 255),
                'currency' => $str($r['Currency'] ?? null, 255, 'VND'),
                'prefix_booking_id' => $str($r['PrefixBookingId'] ?? null, 255, ''),
                'channel_manager' => $str($r['ChannelManager'] ?? null, 255),
                'facebook' => $str($r['Facebook'] ?? null, 255),
                'pos_serial' => $str($r['POS_Serial'] ?? null, 255),
                'pos_invoice_number' => $str($r['POS_InvoiceNumber'] ?? null, 255),
                'pos_invoice_number_length' => is_numeric($r['POS_InvoiceNumberLength'] ?? null) ? (int) $r['POS_InvoiceNumberLength'] : null,
                'pos_invoice_form_no' => $str($r['POS_InvoiceFormNo'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('hotel_settings', count($sp1322), $chunkInsert($db, 'hotel_settings', $hsRows));

        // 2. hotel_configs (SP1600 + SystemDate from SP1500)
        $sp1500 = $loadJsonTable($sourceDir, 'SP1500');
        $sysDateVal = $dateOnly($sp1500[0]['SystemDate'] ?? null, date('Y-m-d'));
        $sp1600 = $loadJsonTable($sourceDir, 'SP1600');
        $existingCfg = [];
        foreach ($db->table('hotel_configs')->get(['id', 'name']) as $c) {
            $existingCfg[strtolower(trim((string) $c->name))] = (int) $c->id;
        }
        $cfgUpserted = 0;
        foreach ($sp1600 as $r) {
            $pname = $str($r['Parameter'] ?? null, 255);
            if ($pname === null) {
                continue;
            }
            $pval = (string) ($r['Value'] ?? '');
            if (mb_strlen($pval, 'UTF-8') > 255) {
                $pval = mb_substr($pval, 0, 255, 'UTF-8');
            }
            $lkey = strtolower($pname);
            if (isset($existingCfg[$lkey])) {
                $db->table('hotel_configs')->where('id', $existingCfg[$lkey])->update([
                    'value' => $pval,
                    'description' => $r['Description'] ?? null,
                    'updated_at' => $now,
                ]);
            } else {
                $id = $db->table('hotel_configs')->insertGetId([
                    'name' => $pname,
                    'value' => $pval,
                    'description' => $r['Description'] ?? null,
                    'is_visible' => (int) ($r['IsVisible'] ?? 1),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $existingCfg[$lkey] = (int) $id;
            }
            $cfgUpserted++;
        }
        // Sync SystemDate key in hotel_configs for reports (e.g., rpt_company_occupancy)
        if (isset($existingCfg['systemdate'])) {
            $db->table('hotel_configs')->where('id', $existingCfg['systemdate'])->update(['value' => $sysDateVal, 'updated_at' => $now]);
        } else {
            $db->table('hotel_configs')->insert([
                'name' => 'SystemDate',
                'value' => $sysDateVal,
                'description' => 'System Date from SP1500',
                'is_visible' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $recordStat('hotel_configs', count($sp1600), $cfgUpserted);

        // 3. system_date_rolls (SP8051 + SP1500)
        $sp8051 = $loadJsonTable($sourceDir, 'SP8051');
        $seenSysDates = [];
        $sdrRows = [];
        foreach ($sp8051 as $r) {
            $sd = $dateTime($r['SystemDate'] ?? null);
            $ad = $dateTime($r['ActualDate'] ?? null, $sd);
            if ($sd === null || isset($seenSysDates[$sd])) {
                continue;
            }
            $seenSysDates[$sd] = true;
            $sdrRows[] = [
                'system_date' => $sd,
                'actual_date' => $ad ?? $sd,
                'shift' => $str($r['Ca'] ?? null, 255, '1'),
                'username' => $str($r['Username'] ?? null, 255, 'system'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $sp1500Dt = $dateTime($sp1500[0]['SystemDate'] ?? null);
        if ($sp1500Dt !== null && ! isset($seenSysDates[$sp1500Dt])) {
            $sdrRows[] = [
                'system_date' => $sp1500Dt,
                'actual_date' => $sp1500Dt,
                'shift' => '1',
                'username' => 'system',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('system_date_rolls', count($sp8051), $chunkInsert($db, 'system_date_rolls', $sdrRows));

        // 4. room_class_groups (SP1101)
        $sp1101 = $loadJsonTable($sourceDir, 'SP1101');
        $rcgSet = [];
        $rcgRows = [];
        $seenRcgCodes = [];
        foreach ($sp1101 as $r) {
            $id = (int) $r['Ma'];
            $code = 'GRP' . $id;
            while (isset($seenRcgCodes[$code])) {
                $code .= '_' . $id;
            }
            $seenRcgCodes[$code] = true;
            $rcgSet[$id] = true;
            $rcgRows[] = [
                'id' => $id,
                'name' => $str($r['GroupRoomType'] ?? null, 255, 'Group ' . $id),
                'code' => $code,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('room_class_groups', count($sp1101), $chunkInsert($db, 'room_class_groups', $rcgRows));

        // 5. room_classes (SP1100)
        $rcSet = [];
        $rcRows = [];
        $seenRcCodes = [];
        foreach ($sp1100 as $r) {
            $id = (int) $r['Ma'];
            $baseCode = $str($r['ShortName'] ?? null, 240) ?? $str($r['RoomType2'] ?? null, 240) ?? ('RC' . $id);
            $code = $baseCode;
            if (isset($seenRcCodes[$code])) {
                $code = $baseCode . '_' . $id;
            }
            $seenRcCodes[$code] = true;
            $rcSet[$id] = true;
            $grpId = $r['GroupRoomType'] !== null ? (int) $r['GroupRoomType'] : null;
            $rcRows[] = [
                'id' => $id,
                'name' => $str($r['RoomType'] ?? null, 255, $code),
                'code' => $code,
                'color' => $str($r['Color'] ?? null, 255, '#dbeafe'),
                'is_active' => 1,
                'legacy_is_day_use' => $r['IsDayUse'],
                'orders' => (int) ($r['Orders'] ?? 0),
                'room_class_group_id' => ($grpId && isset($rcgSet[$grpId])) ? $grpId : null,
                'notes' => $r['Note'] ?? null,
                'image_path' => $str($r['RoomsImage'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('room_classes', count($sp1100), $chunkInsert($db, 'room_classes', $rcRows));

        // 6. room_forms (SP1200)
        $sp1200 = $loadJsonTable($sourceDir, 'SP1200');
        $rfSet = [];
        $rfRows = [];
        foreach ($sp1200 as $r) {
            $id = (int) $r['Ma'];
            $rfSet[$id] = true;
            $rfRows[] = [
                'id' => $id,
                'name' => $str($r['RoomKind'] ?? null, 255, 'Kind ' . $id),
                'max_adults' => (int) ($r['HumanNumber'] ?? 2),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('room_forms', count($sp1200), $chunkInsert($db, 'room_forms', $rfRows));

        // 7. standard_rates (SP8038) — unique by room_class_id
        $sp8038 = $loadJsonTable($sourceDir, 'SP8038');
        $srRows = [];
        $seenSrRc = [];
        foreach ($sp8038 as $r) {
            $rcId = (int) ($r['RoomTypeId'] ?? 0);
            $rfId = (int) ($r['KindRoomId'] ?? 0);
            if (! isset($rcSet[$rcId], $rfSet[$rfId]) || isset($seenSrRc[$rcId])) {
                continue;
            }
            $seenSrRc[$rcId] = true;
            $srRows[] = [
                'room_class_id' => $rcId,
                'room_form_id' => $rfId,
                'room_price' => (float) ($r['Rate'] ?? 0),
                'extra_bed_price' => (float) ($r['ExtraBedRate'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('standard_rates', count($sp8038), $chunkInsert($db, 'standard_rates', $srRows));

        // 8. rooms (SP1000 + SP1316)
        $areaMap = [];
        foreach ($loadJsonTable($sourceDir, 'SP1316') as $r) {
            $areaMap[(int) $r['Ma']] = $str($r['Area'] ?? null, 255);
        }
        $sp1000 = $loadJsonTable($sourceDir, 'SP1000');
        $firstRc = (int) (array_key_first($rcSet) ?? 1);
        $firstRf = (int) (array_key_first($rfSet) ?? 1);
        $roomSet = [];
        $seenOrders = [];
        $roomRows = [];
        foreach ($sp1000 as $r) {
            $roomNo = $str($r['Ma'] ?? null, 255);
            if ($roomNo === null || isset($roomSet[$roomNo])) {
                continue;
            }
            $roomSet[$roomNo] = true;
            $rcId = (int) ($r['RoomTypeId'] ?? 0);
            $rfId = (int) ($r['KindRoomId'] ?? 0);
            $ord = $r['Orders'] !== null ? (int) $r['Orders'] : null;
            if ($ord !== null) {
                if (isset($seenOrders[$ord])) {
                    $ord = null;
                } else {
                    $seenOrders[$ord] = true;
                }
            }
            $areaVal = $r['Area'] !== null ? ($areaMap[(int) $r['Area']] ?? (string) $r['Area']) : null;
            $isVirtual = str_starts_with($roomNo, '0') || ((int) ($r['RoomHouseUse'] ?? 0) === 1);
            $roomRows[] = [
                'room_number' => $roomNo,
                'room_form_id' => isset($rfSet[$rfId]) ? $rfId : $firstRf,
                'room_class_id' => isset($rcSet[$rcId]) ? $rcId : $firstRc,
                'max_guests' => (int) ($r['HumanNumber'] ?? 2),
                'floor' => $str($r['FloorName'] ?? null, 255, ''),
                'area' => $areaVal,
                'extra_beds_limit' => (int) ($r['BedNumber'] ?? 0),
                'grid_row' => (int) ($r['YAxes'] ?? 0),
                'grid_column' => (int) ($r['XAxes'] ?? 0),
                'orders' => $ord,
                'connecting_room' => $str($r['ConnectRoom'] ?? null, 50),
                'is_internal' => $isVirtual ? 1 : 0,
                'room_status_code' => $roomStatusMap[(int) ($r['Status'] ?? 1)] ?? 'vacant_ready',
                'is_housekeeping_service' => (int) ($r['CleanRequest'] ?? 0),
                'is_priority_cleaning' => 0,
                'is_do_not_disturb' => (int) ($r['DoNotDisturb'] ?? 0),
                'notes' => $r['Note'] ?? $r['Description'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('rooms', count($sp1000), $chunkInsert($db, 'rooms', $roomRows));

        // 9. departments (SP1304)
        $sp1304 = $loadJsonTable($sourceDir, 'SP1304');
        $deptRows = [];
        $deptIdByCode = [];
        foreach ($sp1304 as $idx => $r) {
            $code = $str($r['Ma'] ?? null, 10);
            if ($code === null || isset($deptIdByCode[$code])) {
                continue;
            }
            $id = $idx + 1;
            $deptIdByCode[$code] = $id;
            $deptRows[] = [
                'id' => $id,
                'code' => $code,
                'name' => $str($r['Department'] ?? null, 255, $code),
                'phone' => $str($r['Phone'] ?? null, 255),
                'show' => (int) ($r['Show'] ?? 1),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('departments', count($sp1304), $chunkInsert($db, 'departments', $deptRows));
        $fallbackDeptId = (int) ($deptIdByCode['FO'] ?? (reset($deptIdByCode) ?: 1));

        // 10. hotel_services (SP1306) & department_hotel_service (SP1305)
        $sp1306 = $loadJsonTable($sourceDir, 'SP1306');
        $svcIdByCode = [];
        $svcDeptCodeByCode = [];
        $svcRows = [];
        foreach ($sp1306 as $idx => $r) {
            $code = $str($r['Ma'] ?? null, 255);
            if ($code === null || isset($svcIdByCode[$code])) {
                continue;
            }
            $id = $idx + 1;
            $dCode = $str($r['Department'] ?? null, 10, 'FO');
            $svcIdByCode[$code] = $id;
            $svcDeptCodeByCode[$code] = $dCode;
            $svcRows[] = [
                'id' => $id,
                'code' => $code,
                'name' => $str($r['Service'] ?? null, 255, $code),
                'service_charge' => (float) ($r['ServiceCharge'] ?? 0),
                'tax' => (float) ($r['Tax'] ?? 0),
                'special_tax' => (float) ($r['SpecialTax'] ?? 0),
                'include_service_charge' => (int) ($r['IncludeServicesCharge'] ?? 0),
                'include_tax' => (int) ($r['IncludeTax'] ?? 0),
                'include_special_tax' => (int) ($r['IncludeSpecialTax'] ?? 0),
                'folio' => is_numeric(trim((string) ($r['Folio'] ?? ''))) ? (int) trim((string) $r['Folio']) : 1,
                'short_name' => $str($r['ShortName'] ?? null, 255),
                'unit' => $str($r['Unit'] ?? null, 255),
                'price' => (float) ($r['Rate'] ?? 0),
                'is_active' => 1,
                'department_id' => $deptIdByCode[$dCode] ?? $fallbackDeptId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('hotel_services', count($sp1306), $chunkInsert($db, 'hotel_services', $svcRows));

        $sp1305 = $loadJsonTable($sourceDir, 'SP1305');
        $dhsSeen = [];
        $dhsRows = [];
        foreach ($sp1305 as $r) {
            $dId = $deptIdByCode[$str($r['DepartmentId'] ?? null, 10, '')] ?? null;
            $sId = $svcIdByCode[$str($r['ServiceId'] ?? null, 255, '')] ?? null;
            if (! $dId || ! $sId || isset($dhsSeen["{$dId}:{$sId}"])) {
                continue;
            }
            $dhsSeen["{$dId}:{$sId}"] = true;
            $dhsRows[] = [
                'department_id' => $dId,
                'hotel_service_id' => $sId,
                'description' => $str($r['Description'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('department_hotel_service', count($sp1305), $chunkInsert($db, 'department_hotel_service', $dhsRows));

        // 11. markets (SP1308), customer_sources (SP8037), bookers (SP1328)
        $sp1308 = $loadJsonTable($sourceDir, 'SP1308');
        $mktSet = [];
        $seenMktCodes = [];
        $mktRows = [];
        foreach ($sp1308 as $r) {
            $id = (int) $r['Ma'];
            $code = $str($r['Code'] ?? null, 240) ?? ('MKT' . $id);
            if (isset($seenMktCodes[$code])) {
                $code .= '_' . $id;
            }
            $seenMktCodes[$code] = true;
            $mktSet[$id] = true;
            $mktRows[] = [
                'id' => $id,
                'code' => $code,
                'name' => $str($r['MarketSegment'] ?? null, 255, $code),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('markets', count($sp1308), $chunkInsert($db, 'markets', $mktRows));

        $sp8037 = $loadJsonTable($sourceDir, 'SP8037');
        $srcSet = [];
        $seenSrcCodes = [];
        $srcRows = [];
        foreach ($sp8037 as $r) {
            $id = (int) $r['Ma'];
            $code = $str($r['Code'] ?? null, 240) ?? ('SRC' . $id);
            if (isset($seenSrcCodes[$code])) {
                $code .= '_' . $id;
            }
            $seenSrcCodes[$code] = true;
            $srcSet[$id] = true;
            $srcRows[] = [
                'id' => $id,
                'code' => $code,
                'name' => $str($r['SourceCode'] ?? null, 255, $code),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('customer_sources', count($sp8037), $chunkInsert($db, 'customer_sources', $srcRows));

        $sp1328 = $loadJsonTable($sourceDir, 'SP1328');
        $bookerSet = [];
        $bookerRows = [];
        foreach ($sp1328 as $r) {
            $id = (int) $r['Id'];
            $bookerSet[$id] = true;
            $bookerRows[] = [
                'id' => $id,
                'name' => $str($r['Name'] ?? null, 255, 'Booker ' . $id),
                'email' => $str($r['Email'] ?? null, 255),
                'phone' => $str($r['Phone'] ?? null, 255),
                'address' => $r['Address'] ?? null,
                'notes' => $r['Note'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('bookers', count($sp1328), $chunkInsert($db, 'bookers', $bookerRows));

        // 12. companies (SP1302)
        $sp1302 = $loadJsonTable($sourceDir, 'SP1302');
        $compSet = [];
        $seenCompCodes = [];
        $compRows = [];
        foreach ($sp1302 as $r) {
            $id = (int) $r['Ma'];
            $code = $str($r['ID'] ?? null, 240) ?? ('CTY' . str_pad((string) $id, 4, '0', STR_PAD_LEFT));
            if (isset($seenCompCodes[$code])) {
                $code .= '_' . $id;
            }
            $seenCompCodes[$code] = true;
            $compSet[$id] = true;
            $srcId = $r['SourceCode'] !== null ? (int) $r['SourceCode'] : null;
            $mktId = $r['MarketSegment'] !== null ? (int) $r['MarketSegment'] : null;
            $bkId = $r['Booker'] !== null ? (int) $r['Booker'] : null;
            $compRows[] = [
                'id' => $id,
                'legacy_id' => $id,
                'code' => $code,
                'name' => $str($r['Company'] ?? null, 255) ?? $str($r['BusinessName'] ?? null, 255, $code),
                'trading_name' => $str($r['BusinessName'] ?? null, 255),
                'address' => $r['Address'] ?? null,
                'tax_code' => $str($r['TaxCode'] ?? null, 255),
                'phone' => $str($r['Phone'] ?? null, 255),
                'email' => $str($r['Email'] ?? null, 255),
                'customer_source_id' => ($srcId && isset($srcSet[$srcId])) ? $srcId : null,
                'market_id' => ($mktId && isset($mktSet[$mktId])) ? $mktId : null,
                'sync_acc' => (int) ($r['ArAcount'] ?? 0),
                'max_debt' => (float) ($r['ReCreditLimit'] ?? 0),
                'legacy_re_credit_limit' => $r['ReCreditLimit'] !== null ? (float) $r['ReCreditLimit'] : null,
                'bank_account' => $str($r['BankAccount'] ?? null, 255),
                'booker_id' => ($bkId && isset($bookerSet[$bkId])) ? $bkId : null,
                'branch_id' => null,
                'rate_code' => $str($r['RateCode'] ?? null, 255),
                'is_active' => ((int) ($r['NotUse'] ?? 0) === 1) ? 0 : 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('companies', count($sp1302), $chunkInsert($db, 'companies', $compRows));

        // 13. nationalities (SP8020)
        $sp8020 = $loadJsonTable($sourceDir, 'SP8020');
        $natRows = [];
        foreach ($sp8020 as $r) {
            $natRows[] = [
                'nationality_id' => $str($r['NationalityId'] ?? null, 10),
                'nationality_id2' => $str($r['NationalityId2'] ?? null, 50),
                'nationality_id_number' => $r['NationalityIdNumber'] !== null ? (int) $r['NationalityIdNumber'] : null,
                'nationality_name' => $str($r['NationalityName'] ?? null, 255),
                'nationality_name_en' => $str($r['NationalityNameEn'] ?? null, 255),
                'nationality_id_uid' => $r['NationalityIdUid'] !== null ? (int) $r['NationalityIdUid'] : null,
                'nationality_id_shift' => $r['NationalityIdShift'] !== null ? (int) $r['NationalityIdShift'] : null,
                'nationality_code' => $str($r['NationalityCode'] ?? null, 255),
                'continent_code' => $r['ContinentCode'] !== null ? (int) $r['ContinentCode'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('nationalities', count($sp8020), $chunkInsert($db, 'nationalities', $natRows));

        // 14. payment_methods (SP1326)
        $sp1326 = $loadJsonTable($sourceDir, 'SP1326');
        $pmIdByCode = [];
        $pmRows = [];
        foreach ($sp1326 as $idx => $r) {
            $code = $str($r['Ma'] ?? null, 255);
            if ($code === null || isset($pmIdByCode[$code])) {
                continue;
            }
            $id = $idx + 1;
            $pmIdByCode[$code] = $id;
            $pmRows[] = [
                'id' => $id,
                'code' => $code,
                'name' => $str($r['FirstName'] ?? null, 255) ?? $str($r['ShortName'] ?? null, 255, $code),
                'account' => $str($r['Account'] ?? null, 255),
                'account_name' => $str($r['AccoundName'] ?? null, 255),
                'service_charge' => (float) ($r['ServiceRate'] ?? 0),
                'department' => $str($r['Department'] ?? null, 255),
                'payment_group' => $r['Group'] !== null ? (int) $r['Group'] : null,
                'is_free' => (int) ($r['HTMienPhi'] ?? 0),
                'is_inactive' => (int) ($r['Disable'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('payment_methods', count($sp1326), $chunkInsert($db, 'payment_methods', $pmRows));

        // 15. currencies (SP1329), units_of_measure (SP5401), shifts (SP1319), cancel_reasons (SP1334), special_requests (SP1325)
        $sp1329 = $loadJsonTable($sourceDir, 'SP1329');
        $curSeen = [];
        $curRows = [];
        foreach ($sp1329 as $r) {
            $code = $str($r['CurrencyCode'] ?? null, 255);
            if ($code === null || isset($curSeen[$code])) {
                continue;
            }
            $curSeen[$code] = true;
            $curRows[] = [
                'code' => $code,
                'name' => $str($r['CurrencyName'] ?? null, 255, $code),
                'country' => $str($r['Country'] ?? null, 255, 'VN'),
                'decimals_to_round' => (int) ($r['NoOfDec'] ?? 0),
                'is_main' => (int) ($r['IsBase'] ?? 0),
                'is_active' => (int) ($r['Active'] ?? 1),
                'exchange_rate' => (float) ($r['ExchangeRate'] ?? 1),
                'image_path' => $str($r['FlagImage'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('currencies', count($sp1329), $chunkInsert($db, 'currencies', $curRows));

        $sp5401 = $loadJsonTable($sourceDir, 'SP5401');
        $uomSeen = [];
        $uomRows = [];
        foreach ($sp5401 as $r) {
            $code = $str($r['Id'] ?? null, 255);
            if ($code === null || isset($uomSeen[$code])) {
                continue;
            }
            $uomSeen[$code] = true;
            $uomRows[] = [
                'code' => $code,
                'name' => $str($r['Name'] ?? null, 255, $code),
                'symbol' => $str($r['Symbol'] ?? null, 255),
                'is_inactive' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('units_of_measure', count($sp5401), $chunkInsert($db, 'units_of_measure', $uomRows));

        $sp1319 = $loadJsonTable($sourceDir, 'SP1319');
        $shiftRows = [];
        foreach ($sp1319 as $r) {
            $name = $str($r['Ca'] ?? null, 255);
            if ($name === null) {
                continue;
            }
            $shiftRows[] = [
                'name' => $name,
                'start_time' => $str($r['BeginTime'] ?? null, 255),
                'end_time' => $str($r['EndTime'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('shifts', count($sp1319), $chunkInsert($db, 'shifts', $shiftRows));

        $sp1334 = $loadJsonTable($sourceDir, 'SP1334');
        $crRows = [];
        foreach ($sp1334 as $r) {
            $id = (int) $r['Id'];
            $crRows[] = [
                'id' => $id,
                'name' => $str($r['Description'] ?? null, 255, 'Reason ' . $id),
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('cancel_reasons', count($sp1334), $chunkInsert($db, 'cancel_reasons', $crRows));

        $sp1325 = $loadJsonTable($sourceDir, 'SP1325');
        $srqSet = [];
        $srqCodes = [];
        $srqRows = [];
        foreach ($sp1325 as $r) {
            $id = (int) $r['Id'];
            $code = $str($r['Code'] ?? null, 45) ?? ('SR' . $id);
            if (isset($srqCodes[$code])) {
                $code .= '_' . $id;
            }
            $srqCodes[$code] = true;
            $srqSet[$id] = true;
            $srqRows[] = [
                'id' => $id,
                'code' => $code,
                'name' => $str($r['SpecialRequest'] ?? null, 150, $code),
                'sort_order' => (int) ($r['Orders'] ?? 0),
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('special_requests', count($sp1325), $chunkInsert($db, 'special_requests', $srqRows));

        // 16. registration_statuses (SP1311)
        $sp1311 = $loadJsonTable($sourceDir, 'SP1311');
        $regStatusCodes = [];
        $regRows = [];
        foreach ($sp1311 as $idx => $r) {
            $bsId = (int) $r['BookingStatusId'];
            if (isset($regStatusCodes[$bsId])) {
                continue;
            }
            $regStatusCodes[$bsId] = true;
            $regRows[] = [
                'id' => $idx + 1,
                'booking_status_id' => $bsId,
                'name' => $str($r['BookingStatusName'] ?? null, 255, 'Status ' . $bsId),
                'color' => $str($r['BookingStatusColor'] ?? null, 255),
                'cut_off_day' => (int) ($r['CutoffDay'] ?? 0),
                'description' => $str($r['Description'] ?? null, 255),
                'is_hidden' => in_array((string) ($r['IsHidden'] ?? '0'), ['1', 'Y', 'y', 'true'], true) ? 1 : 0,
                'is_availability' => (int) ($r['IsAvailability'] ?? 1),
                'bk_definite' => (int) ($r['BKDefinite'] ?? 0),
                'vietnamese' => $str($r['Vietnamese'] ?? null, 255),
                'english' => $str($r['English'] ?? null, 255),
                'order_index' => $r['OrderIndex'] !== null ? (int) $r['OrderIndex'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('registration_statuses', count($sp1311), $chunkInsert($db, 'registration_statuses', $regRows));

        // 17. room_rate_codes (SP1340), room_rate_plans (SP1341), room_rate_daily_mappings (SP1342)
        $sp1340 = $loadJsonTable($sourceDir, 'SP1340');
        $rcCodeSet = [];
        $rrcRows = [];
        foreach ($sp1340 as $r) {
            $ma = $str($r['Ma'] ?? null, 20);
            if ($ma === null || isset($rcCodeSet[$ma])) {
                continue;
            }
            $rcCodeSet[$ma] = true;
            $type = $str($r['Type'] ?? null, 10, 'FIT');
            $rrcRows[] = [
                'Ma' => $ma,
                'Description' => $str($r['Description'] ?? null, 150),
                'CreateDate' => $dateTime($r['CreateDate'] ?? null),
                'BeginDate' => $dateOnly($r['BeginDate'] ?? null),
                'EndDate' => $dateOnly($r['EndDate'] ?? null),
                'IncludeBF' => (int) ($r['IncludeBF'] ?? 0),
                'IsGIT' => strtoupper((string) $type) === 'GIT' ? 1 : 0,
                'Currency' => $str($r['Currency'] ?? null, 5, 'VND'),
                'PromotionCode' => $str($r['PromotionCode'] ?? null, 20),
                'SourceCode' => $r['SourceCode'] !== null ? (int) $r['SourceCode'] : null,
                'MarketSegment' => $r['MarketSegment'] !== null ? (int) $r['MarketSegment'] : null,
                'Type' => $type,
                'Value' => $r['Value'] ?? null,
                'Disable' => (int) ($r['Disable'] ?? 0),
                'AllowChangeRate' => (int) ($r['AllowChangeRate'] ?? 0),
                'IsChannelManager' => (int) ($r['IsChannelManager'] ?? 0),
            ];
        }
        $recordStat('room_rate_codes', count($sp1340), $chunkInsert($db, 'room_rate_codes', $rrcRows));

        $sp1341 = $loadJsonTable($sourceDir, 'SP1341');
        $rrpSeen = [];
        $rrpRows = [];
        foreach ($sp1341 as $r) {
            $rc = $str($r['RateCode'] ?? null, 20);
            $code = $str($r['Code'] ?? null, 20);
            if (! $rc || ! $code || ! isset($rcCodeSet[$rc]) || isset($rrpSeen["{$rc}|{$code}"])) {
                continue;
            }
            $rrpSeen["{$rc}|{$code}"] = true;
            $rrpRows[] = [
                'RateCode' => $rc,
                'Code' => $code,
                'Description' => $str($r['Description'] ?? null, 150),
                'BeginDate' => $dateOnly($r['BeginDate'] ?? null),
                'EndDate' => $dateOnly($r['EndDate'] ?? null),
                'Period' => $r['Period'] ?? null,
            ];
        }
        $recordStat('room_rate_plans', count($sp1341), $chunkInsert($db, 'room_rate_plans', $rrpRows));

        $sp1342 = $loadJsonTable($sourceDir, 'SP1342');
        $rrdSeen = [];
        $rrdRows = [];
        foreach ($sp1342 as $r) {
            $rc = $str($r['RateCode'] ?? null, 20);
            $dt = $dateOnly($r['Date'] ?? null);
            $code = $str($r['Code'] ?? null, 20, '');
            if (! $rc || ! $dt || ! isset($rcCodeSet[$rc]) || isset($rrdSeen["{$rc}|{$dt}"])) {
                continue;
            }
            $rrdSeen["{$rc}|{$dt}"] = true;
            $rrdRows[] = [
                'RateCode' => $rc,
                'Date' => $dt,
                'Code' => $code,
            ];
        }
        $recordStat('room_rate_daily_mappings', count($sp1342), $chunkInsert($db, 'room_rate_daily_mappings', $rrdRows));

        // 18. outlets & housekeeping_outlets (SP5409)
        $sp5409 = $loadJsonTable($sourceDir, 'SP5409');
        $outSeen = [];
        $hkOutSeen = [];
        $outRows = [];
        $hkOutRows = [];
        foreach ($sp5409 as $r) {
            $code = $str($r['OutletId'] ?? null, 255);
            if ($code === null || isset($outSeen[$code])) {
                continue;
            }
            $outSeen[$code] = true;
            $dept = $str($r['Department'] ?? null, 255, 'FO');
            $svc = $str($r['Services'] ?? null, 255);
            $outRows[] = [
                'code' => $code,
                'name' => $str($r['Name'] ?? null, 255, $code),
                'department_code' => $dept,
                'service_code' => $svc,
                'is_active' => (int) ($r['OL_IsEnable'] ?? 1),
                'order_index' => (int) ($r['OrderIndex'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (strtoupper($dept) === 'HK' && ! isset($hkOutSeen[$code])) {
                $hkOutSeen[$code] = true;
                $hkOutRows[] = [
                    'code' => mb_substr($code, 0, 30, 'UTF-8'),
                    'name' => $str($r['Name'] ?? null, 100, $code),
                    'service_code' => mb_substr($svc ?: $code, 0, 30, 'UTF-8'),
                    'is_active' => (int) ($r['OL_IsEnable'] ?? 1),
                    'order_index' => (int) ($r['OrderIndex'] ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        $recordStat('outlets', count($sp5409), $chunkInsert($db, 'outlets', $outRows));
        $recordStat('housekeeping_outlets', count($hkOutRows), $chunkInsert($db, 'housekeeping_outlets', $hkOutRows));

        // 19. product_categories (SP6002) & products (SP6005)
        $sp6002 = $loadJsonTable($sourceDir, 'SP6002');
        $pcSet = [];
        $pcRows = [];
        foreach ($sp6002 as $r) {
            $id = (int) $r['Ma'];
            $pcSet[$id] = true;
            $pcRows[] = [
                'id' => $id,
                'name' => $str($r['TypeName'] ?? null, 255, 'Category ' . $id),
                'outlet' => $str($r['Outlet'] ?? null, 50),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('product_categories', count($sp6002), $chunkInsert($db, 'product_categories', $pcRows));
        $firstPc = (int) (array_key_first($pcSet) ?? 1);

        $sp6005 = $loadJsonTable($sourceDir, 'SP6005');
        $prodSet = [];
        $prodRows = [];
        foreach ($sp6005 as $r) {
            $id = (int) $r['Ma'];
            $prodSet[$id] = true;
            $catId = (int) ($r['ProductType'] ?? 0);
            $prodRows[] = [
                'id' => $id,
                'product_category_id' => isset($pcSet[$catId]) ? $catId : $firstPc,
                'name' => $str($r['Product'] ?? null, 255, 'Product ' . $id),
                'currency' => $str($r['Currency'] ?? null, 20),
                'price' => (float) ($r['Rate'] ?? 0),
                'note' => $str($r['Note'] ?? null, 255),
                'change_table' => (int) ($r['ChangeTable'] ?? 0),
                'open_key' => (int) ($r['OpenKey'] ?? 0),
                'is_alcohol' => (int) ($r['Alcohol'] ?? 0),
                'goods' => $str($r['Goods'] ?? null, 50),
                'image' => $str($r['Image'] ?? null, 255),
                'is_in_stock' => (int) ($r['isInStock'] ?? 0),
                'service_charge_percent' => (float) ($r['ServiceCharge'] ?? 0),
                'tax_percent' => (float) ($r['Tax'] ?? 0),
                'special_tax_percent' => (float) ($r['SpecialTax'] ?? 0),
                'original_amount' => (float) ($r['OriginalAmount'] ?? 0),
                'service_charge_amount' => (float) ($r['ServiceChargeAmount'] ?? 0),
                'tax_amount' => (float) ($r['TaxAmount'] ?? 0),
                'special_tax_amount' => (float) ($r['SpecialTaxAmount'] ?? 0),
                'inventory_id' => $str($r['InventoryId'] ?? null, 50),
                'flexible_price' => (int) ($r['FlexiblePrice'] ?? 0),
                'product_code' => $str($r['ProductCode'] ?? null, 255),
                'debit_account' => $str($r['DebitAccount'] ?? null, 20),
                'credit_account' => $str($r['CreditAccount'] ?? null, 20),
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('products', count($sp6005), $chunkInsert($db, 'products', $prodRows));

        // 20. bookings (SP2000)
        $bookingSet = [];
        $bkRows = [];
        foreach ($sp2000 as $r) {
            $id = (int) $r['Ma'];
            $arr = $dateOnly($r['ArrivalDate'] ?? null, '2000-01-01');
            $nights = max(0, (int) ($r['NumOfDays'] ?? 0));
            $dep = date('Y-m-d', strtotime($arr . " +{$nights} days"));
            $bDate = $dateOnly($r['BookingDate'] ?? null, $arr);
            $rawComp = (int) (($r['Company'] ?? 0) > 0 ? $r['Company'] : ($r['TravelAgency'] ?? 0));
            $mktId = $r['MarketSegment'] !== null ? (int) $r['MarketSegment'] : null;
            $srcId = $r['SourceCode'] !== null ? (int) $r['SourceCode'] : null;
            $bkrId = $r['Booker'] !== null ? (int) $r['Booker'] : null;
            $pmCode = $str($r['PaymentMethod'] ?? null, 50);
            $regBs = $r['BookingStatus'] !== null ? (int) $r['BookingStatus'] : null;
            $st = (int) ($r['Status'] ?? 0);
            if (! in_array($st, [0, 1, 2, 3, 4, 100], true)) {
                $st = 0;
            }
            $bookingSet[$id] = true;
            $bkRows[] = [
                'id' => $id,
                'booking_name' => $str($r['BookingName'] ?? null, 255, 'Booking ' . $id),
                'arrival_date' => $arr,
                'departure_date' => $dep,
                'num_of_days' => min(65535, $nights),
                'booking_date' => $bDate,
                'booking_time' => $cleanTime($r['BookingTime'] ?? null),
                'confirm_date' => $dateOnly($r['ConfirmDate'] ?? null),
                'expired_date' => $dateOnly($r['ExpiredDate'] ?? null),
                'arrival_flight' => $str($r['ArrivalFlight'] ?? null, 255),
                'arrival_flight_date' => $dateTime($r['ArrivalFlightDate'] ?? null),
                'departure_flight' => $str($r['DepartureFlight'] ?? null, 255),
                'departure_flight_date' => $dateTime($r['DepartureFlightDate'] ?? null),
                'status' => $st,
                'registration_status_id' => ($regBs !== null && isset($regStatusCodes[$regBs])) ? $regBs : null,
                'color' => $str($r['Color'] ?? null, 20),
                'is_git' => 0,
                'is_day_use' => trim((string) ($r['DayUse'] ?? '')) === '1' ? 1 : 0,
                'breakfast_included' => ((float) ($r['BreakfastIncluded'] ?? 0)) > 0 ? 1 : 0,
                'has_vat' => trim((string) ($r['Provide2'] ?? '')) === '1' ? 1 : 0,
                'is_master_room_rate' => (int) ($r['MasterFolio'] ?? 0),
                'legacy_walk_in' => $r['WalkIn'],
                'company_id' => ($rawComp > 0 && isset($compSet[$rawComp])) ? $rawComp : null,
                'market_id' => ($mktId && isset($mktSet[$mktId])) ? $mktId : null,
                'customer_source_id' => ($srcId && isset($srcSet[$srcId])) ? $srcId : null,
                'branch_id' => null,
                'booker_id' => ($bkrId && isset($bookerSet[$bkrId])) ? $bkrId : null,
                'contact_name' => $str($r['Contact'] ?? null, 255),
                'contact_email' => $str($r['Email'] ?? null, 255),
                'contact_phone' => $str($r['Phone'] ?? null, 255),
                'payment_method_id' => ($pmCode && isset($pmIdByCode[$pmCode])) ? $pmIdByCode[$pmCode] : null,
                'payment_value' => (float) ($r['PaymentValue'] ?? 0),
                'card_no' => $str($r['CardNo'] ?? null, 255),
                'card_holder' => $str($r['CardHolder'] ?? null, 255),
                'card_cvv' => $str($r['CardCVV'] ?? null, 255),
                'card_expired' => $dateOnly($r['Expired'] ?? null),
                'commission' => $r['ComValue'] !== null ? (float) $r['ComValue'] : null,
                'voucher_info' => $str($r['VoucherInfo'] ?? null, 255),
                'external_booking_code' => $str($r['BookingCode'] ?? null, 255) ?? $str($r['BookingID'] ?? null, 255),
                'event_code' => $str($r['EventCode'] ?? null, 255),
                'note' => $r['Note'] ?? null,
                'sales_person' => $str($r['SalesPerson'] ?? null, 255),
                'created_by' => $str($r['Username'] ?? null, 255, 'system'),
                'created_by_user_id' => $resolveUserId($r['Username'] ?? null),
                'updated_by' => $str($r['UserUpdate'] ?? $r['EditBy'] ?? null, 255),
                'module' => $str($r['Module'] ?? null, 255, 'FO'),
                'edit_count' => (int) ($r['EditCount'] ?? 0),
                'edit_message' => $r['EditMessage'] ?? null,
                'edit_date' => $dateTime($r['EditDate'] ?? null),
                'is_service_only' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('bookings', count($sp2000), $chunkInsert($db, 'bookings', $bkRows));

        // 21. booking_rooms (SP2100)
        $sp2100 = $loadJsonTable($sourceDir, 'SP2100');
        $brBookingMap = [];
        $brRows = [];
        foreach ($sp2100 as $r) {
            $id = $str($r['Ma'] ?? null, 50);
            if ($id === null || isset($brBookingMap[$id])) {
                continue;
            }
            $bkId = $r['BookingId'] !== null ? (int) $r['BookingId'] : null;
            if ($bkId !== null && ! isset($bookingSet[$bkId])) {
                $bkId = null;
            }
            $brBookingMap[$id] = $bkId;
            $roomNo = $str($r['Room'] ?? null, 20);
            $validRoomNo = ($roomNo !== null && isset($roomSet[$roomNo])) ? $roomNo : null;
            $rcId = $r['RoomType'] !== null ? (int) $r['RoomType'] : null;
            $arr = $dateOnly($r['ArrivalDate'] ?? null, '2000-01-01');
            $dep = $dateOnly($r['DepartureDate'] ?? null, $arr);
            $st = (int) ($r['Status'] ?? 0);
            if (! in_array($st, [0, 1, 2, 3, 4, 100], true)) {
                $st = 0;
            }
            $brRows[] = [
                'id' => $id,
                'booking_id' => $bkId,
                'room_number' => $validRoomNo,
                'room_class_id' => ($rcId && isset($rcSet[$rcId])) ? $rcId : null,
                'original_room_class_id' => (static function ($raw, array $rcSet): ?string {
                    $clean = explode(',', trim((string) ($raw ?? '')), 2)[0];
                    if ($clean === '' || ! preg_match('/^([0-9]+)(?:-[0-9]+)?$/', $clean, $m)) {
                        return null;
                    }
                    return isset($rcSet[(int) $m[1]]) ? $clean : null;
                })($r['Pack4'] ?? null, $rcSet),
                'RoomKind' => $r['RoomKind'] !== null ? (int) $r['RoomKind'] : null,
                'arrival_date' => $arr,
                'departure_date' => $dep,
                'planned_departure_date' => $dep,
                'NumOfDays' => $r['NumOfDays'] !== null ? max(0, (int) $r['NumOfDays']) : null,
                'ActutalNumOfDays' => $r['ActualNumOfDays'] !== null ? max(0, (int) $r['ActualNumOfDays']) : null,
                'actual_arrival_date' => $dateOnly($r['ActualArrivalDate'] ?? null),
                'arrival_time' => $cleanTime($r['ArrivalTime'] ?? null),
                'CheckoutDate' => $dateOnly($r['CheckoutDate'] ?? null),
                'CheckoutTime' => $cleanTime($r['CheckoutTime'] ?? null),
                'rate' => (float) ($r['Rate'] ?? 0),
                'rate_code' => $str($r['RoomRateCode'] ?? null, 50),
                'breakfast' => ((int) ($r['Breakfast'] ?? 0)) > 0 ? 1 : 0,
                'is_day_use' => trim((string) ($r['DayUse'] ?? '')) === '1' ? 1 : 0,
                'adults' => max(0, min(255, (int) ($r['Adult'] ?? 0))),
                'babies' => 0,
                'children_qty' => max(0, min(255, (int) ($r['Child'] ?? 0))),
                'extra_bed_qty' => max(0, min(255, (int) ($r['ExtraBed'] ?? 0))),
                'extra_bed_rate' => (float) ($r['ExtraBedRate'] ?? 0),
                'status' => $st,
                'no_show_day' => $r['NoShowDay'] !== null ? max(0, (int) $r['NoShowDay']) : null,
                'move_room' => $str($r['MoveRoom'] ?? null, 20),
                'note' => $r['Description'] ?? null,
                'reason' => $r['Reason'] ?? null,
                'created_by' => $str($r['Username'] ?? $r['CreatedUser'] ?? null, 255),
                'updated_by' => $str($r['UpdatedUser'] ?? null, 255),
                'check_in_user' => $str($r['UsernameCheckIn'] ?? null, 100),
                'check_out_user' => $str($r['UsernameCheckout'] ?? null, 100),
                'created_at' => $combineDateAndTime($r['CreatedDate'] ?? null, $r['CreatedHour'] ?? null) ?? $now,
                'updated_at' => $combineDateAndTime($r['UpdatedDate'] ?? null, $r['UpdatedHour'] ?? null) ?? $now,
            ];
        }
        $recordStat('booking_rooms', count($sp2100), $chunkInsert($db, 'booking_rooms', $brRows));

        // 22a. guest_types (optional SP8042 upsert) & province lookup (provinces + optional asmprovince)
        $sp8042 = $loadJsonTable($sourceDir, 'SP8042');
        if ($sp8042 !== []) {
            $gtUpserted = 0;
            foreach ($sp8042 as $r) {
                $gtId = (int) ($r['Ma'] ?? 0);
                $gtName = $str($r['GuestType'] ?? null, 100);
                if ($gtId <= 0 || $gtName === null) {
                    continue;
                }
                $gtCode = preg_replace('/\s+/', '', $gtName) ?: ('GT' . $gtId);
                $existingGt = $db->table('guest_types')->where('id', $gtId)->first();
                if ($existingGt) {
                    $db->table('guest_types')->where('id', $gtId)->update([
                        'name' => $gtName,
                        'order_index' => $gtId,
                        'is_active' => 1,
                        'updated_at' => $now,
                    ]);
                } else {
                    $db->table('guest_types')->insert([
                        'id' => $gtId,
                        'code' => mb_substr($gtCode, 0, 20, 'UTF-8'),
                        'name' => $gtName,
                        'description' => $gtName,
                        'order_index' => $gtId,
                        'is_active' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                $gtUpserted++;
            }
            $recordStat('guest_types', count($sp8042), $gtUpserted);
        }

        $provinceById = [];
        foreach ($db->table('provinces')->get(['id', 'name']) as $provRow) {
            $provinceById[(int) $provRow->id] = $str($provRow->name ?? null, 100);
        }
        foreach ($loadJsonTable($sourceDir, 'asmprovince') as $asmRow) {
            $asmId = (int) ($asmRow['id'] ?? 0);
            $asmName = $str($asmRow['fullName'] ?? ($asmRow['name'] ?? null), 100);
            if ($asmId > 0 && $asmName !== null) {
                $provinceById[$asmId] = $asmName;
            }
        }

        // 22. guests (SP2300)
        $sp2300 = $loadJsonTable($sourceDir, 'SP2300');
        $guestSet = [];
        $guestRows = [];
        foreach ($sp2300 as $r) {
            $id = $str($r['Id'] ?? null, 50);
            if ($id === null || isset($guestSet[$id])) {
                continue;
            }
            $guestSet[$id] = true;
            $nameParts = array_filter([
                $str($r['Ho'] ?? null),
                $str($r['MiddleName'] ?? null),
                $str($r['FirstName'] ?? null),
            ], static fn ($p) => $p !== null && $p !== '');
            $fullName = $nameParts ? implode(' ', $nameParts) : $id;
            $fullName = mb_substr($fullName, 0, 200, 'UTF-8');
            $gender = $r['Gender'] !== null ? max(0, min(255, (int) $r['Gender'])) : null;
            $gs = $r['GuestStatus'] !== null ? max(0, min(255, (int) $r['GuestStatus'])) : null;
            $guestRows[] = [
                'id' => $id,
                'full_name' => $fullName,
                'title' => $str($r['Title'] ?? null, 20),
                'id_type' => $str($r['KindOfPaper'] ?? null, 50),
                'id_issue_date' => $dateOnly($r['IssueDate'] ?? null),
                'passport_number' => $str($r['Passport'] ?? null, 50),
                'dob' => $dateOnly($r['Birthday'] ?? null),
                'gender' => $gender,
                'nationality_code' => $str($r['Nationality'] ?? null, 5),
                'phone' => $str($r['Phone'] ?? null, 20),
                'email' => $str($r['Email'] ?? null, 150),
                'address' => $str($r['Address'] ?? null, 500),
                'guest_type' => $str($r['GuestType'] ?? null, 50),
                'province' => $str($r['Province'] ?? null, 100)
                    ?? (($asmId = is_numeric($r['AsmProvince'] ?? null) ? (int) $r['AsmProvince'] : 0) > 0 ? ($provinceById[$asmId] ?? null) : null),
                'district' => $str($r['District'] ?? null, 100),
                'ward' => $str($r['Ward'] ?? null, 100),
                'visa_no' => $str($r['Visa'] ?? null, 50),
                'entry_date' => $dateOnly($r['EntryDate'] ?? null),
                'visa_expiry_date' => $dateOnly($r['VisaDate'] ?? null),
                'border_gate' => $str($r['BorderGate'] ?? null, 100),
                'note' => $r['Note'] ?? null,
                'guest_status' => $gs,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('guests', count($sp2300), $chunkInsert($db, 'guests', $guestRows));
        unset($sp2300, $guestRows);
        gc_collect_cycles();

        // 23. booking_room_guests (SP2200)
        $sp2200 = $loadJsonTable($sourceDir, 'SP2200');
        $brgSeen = [];
        $brgRows = [];
        foreach ($sp2200 as $r) {
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            $gId = $str($r['CustomerId'] ?? null, 50);
            if (! $rrId || ! $gId || ! isset($brBookingMap[$rrId], $guestSet[$gId])) {
                continue;
            }
            $key = "{$rrId}|{$gId}";
            if (isset($brgSeen[$key])) {
                continue;
            }
            $brgSeen[$key] = true;
            $brgRows[] = [
                'booking_room_id' => $rrId,
                'guest_id' => $gId,
                'is_primary' => ((int) ($r['IsMainGuest'] ?? 0)) > 0 ? 1 : 0,
                'actual_arrival_date' => $dateOnly($r['ArrivalDate'] ?? null),
                'actual_arrival_time' => $cleanTime($r['ArrivalTime'] ?? null),
                'actual_checkout_date' => $dateOnly($r['CheckoutDate'] ?? null),
                'actual_checkout_time' => $cleanTime($r['CheckoutTime'] ?? null),
                'checkin_by' => $str($r['UserCheckin'] ?? null, 100),
                'checkout_by' => $str($r['UserCheckout'] ?? null, 100),
                'breakfast' => ((int) ($r['Breakfast'] ?? 0)) > 0 ? 1 : 0,
                'status' => $r['Status'] !== null ? max(0, min(255, (int) $r['Status'])) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_room_guests', count($sp2200), $chunkInsert($db, 'booking_room_guests', $brgRows));
        unset($sp2200, $brgRows, $brgSeen);
        gc_collect_cycles();

        // 24. booking_children (SP2400), booking_room_children (SP2500), booking_child_breakfast_details (SP2401)
        $sp2500 = $loadJsonTable($sourceDir, 'SP2500');
        $sp2401 = $loadJsonTable($sourceDir, 'SP2401');
        $childPrimaryRoom = [];
        $childInfant = [];
        foreach ($sp2500 as $r) {
            $cid = $str($r['ChildID'] ?? null, 50);
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            if ($cid && $rrId && isset($brBookingMap[$rrId])) {
                if (! isset($childPrimaryRoom[$cid])) {
                    $childPrimaryRoom[$cid] = $rrId;
                }
                if ((int) ($r['IsInfant'] ?? 0) === 1) {
                    $childInfant[$cid] = true;
                }
            }
        }
        foreach ($sp2401 as $r) {
            $cid = $str($r['ChildID'] ?? null, 50);
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            if ($cid && $rrId && isset($brBookingMap[$rrId]) && ! isset($childPrimaryRoom[$cid])) {
                $childPrimaryRoom[$cid] = $rrId;
            }
        }

        $sp2400 = $loadJsonTable($sourceDir, 'SP2400');
        $childSet = [];
        $childRows = [];
        foreach ($sp2400 as $r) {
            $cid = $str($r['Id'] ?? null, 50);
            $rrId = $cid ? ($childPrimaryRoom[$cid] ?? null) : null;
            $bkId = $rrId ? ($brBookingMap[$rrId] ?? null) : null;
            if (! $cid || ! $bkId || isset($childSet[$cid])) {
                continue;
            }
            $childSet[$cid] = true;
            $nameParts = array_filter([
                $str($r['Ho'] ?? null),
                $str($r['MiddleName'] ?? null),
                $str($r['FirstName'] ?? null),
            ], static fn ($p) => $p !== null && $p !== '');
            $fullName = $nameParts ? mb_substr(implode(' ', $nameParts), 0, 200, 'UTF-8') : $cid;
            $childRows[] = [
                'id' => $cid,
                'booking_id' => $bkId,
                'booking_room_id' => $rrId,
                'full_name' => $fullName,
                'title' => $str($r['Title'] ?? null, 20),
                'dob' => $dateOnly($r['Birthday'] ?? null),
                'nationality_code' => $str($r['Nationality'] ?? null, 5),
                'id_type' => $str($r['KindOfPaper'] ?? null, 50),
                'id_issue_date' => $dateOnly($r['IssueDate'] ?? null),
                'passport_number' => $str($r['Passport'] ?? null, 50),
                'gender' => $r['Gender'] !== null ? max(0, min(255, (int) $r['Gender'])) : null,
                'phone' => $str($r['Phone'] ?? null, 20),
                'email' => $str($r['Email'] ?? null, 150),
                'province' => $str($r['Province'] ?? null, 100)
                    ?? (($asmId = is_numeric($r['AsmProvince'] ?? null) ? (int) $r['AsmProvince'] : 0) > 0 ? ($provinceById[$asmId] ?? null) : null),
                'district' => $str($r['District'] ?? null, 100),
                'ward' => $str($r['Ward'] ?? null, 100),
                'visa_no' => $str($r['Visa'] ?? null, 50),
                'entry_date' => $dateOnly($r['EntryDate'] ?? null),
                'visa_expiry_date' => $dateOnly($r['VisaDate'] ?? null),
                'border_gate' => $str($r['BorderGate'] ?? null, 100),
                'note' => $r['Note'] ?? null,
                'age_group' => isset($childInfant[$cid]) ? 'baby' : 'child',
                'child_status' => $r['ChildStatus'] !== null ? max(0, min(255, (int) $r['ChildStatus'])) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_children', count($sp2400), $chunkInsert($db, 'booking_children', $childRows));

        $brcSeen = [];
        $brcRows = [];
        foreach ($sp2500 as $r) {
            $cid = $str($r['ChildID'] ?? null, 50);
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            if (! $cid || ! $rrId || ! isset($childSet[$cid], $brBookingMap[$rrId])) {
                continue;
            }
            $k = "{$cid}|{$rrId}";
            if (isset($brcSeen[$k])) {
                continue;
            }
            $brcSeen[$k] = true;
            $brcRows[] = [
                'booking_child_id' => $cid,
                'booking_room_id' => $rrId,
                'status' => $r['Status'] !== null ? max(0, min(255, (int) $r['Status'])) : null,
                'actual_arrival_date' => $dateOnly($r['ArrivalDate'] ?? null),
                'actual_arrival_time' => $cleanTime($r['ArrivalTime'] ?? null),
                'actual_checkout_date' => $dateOnly($r['CheckoutDate'] ?? null),
                'actual_checkout_time' => $cleanTime($r['CheckoutTime'] ?? null),
                'checkin_by' => $str($r['UserCheckin'] ?? null, 100),
                'checkout_by' => $str($r['UserCheckout'] ?? null, 100),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_room_children', count($sp2500), $chunkInsert($db, 'booking_room_children', $brcRows));

        $bcdSeen = [];
        $bcdRows = [];
        foreach ($sp2401 as $r) {
            $cid = $str($r['ChildID'] ?? null, 50);
            $dt = $dateOnly($r['Date'] ?? null);
            if (! $cid || ! $dt || ! isset($childSet[$cid]) || isset($bcdSeen["{$cid}|{$dt}"])) {
                continue;
            }
            $bcdSeen["{$cid}|{$dt}"] = true;
            $bcdRows[] = [
                'booking_child_id' => $cid,
                'service_date' => $dt,
                'breakfast' => ((int) ($r['Breakfast'] ?? 0)) > 0 ? 1 : 0,
                'is_free' => ((float) ($r['Rate'] ?? 0)) == 0.0 && ((int) ($r['ExtraBreakfast'] ?? 0)) === 0 ? 1 : 0,
                'is_extra_charge' => ((int) ($r['ExtraBreakfast'] ?? 0)) > 0 ? 1 : 0,
                'is_room' => ((int) ($r['PostToRoom'] ?? 0)) > 0 ? 1 : 0,
                'amount' => (float) ($r['Rate'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_child_breakfast_details', count($sp2401), $chunkInsert($db, 'booking_child_breakfast_details', $bcdRows));

        // 25. booking_room_services (SP2102)
        $sp2102 = $loadJsonTable($sourceDir, 'SP2102');
        $brsRows = [];
        foreach ($sp2102 as $r) {
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            $svcCode = $str($r['ServiceId'] ?? null, 30);
            $sDate = $dateOnly($r['FromDate'] ?? null);
            if (! $rrId || ! $svcCode || ! $sDate || ! isset($brBookingMap[$rrId])) {
                continue;
            }
            $brsRows[] = [
                'booking_room_id' => $rrId,
                'service_code' => $svcCode,
                'service_name' => $r['Description'] ?? $svcCode,
                'service_date' => $sDate,
                'quantity' => (float) ($r['Quantity'] ?? 1),
                'rate' => (float) ($r['Rate'] ?? 0),
                'total_amount' => (float) ($r['Total'] ?? 0),
                'department' => $svcDeptCodeByCode[$svcCode] ?? 'FO',
                'is_room' => max(0, min(255, (int) ($r['IsRoom'] ?? 0))),
                'is_posted' => max(0, min(255, (int) ($r['Status'] ?? 0))),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_room_services', count($sp2102), $chunkInsert($db, 'booking_room_services', $brsRows));
        unset($sp2102, $brsRows);
        gc_collect_cycles();

        // 26. booking_room_special_requests (SP2107)
        $sp2107 = $loadJsonTable($sourceDir, 'SP2107');
        $brsrSeen = [];
        $brsrRows = [];
        foreach ($sp2107 as $r) {
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            $srId = (int) ($r['Id'] ?? 0);
            if (! $rrId || ! $srId || ! isset($brBookingMap[$rrId], $srqSet[$srId])) {
                continue;
            }
            $k = "{$rrId}|{$srId}";
            if (isset($brsrSeen[$k])) {
                continue;
            }
            $brsrSeen[$k] = true;
            $brsrRows[] = [
                'booking_room_id' => $rrId,
                'special_request_id' => $srId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_room_special_requests', count($sp2107), $chunkInsert($db, 'booking_room_special_requests', $brsrRows));

        // 27. booking_cancel_logs (SP8053 booking + SP8052 room)
        $sp8053 = $loadJsonTable($sourceDir, 'SP8053');
        $sp8052 = $loadJsonTable($sourceDir, 'SP8052');
        $bclRows = [];
        foreach ($sp8053 as $r) {
            $bkId = (int) ($r['Ma'] ?? 0);
            if (! isset($bookingSet[$bkId])) {
                continue;
            }
            $cAt = $combineDateAndTime($r['CancelDate'] ?? null, $r['CancelTime'] ?? null) ?? $now;
            $user = $str($r['Username'] ?? null, 255);
            $bclRows[] = [
                'cancel_type' => 'booking',
                'booking_id' => $bkId,
                'booking_room_id' => null,
                'cancel_reason_id' => null,
                'note' => $r['CancelReason'] ?? null,
                'cancelled_by_user_id' => $resolveUserId($user),
                'cancelled_by_username' => $user,
                'cancelled_at' => $cAt,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach ($sp8052 as $r) {
            $rrId = $str($r['Ma'] ?? null, 50);
            if (! $rrId || ! isset($brBookingMap[$rrId])) {
                continue;
            }
            $cAt = $combineDateAndTime($r['CancelDate'] ?? null, $r['CancelTime'] ?? null) ?? $now;
            $user = $str($r['Username'] ?? null, 255);
            $bclRows[] = [
                'cancel_type' => 'room',
                'booking_id' => $brBookingMap[$rrId],
                'booking_room_id' => $rrId,
                'cancel_reason_id' => null,
                'note' => $r['CancelReason'] ?? null,
                'cancelled_by_user_id' => $resolveUserId($user),
                'cancelled_by_username' => $user,
                'cancelled_at' => $cAt,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('booking_cancel_logs', count($sp8053) + count($sp8052), $chunkInsert($db, 'booking_cancel_logs', $bclRows));

        // 28. late_checkins (SP4003), noshow_logs (SP4000), room_locks (SP4001/SP4002), room_do_not_move_locks (SP8022), room_status_change_logs (SP8065)
        $sp4003 = $loadJsonTable($sourceDir, 'SP4003');
        $lcRows = [];
        foreach ($sp4003 as $r) {
            $rrId = $str($r['Ma'] ?? null, 50);
            if (! $rrId || ! isset($brBookingMap[$rrId])) {
                continue;
            }
            $lcDt = $dateTime($r['LateCheckInDate'] ?? null, $now);
            $lcRows[] = [
                'booking_room_id' => $rrId,
                'late_checkin_date' => $lcDt,
                'actual_arrival_date' => $dateTime($r['ActualArrivalDate'] ?? null, $lcDt),
                'late_checkin_time' => $hhmm($r['LateCheckInTime'] ?? null, '00:00'),
                'reason' => $str($r['Reason'] ?? null, 200, ''),
                'status' => (int) ($r['Status'] ?? 0),
                'username' => $str($r['Username'] ?? null, 50, 'system'),
                'shift' => $str($r['Ca'] ?? null, 10, '1'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('late_checkins', count($sp4003), $chunkInsert($db, 'late_checkins', $lcRows));

        $sp4000 = $loadJsonTable($sourceDir, 'SP4000');
        $nsRows = [];
        foreach ($sp4000 as $r) {
            $rrId = $str($r['Ma'] ?? null, 50);
            if (! $rrId || ! isset($brBookingMap[$rrId])) {
                continue;
            }
            $nsDt = $dateTime($r['NoshowDate'] ?? null, $now);
            $nsRows[] = [
                'booking_room_id' => $rrId,
                'noshow_date' => $nsDt,
                'noshow_time' => $hhmm($r['NoshowTime'] ?? null, '00:00'),
                'reason' => $str($r['Reason'] ?? null, 200, ''),
                'status' => (int) ($r['Status'] ?? 0),
                'username' => $str($r['Username'] ?? null, 50, 'system'),
                'shift' => $str($r['Ca'] ?? null, 10, '1'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('noshow_logs', count($sp4000), $chunkInsert($db, 'noshow_logs', $nsRows));

        $sp4001 = $loadJsonTable($sourceDir, 'SP4001');
        $sp4002 = $loadJsonTable($sourceDir, 'SP4002');
        $rlRows = [];
        foreach (['OOO' => $sp4001, 'OOS' => $sp4002] as $lockType => $srcRows) {
            foreach ($srcRows as $r) {
                $roomNo = $str($r['Room'] ?? null, 255);
                if (! $roomNo || ! isset($roomSet[$roomNo])) {
                    continue;
                }
                $st = (int) ($r['Status'] ?? 1);
                $createdAt = $combineDateAndTime($r['Date'] ?? null, $r['OpenTime'] ?? null) ?? $now;
                $rlRows[] = [
                    'room_number' => $roomNo,
                    'start_date' => $combineDateAndTime($r['BeginDate'] ?? null, $r['BeginTime'] ?? null, '00:00:00'),
                    'end_date' => $combineDateAndTime($r['EndDate'] ?? null, $r['EndTime'] ?? null, '23:59:59'),
                    'reason' => $str($r['Note'] ?? null, 255, ''),
                    'status' => (string) $st,
                    'username' => $str($r['UserName'] ?? null, 255),
                    'lock_type' => $lockType,
                    'is_active' => $st === 1 ? 1 : 0,
                    'unlock_username' => $str($r['UserUnLock'] ?? null, 255),
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            }
        }
        $recordStat('room_locks', count($sp4001) + count($sp4002), $chunkInsert($db, 'room_locks', $rlRows));

        $sp8022 = $loadJsonTable($sourceDir, 'SP8022');
        $dnmRows = [];
        foreach ($sp8022 as $r) {
            $rrId = $str($r['RentalRoom'] ?? null, 50);
            if (! $rrId || ! isset($brBookingMap[$rrId])) {
                continue;
            }
            $user = $str($r['UserLock'] ?? null, 255);
            $dnmRows[] = [
                'booking_room_id' => $rrId,
                'locked_by_user_id' => $resolveUserId($user),
                'locked_by_username' => $user,
                'locked_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('room_do_not_move_locks', count($sp8022), $chunkInsert($db, 'room_do_not_move_locks', $dnmRows));

        $roomStatusIdByLegacyCode = [
            1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 6, 7 => 7, 8 => 8,
            11 => 11, 12 => 12, 13 => 13, 14 => 14, 16 => 16,
        ];
        $sp8065 = $loadJsonTable($sourceDir, 'SP8065');
        $rsclSeen = [];
        $rsclRows = [];
        foreach ($sp8065 as $r) {
            $legId = (int) $r['Id'];
            if (isset($rsclSeen[$legId])) {
                continue;
            }
            $rsclSeen[$legId] = true;
            $dt = $dateTime($r['Date'] ?? null);
            $sf = $r['StatusFrom'] !== null ? (int) $r['StatusFrom'] : null;
            $st = $r['StatusTo'] !== null ? (int) $r['StatusTo'] : null;
            $rsclRows[] = [
                'legacy_id' => $legId,
                'changed_at' => $dt,
                'business_date' => $dt ? substr($dt, 0, 10) : null,
                'username' => $str($r['Username'] ?? null, 50),
                'room' => $str($r['Room'] ?? null, 50),
                'status_from_id' => ($sf !== null && isset($roomStatusIdByLegacyCode[$sf])) ? $roomStatusIdByLegacyCode[$sf] : null,
                'status_to_id' => ($st !== null && isset($roomStatusIdByLegacyCode[$st])) ? $roomStatusIdByLegacyCode[$st] : null,
                'legacy_status_from_code' => $sf,
                'legacy_status_to_code' => $st,
                'source' => 'legacy',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('room_status_change_logs', count($sp8065), $chunkInsert($db, 'room_status_change_logs', $rsclRows));
        unset($sp8065, $rsclRows, $rsclSeen);
        gc_collect_cycles();

        // 29. service_bills (SP3000) & service_bill_details (SP3001) & room_night_bills (SP3004)
        $sbSrcCnt = 0;
        $sbDstCnt = 0;
        $sbSet = [];
        foreach ($streamJsonFiles($sourceDir, 'SP3000') as $chunkData) {
            $sbSrcCnt += count($chunkData);
            $sbRows = [];
            foreach ($chunkData as $r) {
                $ma = (int) $r['Ma'];
                if (isset($sbSet[$ma])) {
                    continue;
                }
                $sbSet[$ma] = true;
                $sbRows[] = [
                    'Ma' => $ma,
                    'Date' => $dateTime($r['Date'] ?? null, $now),
                    'OpenTime' => $hhmm($r['OpenTime'] ?? null, '00:00'),
                    'Guest' => $str($r['Guest'] ?? null, 100, ''),
                    'DepartmentId' => $str($r['DepartmentId'] ?? null, 2, 'FO'),
                    'ServiceId' => $str($r['ServiceId'] ?? null, 50, ''),
                    'DescriptionServive' => $r['DescriptionServive'] ?? null,
                    'Quantity' => $r['Quantity'] !== null ? (float) $r['Quantity'] : 1.0,
                    'Amount' => $r['Amount'] !== null ? (float) $r['Amount'] : 0.0,
                    'ServiceCharge' => $r['ServiceCharge'] !== null ? (float) $r['ServiceCharge'] : 0.0,
                    'SpecialTax' => $r['SpecialTax'] !== null ? (float) $r['SpecialTax'] : 0.0,
                    'Tax' => $r['Tax'] !== null ? (float) $r['Tax'] : 0.0,
                    'Currency' => $str($r['Currency'] ?? null, 3, 'VND'),
                    'Exchange' => $r['Exchange'] !== null ? (float) $r['Exchange'] : 1.0,
                    'Edit' => (int) ($r['Edit'] ?? 0),
                    'Folio' => $str($r['Folio'] ?? null, 1),
                    'PaymentId' => $r['PaymentID'] !== null ? (int) $r['PaymentID'] : null,
                    'VatId' => $r['VatId'] !== null ? (int) $r['VatId'] : null,
                    'RegisterId1' => $r['RegisterId1'] !== null ? (int) $r['RegisterId1'] : null,
                    'RentalRoomId1' => $str($r['RentalRoomId1'] ?? null, 50),
                    'CustomerId1' => $str($r['CustomerId1'] ?? null, 50),
                    'CompanyId1' => $r['CompanyId1'] !== null ? (int) $r['CompanyId1'] : null,
                    'RegisterID2' => $r['RegisterID2'] !== null ? (int) $r['RegisterID2'] : null,
                    'RentalRoomId2' => $str($r['RentalRoomId2'] ?? null, 50),
                    'CustomerId2' => $str($r['CustomerId2'] ?? null, 50),
                    'CompanyId2' => $r['CompanyId2'] !== null ? (int) $r['CompanyId2'] : null,
                    'Username' => $str($r['Username'] ?? null, 50, 'system'),
                    'employee_code' => null,
                    'Ca' => $str($r['Ca'] ?? null, 1),
                    'Status' => $r['Status'] !== null ? max(0, min(65535, (int) $r['Status'])) : 1,
                    'InvoiceId' => $r['InvoiceId'] !== null ? (int) $r['InvoiceId'] : null,
                    'Outlet' => $str($r['Outlet'] ?? null, 10),
                    'Pack1' => $str($r['Pack1'] ?? null, 50),
                    'Pack2' => $str($r['Pack2'] ?? null, 50),
                    'Pack3' => $str($r['Pack3'] ?? null, 500),
                    'Year' => $r['Year'] !== null ? max(0, (int) $r['Year']) : null,
                    'Month' => $r['Month'] !== null ? max(0, min(255, (int) $r['Month'])) : null,
                    'Day' => $r['Day'] !== null ? max(0, min(255, (int) $r['Day'])) : null,
                    'CreatedUser' => $str($r['CreatedUser'] ?? null, 50),
                    'CreatedDate' => $dateTime($r['CreatedDate'] ?? null),
                    'CreatedHour' => $hhmm($r['CreatedHour'] ?? null),
                    'UpdatedDate' => $dateTime($r['UpdatedDate'] ?? null),
                    'AdjustmentBillId' => $r['AdjustmentBillId'] !== null ? (int) $r['AdjustmentBillId'] : null,
                    'IsAdjustment' => (int) ($r['IsAdjustment'] ?? 0),
                    'MisaRefId' => $str($r['MisaRefId'] ?? null, 50),
                    'RefId' => $str($r['RefId'] ?? null, 10),
                    'NotPrint' => $r['NotPrint'] !== null ? (int) $r['NotPrint'] : null,
                    'VATNumber' => $str($r['VATNumber'] ?? null, 40),
                    'Serial' => $str($r['Serial'] ?? null, 20),
                    'InvoiceNumber' => $str($r['InvoiceNumber'] ?? null, 20),
                    'DebitAccount' => $str($r['DebitAccount'] ?? null, 20),
                    'CreditAccount' => $str($r['CreditAccount'] ?? null, 20),
                    'RevenueAccount' => $str($r['RevenueAccount'] ?? null, 20),
                    'CostAccount' => $str($r['CostAccount'] ?? null, 20),
                    'BillExchangeRate' => $r['BillExchangeRate'] !== null ? (float) $r['BillExchangeRate'] : null,
                    'BillExchangeAmount' => $r['BillExchangeAmount'] !== null ? (float) $r['BillExchangeAmount'] : null,
                    'ParentBillId' => $r['ParentBillId'] !== null ? (int) $r['ParentBillId'] : null,
                    'UpdatedUser' => $str($r['UpdatedUser'] ?? null, 10),
                    'UpdatedHour' => $hhmm($r['UpdatedHour'] ?? null),
                    'OwnerUser' => $str($r['OwnerUser'] ?? null, 10),
                    'RootOwnerUser' => $str($r['RootOwnerUser'] ?? null, 10),
                    'ExchangeRate1' => $r['ExchangeRate1'] !== null ? (float) $r['ExchangeRate1'] : null,
                    'ExchangeRate2' => $r['ExchangeRate2'] !== null ? (float) $r['ExchangeRate2'] : null,
                    'TotalAmount1' => $r['TotalAmount1'] !== null ? (float) $r['TotalAmount1'] : null,
                    'TotalAmount2' => $r['TotalAmount2'] !== null ? (float) $r['TotalAmount2'] : null,
                    'Currency0' => $str($r['Currency0'] ?? null, 3),
                    'TotalAmount0' => $r['TotalAmount0'] !== null ? (float) $r['TotalAmount0'] : null,
                    'Currency1' => $str($r['Currency1'] ?? null, 3),
                    'ConvertRate' => $r['ConvertRate'] !== null ? (float) $r['ConvertRate'] : null,
                    'ConvertAmount' => $r['ConvertAmount'] !== null ? (float) $r['ConvertAmount'] : null,
                    'Currency2' => $str($r['Currency2'] ?? null, 3),
                    'ConvertRate2' => $r['ConvertRate2'] !== null ? (float) $r['ConvertRate2'] : null,
                    'ConvertAmount2' => $r['ConvertAmount2'] !== null ? (float) $r['ConvertAmount2'] : null,
                    'IsSyncT' => $r['IsSyncT'] !== null ? (int) $r['IsSyncT'] : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $sbDstCnt += $chunkInsert($db, 'service_bills', $sbRows);
            unset($chunkData, $sbRows);
            gc_collect_cycles();
        }
        $recordStat('service_bills', $sbSrcCnt, $sbDstCnt);
        unset($sbSet);

        $sbdSrcCnt = 0;
        $sbdDstCnt = 0;
        $sbdSeen = [];
        foreach ($streamJsonFiles($sourceDir, 'SP3001') as $chunkData) {
            $sbdSrcCnt += count($chunkData);
            $sbdRows = [];
            foreach ($chunkData as $r) {
                $bsId = (int) $r['BillServiceId'];
                $ma = (int) $r['Ma'];
                $k = "{$bsId}|{$ma}";
                if (isset($sbdSeen[$k])) {
                    continue;
                }
                $sbdSeen[$k] = true;
                $sbdRows[] = [
                    'BillServiceId' => $bsId,
                    'Ma' => $ma,
                    'DepartmentId' => $str($r['DepartmentId'] ?? null, 2, 'FO'),
                    'ServiceId' => $str($r['ServiceId'] ?? null, 50, ''),
                    'DescriptionServive' => $str($r['DescriptionServive'] ?? null, 400),
                    'OriginalRate' => $r['OriginalRate'] !== null ? (float) $r['OriginalRate'] : null,
                    'Quantity' => 1.0,
                    'ServiceCharge' => $r['ServiceCharge'] !== null ? (float) $r['ServiceCharge'] : null,
                    'SpecialTax' => $r['SpecialTax'] !== null ? (float) $r['SpecialTax'] : null,
                    'Tax' => $r['Tax'] !== null ? (float) $r['Tax'] : null,
                    'Amount' => $r['Amount'] !== null ? (float) $r['Amount'] : null,
                    'Currency' => $str($r['Currency'] ?? null, 3),
                    'Exchange' => $r['Exchange'] !== null ? (float) $r['Exchange'] : null,
                    'Pack1' => $str($r['Pack1'] ?? null, 50),
                    'Pack2' => $str($r['Pack2'] ?? null, 50),
                    'Pack3' => $str($r['Pack3'] ?? null, 500),
                    'DetailBillOriginalAmount' => $r['DetailBillOriginalAmount'] !== null ? (float) $r['DetailBillOriginalAmount'] : null,
                    'DiscountAmount' => $r['DiscountAmount'] !== null ? (float) $r['DiscountAmount'] : null,
                    'IncreaseAmount' => $r['IncreaseAmount'] !== null ? (float) $r['IncreaseAmount'] : null,
                    'VatId' => $r['VatId'] !== null ? (int) $r['VatId'] : null,
                    'VatNumber' => $str($r['VatNumber'] ?? null, 100),
                    'ServiceChargeAmount' => $r['ServiceChargeAmount'] !== null ? (float) $r['ServiceChargeAmount'] : null,
                    'SpecialTaxAmount' => $r['SpecialTaxAmount'] !== null ? (float) $r['SpecialTaxAmount'] : null,
                    'TaxAmount' => $r['TaxAmount'] !== null ? (float) $r['TaxAmount'] : null,
                    'BillExchangeRate' => $r['BillExchangeRate'] !== null ? (float) $r['BillExchangeRate'] : null,
                    'BillExchangeAmount' => $r['BillExchangeAmount'] !== null ? (float) $r['BillExchangeAmount'] : null,
                    'DetailBillTotalAmount' => $r['DetailBillTotalAmount'] !== null ? (float) $r['DetailBillTotalAmount'] : null,
                    'DetailBillServiceChargeAmount' => $r['DetailBillServiceChargeAmount'] !== null ? (float) $r['DetailBillServiceChargeAmount'] : null,
                    'DetailBillSpecialTaxAmount' => $r['DetailBillSpecialTaxAmount'] !== null ? (float) $r['DetailBillSpecialTaxAmount'] : null,
                    'DetailBillTaxAmount' => $r['DetailBillTaxAmount'] !== null ? (float) $r['DetailBillTaxAmount'] : null,
                    'OriginalAmount' => $r['OriginalAmount'] !== null ? (float) $r['OriginalAmount'] : null,
                ];
            }
            $sbdDstCnt += $chunkInsert($db, 'service_bill_details', $sbdRows);
            unset($chunkData, $sbdRows);
            gc_collect_cycles();
        }
        $recordStat('service_bill_details', $sbdSrcCnt, $sbdDstCnt);
        unset($sbdSeen);

        $rnbSrcCnt = 0;
        $rnbDstCnt = 0;
        $rnbSeen = [];
        foreach ($streamJsonFiles($sourceDir, 'SP3004') as $chunkData) {
            $rnbSrcCnt += count($chunkData);
            $rnbRows = [];
            foreach ($chunkData as $r) {
                $bId = (int) $r['BillId'];
                $dt = $dateOnly($r['Date'] ?? null);
                if (! $dt || isset($rnbSeen[$bId])) {
                    continue;
                }
                $rnbSeen[$bId] = true;
                $rnbRows[] = [
                    'bill_id' => $bId,
                    'adult' => max(0, min(65535, (int) ($r['Adult'] ?? 0))),
                    'child' => max(0, min(65535, (int) ($r['Child'] ?? 0))),
                    'is_room_night' => max(0, min(255, (int) ($r['IsRoomNight'] ?? 0))),
                    'breakfast_amount' => (float) ($r['BreakfatsAmount'] ?? 0),
                    'extrabed_amount' => (float) ($r['ExtrabedAmount'] ?? 0),
                    'date' => $dt,
                    'room' => $str($r['Room'] ?? null, 20),
                    'room_type_id' => $r['RoomTypeId'] !== null ? max(0, (int) $r['RoomTypeId']) : null,
                    'room_kind_id' => $r['KindRoomId'] !== null ? max(0, (int) $r['KindRoomId']) : null,
                    'breakfast' => max(0, min(65535, (int) ($r['Breakfast'] ?? 0))),
                    'extra_bed' => max(0, min(65535, (int) ($r['ExtraBed'] ?? 0))),
                    'rate_code' => $str($r['RateCode'] ?? null, 50),
                    'rate' => (float) ($r['Rate'] ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $rnbDstCnt += $chunkInsert($db, 'room_night_bills', $rnbRows);
            unset($chunkData, $rnbRows);
            gc_collect_cycles();
        }
        $recordStat('room_night_bills', $rnbSrcCnt, $rnbDstCnt);
        unset($rnbSeen);

        // 30. payments (SP3002), sales_invoices (SP3003), payment_debt_settlements (SP3007)
        $sp3002 = $loadJsonTable($sourceDir, 'SP3002');
        $paySet = [];
        $payRows = [];
        foreach ($sp3002 as $r) {
            $ma = (int) $r['Ma'];
            if (isset($paySet[$ma])) {
                continue;
            }
            $paySet[$ma] = true;
            $bkId = $r['RegisterID2'] !== null ? (int) $r['RegisterID2'] : null;
            $rrId = $str($r['RentalRoomId2'] ?? null, 50);
            $gId = $str($r['CustomerId2'] ?? null, 50);
            $compId = $r['CompanyId2'] !== null ? (int) $r['CompanyId2'] : null;
            $pack1 = $str($r['Pack1'] ?? null, 50);
            $payRows[] = [
                'id' => $ma,
                'legacy_id' => $ma,
                'payment_id' => $r['PaymentID'] !== null ? (int) $r['PaymentID'] : null,
                'booking_id' => ($bkId && isset($bookingSet[$bkId])) ? $bkId : null,
                'booking_room_id' => ($rrId && isset($brBookingMap[$rrId])) ? $rrId : null,
                'guest_id' => ($gId && isset($guestSet[$gId])) ? $gId : null,
                'company_id' => ($compId && isset($compSet[$compId])) ? $compId : null,
                'date' => $dateOnly($r['Date'] ?? null, $sysDateVal),
                'open_time' => $cleanTime($r['OpenTime'] ?? null),
                'guest_display' => $str($r['Guest'] ?? null, 255),
                'description' => $str($r['Description'] ?? null, 255),
                'amount' => (float) ($r['Amount'] ?? 0),
                'currency' => $str($r['Currency'] ?? null, 20, 'VND'),
                'pack2' => $str($r['Pack2'] ?? null, 10),
                'pack4' => $str($r['Pack4'] ?? null, 10),
                'folio_id' => is_numeric(trim((string) ($r['Folio'] ?? ''))) ? (int) trim((string) $r['Folio']) : null,
                'invoice_id' => $r['InvoiceId'] !== null ? (int) $r['InvoiceId'] : null,
                'reversal_ref' => is_numeric($pack1) ? (int) $pack1 : null,
                'payment_method_id' => $str($r['PaymentMethod'] ?? null, 50),
                'debit_account' => $str($r['DebitAccount'] ?? null, 255),
                'vat_number' => $str($r['VATNumber'] ?? null, 255),
                'serial' => $str($r['Serial'] ?? null, 255),
                'invoice_number' => $str($r['InvoiceNumber'] ?? null, 255),
                'status' => $r['Status'] !== null ? max(0, min(255, (int) $r['Status'])) : 1,
                'edit_flag' => (int) ($r['Edit'] ?? 0),
                'department_id' => $str($r['DepartmentId'] ?? null, 255),
                'outlet' => $str($r['Outlet'] ?? null, 255),
                'username' => $str($r['Username'] ?? null, 255),
                'shift' => $str($r['Ca'] ?? null, 255),
                'created_by' => $str($r['CreatedUser'] ?? $r['Username'] ?? null, 255),
                'updated_by' => $str($r['UpdatedUser'] ?? null, 255),
                'user_id' => $resolveUserId($r['Username'] ?? $r['CreatedUser'] ?? null),
                'legacy_payment_total_amount0' => $r['PaymentTotalAmount0'] !== null ? (float) $r['PaymentTotalAmount0'] : null,
                'legacy_payment_currency0' => $str($r['PaymentCurrency0'] ?? null, 3),
                'legacy_pack5' => $str($r['Pack5'] ?? null, 50),
                'created_at' => $combineDateAndTime($r['CreatedDate'] ?? null, $r['CreatedHour'] ?? null) ?? $now,
                'updated_at' => $combineDateAndTime($r['UpdatedDate'] ?? null, $r['UpdatedHour'] ?? null) ?? $now,
            ];
        }
        $recordStat('payments', count($sp3002), $chunkInsert($db, 'payments', $payRows));

        $sp3003 = $loadJsonTable($sourceDir, 'SP3003');
        $siSet = [];
        $siRows = [];
        foreach ($sp3003 as $r) {
            $ma = (int) $r['Ma'];
            if (isset($siSet[$ma])) {
                continue;
            }
            $siSet[$ma] = true;
            $bkId = $r['BookingId'] !== null ? (int) $r['BookingId'] : null;
            $rrId = $str($r['RentalRoomId'] ?? null, 50);
            $compId = $r['Company'] !== null ? (int) $r['Company'] : null;
            $siRows[] = [
                'id' => $ma,
                'legacy_id' => $ma,
                'bill_id' => $str($r['BillID'] ?? null, 10),
                'invoice_date' => $dateTime($r['Date'] ?? null),
                'payment_date' => $dateTime($r['PaymentDate'] ?? null),
                'open_time' => $str($r['OpenTime'] ?? null, 20),
                'room' => $str($r['Room'] ?? null, 10),
                'guest_room_id' => $str($r['GuestRoomId'] ?? null, 50),
                'legacy_rental_room_id' => $str($r['RentalRoomId'] ?? null, 20),
                'legacy_booking_id' => $bkId,
                'legacy_payment_id' => $r['PaymentID'] !== null ? (int) $r['PaymentID'] : null,
                'outlet' => $str($r['Outlet'] ?? null, 10),
                'department' => $str($r['Department'] ?? null, 20),
                'pack1' => $str($r['Pack1'] ?? null, 50),
                'booking_id' => ($bkId && isset($bookingSet[$bkId])) ? $bkId : null,
                'booking_room_id' => ($rrId && isset($brBookingMap[$rrId])) ? $rrId : null,
                'guest_id' => $str($r['CustomerId'] ?? null, 50),
                'company_id' => ($compId && isset($compSet[$compId])) ? $compId : null,
                'payment_code' => $str($r['Pack2'] ?? null, 50),
                'guest_name' => $str($r['GuestName'] ?? null, 255),
                'username' => $str($r['Username'] ?? null, 50),
                'ca' => $str($r['Ca'] ?? null, 20),
                'status' => $r['Status'] !== null ? max(0, min(255, (int) $r['Status'])) : null,
                'note' => $str($r['Note'] ?? null, 500),
                'amount' => $r['Amount'] !== null ? (float) $r['Amount'] : null,
                'exchange_rate' => $r['ExchangeRate'] !== null ? (float) $r['ExchangeRate'] : null,
                'currency' => $str($r['BillCurrency'] ?? null, 3),
                'original_rate' => $r['OriginalRate'] !== null ? (float) $r['OriginalRate'] : null,
                'service_charge_amount' => $r['ServiceChargeAmount'] !== null ? (float) $r['ServiceChargeAmount'] : null,
                'special_tax' => $r['SpecialTax'] !== null ? (float) $r['SpecialTax'] : null,
                'tax' => $r['Tax'] !== null ? (float) $r['Tax'] : null,
                'discount' => $r['Discount'] !== null ? (float) $r['Discount'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('sales_invoices', count($sp3003), $chunkInsert($db, 'sales_invoices', $siRows));

        $sp3007 = $loadJsonTable($sourceDir, 'SP3007');
        $pdsRows = [];
        foreach ($sp3007 as $r) {
            $id = (int) $r['Id'];
            $ptId = (int) $r['PaymentTableId'];
            if (! isset($paySet[$ptId])) {
                continue;
            }
            $user = $str($r['Username'] ?? null, 255);
            $pdsRows[] = [
                'id' => $id,
                'legacy_id' => $id,
                'legacy_payment_table_id' => $ptId,
                'payment_id' => $ptId,
                'payment_date' => $dateOnly($r['Date'] ?? null, $sysDateVal),
                'payment_time' => $cleanTime($r['Time'] ?? null),
                'payment_method_id' => $str($r['PaymentMethod'] ?? null, 50, ''),
                'amount' => (float) ($r['Amount'] ?? 0),
                'currency' => $str($r['Currency'] ?? null, 3, 'VND'),
                'description' => $str($r['Description'] ?? null, 500),
                'edit_flag' => (int) ($r['Edit'] ?? 0),
                'created_by' => $user,
                'updated_by' => $str($r['UpdatedUser'] ?? null, 255),
                'user_id' => $resolveUserId($user),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('payment_debt_settlements', count($sp3007), $chunkInsert($db, 'payment_debt_settlements', $pdsRows));

        // 31. housekeeping_service_bills (SP6000) & housekeeping_service_bill_details (SP6001)
        $sp6000 = $loadJsonTable($sourceDir, 'SP6000');
        $hkBillSet = [];
        $hkRows = [];
        foreach ($sp6000 as $r) {
            $ma = (int) $r['Ma'];
            if (isset($hkBillSet[$ma])) {
                continue;
            }
            $hkBillSet[$ma] = true;
            $hkRows[] = [
                'Ma' => $ma,
                'BookingId' => $r['BookingId'] !== null ? (int) $r['BookingId'] : null,
                'GuestId' => null,
                'BillOriginalAmount' => $r['BillOriginalAmount'] !== null ? (float) $r['BillOriginalAmount'] : null,
                'BillDiscountAmount' => $r['BillDiscountAmount'] !== null ? (float) $r['BillDiscountAmount'] : null,
                'BillAmount' => $r['BillAmount'] !== null ? (float) $r['BillAmount'] : null,
                'BillDiscount' => $r['BillDiscount'] !== null ? (float) $r['BillDiscount'] : null,
                'BillServicesCharge' => $r['BillServicesCharge'] !== null ? (float) $r['BillServicesCharge'] : null,
                'BillSpecialTax' => $r['BillSpecialTax'] !== null ? (float) $r['BillSpecialTax'] : null,
                'BillTax' => $r['BillTax'] !== null ? (float) $r['BillTax'] : null,
                'BillNote' => $str($r['BillNote'] ?? null, 255),
                'Status' => $r['Status'] !== null ? max(0, min(255, (int) $r['Status'])) : 1,
                'Outlet' => $str($r['Outlet'] ?? null, 10, ''),
                'Date' => $dateTime($r['Date'] ?? null),
                'Department' => $str($r['Department'] ?? null, 10, 'HK'),
                'RoomNo' => $str($r['RoomNo'] ?? null, 20),
                'BillServiceId' => $r['BillServiceId'] !== null ? (int) $r['BillServiceId'] : null,
                'Currency' => $str($r['Currency'] ?? null, 3, 'VND'),
                'ExchangeRate' => $r['ExchangeRate'] !== null ? (float) $r['ExchangeRate'] : null,
                'BillUsername' => $str($r['BillUsername'] ?? null, 50),
                'BillEdit' => $r['BillEdit'] !== null ? max(0, min(255, (int) $r['BillEdit'])) : 0,
                'user_id' => $resolveUserId($r['BillUsername'] ?? null),
                'NumOfRoom' => $str($r['NumOfRoom'] ?? null, 10),
                'HumanNumber' => $r['HumanNumber'] !== null ? (int) $r['HumanNumber'] : null,
                'BillServicesChargeAmount' => $r['BillServicesChargeAmount'] !== null ? (float) $r['BillServicesChargeAmount'] : null,
                'BillSpecialTaxAmount' => $r['BillSpecialTaxAmount'] !== null ? (float) $r['BillSpecialTaxAmount'] : null,
                'BillTaxAmount' => $r['BillTaxAmount'] !== null ? (float) $r['BillTaxAmount'] : null,
                'BillTotalAmount' => $r['BillTotalAmount'] !== null ? (float) $r['BillTotalAmount'] : null,
                'IncludeServicesCharge' => (int) ($r['IncludeServicesCharge'] ?? 0),
                'IncludeSpecialTax' => (int) ($r['IncludeSpecialTax'] ?? 0),
                'IncludeTax' => (int) ($r['IncludeTax'] ?? 0),
                'FOCType' => $r['FOCType'] !== null ? (int) $r['FOCType'] : 0,
                'BillTime' => $hhmm($r['BillTime'] ?? null),
                'BillShift' => $r['BillShift'] !== null ? (int) $r['BillShift'] : null,
                'CaptainOrder' => $str($r['CaptainOrder'] ?? null, 50),
                'IsExport' => $r['IsExport'] !== null ? (int) $r['IsExport'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $recordStat('housekeeping_service_bills', count($sp6000), $chunkInsert($db, 'housekeeping_service_bills', $hkRows));

        $sp6001 = $loadJsonTable($sourceDir, 'SP6001');
        $hkdSeen = [];
        $hkdRows = [];
        foreach ($sp6001 as $r) {
            $bId = (int) $r['BillId'];
            $dId = (int) $r['DetailId'];
            $k = "{$bId}|{$dId}";
            if (isset($hkdSeen[$k])) {
                continue;
            }
            $hkdSeen[$k] = true;
            $hkdRows[] = [
                'BillId' => $bId,
                'DetailId' => $dId,
                'MaProduct' => $r['MaProduct'] !== null ? (int) $r['MaProduct'] : null,
                'ProductGroupId' => $r['ProductGroupId'] !== null ? (int) $r['ProductGroupId'] : null,
                'Product' => $str($r['Product'] ?? null, 100, ''),
                'Rate' => $r['Rate'] !== null ? (float) $r['Rate'] : null,
                'Quantity' => $r['Quantity'] !== null ? (float) $r['Quantity'] : null,
                'Discount' => $r['Discount'] !== null ? (float) $r['Discount'] : null,
                'DiscountAmount' => $r['DiscountAmount'] !== null ? (float) $r['DiscountAmount'] : null,
                'Increase' => $r['Increase'] !== null ? (float) $r['Increase'] : null,
                'IncreaseAmount' => $r['IncreaseAmount'] !== null ? (float) $r['IncreaseAmount'] : null,
                'TotalAmount' => $r['TotalAmount'] !== null ? (float) $r['TotalAmount'] : null,
                'Note' => $str($r['Note'] ?? null, 255),
                'Deleted' => $r['Deleted'] !== null ? max(0, min(255, (int) $r['Deleted'])) : 0,
            ];
        }
        $recordStat('housekeeping_service_bill_details', count($sp6001), $chunkInsert($db, 'housekeeping_service_bill_details', $hkdRows));

        // 31b. Legacy night audit snapshots (SP7003 -> forecast, SP7005 -> room type)
        $importLegacySnapshots($db, $sourceDir, $sourceKey, $recordStat, false);
    } finally {
        $db->statement('SET FOREIGN_KEY_CHECKS = 1');
    }

    // 32. Backfill RegisterId1 / RegisterID2 for room bills (DATA_IMPORT_GUIDE.md step 3)
    $origDefault = DB::getDefaultConnection();
    DB::setDefaultConnection($connName);
    try {
        Artisan::call('services:backfill-legacy-register-ids', ['--apply' => true]);
        $backfillOut = trim(Artisan::output());
    } finally {
        DB::setDefaultConnection($origDefault);
    }

    // Report summary
    foreach ($stats as [$t, $src, $dst]) {
        echo sprintf("  %-36s src=%7d | inserted=%7d\n", $t, $src, $dst);
    }
    echo "Backfill output ({$targetDb}):\n{$backfillOut}\n";
}

echo "\nALL_IMPORTS_DONE\n";
