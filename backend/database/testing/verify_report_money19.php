<?php

declare(strict_types=1);

use App\Models\ReportDataSource;
use App\Services\Reports\ReportDataExecutorService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Run only on a dedicated disposable copy of the report metadata and procedures.
// All test rows are fictional. Do not run migrations or write to any source here.
require dirname(__DIR__, 2).'/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing'
    || ! preg_match('/^pms_uat19_money(?:_[a-z0-9]+)?$/D', (string) getenv('DB_DATABASE'))) {
    throw new RuntimeException('Requires APP_ENV=testing and a dedicated pms_uat19_money database.');
}

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection('mysql');
if ($db->getDatabaseName() !== getenv('DB_DATABASE')
    || ! in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
    || $db->selectOne('SELECT DATABASE() AS db', [], false)->db !== getenv('DB_DATABASE')) {
    throw new RuntimeException('Wrong connection.');
}
DB::setDefaultConnection('mysql');
foreach (['payments', 'bookings', 'booking_rooms', 'service_bills', 'guests', 'sales_invoices'] as $table) {
    if ($db->table($table)->exists()) {
        throw new RuntimeException('Fixture requires empty transaction tables.');
    }
}

$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    if ($ok) {
        ++$passed;
    } else {
        ++$failed;
        echo "FAIL $label\n";
    }
};

$day = '2026-09-05';
$run = static function (string $proc, array $overrides = []) use ($day, $check): array {
    $source = ReportDataSource::on('mysql')->where('object_name', 'rpt_'.$proc)->firstOrFail();
    $params = array_replace($source->sample_parameters, ['p_from_date' => $day, 'p_to_date' => $day], $overrides);
    $result = app(ReportDataExecutorService::class)->executeSource($source, $params, 'mysql');
    $check(! $result['summary']['truncated'], "$proc complete");
    return $result['rows'];
};

