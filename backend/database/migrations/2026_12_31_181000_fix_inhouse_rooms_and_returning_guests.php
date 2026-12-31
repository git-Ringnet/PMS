<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R623 (`rpt_inhouse_rooms` + `INHOUSE_ROOMS_STANDARD` #4) &
 * R619 (`rpt_returning_guests` + `RETURNING_GUESTS_STANDARD` #23):
 *
 * 1. R623:
 *    - active_room_guests: handle g.status = 2 with NULL actual_checkout_date AND exact
 *      DATE(g.actual_checkout_date) <= e.stay_date (keeping day-use exception); keep single
 *      fallback primary guest when all guests checked out so a room with has_room_night = 1
 *      is never dropped.
 *    - DayRoomCount: add IF(arg.guest_rank = 1, 1, 0) (adult) / 0 (child); compute
 *      room_type_totals & room_total with COUNT(DISTINCT StayDateSort, RentalRoomId);
 *      sync report_data_sources.field_schema & templates (content_json + content_html).
 *    - NoShowLate ('X'): no-show w/ charge, late check-in w/ charge, early check-out w/ charge
 *      (planned_departure_date > checkout), preserving existing in-house overrun guard.
 *    - Empirical catch (G0000166 on 2026-09-12): include br.status = 0 late check-in rooms with
 *      has_room_night = 1 on rd.stay_date = v_system_date even when arrival_date = checkout_date.
 *    - Decouple .rate-col and .detail-col CSS selectors in INHOUSE_ROOMS_STANDARD.
 *
 * 2. R619:
 *    - room_revenue: add COALESCE(sb.Status, 1) <> 3.
 *    - base_raw: add br.status <> 100 so room-move legs never count twice.
 *    - Clean GuestKey (DOC: normalized passport/id_number, or safe ND: name|dob fallback)
 *      alongside clean display Passport.
 *    - Gaps-and-islands visit_seq (PARTITION BY guest_key, booking_id) so TH1 counts as
 *      separate visits while room moves & overlapping rooms in the same booking stay 1 visit.
 *    - Sync report_data_sources.field_schema & templates (groupBy/data-group-by/distinct_count
 *      from Passport -> GuestKey while keeping {{row.Passport}} display untouched).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->recreateProcedure('rpt_inhouse_rooms', $this->inhouseRoomsUpSql());
        $this->recreateProcedure('rpt_returning_guests', $this->returningGuestsUpSql());

        $this->appendFieldSchema('INHOUSE_ROOMS', [
            'name' => 'DayRoomCount',
            'type' => 'integer',
            'nullable' => false,
        ]);
        $this->appendFieldSchema('RETURNING_GUESTS', [
            'name' => 'GuestKey',
            'type' => 'string',
            'nullable' => false,
        ]);

        $this->patchInhouseRoomsTemplate(false);
        $this->patchReturningGuestsTemplate(false);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->patchInhouseRoomsTemplate(true);
        $this->patchReturningGuestsTemplate(true);

        $this->removeFieldSchema('INHOUSE_ROOMS', 'DayRoomCount');
        $this->removeFieldSchema('RETURNING_GUESTS', 'GuestKey');

        $this->recreateProcedure('rpt_inhouse_rooms', $this->inhouseRoomsDownSql());
        $this->recreateProcedure('rpt_returning_guests', $this->returningGuestsDownSql());
    }

    private function recreateProcedure(string $name, string $sql): void
    {
        $sql = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE\s+/i', 'CREATE PROCEDURE ', ltrim($sql)) ?? $sql;
        DB::unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
        DB::unprepared($sql);
    }

    private function appendFieldSchema(string $code, array $field): void
    {
        $row = DB::table('report_data_sources')->where('code', $code)->first(['id', 'field_schema']);
        if (! $row) {
            return;
        }

        $schema = json_decode((string) ($row->field_schema ?? '[]'), true);
        if (! is_array($schema)) {
            $schema = [];
        }

        foreach ($schema as $item) {
            if (is_array($item) && ($item['name'] ?? null) === $field['name']) {
                return;
            }
        }

        $schema[] = $field;
        DB::table('report_data_sources')->where('id', $row->id)->update([
            'field_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function removeFieldSchema(string $code, string $fieldName): void
    {
        $row = DB::table('report_data_sources')->where('code', $code)->first(['id', 'field_schema']);
        if (! $row) {
            return;
        }

        $schema = json_decode((string) ($row->field_schema ?? '[]'), true);
        if (! is_array($schema)) {
            return;
        }

        $filtered = array_values(array_filter(
            $schema,
            static fn ($item): bool => ! is_array($item) || ($item['name'] ?? null) !== $fieldName
        ));

        DB::table('report_data_sources')->where('id', $row->id)->update([
            'field_schema' => json_encode($filtered, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function patchInhouseRoomsTemplate(bool $rollback): void
    {
        $rows = DB::table('templates')->where('report', 'INHOUSE_ROOMS_STANDARD')->get(['id', 'content_json', 'content_html', 'css']);
        foreach ($rows as $row) {
            $json = (string) ($row->content_json ?? '');
            $html = (string) ($row->content_html ?? '');
            $css = (string) ($row->css ?? '');

            if (! $rollback) {
                $replaceBindings = static function (string $s): string {
                    return str_replace(
                        [
                            'aggregate.rows.distinct_count.RentalRoomId|number',
                            'aggregate.rows.distinct_count.RentalRoomId',
                            'group.distinct.RentalRoomId|number',
                            'group.distinct.RentalRoomId',
                        ],
                        [
                            'aggregate.rows.sum.DayRoomCount|number',
                            'aggregate.rows.sum.DayRoomCount|number',
                            'group.sum.DayRoomCount|number',
                            'group.sum.DayRoomCount|number',
                        ],
                        $s
                    );
                };
                $json = $replaceBindings($json);
                $html = $replaceBindings($html);

                $css = str_replace(
                    [
                        ".inhouse-wrap.detail-visible-1 .rate-col,\n",
                        ".inhouse-wrap.detail-visible-true .rate-col,\n",
                        ".inhouse-wrap.rate-visible-1 .detail-col,\n",
                        ".inhouse-wrap.rate-visible-true .detail-col,\n",
                        ".inhouse-wrap.detail-visible-1 .rate-col,\r\n",
                        ".inhouse-wrap.detail-visible-true .rate-col,\r\n",
                        ".inhouse-wrap.rate-visible-1 .detail-col,\r\n",
                        ".inhouse-wrap.rate-visible-true .detail-col,\r\n",
                    ],
                    '',
                    $css
                );
                $css = str_replace(
                    ".inhouse-wrap.rate-visible-true .rate-col,\n.inhouse-wrap.detail-visible-1 .detail-col,",
                    ".inhouse-wrap.rate-visible-true .rate-col { display: table-cell; }\n.inhouse-wrap.detail-visible-1 .detail-col,",
                    $css
                );
                $css = str_replace(
                    ".inhouse-wrap.rate-visible-true .rate-col,\r\n.inhouse-wrap.detail-visible-1 .detail-col,",
                    ".inhouse-wrap.rate-visible-true .rate-col { display: table-cell; }\r\n.inhouse-wrap.detail-visible-1 .detail-col,",
                    $css
                );
            } else {
                $html = str_replace(
                    [
                        'aggregate.rows.sum.DayRoomCount|number',
                        'group.sum.DayRoomCount|number',
                        'group.sum.DayRoomCount',
                    ],
                    [
                        'aggregate.rows.distinct_count.RentalRoomId|number',
                        'group.distinct.RentalRoomId',
                        'group.distinct.RentalRoomId',
                    ],
                    $html
                );
                $json = str_replace(
                    [
                        'aggregate.rows.sum.DayRoomCount|number',
                        'aggregate.rows.sum.DayRoomCount',
                        'group.sum.DayRoomCount|number',
                        'group.sum.DayRoomCount',
                    ],
                    [
                        'aggregate.rows.distinct_count.RentalRoomId',
                        'aggregate.rows.distinct_count.RentalRoomId',
                        'group.distinct.RentalRoomId',
                        'group.distinct.RentalRoomId',
                    ],
                    $json
                );

                $decoupledCss = ".inhouse-wrap.rate-visible-1 .rate-col,\n.inhouse-wrap.rate-visible-true .rate-col { display: table-cell; }\n.inhouse-wrap.detail-visible-1 .detail-col,\n.inhouse-wrap.detail-visible-true .detail-col { display: table-cell; }";
                $coupledCss = ".inhouse-wrap.rate-visible-1 .rate-col,\n.inhouse-wrap.rate-visible-true .rate-col,\n.inhouse-wrap.detail-visible-1 .rate-col,\n.inhouse-wrap.detail-visible-true .rate-col,\n.inhouse-wrap.rate-visible-1 .detail-col,\n.inhouse-wrap.rate-visible-true .detail-col,\n.inhouse-wrap.detail-visible-1 .detail-col,\n.inhouse-wrap.detail-visible-true .detail-col { display: table-cell; }";
                $css = str_replace($decoupledCss, $coupledCss, $css);
            }

            DB::table('templates')->where('id', $row->id)->update([
                'content_json' => $json,
                'content_html' => $html,
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function patchReturningGuestsTemplate(bool $rollback): void
    {
        $rows = DB::table('templates')->where('report', 'RETURNING_GUESTS_STANDARD')->get(['id', 'content_json', 'content_html']);
        foreach ($rows as $row) {
            $json = (string) ($row->content_json ?? '');
            $html = (string) ($row->content_html ?? '');

            $from = $rollback ? 'GuestKey' : 'Passport';
            $to = $rollback ? 'Passport' : 'GuestKey';

            $json = str_replace(
                [
                    '"field":"' . $from . '"',
                    '"field": "' . $from . '"',
                    '"groupBy":"' . $from . '"',
                    '"groupBy": "' . $from . '"',
                    'aggregate.rows.distinct_count.' . $from,
                    'data-group-by="' . $from . '"',
                    'data-group-field="' . $from . '"',
                ],
                [
                    '"field":"' . $to . '"',
                    '"field": "' . $to . '"',
                    '"groupBy":"' . $to . '"',
                    '"groupBy": "' . $to . '"',
                    'aggregate.rows.distinct_count.' . $to,
                    'data-group-by="' . $to . '"',
                    'data-group-field="' . $to . '"',
                ],
                $json
            );

            $html = str_replace(
                [
                    'data-group-by="' . $from . '"',
                    'data-group-field="' . $from . '"',
                    'aggregate.rows.distinct_count.' . $from,
                ],
                [
                    'data-group-by="' . $to . '"',
                    'data-group-field="' . $to . '"',
                    'aggregate.rows.distinct_count.' . $to,
                ],
                $html
            );

            DB::table('templates')->where('id', $row->id)->update([
                'content_json' => $json,
                'content_html' => $html,
                'updated_at' => now(),
            ]);
        }
    }

    private function inhouseRoomsUpSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_inhouse_rooms`(
    IN p_from_date DATE, IN p_to_date DATE, IN p_actual TINYINT,
    IN p_room_class_id BIGINT, IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100), IN p_company_id BIGINT, IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT, IN p_show_detail TINYINT,
    IN p_show_room_rate TINYINT, IN p_vat TINYINT, IN p_no_vat TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    DECLARE v_actual TINYINT;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());
    SET v_actual = IF(p_actual IS NULL, IF(p_from_date > v_system_date, 0, 1), p_actual);

    WITH RECURSIVE report_dates AS (
        SELECT p_from_date AS stay_date
        FROM DUAL
        WHERE p_from_date IS NOT NULL AND p_to_date IS NOT NULL AND p_from_date <= p_to_date
        UNION ALL
        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY)
        FROM report_dates
        WHERE stay_date < p_to_date
    ),
    room_night_agg AS (
        SELECT br_id, stay_date, night_rate
        FROM (
            SELECT sb.RentalRoomId1 AS br_id,
                   DATE(sb.Date) AS stay_date,
                   rnb.rate AS night_rate,
                   ROW_NUMBER() OVER (PARTITION BY sb.RentalRoomId1, DATE(sb.Date) ORDER BY sb.Ma DESC) AS rn
            FROM service_bills AS sb
            INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
            WHERE p_from_date IS NOT NULL
              AND p_to_date IS NOT NULL
              AND sb.Date >= p_from_date
              AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
              AND sb.ServiceId = 'RM'
              AND COALESCE(sb.Edit, 0) = 0
              AND COALESCE(sb.Status, 1) <> 3
        ) AS ranked_rn
        WHERE rn = 1
    ),
    room_days AS (
        SELECT br.id, d.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE(rna.night_rate, br.rate) AS night_rate,
               IF(rna.br_id IS NOT NULL, 1, 0) AS has_room_night
        FROM booking_rooms AS br
        INNER JOIN report_dates AS d
            ON d.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY)))
        LEFT JOIN room_night_agg AS rna ON rna.br_id = br.id AND rna.stay_date = d.stay_date
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
        UNION
        SELECT br.id, rna.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE(rna.night_rate, br.rate) AS night_rate,
               1 AS has_room_night
        FROM room_night_agg AS rna
        INNER JOIN booking_rooms AS br ON br.id = rna.br_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
    ),
    base_eligible AS (
        SELECT br.id, rd.stay_date, rd.checkout_date, rd.night_rate, rd.has_room_night,
               br.booking_id, br.room_number, br.room_class_id,
               br.original_room_class_id, br.arrival_date, br.departure_date, br.CheckoutDate,
               br.arrival_time, br.departure_time, br.CheckoutTime, br.ActutalNumOfDays, br.status AS room_status,
               br.rate, br.adults, br.babies, br.children_qty, br.extra_bed_qty, br.breakfast,
               br.note AS room_note, b.booking_name, b.note AS booking_note, b.special_requests,
               b.company_id, b.registration_status_id, b.has_vat, b.is_day_use,
               c.name AS company_name, rs.name AS registration_status_name,
               rc.code AS room_type_code, rc.name AS room_type_name, orc.name AS original_room_type_name,
               r.area, r.orders AS room_order, r.is_internal,
               CASE
                   WHEN br.status = 4 AND rd.has_room_night = 1 THEN 'X'
                   WHEN rd.has_room_night = 1 AND EXISTS (
                       SELECT 1
                       FROM late_checkins AS lc_nsl
                       WHERE lc_nsl.booking_room_id = br.id
                         AND DATE(lc_nsl.late_checkin_date) < DATE(lc_nsl.actual_arrival_date)
                         AND rd.stay_date < DATE(lc_nsl.actual_arrival_date)
                   ) THEN 'X'
                   WHEN rd.has_room_night = 1
                        AND br.planned_departure_date IS NOT NULL
                        AND DATE(br.planned_departure_date) > DATE(COALESCE(br.CheckoutDate, DATE_ADD(COALESCE(br.actual_arrival_date, br.arrival_date), INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY)))
                        AND rd.stay_date >= DATE(COALESCE(br.CheckoutDate, DATE_ADD(COALESCE(br.actual_arrival_date, br.arrival_date), INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY)))
                   THEN 'X'
                   WHEN br.status = 1 AND rd.stay_date > DATE(br.arrival_date) + INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - 1, 0) DAY THEN 'X'
                   ELSE NULL
               END AS no_show_late,
               CASE
                   WHEN rd.stay_date = v_system_date AND br.status = 1 AND DATE(br.arrival_date) < rd.checkout_date
                        AND rd.checkout_date = v_system_date AND rd.has_room_night = 0 THEN 2
                   WHEN br.status = 1 AND (
                        (DATE(br.arrival_date) < rd.checkout_date AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                        OR (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND (rd.has_room_night = 1 OR (rd.stay_date = v_system_date AND COALESCE(br.is_day_use, 0) = 1)))
                        OR rd.has_room_night = 1
                   ) THEN 1
                   WHEN rd.stay_date <= v_system_date
                        AND (br.status IN (1, 2, 100) OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_ia WHERE lc_ia.booking_room_id = br.id AND DATE(lc_ia.late_checkin_date) = rd.stay_date)))
                        AND rd.has_room_night = 1 THEN 1
                   ELSE 0
               END AS inhouse_actual
        FROM booking_rooms AS br
        INNER JOIN room_days AS rd ON rd.id = br.id
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN booking_rooms AS nxt
            ON br.status = 100
           AND br.move_room IS NOT NULL
           AND br.move_room <> ''
           AND br.move_room <> '0'
           AND nxt.id = br.move_room
           AND nxt.id <> br.id
           AND nxt.booking_id = br.booking_id
           AND nxt.deleted_at IS NULL
        LEFT JOIN room_classes AS orc ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE br.deleted_at IS NULL
          AND COALESCE(b.status, 0) <> 3
          AND (COALESCE(b.status, 0) <> 4 OR rd.has_room_night = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(rs.is_availability, 1) = 1
          AND (
              br.status <> 100
              OR (
                  COALESCE(br.ActutalNumOfDays, 0) <> 0
                  AND rd.has_room_night = 1
                  AND (nxt.id IS NULL OR rd.stay_date < DATE(nxt.arrival_date))
              )
          )
          AND (br.status <> 4 OR rd.has_room_night = 1)
          AND (
              DATE(br.arrival_date) <> rd.checkout_date
              OR (rd.stay_date = DATE(br.arrival_date) AND (rd.has_room_night = 1 OR (COALESCE(v_actual, 0) <> 0 AND COALESCE(br.is_day_use, 0) = 1 AND br.status = 1)))
              OR (rd.has_room_night = 1 AND EXISTS (SELECT 1 FROM late_checkins AS lc_sd WHERE lc_sd.booking_room_id = br.id AND DATE(lc_sd.late_checkin_date) = rd.stay_date))
          )
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND (
              (COALESCE(p_vat, 0) = 1 AND COALESCE(p_no_vat, 0) = 0 AND COALESCE(b.has_vat, 0) = 1)
              OR (COALESCE(p_vat, 0) = 0 AND COALESCE(p_no_vat, 0) = 1 AND COALESCE(b.has_vat, 0) = 0)
              OR (COALESCE(p_vat, 0) = COALESCE(p_no_vat, 0))
          )
          AND (
              (rd.stay_date < v_system_date AND rd.has_room_night = 1 AND (br.status IN (1, 2, 4, 100) OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_p WHERE lc_p.booking_room_id = br.id AND DATE(lc_p.late_checkin_date) = rd.stay_date))))
              OR (rd.stay_date = v_system_date AND (
                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND ((rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100)) OR (COALESCE(v_actual, 0) <> 0 AND COALESCE(br.is_day_use, 0) = 1 AND br.status = 1)))
                  OR (rd.has_room_night = 1 AND br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_t0 WHERE lc_t0.booking_room_id = br.id AND DATE(lc_t0.late_checkin_date) = rd.stay_date))
                  OR (DATE(br.arrival_date) < rd.checkout_date AND (
                      (br.status = 1 AND rd.stay_date >= DATE(br.arrival_date) AND (rd.stay_date <= rd.checkout_date OR rd.has_room_night = 1))
                      OR (br.status = 0 AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                      OR (br.status IN (2, 4, 100) AND rd.has_room_night = 1)
                  ))
              ))
              OR (rd.stay_date > v_system_date AND (
                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4))
                  OR (DATE(br.arrival_date) < rd.checkout_date AND (
                      (br.status IN (0, 1) AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                      OR (br.status = 4 AND rd.has_room_night = 1)
                  ))
              ))
          )
    ),
    eligible AS (
        SELECT *
        FROM base_eligible
        WHERE (COALESCE(v_actual, 0) = 0 AND inhouse_actual <> 2)
           OR (COALESCE(v_actual, 0) <> 0 AND inhouse_actual IN (1, 2))
    ),
    active_room_guests_raw AS (
        SELECT
            e.id AS rental_room_id,
            e.stay_date,
            g.id AS brg_id,
            g.guest_id,
            g.is_primary,
            g.status AS guest_status,
            g.actual_checkout_date,
            g.breakfast AS guest_breakfast,
            CASE
                WHEN (g.status = 100 AND g.actual_checkout_date IS NOT NULL AND DATE(g.actual_checkout_date) <= e.stay_date) THEN 1
                WHEN (
                    g.status = 2
                    AND NOT (DATE(e.arrival_date) = e.checkout_date AND e.stay_date = DATE(e.arrival_date))
                    AND (
                        g.actual_checkout_date IS NULL
                        OR DATE(g.actual_checkout_date) <= e.stay_date
                    )
                ) THEN 1
                ELSE 0
            END AS is_checked_out_on_date
        FROM eligible AS e
        INNER JOIN booking_room_guests AS g
            ON g.booking_room_id = e.id
           AND g.status IN (0, 1, 2, 4, 100)
           AND (
               g.actual_arrival_date IS NULL
               OR DATE(g.actual_arrival_date) <= e.stay_date
               OR EXISTS (
                   SELECT 1 FROM late_checkins AS lc
                   WHERE lc.booking_room_id = e.id
                     AND DATE(lc.late_checkin_date) <= e.stay_date
                     AND DATE(lc.actual_arrival_date) >= DATE(g.actual_arrival_date)
               )
           )
    ),
    active_room_guests_counted AS (
        SELECT
            r.*,
            SUM(CASE WHEN r.is_checked_out_on_date = 0 THEN 1 ELSE 0 END) OVER (PARTITION BY r.rental_room_id, r.stay_date) AS not_out_cnt,
            ROW_NUMBER() OVER (
                PARTITION BY r.rental_room_id, r.stay_date
                ORDER BY r.is_primary DESC,
                         COALESCE(r.actual_checkout_date, '1900-01-01') DESC,
                         r.brg_id ASC
            ) AS fallback_rank
        FROM active_room_guests_raw AS r
    ),
    active_room_guests AS (
        SELECT
            c.rental_room_id,
            c.stay_date,
            c.brg_id,
            c.guest_id,
            c.guest_breakfast,
            ROW_NUMBER() OVER (
                PARTITION BY c.rental_room_id, c.stay_date
                ORDER BY c.is_checked_out_on_date ASC,
                         c.is_primary DESC,
                         CASE c.guest_status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 WHEN 100 THEN 3 ELSE 4 END,
                         c.brg_id ASC
            ) AS guest_rank,
            SUM(CASE WHEN c.is_checked_out_on_date = 0 THEN 1 ELSE 0 END) OVER (PARTITION BY c.rental_room_id, c.stay_date) AS active_adult_cnt
        FROM active_room_guests_counted AS c
        WHERE c.is_checked_out_on_date = 0
           OR (c.not_out_cnt = 0 AND c.fallback_rank = 1)
    ),
    child_links AS (
        SELECT
            brc.booking_child_id,
            brc.booking_room_id,
            MAX(brc.status) AS link_status
        FROM booking_room_children AS brc
        GROUP BY brc.booking_child_id, brc.booking_room_id
    ),
    child_room_map AS (
        SELECT
            cl.booking_child_id,
            cl.booking_room_id,
            cl.link_status AS eff_status
        FROM child_links AS cl
        UNION ALL
        SELECT
            bc0.id AS booking_child_id,
            bc0.booking_room_id,
            bc0.child_status AS eff_status
        FROM booking_children AS bc0
        WHERE bc0.booking_room_id IS NOT NULL
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc0.id
          )
    ),
    stay_rows AS (
        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y') AS StayDateGroup,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name) AS Booking,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id) AS BookingCode,
               e.booking_id AS BookingId,
               e.booking_id AS RegisterId,
               e.id AS RentalRoomId,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.room_number, '') ELSE NULL END AS Room,
               CASE WHEN arg.guest_rank = 1 THEN e.room_type_code ELSE NULL END AS RoomTypeCode,
               CASE WHEN arg.guest_rank = 1 THEN e.room_type_name ELSE NULL END AS RoomType,
               CASE WHEN arg.guest_rank = 1 THEN e.original_room_type_name ELSE NULL END AS RoomTypeOriginal,
               TRIM(CONCAT_WS(' ', NULLIF(gu.title, ''), gu.full_name)) AS GuestName,
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))) AS ArrivalDate,
               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END, '%H:%i')))) AS DepartureDate,
               DATE_FORMAT(e.CheckoutDate, '%d/%m/%Y') AS ActualDepartureDate,
               CASE WHEN arg.guest_rank = 1 THEN e.extra_bed_qty ELSE NULL END AS ExtraBed,
               CASE WHEN arg.guest_rank = 1 THEN e.ActutalNumOfDays ELSE NULL END AS RoomNight,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(NULLIF(arg.active_adult_cnt, 0), COALESCE(e.adults, 0)) ELSE NULL END AS Adult,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.babies, 0) ELSE NULL END AS Infant,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) ELSE NULL END AS Child,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE 0 END AS ChildTotal,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE NULL END AS ChildTotalDisplay,
               CASE WHEN arg.guest_rank = 1 THEN CONCAT(COALESCE(NULLIF(arg.active_adult_cnt, 0), COALESCE(e.adults, 0)), ' / ', COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0)) ELSE NULL END AS AdultChild,
               CASE WHEN arg.guest_rank = 1 AND COALESCE(p_show_room_rate, 0) = 1 THEN e.night_rate ELSE NULL END AS Rate,
               CASE WHEN COALESCE(p_show_detail, 0) = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,
               CASE WHEN arg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',
                   NULLIF((
                       SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                       FROM booking_room_special_requests AS brsr
                       INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                       WHERE brsr.booking_room_id = e.id
                         AND sr.code <> 'BF'
                   ), ''),
                   IF(COALESCE(arg.guest_breakfast, e.breakfast, 0) = 1, 'BF', NULL)
               ), '') ELSE NULL END AS Special,
               COALESCE(NULLIF(e.room_note, ''), e.booking_note) AS Note,
               TRIM(COALESCE(e.booking_note, '')) AS BookingNote,
               COALESCE(e.company_id, 0) AS CompanyId,
               e.company_name AS Company,
               e.registration_status_name AS BookingStatusName,
               IF(arg.guest_rank = 1, 1, 0) AS IsMainGuest,
               IF(arg.guest_rank = 1, 1, 0) AS DayRoomCount,
               e.inhouse_actual AS InhouseActual,
               e.room_type_code AS SummaryRoomTypeCode,
               e.room_order AS RoomOrder,
               e.stay_date AS StayDateSort
        FROM eligible AS e
        INNER JOIN active_room_guests AS arg ON arg.rental_room_id = e.id AND arg.stay_date = e.stay_date
        INNER JOIN guests AS gu ON gu.id = arg.guest_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR arg.guest_rank = 1)

        UNION ALL

        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y'),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id),
               e.booking_id,
               e.booking_id,
               e.id,
               NULL,
               NULL,
               NULL,
               NULL,
               TRIM(CONCAT_WS(' ', NULLIF(ch.title, ''), ch.full_name)),
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))),
               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END, '%H:%i')))),
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               0,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               TRIM(COALESCE(e.booking_note, '')),
               COALESCE(e.company_id, 0),
               e.company_name,
               NULL,
               -1,
               0,
               e.inhouse_actual,
               e.room_type_code,
               e.room_order,
               e.stay_date
        FROM eligible AS e
        INNER JOIN child_room_map AS crm ON crm.booking_room_id = e.id AND crm.eff_status IN (0, 1, 2, 4, 100)
        INNER JOIN booking_children AS ch ON ch.id = crm.booking_child_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE COALESCE(p_show_main_guest, 1) = 0
    ),
    room_type_totals AS (
        SELECT SummaryRoomTypeCode, COUNT(DISTINCT StayDateSort, RentalRoomId) AS room_count
        FROM stay_rows
        WHERE IsMainGuest = 1
        GROUP BY SummaryRoomTypeCode
    ),
    room_total AS (
        SELECT COUNT(DISTINCT StayDateSort, RentalRoomId) AS room_count
        FROM stay_rows
        WHERE IsMainGuest = 1
    )
    SELECT stay_rows.*,
           ROUND(COALESCE(room_type_totals.room_count * 100 / NULLIF(room_total.room_count, 0), 0), 2) AS RoomTypePercent
    FROM stay_rows
    LEFT JOIN room_type_totals ON room_type_totals.SummaryRoomTypeCode = stay_rows.SummaryRoomTypeCode
    CROSS JOIN room_total
    ORDER BY stay_rows.StayDateSort, stay_rows.CompanyId, stay_rows.BookingId, stay_rows.RoomOrder, stay_rows.RentalRoomId, stay_rows.IsMainGuest DESC, stay_rows.GuestName;
END
SQL;
    }

    private function inhouseRoomsDownSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_inhouse_rooms`(
    IN p_from_date DATE, IN p_to_date DATE, IN p_actual TINYINT,
    IN p_room_class_id BIGINT, IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100), IN p_company_id BIGINT, IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT, IN p_show_detail TINYINT,
    IN p_show_room_rate TINYINT, IN p_vat TINYINT, IN p_no_vat TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    DECLARE v_actual TINYINT;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());
    SET v_actual = IF(p_actual IS NULL, IF(p_from_date > v_system_date, 0, 1), p_actual);

    WITH RECURSIVE report_dates AS (
        SELECT p_from_date AS stay_date
        FROM DUAL
        WHERE p_from_date IS NOT NULL AND p_to_date IS NOT NULL AND p_from_date <= p_to_date
        UNION ALL
        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY)
        FROM report_dates
        WHERE stay_date < p_to_date
    ),
    room_night_agg AS (
        SELECT br_id, stay_date, night_rate
        FROM (
            SELECT sb.RentalRoomId1 AS br_id,
                   DATE(sb.Date) AS stay_date,
                   rnb.rate AS night_rate,
                   ROW_NUMBER() OVER (PARTITION BY sb.RentalRoomId1, DATE(sb.Date) ORDER BY sb.Ma DESC) AS rn
            FROM service_bills AS sb
            INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
            WHERE p_from_date IS NOT NULL
              AND p_to_date IS NOT NULL
              AND sb.Date >= p_from_date
              AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
              AND sb.ServiceId = 'RM'
              AND COALESCE(sb.Edit, 0) = 0
              AND COALESCE(sb.Status, 1) <> 3
        ) AS ranked_rn
        WHERE rn = 1
    ),
    room_days AS (
        SELECT br.id, d.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE(rna.night_rate, br.rate) AS night_rate,
               IF(rna.br_id IS NOT NULL, 1, 0) AS has_room_night
        FROM booking_rooms AS br
        INNER JOIN report_dates AS d
            ON d.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY)))
        LEFT JOIN room_night_agg AS rna ON rna.br_id = br.id AND rna.stay_date = d.stay_date
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
        UNION
        SELECT br.id, rna.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE(rna.night_rate, br.rate) AS night_rate,
               1 AS has_room_night
        FROM room_night_agg AS rna
        INNER JOIN booking_rooms AS br ON br.id = rna.br_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
    ),
    base_eligible AS (
        SELECT br.id, rd.stay_date, rd.checkout_date, rd.night_rate, rd.has_room_night,
               br.booking_id, br.room_number, br.room_class_id,
               br.original_room_class_id, br.arrival_date, br.departure_date, br.CheckoutDate,
               br.arrival_time, br.departure_time, br.CheckoutTime, br.ActutalNumOfDays, br.status AS room_status,
               br.rate, br.adults, br.babies, br.children_qty, br.extra_bed_qty, br.breakfast,
               br.note AS room_note, b.booking_name, b.note AS booking_note, b.special_requests,
               b.company_id, b.registration_status_id, b.has_vat, b.is_day_use,
               c.name AS company_name, rs.name AS registration_status_name,
               rc.code AS room_type_code, rc.name AS room_type_name, orc.name AS original_room_type_name,
               r.area, r.orders AS room_order, r.is_internal,
               CASE
                   WHEN br.status = 4 AND rd.has_room_night = 1 THEN 'X'
                   WHEN br.status = 1 AND rd.stay_date > DATE(br.arrival_date) + INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - 1, 0) DAY THEN 'X'
                   ELSE NULL
               END AS no_show_late,
               CASE
                   WHEN rd.stay_date = v_system_date AND br.status = 1 AND DATE(br.arrival_date) < rd.checkout_date
                        AND rd.checkout_date = v_system_date AND rd.has_room_night = 0 THEN 2
                   WHEN br.status = 1 AND (
                        (DATE(br.arrival_date) < rd.checkout_date AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                        OR (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND (rd.has_room_night = 1 OR (rd.stay_date = v_system_date AND COALESCE(br.is_day_use, 0) = 1)))
                        OR rd.has_room_night = 1
                   ) THEN 1
                   WHEN rd.stay_date < v_system_date AND (br.status IN (1, 2, 100) OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_ia WHERE lc_ia.booking_room_id = br.id AND DATE(lc_ia.late_checkin_date) = rd.stay_date))) AND rd.has_room_night = 1 THEN 1
                   WHEN rd.stay_date = v_system_date AND br.status IN (1, 2, 100) AND rd.has_room_night = 1 THEN 1
                   ELSE 0
               END AS inhouse_actual
        FROM booking_rooms AS br
        INNER JOIN room_days AS rd ON rd.id = br.id
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN booking_rooms AS nxt
            ON br.status = 100
           AND br.move_room IS NOT NULL
           AND br.move_room <> ''
           AND br.move_room <> '0'
           AND nxt.id = br.move_room
           AND nxt.id <> br.id
           AND nxt.booking_id = br.booking_id
           AND nxt.deleted_at IS NULL
        LEFT JOIN room_classes AS orc ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE br.deleted_at IS NULL
          AND COALESCE(b.status, 0) <> 3
          AND (COALESCE(b.status, 0) <> 4 OR rd.has_room_night = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(rs.is_availability, 1) = 1
          AND (
              br.status <> 100
              OR (
                  COALESCE(br.ActutalNumOfDays, 0) <> 0
                  AND rd.has_room_night = 1
                  AND (nxt.id IS NULL OR rd.stay_date < DATE(nxt.arrival_date))
              )
          )
          AND (br.status <> 4 OR rd.has_room_night = 1)
          AND (
              DATE(br.arrival_date) <> rd.checkout_date
              OR (rd.stay_date = DATE(br.arrival_date) AND (rd.has_room_night = 1 OR (COALESCE(v_actual, 0) <> 0 AND COALESCE(br.is_day_use, 0) = 1 AND br.status = 1)))
              OR (rd.has_room_night = 1 AND EXISTS (SELECT 1 FROM late_checkins AS lc_sd WHERE lc_sd.booking_room_id = br.id AND DATE(lc_sd.late_checkin_date) = rd.stay_date))
          )
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND (
              (COALESCE(p_vat, 0) = 1 AND COALESCE(p_no_vat, 0) = 0 AND COALESCE(b.has_vat, 0) = 1)
              OR (COALESCE(p_vat, 0) = 0 AND COALESCE(p_no_vat, 0) = 1 AND COALESCE(b.has_vat, 0) = 0)
              OR (COALESCE(p_vat, 0) = COALESCE(p_no_vat, 0))
          )
          AND (
              (rd.stay_date < v_system_date AND rd.has_room_night = 1 AND (br.status IN (1, 2, 4, 100) OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_p WHERE lc_p.booking_room_id = br.id AND DATE(lc_p.late_checkin_date) = rd.stay_date))))
              OR (rd.stay_date = v_system_date AND (
                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND ((rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100)) OR (COALESCE(v_actual, 0) <> 0 AND COALESCE(br.is_day_use, 0) = 1 AND br.status = 1)))
                  OR (DATE(br.arrival_date) < rd.checkout_date AND (
                      (br.status = 1 AND rd.stay_date >= DATE(br.arrival_date) AND (rd.stay_date <= rd.checkout_date OR rd.has_room_night = 1))
                      OR (br.status = 0 AND ((rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date) OR (rd.has_room_night = 1 AND EXISTS (SELECT 1 FROM late_checkins AS lc_t WHERE lc_t.booking_room_id = br.id AND DATE(lc_t.late_checkin_date) = rd.stay_date))))
                      OR (br.status IN (2, 4, 100) AND rd.has_room_night = 1)
                  ))
              ))
              OR (rd.stay_date > v_system_date AND (
                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4))
                  OR (DATE(br.arrival_date) < rd.checkout_date AND (
                      (br.status IN (0, 1) AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                      OR (br.status = 4 AND rd.has_room_night = 1)
                  ))
              ))
          )
    ),
    eligible AS (
        SELECT *
        FROM base_eligible
        WHERE (COALESCE(v_actual, 0) = 0 AND inhouse_actual <> 2)
           OR (COALESCE(v_actual, 0) <> 0 AND inhouse_actual IN (1, 2))
    ),
    active_room_guests AS (
        SELECT
            e.id AS rental_room_id,
            e.stay_date,
            g.id AS brg_id,
            g.guest_id,
            g.breakfast AS guest_breakfast,
            ROW_NUMBER() OVER (
                PARTITION BY e.id, e.stay_date
                ORDER BY g.is_primary DESC,
                         CASE g.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 WHEN 100 THEN 3 ELSE 4 END,
                         g.id ASC
            ) AS guest_rank,
            COUNT(*) OVER (PARTITION BY e.id, e.stay_date) AS active_adult_cnt
        FROM eligible AS e
        INNER JOIN booking_room_guests AS g
            ON g.booking_room_id = e.id
           AND g.status IN (0, 1, 2, 4, 100)
           AND (
               g.actual_arrival_date IS NULL
               OR DATE(g.actual_arrival_date) <= e.stay_date
               OR EXISTS (
                   SELECT 1 FROM late_checkins AS lc
                   WHERE lc.booking_room_id = e.id
                     AND DATE(lc.late_checkin_date) <= e.stay_date
                     AND DATE(lc.actual_arrival_date) >= DATE(g.actual_arrival_date)
               )
           )
           AND NOT (
               (g.status = 100 AND g.actual_checkout_date IS NOT NULL AND DATE(g.actual_checkout_date) <= e.stay_date)
               OR (
                   g.status = 2
                   AND g.actual_checkout_date IS NOT NULL
                   AND NOT (DATE(e.arrival_date) = e.checkout_date AND e.stay_date = DATE(e.arrival_date))
                   AND (
                       DATE(g.actual_checkout_date) < e.stay_date
                       OR (
                           DATE(g.actual_checkout_date) = e.stay_date
                           AND (e.has_room_night = 0 OR DATE(g.actual_checkout_date) < e.checkout_date)
                       )
                   )
               )
           )
    ),
    child_links AS (
        SELECT
            brc.booking_child_id,
            brc.booking_room_id,
            MAX(brc.status) AS link_status
        FROM booking_room_children AS brc
        GROUP BY brc.booking_child_id, brc.booking_room_id
    ),
    child_room_map AS (
        SELECT
            cl.booking_child_id,
            cl.booking_room_id,
            cl.link_status AS eff_status
        FROM child_links AS cl
        UNION ALL
        SELECT
            bc0.id AS booking_child_id,
            bc0.booking_room_id,
            bc0.child_status AS eff_status
        FROM booking_children AS bc0
        WHERE bc0.booking_room_id IS NOT NULL
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc0.id
          )
    ),
    stay_rows AS (
        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y') AS StayDateGroup,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name) AS Booking,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id) AS BookingCode,
               e.booking_id AS BookingId,
               e.booking_id AS RegisterId,
               e.id AS RentalRoomId,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.room_number, '') ELSE NULL END AS Room,
               CASE WHEN arg.guest_rank = 1 THEN e.room_type_code ELSE NULL END AS RoomTypeCode,
               CASE WHEN arg.guest_rank = 1 THEN e.room_type_name ELSE NULL END AS RoomType,
               CASE WHEN arg.guest_rank = 1 THEN e.original_room_type_name ELSE NULL END AS RoomTypeOriginal,
               TRIM(CONCAT_WS(' ', NULLIF(gu.title, ''), gu.full_name)) AS GuestName,
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))) AS ArrivalDate,
               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END, '%H:%i')))) AS DepartureDate,
               DATE_FORMAT(e.CheckoutDate, '%d/%m/%Y') AS ActualDepartureDate,
               CASE WHEN arg.guest_rank = 1 THEN e.extra_bed_qty ELSE NULL END AS ExtraBed,
               CASE WHEN arg.guest_rank = 1 THEN e.ActutalNumOfDays ELSE NULL END AS RoomNight,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(NULLIF(arg.active_adult_cnt, 0), COALESCE(e.adults, 0)) ELSE NULL END AS Adult,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.babies, 0) ELSE NULL END AS Infant,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) ELSE NULL END AS Child,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE 0 END AS ChildTotal,
               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE NULL END AS ChildTotalDisplay,
               CASE WHEN arg.guest_rank = 1 THEN CONCAT(COALESCE(NULLIF(arg.active_adult_cnt, 0), COALESCE(e.adults, 0)), ' / ', COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0)) ELSE NULL END AS AdultChild,
               CASE WHEN arg.guest_rank = 1 AND COALESCE(p_show_room_rate, 0) = 1 THEN e.night_rate ELSE NULL END AS Rate,
               CASE WHEN COALESCE(p_show_detail, 0) = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,
               CASE WHEN arg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',
                   NULLIF((
                       SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                       FROM booking_room_special_requests AS brsr
                       INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                       WHERE brsr.booking_room_id = e.id
                         AND sr.code <> 'BF'
                   ), ''),
                   IF(COALESCE(arg.guest_breakfast, e.breakfast, 0) = 1, 'BF', NULL)
               ), '') ELSE NULL END AS Special,
               COALESCE(NULLIF(e.room_note, ''), e.booking_note) AS Note,
               TRIM(COALESCE(e.booking_note, '')) AS BookingNote,
               COALESCE(e.company_id, 0) AS CompanyId,
               e.company_name AS Company,
               e.registration_status_name AS BookingStatusName,
               IF(arg.guest_rank = 1, 1, 0) AS IsMainGuest,
               e.inhouse_actual AS InhouseActual,
               e.room_type_code AS SummaryRoomTypeCode,
               e.room_order AS RoomOrder,
               e.stay_date AS StayDateSort
        FROM eligible AS e
        INNER JOIN active_room_guests AS arg ON arg.rental_room_id = e.id AND arg.stay_date = e.stay_date
        INNER JOIN guests AS gu ON gu.id = arg.guest_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR arg.guest_rank = 1)

        UNION ALL

        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y'),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id),
               e.booking_id,
               e.booking_id,
               e.id,
               NULL,
               NULL,
               NULL,
               NULL,
               TRIM(CONCAT_WS(' ', NULLIF(ch.title, ''), ch.full_name)),
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))),
               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END, '%H:%i')))),
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               0,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               TRIM(COALESCE(e.booking_note, '')),
               COALESCE(e.company_id, 0),
               e.company_name,
               NULL,
               -1,
               e.inhouse_actual,
               e.room_type_code,
               e.room_order,
               e.stay_date
        FROM eligible AS e
        INNER JOIN child_room_map AS crm ON crm.booking_room_id = e.id AND crm.eff_status IN (0, 1, 2, 4, 100)
        INNER JOIN booking_children AS ch ON ch.id = crm.booking_child_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE COALESCE(p_show_main_guest, 1) = 0
    ),
    room_type_totals AS (
        SELECT SummaryRoomTypeCode, COUNT(DISTINCT RentalRoomId) AS room_count
        FROM stay_rows
        WHERE IsMainGuest = 1
        GROUP BY SummaryRoomTypeCode
    ),
    room_total AS (
        SELECT COUNT(DISTINCT RentalRoomId) AS room_count
        FROM stay_rows
        WHERE IsMainGuest = 1
    )
    SELECT stay_rows.*,
           ROUND(COALESCE(room_type_totals.room_count * 100 / NULLIF(room_total.room_count, 0), 0), 2) AS RoomTypePercent
    FROM stay_rows
    LEFT JOIN room_type_totals ON room_type_totals.SummaryRoomTypeCode = stay_rows.SummaryRoomTypeCode
    CROSS JOIN room_total
    ORDER BY stay_rows.StayDateSort, stay_rows.CompanyId, stay_rows.BookingId, stay_rows.RoomOrder, stay_rows.RentalRoomId, stay_rows.IsMainGuest DESC, stay_rows.GuestName;
