<?php

use App\Models\ReportDefinition;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\TemplateRendererService;
use Illuminate\Support\Facades\DB;

function sortedIds(array $ids): array
{
    sort($ids, SORT_NUMERIC);

    return $ids;
}

function breakfastData(array $rows): array
{
    $report = new ReportDefinition;
    $report->code = 'EXPECTED_BREAKFAST';
    $report->setRelation('reportDataSource', null);

    return app(ReportDatasetEnricher::class)->enrich($report, ['rows' => $rows]);
}

// Read the total cells from the actual reference templates, independently of the SQL totals.
function renderedTotals(array $reports, int $day): array
{
    $values = [];
    foreach ([
        'actual' => ['inhouse_rooms', 'overall-total-row', [4, 5]],
        'forecast' => ['inhouse_rooms', 'overall-total-row', [4, 5]],
        'guests' => ['inhouse_guests', 'report-total', [3]],
        'meal' => ['expected_breakfast_dtx_summary', 'report-total-row', [2, 3, 4]],
        'mealDetail' => ['expected_breakfast_detail', 'report-total-row', [1]],
    ] as $key => [$file,$class,$indices]) {
        $provider = require database_path("report_templates/{$file}_reference.php");
        $html = (new ReflectionMethod($provider, 'html'))->invoke($provider);
        $isMeal = str_starts_with($key, 'meal');
        $date = dateOf($day + (int) $isMeal);
        $data = $isMeal ? breakfastData($reports[$key]) : ['rows' => $reports[$key]];
        $data['parameters'] = ['p_from_date' => $date, 'p_to_date' => $date, 'p_actual' => (int) ($key === 'actual'), 'p_show_main_guest' => 1];
        $rendered = app(TemplateRendererService::class)->render($html, '', $data);
        $doc = new DOMDocument;
        $doc->loadHTML($rendered, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $cells = (new DOMXPath($doc))->query("//tr[contains(concat(' ', normalize-space(@class), ' '), ' $class ')]/td");
        $values[$key] = 0;
        foreach ($indices as $index) {
            $value = trim($cells->item($index)?->textContent ?? '');
            if (! is_numeric($value)) {
                throw new RuntimeException("Invalid $file footer #$index: ".json_encode(array_map(fn ($v) => $v->textContent, iterator_to_array($cells))));
            }
            $values[$key] += (int) $value;
        }
    }

    return $values;
}

function compareCase(array $case): array
{
    $reports = queryReports($case['day']);
    $d = dateOf($case['day']);
    $forecast = callReport('rpt_room_forecast', [$d, $d, '', '', '', 0, 1, '']);
    $weekly = callReport('rpt_weekly_room_report', [$d, $d, '__current__']);
    if (count($forecast) !== 1 || count($weekly) !== 1 || $forecast[0]['Date'] !== date('d/m/Y', strtotime($d)) || $weekly[0]['report_date_display'] !== $forecast[0]['Date']) {
        throw new RuntimeException("Day mismatch $d");
    }
    $extra = ['salesRooms' => (int) $forecast[0]['OccRooms'], 'salesGuests' => (int) $forecast[0]['OccAdult'],
        'weeklyRooms' => (int) $weekly[0]['occ_rooms'], 'weeklyGuests' => (int) $weekly[0]['occ_guests']];
    foreach (['in', 'out'] as $dir) {
        $rows = callReport("rpt_checked_{$dir}_guests", [$d, $d, 'Room', null, null, 0]);
        $extra[$dir] = array_column($rows, 'CustomerId');
    }
    $expected = $case['expected'];
    $actual = $case['actual'] ?? $expected;
    $meal = $case['breakfast'] ?? $expected;
    $checks = [];
    $byRoom = [];
    foreach ($case['rooms'] as $room => $spec) {
        $children = $spec['children'] ?? [];
        $childMeals = array_filter($children, fn ($price) => $price !== null);
        $wanted = sortedIds($expected[$room] ?? []);
        $ate = sortedIds($meal[$room] ?? []);
        $by = fn ($key) => array_values(array_filter($reports[$key], fn ($r) => (string) $r['Room'] === (string) $room));
        $roomSum = fn ($key) => (int) array_sum(array_column($by($key), 'Adult')) + (int) array_sum(array_column($by($key), 'ChildTotal'));
        $roomRows = array_filter($reports['roomDetail'], fn ($r) => $r['RentalRoomId'] === "R$room" && $r['IsMainGuest'] >= 0);
        $ids = fn ($rows) => sortedIds(array_map(fn ($r) => (int) substr($r['GuestName'], 1), array_values($rows)));
        $mealRows = $by('mealDetail');
        $guests = sortedIds(array_map('intval', array_column($by('guests'), 'CustomerId')));
        $line = [
            'actualExpected' => count($actual[$room] ?? []) + count($children),
            'forecastExpected' => count($wanted) + count($children),
            'guestsExpected' => $wanted, 'mealExpected' => count($ate) + count($childMeals), 'mealIdsExpected' => $ate,
            'actual' => $roomSum('actual'), 'forecast' => $roomSum('forecast'),
            'roomIds' => $ids($roomRows), 'guests' => $guests,
            'meal' => (int) array_sum(array_column($by('meal'), 'TotalPax')),
            'mealDetail' => count($mealRows),
            'mealIds' => $ids(array_filter($mealRows, fn ($r) => str_starts_with($r['GuestName'], 'G'))),
        ];
        $byRoom[$room] = $line;
        $checks[$room] = [
            'actual' => $line['actual'] === $line['actualExpected'] && count($by('actual')) === (int) isset($actual[$room]),
            'forecast' => $line['forecast'] === $line['forecastExpected'] && count($by('forecast')) === (int) isset($expected[$room]),
            'roomDetail' => $line['roomIds'] === $wanted,
            'guests' => $guests === $wanted,
            'meal' => $line['meal'] === $line['mealExpected'],
            'mealDetail' => $line['mealIds'] === $ate && $line['mealDetail'] === $line['mealExpected'],
        ];
    }
    $totals = [];
    foreach (['actual', 'forecast', 'guests', 'meal', 'mealDetail'] as $key) {
        $totals[$key] = $key === 'guests' ? count($reports[$key]) : array_sum(array_column($byRoom, $key));
    }
    $errors = [];
    foreach (array_keys(reset($checks)) as $key) {
        if (in_array(false, array_column($checks, $key), true)) {
            $errors[] = $key;
        }
    }
    foreach (['meal', 'mealDetail'] as $key) {
        if ((int) ($reports[$key][0]['ReportTotalPax'] ?? 0) !== array_sum(array_column($byRoom, 'mealExpected'))) {
            $errors[] = $key.'Pax';
        }
    }
    $summary = breakfastData($reports['mealDetail']);
    $country = $summary['totals']['CountryTotalPax'];
    $rendered = str_starts_with($case['name'], 'controller-') || in_array($case['name'], [
        'edge-combined', 'edge-children-mixed', 'edge-child-no-meal', 'edge-late-with-bill', 'breakfast-mixed-both',
    ], true)
        ? renderedTotals($reports, $case['day']) : null;
    if ($rendered !== null && $rendered !== $totals) {
        throw new RuntimeException('Template totals differ from data: '.json_encode([$rendered, $totals]));
    }
    $name = $case['name'];
    $day = $case['day'];
    $extra['expectedRooms'] = count($expected);
    $extra['expectedGuests'] = array_sum(array_column($byRoom, 'forecastExpected'));
    $extra['expectedOut'] = DB::table('booking_room_guests')->where('status', 2)
        ->where('actual_checkout_date', $d)->orderBy('guest_id')->pluck('guest_id')->all();
    // An internal transfer is not an additional arrival at the hotel.
    $extra['expectedIn'] = DB::table('booking_room_guests as g')->join('booking_rooms as r', 'r.id', '=', 'g.booking_room_id')
        ->whereIn('r.status', [1, 2, 100])->whereIn('g.status', [1, 2, 100])->whereNull('r.deleted_at')
        ->groupBy('g.guest_id')->havingRaw('MIN(g.actual_arrival_date) = ?', [$d])->orderBy('g.guest_id')
        ->pluck('g.guest_id')->all();
    $extra['forecastRooms'] = count(array_unique(array_column($reports['forecast'], 'RentalRoomId')));
    $extra['actualRooms'] = count(array_unique(array_column($reports['actual'], 'RentalRoomId')));
    $extra['guestRooms'] = count(array_unique(array_column($reports['guests'], 'RentalRoomId')));
    $extra['mealRooms'] = count(array_unique(array_column($reports['meal'], 'Room')));
    $extra['actualExpectedRooms'] = count($actual);
    $extra['breakfastExpectedRooms'] = count($meal);
    $extra['mealDetailPax'] = (int) ($reports['mealDetail'][0]['ReportTotalPax'] ?? 0);

    return compact('name', 'day', 'errors', 'checks', 'totals', 'byRoom', 'country', 'rendered', 'extra');
}

$results = [];
foreach (['edge', 'checkout', 'guest', 'breakfast'] as $group) {
    $cases = require __DIR__."/{$group}_cases.php";
    foreach ($cases as $case) {
        $name = $case['name'];
        if (isset($results[$name])) {
            throw new RuntimeException("Duplicate case $name");
        }
        $runs = $name === 'edge-combined' ? 100 : 1;
        for ($i = 1; $i <= $runs; $i++) {
            DB::beginTransaction();
            try {
                populate($case);
                performAction($case);
                $result = ['group' => $group, 'runs' => $runs] + compareCase($case);
            } finally {
                DB::rollBack();
            }
            if (DB::table('bookings')->exists()) {
                throw new RuntimeException("Data left after $name");
            }
            if ($i > 1 && $result !== $results[$name]) {
                throw new RuntimeException("Unstable output at $name run $i");
            }
            $results[$name] = $result;
            if ($i % 25 === 0) {
                echo "$name $i/$runs\n";
            }
        }
    }
    echo "$group ".count($cases)." cases\n";
}
$failed = array_filter($results, fn ($r) => $r['errors']);
echo count($results).' cases, '.count($failed).' with differences. '.json_encode(array_count_values(array_merge(...array_values(array_column($results, 'errors'))))).PHP_EOL;
$supporting = [];
foreach ($results as $result) {
    $extra = $result['extra'];
    foreach (['salesRooms' => 'expectedRooms', 'weeklyRooms' => 'expectedRooms',
        'salesGuests' => 'expectedGuests', 'weeklyGuests' => 'expectedGuests',
        'in' => 'expectedIn', 'out' => 'expectedOut'] as $key => $reference) {
        $expected = $extra[$reference];
        $observed = $extra[$key];
        if (is_array($expected)) {
            $expected = sortedIds($expected);
            $observed = sortedIds($observed);
        }
        if ($expected !== $observed) {
            $supporting[$key][] = $result['name'];
        }
    }
}
echo 'Supporting differences: '.json_encode(array_map('count', $supporting)).PHP_EOL;
foreach (array_filter($results, fn ($r) => $r['rendered'] !== null) as $result) {
    echo $result['name'].' '.json_encode($result['rendered']).PHP_EOL;
}
if (isset($argv[1])) {
    $out = fopen($argv[1], 'xb');
    if (! $out) {
        throw new RuntimeException('Choose a new output path');
    }
    fwrite($out, json_encode(array_values($results), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    fclose($out);
}
if ($failed || $supporting) {
    exit(2);
}
