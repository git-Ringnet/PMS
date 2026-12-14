<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * D302/D303 - Công suất công ty (bản snapshot Night Audit), phần ngày >= ngày hệ thống:
 * - Trạng thái đăng ký: bookings.registration_status_id lưu theo registration_statuses.booking_status_id
 *   (nối theo id làm booking Waiting/Cancelled vẫn bị tính); giữ fallback theo id cho dữ liệu cũ.
 * - Tính phòng Day Use (ngày đến = ngày đi) là 1 đêm phòng tại ngày đến.
 * - Loại booking_rooms đã xóa mềm.
 */
return new class extends Migration
{
    private const RS_JOIN_OLD = '      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id';

    private const RS_JOIN_NEW = "      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id\n"
        ."      LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id";

    private const DAY_USE = 'CASE WHEN br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 THEN 1 ELSE 0 END';

    private const LIVE_NIGHTS = 'DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, GREATEST(v_from, v_system_date)))';

    // DB còn procedure bản cũ (trước snapshot, thường do clone/import) đã được 2026_12_08_014500 vá
    // cùng các điểm này theo cấu trúc cũ -> chỉ áp patch cho bản snapshot.
    private const SNAPSHOT_MARKER = 'night_audit_company_occupancy_snapshots';

    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->applicablePatches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->applicablePatches(), true);
    }

    private function applicablePatches(): array
    {
        $patches = $this->patches();
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return $patches;
        }

        foreach (array_keys($patches) as $procedure) {
            $definition = $db->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`', [], false);
            if (! str_contains((string) ($definition->{'Create Procedure'} ?? ''), self::SNAPSHOT_MARKER)) {
                unset($patches[$procedure]);
            }
        }

        return $patches;
    }

    private function patches(): array
    {
        $nights = self::LIVE_NIGHTS;
        $nightsWithDayUse = '('.self::LIVE_NIGHTS.' + '.self::DAY_USE.')';

        return [
            'rpt_company_occupancy' => [
                [
                    'AND cal.activity_date >= br.arrival_date AND cal.activity_date < br.departure_date',
                    'AND br.arrival_date <= cal.activity_date AND (br.departure_date > cal.activity_date OR (br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 AND cal.activity_date = br.arrival_date))',
                ],
                [self::RS_JOIN_OLD, self::RS_JOIN_NEW],
                [
                    "     WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)\n       AND COALESCE(rs.is_availability, 1) = 1",
                    "     WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)\n       AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1",
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [
                    "           SUM($nights),\n",
                    "           SUM($nightsWithDayUse),\n",
                ],
                [
                    "           SUM((COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) * $nights),\n",
                    "           SUM((COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) * $nightsWithDayUse),\n",
                ],
                [
                    "           SUM(COALESCE(br.rate, 0) * $nights),\n",
                    "           SUM(COALESCE(br.rate, 0) * $nightsWithDayUse),\n",
                ],
                [
                    "0, 0, 0, 0, SUM(COALESCE(br.rate, 0) * $nights),",
                    "0, 0, 0, 0, SUM(COALESCE(br.rate, 0) * $nightsWithDayUse),",
                ],
                [self::RS_JOIN_OLD, self::RS_JOIN_NEW],
                [
                    "     WHERE v_to >= v_system_date AND br.arrival_date <= v_to AND br.departure_date > GREATEST(v_from, v_system_date)\n"
                    ."       AND b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100) AND COALESCE(rs.is_availability, 1) = 1",
                    "     WHERE v_to >= v_system_date AND br.arrival_date <= v_to\n"
                    ."       AND (br.departure_date > GREATEST(v_from, v_system_date) OR (br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 AND br.arrival_date >= GREATEST(v_from, v_system_date)))\n"
                    ."       AND b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100) AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1",
                ],
            ],
        ];
    }
};
