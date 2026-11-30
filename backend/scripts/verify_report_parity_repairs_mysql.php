<?php

// Explicit integration check: creates a NEW sandbox, reads source table structure only.
// Never copies guest/bill/payment data and never migrates or updates the source branch.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$sourceName = $argv[1] ?? 'mysql_hkt1';
$source = DB::connection($sourceName);
$sourceDatabase = $source->getDatabaseName();
if ($source->getDriverName() !== 'mysql' || ! preg_match('/^[A-Za-z0-9_]+$/D', $sourceDatabase)) {
    throw new RuntimeException('Expected a MySQL source with a safe database identifier.');
}
$sandbox = 'pms_codex_reports_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
$config = $source->getConfig();
$config['url'] = null;
$config['database'] = $sandbox;
config(['database.connections.report_parity_sandbox' => $config]);
// CREATE without IF NOT EXISTS ensures this can never reuse an existing database.
$source->statement('CREATE DATABASE `'.$sandbox.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$originalDefault = DB::getDefaultConnection();
DB::setDefaultConnection('report_parity_sandbox');
$db = DB::connection();
$checks = [];
$check = static function (string $name, bool $passed) use (&$checks): void {
    $checks[$name] = $passed;
    if (! $passed) {
        throw new RuntimeException('Integration check failed: '.$name);
    }
};
$call = static function (string $name, array $parameters) use ($db): array {
    if (! preg_match('/^rpt_[a-z0-9_]+$/D', $name)) {
        throw new RuntimeException('Unexpected procedure name.');
    }
    $statement = $db->getPdo()->prepare('CALL `'.$name.'`('.implode(',', array_fill(0, count($parameters), '?')).')');
    $statement->execute($parameters);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    while ($statement->nextRowset()) {
        // Drain MySQL CALL status result sets before the next query.
    }
    $statement->closeCursor();
    return $rows;
};

try {
    foreach ([
        'CREATE TABLE guests (id BIGINT, passport_number VARCHAR(100), full_name TEXT, title TEXT)',
        'CREATE TABLE bookings (id BIGINT, company_id BIGINT, booking_name TEXT, arrival_date DATE, departure_date DATE, deleted_at DATETIME)',
        'CREATE TABLE booking_rooms (id BIGINT, booking_id BIGINT, room_number VARCHAR(50), room_class_id BIGINT, rate DECIMAL(20,4), arrival_date DATE, departure_date DATE, status INT, deleted_at DATETIME)',
        'CREATE TABLE booking_room_guests (guest_id BIGINT, booking_room_id BIGINT, actual_arrival_date DATE, actual_checkout_date DATE, status INT)',
        'CREATE TABLE rooms (room_number VARCHAR(50), is_internal INT)',
        'CREATE TABLE room_classes (id BIGINT, code VARCHAR(50))',
        'CREATE TABLE companies (id BIGINT, name TEXT, trading_name TEXT, code VARCHAR(50))',
        'CREATE TABLE hotel_settings (id BIGINT, prefix_booking_id VARCHAR(50))',
        'CREATE TABLE service_bills (Ma BIGINT, Date DATE, RefId TEXT, PaymentId BIGINT, RegisterId1 BIGINT, RegisterID2 BIGINT, RentalRoomId1 BIGINT, RentalRoomId2 BIGINT, CustomerId2 BIGINT, DescriptionServive TEXT, Guest TEXT, Status INT, Username TEXT, OpenTime TEXT, ServiceId VARCHAR(50), Amount DECIMAL(20,4), TotalAmount0 DECIMAL(20,4), Tax DECIMAL(10,4), SpecialTax DECIMAL(10,4), ServiceCharge DECIMAL(10,4), Edit INT, DepartmentId VARCHAR(50), Outlet VARCHAR(50), Ca VARCHAR(20))',
        'CREATE TABLE service_bill_details (BillServiceId BIGINT, DescriptionServive TEXT, Amount DECIMAL(20,4))',
        'CREATE TABLE hotel_services (code VARCHAR(50), name TEXT)',
        'CREATE TABLE report_definitions (id BIGINT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(100), menu_locations JSON, is_active BOOLEAN DEFAULT 1, show_in_menu BOOLEAN DEFAULT 1, parameter_ui_schema JSON, updated_at DATETIME)',
        'CREATE TABLE report_data_sources (id BIGINT AUTO_INCREMENT PRIMARY KEY, object_name VARCHAR(100), field_schema JSON, updated_at DATETIME)',
    ] as $sql) {
        $db->statement($sql);
    }
    foreach (['housekeeping_service_bills', 'housekeeping_service_bill_details', 'payments'] as $table) {
        $db->statement('CREATE TABLE `'.$table.'` LIKE `'.$sourceDatabase.'`.`'.$table.'`');
    }
    $reports = [
        'LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES',
        'LAUNDRY_INVOICES_BY_PRODUCT', 'BREAKAGE_INVOICES_BY_PRODUCT', 'MINIBAR_INVOICES_BY_PRODUCT',
        'LAUNDRY_FREE_INVOICES', 'BREAKAGE_FREE_INVOICES', 'MINIBAR_FREE_INVOICES',
    ];
    foreach ($reports as $code) {
        $db->table('report_definitions')->insert(['code' => $code, 'menu_locations' => '["frontdesk"]']);
    }
    $db->table('report_definitions')->insert(['code' => 'RECEPTION_CASHIER_SHIFT', 'menu_locations' => '["frontdesk"]']);
    $outsideBefore = $db->table('report_definitions')->where('code', 'RECEPTION_CASHIER_SHIFT')->first();
    $db->table('report_data_sources')->insert(['object_name' => 'rpt_returning_guests', 'field_schema' => '[{"name":"Passport","type":"string"}]']);
    $files = [
        '2026_11_30_160000_restore_housekeeping_report_menu_locations.php',
        '2026_11_30_161000_restore_returning_guests_revenue.php',
        '2026_11_30_162000_align_housekeeping_invoice_sort_direction.php',
        '2026_11_30_163000_align_unpaid_service_bill_legacy_joins.php',
    ];
    foreach ($files as $file) {
        (require database_path('migrations/'.$file))->up();
    }
    $check('four_migrations_execute_on_mysql', true);
    foreach ($db->table('report_definitions')->whereIn('code', $reports)->get() as $report) {
        $check('menu_'.$report->code, json_decode($report->menu_locations, true) === ['frontdesk', 'housekeeping']);
    }
    $check('outside_report_metadata_unchanged', $outsideBefore == $db->table('report_definitions')->where('code', 'RECEPTION_CASHIER_SHIFT')->first());
    $fields = json_decode($db->table('report_data_sources')->value('field_schema'), true);
    $check('revenue_field_added', array_column($fields, 'name') === ['Passport', 'Revenue']);

    $db->table('guests')->insert(['id' => 1, 'passport_number' => 'SYNTHETIC-TEST', 'full_name' => 'Test Guest']);
    $db->table('hotel_settings')->insert(['id' => 1, 'prefix_booking_id' => 'TEST-']);
    $db->table('room_classes')->insert(['id' => 1, 'code' => 'TEST']);
    $db->table('hotel_services')->insert(['code' => 'LA', 'name' => 'Test Service']);
    foreach ([11 => 101, 12 => 102] as $room => $booking) {
        $db->table('bookings')->insert(['id' => $booking, 'booking_name' => 'Test']);
        $db->table('booking_rooms')->insert(['id' => $room, 'booking_id' => $booking, 'room_number' => (string) $room, 'room_class_id' => 1, 'rate' => 100, 'arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03', 'status' => 2]);
        $db->table('booking_room_guests')->insert(['guest_id' => 1, 'booking_room_id' => $room, 'status' => 2]);
    }
    foreach ([
        ['Ma' => 1, 'ServiceId' => 'RM', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 100, 'Edit' => 0],
        ['Ma' => 2, 'ServiceId' => 'LA', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 30, 'Edit' => 0],
        ['Ma' => 3, 'ServiceId' => 'RM', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => -20, 'Edit' => 0],
        ['Ma' => 4, 'ServiceId' => 'LA', 'RentalRoomId1' => 11, 'RentalRoomId2' => 12, 'Amount' => 999, 'Edit' => 1],
    ] as $bill) {
        $db->table('service_bills')->insert(array_merge(['Date' => '2026-06-02', 'TotalAmount0' => 100, 'Tax' => 0, 'SpecialTax' => 0, 'ServiceCharge' => 0, 'Status' => 0, 'Outlet' => 'LA'], $bill));
    }
    foreach ([0, 1] as $mode) {
        $rows = $call('rpt_returning_guests', ['2026-06-01', '2026-06-30', $mode]);
        $check('returning_revenue_mode_'.$mode, count($rows) === 2 && (float) $rows[0]['Revenue'] === 80.0 && (float) $rows[1]['Revenue'] === 30.0);
    }
    $db->table('service_bill_details')->insert(['BillServiceId' => 2, 'DescriptionServive' => 'Synthetic', 'Amount' => 30]);
    $rows = $call('rpt_unpaid_service_bills', ['2026-06-01', '2026-06-30', '', 'Ma', 'ASC', '', '', '', '']);
    $check('unpaid_excludes_missing_details_and_original_room_duplicate', count($rows) === 1 && (int) $rows[0]['Ma'] === 2 && $rows[0]['BookingId'] === 'TEST-102_R:12');
    foreach (['rpt_laundry_invoices', 'rpt_breakage_invoices', 'rpt_minibar_invoices'] as $name) {
        $check('mysql_call_'.$name, $call($name, ['2026-06-01', '2026-06-30', '', '', '', 'ALL', 'Ma', 'ASC', 0]) === []);
    }
    foreach (['LA' => 'rpt_laundry_invoices', 'BR' => 'rpt_breakage_invoices', 'MB' => 'rpt_minibar_invoices'] as $outlet => $name) {
        $base = ['LA' => 1000, 'BR' => 2000, 'MB' => 3000][$outlet];
        foreach ([1 => ['03', '201'], 2 => ['01', '101'], 3 => ['02', '301']] as $n => [$day, $room]) {
            $db->table('service_bills')->insert([
                'Ma' => $base + $n, 'Date' => '2026-06-'.$day, 'RentalRoomId2' => 12,
                'Guest' => 'Synthetic', 'ServiceId' => $outlet, 'Edit' => 0, 'Amount' => 100,
                'Status' => 1, 'Outlet' => $outlet,
            ]);
            $db->table('housekeeping_service_bills')->insert([
                'BookingId' => $base + $n, 'BillServiceId' => $base + $n, 'Outlet' => $outlet,
                'Department' => 'HK', 'Date' => '2026-06-'.$day, 'RoomNo' => $room,
                'BillOriginalAmount' => 100, 'BillTotalAmount' => 100,
            ]);
        }
        foreach (['Ma' => [3, 2, 1], 'Date' => [1, 3, 2], 'Room' => [3, 1, 2]] as $field => $descending) {
            foreach (['ASC' => $descending, 'DESC' => array_reverse($descending)] as $direction => $expected) {
                $rows = $call($name, ['2026-06-01', '2026-06-30', '', '', '', 'ALL', $field, $direction, 0]);
                $ids = array_map('intval', array_column($rows, 'BookingId'));
                $check('hk_order_'.$outlet.'_'.$field.'_'.$direction, $ids === array_map(fn ($n) => $base + $n, $expected));
            }
        }
    }
    foreach ($files as $file) {
        (require database_path('migrations/'.$file))->up();
    }
    $check('migrations_can_be_reapplied', true);
    $result = ['status' => 'PASS', 'sandbox_database' => $sandbox, 'source_connection' => $sourceName, 'source_business_tables_modified' => false, 'checks' => $checks];
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} finally {
    DB::setDefaultConnection($originalDefault);
    // Keep this uniquely named synthetic sandbox for review; never drop any database here.
}
