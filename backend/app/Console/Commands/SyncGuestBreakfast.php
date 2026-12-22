<?php

namespace App\Console\Commands;

use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use Illuminate\Console\Command;

/**
 * Note 22/12: dữ liệu cũ có phòng "không ăn sáng" nhưng khách trong phòng vẫn "có ăn sáng" (và ngược lại).
 * Đưa ăn sáng của khách đang ở / chờ đến về đúng theo phòng. Mặc định chỉ liệt kê; thêm --apply để sửa.
 */
class SyncGuestBreakfast extends Command
{
    protected $signature = 'booking-rooms:sync-guest-breakfast {--apply : Sửa dữ liệu} {--booking= : Chỉ xử lý một đăng ký (id)}';

    protected $description = 'Liệt kê / sửa khách có ăn sáng lệch với phòng; chỉ sửa khi có --apply';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $count = 0;
        $active = [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN];

        $query = BookingRoom::query()->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN]);
        if ($this->option('booking')) {
            $query->where('booking_id', $this->option('booking'));
        }

        $query->orderBy('booking_id')->chunkById(200, function ($rooms) use ($apply, $active, &$count) {
            foreach ($rooms as $room) {
                $breakfast = (bool) $room->breakfast;
                $wrong = $room->guests()->whereIn('status', $active)
                    ->where(function ($q) use ($breakfast) {
                        $q->where('breakfast', !$breakfast);
                        if ($breakfast) {
                            $q->orWhereNull('breakfast');
                        }
                    });
                $guests = (clone $wrong)->count();
                if ($guests === 0) {
                    continue;
                }
                $label = $breakfast ? 'có ăn sáng' : 'không ăn sáng';
                $this->line("Đăng ký {$room->booking_id} - phòng {$room->room_number} ({$room->id}): phòng {$label}, {$guests} khách đang ghi ngược lại");
                if ($apply) {
                    $wrong->update(['breakfast' => $breakfast]);
                }
                $count++;
            }
        });

        $this->info(($apply ? 'Đã sửa: ' : 'Cần sửa (dry-run): ') . $count . ' phòng');

        return self::SUCCESS;
    }
}
