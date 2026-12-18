<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bổ sung các tham số cấu hình hotel_configs còn thiếu phục vụ nhóm báo cáo TC_BC_LT_07
 * (dự đoán bán phòng, ăn sáng, giá phòng bình quân, khóa phòng OOO).
 *
 * Chỉ chèn khi thiếu (so khớp không phân biệt hoa/thường); tuyệt đối không ghi đè
 * giá trị đã được chi nhánh cấu hình. Chỉ chạy trên connection đích DB::connection().
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getSchemaBuilder();

        if (! $schema->hasTable('hotel_configs')) {
            return;
        }

        $candidates = [];
        if ($schema->hasTable('system_date_rolls')) {
            $candidates[] = $db->table('system_date_rolls')->selectRaw('MIN(DATE(system_date)) AS d')->value('d');
        }
        if ($schema->hasTable('night_audit_room_sales_forecast_snapshots')) {
            $candidates[] = $db->table('night_audit_room_sales_forecast_snapshots')->selectRaw('MIN(snapshot_date) AS d')->value('d');
        }
        if ($schema->hasTable('booking_rooms')) {
            $candidates[] = $db->table('booking_rooms')->whereNull('deleted_at')->selectRaw('MIN(DATE(arrival_date)) AS d')->value('d');
        }
        $candidates = array_values(array_filter(array_map(
            static fn ($v) => is_string($v) && trim($v) !== '' ? substr(trim($v), 0, 10) : null,
            $candidates
        )));
        sort($candidates, SORT_STRING);
        $operationDate = $candidates[0] ?? now()->format('Y-m-d');

        $breakfastAdultRate = $schema->hasTable('hotel_settings')
            ? $db->table('hotel_settings')->orderBy('id')->value('breakfast_adult_rate')
            : null;
        $breakfastRateLon = (string) (int) round((float) ($breakfastAdultRate ?? 0));

        $defaults = [
            'Revenue' => ['RM', 'Mã dịch vụ tính vào doanh thu phòng trong báo cáo (legacy SP1600.Revenue).'],
            'RevenueER' => ['CN', 'Mã dịch vụ tính vào doanh thu extra rollaway / phụ thu phòng trong báo cáo (legacy SP1600.RevenueER).'],
            'AverageRoomRateIncludedOthersRoomRevenue' => ['1', 'Giá phòng bình quân có bao gồm doanh thu phòng khác hay không (1=Có, 0=Không).'],
            'IsRoomNightRoomDayUse' => ['0', 'Có tính đêm phòng (room night) cho phòng Day Use hay không (1=Có, 0=Không).'],
            'ServiceBreakfastReport' => ['AL,BD,BE,BU', 'Danh sách mã dịch vụ ăn sáng dùng cho báo cáo dự báo và ăn sáng (phân cách dấu phẩy).'],
            'IncludeDayUseInRoomRevenue' => ['1', 'Có cộng doanh thu phòng Day Use vào doanh thu phòng trong báo cáo hay không (1=Có, 0=Không).'],
            'operationdate' => [$operationDate, 'Ngày bắt đầu vận hành hệ thống (Y-m-d) dùng cho báo cáo.'],
            'BreakfastRateLon' => [$breakfastRateLon, 'Đơn giá ăn sáng người lớn mặc định dùng cho báo cáo.'],
            'BreakfastRateChild' => ['0', 'Đơn giá ăn sáng trẻ em mặc định dùng cho báo cáo.'],
            'FrmOOO_DefineLockByTime' => ['23:59', 'Mốc giờ (HH:mm) xác định phòng khóa OOO còn được tính cho ngày kết thúc khóa.'],
        ];

        $now = now();

        foreach ($defaults as $name => [$value, $description]) {
            $exists = $db->table('hotel_configs')
                ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                ->exists();

            if ($exists) {
                continue;
            }

            $db->table('hotel_configs')->insert([
                'name' => $name,
                'value' => $value,
                'description' => $description,
                'is_visible' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Không xóa các khóa hotel_configs khi rollback vì đây là cấu hình vận hành
        // có thể đã tồn tại trước đó hoặc được người dùng/chi nhánh chỉnh sửa.
    }
};