$db->beginTransaction();
try {
    $db->table('system_date_rolls')->insert(['system_date' => $day, 'actual_date' => $day, 'shift' => '01', 'username' => 'UAT']);
    $db->table('companies')->insert(['id' => 91001, 'code' => 'UAT19', 'name' => 'UAT19']);
    foreach (['CA', 'CL', 'AC'] as $method) {
        $db->table('payment_methods')->insert(['code' => $method, 'name' => "UAT $method", 'is_free' => (int) ($method === 'CL')]);
    }
    foreach ([1, 2, 3, 4] as $i) {
        $arrival = $i === 1 ? '2026-08-29' : '2026-09-04';
        $departure = $i === 1 ? '2026-08-31' : '2026-09-08';
        $db->table('bookings')->insert([
            'id' => $i, 'booking_name' => "UAT $i", 'created_by' => 'UAT', 'booking_date' => $arrival,
            'arrival_date' => $arrival, 'departure_date' => $departure, 'company_id' => 91001, 'status' => 1,
        ]);
        $db->table('booking_rooms')->insert([
            'id' => "UAT$i", 'booking_id' => $i, 'room_number' => (string) (205 + $i),
            'arrival_date' => $arrival, 'departure_date' => $departure, 'ActutalNumOfDays' => $i === 1 ? 2 : 4,
            'rate' => $i === 3 ? 0 : 540000, 'rate_code' => 'BAR', 'status' => $i === 1 ? 2 : 1,
        ]);
        $db->table('guests')->insert(['id' => "G$i", 'full_name' => "UAT $i", 'passport_number' => $i <= 2 ? 'UAT-REPEAT' : ($i === 3 ? 'UAT-ONCE' : '')]);
        $db->table('booking_room_guests')->insert(['booking_room_id' => "UAT$i", 'guest_id' => "G$i", 'status' => $i === 1 ? 2 : 1]);
    }
    foreach (range(4, 7) as $i) {
        $db->table('booking_room_services')->insert([
            'booking_room_id' => 'UAT2', 'service_code' => 'RM', 'service_date' => "2026-09-0$i",
            'quantity' => 1, 'rate' => 540000, 'total_amount' => 540000,
        ]);
    }
    $free = $run('complimentary_rooms');
    $check(array_column($free, 'RentalRoomId') === ['UAT3'], '596 positive setup excluded, zero rate included');
    $check($run('complimentary_rooms', ['p_room_rate_code' => 'FOC']) === [], '596 ordinary zero room is not FOC');

    $return = $run('returning_guests');
    $check(count($return) === 2 && array_unique(array_column($return, 'Passport')) === ['UAT-REPEAT'], '619 both stays, no blank or one-off passport');
    $check(array_column($run('returning_guests', ['p_filter_by_stay' => 1]), 'Room') === ['207'], '619 period guest only');
    $check($run('returning_guests', ['p_from_date' => '2026-10-02', 'p_to_date' => '2026-10-03']) === [], '619 no stay');

    $payment = ['date' => $day, 'department_id' => 'MR', 'open_time' => '13:15:26', 'shift' => 'PM',
        'booking_id' => 2, 'booking_room_id' => 'UAT2', 'guest_display' => 'BK2 - UAT',
        'payment_method_id' => 'CA', 'amount' => 150000, 'pack2' => 'DPR', 'created_at' => '2026-09-01 13:15:26'];
    foreach ([
        11 => [], 12 => ['pack4' => 'AP'], 13 => ['pack4' => 'PY'], 14 => ['pack2' => null],
        15 => ['open_time' => '23:59:50', 'shift' => 'N'], 16 => ['open_time' => '04:30:00', 'shift' => 'N'],
        17 => ['department_id' => 'FO'], 18 => ['status' => 3], 19 => ['edit_flag' => 1],
    ] as $id => $overrides) {
        $db->table('payments')->insert(['id' => $id] + $overrides + $payment);
    }
    $ids = static function (array $rows): array {
        $values = array_map('intval', array_column($rows, 'PaymentId'));
        sort($values);
        return $values;
    };
    $deposits = $run('deposits_sale');
    $check($ids($deposits) === [11, 15, 16], '609 sales, no AP/PY/cashier, include final minute');
    $check($ids($run('deposits_sale', ['p_department' => 'FO'])) === [17], '609 selectable department');
    $morning = ['p_shift' => 'N', 'p_from_time' => '22:00', 'p_to_time' => '06:00'];
    $check($ids($run('deposits_sale', $morning)) === [15, 16], '609 night shift crosses midnight');
    $check($ids($run('deposits_sale', ['p_from_time' => '22:00', 'p_to_time' => '06:00'])) === [15, 16], '609 night time without shift');
    $check($ids($run('deposits_sale', ['p_shift' => 'PM', 'p_from_time' => '14:00', 'p_to_time' => '17:00'])) === [], '609 shift respects hour range');
    $row = collect($deposits)->firstWhere('PaymentId', 11);
    $check($row && $row['GuestInfo'] === 'UAT' && $row['OpenTime'] === '13:15' && $row['CreatedDate'] === '01/09/2026'
        && $row['GroupHeader'] === 'Đặt Cọc: UAT CA', '609 display');

    $db->table('sales_invoices')->insert(['id' => 1, 'invoice_date' => $day, 'amount' => 300000, 'pack1' => 'CA', 'booking_id' => 2, 'booking_room_id' => 'UAT2']);
    foreach (['AC', 'CA'] as $key => $method) {
        $db->table('payments')->insert([
            'id' => 21 + $key, 'invoice_id' => 1, 'payment_id' => 990, 'payment_method_id' => $method,
            'company_id' => 91001, 'pack2' => null, 'pack4' => $key ? 'AP' : null,
        ] + $payment);
    }

    $bill = ['Date' => $day, 'OpenTime' => '14:00', 'Guest' => 'UAT', 'DepartmentId' => 'FO',
        'Username' => 'UAT', 'PaymentId' => 990, 'InvoiceId' => 1, 'RentalRoomId1' => 'UAT2', 'RentalRoomId2' => 'UAT2',
        'RegisterId1' => 2, 'RegisterID2' => 2, 'ServiceId' => 'RM', 'Amount' => 540000, 'Edit' => 0, 'Status' => 1];
    $db->table('service_bills')->insert(['Ma' => 51] + $bill);
    $db->table('room_night_bills')->insert(['bill_id' => 51, 'date' => $day, 'is_room_night' => 1, 'rate_code' => 'BAR', 'rate' => 540000]);
    $check(! in_array('UAT2', array_column($run('complimentary_rooms'), 'RentalRoomId'), true), '596 paid posted room');
    $db->table('payments')->where('id', 21)->update(['payment_method_id' => 'CL']);
    $check(in_array('UAT2', array_column($run('complimentary_rooms'), 'RentalRoomId'), true), '596 explicit complimentary settlement');
    $db->table('payments')->where('id', 21)->update(['payment_method_id' => 'AC']);
    $debt = $run('company_debt_legacy_dtx_v2');
    $check(count($debt) === 1 && (float) $debt[0]['TotalAmount'] === 150000.0 && (float) $debt[0]['RemainingAmount'] === 150000.0,
        '584 amount 300000 split into AC and CA advance');
    $check((float) array_sum(array_column($run('returning_guests'), 'Revenue')) === 540000.0, '619 room bill only once');

    foreach ([52 => [2, '2026-08-30'], 53 => [1, '2026-08-31'], 54 => [2, '2026-08-29']] as $ma => [$booking, $date]) {
        $db->table('service_bills')->insert([
            'Ma' => $ma, 'Date' => $date, 'ServiceId' => 'LD', 'Amount' => 115500,
            'RentalRoomId1' => "UAT$booking", 'RentalRoomId2' => "UAT$booking", 'RegisterId1' => $booking, 'RegisterID2' => $booking,
        ] + $bill);
        $db->table('service_bill_details')->insert([
            'BillServiceId' => $ma, 'Ma' => $ma, 'DepartmentId' => 'FO', 'ServiceId' => 'LD', 'Amount' => 115500,
            'OriginalAmount' => 100000, 'OriginalRate' => 100000, 'Quantity' => 1, 'ServiceChargeAmount' => 5000, 'TaxAmount' => 10500,
        ]);
    }
    $period = $run('two_period_revenue');
    $check(array_map('intval', array_column($period, 'Ma')) === [53, 54, 52], '624 booking, then date');
    $check((float) array_sum(array_column($period, 'ServiceChargeAmount')) === 15000.0
        && (float) array_sum(array_column($period, 'TaxAmount')) === 31500.0, '624 non-room fees and tax');
    $revenue = $run('total_revenue', ['p_from_date' => '2026-08-29', 'p_to_date' => '2026-08-31']);
    $daily = array_filter($revenue, static fn ($row) => $row['period_code'] === 'DAY');
    $check((float) array_sum(array_column($daily, 'amount')) === 346500.0, '595 day total');
} finally {
    $db->rollBack();
}
printf("%d passed, %d failed. Fixture rolled back.\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
