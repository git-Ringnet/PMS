<?php

// BK25, 04–07/08/2026. Chuyển một khách sang phòng đã có khách ngày 05/08.
// Mỗi dòng phân bổ gồm mã khách, khách chính, trạng thái, ngày vào, ngày ra.
return (static function (): array {
    $cases = [];
    foreach ([2, 3, 4] as $sourceSize) {
        foreach ([1, 2] as $targetSize) {
            $source = range(401, 400 + $sourceSize);
            $target = range(501, 500 + $targetSize);
            $before = [405 => $source, 505 => $target];
            foreach (['control' => null, 'primary' => 401, 'secondary' => 400 + $sourceSize] as $role => $moved) {
                $after = $before;
                if ($moved !== null) {
                    $after[405] = array_values(array_diff($source, [$moved]));
                    $after[505][] = $moved;
                }

                // moveRoom(merge) giữ dòng cũ trạng thái 100, bầu lại khách chính
                // ở phòng nguồn khi cần và giữ nguyên khách chính ở phòng đích.
                $rooms = [
                    405 => ['adults' => count($after[405]), 'guests' => []],
                    505 => ['adults' => count($after[505]), 'guests' => []],
                ];
                foreach ($source as $id) {
                    $rooms[405]['guests'][] = $id === $moved
                        ? [$id, false, 100, 4, 5]
                        : [$id, $id === $after[405][0], 1, 4, 7];
                }
                foreach ($target as $id) {
                    $rooms[505]['guests'][] = [$id, $id === $target[0], 1, 4, 7];
                }
                if ($moved !== null) {
                    $rooms[505]['guests'][] = [$moved, false, 1, 5, 7];
                }

                // Cùng dữ liệu hiện tại phải dựng lại đúng cả đêm trước chuyển.
                foreach ([4, 5, 6] as $day) {
                    $cases[] = [
                        'name' => "bk25-405-505-{$role}-{$sourceSize}-{$targetSize}-day-{$day}",
                        'rooms' => $rooms,
                        'expected' => $day < 5 ? $before : $after,
                        'day' => $day,
                    ];
                }
            }
        }
    }

    return $cases;
})();
