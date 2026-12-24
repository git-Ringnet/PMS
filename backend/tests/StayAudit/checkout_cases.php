<?php

// Synthetic snapshots after checkout on 05/08/2026. Room 101 stays open until 07/08.
// The oracle is the guest list before and after the event, independent of the stored
// adult count and primary flags. These fixtures exercise reports, not HTTP endpoints.
return (static function (): array {
    $cases = [];
    $snapshot = static function (
        string $name,
        int $storedAdults,
        array $primaryIds,
        array $before,
        array $after,
    ) use (&$cases): void {
        $guests = [];
        foreach ($before as $id) {
            $left = ! in_array($id, $after, true);
            $guests[] = [$id, in_array($id, $primaryIds, true), $left ? 2 : 1, 4, $left ? 5 : 7];
        }
        foreach ([4, 5, 6] as $day) {
            $cases[] = [
                'name' => "checkout-{$name}-d{$day}",
                'rooms' => [101 => ['adults' => $storedAdults, 'guests' => $guests]],
                'expected' => [101 => $day === 4 ? $before : $after],
                'day' => $day,
            ];
        }
    };

    $snapshot('control-solo', 1, [1], [1], [1]);
    $snapshot('control-pair', 2, [1], [1, 2], [1, 2]);
    $snapshot('control-trio', 3, [2], [1, 2, 3], [1, 2, 3]);
    $snapshot('control-four', 4, [4], [1, 2, 3, 4], [1, 2, 3, 4]);

    // GuestController::checkoutRoom -> checkoutScope reduces adults. When a primary
    // leaves, only active pivots are updated, preserving the old primary flag.
    $snapshot('room-secondary-pair', 1, [1], [1, 2], [1]);
    $snapshot('room-secondary-trio', 2, [1], [1, 2, 3], [1, 2]);
    $snapshot('room-primary-pair', 1, [1, 2], [1, 2], [2]);
    $snapshot('room-primary-trio', 2, [1, 2], [1, 2, 3], [2, 3]);
    $snapshot('room-primary-last-id', 2, [1, 3], [1, 2, 3], [1, 2]);
    $snapshot('room-two-secondary', 2, [1], [1, 2, 3, 4], [1, 4]);
    $snapshot('room-primary-and-secondary', 2, [1, 3], [1, 2, 3, 4], [3, 4]);
    $snapshot('room-primary-twice', 1, [1, 2, 3], [1, 2, 3], [3]);

    // GuestController::checkoutGuest changes only the individual pivot.
    $snapshot('guest-secondary-pair', 2, [1], [1, 2], [1]);
    $snapshot('guest-secondary-trio', 3, [1], [1, 2, 3], [1, 2]);
    $snapshot('guest-primary-pair', 2, [1], [1, 2], [2]);
    $snapshot('guest-primary-trio', 3, [1], [1, 2, 3], [2, 3]);

    // restoreGuestCheckout reactivates the pivot and increments the stored count.
    $snapshot('restore-room-primary', 3, [1, 2], [1, 2, 3], [1, 2, 3]);
    $snapshot('restore-guest-secondary', 4, [1], [1, 2, 3], [1, 2, 3]);

    return $cases;
})();
