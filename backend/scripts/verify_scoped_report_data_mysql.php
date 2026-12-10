<?php

// Run against a disposable schema. Read only table and procedure definitions from HKT1.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$source = DB::connection(config('database_domains.branch_connections.HKT1'));
$sourceSchema = $source->getDatabaseName();
if ($source->getDriverName() !== 'mysql'
    || ! in_array($source->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
    || ! preg_match('/^[a-zA-Z0-9_]+$/D', $sourceSchema)) {
    throw new RuntimeException('A local MySQL source is required.');
}

$target = 'pms_codex_scoped_report_'.bin2hex(random_bytes(8));
$name = 'scoped_report_check';
config(['database.connections.'.$name => array_replace($source->getConfig(), ['url' => null, 'database' => $target])]);
$initialConnection = DB::getDefaultConnection();
$source->statement('CREATE DATABASE `'.$target.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db = DB::connection($name);
DB::setDefaultConnection($name);
$checks = [];
$check = static function (string $label, bool $pass) use (&$checks): void {
    if (! $pass) {
        throw new RuntimeException('Failed check: '.$label);
    }
    $checks[] = $label;
};
$call = static function (string $procedure, array $args) use ($db): array {
    $statement = $db->getPdo()->prepare('CALL `'.$procedure.'`('.implode(',', array_fill(0, count($args), '?')).')');
    $statement->execute($args);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    $statement->closeCursor();

    return $rows;
};
$captureProcedures = static function (array $procedures) use ($db): array {
    $definitions = array_map(static fn (string $procedure) => $db->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`')->{'Create Procedure'}, $procedures);

    return array_combine($procedures, $definitions);
};

try {
    $check('connection_selects_the_new_schema', $db->selectOne('SELECT DATABASE() AS db')->db === $target);
    foreach (['bookings', 'booking_rooms', 'registration_statuses', 'rooms', 'hotel_settings', 'hotel_configs', 'booking_room_services',
        'service_bills', 'service_bill_details', 'room_night_bills', 'booking_room_guests', 'guests', 'hotel_services', 'companies',
        'booking_children', 'booking_child_breakfast_details', 'payments', 'payment_methods', 'product_categories',
        'housekeeping_service_bills', 'housekeeping_service_bill_details'] as $table) {
        $db->unprepared('CREATE TABLE `'.$table.'` LIKE `'.$sourceSchema.'`.`'.$table.'`');
    }
    $hkReports = ['LA' => 'laundry', 'BR' => 'breakage', 'MB' => 'minibar'];
    $expected = 'rpt_expected_room_revenue_night_audit';
    $summary = 'rpt_summary_service_invoices';
    $procedures = [$expected, $summary, 'rpt_weekly_room_report'];
    $housekeepingProcedures = [];
    foreach ($hkReports as $report) {
        foreach (['invoices', 'invoices_by_product', 'free_invoices'] as $variant) {
            $procedure = 'rpt_'.$report.'_'.$variant;
            $procedures[] = $procedure;
            if ($variant !== 'free_invoices') {
                $housekeepingProcedures[] = $procedure;
            }
        }
    }
    foreach ($procedures as $procedure) {
        $definition = $source->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`', [], false);
        $db->statement('SET SESSION sql_mode = ?', [$definition->sql_mode]);
        $db->unprepared($definition->{'Create Procedure'});
    }
    $baseline = $captureProcedures($procedures);

    $date = '2026-09-08';
    $nextDate = '2026-09-09';
    $db->table('bookings')->insert(['id' => 11, 'booking_name' => 'Synthetic', 'arrival_date' => $date,
        'departure_date' => $nextDate, 'booking_date' => $date, 'created_by' => 'test']);
    foreach ([['A', '301', $nextDate, 1, false], ['B', '302', $date, 0, true], ['C', '303', $date, 1, false]] as [$id, $room, $departure, $nights, $dayUse]) {
        $db->table('booking_rooms')->insert(['id' => $id, 'booking_id' => 11, 'room_number' => $room, 'arrival_date' => $date,
            'departure_date' => $departure, 'ActutalNumOfDays' => $nights, 'is_day_use' => $dayUse,
            'rate' => 300, 'room_class_id' => 1, 'status' => 1]);
    }
    $addBill = static function (int $id, string $date, string $code, array $extra = []) use ($db): void {
        $db->table('service_bills')->insert(array_replace(['Ma' => $id, 'Date' => $date, 'OpenTime' => '10:00', 'Guest' => 'Synthetic',
            'DepartmentId' => 'FO', 'ServiceId' => $code, 'Amount' => 100, 'Status' => 1, 'Username' => 'test'], $extra));
    };
    $addBill(5, $date, 'RM', ['RentalRoomId1' => 'C']);
    $addBill(6, $date, 'EB', ['Edit' => 1, 'Status' => 3]);
    $addBill(7, $date, 'EB', ['RentalRoomId1' => 'A', 'Amount' => 30]);
    foreach ([['A', 'RM', 0, $date, null], ['A', 'EB', 120, $date, null], ['A', 'EB', 30, $date, 7],
        ['A', 'EB', 900, $date, 6], ['A', 'EB', 880, $nextDate, null], ['B', 'EB', 999, $date, null],
        ['C', 'RM', 420, $date, null], ['A', 'BD', 20, $date, null]] as [$room, $code, $amount, $day, $bill]) {
        $db->table('booking_room_services')->insert(['booking_room_id' => $room, 'service_code' => $code, 'service_name' => $code,
            'quantity' => 1, 'rate' => $amount, 'total_amount' => $amount, 'service_date' => $day, 'service_bill_id' => $bill]);
    }
    foreach (['A' => 20, 'B' => 50, 'C' => 40] as $room => $amount) {
        $db->table('booking_children')->insert(['id' => 'child-'.$room, 'booking_room_id' => $room, 'booking_id' => 11, 'child_status' => 1, 'age_group' => 'child']);
        $db->table('booking_child_breakfast_details')->insert(['booking_child_id' => 'child-'.$room, 'service_date' => $date,
            'breakfast' => 1, 'is_extra_charge' => 1, 'is_free' => 0, 'amount' => $amount]);
    }

    foreach (['CA', 'CC', 'CA'] as $method) {
        $db->table('payments')->insert(['date' => $date, 'payment_id' => '99001', 'payment_method_id' => $method, 'amount' => 10]);
    }
    $singlePayment = $db->table('payments')->insertGetId(['date' => $nextDate, 'payment_method_id' => 'CL', 'amount' => 0]);
    $addBill(20, $date, 'BF', ['PaymentId' => 99001]);
    $addBill(21, $nextDate, 'BF', ['PaymentId' => $singlePayment]);

    $billNumber = 100;
    foreach ($hkReports as $outlet => $report) {
        $billNumber++;
        $addBill($billNumber, $date, $outlet, ['Outlet' => $outlet, 'DepartmentId' => 'HK']);
        $hkBill = $db->table('housekeeping_service_bills')->insertGetId(['BillServiceId' => $billNumber, 'Outlet' => $outlet,
            'Department' => 'HK', 'BillOriginalAmount' => 100, 'BillTotalAmount' => 100, 'Date' => $date, 'Status' => 1], 'Ma');
        foreach ([0 => 'Native', 1 => 'Deleted', 2 => 'Imported'] as $flag => $product) {
            $db->table('housekeeping_service_bill_details')->insert(['BillId' => $hkBill, 'DetailId' => $flag + 1,
                'Product' => $product, 'MaProduct' => $flag + 1, 'Rate' => 10, 'Quantity' => 1, 'TotalAmount' => 10, 'Deleted' => $flag]);
        }
    }

    $migrations = [
        'night_audit' => [require database_path('migrations/2026_12_04_110000_repair_expected_room_revenue_report.php'), [$expected]],
        'housekeeping' => [require database_path('migrations/2026_12_04_111000_repair_housekeeping_invoice_reports.php'), $housekeepingProcedures],
        'summary' => [require database_path('migrations/2026_12_04_112000_repair_summary_service_invoices_report.php'), [$summary]],
    ];
    $beforeNightAudit = $call($expected, [$date]);
    $previousDefinitions = [];
    $definitions = $baseline;
    foreach ($migrations as $group => [$migration, $expectedChanges]) {
        $previousDefinitions[$group] = $definitions;
        $migration->up();
        $definitions = $captureProcedures($procedures);
        $actualChanges = array_keys(array_diff_assoc($definitions, $previousDefinitions[$group]));
        $check($group.'_updates_only_its_procedures', $actualChanges === $expectedChanges);
    }
    $after = $call($expected, [$date]);
    $check('night_audit_output_columns_unchanged', array_keys($beforeNightAudit[0]) === array_keys($after[0]));
    $check('night_audit_posted_rm_setup_rate_and_services_counted_once', array_map(static fn ($r) => [$r['Room'], $r['ServiceId'], (float) $r['RateTotal']], $after)
        === [['301', 'RM', 0.0], ['303', 'RM', 100.0], ['301', 'BD', 20.0], ['303', 'BD', 40.0], ['301', 'EB', 150.0]]);
    $check('night_audit_departure_uses_actual_nights_like_vw_030', $after[1]['DepartureDate'] === '09-09-2026');
    $check('night_audit_empty_day', $call($expected, ['2026-09-10']) === []);

    foreach ([0, 1] as $range) {
        $rows = $call($summary, [$date, $nextDate, '', 'BF', '', 'Date', 0, 0, 0, $range, 'ASC']);
        $check('summary_date_mode_'.$range, count($rows) === $range + 1 && (float) $rows[0]['Amount'] === 100.0);
        $check('summary_distinct_settlement_methods_'.$range, $rows[0]['PaymentMethod'] === 'CA,CC');
    }
    $check('summary_direct_payment_fallback', $rows[1]['PaymentMethod'] === 'CL');
    foreach ($hkReports as $outlet => $report) {
        $rows = $call('rpt_'.$report.'_invoices', [$date, $date, '', '', '', 'ALL', 'Ma', 'ASC', 1]);
        $items = json_decode($rows[0]['ProductItems'], true, flags: JSON_THROW_ON_ERROR);
        $check('hk_invoice_'.$outlet, array_column($items, 'Product') === ['Imported', 'Native']);
        $rows = $call('rpt_'.$report.'_invoices_by_product', [$date, $date, '', '', '', 0, 0]);
        $products = array_column($rows, 'Product');
        sort($products);
        $check('hk_product_'.$outlet, $products === ['Imported', 'Native']);
        $free = 'rpt_'.$report.'_free_invoices';
        $check('hk_free_unchanged_'.$outlet, $captureProcedures([$free])[$free] === $baseline[$free]);
    }
    $patched = $captureProcedures($procedures);
    $check('unrelated_weekly_report_unchanged', $patched['rpt_weekly_room_report'] === $baseline['rpt_weekly_room_report']);
    foreach ($migrations as [$migration]) {
        $migration->up();
    }
    $check('reapply_retains_procedures', $captureProcedures($procedures) === $patched);
    foreach (array_reverse($migrations, true) as $group => [$migration]) {
        $migration->down();
        $check($group.'_rollback_restores_previous_definitions', $captureProcedures($procedures) === $previousDefinitions[$group]);
    }

    $db->unprepared('DROP PROCEDURE `rpt_minibar_invoices`');
    $db->unprepared('CREATE PROCEDURE `rpt_minibar_invoices`() READS SQL DATA SELECT 1');
    $changedByTenant = $captureProcedures($procedures);
    $blocked = false;
    try {
        $migrations['housekeeping'][0]->up();
    } catch (RuntimeException $exception) {
        $blocked = str_contains($exception->getMessage(), 'Unexpected SQL in rpt_minibar_invoices');
    }
    $check('custom_procedure_blocks_housekeeping_changes_before_any_write', $blocked && $captureProcedures($procedures) === $changedByTenant);

    echo json_encode(['status' => 'PASS', 'checks' => $checks], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    DB::setDefaultConnection($initialConnection);
    DB::purge($name);
    $source->statement('DROP DATABASE `'.$target.'`');
}
