<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->patch(false);
    }

    public function down(): void
    {
        $this->patch(true);
    }

    private function patch(bool $reverse): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        if (! $db->selectOne("SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE()
            AND routine_type = 'PROCEDURE' AND routine_name = 'rpt_revenue_by_departure_date'")) {
            return;
        }

        $current = $db->selectOne('SHOW CREATE PROCEDURE rpt_revenue_by_departure_date');
        $original = $current->{'Create Procedure'} ?? '';
        $sql = str_replace("\r\n", "\n", $original);

        // In ProVista Army sp_238 groups by booking. sp_240 uses the original room for
        // RM, the receiving room for other services and DepartureBK for the date filter.
        $marker = '/* sp_240 room owner */';
        if (str_contains($sql, $marker) !== $reverse) {
            return;
        }

        $oldOwner = 'COALESCE(NULLIF(sb.RegisterId1, 0), pt1.booking_id, pt2.booking_id, NULLIF(sb.RegisterID2, 0))';
        $owner = "(CASE {$marker} WHEN COALESCE(p_group_by_booking, 1) = 1 THEN {$oldOwner} "
            ."WHEN sb.ServiceId = 'RM' THEN COALESCE(NULLIF(sb.RegisterId1, 0), pt1.booking_id) "
            ."ELSE COALESCE(NULLIF(sb.RegisterID2, 0), pt2.booking_id) END)";
        $oldFilter = 'WHEN COALESCE(p_group_by_booking, 1) = 1 THEN COALESCE(dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))';
        $filter = 'WHEN COALESCE(p_group_by_booking, 1) = 1 OR dk.id IS NOT NULL THEN COALESCE(dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))';
        $edits = [
            [$oldOwner, $owner, 4],
            ['pt1.id = sb.RentalRoomId1', "pt1.id = sb.RentalRoomId1 AND (COALESCE(p_group_by_booking, 1) = 1 OR sb.ServiceId = 'RM')", 1],
            ['pt2.id = sb.RentalRoomId2', "pt2.id = sb.RentalRoomId2 AND (COALESCE(p_group_by_booking, 1) = 1 OR sb.ServiceId <> 'RM')", 1],
        ];
        foreach ($edits as [$from, $to, $expected]) {
            $sql = str_replace($reverse ? $to : $from, $reverse ? $from : $to, $sql, $matches);
            if ($matches !== $expected) {
                throw new RuntimeException('Unrecognized departure report joins. Original procedure preserved.');
            }
        }

        // Keep the displayed departure date of each individual room intact.
        $where = strpos($sql, 'WHERE COALESCE(sb.Edit, 0) = 0');
        if ($where === false) {
            throw new RuntimeException('Departure report filters not found.');
        }
        $tail = str_replace($reverse ? $filter : $oldFilter, $reverse ? $oldFilter : $filter, substr($sql, $where), $matches);
        if ($matches !== 2) {
            throw new RuntimeException('Unrecognized departure dates. Original procedure preserved.');
        }
        $sql = substr($sql, 0, $where).$tail;

        $db->unprepared('DROP PROCEDURE rpt_revenue_by_departure_date');
        try {
            $db->unprepared($sql);
        } catch (Throwable $exception) {
            $db->unprepared($original);
            throw $exception;
        }
    }
};
