<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$databases = ['pms_hkt1', 'pms_hkt2', 'pms_hkt3', 'pms_hkt4', 'pms_data', 'pms_db'];
$tables = ['templates', 'report_definitions', 'report_data_sources', 'report_definition_template', 'migrations'];
$destination = storage_path('app/private/report_rollout_backup_20261126_'.date('His'));
if (! is_dir($destination) && ! mkdir($destination, 0700, true) && ! is_dir($destination)) {
    throw new RuntimeException('Không tạo được thư mục sao lưu.');
}

foreach ($databases as $database) {
    $connectionName = 'mysql_'.substr($database, 4);
    App\Services\TenantDatabaseService::registerDynamicConnection($connectionName, $database);
    $connection = Illuminate\Support\Facades\DB::connection($connectionName);
    if ($connection->getDatabaseName() !== $database) {
        throw new RuntimeException("Sai DB đích: {$connectionName}");
    }

    $backup = ['database' => $database, 'created_at' => date(DATE_ATOM), 'tables' => [], 'procedures' => []];
    foreach ($tables as $table) {
        $backup['tables'][$table] = $connection->table($table)->get()->map(static fn ($row): array => (array) $row)->all();
    }
    $procedureNames = $connection->table('information_schema.ROUTINES')
        ->where('ROUTINE_SCHEMA', $database)
        ->where('ROUTINE_TYPE', 'PROCEDURE')
        ->where('ROUTINE_NAME', 'like', 'rpt\_%')
        ->pluck('ROUTINE_NAME');
    foreach ($procedureNames as $procedure) {
        if (! preg_match('/^rpt_[a-z0-9_]+$/', $procedure)) {
            throw new RuntimeException("Tên procedure không hợp lệ: {$procedure}");
        }
        $definition = $connection->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`');
        $backup['procedures'][$procedure] = (array) $definition;
    }
    if (count($backup['procedures']) < 13 || count($backup['tables']['report_definitions']) < 13) {
        throw new RuntimeException("Bản sao lưu {$database} thiếu procedure/report.");
    }

    $path = $destination.'/'.$database.'.json';
    $json = json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (file_put_contents($path, $json, LOCK_EX) !== strlen($json)) {
        throw new RuntimeException("Ghi bản sao lưu {$database} không đầy đủ.");
    }
    echo $database.'|reports='.count($backup['tables']['report_definitions'])
        .'|procedures='.count($backup['procedures'])
        .'|sha256='.hash_file('sha256', $path).PHP_EOL;
}

echo 'backup_directory='.$destination.PHP_EOL;
