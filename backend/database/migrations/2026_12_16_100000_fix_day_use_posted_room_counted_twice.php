<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dự đoán bán phòng / Công suất công ty / Chi tiết công suất công ty:
 * phòng Day Use đã post tiền phòng cho hôm nay vẫn bị cộng thêm tiền phòng dự kiến (tính 2 lần).
 *
 * Bill RM của phòng Day Use có thể lưu room_night_bills.is_room_night = 0 (cấu hình IsRoomNightRoomDayUse = 0),
 * nên điều kiện "đã post RM trong ngày" (chỉ nhận bill có is_room_night = 1) không nhận ra phòng đó đã post.
 * Phòng Day Use có bill RM trong ngày thì coi là đã post tiền phòng, như ServiceBill::supplementalRoomChargeConstraint.
 */
return new class extends Migration
{
    private const REWRITTEN_ROOM_FORECAST_MARKER = "MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' THEN 1 ELSE 0 END) AS has_rm,";

    public function up(): void
    {
        $this->runPatches(false);
    }

    public function down(): void
    {
        $this->runPatches(true);
    }

    private function runPatches(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $patches = $this->patches();
        $rfSql = $this->procedureSql($db, 'rpt_room_forecast');

        if ($rfSql === null || str_contains($rfSql, self::REWRITTEN_ROOM_FORECAST_MARKER)) {
            unset($patches['rpt_room_forecast']);
        } elseif ($rollback && ! str_contains($rfSql, $patches['rpt_room_forecast'][0][1])) {
            unset($patches['rpt_room_forecast']);
        }

        foreach ($patches as $name => $replacements) {
            $sql = $name === 'rpt_room_forecast' ? $rfSql : $this->procedureSql($db, $name);
            if ($sql !== null && $this->isAlreadyInTargetState($sql, $replacements, $rollback)) {
                unset($patches[$name]);
            }
        }

        if ($patches === []) {
            return;
        }

        (new ReportProcedurePatch)->apply($patches, $rollback);
    }

    private function procedureSql(Connection $db, string $name): ?string
    {
        $exists = $db->selectOne(
            'SELECT 1 AS found FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = ? AND ROUTINE_NAME = ?',
            ['PROCEDURE', $name],
            false
        );
        if (! $exists) {
            return null;
        }

        $definition = $db->selectOne('SHOW CREATE PROCEDURE `'.$name.'`', [], false);
        $sql = (string) ($definition->{'Create Procedure'} ?? '');

        return str_replace("\r\n", "\n", $sql);
    }

    private function isAlreadyInTargetState(string $sql, array $replacements, bool $rollback): bool
    {
        foreach ($replacements as [$before, $after]) {
            [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
            if (substr_count($sql, $to) !== 1 || str_contains($sql, $from)) {
                return false;
            }
        }

        return true;
    }

    private function patches(): array
    {
        $companyOccupancy = [[
            "MAX(CASE WHEN service_code = 'RM' AND COALESCE(is_room_night, 1) = 1 THEN 1 ELSE 0 END) AS has_rm,",
            "MAX(CASE WHEN service_code = 'RM' AND (COALESCE(is_room_night, 1) = 1\n"
            ."                    OR EXISTS (SELECT 1 FROM booking_rooms brd WHERE brd.id = tmp_co_live_bills.booking_room_id AND COALESCE(brd.is_day_use, 0) = 1))\n"
            ."                   THEN 1 ELSE 0 END) AS has_rm,",
        ]];

        return [
            'rpt_room_forecast' => [[
                "MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 1) = 1 THEN 1 ELSE 0 END) AS has_rm,",
                "MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND (COALESCE(rnb0.is_room_night, 1) = 1\n"
                ."            OR EXISTS (SELECT 1 FROM booking_rooms brd\n"
                ."                        WHERE brd.id = COALESCE(NULLIF(TRIM(sb0.RentalRoomId2), ''), NULLIF(TRIM(sb0.RentalRoomId1), ''))\n"
                ."                          AND COALESCE(brd.is_day_use, 0) = 1))\n"
                ."            THEN 1 ELSE 0 END) AS has_rm,",
            ]],
            'rpt_company_occupancy' => $companyOccupancy,
            'rpt_company_occupancy_detail' => $companyOccupancy,
        ];
    }
};
