<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1) Fix MariaDB 10.4 crash (SIGSEGV) in rpt_laundry_invoices, rpt_breakage_invoices,
 *    and rpt_minibar_invoices caused by UNION ALL of two windowed CTE branches
 *    (`summary_output` and `detail_output` with `SUM(...) OVER ()`).
 *    Splitting into `IF COALESCE(p_show_details, 0) = 1 THEN ... ELSE ... END IF;`
 *    keeps identical columns, rows, and totals on both MariaDB 10.4 and MySQL 8.
 *
 * 2) Fix rpt_cancelled_bookings (p_show_room_info = 1) dropping cancelled bookings
 *    with zero rooms (e.g. GAL49) due to INNER JOIN booking_rooms instead of LEFT JOIN.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $this->fixHkInvoiceProcedure($db, 'rpt_laundry_invoices', 'LA');
        $this->fixHkInvoiceProcedure($db, 'rpt_breakage_invoices', 'BR');
        $this->fixHkInvoiceProcedure($db, 'rpt_minibar_invoices', 'MB');
        $this->fixCancelledBookingsProcedure($db);
    }

    public function down(): void
    {
        // Intentionally left empty to avoid reintroducing MariaDB crashes or missing rows.
    }

    private function fixHkInvoiceProcedure($db, string $procName, string $outlet): void
    {
        $exists = $db->select(
            'SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = \'PROCEDURE\' AND ROUTINE_NAME = ?',
            [$procName]
        );
        if (! $exists) {
            return;
        }

        $row = $db->selectOne("SHOW CREATE PROCEDURE `{$procName}`");
        if (! $row) {
            return;
        }
        $sql = (string) ($row->{'Create Procedure'} ?? '');

        $oldTailPattern = '/,\s*summary_output\s+AS\s*\(.*?UNION\s+ALL\s+SELECT\s+\*\s+FROM\s+detail_output\s+ORDER\s+BY\s+Status\s+ASC,\s*STT\s+ASC,\s*DetailSTT\s+ASC\s*;\s*END\s*$/is';
        if (! preg_match($oldTailPattern, $sql)) {
            return;
        }

        $baseBody = preg_replace('/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?PROCEDURE\s+/i', 'CREATE PROCEDURE ', $sql);
        $baseBody = preg_replace('/^CREATE\s+PROCEDURE\s+`[^`]+`\s*/i', "CREATE PROCEDURE `{$procName}` ", $baseBody);
        $baseBody = preg_replace('/\bWITH\s+RECURSIVE\b/i', 'WITH RECURSIVE', $baseBody);

        // Build clean single-branch queries without UNION ALL across windowed CTEs.
        $ctePrefix = preg_replace($oldTailPattern, '', $baseBody);
        $startWithPos = stripos($ctePrefix, 'WITH RECURSIVE');
        if ($startWithPos === false) {
            return;
        }
        $header = substr($ctePrefix, 0, $startWithPos);
        $ctes = substr($ctePrefix, $startWithPos);

        $summarySelect = <<<'SQL'
    SELECT
        fb.STT,
        fb.BillMa,
        CAST(fb.BillMa AS CHAR(50)) AS BillGroupKey,
        CAST(NULL AS UNSIGNED) AS DetailSTT,
        fb.BookingId,
        fb.Room,
        fb.Guest,
        fb.DescriptionServive,
        fb.CorrectReason,
        fb.Product,
        fb.TotalAmount,
        fb.DiscountAmount,
        fb.NetAmount,
        fb.PaymentID,
        fb.BillNote,
        fb.Username,
        fb.Ca,
        fb.HTTT,
        fb.OpenTime,
        fb.DateGroup,
        fb.Status,
        CAST('' AS CHAR(150)) AS ItemName,
        CAST(0 AS DECIMAL(10, 2)) AS ItemQuantity,
        CAST(0 AS DECIMAL(15, 2)) AS ItemRate,
        CAST(0 AS DECIMAL(15, 2)) AS ItemAmount,
        CAST(0 AS DECIMAL(15, 2)) AS ItemDiscount,
        CAST(0 AS DECIMAL(15, 2)) AS ItemTotal,
        fb.ProductItems,
        SUM(fb.TotalAmount) OVER () AS ReportTotalAmount,
        SUM(fb.DiscountAmount) OVER () AS ReportDiscountAmount,
        SUM(fb.NetAmount) OVER () AS ReportNetAmount
    FROM filtered_bills fb
    ORDER BY fb.Status ASC, fb.STT ASC;
SQL;

        $detailSelect = <<<'SQL'
    ,
    detail_lines AS (
        SELECT
            fb.STT,
            fb.BillMa,
            CAST(fb.BillMa AS CHAR(50)) AS BillGroupKey,
            ROW_NUMBER() OVER (ORDER BY fb.Status ASC, fb.STT ASC, d.DetailId ASC, d.MaProduct ASC, d.Product ASC) AS DetailSTT,
            fb.BookingId,
            fb.Room,
            fb.Guest,
            fb.DescriptionServive,
            fb.CorrectReason,
            fb.Product,
            fb.TotalAmount,
            fb.DiscountAmount,
            fb.NetAmount,
            fb.PaymentID,
            fb.BillNote,
            fb.Username,
            fb.Ca,
            fb.HTTT,
            fb.OpenTime,
            fb.DateGroup,
            fb.Status,
            TRIM(d.Product) AS ItemName,
            COALESCE(d.Quantity, 0) AS ItemQuantity,
            CASE WHEN fb.Status = 'Correct' AND d.TotalAmount < 0
                 THEN -ABS(COALESCE(d.Rate, 0))
                 ELSE COALESCE(d.Rate, 0) END AS ItemRate,
            CAST(COALESCE(d.TotalAmount, 0) + COALESCE(d.DiscountAmount, 0) - COALESCE(d.IncreaseAmount, 0) AS DECIMAL(15, 2)) AS ItemAmount,
            CAST(COALESCE(d.DiscountAmount, 0) - COALESCE(d.IncreaseAmount, 0) AS DECIMAL(15, 2)) AS ItemDiscount,
            CAST(COALESCE(d.TotalAmount, 0) AS DECIMAL(15, 2)) AS ItemTotal,
            fb.ProductItems
        FROM filtered_bills fb
        JOIN housekeeping_service_bill_details d
            ON d.BillId = fb.BillMa
           AND (d.Deleted IN (0, 2) OR (fb.BillEdit = 1 AND d.Deleted = 1))
    )
    SELECT
        dl.*,
        SUM(dl.ItemAmount) OVER () AS ReportTotalAmount,
        SUM(dl.ItemDiscount) OVER () AS ReportDiscountAmount,
        SUM(dl.ItemTotal) OVER () AS ReportNetAmount
    FROM detail_lines dl
    ORDER BY dl.Status ASC, dl.STT ASC, dl.DetailSTT ASC;
SQL;

        $newProcedure = $header
            . "IF COALESCE(p_show_details, 0) = 1 THEN\n"
            . $ctes . "\n" . $detailSelect . "\n"
            . "ELSE\n"
            . $ctes . "\n" . $summarySelect . "\n"
            . "END IF;\nEND";

        $db->unprepared("DROP PROCEDURE IF EXISTS `{$procName}`");
        $db->unprepared($newProcedure);
    }

    private function fixCancelledBookingsProcedure($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_cancelled_bookings`');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_cancelled_bookings`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_show_room_info TINYINT,
    IN p_view_type VARCHAR(20),
    IN p_booking_id BIGINT
)
    READS SQL DATA
