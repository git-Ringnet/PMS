<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Công suất công ty / Chi tiết công suất công ty: số khách (SL Khách, Đêm khách) chỉ tính người lớn (khách xác nhận
 * 18/12). Trẻ em (gồm trẻ em + em bé) để riêng cột ChildQty / ChildNight trong dữ liệu, chưa hiện trên mẫu; khi
 * cần thì thêm {{row.ChildNight}} / {{row.ChildQty}} trong thiết kế báo cáo.
 * Trước đây SL Khách = người lớn + trẻ em + em bé, Đêm khách = người lớn + trẻ em -> 2 báo cáo lệch số khách.
 * Số chụp thêm cột người lớn / trẻ em riêng (cột cũ giữ nguyên) và tính lại cho các ngày đã chụp.
 * Chỉ sửa 2 báo cáo này; không sinh lại rpt_company_occupancy_items (Doanh thu theo người bán).
 */
return new class extends Migration
{
    private const TABLE = 'night_audit_company_occupancy_snapshots';

    private const COLUMNS = ['adult_qty', 'child_qty', 'adult_night', 'child_night'];

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, 'adult_night')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unsignedInteger('adult_qty')->default(0)->after('guest_night');
                $table->unsignedInteger('child_qty')->default(0)->after('adult_qty');
                $table->unsignedInteger('adult_night')->default(0)->after('child_qty');
                $table->unsignedInteger('child_night')->default(0)->after('adult_night');
            });
            $this->backfill();
        }

        $this->patch(false);
    }

    public function down(): void
    {
        $this->patch(true);

        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'adult_night')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn(self::COLUMNS);
            });
        }
    }

    /**
     * Ngày đã chụp: tách người lớn / trẻ em theo đúng các bill tiền phòng của ngày đó (như NightAuditSnapshotService),
     * em bé lấy theo phòng. Giữ tổng cũ: người lớn không vượt số đã chụp, phần còn lại là trẻ em.
     */
    private function backfill(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('UPDATE '.self::TABLE.' SET adult_night = guest_night, adult_qty = guest_qty, child_night = 0, child_qty = 0');

        $range = DB::table(self::TABLE)->selectRaw('MIN(snapshot_date) AS f, MAX(snapshot_date) AS t')->first();
        if (! $range || $range->f === null) {
            return;
        }

        DB::statement(<<<'SQL'
UPDATE night_audit_company_occupancy_snapshots s
INNER JOIN (
    SELECT n.id,
           SUM(n.adult) AS adult_night, SUM(n.baby) AS baby_night,
           SUM(n.room_adult) AS adult_qty, SUM(n.room_child) AS child_qty
      FROM (
        SELECT s1.id, br.id AS booking_room_id,
               SUM(COALESCE(rnb.adult, br.adults, 0)) AS adult,
               SUM(COALESCE(br.babies, 0)) AS baby,
               MAX(COALESCE(br.adults, 0)) AS room_adult,
               MAX(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS room_child
          FROM night_audit_company_occupancy_snapshots s1
          LEFT JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s1.snapshot_date
          INNER JOIN service_bills sb ON sb.Date >= ? AND sb.Date < DATE_ADD(?, INTERVAL 1 DAY)
                AND DATE(sb.Date) = s1.snapshot_date AND sb.Edit = 0 AND sb.Status <> 3
          LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
          LEFT JOIN booking_rooms br ON br.id = COALESCE(sb.RentalRoomId2, sb.RentalRoomId1)
         WHERE COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1) = s1.booking_id
           AND UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) <> 'FB'
           AND UPPER(TRIM(COALESCE(sb.ServiceId, ''))) <> 'EB'
           AND FIND_IN_SET(UPPER(TRIM(COALESCE(sb.ServiceId, ''))), REPLACE(COALESCE(NULLIF(d.revenue_service_codes, ''), 'RM'), ' ', '')) > 0
           AND FIND_IN_SET(UPPER(TRIM(COALESCE(sb.ServiceId, ''))), REPLACE(COALESCE(NULLIF(d.revenue_er_service_codes, ''), 'ER'), ' ', '')) = 0
           AND (rnb.is_room_night IS NULL OR rnb.is_room_night = 1)
         GROUP BY s1.id, br.id
      ) n
     GROUP BY n.id
) g ON g.id = s.id
   SET s.adult_night = LEAST(g.adult_night, s.guest_night),
       s.child_night = s.guest_night - LEAST(g.adult_night, s.guest_night) + g.baby_night,
       s.adult_qty = LEAST(g.adult_qty, s.guest_qty),
       s.child_qty = s.guest_qty - LEAST(g.adult_qty, s.guest_qty)
SQL, [$range->f, $range->t]);
    }

    private function patch(bool $rollback): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        // Phần dùng chung cho cả 2 thủ tục: số chụp + hôm nay / tương lai tách người lớn / trẻ em
        $shared = [
            [
                "               s0.room_qty, s0.guest_qty, s0.room_night, s0.guest_night, s0.foc_room_nights, s0.hu_room_nights,\n",
                "               s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,\n"
                ."               s0.foc_room_nights, s0.hu_room_nights,\n",
            ],
            [
                "                   COALESCE(rnb.adult, br.adults, 0) + COALESCE(rnb.child, br.children_qty, 0) AS guests,\n"
                ."                   COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,\n",
                "                   COALESCE(rnb.adult, br.adults, 0) AS guests,\n"
                ."                   COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,\n"
                ."                   COALESCE(br.adults, 0) AS room_guests,\n"
                ."                   COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,\n",
            ],
            [
                "                   COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests,\n"
                ."                   COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,\n",
                "                   COALESCE(br.adults, 0) AS guests,\n"
                ."                   COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,\n"
                ."                   COALESCE(br.adults, 0) AS room_guests,\n"
                ."                   COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,\n",
            ],
            [
                '            room_night INT, guest_night INT, room_guests INT, foc INT, hu INT,',
                '            room_night INT, guest_night INT, room_guests INT, child_night INT, room_child_guests INT, foc INT, hu INT,',
            ],
            [
                "               y.is_night, y.is_night * y.guests, y.room_guests,\n",
                "               y.is_night, y.is_night * y.guests, y.room_guests, y.is_night * y.child_guests, y.room_child_guests,\n",
            ],
            [
                "               e.rm_part, e.rm_part * e.guests, e.room_guests,\n",
                "               e.rm_part, e.rm_part * e.guests, e.room_guests, e.rm_part * e.child_guests, e.room_child_guests,\n",
            ],
        ];

        (new ReportProcedurePatch)->apply([
            'rpt_company_occupancy' => [...$shared,
                [
                    "TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4), RoomAvailable INT, AvgIncludeOther TINYINT\n",
                    "TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4), RoomAvailable INT, AvgIncludeOther TINYINT, ChildQty INT, ChildNight INT\n",
                ],
                [
                    "           s.original_total,\n           d.room_available, d.average_room_rate_include_other_revenue\n",
                    "           s.original_total,\n           d.room_available, d.average_room_rate_include_other_revenue, s.child_qty, s.child_night\n",
                ],
                [
                    "x.original, cal.room_available, cal.avg_include_other\n",
                    "x.original, cal.room_available, cal.avg_include_other, CASE WHEN x.room_night > 0 THEN x.room_child_guests ELSE 0 END, x.child_night\n",
                ],
                [
                    "MAX(room_guests) AS room_guests,\n",
                    "MAX(room_guests) AS room_guests, MAX(room_child_guests) AS room_child_guests, SUM(child_night) AS child_night,\n",
                ],
                [
                    "    SELECT BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate,\n"
                    ."           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,\n",
                    "    SELECT BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate,\n"
                    ."           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,\n",
                ],
                [
                    "    SELECT CompanyCode, CompanyName, GroupHeaderId, GroupHeader,\n"
                    ."           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,\n",
                    "    SELECT CompanyCode, CompanyName, GroupHeaderId, GroupHeader,\n"
                    ."           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,\n",
                ],
                [
                    "           GuestQty, GuestNight,\n",
                    "           GuestQty, GuestNight, ChildQty, ChildNight,\n",
                ],
            ],
            'rpt_company_occupancy_detail' => [...$shared,
                [
                    "RoomType VARCHAR(500), Nationality VARCHAR(500)\n",
                    "RoomType VARCHAR(500), Nationality VARCHAR(500), ChildNight INT\n",
                ],
                [
                    "COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), 'VNM')\n",
                    "COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), 'VNM'), SUM(s.child_night)\n",
                ],
                [
                    "COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'), 'VNM'\n",
                    "COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'), 'VNM', SUM(x.child_night)\n",
                ],
                [
                    "SUM(room_night) AS room_night, SUM(guest_night) AS guest_night,\n",
                    "SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(child_night) AS child_night,\n",
                ],
                [
                    "MAX(d.RoomType) RoomType, MAX(d.Nationality) Nationality\n",
                    "MAX(d.RoomType) RoomType, MAX(d.Nationality) Nationality, SUM(d.ChildNight) ChildNight\n",
                ],
                [
                    "           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue\n",
                    "           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue,\n           ChildNight\n",
                ],
            ],
        ], $rollback);
    }
};
