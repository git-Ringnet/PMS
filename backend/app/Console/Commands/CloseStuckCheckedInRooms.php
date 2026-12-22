<?php

namespace App\Console\Commands;

use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Services\BookingStatusSyncService;
use App\Services\StuckRoomCloser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Note 21/12 (BK 26, phòng 508): phòng đã trả hết khách nhưng vẫn ở trạng thái đang ở
 * vì một khách đã chuyển sang phòng khác (status 100) từng bị tính là khách còn ở.
 *
 * Gỡ kẹt: phòng đang ở, đã có ít nhất một khách checkout lẻ, không còn khách nào đang lưu trú
 * (mọi khách đều đã trả / hủy / chuyển) thì đóng phòng như một lần trả phòng bình thường:
 * giờ trả lấy theo lần checkout cuối của phòng (không hỏi tính tiền các đêm còn lại, chỉ báo số đêm đi sớm),
 * trẻ em còn ở được trả theo, buồng sang Trống dơ
 * nếu không có phòng đặt khác đang ở, header đăng ký được đồng bộ lại.
 *
 * Mặc định chỉ liệt kê (dry-run); thêm --apply để sửa dữ liệu.
 */
class CloseStuckCheckedInRooms extends Command
{
    protected $signature = 'booking-rooms:close-stuck-checkin {--apply : Đóng các phòng bị kẹt} {--booking= : Chỉ xử lý một đăng ký (id)}';

    protected $description = 'Liệt kê / đóng các phòng còn "đang ở" dù mọi khách đã trả hoặc đã chuyển phòng; chỉ sửa khi có --apply';

    public function handle(StuckRoomCloser $closer, BookingStatusSyncService $sync): int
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

        $query->orderBy('booking_id')->chunkById(200, function ($rooms) use ($apply, $closer, $sync, &$count) {
            foreach ($rooms as $room) {
                if ($room->isVirtual()) {
                    continue;
                }
                $last = $room->guests()->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
                    ->orderByDesc('actual_checkout_date')->orderByDesc('actual_checkout_time')->first();
                $date = substr((string) $last->actual_checkout_date, 0, 10);
                $time = $last->actual_checkout_time ?: '12:00:00';
                // Lệnh này không hỏi tính tiền các đêm còn lại như màn hình Trả phòng; báo số đêm đi sớm để nhân viên tính tay nếu cần.
                $earlyNights = max(0, \Carbon\Carbon::parse($date)->startOfDay()->diffInDays(\Carbon\Carbon::parse($room->departure_date)->startOfDay(), false));
                $early = $earlyNights > 0 ? " - đi sớm {$earlyNights} đêm, chưa tính tiền các đêm còn lại" : '';
                $this->line("Đăng ký {$room->booking_id} - phòng {$room->room_number} ({$room->id}): đóng với giờ trả {$date} {$time}{$early}");
                if ($apply) {
                    DB::transaction(function () use ($closer, $sync, $room, $last) {
                        $closer->close($room, $last);
                        $sync->sync($room->booking_id);
                    });
                }
                $count++;
            }
        });

        $this->info(($apply ? 'Đã đóng: ' : 'Cần đóng (dry-run): ') . $count . ' phòng');

        return self::SUCCESS;
    }
}
