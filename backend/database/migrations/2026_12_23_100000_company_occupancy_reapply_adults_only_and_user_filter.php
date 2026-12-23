<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Công suất công ty / Chi tiết công suất công ty: áp lại 2 bản sửa ngày 18/12 bị migration
 * 2026_12_21_120000_fix_company_occupancy_and_salesperson_revenue tạo lại store đè mất:
 *  - 2026_12_18_100000: lọc người dùng ngày live giống ngày đã chốt
 *    (người bán, trống thì người tạo: COALESCE(NULLIF(sales_person, ''), created_by)).
 *  - 2026_12_18_110000: SL Khách / Đêm khách chỉ tính người lớn (khách xác nhận 18/12);
 *    trẻ em (trẻ em + em bé) để riêng cột ChildQty / ChildNight (Chi tiết: ChildNight).
 * Giữ nguyên các sửa của 21/12 (ngày quá khứ chưa chụp số, OOO, CheckoutDate, mã giá CP...).
 * Cột số chụp adult_* / child_* đã có từ migration 18/12, không thêm lại.
 * Chỉ sửa 2 báo cáo này; không sinh lại rpt_company_occupancy_items (Doanh thu theo người bán).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch())->apply($this->pending($this->patches(), false), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch())->apply($this->pending($this->patches(), true), true);
    }

    /**
     * Migration 2026_12_22_200000 (thothang) cũng áp lại 2 bản sửa 18/12. Nó chạy trước migration này,
     * nên store đã tách trẻ em (child_guests) thì bỏ qua khi migrate; khi rollback cũng không gỡ
     * nếu 22/12 đã chạy, để không đụng bản sửa của 22/12.
     */
    private function pending(array $patches, bool $rollback): array
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return [];
        }
        if ($rollback) {
            $ran22 = $db->table('migrations')
                ->where('migration', '2026_12_22_200000_fix_phase3_report_procedures_parity_and_safety')
                ->exists();

            return $ran22 ? [] : $patches;
        }

        return array_filter($patches, function (string $name) use ($db) {
            $sql = (string) ($db->selectOne('SHOW CREATE PROCEDURE `'.$name.'`', [], false)->{'Create Procedure'} ?? '');

            return ! str_contains($sql, 'child_guests');
        }, ARRAY_FILTER_USE_KEY);
    }

    private function patches(): array
    {
        $shared = [
            // Số chụp: số khách lấy người lớn, thêm trẻ em
            [
                's0.room_qty, s0.guest_qty, s0.room_night, s0.guest_night, s0.foc_room_nights, s0.hu_room_nights,',
                "s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,\n"
                    .'               s0.foc_room_nights, s0.hu_room_nights,',
            ],
            // Bill đã post: khách = người lớn trên bill đêm (chưa có thì người lớn của phòng); trẻ em + em bé để riêng
            [
                "COALESCE(rnb.adult, br.adults, 0) + COALESCE(rnb.child, br.children_qty, 0) AS guests,\n"
                    .'                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,',
                "COALESCE(rnb.adult, br.adults, 0) AS guests,\n"
                    ."                       COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,\n"
                    ."                       COALESCE(br.adults, 0) AS room_guests,\n"
                    .'                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,',
            ],
            // Tiền dự kiến: khách = người lớn của phòng; trẻ em + em bé để riêng
            [
                "COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests,\n"
                    .'                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,',
                "COALESCE(br.adults, 0) AS guests,\n"
                    ."                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,\n"
                    ."                       COALESCE(br.adults, 0) AS room_guests,\n"
                    .'                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,',
            ],
            [
                'room_night INT, guest_night INT, room_guests INT, foc INT, hu INT,',
                'room_night INT, guest_night INT, room_guests INT, child_night INT, room_child_guests INT, foc INT, hu INT,',
            ],
            [
                "y.is_night, y.is_night * y.guests, y.room_guests,\n",
                "y.is_night, y.is_night * y.guests, y.room_guests, y.is_night * y.child_guests, y.room_child_guests,\n",
            ],
            [
                "e.rm_part, e.rm_part * e.guests, e.room_guests,\n",
                "e.rm_part, e.rm_part * e.guests, e.room_guests, e.rm_part * e.child_guests, e.room_child_guests,\n",
            ],
            // Người dùng: người bán, trống thì người tạo (giống ngày đã chốt)
            [
                'OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)',
                "OR COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)",
            ],
        ];

        return [
            'rpt_company_occupancy' => array_merge($shared, [
                [
                    "RoomAvailable INT, AvgIncludeOther TINYINT\n",
                    "RoomAvailable INT, AvgIncludeOther TINYINT, ChildQty INT, ChildNight INT\n",
                ],
                [
                    "d.room_available, d.average_room_rate_include_other_revenue\n      FROM (",
                    "d.room_available, d.average_room_rate_include_other_revenue, s.child_qty, s.child_night\n      FROM (",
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
                    "AreaCodes, ActivityDate,\n           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,\n",
                    "AreaCodes, ActivityDate,\n           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,\n",
                ],
                [
                    "GroupHeaderId, GroupHeader,\n           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,\n",
                    "GroupHeaderId, GroupHeader,\n           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,\n",
                ],
                [
                    "GuestQty, GuestNight,\n",
                    "GuestQty, GuestNight, ChildQty, ChildNight,\n",
                ],
            ]),
            'rpt_company_occupancy_detail' => array_merge($shared, [
                [
                    "RoomType VARCHAR(500), Nationality VARCHAR(500)\n",
                    "RoomType VARCHAR(500), Nationality VARCHAR(500), ChildNight INT\n",
                ],
                [
                    "COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), '')\n",
                    "COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), ''), SUM(s.child_night)\n",
                ],
                [
                    "COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),\n                   ''\n",
                    "COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),\n                   '', SUM(x.child_night)\n",
                ],
                [
                    'SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(foc) AS foc, SUM(hu) AS hu,',
                    'SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(child_night) AS child_night, SUM(foc) AS foc, SUM(hu) AS hu,',
                ],
                [
                    "SUM(d.RoomNight) RoomNight, SUM(d.GuestNight) GuestNight,\n",
                    "SUM(d.RoomNight) RoomNight, SUM(d.GuestNight) GuestNight, SUM(d.ChildNight) ChildNight,\n",
                ],
                [
                    "ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue\n      FROM (",
                    "ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue,\n           ChildNight\n      FROM (",
                ],
            ]),
        ];
    }
};
