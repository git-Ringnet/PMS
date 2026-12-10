<?php

// Use only schema definitions from the local source and synthetic rows in a disposable database.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
});

use Illuminate\Support\Facades\DB;

$source = DB::connection(config('database_domains.branch_connections.HKT1'));
$sourceSchema = $source->getDatabaseName();
if ($source->getDriverName() !== 'mysql'
    || ! in_array($source->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
    || ! preg_match('/^[a-zA-Z0-9_]+$/D', $sourceSchema)) {
    throw new RuntimeException('A local MySQL source is required.');
}

$target = 'pms_codex_report_followup_'.bin2hex(random_bytes(8));
$connection = 'report_followup_check';
$originalConnection = DB::getDefaultConnection();
config(['database.connections.'.$connection => array_replace($source->getConfig(), ['url' => null, 'database' => $target])]);
$source->statement('CREATE DATABASE `'.$target.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

$checks = [];
$check = static function (string $label, bool $passed) use (&$checks): void {
    if (! $passed) {
        throw new RuntimeException('Failed check: '.$label);
    }
    $checks[] = $label;
};

try {
    $db = DB::connection($connection);
    $check('connection_uses_disposable_schema', $db->selectOne('SELECT DATABASE() AS name')->name === $target);
    DB::setDefaultConnection($connection);
    foreach (['bookings', 'booking_rooms', 'hotel_settings', 'service_bills', 'service_bill_details', 'hotel_services', 'companies',
        'room_classes', 'room_rate_codes', 'guests', 'payments', 'payment_methods',
        'housekeeping_service_bills', 'housekeeping_service_bill_details'] as $table) {
        $db->unprepared('CREATE TABLE `'.$table.'` LIKE `'.$sourceSchema.'`.`'.$table.'`');
    }

    $summary = 'rpt_summary_service_invoices';
    $rates = 'rpt_room_rate_statistics';
    $departure = 'rpt_revenue_by_departure_date';
    $outlets = ['LA' => 'laundry', 'BR' => 'breakage', 'MB' => 'minibar'];
    $free = array_map(static fn (string $outlet) => 'rpt_'.$outlet.'_free_invoices', array_values($outlets));
    $procedures = [$summary, ...$free, $rates, $departure, 'rpt_laundry_invoices', 'rpt_laundry_invoices_by_product',
        'rpt_expected_room_revenue_night_audit', 'rpt_weekly_room_report'];
    foreach ($procedures as $procedure) {
        $definition = $source->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`', [], false);
        $db->statement('SET SESSION sql_mode = ?', [$definition->sql_mode]);
        $db->unprepared($definition->{'Create Procedure'});
    }

    $capture = static function ($db) use ($procedures): array {
        $definitions = [];
        foreach ($procedures as $procedure) {
            $definitions[$procedure] = $db->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`', [], false)->{'Create Procedure'};
        }

        return $definitions;
    };
    $sourceDefinitions = $capture($source);
    $call = static function (string $procedure, array $parameters) use ($db): array {
        $placeholders = implode(', ', array_fill(0, count($parameters), '?'));
        $statement = $db->getPdo()->prepare('CALL `'.$procedure.'`('.$placeholders.')');
        $statement->execute($parameters);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $statement->closeCursor();

        return $rows;
    };

    $day = '2026-08-31';
    $tomorrow = '2026-09-01';
    $db->table('bookings')->insert(['id' => 11, 'booking_name' => 'Synthetic', 'arrival_date' => '2026-08-20',
        'departure_date' => '2026-09-06', 'booking_date' => $day, 'created_by' => 'test']);
    foreach ([['G0001', '301', null, '2026-08-29', '09:15'], ['G0002', '302', null, '2026-08-30', '15:30'],
        ['0012', '303', null, $day, null], ['RATE', '305', 'B2B', '2026-08-28', null],
        ['FALLBACK', '306', 'NATIVE', '2026-08-28', null]] as [$id, $number, $rate, $arrival, $checkoutTime]) {
        $db->table('booking_rooms')->insert(['id' => $id, 'booking_id' => 11, 'room_number' => $number,
            'room_class_id' => 1, 'arrival_date' => $arrival, 'departure_date' => $day,
            'CheckoutDate' => $id === 'FALLBACK' ? null : $tomorrow, 'CheckoutTime' => $checkoutTime,
            'rate_code' => $rate ?? '', 'status' => 2]);
    }
    $bill = static function (int $id, array $values) use ($db, $day): void {
        $db->table('service_bills')->insert(array_replace(['Ma' => $id, 'Date' => $day, 'OpenTime' => '10:00',
            'Guest' => 'Synthetic', 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Amount' => 100,
            'Status' => 1, 'Username' => 'test'], $values));
    };
    $payment = static function (int $id, ?int $batch, ?string $method) use ($db, $day): void {
        $db->table('payments')->insert(['id' => $id, 'date' => $day, 'payment_id' => $batch,
            'payment_method_id' => $method, 'amount' => 0]);
    };
    $payment(300, null, 'CL');
    $payment(400, null, 'CL');
    $payment(500, null, 'BT');
    $payment(501, 300, 'CA');
    $payment(502, 300, 'CC');
    $payment(503, 300, 'CA');
    $payment(504, 400, '');
    $payment(505, 600, 'CL');
    $db->table('payment_methods')->insert(['code' => 'CL', 'name' => 'Synthetic complimentary', 'is_free' => true]);
    $bill(1, ['RentalRoomId1' => 'G0001', 'RentalRoomId2' => 'G0002', 'RegisterID2' => 11, 'PaymentId' => 300]);
    $bill(2, ['RentalRoomId1' => 'G0001', 'RentalRoomId2' => '', 'PaymentId' => 400]);
    $bill(3, ['RentalRoomId1' => 'G0001', 'RentalRoomId2' => '0012', 'PaymentId' => 500]);
    $bill(4, ['RentalRoomId1' => 'G0001', 'RentalRoomId2' => '0', 'Edit' => 1, 'Amount' => -100]);
    $bill(5, ['Date' => $tomorrow, 'RentalRoomId1' => 'G0001', 'RentalRoomId2' => null]);
    $bill(6, ['ServiceId' => 'MB', 'RentalRoomId2' => 'G0002', 'PaymentId' => 500, 'Amount' => 50]);
    $bill(7, ['ServiceId' => 'MB', 'RentalRoomId2' => 'G0002', 'PaymentId' => 300, 'Amount' => 75]);

    $billNumber = 100;
    foreach (array_keys($outlets) as $outlet) {
        $billNumber++;
        $bill($billNumber, ['ServiceId' => $outlet, 'Outlet' => $outlet, 'PaymentId' => 600, 'DepartmentId' => 'HK']);
        $header = $db->table('housekeeping_service_bills')->insertGetId(['BillServiceId' => $billNumber,
            'Outlet' => $outlet, 'Department' => 'HK', 'Date' => $day, 'Status' => 1,
            'BillOriginalAmount' => 20, 'BillDiscountAmount' => 20, 'BillTotalAmount' => 0], 'Ma');
        foreach ([0 => 'Native', 1 => 'Deleted', 2 => 'Imported'] as $flag => $product) {
            $db->table('housekeeping_service_bill_details')->insert(['BillId' => $header, 'DetailId' => $flag + 1,
                'MaProduct' => $flag + 1, 'Product' => $product, 'Rate' => 10, 'Quantity' => 1,
                'TotalAmount' => 10, 'Deleted' => $flag]);
        }
        foreach ([[$billNumber + 100, 30, 0, 1, 0], [$billNumber + 200, 30, 0, 3, 1],
            [$billNumber + 300, 15, 15, 1, 0]] as [$id, $discount, $netAmount, $status, $edit]) {
            $bill($id, ['ServiceId' => $outlet, 'Outlet' => $outlet, 'DepartmentId' => 'HK',
                'Amount' => $netAmount, 'Status' => $status, 'Edit' => $edit]);
            $db->table('housekeeping_service_bills')->insert(['BillServiceId' => $id, 'Outlet' => $outlet,
                'Department' => 'HK', 'Date' => $day, 'Status' => $status, 'BillEdit' => $edit,
                'BillOriginalAmount' => 30, 'BillDiscountAmount' => $discount, 'BillTotalAmount' => $netAmount]);
        }
    }

    $paymentPatch = require database_path('migrations/2026_12_04_112000_repair_summary_service_invoices_report.php');
    $paymentPatch->up();
    $baseline = $capture($db);
    $summaryArgs = [$day, $tomorrow, '', 'RM', '', 'Date', 0, 0, 0, 0, 'ASC'];
    $beforeSummary = $call($summary, $summaryArgs);
    $check('baseline_reproduces_room_lookup_and_batch_fallback', $beforeSummary[0]['RoomNumber'] === 'G0002' && $beforeSummary[1]['PaymentMethod'] === 'CL');
    $check('baseline_reproduces_truncated_room_rate_period', $call($rates, [$tomorrow, $tomorrow, 'B2B']) === []);
    $beforeDeparture = $call($departure, [$day, $day, '15:00', '16:00', '', 1]);

    $migrations = [
        'summary' => [require database_path('migrations/2026_12_07_100000_repair_summary_service_invoice_room_and_payment_lookup.php'), [$summary]],
        'free_housekeeping' => [require database_path('migrations/2026_12_07_101000_restore_imported_housekeeping_free_invoice_details.php'), $free],
        'room_rate_statistics' => [require database_path('migrations/2026_12_07_102000_align_room_rate_statistics_checkout_date.php'), [$rates]],
        'departure_revenue' => [require database_path('migrations/2026_12_07_103000_apply_departure_revenue_checkout_time_filter.php'), [$departure]],
    ];
    $previous = [];
    $definitions = $baseline;
    foreach ($migrations as $group => [$migration, $affected]) {
        $previous[$group] = $definitions;
        $migration->up();
        $definitions = $capture($db);
        $check($group.'_only_updates_assigned_procedures', array_keys(array_diff_assoc($definitions, $previous[$group])) === $affected);
    }

    $rows = $call($summary, $summaryArgs);
    $check('summary_preserves_output_aliases', array_keys($beforeSummary[0]) === array_keys($rows[0]));
    $check('summary_resolves_current_room_with_date_fields', [$rows[0]['RoomNumber'], $rows[0]['ArrivalDate'], $rows[0]['DepartureDate']]
        === ['302', '30/08/2026', '31/08/2026']);
    $check('summary_preserves_batch_methods_without_duplicate_bills', array_column($rows, 'PaymentMethod') === ['CA,CC', '', 'BT']);
    $check('summary_resolves_missing_and_leading_zero_room_codes', array_column($rows, 'RoomNumber') === ['302', '301', '303']);
    $check('summary_keeps_single_day_amount', (float) array_sum(array_column($rows, 'Amount')) === 300.0);
    $parameterSchema = [
        'p_from_date', 'p_to_date', 'p_department', 'p_services', 'p_user', 'p_order_by', 'p_show_deleted',
        'p_group_by_service', 'p_group_by_date', 'p_show_dep_date', 'p_order_direction',
    ];
    $result = app(\App\Services\Reports\ReportDataExecutorService::class)->executeProcedure(
        $summary,
        array_map(static fn (string $name) => ['name' => $name, 'mode' => 'IN', 'data_type' => 'string'], $parameterSchema),
        array_combine($parameterSchema, $summaryArgs),
    );
    $check('summary_executor_preserves_all_corrected_rows', $result['rows'] === $rows && ! $result['summary']['truncated']);
    $report = new \App\Models\ReportDefinition(['code' => 'SUMMARY_SERVICE_INVOICES']);
    $result = app(\App\Services\Reports\ReportDatasetEnricher::class)->enrich($report, $result);
    $template = (require database_path('report_templates/summary_service_invoices_reference.php'))->definition();
    $html = app(\App\Services\TemplateRendererService::class)->render($template['content_html'], $template['css'], $result);
    $check('summary_designer_html_receives_corrected_room_and_payment_fields', str_contains($html, '>302<')
        && str_contains($html, '>30/08/2026<') && str_contains($html, '>CA,CC<'));
    $summaryArgs[6] = 1;
    $summaryArgs[9] = 1;
    $rows = $call($summary, $summaryArgs);
    $check('summary_keeps_deleted_toggle_range_and_original_room_fallback', array_column($rows, 'RoomNumber') === ['302', '301', '303', '301', '301']
        && (float) array_sum(array_column($rows, 'Amount')) === 300.0);

    foreach ($outlets as $outlet => $slug) {
        $rows = $call('rpt_'.$slug.'_free_invoices', [$day, $day, '', 'Ma', 'ASC', 1]);
        $check('free_housekeeping_'.$outlet.'_keeps_imported_products_and_header_totals', count($rows) === 2
            && array_column(json_decode($rows[0]['ProductItems'], true, flags: JSON_THROW_ON_ERROR), 'Product') === ['Imported', 'Native']
            && (float) $rows[0]['ReportTotalAmount'] === 50.0 && (float) $rows[0]['ReportNetAmount'] === 0.0);
        $check('free_housekeeping_'.$outlet.'_includes_only_active_unpaid_full_discount', array_column($rows, 'HTTT') === ['CL', '']
            && $rows[1]['PaymentID'] === null && (float) $rows[1]['DiscountAmount'] === 30.0);
    }

    $rows = $call($rates, [$tomorrow, $tomorrow, 'B2B,NATIVE']);
    $check('room_rate_includes_actual_checkout_boundary', array_column($rows, 'DepartureDate') === ['01/09/2026']);
    $rows = $call($rates, [$day, $day, 'NATIVE']);
    $check('room_rate_preserves_missing_checkout_fallback', array_column($rows, 'DepartureDate') === ['31/08/2026']);

    $rows = $call($departure, [$day, $day, '15:00', '16:00', '', 1]);
    $check('departure_preserves_output_aliases', array_keys($beforeDeparture[0]) === array_keys($rows[0]));
    $check('departure_time_filter_keeps_existing_complimentary_exclusion', array_column($rows, 'RoomNumber') === ['302']
        && (float) $rows[0]['Minibar'] === 50.0 && (float) $rows[0]['TotalRevenue'] === 50.0);
    $check('departure_applies_end_time', $call($departure, [$day, $day, '15:00', '15:29', '', 1]) === []);
    $check('departure_includes_exact_boundary', array_column($call($departure, [$day, $day, '15:30', '15:30', '', 1]), 'RoomNumber') === ['302']);

    foreach ($migrations as [$migration]) {
        $migration->up();
    }
    $check('reapply_preserves_definitions', $capture($db) === $definitions);
    foreach (array_reverse($migrations, true) as $group => [$migration]) {
        $migration->down();
        $check($group.'_rollback_restores_prior_definitions', $capture($db) === $previous[$group]);
    }
    $db->unprepared('DROP PROCEDURE `rpt_minibar_free_invoices`');
    $db->unprepared('CREATE PROCEDURE `rpt_minibar_free_invoices`() READS SQL DATA SELECT 1');
    $custom = $capture($db);
    $rejected = false;
    try {
        $migrations['free_housekeeping'][0]->up();
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(), 'Unexpected SQL in rpt_minibar_free_invoices');
    }
    $check('unexpected_free_procedure_blocks_entire_group', $rejected && $capture($db) === $custom);
    $check('source_procedures_are_unchanged', $capture($source) === $sourceDefinitions);

    echo json_encode(['status' => 'PASS', 'checks' => $checks], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    DB::setDefaultConnection($originalConnection);
    DB::purge($connection);
    $source->statement('DROP DATABASE `'.$target.'`');
}
