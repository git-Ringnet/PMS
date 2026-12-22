<?php

namespace App\Services;

use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomChild;
use App\Models\BookingRoomGuest;

/**
 * Note 21/12 (BK 26, phòng 508): phòng "đang ở" nhưng mọi khách đã trả / hủy / chuyển sang phòng khác.
 * Đóng phòng như một lần trả phòng bình thường, dùng chung cho lệnh gỡ kẹt và trả Master.
 */
class StuckRoomCloser
{
    /** Lần checkout lẻ cuối cùng của phòng nếu phòng đang ở nhưng không còn khách nào lưu trú; ngược lại null. */
    public function lastCheckout(BookingRoom $room): ?BookingRoomGuest
    {
        if ((int) $room->status !== BookingRoom::STATUS_CHECKED_IN || $room->isVirtual()) {
            return null;
        }
        if ($room->guests()->whereNotIn('status', BookingRoomGuest::LEFT_STATUSES)->exists()) {
            return null;
        }

        return $room->guests()->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
            ->orderByDesc('actual_checkout_date')->orderByDesc('actual_checkout_time')->first();
    }

    /** Đóng phòng với giờ trả của lần checkout cuối; không làm gì nếu phòng không bị kẹt. Trả về true nếu đã đóng. */
    public function close(BookingRoom $room, ?BookingRoomGuest $last = null): bool
    {
        $last ??= $this->lastCheckout($room);
        if (!$last) {
            return false;
        }
        $date = substr((string) $last->actual_checkout_date, 0, 10);
        $time = $last->actual_checkout_time ?: '12:00:00';
        $by = (string) ($last->checkout_by ?: 'system');

        BookingChild::where('booking_room_id', $room->id)
            ->whereIn('child_status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
            ->update(['child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        BookingRoomChild::where('booking_room_id', $room->id)
            ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
            ->update(['status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_checkout_date' => $date, 'actual_checkout_time' => $time, 'checkout_by' => $by]);

        $room->update([
            'status' => BookingRoom::STATUS_CHECKED_OUT,
            'CheckoutDate' => $date,
            'CheckoutTime' => $time,
            'departure_date' => $date,
            'check_out_user' => $by,
        ]);

        $occupiedByOther = BookingRoom::where('room_number', $room->room_number)
            ->where('id', '!=', $room->id)
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->exists();
        if (!$occupiedByOther && $room->room) {
            $room->room->update(['room_status_code' => 'vacant_dirty']);
        }

        return true;
    }
}
