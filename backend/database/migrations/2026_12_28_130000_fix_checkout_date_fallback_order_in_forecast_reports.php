<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix CheckoutDate fallback ordering across forecast & stay-list SPs (caught by 2026-12-28 multi-day cross-check):
 * booking_rooms.ActutalNumOfDays defaults to 1 (NOT NULL).
 * For un-checked-in multi-night bookings (status=0, CheckoutDate=NULL, NumOfDays=4, ActutalNumOfDays=1),
 * COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)
 * prematurely truncated the stay to 1 night instead of using br.departure_date.
 *
 * Fix: check CheckoutDate first, then departure_date, and fall back to DATE_ADD(..., ActutalNumOfDays) only if both are NULL.
 */
return new class extends Migration
{
    private const PROCEDURES = [
        'rpt_room_forecast',
        'rpt_weekly_room_report',
        'rpt_inhouse_rooms',
        'rpt_inhouse_guests',
        'rpt_expected_breakfast_1',
        'rpt_expected_breakfast_2',
        'rpt_extra_bed',
        'rpt_complimentary_rooms',
        'rpt_day_use_rooms',
        'rpt_room_special_requests',
    ];

    private const PAIRS = [
        [
            'COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)',
            'COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))',
        ],
        [
            'COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)',
            'COALESCE(br0.CheckoutDate, br0.departure_date, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY))',
        ],
        [
            'COALESCE(active_br.CheckoutDate, DATE_ADD(active_br.arrival_date, INTERVAL COALESCE(active_br.ActutalNumOfDays, 0) DAY), active_br.departure_date)',
            'COALESCE(active_br.CheckoutDate, active_br.departure_date, DATE_ADD(active_br.arrival_date, INTERVAL COALESCE(active_br.ActutalNumOfDays, 0) DAY))',
        ],
    ];

    public function up(): void
    {
        $this->apply(false);
    }

    public function down(): void
    {
        $this->apply(true);
    }

    private function apply(bool $rollback): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::PROCEDURES as $proc) {
            $exists = DB::selectOne(
                "SELECT COUNT(*) AS c FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ROUTINE_NAME = ?",
                [$proc]
            );
            if ((int) ($exists->c ?? 0) === 0) {
                continue;
            }

            $row = DB::selectOne("SHOW CREATE PROCEDURE `{$proc}`");
            $sql = (string) ($row->{'Create Procedure'} ?? '');
            if ($sql === '') {
                continue;
            }

            $updated = $sql;
            foreach (self::PAIRS as [$from, $to]) {
                $updated = $rollback
                    ? str_replace($to, $from, $updated)
                    : str_replace($from, $to, $updated);
            }

            if ($updated === $sql) {
                continue;
            }

            $updated = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE\s+/i', 'CREATE PROCEDURE ', $updated) ?? $updated;
            DB::unprepared("DROP PROCEDURE IF EXISTS `{$proc}`");
            DB::unprepared($updated);
        }
    }
};
