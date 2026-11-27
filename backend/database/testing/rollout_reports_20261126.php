<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$target = $argv[1] ?? '';
$backupDirectory = realpath($argv[2] ?? '');
$allowedRoot = realpath(storage_path('app/private'));
$databases = ['pms_hkt1', 'pms_hkt2', 'pms_hkt3', 'pms_hkt4', 'pms_data', 'pms_db'];
if (! in_array($target, [...$databases, 'all'], true)
    || ! $backupDirectory || ! $allowedRoot
    || ! str_starts_with($backupDirectory, $allowedRoot.DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Yêu cầu DB đích và thư mục backup private hợp lệ.');
}

$migrations = [
    '2026_11_25_090000_patch_tc_bc_lt_02_03_runtime_contracts',
    '2026_11_25_100000_sync_company_occupancy_report_typography',
    '2026_11_25_110000_rebuild_company_occupancy_snapshot_procedures',
    '2026_11_25_115000_sync_company_occupancy_detail_routing',
    '2026_11_25_120000_fix_housekeeping_invoice_header_wrap',
    '2026_11_25_125000_guard_company_occupancy_detail_routing',
    '2026_11_26_130000_fix_company_debt_header_spacing',
    '2026_11_26_140000_fix_company_occupancy_system_date_fallback',
    '2026_11_26_150000_sync_verified_report_product_layouts',
    '2026_11_26_160000_finalize_product_grouping_and_legacy_number_format',
    '2026_11_26_170000_align_laundry_free_product_modes',
    '2026_11_26_180000_align_paid_company_debts_with_army_sp294',
    '2026_11_26_190000_align_company_occupancy_detail_nights',
];
$paths = array_map(static fn (string $migration): string => 'database/migrations/'.$migration.'.php', $migrations);
$reportCodes = [
    'COMPANY_DEBT', 'PAID_COMPANY_DEBTS', 'COMPANY_OCCUPANCY', 'COMPANY_OCCUPANCY_DETAIL',
    'LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES',
    'LAUNDRY_INVOICES_BY_PRODUCT', 'BREAKAGE_INVOICES_BY_PRODUCT', 'MINIBAR_INVOICES_BY_PRODUCT',
    'LAUNDRY_FREE_INVOICES', 'BREAKAGE_FREE_INVOICES', 'MINIBAR_FREE_INVOICES',
];

foreach ($target === 'all' ? $databases : [$target] as $database) {
    $backupPath = $backupDirectory.DIRECTORY_SEPARATOR.$database.'.json';
    if (! is_file($backupPath)) {
        throw new RuntimeException("Thiếu backup {$database}.");
    }
    $backup = json_decode((string) file_get_contents($backupPath), true, 512, JSON_THROW_ON_ERROR);
    if (($backup['database'] ?? null) !== $database || count($backup['procedures'] ?? []) < 13) {
        throw new RuntimeException("Backup {$database} không hợp lệ.");
    }

    $connectionName = 'mysql_'.substr($database, 4);
    App\Services\TenantDatabaseService::registerDynamicConnection($connectionName, $database);
    $connection = Illuminate\Support\Facades\DB::connection($connectionName);
    if ($connection->getDatabaseName() !== $database
        || $connection->table('report_definitions')->whereIn('code', $reportCodes)->count() !== 13) {
        throw new RuntimeException("DB hoặc 13 report của {$database} không khớp.");
    }

    Illuminate\Support\Facades\DB::setDefaultConnection($connectionName);
    $exit = Illuminate\Support\Facades\Artisan::call('migrate', [
        '--database' => $connectionName,
        '--path' => $paths,
        '--force' => true,
    ]);
    $output = trim(Illuminate\Support\Facades\Artisan::output());
    if ($output !== '') {
        echo $database.PHP_EOL.$output.PHP_EOL;
    }
    if ($exit !== 0) {
        throw new RuntimeException("Migration thất bại tại {$database}.");
    }

    $done = $connection->table('migrations')->whereIn('migration', $migrations)->pluck('migration')->all();
    if (count($done) !== count($migrations)) {
        throw new RuntimeException("Migration thiếu ở {$database}: ".implode(',', array_diff($migrations, $done)));
    }
    $defaults = $connection->table('report_definitions as r')
        ->join('report_definition_template as p', 'p.report_definition_id', '=', 'r.id')
        ->join('templates as t', 't.id', '=', 'p.template_id')
        ->whereIn('r.code', $reportCodes)->where('p.is_default', 1)
        ->get(['r.code', 't.css']);
    $formatted = $defaults->filter(static fn ($row): bool => str_contains((string) $row->css, 'pms-number-format:legacy-comma'))->count();
    if ($defaults->count() !== 13 || $formatted !== 13) {
        throw new RuntimeException("Template mặc định chưa đồng bộ đủ ở {$database}: {$formatted}/{$defaults->count()}.");
    }
    echo "VERIFIED {$database} migrations=".count($migrations).'/'.count($migrations)." reports=13/13 comma_templates=13/13\n";
}
