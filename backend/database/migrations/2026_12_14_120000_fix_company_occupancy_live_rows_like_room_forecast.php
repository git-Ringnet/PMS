<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Công suất công ty / Chi tiết công suất công ty - phần ngày hôm nay và tương lai tính giống
 * Dự đoán bán phòng và hệ thống cũ (func_store148 -> func_054): bill đã post của ngày đó + tiền dự kiến
 * của phòng chưa post. Sửa:
 * - Giá phòng dự kiến lấy giá RM của từng đêm (booking_room_services), chưa có mới lấy booking_rooms.rate.
 * - Tính cả phòng chưa xếp số phòng (trước đây INNER JOIN rooms làm mất phòng).
 * - Tính bill đã post sẵn cho ngày hôm nay / tương lai.
 * - Chi tiết công suất công ty có giường phụ, phụ thu, F&B, khác của phần này (trước đây luôn 0).
 * Lỗi bill BF không gắn phòng bị tính vào doanh thu phòng ở số chụp Sang ngày sửa ở NightAuditSnapshotService.
 */
return new class extends Migration
{
    private const SUMMARY_BEFORE = <<<'SQL'
    INSERT INTO tmp_company_occ_items
    SELECT b.id, COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), COALESCE(m.code, ''), COALESCE(m.name, ''),
           COALESCE(cs.code, ''), COALESCE(cs.name, ''), COALESCE(b.sales_person, b.created_by, ''), COALESCE(r.area, ''), cal.activity_date,
           1, COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0), 1, COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0),
           CASE WHEN UPPER(COALESCE(br.rate_code, '')) LIKE 'FOC%' OR COALESCE(br.rate, 0) = 0 THEN 1 ELSE 0 END,
           CASE WHEN UPPER(COALESCE(br.rate_code, '')) = 'HU' THEN 1 ELSE 0 END,
           COALESCE(br.rate, 0) - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN COALESCE((SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate)) FROM booking_room_services brs WHERE brs.booking_room_id = br.id AND brs.deleted_at IS NULL AND brs.service_date = cal.activity_date AND UPPER(brs.service_code) = 'BF'), 0) ELSE 0 END,
           COALESCE((SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate)) FROM booking_room_services brs WHERE brs.booking_room_id = br.id AND brs.deleted_at IS NULL AND brs.service_date = cal.activity_date AND UPPER(brs.service_code) = 'EB'), 0),
           COALESCE((SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate)) FROM booking_room_services brs WHERE brs.booking_room_id = br.id AND brs.deleted_at IS NULL AND brs.service_date = cal.activity_date AND FIND_IN_SET(UPPER(brs.service_code), REPLACE(UPPER(v_er_codes), ' ', ''))), 0),
           COALESCE((SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate)) FROM booking_room_services brs WHERE brs.booking_room_id = br.id AND brs.deleted_at IS NULL AND brs.service_date = cal.activity_date AND UPPER(COALESCE(brs.department, '')) = 'FB'), 0),
           COALESCE((SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate)) FROM booking_room_services brs WHERE brs.booking_room_id = br.id AND brs.deleted_at IS NULL AND brs.service_date = cal.activity_date AND UPPER(COALESCE(brs.department, '')) <> 'FB' AND UPPER(brs.service_code) NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(UPPER(brs.service_code), REPLACE(UPPER(v_er_codes), ' ', '')) = 0), 0),
           COALESCE(br.rate, 0) - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN COALESCE((SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate)) FROM booking_room_services brs WHERE brs.booking_room_id = br.id AND brs.deleted_at IS NULL AND brs.service_date = cal.activity_date AND UPPER(brs.service_code) = 'BF'), 0) ELSE 0 END,
           COALESCE(br.rate, 0), cal.room_available, cal.avg_include_other
      FROM booking_rooms br
      INNER JOIN bookings b ON b.id = br.booking_id
      INNER JOIN rooms r ON r.room_number = br.room_number
      INNER JOIN tmp_company_occ_calendar cal ON cal.activity_date >= GREATEST(v_system_date, v_from) AND cal.activity_date <= v_to AND br.arrival_date <= cal.activity_date AND (br.departure_date > cal.activity_date OR (br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 AND cal.activity_date = br.arrival_date))
      LEFT JOIN companies c ON c.id = b.company_id
      LEFT JOIN markets m ON m.id = b.market_id
      LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
      LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
     WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)
       AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1 AND COALESCE(r.is_internal, 0) = 0 AND r.room_number NOT LIKE '0%'
       AND (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_area, '') IN ('', '0') OR r.area COLLATE utf8mb4_unicode_ci = p_area);
