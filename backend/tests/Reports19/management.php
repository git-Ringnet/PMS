<?php

// Run only on a disposable local copy of the PMS catalogues and procedures.
use App\Services\DashboardOverviewService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$name = $argv[1] ?? '';
$config = config('database.connections.mysql');
if (! preg_match('/^pms_uat19_integrated_[a-z0-9]+$/D', $name)
    || ! in_array($config['host'], ['127.0.0.1', 'localhost', '::1'], true)
    || ! empty($config['url']) || isset($config['read']) || isset($config['write'])) {
    throw new RuntimeException('Expected a local disposable integration database.');
}
$config['database'] = $name;
foreach (array_keys(config('database.connections')) as $connection) {
    DB::purge($connection);
    config(["database.connections.$connection" => $config]);
}
DB::setDefaultConnection('mysql');
$db = DB::connection();
if ($db->selectOne('SELECT DATABASE() AS db')->db !== $name || $db->table('bookings')->exists()) {
    throw new RuntimeException('Expected an empty test branch.');
}
$errors = [];
$check = function ($actual, $expected, string $label) use (&$errors) {
    if ($actual !== $expected) {
        $errors[] = $label.' expected '.json_encode($expected).' got '.json_encode($actual);
    } else {
        echo "PASS $label\n";
    }
};
$db->beginTransaction();
try {
    $day = '2026-09-05';
    $db->table('hotel_configs')->whereRaw('LOWER(name) = ?', ['operationdate'])->update(['value' => '2026-01-01']);
    $db->table('system_date_rolls')->insert(['system_date' => $day, 'actual_date' => $day, 'shift' => 1, 'username' => 'uat19']);
    $db->table('hotel_settings')->insert(['hotel_name' => 'UAT19']);
    $source = $db->table('customer_sources')->where('code', 'DIRECT')->firstOrFail();
    $market = $db->table('markets')->where('code', 'OTA')->firstOrFail();
    $company = $db->table('companies')->insertGetId(['code' => 'UAT19', 'name' => 'UAT19']);
    $add = function ($number, $from, $to, $status, $rate) use ($db, $day, $source, $market, $company) {
        $dates = ['arrival_date' => $from, 'departure_date' => $to];
        $id = $db->table('bookings')->insertGetId($dates + [
            'booking_name' => 'UAT19', 'booking_date' => $day, 'created_by' => 'uat19',
            'customer_source_id' => $source->id, 'company_id' => $company, 'market_id' => $market->id,
            'registration_status_id' => 1, 'status' => 1,
        ]);
        $class = $db->table('rooms')->where('room_number', $number)->value('room_class_id');
        $db->table('booking_rooms')->insert($dates + [
            'id' => 'UAT19_'.$number, 'booking_id' => $id, 'room_number' => $number,
            'room_class_id' => $class, 'original_room_class_id' => $class,
            'actual_arrival_date' => $status === 1 ? $from : null,
            'adults' => 2, 'rate' => $rate, 'rate_code' => 'BAR', 'status' => $status,
            'NumOfDays' => (new DateTime($from))->diff(new DateTime($to))->days,
        ]);
    };
    $add('101', $day, '2026-09-07', 0, 400000);
    $add('102', $day, '2026-09-06', 0, 600000);
    $add('103', '2026-09-04', $day, 1, 800000);
    $dashboard = app(DashboardOverviewService::class);
    $activity = function () use ($dashboard) {
        $stats = (new ReflectionMethod($dashboard, 'activity'))->invoke($dashboard, now()->parse('2026-09-05'));
        return [$stats['arrivals_checked_in'], $stats['arrivals_total'], $stats['departures_checked_out'], $stats['departures_total']];
    };
    $check($activity(), [0, 2, 0, 1], '621 pending arrivals and departures');
    $db->table('booking_rooms')->where('room_number', '101')->update(['status' => 1, 'actual_arrival_date' => $day]);
    $db->table('booking_rooms')->where('room_number', '103')->update(['status' => 2, 'CheckoutDate' => $day]);
    $check($activity(), [1, 2, 1, 1], '621 after check-in and checkout');
    $forecast = $db->selectOne("CALL rpt_room_forecast(?, ?, '', '', '', 0, 1, '')", [$day, $day]);
    $daily = collect($db->select('CALL rpt_daily_summary(?)', [$day]))->keyBy('SortOrder');
    $check((int) $forecast->OccRooms, 2, '634 two expected stays');
    foreach (['2-5' => 'OccRooms', '3-1' => 'PercentOccupancy', '4-1' => 'AvgRate'] as $key => $field) {
        $check((float) $daily[$key]->DateAmount, (float) $forecast->$field, '634 '.$field);
    }
    $check((float) $daily['1-2']->DateAmount, 0.0, '634 projected rates are not posted revenue');
    $check((float) $daily['2-2']->DateAmount, 0.0, '634 overnight departure excluded from carryover');
    $periods = (new ReflectionMethod($dashboard, 'forecast'))->invoke($dashboard, now()->parse($day));
    foreach (['day' => 2, 'month' => 3, 'year' => 3] as $period => $total) {
        $top = $periods[$period]['top'];
        foreach (['company', 'market', 'source', 'nationality'] as $group) {
            $check(array_sum(array_column($top[$group] ?? [], 'room_nights')), $total, "635 $period $group");
        }
        $check($top['source'][0]['name'] ?? null, $source->name, "635 $period source label");
    }
} finally {
    $db->rollBack();
}
foreach ($errors as $error) {
    echo "FAIL $error\n";
}
exit($errors ? 1 : 0);
