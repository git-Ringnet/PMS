<?php

// Đêm 05/08/2026, ăn sáng 06/08. Danh sách BC F128, Lễ tân D345, vấn đề 626.
return (static function (): array {
    $cases = [];
    $room = static function (array $ids, int $status, int $arrival, int $departure, int $breakfast, string $time = '14:00:00'): array {
        $adults = count($ids);
        $guests = [];
        foreach ($ids as $index => $id) {
            $guests[] = [$id, $index === 0, $status, $arrival, $departure];
        }

        return compact('adults', 'guests', 'breakfast', 'arrival', 'departure', 'status', 'time');
    };

    // Khách trả ngày 6 vẫn ăn sáng ngày 6. Phòng đặt trước có trong số dự kiến.
    $pair = [201 => [21, 22]];
    foreach (['staying' => [1, 4], 'checked-in' => [1, 5], 'reserved' => [0, 5]] as $kind => [$status, $arrival]) {
        foreach ([6, 7] as $departure) {
            foreach ([0, 1] as $breakfast) {
                $cases[] = [
                    'name' => "breakfast-{$kind}-out-{$departure}-meal-{$breakfast}",
                    'day' => 5,
                    'rooms' => [201 => $room($pair[201], $status, $arrival, $departure, $breakfast)],
                    'expected' => $pair,
                    'actual' => $status === 1 ? $pair : [],
                    'breakfast' => $breakfast === 1 ? $pair : [],
                ];
            }
        }
    }

    // sp_035 dùng <= tại ngưỡng giờ đến cùng ngày ăn sáng. Các phòng này
    // chưa ở đêm 5. Kiểm riêng phòng day use và phòng ở qua đêm.
    foreach ([
        '00:01:00' => ['00:00:59', '00:01:00', '00:01:01'],
        '09:30:00' => ['09:29:59', '09:30:00', '09:30:01'],
    ] as $cutoff => [$before, $at, $after]) {
        foreach (['before' => $before, 'at' => $at, 'after' => $after] as $boundary => $time) {
            foreach (['day-use' => 6, 'overnight' => 7] as $kind => $departure) {
                $cases[] = [
                    'name' => 'breakfast-'.str_replace(':', '', $cutoff)."-{$boundary}-{$kind}",
                    'day' => 5,
                    'cutoff' => $cutoff,
                    'rooms' => [202 => $room([23], 0, 6, $departure, 1, $time)],
                    'expected' => [],
                    'actual' => [],
                    'breakfast' => $boundary === 'after' ? [] : [202 => [23]],
                ];
            }
        }
    }

    // Cùng BK25 có cả phòng ở và phòng chưa nhận. Đảo cờ ăn sáng để bắt
    // lỗi áp dụng cờ của một phòng cho toàn bộ đăng ký.
    $all = $pair + [203 => [24]];
    foreach ([
        'neither' => [0, 0, []],
        'only-staying' => [1, 0, $pair],
        'only-reserved' => [0, 1, [203 => [24]]],
        'both' => [1, 1, $all],
    ] as $kind => [$staying, $reserved, $meals]) {
        $cases[] = [
            'name' => "breakfast-mixed-{$kind}",
            'day' => 5,
            'rooms' => [
                201 => $room($pair[201], 1, 4, 6, $staying),
                203 => $room([24], 0, 5, 7, $reserved),
            ],
            'expected' => $all,
            'actual' => $pair,
            'breakfast' => $meals,
        ];
    }

    return $cases;
})();
