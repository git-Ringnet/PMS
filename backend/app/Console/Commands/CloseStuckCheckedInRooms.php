<?php

namespace App\Console\Commands;

use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomChild;
use App\Models\BookingRoomGuest;
use App\Services\BookingStatusSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Note 21/12 (BK 26, phòng 508): phòng đã trả hết khách nhưng vẫn ở trạng thái đang ở
 * vì một khách đã chuyển sang phòng khác (status 100) từng bị tính là khách còn ở.
 *
 * Gỡ kẹt: phòng đang ở, đã có ít nhất một khách checkout lẻ, không còn khách nào đang lưu trú
 * (mọi khách đều đã trả / hủy / chuyển) thì đóng phòng như một lần trả phòng bình thường:
 * giờ trả lấy theo lần checkout cuối của phòng, trẻ em còn ở được trả theo, buồng sang Trống dơ
 * nếu không có phòng đặt khác đang ở, header đăng ký được đồng bộ lại.
 *
 * Mặc định chỉ liệt kê (dry-run); thêm --apply để sửa dữ liệu.
 */
class CloseStuckCheckedInRooms extends Command
{
    protected $signature = 'booking-rooms:close-stuck-checkin {--apply : Đóng các phòng bị kẹt} {--booking= : Chỉ xử lý một đăng ký (id)}';

    protected $description = 'Liệt kê / đóng các phòng còn "đang ở" dù mọi khách đã trả hoặc đã chuyển phòng; chỉ sửa khi có --apply';

    public function handle(BookingStatusSyncService $sync): int
    {
        $apply = (bool) $this->option('apply');
        $count = 0;

        $query = BookingRoom::query()
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->whereHas('guests', fn ($g) => $g->where('status', BookingRoomGuest::STATUS_CHECKED_OUT))
            ->whereDoesntHave('guests', fn ($g) => $g->whereNotIn('status', BookingRoomGuest::LEFT_STATUSES));
        if ($this->option('booking')) {
            $query->where('booking_id', $this->option('booking'));
        }

        $query->orderBy('booking_id')->chunkById(200, function ($rooms) use ($apply, $sync, &$count) {
            foreach ($rooms as $room) {
                if ($room->isVirtual()) {
                    continue;
                }
                $last = $room->guests()->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
                    ->orderByDesc('actual_checkout_date')->orderByDesc('actual_checkout_time')->first();
                $date = substr((string) $last->actual_checkout_date, 0, 10);
                $time = $last->actual_checkout_time ?: '12:00:00';
                $this->line("Đăng ký {$room->booking_id} - phòng {$room->room_number} ({$room->id}): đóng với giờ trả {$date} {$time}");
                if ($apply) {
                    DB::transaction(fn () => $this->close($room, $date, $time, (string) ($last->checkout_by ?: 'system'), $sync));
                }
                $count++;
            }
        });

        $this->info(($apply ? 'Đã đóng: ' : 'Cần đóng (dry-run): ') . $count . ' phòng');

        return self::SUCCESS;
    }

    private function close(BookingRoom $room, string $date, string $time, string $by, BookingStatusSyncService $sync): void
    {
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

        $sync->sync($room->booking_id);
    }
}