SQL;

    private const DETAIL_BEFORE = <<<'SQL'
    INSERT INTO tmp_company_occ_detail
    SELECT b.id, CONCAT(v_prefix, b.id), COALESCE(b.external_booking_code, b.booking_name), COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), b.booking_name,
           COALESCE(m.name, m.code, ''), COALESCE(cs.name, cs.code, ''), b.booking_date, b.arrival_date, b.departure_date,
           MAX(GREATEST(0, DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from)))), COUNT(DISTINCT br.id),
           SUM((DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, GREATEST(v_from, v_system_date))) + CASE WHEN br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 THEN 1 ELSE 0 END)),
           SUM((COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) * (DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, GREATEST(v_from, v_system_date))) + CASE WHEN br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 THEN 1 ELSE 0 END)),
           SUM(COALESCE(br.rate, 0) * (DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, GREATEST(v_from, v_system_date))) + CASE WHEN br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 THEN 1 ELSE 0 END)),
           0, 0, 0, 0, SUM(COALESCE(br.rate, 0) * (DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, GREATEST(v_from, v_system_date))) + CASE WHEN br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 THEN 1 ELSE 0 END)), COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'), 'VNM'
      FROM booking_rooms br
      INNER JOIN bookings b ON b.id = br.booking_id
      INNER JOIN rooms r ON r.room_number = br.room_number
      LEFT JOIN room_classes rc ON rc.id = br.room_class_id
      LEFT JOIN companies c ON c.id = b.company_id
      LEFT JOIN markets m ON m.id = b.market_id
      LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
      LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
     WHERE v_to >= v_system_date AND br.arrival_date <= v_to
       AND (br.departure_date > GREATEST(v_from, v_system_date) OR (br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 AND br.arrival_date >= GREATEST(v_from, v_system_date)))
       AND b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100) AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
       AND COALESCE(r.is_internal, 0) = 0 AND r.room_number NOT LIKE '0%'
       AND (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(b.customer_source_id AS CHAR) = p_source_code OR cs.code COLLATE utf8mb4_unicode_ci = p_source_code)
       AND (COALESCE(p_area, '') IN ('', '0') OR r.area COLLATE utf8mb4_unicode_ci = p_area)
     GROUP BY b.id, b.external_booking_code, b.booking_name, c.code, c.name, m.name, m.code, cs.name, cs.code, b.booking_date, b.arrival_date, b.departure_date;
