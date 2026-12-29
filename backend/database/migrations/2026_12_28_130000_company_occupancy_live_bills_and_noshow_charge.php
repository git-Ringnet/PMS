<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Option 1 (Single Source of Truth for long-term accuracy):
 *  - Keep night_audit_company_occupancy_daily_snapshots as the locked denominator
 *    (room_available, avg_include_other) for past dates (< SystemDate).
 *  - Always read revenue and room-nights for rpt_company_occupancy (630) and
 *    rpt_company_occupancy_detail (631) directly from active service_bills
 *    (Edit = 0, Status <> 3) + room_night_bills, so post-audit bill edits
 *    (e.g., GAL42 Ma=375) are always reflected immediately without drifting
 *    from the ledger or relying on recompute triggers.
 *  - Unposted forecast rows from booking_rooms remain strictly scoped to
 *    cal.activity_date >= v_system_date.
 *  - Include No-Show-with-charge bills (b.status = 4, br.status = 4, or
 *    registration_status_id = 25 / Noshow with Penalty) in revenue while
 *    excluding them from RoomNight/GuestNight (br.status <> 4 in is_night).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $oldLiveBillsFilter = <<<'SQL'
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status <> 3
                   AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
SQL;
        $newLiveBillsFilter = <<<'SQL'
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status <> 3
                   AND (
                       COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
                       OR COALESCE(b.status, 0) = 4
                       OR COALESCE(br.status, 0) = 4
                       OR COALESCE(b.registration_status_id, 0) = 25
                   )
                   AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
SQL;

        $oldLiveBillsSelect = '                       b.id AS booking_id, b.status AS booking_status, br.id AS booking_room_id, br.room_class_id, r.area,';
        $newLiveBillsSelect = '                       b.id AS booking_id, b.status AS booking_status, br.id AS booking_room_id, br.status AS room_status, br.room_class_id, r.area,';

        $oldIsNight = '                       CASE WHEN t.is_room = 1 AND COALESCE(t.booking_status, 0) <> 4 AND (';
        $newIsNight = '                       CASE WHEN t.is_room = 1 AND COALESCE(t.booking_status, 0) <> 4 AND COALESCE(t.room_status, 0) <> 4 AND (';

        $oldCoSnapWhere = "      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date\n     WHERE s.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))";
        $newCoSnapWhere = "      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date\n     WHERE 1 = 0 AND s.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))";

        $oldCoLiveCal = "        INSERT INTO tmp_co_live_cal\n        SELECT activity_date FROM tmp_company_occ_calendar WHERE has_snapshot = 0;";
        $newCoLiveCal = "        INSERT INTO tmp_co_live_cal\n        SELECT activity_date FROM tmp_company_occ_calendar;";

        $oldDetailSnapWhere = "      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date\n     WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)";
        $newDetailSnapWhere = "      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date\n     WHERE 1 = 0 AND (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)";

        $oldDetailLiveCal = "        INSERT INTO tmp_co_live_cal\n        SELECT activity_date FROM tmp_co_detail_cal WHERE has_snapshot = 0;";
        $newDetailLiveCal = "        INSERT INTO tmp_co_live_cal\n        SELECT activity_date FROM tmp_co_detail_cal;";

        return [
            'rpt_company_occupancy' => [
                [$oldCoSnapWhere, $newCoSnapWhere],
                [$oldCoLiveCal, $newCoLiveCal],
                [$oldLiveBillsSelect, $newLiveBillsSelect],
                [$oldLiveBillsFilter, $newLiveBillsFilter],
                [$oldIsNight, $newIsNight],
            ],
            'rpt_company_occupancy_detail' => [
                [$oldDetailSnapWhere, $newDetailSnapWhere],
                [$oldDetailLiveCal, $newDetailLiveCal],
                [$oldLiveBillsSelect, $newLiveBillsSelect],
                [$oldLiveBillsFilter, $newLiveBillsFilter],
                [$oldIsNight, $newIsNight],
            ],
        ];
    }
};
