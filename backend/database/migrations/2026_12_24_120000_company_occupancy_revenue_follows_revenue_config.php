<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Doanh thu Báo cáo công suất công ty / Chi tiết công suất công ty khớp Báo cáo dự đoán bán phòng và hệ thống cũ
 * (sp_055, sp_078, sp_023 trên cùng dữ liệu cho ra cùng một số):
 * - Doanh thu phòng = các dịch vụ khai báo trong thông số Revenue. Trước đây luôn cộng thêm EB và các mã RevenueER,
 *   dịch vụ dự kiến có trong Revenue thì lại nằm ở cột Khác. Dịch vụ không có trong Revenue nằm ở cột Khác / F&B.
 * - Bill tiền phòng đã chuyển sang phòng khác vẫn thuộc phòng / công ty gốc. Trước đây tính cho công ty nhận, và từ ngày hệ
 *   thống trở đi phòng gốc bị cộng thêm tiền dự kiến lần nữa.
 * - Có tính tiền phòng đã thu của khách không đến (tình trạng đăng ký is_availability = 0), không tính đêm phòng, khách, ADR.
 * - Ngày cũ tính từ bill như Dự đoán bán phòng. Bảng chụp lúc Sang ngày xếp doanh thu theo thông số của ngày đó nên đổi
 *   thông số hoặc sửa bill là lệch; chỉ còn lấy Phòng có thể bán từ bảng chụp.
 * - Tiền phòng dự kiến: không tính phòng theo giờ đã trả, mã giá FOC / HU bằng 0, dịch vụ chỉ tính khi chưa có bill và giờ post.
 * - Giá TB theo AverageRoomRateIncludedOthersRoomRevenue: 1 = doanh thu phòng, 0 = tiền phòng; không cộng cột Khác.
 * - Bỏ chọn "bao gồm ăn sáng": phần dự kiến trừ tiền ăn sáng như Dự đoán bán phòng (trước đây không trừ).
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
        return [
            'rpt_company_occupancy' => [
                [$this->summarySnapshotRows(), $this->snapshotNote()],
                [
                    'SELECT v_date, d.room_available, d.average_room_rate_include_other_revenue, 1',
                    'SELECT v_date, d.room_available, v_avg_include_other, 1',
                ],
                [
                    'SELECT activity_date FROM tmp_company_occ_calendar WHERE has_snapshot = 0;',
                    'SELECT activity_date FROM tmp_company_occ_calendar;',
                ],
                ...$this->livePatches(' - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN y.breakfast ELSE 0 END', '(e.rm_price - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN e.bf_amt ELSE 0 END)'),
                ...$this->unpostedBreakfastPatches(),
                [
                    "x.extra_bed, x.extra_rollaway, x.fb, x.other,\n                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,",
                    "x.extra_bed, x.extra_rollaway, x.fb, x.other,\n                   x.rm_by_date,",
                ],
                [
                    '(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + CASE WHEN AvgIncludeOther = 1 THEN OtherRevenue ELSE 0 END)',
                    '(CASE WHEN AvgIncludeOther = 1 THEN RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue ELSE TotalByDate END)',
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [$this->detailSnapshotRows(), $this->snapshotNote()],
                [
                    "DECLARE v_date DATE DEFAULT NULL;\n    DECLARE v_has_snap INT DEFAULT 0;\n    DECLARE v_prefix",
                    "DECLARE v_date DATE DEFAULT NULL;\n    DECLARE v_prefix",
                ],
                [
                    'tmp_co_detail_cal (activity_date DATE PRIMARY KEY, has_snapshot TINYINT NOT NULL DEFAULT 0);',
                    'tmp_co_detail_cal (activity_date DATE PRIMARY KEY);',
                ],
                [<<<'SQL'
        SET v_has_snap = 0;
        IF v_date < v_system_date THEN
            SELECT COUNT(*) INTO v_has_snap
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date;
        END IF;
        INSERT INTO tmp_co_detail_cal (activity_date, has_snapshot) VALUES (v_date, IF(v_has_snap > 0, 1, 0));
SQL, '        INSERT INTO tmp_co_detail_cal (activity_date) VALUES (v_date);'],
                [
                    'SELECT activity_date FROM tmp_co_detail_cal WHERE has_snapshot = 0;',
                    'SELECT activity_date FROM tmp_co_detail_cal;',
                ],
                ...$this->livePatches('', 'e.rm_price'),
                ['SUM(x.room_revenue), SUM(x.original),', 'SUM(x.rm_by_date), SUM(x.original),'],
            ],
        ];
    }

    /** Phần tính từ bill và tiền dự kiến, giống nhau ở 2 store. */
    private function livePatches(string $postedBreakfast, string $unpostedRoomPrice): array
    {
        $ebInRevenue = "FIND_IN_SET('EB', v_live_rev_codes) > 0";
        $inRevenue = 'FIND_IN_SET(s.code, v_live_rev_codes) > 0';
        $notInRevenue = 'FIND_IN_SET(s.code, v_live_rev_codes) = 0';

        // Bill đã chuyển phòng: tính cho phòng gốc (RentalRoomId1) như func_054 cũ và rpt_room_forecast.
        $id = fn (string $column): string => "NULLIF(NULLIF(TRIM(COALESCE($column, '')), ''), '0')";
        $originRoom = fn (string $alias, string $glue, string $tail): array => [
            $id($alias.'.RentalRoomId2').$glue.$id($alias.'.RentalRoomId1').$tail,
            $id($alias.'.RentalRoomId1').$glue.$id($alias.'.RentalRoomId2').$tail,
        ];

        return [
            $originRoom('sb', ",\n                      ", ''),
            $originRoom('sb2', ', ', ') = tmp_co_live_bills.booking_room_id'),
            $originRoom('sb2', ', ', ') = t.booking_room_id'),
            [
                "CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) = 0 AND FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_room,",
                'CASE WHEN FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_rev,',
            ],
            [
                "COALESCE(sb.Amount, 0) AS amount,\n                       CASE WHEN rnb.bill_id",
                "COALESCE(sb.Amount, 0) AS amount,\n                       CASE WHEN COALESCE(b.status, 0) <> 4 AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1 THEN 1 ELSE 0 END AS is_available,\n                       CASE WHEN rnb.bill_id",
            ],
            [
                "AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)\n                   AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1\n",
                "AND b.id IS NOT NULL AND b.deleted_at IS NULL AND COALESCE(b.status, 0) <> 3\n",
            ],
            [
                "other DECIMAL(18,4), original DECIMAL(18,4)\n            );",
                "other DECIMAL(18,4), original DECIMAL(18,4), rm_by_date DECIMAL(18,4)\n            );",
            ],
            [<<<'SQL'
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
SQL, <<<SQL
                   CASE WHEN y.is_rev = 1 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.is_rev = 1 AND y.service_code = 'RM' THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.is_rev = 1 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.is_rev = 1 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.is_rev = 0 AND y.is_available = 1 AND y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.is_rev = 0 AND y.is_available = 1 AND y.department <> 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.service_code = 'RM' AND y.is_available = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END,
                   CASE WHEN y.service_code = 'RM' AND y.is_available = 1 THEN y.amount{$postedBreakfast} ELSE 0 END
SQL],
            [
                "CASE WHEN t.is_room = 1 AND (\n",
                "CASE WHEN t.service_code = 'RM' AND t.is_available = 1 AND (\n",
            ],
            [<<<'SQL'
                   e.rm_part * e.rm_price, e.rm_part * e.bf_amt,
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   e.rm_part * e.rm_price
SQL, <<<SQL
                   e.rm_part * e.rm_price + e.rev_amt, e.rm_part * e.bf_amt,
                   CASE WHEN {$ebInRevenue} THEN e.eb_part * e.eb_price ELSE 0 END, e.er_amt, e.fb_amt,
                   e.oth_amt + CASE WHEN {$ebInRevenue} THEN 0 ELSE e.eb_part * e.eb_price END,
                   e.rm_part * e.rm_price, e.rm_part * {$unpostedRoomPrice}
SQL],
            [
                'COALESCE(ps.er_amt, 0) AS er_amt, COALESCE(ps.fb_amt, 0) AS fb_amt,',
                "COALESCE(ps.rev_amt, 0) AS rev_amt, COALESCE(ps.er_amt, 0) AS er_amt,\n                       COALESCE(ps.fb_amt, 0) AS fb_amt,",
            ],
            [<<<'SQL'
                           SUM(CASE WHEN s.is_posted = 0 AND s.code <> 'EB' AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department <> 'FB' AND s.code NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS oth_amt
SQL, <<<SQL
                           SUM(CASE WHEN s.code NOT IN ('RM', 'EB') AND {$inRevenue} AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS rev_amt,
                           SUM(CASE WHEN s.code NOT IN ('RM', 'EB') AND {$inRevenue} AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                           SUM(CASE WHEN s.code NOT IN ('RM', 'EB') AND {$notInRevenue} AND s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                           SUM(CASE WHEN s.code NOT IN ('RM', 'BF', 'EB') AND {$notInRevenue} AND s.department <> 'FB' THEN s.amount ELSE 0 END) AS oth_amt
SQL],
            // Phòng theo giờ đã trả thì không còn tiền phòng dự kiến (func_054 chỉ lấy phòng trạng thái 0, 1).
            [
                'CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,',
                'CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.status = 2 AND br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)) THEN 1 ELSE 0 END AS rm_part,',
            ],
            [
                "COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END) AS rm_price,",
                "CASE WHEN UPPER(TRIM(COALESCE(br.rate_code, ''))) LIKE 'FOC%' OR UPPER(TRIM(COALESCE(br.rate_code, ''))) LIKE 'HU%' THEN 0 ELSE COALESCE(ps.rm_amt, br.rate, 0) END AS rm_price,",
            ],
            // "Chưa post" cùng một định nghĩa với rpt_room_forecast: chưa có bill và chưa có giờ post.
            [
                "AS svc_date,\n                               COALESCE(brs.is_posted, 0) AS is_posted,\n                               CONVERT(",
                "AS svc_date,\n                               CONVERT(",
            ],
            [
                "AND (COALESCE(brs.is_posted, 0) = 0 OR UPPER(TRIM(COALESCE(brs.service_code, ''))) IN ('RM', 'BF', 'EB'))",
                'AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL',
            ],
            [
                "SUM(other) AS other, SUM(original) AS original\n                  FROM tmp_co_live\n",
                "SUM(other) AS other, SUM(original) AS original, SUM(rm_by_date) AS rm_by_date\n                  FROM tmp_co_live\n",
            ],
        ];
    }

    /** Tiền ăn sáng của đêm chưa post: số người x đơn giá như rpt_room_forecast (func_075). */
    private function unpostedBreakfastPatches(): array
    {
        return [
            [
                "DECLARE v_live_foc_cp TINYINT DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;",
                "DECLARE v_live_foc_cp TINYINT DEFAULT 0;\n        DECLARE v_live_bf_adult DECIMAL(15,2) DEFAULT 0;\n        DECLARE v_live_bf_child DECIMAL(15,2) DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;",
            ],
            [<<<'SQL'
        IF v_live_cnt > 0 THEN
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
SQL, <<<'SQL'
        IF v_live_cnt > 0 THEN
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bf;
            CREATE TEMPORARY TABLE tmp_co_live_bf (
                booking_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL, activity_date DATE NOT NULL,
                amount DECIMAL(18,4) NOT NULL, PRIMARY KEY (booking_room_id, activity_date)
            );
            IF COALESCE(p_include_breakfast, 1) = 0 AND v_to >= v_system_date THEN
                SELECT COALESCE(
                           (SELECT CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2)) FROM hotel_configs
                             WHERE LOWER(name) = 'breakfastratelon' AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+([.][0-9]+)?$' LIMIT 1),
                           (SELECT breakfast_adult_rate FROM hotel_settings ORDER BY id LIMIT 1), 0),
                       COALESCE(
                           (SELECT CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2)) FROM hotel_configs
                             WHERE LOWER(name) = 'breakfastratechild' AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+([.][0-9]+)?$' LIMIT 1),
                           (SELECT breakfast_child_rate FROM hotel_settings ORDER BY id LIMIT 1), 0)
                  INTO v_live_bf_adult, v_live_bf_child;

                INSERT INTO tmp_co_live_bf (booking_room_id, activity_date, amount)
                SELECT br.id, cal.activity_date,
                       COALESCE(NULLIF((
                           SELECT COUNT(*) FROM booking_room_guests brg
                            WHERE brg.booking_room_id = br.id AND brg.status <> 3
                              AND cal.activity_date >= DATE(COALESCE(brg.actual_arrival_date, br.arrival_date))
                              AND cal.activity_date < DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                       ), 0), br.adults, 0) * v_live_bf_adult
                       + CASE WHEN EXISTS (SELECT 1 FROM booking_children bc WHERE bc.booking_room_id = br.id AND bc.child_status <> 3)
                              THEN COALESCE((
                                  SELECT SUM(COALESCE(bcbd.amount, 0)) FROM booking_children bc2
                                   INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc2.id
                                   WHERE bc2.booking_room_id = br.id AND bc2.child_status <> 3 AND bcbd.service_date = cal.activity_date
                                     AND COALESCE(bcbd.breakfast, 0) = 1 AND COALESCE(bcbd.is_extra_charge, 0) = 0
                              ), 0)
                              ELSE COALESCE(br.children_qty, 0) * v_live_bf_child END
                  FROM tmp_co_live_cal cal
                  INNER JOIN booking_rooms br ON br.deleted_at IS NULL AND br.status NOT IN (3, 100)
                        AND br.arrival_date <= cal.activity_date AND COALESCE(br.CheckoutDate, br.departure_date) > cal.activity_date
                  INNER JOIN bookings b ON b.id = br.booking_id
                 WHERE cal.activity_date >= v_system_date
                   AND COALESCE(br.breakfast, b.breakfast_included, 0) = 1
                   AND NOT EXISTS (SELECT 1 FROM late_checkins lc WHERE lc.booking_room_id = br.id
                                      AND DATE(lc.actual_arrival_date) = DATE_ADD(cal.activity_date, INTERVAL 1 DAY));
            END IF;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
SQL],
            ['COALESCE(ps.bf_amt, 0) AS bf_amt,', 'COALESCE(bf.amount, 0) AS bf_amt,'],
            [
                "THEN s.amount END) AS rm_amt,\n                           SUM(CASE WHEN s.code = 'BF' THEN s.amount ELSE 0 END) AS bf_amt,\n                           SUM(CASE WHEN s.code = 'EB'",
                "THEN s.amount END) AS rm_amt,\n                           SUM(CASE WHEN s.code = 'EB'",
            ],
            [
                "ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date\n                 WHERE",
                "ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date\n                  LEFT JOIN tmp_co_live_bf bf ON bf.booking_room_id = br.id AND bf.activity_date = cal.activity_date\n                 WHERE",
            ],
            [
                "DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;\n            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;\n        END IF;",
                "DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted, tmp_co_live_bf;\n            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;\n        END IF;",
            ],
        ];
    }

    private function snapshotNote(): string
    {
        return "    -- chỉ còn cho Phòng có thể bán; doanh thu, đêm phòng, khách của ngày cũ tính từ bill ở khối dưới.\n";
    }

    private function summarySnapshotRows(): string
    {
        return <<<'SQL'
    INSERT INTO tmp_company_occ_items
    SELECT s.booking_id, COALESCE(s.company_code, 'WALKIN'), COALESCE(NULLIF(s.company_name, ''), 'KHÁCH LẺ'),
           COALESCE(s.market_code, ''), COALESCE(s.market_name, ''), COALESCE(s.source_code, ''), COALESCE(s.source_name, ''), COALESCE(s.user_sale, ''), COALESCE(s.area_codes, ''),
           s.snapshot_date, s.room_qty, s.guest_qty, s.room_night, s.guest_night, s.foc_room_nights, s.hu_room_nights,
           s.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,
           s.extra_bed_revenue, s.extra_rollaway_revenue, s.fb_revenue, s.other_revenue,
           s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,
           s.original_total,
           d.room_available, d.average_room_rate_include_other_revenue, s.child_qty, s.child_night
      FROM (
        SELECT s0.snapshot_date, s0.booking_id, s0.booking_code,
               CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END AS booking_name,
               CASE WHEN b.id IS NULL THEN s0.booking_date ELSE b.booking_date END AS booking_date,
               CASE WHEN b.id IS NULL THEN s0.arrival_date ELSE b.arrival_date END AS arrival_date,
               CASE WHEN b.id IS NULL THEN s0.departure_date ELSE b.departure_date END AS departure_date,
               CASE WHEN b.company_id IS NULL THEN s0.company_id ELSE b.company_id END AS company_id,
               CASE WHEN b.company_id IS NULL THEN s0.company_code ELSE c.code END AS company_code,
               CASE WHEN b.company_id IS NULL THEN s0.company_name ELSE c.name END AS company_name,
               CASE WHEN b.id IS NULL THEN s0.market_id ELSE b.market_id END AS market_id,
               CASE WHEN b.id IS NULL THEN s0.market_code ELSE m.code END AS market_code,
               CASE WHEN b.id IS NULL THEN s0.market_name ELSE m.name END AS market_name,
               CASE WHEN b.id IS NULL THEN s0.source_id ELSE b.customer_source_id END AS source_id,
               CASE WHEN b.id IS NULL THEN s0.source_code ELSE cs.code END AS source_code,
               CASE WHEN b.id IS NULL THEN s0.source_name ELSE cs.name END AS source_name,
               CASE WHEN b.id IS NULL THEN s0.user_sale ELSE COALESCE(NULLIF(b.sales_person, ''), b.created_by) END AS user_sale,
               s0.area_codes, s0.room_types, s0.nationalities,
               s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,
               s0.foc_room_nights, s0.hu_room_nights,
               s0.room_revenue, s0.breakfast_revenue, s0.extra_bed_revenue, s0.extra_rollaway_revenue, s0.fb_revenue, s0.other_revenue,
               s0.total_by_date, s0.original_total
          FROM night_audit_company_occupancy_snapshots s0
          LEFT JOIN bookings b ON b.id = s0.booking_id
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE s0.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      ) s
      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date
     WHERE s.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
       AND (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(s.market_id AS CHAR) = p_segment OR s.market_code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR s.user_sale COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_area, '') IN ('', '0') OR FIND_IN_SET(p_area COLLATE utf8mb4_unicode_ci, s.area_codes COLLATE utf8mb4_unicode_ci));

SQL;
    }

    private function detailSnapshotRows(): string
    {
        return <<<'SQL'
    INSERT INTO tmp_company_occ_detail
    SELECT s.booking_id, MAX(s.booking_code), MAX(s.reference_code), COALESCE(MAX(s.company_code), 'WALKIN'), COALESCE(NULLIF(MAX(s.company_name), ''), 'KHÁCH LẺ'), MAX(s.booking_name),
           COALESCE(MAX(s.market_name), MAX(s.market_code), ''), COALESCE(MAX(s.source_name), MAX(s.source_code), ''), MAX(s.booking_date), MAX(s.arrival_date), MAX(s.departure_date),
           MAX(GREATEST(0, DATEDIFF(LEAST(s.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(s.arrival_date, v_from)))), MAX(s.room_qty),
           SUM(s.room_night), SUM(s.guest_night), SUM(s.foc_room_nights), SUM(s.hu_room_nights),
           SUM(s.room_revenue), SUM(s.extra_bed_revenue), SUM(s.extra_rollaway_revenue), SUM(s.fb_revenue), SUM(s.other_revenue),
           SUM(s.total_by_date), SUM(s.original_total),
           COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), ''), SUM(s.child_night)
      FROM (
        SELECT s0.snapshot_date, s0.booking_id, s0.booking_code,
               COALESCE(NULLIF(b.external_booking_code, ''), CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END) AS reference_code,
               CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END AS booking_name,
               CASE WHEN b.id IS NULL THEN s0.booking_date ELSE b.booking_date END AS booking_date,
               CASE WHEN b.id IS NULL THEN s0.arrival_date ELSE b.arrival_date END AS arrival_date,
               CASE WHEN b.id IS NULL THEN s0.departure_date ELSE b.departure_date END AS departure_date,
               CASE WHEN b.company_id IS NULL THEN s0.company_id ELSE b.company_id END AS company_id,
               CASE WHEN b.company_id IS NULL THEN s0.company_code ELSE c.code END AS company_code,
               CASE WHEN b.company_id IS NULL THEN s0.company_name ELSE c.name END AS company_name,
               CASE WHEN b.id IS NULL THEN s0.market_id ELSE b.market_id END AS market_id,
               CASE WHEN b.id IS NULL THEN s0.market_code ELSE m.code END AS market_code,
               CASE WHEN b.id IS NULL THEN s0.market_name ELSE m.name END AS market_name,
               CASE WHEN b.id IS NULL THEN s0.source_id ELSE b.customer_source_id END AS source_id,
               CASE WHEN b.id IS NULL THEN s0.source_code ELSE cs.code END AS source_code,
               CASE WHEN b.id IS NULL THEN s0.source_name ELSE cs.name END AS source_name,
               CASE WHEN b.id IS NULL THEN s0.user_sale ELSE COALESCE(NULLIF(b.sales_person, ''), b.created_by) END AS user_sale,
               s0.area_codes, s0.room_types, s0.nationalities,
               s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,
               s0.foc_room_nights, s0.hu_room_nights,
               s0.room_revenue, s0.breakfast_revenue, s0.extra_bed_revenue, s0.extra_rollaway_revenue, s0.fb_revenue, s0.other_revenue,
               s0.total_by_date, s0.original_total
          FROM night_audit_company_occupancy_snapshots s0
          LEFT JOIN bookings b ON b.id = s0.booking_id
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE s0.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      ) s
      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date
     WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(s.market_id AS CHAR) = p_segment OR s.market_code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR s.user_sale COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(s.source_id AS CHAR) = p_source_code OR s.source_code COLLATE utf8mb4_unicode_ci = p_source_code)
       AND (COALESCE(p_area, '') IN ('', '0') OR FIND_IN_SET(p_area COLLATE utf8mb4_unicode_ci, s.area_codes COLLATE utf8mb4_unicode_ci))
     GROUP BY s.booking_id;

SQL;
    }
};
