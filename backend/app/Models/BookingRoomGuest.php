<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingRoomGuest extends Model
{
    use HasFactory;

    // =========================================
    // STATUS CONSTANTS (đồng bộ với BookingRoom)
    // =========================================
    const STATUS_ACTIVE      = 0; // Đang ở / Active
    const STATUS_CHECKED_IN  = 1; // Đã check-in (inhouse)
    const STATUS_CHECKED_OUT = 2; // Đã checkout lẻ (checkout sớm/muộn)
    const STATUS_CANCELLED   = 3; // Đã hủy (cascade từ hủy phòng)

    const STATUS_NOSHOW = 4;
    const STATUS_MOVED = 100; // Đã chuyển / gộp sang phòng khác

    /** Khách không còn lưu trú ở phòng này: đã trả, đã hủy hoặc đã chuyển sang phòng khác. */
    public const LEFT_STATUSES = [self::STATUS_CHECKED_OUT, self::STATUS_CANCELLED, self::STATUS_MOVED];

    protected static function booted(): void
    {
        static::creating(function (self $pivot): void {
            if ($pivot->actual_checkout_date && $pivot->actual_checkout_time) {
                return;
            }

            $room = BookingRoom::find($pivot->booking_room_id);
            if (!$room) {
                return;
            }

            // Giữ mặc định ngày/giờ checkout theo Booking_rooms của legacy PMS.
            $pivot->actual_checkout_date = $pivot->actual_checkout_date ?: $room->departure_date;
            $pivot->actual_checkout_time = $pivot->actual_checkout_time ?: \App\Support\StandardStayTimes::checkOut();
        });

        static::saved(function (self $pivot) {
            app(\App\Services\GuestStatusSyncService::class)->syncForGuest($pivot->guest_id);
        });

        static::deleted(function (self $pivot) {
            app(\App\Services\GuestStatusSyncService::class)->syncForGuest($pivot->guest_id);
        });
    }

    protected $fillable = [
        'booking_room_id',
        'guest_id',
        'is_primary',
        'status',
        // Ngày nghiệp vụ thực tế của từng khách
        'actual_arrival_date',
        'actual_arrival_time',
        'actual_checkout_date',
        'actual_checkout_time',
        'checkin_by',
        'checkout_by',
        // Ăn sáng riêng: NULL = kế thừa từ booking_room.breakfast
        'breakfast',
    ];

    protected $casts = [
        'is_primary'           => 'boolean',
        'status'               => 'integer',
        'actual_arrival_date'  => 'date',
        'actual_checkout_date' => 'date',
        'breakfast'            => 'boolean',
    ];

    // =========================================
    // RELATIONSHIPS
    // =========================================

    public function bookingRoom()
    {
        return $this->belongsTo(BookingRoom::class);
    }

    public function guest()
    {
        return $this->belongsTo(Guest::class);
    }
}