BEGIN
    IF COALESCE(p_show_room_info, 0) = 1 THEN
        SELECT
            'room' AS RowType,
            1 AS PeriodGroup,
            l.id AS CancellationId,
            CONCAT(
                b.id, '|', DATE_FORMAT(l.cancelled_at, '%Y%m%d%H%i%s'), '|',
                COALESCE(l.cancelled_by_username, ''), '|',
                COALESCE(NULLIF(l.note, ''), cr.name, br.reason, '')
            ) AS CancellationGroup,
            b.id AS BookingId,
            CONCAT(COALESCE(hs.prefix_booking_id, 'GAL'), b.id) AS BookingCode,
            b.booking_name AS BookingName,
            c.name AS Company,
            DATE_FORMAT(b.booking_date, '%d/%m/%Y') AS BookingDate,
            DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS BookingArrivalDate,
            DATE_FORMAT(b.departure_date, '%d/%m/%Y') AS BookingDepartureDate,
            DATE_FORMAT(l.cancelled_at, '%d/%m/%Y') AS CancelDate,
            TIME_FORMAT(l.cancelled_at, '%H:%i') AS CancelTime,
            l.cancelled_by_username AS CancelledBy,
            COALESCE(NULLIF(l.note, ''), cr.name, br.reason, '') AS CancelReason,
            DATEDIFF(COALESCE(br.arrival_date, b.arrival_date), DATE(l.cancelled_at)) AS DaysCancelBefore,
            rs.name AS BookingStatus,
            hs.division AS Division,
            br.id AS RoomId,
            br.room_number AS Room,
            rc.code AS RoomType,
            CASE WHEN br.id IS NULL THEN NULL ELSE DATE_FORMAT(br.arrival_date, '%d/%m/%Y') END AS RoomArrivalDate,
            CASE WHEN br.id IS NULL THEN NULL ELSE DATE_FORMAT(COALESCE(
                DATE_ADD(br.arrival_date, INTERVAL br.NumOfDays DAY),
                br.CheckoutDate,
                br.departure_date
            ), '%d/%m/%Y') END AS RoomDepartureDate,
            br.rate AS Rate,
            br.adults AS Adult,
            br.babies AS Baby,
            br.children_qty AS Child,
            CASE WHEN br.id IS NULL THEN 0 ELSE 1 END AS RoomCount,
            COALESCE(r.is_internal, 0) AS IsInternal
        FROM booking_cancel_logs AS l
        INNER JOIN bookings AS b ON b.id = l.booking_id
        LEFT JOIN booking_rooms AS br ON br.booking_id = b.id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN cancel_reasons AS cr ON cr.id = l.cancel_reason_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        WHERE l.cancel_type = 'booking'
          AND b.status = 3
          AND l.id = (
              SELECT MAX(active_log.id)
              FROM booking_cancel_logs AS active_log
              WHERE active_log.booking_id = b.id
                AND active_log.cancel_type = 'booking'
          )
          AND COALESCE(r.is_internal, 0) = 0
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (
              (COALESCE(p_view_type, 'CancelDate') = 'ArrivalDate'
                  AND (
                      (br.id IS NULL AND b.arrival_date BETWEEN p_from_date AND p_to_date)
                      OR (br.arrival_date BETWEEN p_from_date AND p_to_date AND br.status = 3)
                  ))
              OR
              (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate'
                  AND DATE(l.cancelled_at) BETWEEN p_from_date AND p_to_date)
          )
        ORDER BY l.cancelled_at, b.id, br.room_number, br.id;
    ELSE
        SELECT
            'booking' AS RowType,
            1 AS PeriodGroup,
            l.id AS CancellationId,
            CAST(l.id AS CHAR) AS CancellationGroup,
            b.id AS BookingId,
            CONCAT(COALESCE(hs.prefix_booking_id, 'GAL'), b.id) AS BookingCode,
            b.booking_name AS BookingName,
            c.name AS Company,
            DATE_FORMAT(b.booking_date, '%d/%m/%Y') AS BookingDate,
            DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS BookingArrivalDate,
            DATE_FORMAT(b.departure_date, '%d/%m/%Y') AS BookingDepartureDate,
            DATE_FORMAT(l.cancelled_at, '%d/%m/%Y') AS CancelDate,
            TIME_FORMAT(l.cancelled_at, '%H:%i') AS CancelTime,
            l.cancelled_by_username AS CancelledBy,
            COALESCE(NULLIF(l.note, ''), cr.name, '') AS CancelReason,
            DATEDIFF(b.arrival_date, DATE(l.cancelled_at)) AS DaysCancelBefore,
            rs.name AS BookingStatus,
            hs.division AS Division,
            NULL AS RoomId,
            NULL AS Room,
            NULL AS RoomType,
            NULL AS RoomArrivalDate,
            NULL AS RoomDepartureDate,
            NULL AS Rate,
            NULL AS Adult,
            NULL AS Baby,
            NULL AS Child,
            COALESCE(room_counts.RoomCount, 0) AS RoomCount,
            0 AS IsInternal
        FROM booking_cancel_logs AS l
        INNER JOIN bookings AS b ON b.id = l.booking_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN cancel_reasons AS cr ON cr.id = l.cancel_reason_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN (
            SELECT
                counted_room.booking_id,
                COUNT(DISTINCT counted_room.id) AS RoomCount
            FROM booking_rooms AS counted_room
            LEFT JOIN rooms AS physical_room ON physical_room.room_number = counted_room.room_number
            WHERE COALESCE(physical_room.is_internal, 0) = 0
            GROUP BY counted_room.booking_id
        ) AS room_counts ON room_counts.booking_id = b.id
        WHERE l.cancel_type = 'booking'
          AND b.status = 3
          AND l.id = (
              SELECT MAX(active_log.id)
              FROM booking_cancel_logs AS active_log
              WHERE active_log.booking_id = b.id
                AND active_log.cancel_type = 'booking'
          )
          AND (
              (COALESCE(p_view_type, 'CancelDate') = 'ArrivalDate' AND b.arrival_date BETWEEN p_from_date AND p_to_date)
              OR (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate' AND DATE(l.cancelled_at) BETWEEN p_from_date AND p_to_date)
          )
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (
              NOT EXISTS (
                  SELECT 1 FROM booking_rooms AS any_room
                  WHERE any_room.booking_id = b.id
              )
              OR EXISTS (
                  SELECT 1
                  FROM booking_rooms AS eligible_room
                  LEFT JOIN rooms AS eligible_physical_room
                    ON eligible_physical_room.room_number = eligible_room.room_number
                  WHERE eligible_room.booking_id = b.id
                    AND COALESCE(eligible_physical_room.is_internal, 0) = 0
              )
          )
        ORDER BY l.cancelled_at, b.id;
    END IF;
END
SQL);
    }
};
