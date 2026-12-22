<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use HasFactory, SoftDeletes;

    protected $appends = ['booking_code'];

    public function getBookingCodeAttribute()
    {
        return HotelSetting::bookingCodePrefix() . $this->id;
    }

    protected $hidden = ['registration_status_pk_before_codes', 'legacy_walk_in'];

    protected $fillable = [
        'is_service_only',
        'booking_name',
        'arrival_date',
        'departure_date',
        'num_of_days',
        'booking_date',
        'booking_time',
        'confirm_date',
        'expired_date',
        'arrival_flight',
        'arrival_flight_date',
        'departure_flight',
        'departure_flight_date',
        'status',
        'registration_status_id',
        'color',
        'is_git',
        'is_day_use',
        'breakfast_included',
        'service_package_id',
        'service_package_snapshot',
        'has_vat',
        'is_master_room_rate',
        'no_post',
        'company_id',
        'market_id',
        'customer_source_id',
        'branch_id',
        'booker_id',
        'contact_name',
        'contact_email',
        'contact_phone',
        'payment_method_id',
        'payment_value',
        'card_no',
        'card_holder',
        'card_cvv',
        'card_expired',
        'commission',
        'voucher_info',
        'external_booking_code',
        'event_code',
        'note',
        'special_requests',
        'sales_person',
        'created_by',
        'created_by_user_id',
        'updated_by',
        'updated_by_user_id',
        'module',
        'edit_count',
        'edit_message',
        'edit_date',
        'shuttle_info',
        'deposit_details',
    ];

    protected $casts = [
        'arrival_date'         => 'date',
        'departure_date'       => 'date',
        'booking_date'         => 'date',
        'confirm_date'         => 'date',
        'expired_date'         => 'date',
        'arrival_flight_date'  => 'datetime',
        'departure_flight_date'=> 'datetime',
        'edit_date'            => 'datetime',
        'is_git'               => 'boolean',
        'is_service_only'      => 'boolean',
        'is_day_use'           => 'boolean',
        'breakfast_included'   => 'boolean',
        'has_vat'              => 'boolean',
        'is_master_room_rate'  => 'boolean',
        'no_post'              => 'boolean',
        'status'               => 'integer',
        'registration_status_id' => 'integer',
        'num_of_days'          => 'integer',
        'edit_count'           => 'integer',
        'payment_value'        => 'decimal:2',
        'commission'           => 'decimal:2',
        'created_by_user_id'   => 'integer',
        'updated_by_user_id'   => 'integer',
        'shuttle_info'         => 'array',
        'deposit_details'      => 'array',
        'service_package_snapshot' => 'array',
    ];

    // =========================================
    // STATUS CONSTANTS — Tình trạng vận hành phòng
    // =========================================
    const STATUS_RESERVATION = 0;   // Đăng ký
    const STATUS_CHECKIN     = 1;   // Checked In
    const STATUS_CHECKOUT    = 2;   // Checked Out
    const STATUS_DELETED     = 3;   // Đã xóa
    const STATUS_NO_SHOW     = 4;   // No Show
    const STATUS_TRANSFER    = 100; // Chuyển phòng

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->created_by_user_id ??= auth()->id();
        });

        static::updating(function (Booking $booking) {
            if (auth()->check()) {
                $booking->updated_by_user_id = auth()->id();
            }
        });
    }

    // =========================================
    // RELATIONSHIPS
    // =========================================

    public function registrationStatus()
    {
        // Store the SP1311 business code, independently of the catalogue primary key.
        return $this->belongsTo(RegistrationStatus::class, 'registration_status_id', 'booking_status_id');
    }

    public function bookingStatus()
    {
        return $this->belongsTo(BookingStatus::class, 'status', 'id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function market()
    {
        return $this->belongsTo(Market::class);
    }

    public function customerSource()
    {
        return $this->belongsTo(CustomerSource::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function booker()
    {
        return $this->belongsTo(Booker::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function bookingRooms()
    {
        return $this->hasMany(BookingRoom::class);
    }

    public function servicePackage()
    {
        return $this->belongsTo(ServicePackage::class);
    }

    public function masterServiceBills()
    {
        return $this->hasMany(ServiceBill::class, 'RegisterID2');
    }

    public function children()
    {
        return $this->hasMany(BookingChild::class);
    }

    public function cancelLogs()
    {
        return $this->hasMany(BookingCancelLog::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** Thanh toán / cọc đã xóa, chỉ dùng cho bộ lọc "Đã xoá" trên Hóa đơn. */
    public function deletedPayments()
    {
        return $this->hasMany(Payment::class)->deletedOriginals()->orderBy('id');
    }

    public function serviceBills()
    {
        return $this->hasMany(ServiceBill::class, 'RegisterId1', 'id');
    }

    public function notifications()
    {
        return $this->hasMany(BookingNotification::class);
    }

    public function salesInvoices()
    {
        return $this->hasMany(SalesInvoice::class, 'booking_id');
    }
}