END
SQL;
    }

    private function returningGuestsUpSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_returning_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_by_stay TINYINT
)
    READS SQL DATA
BEGIN
    WITH base_raw AS (
        SELECT
            g.id AS guest_id,
            COALESCE(brg.status, br.status, 0) AS stay_status,
            CASE
                WHEN COALESCE(NULLIF(UPPER(TRIM(g.passport_number)), ''), NULLIF(UPPER(TRIM(g.id_number)), '')) IS NOT NULL
                    THEN CONCAT('DOC:', COALESCE(NULLIF(UPPER(TRIM(g.passport_number)), ''), NULLIF(UPPER(TRIM(g.id_number)), '')))
                WHEN g.dob IS NOT NULL
                     AND YEAR(g.dob) > 1900
                     AND NULLIF(REGEXP_REPLACE(UPPER(TRIM(COALESCE(g.full_name, ''))), '\\s+', ' '), '') IS NOT NULL
                     AND REGEXP_REPLACE(UPPER(TRIM(COALESCE(g.full_name, ''))), '\\s+', ' ') NOT IN ('GUEST', 'KHACH', 'KHÁCH', 'WALKIN', 'WALK-IN', 'WALK IN', 'N/A', 'NA', 'TBD', 'UNKNOWN', 'NONE', '-')
                    THEN CONCAT('ND:', REGEXP_REPLACE(UPPER(TRIM(g.full_name)), '\\s+', ' '), '|', DATE_FORMAT(g.dob, '%Y-%m-%d'))
                ELSE NULL
            END AS guest_key,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), ''), '') AS passport,
            g.full_name AS guest_name,
            b.id AS booking_id,
            br.id AS rental_room_id,
            br.room_number,
            rc.code AS room_type,
            br.rate,
            DATE(COALESCE(brg.actual_arrival_date, br.arrival_date)) AS arrival_date,
            DATE(COALESCE(brg.actual_checkout_date, br.departure_date)) AS departure_date,
            c.name AS company
        FROM booking_room_guests AS brg
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        WHERE b.deleted_at IS NULL
          AND br.deleted_at IS NULL
          AND br.status <> 100
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ),
    base_windowed AS (
        SELECT
            b.*,
            MAX(b.departure_date) OVER (
                PARTITION BY b.guest_key, b.booking_id
                ORDER BY b.arrival_date ASC, b.departure_date ASC, b.rental_room_id ASC
                ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
            ) AS prev_max_departure
        FROM base_raw AS b
        WHERE b.guest_key IS NOT NULL
    ),
    base_rows AS (
        SELECT
            bw.guest_id,
            bw.stay_status,
            bw.guest_key,
            bw.passport,
            bw.guest_name,
            bw.booking_id,
            bw.rental_room_id,
            bw.room_number,
            bw.room_type,
            bw.rate,
            bw.arrival_date,
            bw.departure_date,
            bw.company,
            CONCAT(
                bw.booking_id,
                '-',
                SUM(
                    CASE
                        WHEN bw.prev_max_departure IS NULL THEN 1
                        WHEN bw.arrival_date >= bw.prev_max_departure
                             AND NOT EXISTS (
                                 SELECT 1
                                 FROM booking_rooms AS br_mv
                                 WHERE br_mv.booking_id = bw.booking_id
                                   AND br_mv.status = 100
                                   AND br_mv.deleted_at IS NULL
                                   AND br_mv.move_room = bw.rental_room_id
                             ) THEN 1
                        ELSE 0
                    END
                ) OVER (
                    PARTITION BY bw.guest_key, bw.booking_id
                    ORDER BY bw.arrival_date ASC, bw.departure_date ASC, bw.rental_room_id ASC
                    ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                )
            ) AS visit_key
        FROM base_windowed AS bw
    ),
    returning_guests AS (
        SELECT guest_key
        FROM base_rows
        GROUP BY guest_key
        HAVING COUNT(DISTINCT visit_key) > 1
    ),
    in_period_guests AS (
        SELECT DISTINCT b.guest_key
        FROM base_rows AS b
        INNER JOIN returning_guests AS rg ON rg.guest_key = b.guest_key
        WHERE (
            (b.arrival_date BETWEEN p_from_date AND p_to_date)
            OR (b.departure_date BETWEEN p_from_date AND p_to_date)
            OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date)
        )
    ),
    filtered_rows AS (
        SELECT b.*
        FROM base_rows AS b
        INNER JOIN in_period_guests AS ip ON ip.guest_key = b.guest_key
        WHERE COALESCE(p_filter_by_stay, 0) = 0
           OR (
               (b.arrival_date BETWEEN p_from_date AND p_to_date)
               OR (b.departure_date BETWEEN p_from_date AND p_to_date)
               OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date)
           )
    ),
    room_revenue AS (
        SELECT
            CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END AS rental_room_id,
            SUM(sb.Amount) AS revenue
        FROM service_bills AS sb
        WHERE sb.Edit = 0
          AND COALESCE(sb.Status, 1) <> 3
          AND (sb.ServiceId = 'RM' OR sb.RentalRoomId2 IN (SELECT rental_room_id FROM filtered_rows))
          AND (sb.ServiceId <> 'RM' OR sb.RentalRoomId1 IN (SELECT rental_room_id FROM filtered_rows))
        GROUP BY CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END
    )
    SELECT
        DENSE_RANK() OVER (ORDER BY fr.guest_key) AS STT,
        fr.guest_key AS GuestKey,
        fr.passport AS Passport,
        fr.guest_name AS GuestName,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), fr.booking_id) AS BookingId,
        fr.room_number AS Room,
        fr.room_type AS RoomType,
        fr.rate AS Rate,
        DATE_FORMAT(fr.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(fr.departure_date, '%d/%m/%Y') AS DepartureDate,
        fr.company AS Company,
        fr.visit_key AS VisitKey,
        COALESCE(rr.revenue, 0) AS Revenue
    FROM filtered_rows AS fr
    LEFT JOIN room_revenue AS rr ON rr.rental_room_id = fr.rental_room_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY fr.guest_key, fr.booking_id, fr.arrival_date, fr.room_number;
END
SQL;
    }

    private function returningGuestsDownSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_returning_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_by_stay TINYINT
)
    READS SQL DATA
