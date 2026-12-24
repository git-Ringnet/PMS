<?php

// Date boundary and filtering controls. Expected IDs refer to adults.
// Child breakfast prices distinguish a paid meal, a free meal and no meal.
return (static function (): array {
    $base = ['adults' => 2, 'guests' => [[1, true, 1, 4, 7], [2, false, 1, 4, 7]]];
    $both = [101 => [1, 2]];
    $cases = [];
    foreach ([
        'due-today' => [['departure' => 5, 'guests' => [[1, true, 1, 4, 5], [2, false, 1, 4, 5]]], [], $both, []],
        'left-today' => [['departure' => 5, 'status' => 2, 'guests' => [[1, true, 2, 4, 5], [2, false, 2, 4, 5]]], [], [], []],
        'internal' => [['internal' => 1], [], [], []],
        'deleted' => [['deleted' => true], [], [], []],
        'uncertain' => [[], [], [], []],
        'no-show' => [['status' => 4, 'arrival' => 5, 'guests' => [[1, true, 4, 5, 7], [2, false, 4, 5, 7]]], [], [], []],
        'cancelled' => [['status' => 3, 'guests' => [[1, true, 3, 4, 7], [2, false, 3, 4, 7]]], [], [], []],
        'one-later-arrival' => [['guests' => [[1, true, 1, 4, 7], [2, false, 0, 6, 7]]], [101 => [1]], [101 => [1]], [101 => [1]]],
        'child-paid' => [['children' => [11 => 50000]], $both, $both, $both],
        'child-free' => [['children' => [11 => 0]], $both, $both, $both],
        'child-no-meal' => [['children' => [11 => null]], $both, $both, $both],
        'children-mixed' => [['children' => [11 => null, 12 => 0, 13 => 50000]], $both, $both, $both],
        'extra-service' => [['breakfast' => 0, 'service' => true], $both, $both, $both],
    ] as $key => [$overrides,$forecast,$actual,$meals]) {
        $cases[] = ['name' => "edge-$key", 'day' => 5, 'rooms' => [101 => $overrides + $base],
            'expected' => $forecast, 'actual' => $actual, 'breakfast' => $meals, 'available' => $key !== 'uncertain'];
    }
    foreach ([[], [4], [4, 4]] as $bills) {
        $cases[] = ['name' => 'edge-history-bills-'.count($bills), 'day' => 4, 'rooms' => [101 => ['bills' => $bills] + $base],
            'expected' => $bills ? $both : [], 'breakfast' => $both];
    }
    foreach ([1, 3] as $out) {
        $cases[] = ['name' => "controller-checkout-$out", 'day' => 5, 'checkout' => $out,
            'rooms' => [101 => ['adults' => 3, 'guests' => [[1, true, 1, 4, 7], [2, false, 1, 4, 7], [3, false, 1, 4, 7]]]],
            'expected' => [101 => $out === 1 ? [2, 3] : [1, 2]]];
    }
    foreach ([401, 402] as $moved) {
        $cases[] = ['name' => "controller-merge-$moved", 'day' => 5, 'move' => $moved,
            'rooms' => [405 => ['adults' => 2, 'guests' => [[401, true, 1, 4, 7], [402, false, 1, 4, 7]]],
                505 => ['adults' => 1, 'guests' => [[501, true, 1, 4, 7]]]],
            'expected' => [405 => [$moved === 401 ? 402 : 401], 505 => [501, $moved]]];
    }
    $cases[] = ['name' => 'edge-virtual', 'day' => 5, 'rooms' => ['0101' => $base], 'expected' => []];
    $cases[] = ['name' => 'edge-late-with-bill', 'day' => 5, 'system' => 6, 'rooms' => [101 => ['late' => true, 'bills' => [5], 'arrival' => 5,
        'guests' => [[1, true, 1, 6, 7], [2, false, 1, 6, 7]], 'time' => '08:30:00'] + $base], 'expected' => $both];
    $cases[] = ['name' => 'edge-late-no-bill', 'day' => 5, 'system' => 6, 'rooms' => [101 => ['late' => true, 'bills' => [], 'arrival' => 5,
        'guests' => [[1, true, 1, 6, 7], [2, false, 1, 6, 7]], 'time' => '08:30:00'] + $base], 'expected' => [], 'breakfast' => []];
    $cases[] = ['name' => 'edge-combined', 'day' => 5, 'checkout' => 3, 'move' => 402, 'rooms' => [
        101 => ['adults' => 3, 'guests' => [[1, true, 1, 4, 7], [2, false, 1, 4, 7], [3, false, 1, 4, 7]]],
        405 => ['adults' => 2, 'guests' => [[401, true, 1, 4, 7], [402, false, 1, 4, 7]]],
        505 => ['adults' => 1, 'guests' => [[501, true, 1, 4, 7]]],
    ], 'expected' => [101 => [1, 2], 405 => [401], 505 => [501, 402]]];

    return $cases;
})();
