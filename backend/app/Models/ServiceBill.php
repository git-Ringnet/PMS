<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ServiceBill extends Model
{
    protected $table = 'service_bills';
    protected $primaryKey = 'Ma';
    public $incrementing = true;

    protected $fillable = ['Date', 'OpenTime', 'Guest', 'RefId', 'DepartmentId', 'ServiceId', 'DescriptionServive', 'Quantity', 'Amount', 'ServiceCharge', 'SpecialTax', 'Tax', 'Currency', 'Exchange', 'NotPrint', 'Edit', 'Folio', 'PaymentId', 'VATNumber', 'VatId', 'RegisterId1', 'RentalRoomId1', 'CustomerId1', 'CompanyId1', 'RegisterID2', 'RentalRoomId2', 'CustomerId2', 'CompanyId2', 'Username', 'employee_code', 'Ca', 'Status', 'BillExchangeRate', 'BillExchangeAmount', 'InvoiceId', 'Outlet', 'Pack1', 'Pack2', 'Pack3', 'Serial', 'InvoiceNumber', 'DebitAccount', 'CreditAccount', 'RevenueAccount', 'CostAccount', 'ParentBillId', 'Year', 'Month', 'Day', 'CreatedUser', 'CreatedDate', 'CreatedHour', 'UpdatedUser', 'UpdatedDate', 'UpdatedHour', 'OwnerUser', 'RootOwnerUser', 'ExchangeRate1', 'ExchangeRate2', 'TotalAmount1', 'TotalAmount2', 'Currency0', 'TotalAmount0', 'Currency1', 'ConvertRate', 'ConvertAmount', 'Currency2', 'ConvertRate2', 'ConvertAmount2', 'IsSyncT', 'AdjustmentBillId', 'IsAdjustment', 'MisaRefId', 'user_id'];
    public $timestamps = true;

    protected $casts = [
        'NotPrint' => 'integer',
        'BillExchangeRate' => 'float',
        'BillExchangeAmount' => 'float',
        'ParentBillId' => 'integer',
        'Amount' => 'decimal:2',
        'Quantity' => 'decimal:2',
        'ExchangeRate1' => 'decimal:2',
        'ExchangeRate2' => 'decimal:2',
        'TotalAmount1' => 'decimal:2',
        'TotalAmount2' => 'decimal:2',
        'TotalAmount0' => 'decimal:2',
        'ConvertRate' => 'float',
        'ConvertAmount' => 'decimal:2',
        'ConvertRate2' => 'float',
        'ConvertAmount2' => 'decimal:2',
        'IsSyncT' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (ServiceBill $bill) {
            $bill->user_id ??= Auth::id();
            if (Auth::user()) {
                $bill->employee_code = Auth::user()->employee_code;
            }

            if (!$bill->Ca) {
                $bill->Ca = SystemDateRoll::latest('id')->value('shift') ?: '1';
            }
        });

        static::saving(function (ServiceBill $bill) {
            $bill->fillMissingOwnerLinks();
        });
    }

    /**
     * Dòng 459: mọi màn hình post bill (Sang ngày, Hóa đơn, bill buồng phòng, check out sớm, chuyển bill)
     * ghi đồng nhất mã đăng ký / khách / công ty. Chỉ điền cột đang trống, không ghi đè giá trị đã có.
     * - Bill đang ở phòng (RentalRoomId2): RegisterId1/CustomerId1 theo phòng gốc, RegisterID2/CustomerId2 theo
     *   phòng hiện tại, CompanyId1/CompanyId2 theo booking tương ứng.
     * - Bill đang ở Master (RentalRoomId2 trống): chỉ bổ sung CompanyId1/CompanyId2; không điền mã đăng ký gốc
     *   hay khách (khách trống là dấu hiệu bill Master; charge noshow để RegisterId1 = NULL theo legacy).
     * Phòng ảo không có booking: không có mã đăng ký/công ty để điền.
     */
    public function fillMissingOwnerLinks(): void
    {
        $blank = static fn ($value): bool => $value === null || trim((string) $value) === '' || (string) $value === '0';
        $rooms = [];
        $room = function ($id) use (&$rooms) {
            $key = (string) $id;
            return $rooms[$key] ??= BookingRoom::with('booking:id,company_id')->find($key);
        };
        $primaryGuestId = static fn (BookingRoom $bookingRoom) => $bookingRoom->guests()
            ->orderByDesc('is_primary')->orderBy('id')->value('guest_id');
        $companyOf = static fn ($bookingId) => $bookingId ? Booking::whereKey($bookingId)->value('company_id') : null;

        // Mã đăng ký / khách gốc chỉ bổ sung cho bill đang ở phòng (đúng phạm vi dòng 459). Bill đang ở Master
        // giữ nguyên theo quy tắc legacy (vd charge noshow: RegisterId1 = NULL, RegisterID2 = mã BK).
        $isRoomOwned = !$blank($this->RentalRoomId2);
        if ($isRoomOwned && !$blank($this->RentalRoomId1) && ($origin = $room($this->RentalRoomId1))) {
            if ($blank($this->RegisterId1) && $origin->booking_id) $this->RegisterId1 = $origin->booking_id;
            if ($blank($this->CustomerId1)) $this->CustomerId1 = $primaryGuestId($origin) ?: $this->CustomerId1;
        }
        if ($blank($this->CompanyId1) && !$blank($this->RegisterId1)) {
            $this->CompanyId1 = $companyOf($this->RegisterId1) ?: $this->CompanyId1;
        }

        if (!$blank($this->RentalRoomId2) && ($current = $room($this->RentalRoomId2))) {
            if ($blank($this->RegisterID2) && $current->booking_id) $this->RegisterID2 = $current->booking_id;
            if ($blank($this->CustomerId2)) $this->CustomerId2 = $primaryGuestId($current) ?: $this->CustomerId2;
        }
        if ($blank($this->CompanyId2) && !$blank($this->RegisterID2)) {
            $this->CompanyId2 = $companyOf($this->RegisterID2) ?: $this->CompanyId2;
        }
    }

    public function employeeOperator()
    {
        return $this->belongsTo(User::class, 'employee_code', 'employee_code');
    }

    public function usernameOperator()
    {
        return $this->belongsTo(User::class, 'Username', 'username');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function hotelService()
    {
        return $this->belongsTo(HotelService::class, 'ServiceId', 'code');
    }

    public function salesInvoice()
    {
        return $this->belongsTo(SalesInvoice::class, 'InvoiceId', 'id');
    }

    /**
     * Bỏ qua bill RM "bổ sung tiền phòng" khi cần tìm bill tiền phòng chuẩn của một ngày.
     */
    public function scopeExcludeSupplementalRoomCharge($query)
    {
        return $query->whereNotExists(fn ($sub) => self::supplementalRoomChargeConstraint($sub));
    }

    public function scopeOnlySupplementalRoomCharge($query)
    {
        return $query->whereExists(fn ($sub) => self::supplementalRoomChargeConstraint($sub));
    }

    /**
     * Bill bổ sung tiền phòng: room_night_bills.is_room_night = 0 trên phòng không phải Day Use.
     * Tiền phòng Day Use cũng có thể is_room_night = 0 (IsRoomNightRoomDayUse = 0) nên phải loại trừ.
     */
    private static function supplementalRoomChargeConstraint($sub): void
    {
        $sub->selectRaw('1')
            ->from('room_night_bills')
            ->join('booking_rooms', 'booking_rooms.id', '=', 'service_bills.RentalRoomId1')
            ->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
            ->whereColumn('room_night_bills.bill_id', 'service_bills.Ma')
            ->where('room_night_bills.is_room_night', 0)
            ->where(fn ($q) => $q->whereNull('booking_rooms.is_day_use')->orWhere('booking_rooms.is_day_use', 0))
            ->where(fn ($q) => $q->whereNull('bookings.is_day_use')->orWhere('bookings.is_day_use', 0))
            ->whereRaw('DATE(booking_rooms.arrival_date) <> DATE(booking_rooms.departure_date)');
    }
}
