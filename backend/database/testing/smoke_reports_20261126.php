<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$reportCodes = [
    'COMPANY_DEBT', 'PAID_COMPANY_DEBTS', 'COMPANY_OCCUPANCY', 'COMPANY_OCCUPANCY_DETAIL',
    'LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES',
    'LAUNDRY_INVOICES_BY_PRODUCT', 'BREAKAGE_INVOICES_BY_PRODUCT', 'MINIBAR_INVOICES_BY_PRODUCT',
    'LAUNDRY_FREE_INVOICES', 'BREAKAGE_FREE_INVOICES', 'MINIBAR_FREE_INVOICES',
];
$failures = [];

foreach (['pms_hkt1', 'pms_hkt2', 'pms_hkt3', 'pms_hkt4', 'pms_data', 'pms_db'] as $database) {
    $connectionName = 'mysql_'.substr($database, 4);
    App\Services\TenantDatabaseService::registerDynamicConnection($connectionName, $database);
    $connection = Illuminate\Support\Facades\DB::connection($connectionName);
    if ($connection->getDatabaseName() !== $database) {
        throw new RuntimeException("Sai DB đích: {$connectionName}");
    }
    $sources = $connection->table('report_definitions as r')
        ->join('report_data_sources as s', 's.id', '=', 'r.report_data_source_id')
        ->whereIn('r.code', $reportCodes)
        ->get(['r.code', 's.object_name', 's.parameter_schema', 's.sample_parameters']);
    if ($sources->count() !== 13) {
        throw new RuntimeException("{$database} thiếu report data source.");
    }
    $passed = 0;
    foreach ($sources as $source) {
        try {
            if (! preg_match('/^rpt_[a-z0-9_]+$/', (string) $source->object_name)) {
                throw new RuntimeException('Tên procedure không hợp lệ.');
            }
            $parameters = json_decode((string) $source->parameter_schema, true, 512, JSON_THROW_ON_ERROR);
            $sample = json_decode((string) $source->sample_parameters, true, 512, JSON_THROW_ON_ERROR);
            usort($parameters, static fn (array $a, array $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));
            $values = array_map(static fn (array $parameter) => $sample[$parameter['name']] ?? null, $parameters);
            $connection->select('CALL `'.$source->object_name.'`('.implode(',', array_fill(0, count($values), '?')).')', $values);
            ++$passed;
        } catch (Throwable $error) {
            $failures[] = $database.'|'.$source->code.'|'.$error->getMessage();
        }
    }
    echo $database.'|procedures_ok='.$passed.'/13'.PHP_EOL;
}

foreach ($failures as $failure) {
    echo 'ERROR '.$failure.PHP_EOL;
}
exit($failures === [] ? 0 : 1);
