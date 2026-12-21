<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TC_BC_LT_01..12 (44 reports) - Wave 4 & 5 parity fixes:
 * - Task 634 (DAILY_SUMMARY): seed missing NightAuditReport_* hotel_configs from legacy SP1610
 *   (ARMY RoomRevenue='RM', others 'EB,EI,EP,ER,UP,KI,LO,RM,TB,NB,NS'); remove Revenue fallback
 *   from v_room_rev_list; fix ADR past-date status filter (v_date < v_system_date); fix fallback
 *   room_locks to OOO only with active + native auto-unlocked (is_active=2, Done, system) +
 *   legacy status 1/2 + FrmOOO_DefineLockByTime; fix registration_statuses join key to booking_status_id.
 * - Task 627 (STARLET_ROOM_FORECAST): include native active (is_active=1) & Night Audit auto-unlocked
 *   (is_active=2, status='Done', unlock_username='system') locks in tmp_st_locks; exclude deleted
 *   booking_room_services in future RM subquery. (Runs after 2026_12_19_040000 without touching its anchors.)
 * - Task 589/593/594 (RECEPTION_REVENUE_ARMY & SUMMARY_SERVICE_INVOICES): align cross-booking Master
 *   transfer room resolution with rpt_service_revenue_detail so BookingId and Room stay consistent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->seedNightAuditConfigs();
        $this->patchProcedures(false);
    }

    public function down(): void
    {
        $this->patchProcedures(true);
        // Do not delete hotel_configs rows on rollback; branches may customize them.
    }

    private function seedNightAuditConfigs(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('hotel_configs')) {
            return;
        }

        $division = '';
        if ($schema->hasTable('hotel_settings')) {
            $division = strtoupper(trim((string) ($db->table('hotel_settings')->orderBy('id')->value('division') ?? '')));
        }

        $roomRevenue = $division === 'ARMY' ? 'RM' : 'EB,EI,EP,ER,UP,KI,LO,RM,TB,NB,NS';
        $defaults = [
            'NightAuditReport_RoomRevenue' => [$roomRevenue, 'Danh sách mã dịch vụ tính vào Doanh thu phòng trên Báo cáo tổng hợp ngày (legacy SP1610 NightAuditReport).'],
            'NightAuditReport_FBRevenue' => ['FB,OT,RB,RF,BC,BD,BF,LH,DN', 'Danh sách mã dịch vụ tính vào Doanh thu nhà hàng trên Báo cáo tổng hợp ngày (legacy SP1610 NightAuditReport).'],
            'NightAuditReport_ConferenceRevenue' => ['HN', 'Danh sách mã dịch vụ tính vào Doanh thu hội nghị trên Báo cáo tổng hợp ngày (legacy SP1610 NightAuditReport).'],
            'NightAuditReport_MinibarRevenue' => ['MB', 'Danh sách mã dịch vụ tính vào Doanh thu Minibar trên Báo cáo tổng hợp ngày (legacy SP1610 NightAuditReport).'],
            'NightAuditReport_LaundryRevenue' => ['LA', 'Danh sách mã dịch vụ tính vào Doanh thu giặt ủi trên Báo cáo tổng hợp ngày (legacy SP1610 NightAuditReport).'],
            'NightAuditReport_TransportationRevenue' => ['PU,DO', 'Danh sách mã dịch vụ tính vào Doanh thu vận chuyển trên Báo cáo tổng hợp ngày (legacy SP1610 NightAuditReport).'],
        ];

        $hasVisible = $schema->hasColumn('hotel_configs', 'is_visible');
        $hasDesc = $schema->hasColumn('hotel_configs', 'description');
        $now = now();

        foreach ($defaults as $name => [$value, $description]) {
            $exists = $db->table('hotel_configs')
                ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                ->exists();
            if ($exists) {
                continue;
            }
            $row = [
                'name' => $name,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasDesc) {
                $row['description'] = $description;
            }
            if ($hasVisible) {
                $row['is_visible'] = 1;
            }
            $db->table('hotel_configs')->insert($row);
        }
    }

    private function patchProcedures(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $changes = [];
        foreach ($this->procedurePatches() as $name => $pairs) {
            $exists = $db->selectOne(
                'SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = ? AND routine_name = ?',
                ['PROCEDURE', $name]
            );
            if (! $exists) {
                continue;
            }

            $definition = $db->selectOne('SHOW CREATE PROCEDURE `' . $name . '`');
            $original = (string) ($definition->{'Create Procedure'} ?? '');
            $updated = str_replace("\r\n", "\n", $original);

            foreach ($pairs as [$before, $after, $expected]) {
                [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
                if (substr_count($updated, $to) === $expected && ! str_contains($updated, $from)) {
                    continue;
                }
                if (substr_count($updated, $from) !== $expected) {
                    throw new RuntimeException("Unexpected SQL anchor in {$name} (rollback=" . ($rollback ? '1' : '0') . ').');
                }
                $updated = str_replace($from, $to, $updated);
            }

            if ($updated !== str_replace("\r\n", "\n", $original)) {
                $changes[$name] = [$definition->sql_mode ?? null, $original, $updated];
            }
        }

        if ($changes === []) {
            return;
        }

        $sessionMode = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode;
        $applied = [];
        try {
            foreach ($changes as $name => [$sqlMode, $original, $updated]) {
                if ($sqlMode !== null) {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared('DROP PROCEDURE `' . $name . '`');
                $db->unprepared($updated);
                $applied[$name] = [$sqlMode, $original];
            }
        } catch (Throwable $e) {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                if ($sqlMode !== null) {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared('DROP PROCEDURE IF EXISTS `' . $name . '`');
                $db->unprepared($original);
            }
            throw $e;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function procedurePatches(): array
    {
        return [
            'rpt_daily_summary' => [
                [
                    <<<'SQL'
               NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_roomrevenue', 'roomrevenue') THEN value END), ''),
               NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''),
               v_room_rev_list
SQL,
                    <<<'SQL'
               NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_roomrevenue', 'roomrevenue') THEN value END), ''),
               v_room_rev_list
SQL,
                    1,
                ],
                [
                    'LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id',
                    'LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id',
                    6,
                ],
                [
                    <<<'SQL'
            SELECT COUNT(DISTINCT room_number) FROM room_locks
             WHERE lock_type IN ('OOO', 'OOS')
               AND DATE(start_date) <= v_date
               AND DATE(end_date) >= v_date
SQL,
                    <<<'SQL'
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
                       (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),
                       '00:00:00'
                   )
               )
SQL,
                    1,
                ],
                [
                    '       AND COALESCE(br1.status, br2.status, 0) NOT IN (3, 4)',
                    '       AND (v_date < v_system_date OR COALESCE(br1.status, br2.status, 0) NOT IN (3, 4))',
                    1,
                ],
            ],
            'rpt_starlet_room_forecast' => [
                [
                    "    WHERE COALESCE(rl.status, '1') IN ('1', '2')",
                    <<<'SQL'
    WHERE (
        COALESCE(rl.is_active, 0) = 1
        OR (COALESCE(rl.is_active, 0) = 2 AND LOWER(COALESCE(rl.status, '')) = 'done' AND LOWER(COALESCE(rl.unlock_username, '')) = 'system')
        OR COALESCE(rl.status, '1') IN ('1', '2')
    )
      AND LOWER(COALESCE(rl.status, '')) NOT IN ('cancelled', 'canceled', '3')
SQL,
                    1,
                ],
                [
                    "        WHERE brs.service_code = 'RM'\n        GROUP BY brs.booking_room_id, DATE(brs.service_date)",
                    "        WHERE brs.service_code = 'RM'\n          AND brs.deleted_at IS NULL\n        GROUP BY brs.booking_room_id, DATE(brs.service_date)",
                    1,
                ],
            ],
            'rpt_reception_revenue_army' => [
                [
                    <<<'SQL'
        LEFT JOIN booking_rooms AS br
            ON br.id = COALESCE(
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
            )
SQL,
                    <<<'SQL'
        LEFT JOIN booking_rooms AS br
            ON br.id = CASE
                WHEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0') IS NOT NULL
                    THEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0')
                WHEN NULLIF(sb.RegisterId1, 0) IS NOT NULL AND sb.RegisterId1 <> NULLIF(sb.RegisterID2, 0) THEN (
                    SELECT CASE WHEN COUNT(*) = 1 THEN MIN(target_room.id) END
                    FROM booking_rooms AS target_room
                    WHERE target_room.booking_id = sb.RegisterID2
                      AND target_room.status IN (0, 1, 2)
                      AND target_room.deleted_at IS NULL
                )
                WHEN NULLIF(sb.RegisterID2, 0) IS NULL OR sb.RegisterId1 = sb.RegisterID2
                    THEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
            END
SQL,
                    1,
                ],
            ],
            'rpt_summary_service_invoices' => [
                [
                    <<<'SQL'
        LEFT JOIN booking_rooms AS br ON br.id = COALESCE(
            NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
            NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
        )
SQL,
                    <<<'SQL'
        LEFT JOIN booking_rooms AS br ON br.id = CASE
            WHEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0') IS NOT NULL
                THEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0')
            WHEN NULLIF(sb.RegisterId1, 0) IS NOT NULL AND sb.RegisterId1 <> NULLIF(sb.RegisterID2, 0) THEN (
                SELECT CASE WHEN COUNT(*) = 1 THEN MIN(target_room.id) END
                FROM booking_rooms AS target_room
                WHERE target_room.booking_id = sb.RegisterID2
                  AND target_room.status IN (0, 1, 2)
                  AND target_room.deleted_at IS NULL
            )
            WHEN NULLIF(sb.RegisterID2, 0) IS NULL OR sb.RegisterId1 = sb.RegisterID2
                THEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
        END
SQL,
                    1,
                ],
            ],
        ];
    }
};