SQL;

    private const LIVE_PRELUDE = <<<'SQL'
    -- Hôm nay / tương lai (giống Dự đoán bán phòng và hệ thống cũ func_054):
    -- bill đã post của ngày đó + tiền dự kiến của phòng chưa post (giá RM từng đêm, chưa có thì giá phòng).
    -- Gồm cả phòng chưa xếp số phòng.
    BEGIN
        DECLARE v_live_from DATE DEFAULT GREATEST(v_from, v_system_date);
        DECLARE v_live_date DATE DEFAULT NULL;
        DECLARE v_live_rev_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'RM';
        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';
        DECLARE v_live_foc_cp TINYINT DEFAULT 0;

        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_live_rev_codes FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;
        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
        CREATE TEMPORARY TABLE tmp_co_live_cal (activity_date DATE PRIMARY KEY);
        SET v_live_date = v_live_from;
        WHILE v_live_date <= v_to DO
            INSERT INTO tmp_co_live_cal VALUES (v_live_date);
            SET v_live_date = DATE_ADD(v_live_date, INTERVAL 1 DAY);
        END WHILE;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        CREATE TEMPORARY TABLE tmp_co_live_bills AS
        SELECT x.*,
               CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) = 0 AND FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_room,
               CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) > 0 THEN 1 ELSE 0 END AS is_er
          FROM (
            SELECT sb.Ma AS bill_id, DATE(COALESCE(rnb.date, sb.Date)) AS activity_date,
                   b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,
                   CONVERT(UPPER(TRIM(COALESCE(sb.ServiceId, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS service_code,
                   UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS department,
                   COALESCE(sb.Amount, 0) AS amount, rnb.is_room_night, UPPER(COALESCE(rnb.rate_code, '')) AS rnb_rate_code, rnb.rate AS rnb_rate,
                   COALESCE(rnb.adult, br.adults, 0) + COALESCE(rnb.child, br.children_qty, 0) AS guests,
                   COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,
                   COALESCE(NULLIF(rnb.breakfast_amount, 0), (SELECT SUM(d.Amount) FROM service_bill_details d WHERE d.BillServiceId = sb.Ma AND UPPER(TRIM(d.ServiceId)) = 'BF'), 0) AS breakfast,
                   (SELECT SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.Amount)) FROM service_bill_details d
                     WHERE d.BillServiceId = sb.Ma
                       AND (UPPER(TRIM(d.ServiceId)) = 'EB'
                            OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_rev_codes) > 0
                            OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_er_codes) > 0)) AS original
              FROM service_bills sb
              LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
              LEFT JOIN booking_rooms br ON br.id = COALESCE(sb.RentalRoomId2, sb.RentalRoomId1)
              LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1)
              LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
              LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
              LEFT JOIN rooms r ON r.room_number = br.room_number
             WHERE DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_live_from AND v_to
               AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
               AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
               AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
               AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
          ) x;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
        CREATE TEMPORARY TABLE tmp_co_live_posted AS
        SELECT booking_room_id, activity_date,
               MAX(CASE WHEN service_code = 'RM' AND COALESCE(is_room_night, 1) = 1 THEN 1 ELSE 0 END) AS has_rm,
               MAX(CASE WHEN service_code = 'EB' THEN 1 ELSE 0 END) AS has_eb
          FROM tmp_co_live_bills
         WHERE booking_room_id IS NOT NULL
         GROUP BY booking_room_id, activity_date;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
        CREATE TEMPORARY TABLE tmp_co_live (
            booking_id BIGINT, booking_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, activity_date DATE,
            area VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, room_class_id BIGINT,
            room_night INT, guest_night INT, room_guests INT, foc INT, hu INT,
            room_revenue DECIMAL(18,4), breakfast DECIMAL(18,4), extra_bed DECIMAL(18,4), extra_rollaway DECIMAL(18,4),
            fb DECIMAL(18,4), other DECIMAL(18,4), original DECIMAL(18,4)
        );

        -- Bill đã post (phân loại giống số chụp Sang ngày; BF và mã khác vào Doanh thu khác)
        INSERT INTO tmp_co_live
        SELECT y.booking_id, y.booking_room_id, y.activity_date, y.area, y.room_class_id,
               y.is_night, y.is_night * y.guests, y.room_guests,
               CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'
                         AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,
               CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,
               CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
               CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
               CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
               CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
               CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
               CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
               CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
          FROM (SELECT t.*, CASE WHEN t.is_room = 1 AND COALESCE(t.is_room_night, 1) = 1 THEN 1 ELSE 0 END AS is_night FROM tmp_co_live_bills t) y;

        -- Tiền dự kiến: phòng chưa có bill RM / EB trong ngày, dịch vụ đã khai báo nhưng chưa post
        INSERT INTO tmp_co_live
        SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
               e.rm_part, e.rm_part * e.guests, e.room_guests,
               CASE WHEN e.rm_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR e.rm_price = 0) THEN 1 ELSE 0 END,
               CASE WHEN e.rm_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
               e.rm_part * e.rm_price, e.rm_part * e.bf_amt,
               e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
               e.rm_part * e.rm_price
          FROM (
            SELECT br.booking_id, br.id AS booking_room_id, cal.activity_date, r.area, br.room_class_id,
                   CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,
                   CASE WHEN COALESCE(f.has_eb, 0) = 0 THEN 1 ELSE 0 END AS eb_part,
                   UPPER(COALESCE(br.rate_code, '')) AS rate_code,
                   COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests,
                   COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,
                   COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END) AS rm_price,
                   COALESCE(ps.bf_amt, 0) AS bf_amt,
                   COALESCE(ps.eb_amt, COALESCE(br.extra_bed_rate, 0) * COALESCE(br.extra_bed_qty, 0)) AS eb_price,
                   COALESCE(ps.er_amt, 0) AS er_amt, COALESCE(ps.fb_amt, 0) AS fb_amt, COALESCE(ps.oth_amt, 0) AS oth_amt
              FROM booking_rooms br
              INNER JOIN bookings b ON b.id = br.booking_id
              LEFT JOIN rooms r ON r.room_number = br.room_number
              INNER JOIN tmp_co_live_cal cal ON br.arrival_date <= cal.activity_date
                    AND (br.departure_date > cal.activity_date OR (br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 AND cal.activity_date = br.arrival_date))
              LEFT JOIN tmp_co_live_posted f ON f.booking_room_id = br.id AND f.activity_date = cal.activity_date
              LEFT JOIN (
                SELECT s.booking_room_id, s.svc_date,
                       SUM(CASE WHEN s.code = 'RM' THEN s.amount END) AS rm_amt,
                       SUM(CASE WHEN s.code = 'BF' THEN s.amount ELSE 0 END) AS bf_amt,
                       SUM(CASE WHEN s.code = 'EB' THEN s.amount END) AS eb_amt,
                       SUM(CASE WHEN s.code <> 'EB' AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                       SUM(CASE WHEN s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                       SUM(CASE WHEN s.department <> 'FB' AND s.code NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS oth_amt
                  FROM (
                    SELECT brs.booking_room_id, DATE(brs.service_date) AS svc_date,
                           CONVERT(UPPER(TRIM(COALESCE(brs.service_code, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS code,
                           UPPER(COALESCE(brs.department, '')) AS department,
                           COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS amount
                      FROM booking_room_services brs
                     WHERE brs.deleted_at IS NULL AND COALESCE(brs.is_posted, 0) = 0
                       AND DATE(brs.service_date) BETWEEN v_live_from AND v_to
                  ) s
                 GROUP BY s.booking_room_id, s.svc_date
              ) ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date
             WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)
               AND COALESCE((SELECT COALESCE(rs.is_availability, 1) FROM registration_statuses rs WHERE rs.booking_status_id = b.registration_status_id LIMIT 1),
                            (SELECT COALESCE(rs2.is_availability, 1) FROM registration_statuses rs2 WHERE rs2.id = b.registration_status_id LIMIT 1), 1) = 1
               AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          ) e;

SQL;

    private const SUMMARY_INSERT = <<<'SQL'
        INSERT INTO tmp_company_occ_items
        SELECT b.id, COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), COALESCE(m.code, ''), COALESCE(m.name, ''),
               COALESCE(cs.code, ''), COALESCE(cs.name, ''), COALESCE(b.sales_person, b.created_by, ''), COALESCE(x.area, ''), x.activity_date,
               CASE WHEN x.room_night > 0 THEN 1 ELSE 0 END, CASE WHEN x.room_night > 0 THEN x.room_guests ELSE 0 END,
               x.room_night, x.guest_night, x.foc, x.hu,
               x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,
               x.extra_bed, x.extra_rollaway, x.fb, x.other,
               x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,
               x.original, cal.room_available, cal.avg_include_other
          FROM (
            SELECT booking_id, booking_room_id, activity_date, MAX(area) AS area, MAX(room_guests) AS room_guests,
                   SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(foc) AS foc, SUM(hu) AS hu,
                   SUM(room_revenue) AS room_revenue, SUM(breakfast) AS breakfast, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,
                   SUM(fb) AS fb, SUM(other) AS other, SUM(original) AS original
              FROM tmp_co_live
             GROUP BY booking_id, booking_room_id, activity_date
          ) x
          INNER JOIN bookings b ON b.id = x.booking_id
          INNER JOIN tmp_company_occ_calendar cal ON cal.activity_date = x.activity_date
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
           AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
           AND (COALESCE(p_user_sale, '') = '' OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)
           AND (COALESCE(p_area, '') IN ('', '0') OR x.area COLLATE utf8mb4_unicode_ci = p_area);

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
    END;
SQL;

    private const DETAIL_INSERT = <<<'SQL'
        INSERT INTO tmp_company_occ_detail
        SELECT b.id, CONCAT(v_prefix, b.id), COALESCE(b.external_booking_code, b.booking_name), COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), b.booking_name,
               COALESCE(m.name, m.code, ''), COALESCE(cs.name, cs.code, ''), b.booking_date, b.arrival_date, b.departure_date,
               MAX(x.room_night), COUNT(DISTINCT CASE WHEN x.room_night > 0 THEN x.booking_room_id END), SUM(x.room_night), SUM(x.guest_night),
               SUM(x.room_revenue), SUM(x.extra_bed), SUM(x.extra_rollaway), SUM(x.fb), SUM(x.other), SUM(x.original),
               COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'), 'VNM'
          FROM (
            SELECT booking_id, booking_room_id, MAX(area) AS area, MAX(room_class_id) AS room_class_id,
                   SUM(room_night) AS room_night, SUM(guest_night) AS guest_night,
                   SUM(room_revenue) AS room_revenue, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,
                   SUM(fb) AS fb, SUM(other) AS other, SUM(original) AS original
              FROM tmp_co_live
             GROUP BY booking_id, booking_room_id
          ) x
          INNER JOIN bookings b ON b.id = x.booking_id
          LEFT JOIN room_classes rc ON rc.id = x.room_class_id
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
           AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
           AND (COALESCE(p_user_sale, '') = '' OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)
           AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(b.customer_source_id AS CHAR) = p_source_code OR cs.code COLLATE utf8mb4_unicode_ci = p_source_code)
           AND (COALESCE(p_area, '') IN ('', '0') OR x.area COLLATE utf8mb4_unicode_ci = p_area)
         GROUP BY b.id, b.external_booking_code, b.booking_name, c.code, c.name, m.name, m.code, cs.name, cs.code, b.booking_date, b.arrival_date, b.departure_date;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
    END;
SQL;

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
            'rpt_company_occupancy' => [[self::SUMMARY_BEFORE, self::LIVE_PRELUDE.self::SUMMARY_INSERT]],
            'rpt_company_occupancy_detail' => [[self::DETAIL_BEFORE, self::LIVE_PRELUDE.self::DETAIL_INSERT]],
        ];
    }
};
