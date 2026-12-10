<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoomRateDailyMapping extends Model
{
    use HasFactory;

    protected $table = 'room_rate_daily_mappings';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'RateCode',
        'Date',
        'Code',
        'Period',
    ];

    protected $casts = [
        'Date' => 'date:Y-m-d',
        // Task 526 (note 4/12): bảng giá đã chụp của ngày này (trống = theo giá hiện tại của loại giá).
        'Period' => 'array',
    ];

    protected function setKeysForSaveQuery($query)
    {
        $query->where('RateCode', '=', $this->getAttribute('RateCode'))
              ->where('Date', '=', $this->getAttribute('Date'));
        return $query;
    }

    public function rateCodeModel()
    {
        return $this->belongsTo(RoomRateCode::class, 'RateCode', 'Ma');
    }

    public function ratePlan()
    {
        // Custom relation since it's a composite key on rate_plans
        // Usually we fetch plans using RateCode and Code.
        // We can just rely on the controller logic to join or fetch.
    }

    /**
     * Task 526 (note 4/12): bảng giá áp dụng cho ngày này: giá đã chụp (ngày trước lần điều chỉnh giá)
     * nếu có, không thì giá hiện tại của loại giá.
     */
    public function effectivePeriod($plan): ?array
    {
        $period = $this->Period ?? ($plan?->Period ?? null);
        if (is_string($period)) {
            $period = json_decode($period, true);
        }

        return is_array($period) ? $period : null;
    }
}
