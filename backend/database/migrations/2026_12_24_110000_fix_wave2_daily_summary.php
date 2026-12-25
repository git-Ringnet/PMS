<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS rpt_daily_summary');
        DB::unprepared($this->procedureSql());
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS rpt_daily_summary');
        DB::unprepared($this->previousProcedureSql());
    }

    private function procedureSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_daily_summary`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_date DATE DEFAULT COALESCE(p_date, CURRENT_DATE());
    DECLARE v_month_start DATE;
    DECLARE v_system_date DATE;
    DECLARE v_total_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_total_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_inhouse INT DEFAULT 0;
    DECLARE v_inhouse_daily INT DEFAULT 0;
    DECLARE v_hu_day INT DEFAULT 0;
    DECLARE v_room_sales INT DEFAULT 0;
    DECLARE v_checkin INT DEFAULT 0;
    DECLARE v_checkout INT DEFAULT 0;
    DECLARE v_foc_day INT DEFAULT 0;
    DECLARE v_foc_month INT DEFAULT 0;
    DECLARE v_room_available INT DEFAULT 0;
    DECLARE v_snapshot_avail INT DEFAULT NULL;
    DECLARE v_adr_room_rev DECIMAL(15,2) DEFAULT 0;
    DECLARE v_adr_projected_rev DECIMAL(15,2) DEFAULT 0;
    DECLARE v_occ DECIMAL(15,2) DEFAULT 0;
    DECLARE v_adr DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_rev_list TEXT DEFAULT 'EB,EI,EP,ER,UP,KI,LO,RM,TB,NB,NS';
    DECLARE v_adr_rev_list TEXT DEFAULT 'RM,EB,EI,EP,ER,LO,UP,KI,TB,NB,NS';
    DECLARE v_fb_list TEXT DEFAULT 'FB,OT,RB,RF,BC,BD,BF,LH,DN';
    DECLARE v_conference_list TEXT DEFAULT 'HN';
    DECLARE v_minibar_list TEXT DEFAULT 'MB,MN';
    DECLARE v_laundry_list TEXT DEFAULT 'LA';
    DECLARE v_transport_list TEXT DEFAULT 'PU,DO';
    DECLARE v_vpth_list TEXT DEFAULT '';
    DECLARE v_shop_list TEXT DEFAULT '';
    DECLARE v_include_others TINYINT DEFAULT 0;
    DECLARE v_rm_in_adr_rev TINYINT DEFAULT 1;
    DECLARE v_eb_in_adr_rev TINYINT DEFAULT 1;

    SET v_month_start = DATE_FORMAT(v_date, '%Y-%m-01');
    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;

    SELECT COALESCE(
               NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_roomrevenue', 'roomrevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''),
               v_room_rev_list
           ),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_adr_rev_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_fbrevenue', 'fbrevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_fb_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_conferencerevenue', 'conferencerevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_conference_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_minibarrevenue', 'minibarrevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_minibar_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_laundryrevenue', 'laundryrevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_laundry_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_transportationrevenue', 'transportationrevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_transport_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('vpthrevenue', 'officerevenue') THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_vpth_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'shoprevenue' THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_shop_list),
           COALESCE(MAX(CASE
               WHEN LOWER(name) = 'averageroomrateincludedothersroomrevenue'
                AND LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes')
               THEN 1 ELSE 0
           END), 0)
      INTO v_room_rev_list, v_adr_rev_list, v_fb_list, v_conference_list, v_minibar_list,
           v_laundry_list, v_transport_list, v_vpth_list, v_shop_list, v_include_others
      FROM hotel_configs;

    SET v_rm_in_adr_rev = IF(FIND_IN_SET('RM', v_adr_rev_list) > 0, 1, 0);
    SET v_eb_in_adr_rev = IF(FIND_IN_SET('EB', v_adr_rev_list) > 0, 1, 0);

    /* Posted revenue rows (1-1..1-10): strictly posted service_bills, never projected rates */
    SELECT COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(COALESCE(TotalAmount0, Amount, 0)), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) = 0
                THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN
                FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) = 0
                THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0)
      INTO v_total_day, v_total_month, v_room_day, v_room_month, v_fb_day, v_fb_month,
           v_mb_day, v_mb_month, v_la_day, v_la_month, v_transport_day, v_transport_month,
           v_conference_day, v_conference_month, v_vpth_day, v_vpth_month,
           v_shop_day, v_shop_month, v_other_day, v_other_month
      FROM service_bills
     WHERE COALESCE(Edit, 0) = 0
       AND COALESCE(Status, 1) <> 3
       AND DATE(Date) BETWEEN v_month_start AND v_date;

    /* Check-in (sp_279:45-49) */
    SELECT COUNT(*) INTO v_checkin
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE COALESCE(br.actual_arrival_date, br.arrival_date) = v_date
       AND br.status IN (0, 1, 2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    /* Check-out (sp_279:51-57: pt.CheckoutDate = @date) */
    SELECT COUNT(*) INTO v_checkout
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE COALESCE(br.CheckoutDate, br.departure_date) = v_date
       AND br.status IN (0, 1, 2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    /* End-of-day occupied rooms (matches rpt_room_forecast OccRooms) */
    DROP TEMPORARY TABLE IF EXISTS tmp_ds_occ;
    CREATE TEMPORARY TABLE tmp_ds_occ (
        room_id VARCHAR(64) NOT NULL PRIMARY KEY,
        actual_arrival DATE NULL,
        is_hu TINYINT NOT NULL DEFAULT 0,
        has_posted_rm TINYINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci AS
    SELECT room_id,
           MIN(actual_arrival) AS actual_arrival,
           MAX(is_hu) AS is_hu,
           MAX(has_posted_rm) AS has_posted_rm
      FROM (
          SELECT br.id AS room_id,
                 COALESCE(br.actual_arrival_date, br.arrival_date) AS actual_arrival,
                 CASE WHEN UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), NULLIF(TRIM(br.rate_code), ''), '')) LIKE 'HU%' THEN 1 ELSE 0 END AS is_hu,
                 1 AS has_posted_rm
          FROM room_night_bills rnb
          INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
          INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
          LEFT JOIN bookings b ON b.id = br.booking_id
          LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
          LEFT JOIN rooms r ON r.room_number = br.room_number
          WHERE sb.ServiceId = 'RM'
            AND rnb.is_room_night = 1
            AND DATE(COALESCE(rnb.date, sb.Date)) = v_date
            AND br.deleted_at IS NULL
            AND br.status NOT IN (3, 4)
            AND (b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)))
            AND COALESCE(rs.is_availability, 1) = 1
            AND COALESCE(br.is_day_use, 0) = 0
            AND COALESCE(r.is_internal, 0) = 0
            AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          UNION ALL
          SELECT br.id AS room_id,
                 COALESCE(br.actual_arrival_date, br.arrival_date) AS actual_arrival,
                 CASE WHEN UPPER(COALESCE(NULLIF(TRIM(br.rate_code), ''), '')) LIKE 'HU%' THEN 1 ELSE 0 END AS is_hu,
                 0 AS has_posted_rm
          FROM booking_rooms br
          LEFT JOIN bookings b ON b.id = br.booking_id
          LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
          LEFT JOIN rooms r ON r.room_number = br.room_number
          WHERE v_date >= v_system_date
            AND br.deleted_at IS NULL
            AND br.status IN (0, 1)
            AND (b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)))
            AND v_date >= DATE(br.arrival_date)
            AND v_date < DATE(COALESCE(br.CheckoutDate, br.departure_date))
            AND COALESCE(rs.is_availability, 1) = 1
            AND COALESCE(br.is_day_use, 0) = 0
            AND COALESCE(r.is_internal, 0) = 0
            AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      ) occ_rooms
      GROUP BY room_id;

    SELECT COUNT(*),
           SUM(CASE WHEN actual_arrival < v_date THEN 1 ELSE 0 END),
           SUM(CASE WHEN is_hu = 1 THEN 1 ELSE 0 END)
      INTO v_inhouse, v_inhouse_daily, v_hu_day
      FROM tmp_ds_occ;
    SET v_inhouse_daily = COALESCE(v_inhouse_daily, 0);
    SET v_hu_day = COALESCE(v_hu_day, 0);
    SET v_room_sales = GREATEST(v_inhouse - v_hu_day, 0);

    /* FOC day & month (sp_279:37-41, 100-108) */
    SELECT COUNT(*) INTO v_foc_day
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE UPPER(TRIM(sb.ServiceId)) = 'RM' AND rnb.is_room_night = 1 AND DATE(sb.Date) = v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    SELECT COUNT(*) INTO v_foc_month
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE UPPER(TRIM(sb.ServiceId)) = 'RM' AND rnb.is_room_night = 1 AND DATE(sb.Date) BETWEEN v_month_start AND v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    /* RoomAvailable: matches rpt_room_forecast (snapshot if past & present, else sellable rooms minus OOO only) */
    IF v_date < v_system_date THEN
        SELECT MAX(room_available) INTO v_snapshot_avail
          FROM night_audit_room_sales_forecast_snapshots
         WHERE snapshot_date = v_date;
    END IF;

    IF v_snapshot_avail IS NOT NULL AND v_snapshot_avail > 0 THEN
        SET v_room_available = v_snapshot_avail;
    ELSE
        SELECT COUNT(*) INTO v_room_available
          FROM rooms r
          LEFT JOIN room_classes rc0 ON rc0.id = r.room_class_id
         WHERE COALESCE(r.is_internal, 0) = 0
           AND COALESCE(r.room_number, '') NOT LIKE '0%'
           AND COALESCE(rc0.legacy_is_day_use, 1) = 1;
        SET v_room_available = GREATEST(v_room_available - (
            SELECT COUNT(DISTINCT rl.room_number) FROM room_locks rl
             INNER JOIN rooms r ON r.room_number = rl.room_number
             LEFT JOIN room_classes rc0 ON rc0.id = r.room_class_id
             WHERE COALESCE(r.is_internal, 0) = 0
               AND COALESCE(r.room_number, '') NOT LIKE '0%'
               AND COALESCE(rc0.legacy_is_day_use, 1) = 1
               AND UPPER(COALESCE(rl.lock_type, '')) = 'OOO'
               AND DATE(rl.start_date) <= v_date
               AND DATE(rl.end_date) >= v_date
               AND (
                   COALESCE(rl.is_active, 0) = 1
                   OR (COALESCE(rl.is_active, 0) = 2 AND LOWER(COALESCE(rl.status, '')) = 'done' AND LOWER(COALESCE(rl.unlock_username, '')) = 'system')
                   OR COALESCE(rl.status, '') IN ('1', '2')
               )
               AND LOWER(COALESCE(rl.status, '')) NOT IN ('cancelled', 'canceled', '3')
               AND NOT (
                   COALESCE(rl.status, '') = '2'
                   AND v_date <= v_system_date
                   AND v_date = DATE(rl.end_date)
                   AND TIME(rl.end_date) < COALESCE(
                       (SELECT CAST(CASE WHEN TRIM(value) <> '' THEN TRIM(value) END AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),
                       '00:00:00'
                   )
               )
        ), 0);
    END IF;

    /* ADR room revenue: posted bills + unposted projected rates on v_date >= v_system_date (matches rpt_room_forecast AvgRate) */
    SELECT COALESCE(SUM(COALESCE(sb.TotalAmount0, sb.Amount, 0)), 0) INTO v_adr_room_rev
      FROM service_bills sb
      LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
      LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
     WHERE COALESCE(sb.Edit, 0) = 0
       AND COALESCE(sb.Status, 1) <> 3
       AND DATE(sb.Date) = v_date
       AND COALESCE(br1.is_day_use, br2.is_day_use, 0) = 0
       AND (v_date < v_system_date OR COALESCE(br1.status, br2.status, 0) NOT IN (3, 4))
       AND (
           (v_include_others = 1 AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), v_adr_rev_list) > 0)
           OR (v_include_others <> 1 AND UPPER(TRIM(sb.ServiceId)) = 'RM')
       );

    IF v_date >= v_system_date THEN
        SELECT COALESCE(SUM(
            (CASE
                WHEN occ.has_posted_rm = 0
                 AND (v_include_others = 0 OR v_rm_in_adr_rev = 1)
                 AND UPPER(TRIM(COALESCE(br.rate_code, ''))) NOT LIKE 'FOC%'
                 AND UPPER(TRIM(COALESCE(br.rate_code, ''))) NOT LIKE 'HU%'
                THEN COALESCE(brs.rm_amt, COALESCE(br.rate, 0))
                ELSE 0
            END)
            + (CASE
                WHEN v_include_others = 1 AND v_eb_in_adr_rev = 1
                THEN COALESCE(brs.eb_amt, COALESCE(br.extra_bed_rate, 0) * COALESCE(br.extra_bed_qty, 0))
                ELSE 0
            END)
            + (CASE
                WHEN v_include_others = 1
                THEN COALESCE(brs.oth_amt, 0)
                ELSE 0
            END)
        ), 0) INTO v_adr_projected_rev
          FROM tmp_ds_occ occ
          INNER JOIN booking_rooms br ON br.id = occ.room_id
          LEFT JOIN (
              SELECT brs0.booking_room_id,
                     SUM(CASE WHEN UPPER(TRIM(brs0.service_code)) = 'RM' AND brs0.service_bill_id IS NULL AND brs0.posted_at IS NULL THEN brs0.total_amount ELSE NULL END) AS rm_amt,
                     SUM(CASE WHEN UPPER(TRIM(brs0.service_code)) = 'EB' AND brs0.service_bill_id IS NULL AND brs0.posted_at IS NULL THEN brs0.total_amount ELSE NULL END) AS eb_amt,
                     COALESCE(SUM(CASE WHEN UPPER(TRIM(brs0.service_code)) NOT IN ('RM', 'EB')
                                        AND FIND_IN_SET(UPPER(TRIM(brs0.service_code)), v_adr_rev_list) > 0
                                        AND brs0.service_bill_id IS NULL AND brs0.posted_at IS NULL
                                       THEN brs0.total_amount ELSE 0 END), 0) AS oth_amt
                FROM booking_room_services brs0
               WHERE brs0.deleted_at IS NULL
                 AND DATE(brs0.service_date) = v_date
               GROUP BY brs0.booking_room_id
          ) brs ON brs.booking_room_id = occ.room_id;
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_ds_occ;

    SET v_occ = CASE WHEN v_room_available > 0 THEN ROUND(v_inhouse * 100.0 / v_room_available, 2) ELSE 0 END;
    SET v_adr = CASE WHEN v_room_sales > 0 THEN ROUND((v_adr_room_rev + v_adr_projected_rev) / v_room_sales, 0) ELSE 0 END;

    SELECT * FROM (
        SELECT '1-1' AS SortOrder, 1 AS GroupIndex, 'Tổng doanh thu' AS Content, v_total_day AS DateAmount, v_total_month AS MonthAmount, NULL AS PlanAmount, NULL AS Rate, 1 AS IsBold, '' AS CustomText
        UNION ALL SELECT '1-2',1,'Doanh thu phòng',v_room_day,v_room_month,NULL,NULL,0,''
        UNION ALL SELECT '1-3',1,'Doanh thu nhà hàng',v_fb_day,v_fb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-4',1,'Doanh thu hội nghị',v_conference_day,v_conference_month,NULL,NULL,0,''
        UNION ALL SELECT '1-5',1,'Doanh thu Minibar',v_mb_day,v_mb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-6',1,'Doanh thu VPTH',v_vpth_day,v_vpth_month,NULL,NULL,0,''
        UNION ALL SELECT '1-7',1,'Doanh thu giặt ủi',v_la_day,v_la_month,NULL,NULL,0,''
        UNION ALL SELECT '1-8',1,'Doanh thu shop',v_shop_day,v_shop_month,NULL,NULL,0,''
        UNION ALL SELECT '1-9',1,'Doanh thu vận chuyển',v_transport_day,v_transport_month,NULL,NULL,0,''
        UNION ALL SELECT '1-10',1,'Doanh thu dịch vụ khác',v_other_day,v_other_month,NULL,NULL,0,''
        UNION ALL SELECT '1-11',1,'FOC',v_foc_day,v_foc_month,NULL,NULL,0,''
        UNION ALL SELECT '2-1',2,'Hoạt động khách sạn',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '2-2',2,'Số phòng In house',v_inhouse_daily,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-3',2,'Check in',v_checkin,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-4',2,'Check out',v_checkout,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-5',2,'Số phòng ở cuối ngày',v_inhouse,NULL,NULL,NULL,0,''
        UNION ALL SELECT '3-1',3,'Công suất phòng (OCC)/%',v_occ,NULL,NULL,NULL,1,CONCAT(FORMAT(v_occ, 2), '%')
        UNION ALL SELECT '4-1',4,'Giá phòng bình quân (ADR)',v_adr,NULL,NULL,NULL,1,''
        UNION ALL SELECT '5-1',5,'Ý kiến khách hàng',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-1',6,'Tình trạng cơ sở vật chất',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-2',6,'Tình trạng cơ sở vật chất',1,NULL,NULL,NULL,1,'Đã hoàn tất'
        UNION ALL SELECT '7-1',7,'Đề xuất',NULL,NULL,NULL,NULL,1,''
    ) AS result_rows ORDER BY GroupIndex, CAST(SUBSTRING_INDEX(SortOrder, '-', -1) AS UNSIGNED);
END
SQL;
    }

    private function previousProcedureSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_daily_summary`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_date DATE DEFAULT COALESCE(p_date, CURRENT_DATE());
    DECLARE v_month_start DATE;
    DECLARE v_system_date DATE;
    DECLARE v_total_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_total_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_inhouse INT DEFAULT 0;
    DECLARE v_inhouse_daily INT DEFAULT 0;
    DECLARE v_checkin INT DEFAULT 0;
    DECLARE v_checkout INT DEFAULT 0;
    DECLARE v_foc_day INT DEFAULT 0;
    DECLARE v_foc_month INT DEFAULT 0;
    DECLARE v_room_available INT DEFAULT 0;
    DECLARE v_snapshot_avail INT DEFAULT NULL;
    DECLARE v_adr_room_rev DECIMAL(15,2) DEFAULT 0;
    DECLARE v_occ DECIMAL(15,2) DEFAULT 0;
    DECLARE v_adr DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_rev_list TEXT DEFAULT 'EB,EI,EP,ER,UP,KI,LO,RM,TB,NB,NS';
    DECLARE v_adr_rev_list TEXT DEFAULT 'RM,EB,EI,EP,ER,LO,UP,KI,TB,NB,NS';
    DECLARE v_fb_list TEXT DEFAULT 'FB,OT,RB,RF,BC,BD,BF,LH,DN';
    DECLARE v_conference_list TEXT DEFAULT 'HN';
    DECLARE v_minibar_list TEXT DEFAULT 'MB,MN';
    DECLARE v_laundry_list TEXT DEFAULT 'LA';
    DECLARE v_transport_list TEXT DEFAULT 'PU,DO';
    DECLARE v_vpth_list TEXT DEFAULT '';
    DECLARE v_shop_list TEXT DEFAULT '';
    DECLARE v_include_others TINYINT DEFAULT 0;

    SET v_month_start = DATE_FORMAT(v_date, '%Y-%m-01');
    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;

    SELECT COALESCE(
               NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_roomrevenue', 'roomrevenue') THEN value END), ''),
               v_room_rev_list
           ),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''), v_adr_rev_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_fbrevenue', 'fbrevenue') THEN value END), ''), v_fb_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_conferencerevenue', 'conferencerevenue') THEN value END), ''), v_conference_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_minibarrevenue', 'minibarrevenue') THEN value END), ''), v_minibar_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_laundryrevenue', 'laundryrevenue') THEN value END), ''), v_laundry_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_transportationrevenue', 'transportationrevenue') THEN value END), ''), v_transport_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('vpthrevenue', 'officerevenue') THEN value END), ''), v_vpth_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'shoprevenue' THEN value END), ''), v_shop_list),
           COALESCE(MAX(CASE WHEN LOWER(name) = 'averageroomrateincludedothersroomrevenue' THEN CAST(value AS UNSIGNED) END), 0)
      INTO v_room_rev_list, v_adr_rev_list, v_fb_list, v_conference_list, v_minibar_list,
           v_laundry_list, v_transport_list, v_vpth_list, v_shop_list, v_include_others
      FROM hotel_configs;

    SELECT COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(COALESCE(TotalAmount0, Amount, 0)), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) = 0
                THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN
                FIND_IN_SET(UPPER(TRIM(ServiceId)), v_room_rev_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_fb_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_conference_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_minibar_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_laundry_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_transport_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_vpth_list) = 0
                AND FIND_IN_SET(UPPER(TRIM(ServiceId)), v_shop_list) = 0
                THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0)
      INTO v_total_day, v_total_month, v_room_day, v_room_month, v_fb_day, v_fb_month,
           v_mb_day, v_mb_month, v_la_day, v_la_month, v_transport_day, v_transport_month,
           v_conference_day, v_conference_month, v_vpth_day, v_vpth_month,
           v_shop_day, v_shop_month, v_other_day, v_other_month
      FROM service_bills
     WHERE COALESCE(Edit, 0) = 0
       AND COALESCE(Status, 1) <> 3
       AND DATE(Date) BETWEEN v_month_start AND v_date;

    SELECT COUNT(*) INTO v_checkin
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE COALESCE(br.actual_arrival_date, br.arrival_date) = v_date
       AND br.status IN (0, 1, 2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    SELECT COUNT(*) INTO v_checkout
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE COALESCE(br.CheckoutDate, br.departure_date) = v_date
       AND br.status IN (0, 1, 2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    DROP TEMPORARY TABLE IF EXISTS tmp_ds_occ;
    CREATE TEMPORARY TABLE tmp_ds_occ (
        room_id VARCHAR(64) NOT NULL PRIMARY KEY,
        actual_arrival DATE NULL
    ) AS
    SELECT room_id, MIN(actual_arrival) AS actual_arrival
      FROM (
          SELECT br.id AS room_id, COALESCE(br.actual_arrival_date, br.arrival_date) AS actual_arrival
          FROM room_night_bills rnb
          INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
          INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
          LEFT JOIN bookings b ON b.id = br.booking_id
          LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
          WHERE sb.ServiceId = 'RM'
            AND rnb.is_room_night = 1
            AND DATE(sb.Date) = v_date
            AND br.status NOT IN (3, 4)
            AND COALESCE(rs.is_availability, 1) = 1
            AND COALESCE(br.is_day_use, 0) = 0
          UNION ALL
          SELECT br.id AS room_id, COALESCE(br.actual_arrival_date, br.arrival_date) AS actual_arrival
          FROM booking_rooms br
          LEFT JOIN bookings b ON b.id = br.booking_id
          LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
          WHERE v_date >= v_system_date
            AND br.deleted_at IS NULL
            AND br.status IN (0, 1)
            AND v_date >= br.arrival_date
            AND v_date < COALESCE(br.CheckoutDate, br.departure_date)
            AND COALESCE(rs.is_availability, 1) = 1
            AND COALESCE(br.is_day_use, 0) = 0
            AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      ) occ_rooms
      GROUP BY room_id;

    SELECT COUNT(*),
           SUM(CASE WHEN actual_arrival < v_date THEN 1 ELSE 0 END)
      INTO v_inhouse, v_inhouse_daily
      FROM tmp_ds_occ;
    SET v_inhouse_daily = COALESCE(v_inhouse_daily, 0);
    DROP TEMPORARY TABLE IF EXISTS tmp_ds_occ;

    SELECT COUNT(*) INTO v_foc_day
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND rnb.is_room_night = 1 AND DATE(sb.Date) = v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    SELECT COUNT(*) INTO v_foc_month
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND rnb.is_room_night = 1 AND DATE(sb.Date) BETWEEN v_month_start AND v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    SELECT MAX(room_available) INTO v_snapshot_avail
      FROM night_audit_room_sales_forecast_snapshots
     WHERE snapshot_date = v_date;

    IF v_snapshot_avail IS NOT NULL AND v_snapshot_avail > 0 THEN
        SET v_room_available = v_snapshot_avail;
    ELSE
        SELECT COUNT(*) INTO v_room_available FROM rooms WHERE COALESCE(is_internal, 0) = 0;
        SET v_room_available = GREATEST(v_room_available - (
            SELECT COUNT(DISTINCT rl.room_number) FROM room_locks rl
             INNER JOIN rooms r ON r.room_number = rl.room_number AND COALESCE(r.is_internal, 0) = 0
             WHERE UPPER(COALESCE(rl.lock_type, '')) = 'OOO'
               AND rl.room_number NOT LIKE '0%'
               AND DATE(rl.start_date) <= v_date
               AND DATE(rl.end_date) >= v_date
               AND (
                   COALESCE(rl.is_active, 0) = 1
                   OR (COALESCE(rl.is_active, 0) = 2 AND LOWER(COALESCE(rl.status, '')) = 'done' AND LOWER(COALESCE(rl.unlock_username, '')) = 'system')
                   OR COALESCE(rl.status, '') IN ('1', '2')
               )
               AND LOWER(COALESCE(rl.status, '')) NOT IN ('cancelled', 'canceled', '3')
               AND NOT (
                   COALESCE(rl.status, '') = '2'
                   AND v_date <= v_system_date
                   AND v_date = DATE(rl.end_date)
                   AND TIME(rl.end_date) < COALESCE(
                       (SELECT CAST(CASE WHEN TRIM(value) <> '' THEN TRIM(value) END AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),
                       '00:00:00'
                   )
               )
        ), 0);
    END IF;

    SELECT COALESCE(SUM(COALESCE(sb.TotalAmount0, sb.Amount, 0)), 0) INTO v_adr_room_rev
      FROM service_bills sb
      LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
      LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
     WHERE COALESCE(sb.Edit, 0) = 0
       AND DATE(sb.Date) = v_date
       AND COALESCE(br1.is_day_use, br2.is_day_use, 0) = 0
       AND (v_date < v_system_date OR COALESCE(br1.status, br2.status, 0) NOT IN (3, 4))
       AND (
           (v_include_others = 1 AND FIND_IN_SET(sb.ServiceId, REPLACE(v_adr_rev_list, ' ', '')) > 0)
           OR (v_include_others <> 1 AND sb.ServiceId = 'RM')
       );

    SET v_occ = CASE WHEN v_room_available > 0 THEN ROUND(v_inhouse * 100.0 / v_room_available, 2) ELSE 0 END;
    SET v_adr = CASE WHEN v_inhouse > 0 THEN ROUND(v_adr_room_rev / v_inhouse, 0) ELSE 0 END;

    SELECT * FROM (
        SELECT '1-1' AS SortOrder, 1 AS GroupIndex, 'Tổng doanh thu' AS Content, v_total_day AS DateAmount, v_total_month AS MonthAmount, NULL AS PlanAmount, NULL AS Rate, 1 AS IsBold, '' AS CustomText
        UNION ALL SELECT '1-2',1,'Doanh thu phòng',v_room_day,v_room_month,NULL,NULL,0,''
        UNION ALL SELECT '1-3',1,'Doanh thu nhà hàng',v_fb_day,v_fb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-4',1,'Doanh thu hội nghị',v_conference_day,v_conference_month,NULL,NULL,0,''
        UNION ALL SELECT '1-5',1,'Doanh thu Minibar',v_mb_day,v_mb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-6',1,'Doanh thu VPTH',v_vpth_day,v_vpth_month,NULL,NULL,0,''
        UNION ALL SELECT '1-7',1,'Doanh thu giặt ủi',v_la_day,v_la_month,NULL,NULL,0,''
        UNION ALL SELECT '1-8',1,'Doanh thu shop',v_shop_day,v_shop_month,NULL,NULL,0,''
        UNION ALL SELECT '1-9',1,'Doanh thu vận chuyển',v_transport_day,v_transport_month,NULL,NULL,0,''
        UNION ALL SELECT '1-10',1,'Doanh thu dịch vụ khác',v_other_day,v_other_month,NULL,NULL,0,''
        UNION ALL SELECT '1-11',1,'FOC',v_foc_day,v_foc_month,NULL,NULL,0,''
        UNION ALL SELECT '2-1',2,'Hoạt động khách sạn',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '2-2',2,'Số phòng In house',v_inhouse_daily,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-3',2,'Check in',v_checkin,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-4',2,'Check out',v_checkout,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-5',2,'Số phòng ở cuối ngày',v_inhouse,NULL,NULL,NULL,0,''
        UNION ALL SELECT '3-1',3,'Công suất phòng (OCC)/%',v_occ,NULL,NULL,NULL,1,CONCAT(FORMAT(v_occ, 2), '%')
        UNION ALL SELECT '4-1',4,'Giá phòng bình quân (ADR)',v_adr,NULL,NULL,NULL,1,''
        UNION ALL SELECT '5-1',5,'Ý kiến khách hàng',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-1',6,'Tình trạng cơ sở vật chất',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-2',6,'Tình trạng cơ sở vật chất',1,NULL,NULL,NULL,1,'Đã hoàn tất'
        UNION ALL SELECT '7-1',7,'Đề xuất',NULL,NULL,NULL,NULL,1,''
    ) AS result_rows ORDER BY GroupIndex, CAST(SUBSTRING_INDEX(SortOrder, '-', -1) AS UNSIGNED);
END
SQL;
    }
};
