<?php

use App\Http\Controllers\Api\BookingRoomController;
use App\Http\Controllers\Api\GuestController;
use App\Models\BookingRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

function dateOf(int $day): string
{
    return sprintf('2026-08-%02d', $day);
}

function populate(array $case): void
{
    $system = dateOf($case['system'] ?? 5);
    DB::table('hotel_configs')->insert(['name' => 'OperationDate', 'value' => dateOf(1)]);
    DB::table('system_date_rolls')->insert(['system_date' => $system, 'actual_date' => $system, 'shift' => '1', 'username' => 'TEST']);
    DB::table('hotel_settings')->insert(['hotel_name' => 'TEST', 'prefix_booking_id' => 'BK', 'division' => 'TEST']);
    DB::table('hotel_configs')->insert(['name' => 'ExpectedBreakfastDayUseCutoffTime', 'value' => $case['cutoff'] ?? '00:01:00']);
    DB::table('registration_statuses')->insert(['id' => 1, 'name' => 'TEST', 'booking_status_id' => 1, 'is_availability' => $case['available'] ?? 1]);
    DB::table('room_classes')->insert(['id' => 1, 'code' => 'T', 'name' => 'TEST']);
    DB::table('room_forms')->insert(['id' => 1, 'name' => 'TEST']);
    $arrivals = $departures = [];
    foreach ($case['rooms'] as $room) {
        $arrivals[] = $room['arrival'] ?? 4;
        $departures[] = $room['departure'] ?? 7;
    }
    DB::table('bookings')->insert(['id' => 25, 'booking_name' => 'TEST', 'arrival_date' => dateOf(min($arrivals)),
        'departure_date' => dateOf(max($departures)), 'booking_date' => dateOf(1), 'created_by' => 'TEST', 'registration_status_id' => 1]);
    $seen = [];
    foreach ($case['rooms'] as $no => $room) {
        $id = "R$no";
        $arrival = $room['arrival'] ?? 4;
        $departure = $room['departure'] ?? 7;
        $status = $room['status'] ?? 1;
        $meal = $room['breakfast'] ?? 1;
        $children = $room['children'] ?? [];
        DB::table('rooms')->insert(['room_number' => $no, 'room_form_id' => 1, 'room_class_id' => 1, 'floor' => 1, 'is_internal' => $room['internal'] ?? 0]);
        DB::table('booking_rooms')->insert(['id' => $id, 'booking_id' => 25, 'room_number' => $no, 'room_class_id' => 1,
            'arrival_date' => dateOf($arrival), 'departure_date' => dateOf($departure), 'arrival_time' => $room['time'] ?? '14:00:00',
            'departure_time' => '12:00:00', 'CheckoutDate' => dateOf($departure), 'ActutalNumOfDays' => $departure - $arrival,
            'status' => $status, 'adults' => $room['adults'], 'breakfast' => $meal, 'is_day_use' => $arrival === $departure,
            'children_qty' => count($children), 'babies' => 0, 'deleted_at' => ! empty($room['deleted']) ? dateOf(5) : null]);
        foreach ($room['guests'] as [$gid,$primary,$state,$in,$out]) {
            if (! isset($seen[$gid])) {
                DB::table('guests')->insert(['id' => (string) $gid, 'full_name' => "G$gid", 'nationality_code' => 'VN']);
                $seen[$gid] = true;
            }
            DB::table('booking_room_guests')->insert(['guest_id' => (string) $gid, 'booking_room_id' => $id,
                'is_primary' => $primary, 'status' => $state, 'actual_arrival_date' => dateOf($in), 'actual_checkout_date' => dateOf($out)]);
        }
        if (! empty($room['late'])) {
            DB::table('late_checkins')->insert(['booking_room_id' => $id, 'late_checkin_date' => dateOf(5), 'actual_arrival_date' => dateOf(6),
                'late_checkin_time' => '08:30', 'reason' => 'TEST', 'status' => 1, 'username' => 'TEST', 'shift' => '1']);
        }
        if (! empty($room['service'])) {
            DB::table('booking_room_services')->insert(['booking_room_id' => $id, 'service_code' => 'BF', 'service_date' => dateOf($case['day'])]);
        }
        foreach ($children as $child => $price) {
            DB::table('booking_children')->insert(['id' => "C$child", 'full_name' => "C$child", 'booking_id' => 25, 'booking_room_id' => $id, 'child_status' => 1]);
            DB::table('booking_child_breakfast_details')->insert(['booking_child_id' => "C$child", 'service_date' => dateOf($case['day']),
                'breakfast' => $price !== null, 'is_free' => ! $price, 'amount' => $price ?? 0]);
        }
        foreach ($room['bills'] ?? ($arrival === 4 && $departure > 4 && $status === 1 ? [4] : []) as $night) {
            $bill = DB::table('service_bills')->insertGetId(['Date' => dateOf($night), 'OpenTime' => '22:00', 'Guest' => 'TEST',
                'DepartmentId' => 'LT', 'ServiceId' => 'RM', 'Username' => 'TEST', 'RentalRoomId1' => $id, 'RegisterId1' => 25, 'Edit' => 0]);
            DB::table('room_night_bills')->insert(['bill_id' => $bill, 'date' => dateOf($night), 'is_room_night' => 1, 'rate' => 100000]);
        }
    }
}

function callReport(string $proc, array $args): array
{
    $params = implode(',', array_fill(0, count($args), '?'));
    $stmt = DB::connection()->getPdo()->prepare("CALL $proc($params)");
    $stmt->execute($args);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    return $rows;
}

function queryReports(int $day): array
{
    $d = dateOf($day);
    $next = dateOf($day + 1);
    $rooms = fn ($actual, $main) => callReport('rpt_inhouse_rooms', [$d, $d, $actual, null, null, '', null, null, $main, 0, 0, 0, 0]);
    $bf = fn ($detail) => callReport('rpt_expected_breakfast', [$next, $next, 1, '', 'Room', 'ASC', 1, $detail, 0]);

    return [
        'actual' => $rooms(1, 1), 'forecast' => $rooms(0, 1), 'roomDetail' => $rooms(0, 0),
        'guests' => callReport('rpt_inhouse_guests', [$d, $d, null, null, 0, 0, 0, 0]),
        'meal' => $bf(0), 'mealDetail' => $bf(1),
    ];
}

function performAction(array $case): void
{
    if (isset($case['checkout'])) {
        $controller = app(GuestController::class);
        $res = (new ReflectionMethod($controller, 'checkoutScope'))->invoke($controller,
            BookingRoom::findOrFail('R101'), collect([(string) $case['checkout']]));
        if (! $res->getData()->success) {
            throw new RuntimeException($res->getData()->message);
        }
    }
    if (isset($case['move'])) {
        $request = Request::create('/', 'POST', ['move_type' => 'merge', 'reason' => 'TEST',
            'target_room_number' => '505', 'selected_guest_ids' => [(string) $case['move']]]);
        $res = app(BookingRoomController::class)->moveRoom($request, 25, 'R405');
        if (! $res->getData()->success) {
            throw new RuntimeException($res->getData()->message);
        }
    }
    if (isset($case['checkout']) || isset($case['move'])) {
        foreach ($case['expected'] as $number => $ids) {
            $active = DB::table('booking_room_guests')->where('booking_room_id', "R$number")
                ->where('status', 1)->pluck('guest_id')->map(fn ($id) => (int) $id)->all();
            if (sortedIds($active) !== sortedIds($ids)) {
                throw new RuntimeException("Unexpected controller outcome in $number");
            }
        }
    }
}

require __DIR__.'/results.php';
