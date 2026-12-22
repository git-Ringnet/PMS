<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookingRoom extends Model
{
    use HasFactory, SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    /**
     * Scope to room rows that represent accommodation inventory.
     * Unassigned physical reservations remain included; service-only bookings,
     * internal rooms and legacy 0-prefixed rooms are excluded.
     */
    public function scopeStayOnly(Builder $query): Builder
    {
        return $query
            // Folio phòng ảo không có booking (booking_id NULL) không phải lượt lưu trú.
            ->whereNotNull('booking_id')
            ->whereDoesntHave('booking', fn (Builder $booking) => $booking->where('is_service_only', true))
            ->where(function (Builder $rooms): void {
                $rooms->whereNull('room_number')
                    ->orWhere('room_number', '')
                    ->orWhere(function (Builder $assigned): void {
                        $assigned->where('room_number', 'not like', '0%')
                            ->whereDoesntHave('room', fn (Builder $room) => $room->where('is_internal', true));
                    });
            });
    }

    /**
     * Dòng 540: chỉ lấy phòng của đăng ký có tình trạng đăng ký ảnh hưởng phòng (registration_statuses.is_availability = 1).
     * Các tình trạng như Waiting (is_availability = 0) không chiếm phòng nên không xuất hiện ở danh sách phòng đến/đi,
     * Sang ngày... Đăng ký chưa có tình trạng vẫn được tính.
     */
    public function scopeAffectsAvailability(Builder $query): Builder
    {
        return $query->whereHas('booking', function (Builder $booking): void {
            $booking->where(function (Builder $status): void {
                $status->whereNull('registration_status_id')
                    ->orWhereHas('registrationStatus', fn (Builder $registration) => $registration->where('is_availability', 1));
            });
        });
    }

    /** Scope to virtual/service-anchor rows without changing normal relation queries. */
    public function scopeVirtual(Builder $query): Builder
    {
        return $query->where(function (Builder $virtual): void {
            $virtual->whereNull('booking_id')
                ->orWhere('room_number', 'like', '0%')
                ->orWhereHas('room', fn (Builder $room) => $room->where('is_internal', true))
                ->orWhereHas('booking', fn (Builder $booking) => $booking->where('is_service_only', true));
        });
    }

    public function isVirtual(): bool
    {
        if ($this->exists && $this->booking_id === null) {
            return true;
        }

        if (str_starts_with((string) $this->room_number, '0')) {
            return true;
        }

        $booking = $this->relationLoaded('booking') ? $this->getRelation('booking') : $this->booking()->first();
        if ($booking?->is_service_only) {
            return true;
        }

        $room = $this->relationLoaded('room') ? $this->getRelation('room') : $this->room()->first();
        return (bool) $room?->is_internal;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $lastRoom = self::withTrashed()
                    ->where('id', 'like', 'G%')
                    ->orderByRaw('CAST(SUBSTRING(id, 2) AS UNSIGNED) DESC')
                    ->first();
                $nextNum = 1;
                if ($lastRoom && preg_match('/^G(\d+)$/', $lastRoom->id, $matches)) {
                    $nextNum = intval($matches[1]) + 1;
                }
                $model->id = 'G' . str_pad($nextNum, 7, '0', STR_PAD_LEFT);
            }

            // Set created_by and updated_by
            $currentUser = auth()->user()?->username ?? 'system';
            $model->created_by = $model->created_by ?: $currentUser;
            $model->updated_by = $model->updated_by ?: $currentUser;

            // Dòng 398: phòng mới có giờ đến/giờ đi mặc định theo giờ nhận/trả phòng tiêu chuẩn của khách sạn.
            // Phòng trong ngày/ở theo giờ do người dùng tự nhập nên không gán mặc định.
            $isOvernight = !empty($model->arrival_date) && !empty($model->departure_date)
                && \Carbon\Carbon::parse($model->arrival_date)->toDateString() !== \Carbon\Carbon::parse($model->departure_date)->toDateString();
            if (!$model->is_day_use && $isOvernight) {
                $model->arrival_time = $model->arrival_time ?: \App\Support\StandardStayTimes::checkIn();
                $model->departure_time = $model->departure_time ?: \App\Support\StandardStayTimes::checkOut();
            }

            // Format original_room_class_id to "room_class_id-room_form_id"
            if (!empty($model->original_room_class_id)) {
                if (strpos((string)$model->original_room_class_id, '-') === false) {
                    $classId = $model->original_room_class_id;
                    $standardRate = \App\Models\StandardRate::where('room_class_id', $classId)->first();
                    $formId = $standardRate ? $standardRate->room_form_id : 1;
                    $model->original_room_class_id = "{$classId}-{$formId}";
                }
            } else if (!empty($model->room_class_id)) {
                $classId = $model->room_class_id;
                $standardRate = \App\Models\StandardRate::where('room_class_id', $classId)->first();
                $formId = $standardRate ? $standardRate->room_form_id : 1;
                $model->original_room_class_id = "{$classId}-{$formId}";
            }

            // Set RoomKind
            if (!empty($model->room_class_id)) {
                $standardRate = \App\Models\StandardRate::where('room_class_id', $model->room_class_id)->first();
                $roomForm = $standardRate ? \App\Models\RoomForm::find($standardRate->room_form_id) : null;
                $model->RoomKind = $roomForm ? $roomForm->id : null;
            }
            if ($model->ActutalNumOfDays === null && !empty($model->arrival_date) && !empty($model->departure_date)) {
                $arr = \Carbon\Carbon::parse($model->arrival_date);
                $dep = \Carbon\Carbon::parse($model->departure_date);
                $diff = $arr->diffInDays($dep);
                $model->ActutalNumOfDays = $model->is_day_use
                    ? 0
                    : (((int)$model->status === self::STATUS_MOVED) ? $diff : ($diff > 0 ? $diff : 1));
            }
            // Giữ riêng kế hoạch ban đầu để nhận diện checkout sớm sau khi ngày đi thực tế thay đổi.
            $model->planned_departure_date = $model->planned_departure_date ?: $model->departure_date;
            $model->NumOfDays = $model->NumOfDays === null ? $model->ActutalNumOfDays : $model->NumOfDays;

            // Phòng chưa checkout luôn giữ lịch checkout dự kiến để tương thích legacy.
            // Riêng phòng Day-Use đã nhập giờ đi thực tế (departure_time) thì giữ đúng giờ đó thay vì ép 12:00:00 (Q11).
            if (in_array((int) $model->status, [self::STATUS_BOOKED, self::STATUS_CHECKED_IN], true)) {
                $model->CheckoutDate = $model->CheckoutDate ?: $model->departure_date;
                $defaultCheckoutTime = ($model->is_day_use && !empty($model->departure_time))
                    ? $model->departure_time
                    : \App\Support\StandardStayTimes::checkOut();
                $model->CheckoutTime = $model->CheckoutTime ?: $defaultCheckoutTime;
            }
        });

        static::updating(function ($model) {
            $model->updated_by = auth()->user()?->username ?? 'system';

            // Keep original_room_class_id unchanged on updates
            if ($model->isDirty('original_room_class_id')) {
                $model->original_room_class_id = $model->getOriginal('original_room_class_id');
            }

            // Update RoomKind if room_class_id changes
            if ($model->isDirty('room_class_id') && !empty($model->room_class_id)) {
                $standardRate = \App\Models\StandardRate::where('room_class_id', $model->room_class_id)->first();
                $roomForm = $standardRate ? \App\Models\RoomForm::find($standardRate->room_form_id) : null;
                $model->RoomKind = $roomForm ? $roomForm->id : null;
            }
            if ($model->isDirty('arrival_date') || $model->isDirty('departure_date') || $model->ActutalNumOfDays === null) {
                if (!empty($model->arrival_date) && !empty($model->departure_date)) {
                    $arr = \Carbon\Carbon::parse($model->arrival_date);
                    $dep = \Carbon\Carbon::parse($model->departure_date);
                    $diff = $arr->diffInDays($dep);
                    $model->ActutalNumOfDays = $model->is_day_use
                        ? 0
                        : (((int)$model->status === self::STATUS_MOVED) ? $diff : max(0, $diff));
                }
            }

            // Cho phép sửa kế hoạch khi còn là reservation; từ lúc check-in phải giữ nguyên để nhận diện gia hạn/trả sớm.
            if ((int) $model->getOriginal('status') === self::STATUS_BOOKED
                && ($model->isDirty('arrival_date') || $model->isDirty('departure_date') || $model->isDirty('is_day_use'))) {
                $model->planned_departure_date = $model->departure_date;
                $model->NumOfDays = $model->ActutalNumOfDays;
            }

            if (in_array((int) $model->status, [self::STATUS_BOOKED, self::STATUS_CHECKED_IN], true)) {
                if ($model->isDirty('departure_date')) {
                    $model->CheckoutDate = $model->departure_date;
                    $model->CheckoutTime = ($model->is_day_use && !empty($model->departure_time))
                        ? $model->departure_time
                        : \App\Support\StandardStayTimes::checkOut();
                } elseif ($model->is_day_use && ($model->isDirty('departure_time') || $model->isDirty('is_day_use')) && !empty($model->departure_time) && !$model->isDirty('CheckoutTime')) {
                    $model->CheckoutTime = $model->departure_time;
                }
            }
        });

        static::updated(function ($model) {
            if ($model->wasChanged('status') && (int) $model->status === self::STATUS_CHECKED_OUT) {
                $model->children()
                    ->whereIn('child_status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                    ->update(['child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);

                $model->childAssignments()
                    ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                    ->update([
                        'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
                        'actual_checkout_date' => $model->CheckoutDate?->toDateString() ?: $model->departure_date?->toDateString(),
                        'actual_checkout_time' => $model->CheckoutTime ?: now()->format('H:i:s'),
                        'checkout_by' => $model->check_out_user,
                    ]);
            }

            $isActive = in_array((int) $model->status, [self::STATUS_BOOKED, self::STATUS_CHECKED_IN], true);
            $restoredToActive = $model->wasChanged('status') && $isActive;

            // Đồng bộ actual_arrival_date cho khách khi phòng đổi ngày đến (ở trạng thái chưa check-in)
            if ($isActive && $model->wasChanged('arrival_date') && (int) $model->status === self::STATUS_BOOKED) {
                $arrivalDate = $model->arrival_date?->toDateString();
                if ($arrivalDate) {
                    $model->guests()
                        ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                        ->update([
                            'actual_arrival_date' => $arrivalDate,
                        ]);

                    $model->childAssignments()
                        ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                        ->update([
                            'actual_arrival_date' => $arrivalDate,
                        ]);
                }
            }

            // Note 22/12: đổi ăn sáng của phòng thì khách đang ở / chờ đến trong phòng đổi theo (khách đã trả, đã chuyển giữ lịch sử).
            if ($isActive && $model->wasChanged('breakfast')) {
                $model->guests()
                    ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                    ->update(['breakfast' => (bool) $model->breakfast]);
            }

            if (!$isActive || (!$model->wasChanged('departure_date') && !$restoredToActive)) {
                return;
            }

            $departureDate = $model->departure_date?->toDateString();
            if (!$departureDate) {
                return;
            }

            $model->guests()
                ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                ->update([
                    'actual_checkout_date' => $departureDate,
                    'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                ]);

            $model->childAssignments()
                ->whereIn('status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])
                ->update([
                    'actual_checkout_date' => $departureDate,
                    'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                ]);
        });

        static::saving(function ($model) {
            $currentUser = auth()->user()?->username ?? 'system';
            if ($model->status === self::STATUS_CHECKED_IN && empty($model->check_in_user)) {
                $model->check_in_user = $currentUser;
            }
            if ($model->status === self::STATUS_CHECKED_OUT && empty($model->check_out_user)) {
                $model->check_out_user = $currentUser;
            }
            if (in_array((int) $model->status, [self::STATUS_BOOKED, self::STATUS_CHECKED_IN], true)) {
                $model->CheckoutDate = $model->CheckoutDate ?: $model->departure_date;
                $defaultCheckoutTime = ($model->is_day_use && !empty($model->departure_time))
                    ? $model->departure_time
                    : \App\Support\StandardStayTimes::checkOut();
                $model->CheckoutTime = $model->CheckoutTime ?: $defaultCheckoutTime;
            }
            // If the room is not checked in yet, actual_arrival_date always equals arrival_date
            if ($model->status === self::STATUS_BOOKED) {
                $model->actual_arrival_date = $model->arrival_date;
            } else {
                if (empty($model->actual_arrival_date)) {
                    $model->actual_arrival_date = $model->arrival_date;
                }
            }

            // Tự động tính số đêm (ActutalNumOfDays) của phòng
            if (!empty($model->arrival_date) && !empty($model->departure_date)) {
                $arr = \Carbon\Carbon::parse($model->arrival_date);
                $dep = \Carbon\Carbon::parse($model->departure_date);
                $diff = $arr->diffInDays($dep);
                if ($model->is_day_use) {
                    $model->ActutalNumOfDays = 0;
                } elseif ((int)$model->status === self::STATUS_MOVED) {
                    $model->ActutalNumOfDays = $diff;
                } elseif ($model->ActutalNumOfDays === null || $model->isDirty('arrival_date') || $model->isDirty('departure_date') || $model->isDirty('is_day_use')) {
                    // A same-day reservation without day-use has zero nights
                    // (no AV, no room charge). Late check-in keeps one night.
                    $model->ActutalNumOfDays = $diff > 0
                        ? $diff
                        : ((int) $model->status === self::STATUS_BOOKED ? 0 : 1);
                }
            }

            // Reset giá thêm giường về 0 nếu số lượng giường phụ bằng 0
            if (empty($model->extra_bed_qty) || (int)$model->extra_bed_qty === 0) {
                $model->extra_bed_rate = 0;
            }
        });
    }

     protected $fillable = [
        'booking_id',
        'room_number',
        'room_class_id',
        'RoomKind',
        'original_room_class_id',
        'arrival_date',
        'departure_date',
        'planned_departure_date',
        'NumOfDays',
        'ActutalNumOfDays',
        'actual_arrival_date',
        'arrival_time',
        'departure_time',
        'CheckoutDate',
        'CheckoutTime',
        'rate',
        'rate_code',
        'breakfast',
        'is_day_use',
        'discount',
        'discount_type',
        'discount_value',
        'discount_unit',
        'base_price',
        'adults',
        'babies',
        'children_qty',
        'extra_bed_qty',
        'extra_bed_rate',
        'status',
        'is_do_not_move',
        'no_post',
        'move_room',
        'note',
        'reason',
        'updated_by',
        'check_in_user',
        'check_out_user',
        'no_show_day',
    ];

    protected $casts = [
        'arrival_date'           => 'date',
        'departure_date'         => 'date',
        'planned_departure_date' => 'date',
        'NumOfDays'    => 'integer',
        'ActutalNumOfDays'       => 'integer',
        'actual_arrival_date'    => 'date',
        'CheckoutDate'           => 'date',
        'rate'                   => 'decimal:2',
        'extra_bed_rate'         => 'decimal:2',
        'status'                 => 'integer',
        'no_show_day'            => 'integer',
        'adults'                 => 'integer',
        'babies'                 => 'integer',
        'children_qty'           => 'integer',
        'extra_bed_qty'          => 'integer',
        'is_do_not_move'         => 'integer',
        'no_post'                => 'boolean',
        'breakfast'              => 'boolean',
        'is_day_use'             => 'boolean',
        'discount_value'         => 'decimal:2',
        'base_price'             => 'decimal:2',
    ];

    // =========================================
    // STATUS CONSTANTS
    // =========================================
    const STATUS_BOOKED     = 0; // Đã đặt, chưa check-in
    const STATUS_CHECKED_IN = 1; // Đang ở (inhouse)
    const STATUS_CHECKED_OUT = 2; // Đã trả phòng
    const STATUS_CANCELLED  = 3; // Đã hủy
    const STATUS_NOSHOW     = 4; // Noshow
    const STATUS_MOVED      = 100; // Đã chuyển/gộp sang phòng khác

    const DEFAULT_ARRIVAL_TIME   = '14:00:00';
    const DEFAULT_DEPARTURE_TIME = '12:00:00';

    // Chữ gợi ý của ô chọn mã giá trên giao diện, không phải mã giá thật
    const RATE_CODE_PLACEHOLDER = 'Vui lòng chọn giá phòng';

    /**
     * Dòng 282 (note 23/10): mã giá không bắt buộc. Ô chưa chọn (rỗng / chữ gợi ý)
     * lưu NULL thay vì lưu chữ gợi ý làm mã giá, tránh lỗi "The selected rate code is invalid".
     */
    public static function normalizeRateCode($value): ?string
    {
        $code = trim((string) $value);

        return $code === '' || $code === self::RATE_CODE_PLACEHOLDER ? null : $code;
    }

    public function setRateCodeAttribute($value): void
    {
        $this->attributes['rate_code'] = self::normalizeRateCode($value);
    }

    // =========================================
    // RELATIONSHIPS
    // =========================================

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_number', 'room_number');
    }

    public function bookingStatus()
    {
        return $this->belongsTo(BookingStatus::class, 'status', 'id');
    }

    public function roomClass()
    {
        return $this->belongsTo(RoomClass::class);
    }

    public function originalRoomClass()
    {
        return $this->belongsTo(RoomClass::class, 'original_room_class_only_id');
    }

    public function getOriginalRoomClassOnlyIdAttribute()
    {
        if (!empty($this->original_room_class_id)) {
            $parts = explode('-', $this->original_room_class_id);
            return (int)$parts[0];
        }
        return null;
    }

    public function services()
    {
        return $this->hasMany(BookingRoomService::class);
    }

    /**
     * Dòng 458: dịch vụ đã bị "chuyển đi" khỏi phòng (chuyển bill sang phòng khác/master) nhưng vẫn là dịch vụ phát sinh
     * gốc của phòng này. Dòng bị xóa mềm kèm bill cũ đã thay bằng bill mới còn hiệu lực (cùng phòng gốc/mã/ngày).
     * Màn Đăng ký dùng để hiển thị tiền ở phòng gốc; Hóa đơn/Checkout không dùng.
     * Dòng bị xóa/hủy thật (bill không còn hiệu lực) không được hồi sinh.
     */
    public function transferredOutServices()
    {
        return $this->hasMany(BookingRoomService::class)
            ->onlyTrashed()
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('service_bills as old_bill')
                    ->whereColumn('old_bill.Ma', 'booking_room_services.service_bill_id')
                    ->where('old_bill.Status', 4)
                    ->where('old_bill.Edit', 1);
            })
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('service_bills as live_bill')
                    ->whereColumn('live_bill.RentalRoomId1', 'booking_room_services.booking_room_id')
                    ->whereColumn('live_bill.ServiceId', 'booking_room_services.service_code')
                    ->whereRaw('DATE(live_bill.Date) = DATE(booking_room_services.service_date)')
                    ->whereIn('live_bill.Status', [1, 2])
                    ->where('live_bill.Edit', 0);
            });
    }

    public function lateCheckins()
    {
        return $this->hasMany(LateCheckin::class, 'booking_room_id');
    }

    public function serviceBills()
    {
        return $this->hasMany(ServiceBill::class, 'RentalRoomId1', 'id');
    }

    public function currentServiceBills()
    {
        return $this->hasMany(ServiceBill::class, 'RentalRoomId2', 'id');
    }

    public function specialRequests()
    {
        return $this->hasMany(BookingRoomSpecialRequest::class);
    }

    public function guests()
    {
        return $this->hasMany(BookingRoomGuest::class);
    }

    public function children()
    {
        return $this->hasMany(BookingChild::class);
    }

    public function childAssignments()
    {
        return $this->hasMany(BookingRoomChild::class, 'booking_room_id');
    }

    public function assignedChildren()
    {
        return $this->belongsToMany(BookingChild::class, 'booking_room_children', 'booking_room_id', 'booking_child_id')
            ->withPivot('status')
            ->wherePivot('status', 1);
    }

    public function doNotMoveLocks()
    {
        return $this->hasMany(RoomDoNotMoveLock::class);
    }

    public function cancelLogs()
    {
        return $this->hasMany(BookingCancelLog::class);
    }

    public function movedFromRoom()
    {
        return $this->hasOne(BookingRoom::class, 'move_room', 'id')->withTrashed();
    }

    public function movedToRoom()
    {
        return $this->belongsTo(BookingRoom::class, 'move_room', 'id')->withTrashed();
    }

    public function salesInvoices()
    {
        return $this->hasMany(SalesInvoice::class, 'booking_room_id');
    }

    /**
     * Lock hiện tại đang active (chưa unlock).
     */
    public function activeDoNotMoveLock()
    {
        return $this->hasOne(RoomDoNotMoveLock::class)->whereNull('unlocked_at');
    }

    // =========================================
    // SCOPES
    // =========================================

    public function scopeActive($query)
    {
        return $query->whereIn('status', [self::STATUS_BOOKED, self::STATUS_CHECKED_IN]);
    }

    public function scopeBooked($query)
    {
        return $query->where('status', self::STATUS_BOOKED);
    }

    public function scopeInhouse($query)
    {
        return $query->where('status', self::STATUS_CHECKED_IN);
    }

    /**
     * Check xem phòng này có đang bị Do Not Move không.
     */
    public function isDoNotMoveLocked(): bool
    {
        return $this->is_do_not_move === 1;
    }

    /**
     * Thực hiện chuyển phòng (Room Move/Transfer) cho phòng đang CheckedIn.
     * Tự động chia tách folio, cập nhật trạng thái phòng cũ và tạo phòng mới.
     */
    public function moveToRoom($newRoomNumber, $systemDateStr, $currentUser, $reason = null)
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($newRoomNumber, $systemDateStr, $currentUser, $reason) {
            if ((int) $this->status !== self::STATUS_CHECKED_IN) {
                throw new \RuntimeException('Chỉ có thể chuyển phòng đang lưu trú (Checked In).');
            }

            $systemDate = \Carbon\Carbon::parse($systemDateStr)->startOfDay();
            $moveTime = now()->format('H:i:s');
            $originalArrivalDate = $this->actual_arrival_date?->toDateString() ?: $this->arrival_date->toDateString();
            $excludedGuestStatuses = [
                BookingRoomGuest::STATUS_CANCELLED,
                BookingRoomGuest::STATUS_NOSHOW,
                BookingRoomGuest::STATUS_MOVED,
            ];
            $inactiveChildStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);

            $movableGuests = $this->guests()->whereNotIn('status', $excludedGuestStatuses)->get();
            $stayingGuests = $movableGuests->filter(fn ($g) => (int) $g->status !== BookingRoomGuest::STATUS_CHECKED_OUT);
            if ($movableGuests->isNotEmpty() && $stayingGuests->isEmpty()) {
                throw new \RuntimeException('Không có khách đang ở để chuyển phòng.');
            }
            $movableGuestIds = $movableGuests->pluck('guest_id')->all();

            $hasChildRecords = $this->children()->exists();
            $activeChildren = $this->children()
                ->whereNotIn('child_status', $inactiveChildStatuses)
                ->get();

            $attributes = $this->getAttributes();
            unset($attributes['id']);
            unset($attributes['created_at']);
            unset($attributes['updated_at']);
            unset($attributes['deleted_at']);

            $attributes['room_number'] = $newRoomNumber;
            $attributes['arrival_date'] = $systemDate->toDateString();
            $originalDepartureDate = $this->departure_date->toDateString();
            $segmentNights = max(0, $systemDate->diffInDays(\Carbon\Carbon::parse($originalDepartureDate), false));
            $attributes['departure_date'] = $originalDepartureDate;
            $attributes['ActutalNumOfDays'] = $segmentNights;
            $attributes['NumOfDays'] = $segmentNights;
            $attributes['adults'] = $stayingGuests->isNotEmpty()
                ? $stayingGuests->count()
                : max(1, (int) $this->adults);
            if ($hasChildRecords) {
                $attributes['babies'] = $activeChildren->where('age_group', 'baby')->count();
                $attributes['children_qty'] = $activeChildren->count() - $attributes['babies'];
            }
            $attributes['actual_arrival_date'] = $this->actual_arrival_date
                ? $this->actual_arrival_date->toDateString()
                : $this->arrival_date->toDateString();
            $attributes['status'] = self::STATUS_CHECKED_IN;
            $attributes['check_in_user'] = $this->check_in_user ?: $currentUser;
            $attributes['check_out_user'] = null;
            $attributes['move_room'] = null;
            $attributes['CheckoutDate'] = $this->departure_date->toDateString();
            $attributes['CheckoutTime'] = ($this->is_day_use && !empty($this->departure_time))
                ? $this->departure_time
                : \App\Support\StandardStayTimes::checkOut();

            // Tạo phòng mới
            $newRoom = self::create($attributes);
            if ($segmentNights === 0) {
                // The legacy model hook normalizes active zero-length stays to one
                // night. A move segment must retain the actual [D,D) interval.
                $newRoom->forceFill([
                    'ActutalNumOfDays' => 0,
                    'NumOfDays' => 0,
                ])->save();
            }

            // Chuyển / Sao chép Khách lưu trú (bỏ qua khách hủy/no-show/đã chuyển; giữ status=2 cho khách out sớm theo dòng 555)
            $hasPrimaryStaying = $stayingGuests->contains(fn ($g) => (bool) $g->is_primary);
            $assignedPrimary = false;
            foreach ($movableGuests as $gPivot) {
                if ((int) $gPivot->status === BookingRoomGuest::STATUS_CHECKED_OUT) {
                    \App\Models\BookingRoomGuest::create([
                        'booking_room_id' => $newRoom->id,
                        'guest_id' => $gPivot->guest_id,
                        'is_primary' => false,
                        'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
                        'actual_arrival_date' => $gPivot->actual_arrival_date?->toDateString() ?: $originalArrivalDate,
                        'actual_arrival_time' => $gPivot->actual_arrival_time ?: ($this->arrival_time ?: $moveTime),
                        'actual_checkout_date' => $gPivot->actual_checkout_date?->toDateString() ?: $systemDate->toDateString(),
                        'actual_checkout_time' => $gPivot->actual_checkout_time ?: $moveTime,
                        'checkin_by' => $gPivot->checkin_by ?: $currentUser,
                        'checkout_by' => $gPivot->checkout_by ?: $currentUser,
                        'breakfast' => $gPivot->breakfast,
                    ]);
                    continue;
                }

                $isPrimaryForNew = $hasPrimaryStaying
                    ? ((bool) $gPivot->is_primary && !$assignedPrimary)
                    : !$assignedPrimary;
                if ($isPrimaryForNew) {
                    $assignedPrimary = true;
                }

                \App\Models\BookingRoomGuest::create([
                    'booking_room_id' => $newRoom->id,
                    'guest_id' => $gPivot->guest_id,
                    'is_primary' => $isPrimaryForNew,
                    'status' => BookingRoomGuest::STATUS_CHECKED_IN,
                    'actual_arrival_date' => $systemDate->toDateString(),
                    'actual_arrival_time' => $moveTime,
                    'actual_checkout_date' => $this->departure_date->toDateString(),
                    'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                    'checkin_by' => $currentUser,
                    'breakfast' => $gPivot->breakfast,
                ]);
            }

            // Đánh dấu phòng cũ: khách out sớm (status=2) chuyển về 100 nhưng giữ nguyên mốc checkout gốc;
            // khách đang ở chuyển về 100 theo thời điểm chuyển phòng; khách hủy/no-show giữ nguyên trạng thái.
            foreach ($movableGuests as $gPivot) {
                if ((int) $gPivot->status === BookingRoomGuest::STATUS_CHECKED_OUT) {
                    $gPivot->update([
                        'status' => self::STATUS_MOVED,
                        'is_primary' => false,
                    ]);
                    continue;
                }

                $gPivot->update([
                    'status' => self::STATUS_MOVED,
                    'is_primary' => false,
                    'actual_arrival_date' => $gPivot->actual_arrival_date ?: $originalArrivalDate,
                    'actual_arrival_time' => $gPivot->actual_arrival_time ?: ($this->arrival_time ?: $moveTime),
                    'actual_checkout_date' => $systemDate->toDateString(),
                    'actual_checkout_time' => $moveTime,
                    'checkout_by' => $currentUser,
                ]);
            }

            // Chuyển Trẻ em / Em bé đang lưu trú (không phục sinh trẻ đã checkout/hủy/no-show/chuyển)
            foreach ($activeChildren as $child) {
                BookingRoomChild::updateOrCreate(
                    ['booking_child_id' => $child->id, 'booking_room_id' => $this->id],
                    [
                        'status' => self::STATUS_MOVED,
                        'actual_checkout_date' => $systemDate->toDateString(),
                        'actual_checkout_time' => $moveTime,
                        'checkout_by' => $currentUser,
                    ]
                );
                BookingRoomChild::updateOrCreate(
                    ['booking_child_id' => $child->id, 'booking_room_id' => $newRoom->id],
                    [
                        'status' => BookingRoomGuest::STATUS_CHECKED_IN,
                        'actual_arrival_date' => $systemDate->toDateString(),
                        'actual_arrival_time' => $moveTime,
                        'actual_checkout_date' => $this->departure_date->toDateString(),
                        'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                        'checkin_by' => $currentUser,
                        'checkout_by' => null,
                    ]
                );
                $child->update([
                    'booking_room_id' => $newRoom->id,
                    'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
                ]);
            }

            // Chuyển các dịch vụ tương lai chưa post, bill tại phòng (giữ nguyên bill Master),
            // khoản thanh toán/hóa đơn thanh toán (dòng 512) và yêu cầu đặc biệt sang phòng mới.
            $moveService = app(\App\Services\BookingRoomMoveService::class);
            $moveService->transferUnpostedServices(
                $this,
                $newRoom,
                $systemDate->toDateString(),
                $originalDepartureDate,
            );
            $moveService->activeRoomBillsQuery($this)->update(['RentalRoomId2' => $newRoom->id]);
            $moveService->transferPayments($this, $newRoom, $movableGuestIds, true);
            \App\Models\BookingRoomSpecialRequest::where('booking_room_id', $this->id)
                ->update(['booking_room_id' => $newRoom->id]);

            // Cập nhật thông tin phòng cũ (đã chuyển) theo số đêm của đoạn lưu trú hiện tại
            $oldPhysicalRoomNumber = $this->room_number;
            $actualDaysStayed = max(0, \Carbon\Carbon::parse($this->arrival_date->toDateString())->diffInDays($systemDate, false));
            $this->update([
                'departure_date' => $systemDate->toDateString(),
                'ActutalNumOfDays' => $actualDaysStayed,
                'NumOfDays' => $actualDaysStayed,
                'departure_time' => $moveTime,
                'status' => self::STATUS_MOVED,
                'move_room' => $newRoom->id,
                'CheckoutDate' => $systemDate->toDateString(),
                'CheckoutTime' => $moveTime,
                'reason' => $reason ?: $this->reason,
                'note' => trim(($this->note ? $this->note . ' | ' : '') . "Đã chuyển sang phòng {$newRoomNumber}" . ($reason ? ": {$reason}" : '')),
                'check_out_user' => $currentUser,
            ]);

            // Cập nhật phòng vật lý cũ sang Trống dơ nếu không còn lượt lưu trú khác đang ở tại buồng đó.
            if (!empty($oldPhysicalRoomNumber)) {
                $stillOccupied = self::stayOnly()
                    ->where('room_number', $oldPhysicalRoomNumber)
                    ->where('status', self::STATUS_CHECKED_IN)
                    ->where('id', '!=', $this->id)
                    ->exists();
                if (!$stillOccupied) {
                    Room::where('room_number', $oldPhysicalRoomNumber)->update(['room_status_code' => 'vacant_dirty']);
                }
            }

            if ($movableGuestIds) {
                app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($movableGuestIds);
            }
            if ($this->booking_id) {
                app(\App\Services\BookingStatusSyncService::class)->sync($this->booking_id);
            }

            return $newRoom;
        });
    }
}