BEGIN
    WITH base_rows AS (
        SELECT
            g.id AS guest_id,
            COALESCE(brg.status, br.status, 0) AS stay_status,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), '')) AS passport,
            g.full_name AS guest_name,
            b.id AS booking_id,
            br.id AS rental_room_id,
            br.room_number,
            rc.code AS room_type,
            br.rate,
            COALESCE(brg.actual_arrival_date, br.arrival_date) AS arrival_date,
            COALESCE(brg.actual_checkout_date, br.departure_date) AS departure_date,
            c.name AS company,
            CAST(b.id AS CHAR) AS visit_key
        FROM booking_room_guests AS brg
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        WHERE b.deleted_at IS NULL
          AND br.deleted_at IS NULL
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)
          AND COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), '')) IS NOT NULL
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ),
    returning_passports AS (
        SELECT passport
        FROM base_rows
        GROUP BY passport
        HAVING COUNT(DISTINCT booking_id) > 1
    ),
    in_period_passports AS (
        SELECT DISTINCT b.passport
        FROM base_rows AS b
        INNER JOIN returning_passports AS rp ON rp.passport = b.passport
        WHERE (
            (b.arrival_date BETWEEN p_from_date AND p_to_date)
            OR (b.departure_date BETWEEN p_from_date AND p_to_date)
            OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date)
        )
    ),
    filtered_rows AS (
        SELECT b.*
        FROM base_rows AS b
        INNER JOIN in_period_passports AS ip ON ip.passport = b.passport
        WHERE COALESCE(p_filter_by_stay, 0) = 0
           OR (
               (b.arrival_date BETWEEN p_from_date AND p_to_date)
               OR (b.departure_date BETWEEN p_from_date AND p_to_date)
               OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date)
           )
    ),
    room_revenue AS (
        SELECT
            CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END AS rental_room_id,
            SUM(sb.Amount) AS revenue
        FROM service_bills AS sb
        WHERE sb.Edit = 0
          AND (sb.ServiceId = 'RM' OR sb.RentalRoomId2 IN (SELECT rental_room_id FROM filtered_rows))
          AND (sb.ServiceId <> 'RM' OR sb.RentalRoomId1 IN (SELECT rental_room_id FROM filtered_rows))
        GROUP BY CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END
    )
    SELECT
        DENSE_RANK() OVER (ORDER BY fr.passport) AS STT,
        fr.passport AS Passport,
        fr.guest_name AS GuestName,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), fr.booking_id) AS BookingId,
        fr.room_number AS Room,
        fr.room_type AS RoomType,
        fr.rate AS Rate,
        DATE_FORMAT(fr.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(fr.departure_date, '%d/%m/%Y') AS DepartureDate,
        fr.company AS Company,
        fr.visit_key AS VisitKey,
        COALESCE(rr.revenue, 0) AS Revenue
    FROM filtered_rows AS fr
    LEFT JOIN room_revenue AS rr ON rr.rental_room_id = fr.rental_room_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY fr.passport, fr.booking_id, fr.arrival_date, fr.room_number;
END
SQL;
    }
};
