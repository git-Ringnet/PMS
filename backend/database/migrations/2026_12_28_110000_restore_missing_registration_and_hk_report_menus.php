<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P2 (2026-12-28): Bổ sung 14 vị trí menu còn thiếu theo DANH MỤC BÁO CÁO.xlsx:
 * - reservation (2): ROOM_TYPE_STATISTICS, ROOM_FORECAST
 * - housekeeping (12): ARRIVING_ROOMS, DEPARTING_ROOMS, INHOUSE_ROOMS, ROOM_MOVES,
 *   DAY_USE_ROOMS, COMPLIMENTARY_ROOMS, OOO_LOCK_HISTORY, OOS_LOCK_HISTORY,
 *   CHECKED_IN_GUESTS, CHECKED_OUT_GUESTS, NATIONALITY_STATISTICS, NO_SHOW_BY_DAY
 *
 * Metadata-only: giữ nguyên trạng thái kích hoạt, quyền, thứ tự và các vị trí menu khác.
 */
return new class extends Migration
{
    private const MAP = [
        'reservation' => [
            'ROOM_TYPE_STATISTICS',
            'ROOM_FORECAST',
        ],
        'housekeeping' => [
            'ARRIVING_ROOMS',
            'DEPARTING_ROOMS',
            'INHOUSE_ROOMS',
            'ROOM_MOVES',
            'DAY_USE_ROOMS',
            'COMPLIMENTARY_ROOMS',
            'OOO_LOCK_HISTORY',
            'OOS_LOCK_HISTORY',
            'CHECKED_IN_GUESTS',
            'CHECKED_OUT_GUESTS',
            'NATIONALITY_STATISTICS',
            'NO_SHOW_BY_DAY',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('report_definitions')) {
            return;
        }

        DB::transaction(function (): void {
            foreach (self::MAP as $location => $codes) {
                $reports = DB::table('report_definitions')
                    ->whereIn('code', $codes)
                    ->lockForUpdate()
                    ->get(['id', 'menu_locations']);

                foreach ($reports as $report) {
                    $locations = $report->menu_locations === null
                        ? []
                        : json_decode($report->menu_locations, true, 512, JSON_THROW_ON_ERROR);

                    if (! is_array($locations) || ! array_is_list($locations)) {
                        $locations = [];
                    }

                    if (in_array($location, $locations, true)) {
                        continue;
                    }

                    $locations[] = $location;
                    DB::table('report_definitions')
                        ->where('id', $report->id)
                        ->update([
                            'menu_locations' => json_encode($locations, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'updated_at' => now(),
                        ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Forward-only metadata migration: tránh xóa cấu hình menu người dùng đã gán trước đó.
    }
};
