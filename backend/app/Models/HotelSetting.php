<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HotelSetting extends Model
{
    /**
     * Dòng 561 (note 01/12): tiền tố mã đăng ký lấy đúng theo Cấu hình khách sạn.
     * Chỉ dùng mặc định "GAL" khi khách sạn chưa có cấu hình nào; đã có cấu hình mà để trống/xóa tiền tố
     * thì mã đăng ký không có tiền tố (không quay về GAL).
     */
    /**
     * Dòng 561: xóa tiền tố thì lưu chuỗi rỗng (không phải NULL) để các báo cáo SQL ghép mã đăng ký
     * (CONCAT / COALESCE(..., 'GAL')) cũng không quay về tiền tố mặc định.
     */
    public function setPrefixBookingIdAttribute($value): void
    {
        $this->attributes['prefix_booking_id'] = trim((string) $value);
    }

    public static function bookingCodePrefix(): string
    {
        // Mỗi đăng ký trong danh sách đều gọi hàm này: chỉ đọc DB một lần cho mỗi request và mỗi chi nhánh.
        $attributes = request()->attributes;
        $key = static::prefixCacheKey();

        if (!$attributes->has($key)) {
            $setting = static::query()->first();
            $attributes->set($key, $setting ? strtoupper(trim((string) $setting->prefix_booking_id)) : 'GAL');
        }

        return $attributes->get($key);
    }

    protected static function booted(): void
    {
        $forget = fn () => request()->attributes->remove(static::prefixCacheKey());
        static::saved($forget);
        static::deleted($forget);
    }

    private static function prefixCacheKey(): string
    {
        return '_booking_code_prefix.' . (new static)->getConnection()->getName();
    }

    use HasFactory;

    protected $fillable = [
        'first_name',
        'hotel_name',
        'hotel_name1',
        'address',
        'address1',
        'phone',
        'fax',
        'email',
        'website',
        'account',
        'bank_code',
        'bank',
        'tax_code',
        'account_name',
        'serial',
        'invoice_number',
        'invoice_number_length',
        'form_no',
        'logo',
        'invoice_address',
        'breakfast_adult_rate',
        'breakfast_child_rate',
        'extra_bed_rate',
        'room_number',
        'division',
        'currency',
        'prefix_booking_id',
        'channel_manager',
        'facebook',
        'hotel_link',
        'pos_serial',
        'pos_invoice_number',
        'pos_invoice_number_length',
        'pos_invoice_form_no',
        'pos_invoice_symbol',
        'logo_url',
        'qr_code_url',
        'is_night_audit_running',
    ];

    protected $casts = [
        'invoice_number_length' => 'integer',
        'breakfast_adult_rate' => 'decimal:2',
        'breakfast_child_rate' => 'decimal:2',
        'extra_bed_rate' => 'decimal:2',
        'room_number' => 'integer',
        'pos_invoice_number_length' => 'integer',
        'is_night_audit_running' => 'boolean',
    ];
}
