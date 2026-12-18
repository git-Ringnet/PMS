<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Dự đoán bán phòng / Công suất công ty / Chi tiết công suất công ty:
 * phòng Day Use đã post tiền phòng cho hôm nay vẫn bị cộng thêm tiền phòng dự kiến (tính 2 lần).
 *
 * Bill RM của phòng Day Use có thể lưu room_night_bills.is_room_night = 0 (cấu hình IsRoomNightRoomDayUse = 0),
 * nên điều kiện "đã post RM trong ngày" (chỉ nhận bill có is_room_night = 1) không nhận ra phòng đó đã post.
 * Phòng Day Use có bill RM trong ngày thì coi là đã post tiền phòng, như ServiceBill::supplementalRoomChargeConstraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $companyOccupancy = [[
            "MAX(CASE WHEN service_code = 'RM' AND COALESCE(is_room_night, 1) = 1 THEN 1 ELSE 0 END) AS has_rm,",
            "MAX(CASE WHEN service_code = 'RM' AND (COALESCE(is_room_night, 1) = 1\n"
            ."                    OR EXISTS (SELECT 1 FROM booking_rooms brd WHERE brd.id = tmp_co_live_bills.booking_room_id AND COALESCE(brd.is_day_use, 0) = 1))\n"
            ."                   THEN 1 ELSE 0 END) AS has_rm,",
        ]];

        return [
            'rpt_room_forecast' => [[
                "MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 1) = 1 THEN 1 ELSE 0 END) AS has_rm,",
                "MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND (COALESCE(rnb0.is_room_night, 1) = 1\n"
                ."            OR EXISTS (SELECT 1 FROM booking_rooms brd\n"
                ."                        WHERE brd.id = COALESCE(NULLIF(TRIM(sb0.RentalRoomId2), ''), NULLIF(TRIM(sb0.RentalRoomId1), ''))\n"
                ."                          AND COALESCE(brd.is_day_use, 0) = 1))\n"
                ."            THEN 1 ELSE 0 END) AS has_rm,",
            ]],
            'rpt_company_occupancy' => $companyOccupancy,
            'rpt_company_occupancy_detail' => $companyOccupancy,
        ];
    }
};
