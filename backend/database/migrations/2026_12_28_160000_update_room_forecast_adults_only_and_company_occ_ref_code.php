<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1. rpt_room_forecast:
 *    - DepAdult (K.Đi), ArrAdult (K.Đến), OccAdult (K.Ở): chỉ tính người lớn (bỏ + children_qty).
 *    - Tính sẵn và trả thêm 6 cột dự phòng ở cuối kết quả: DepChild, DepBaby, ArrChild, ArrBaby, OccChild, OccBaby.
 *    - Cập nhật report_data_sources.field_schema tương ứng.
 * 2. rpt_company_occupancy_detail:
 *    - Cột ReferenceCode (Mã Tham Chiếu): chỉ lấy bookings.external_booking_code, bỏ fallback sang booking_name;
 *      nếu NULL/rỗng thì trả chuỗi rỗng ''.
 */
return new class extends Migration
{
    private const RESERVE_FIELDS = [
        'DepChild',
        'DepBaby',
        'ArrChild',
        'ArrBaby',
        'OccChild',
        'OccBaby',
    ];

    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->syncFieldSchema(false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
        $this->syncFieldSchema(true);
    }

    private function patches(): array
    {
        $occCondition = <<<'SQL'
                WHEN (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND (
                     COALESCE(prs.has_rm_night, 0) = 1
                     OR (
                         c.dt >= v_system_date
                         AND (
                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)
                             OR (
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND v_is_room_night_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
                             )
                         )
                     )
                 )
SQL;

        $oldOccAdult = <<<SQL
            COALESCE(SUM(CASE
{$occCondition}
                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0)) + COALESCE(er.children_qty, 0)
                ELSE 0
            END), 0) AS OccAdult,
SQL;

        $newOccAdult = <<<SQL
            COALESCE(SUM(CASE
{$occCondition}
                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0))
                ELSE 0
            END), 0) AS OccAdult,
            COALESCE(SUM(CASE
{$occCondition}
                THEN COALESCE(er.children_qty, 0)
                ELSE 0
            END), 0) AS OccChild,
            COALESCE(SUM(CASE
{$occCondition}
                THEN COALESCE(er.babies, 0)
                ELSE 0
            END), 0) AS OccBaby,
SQL;

        return [
            'rpt_room_forecast' => [
                [
                    "            br.adults,\n            br.children_qty,\n            COALESCE(r.is_internal, 0) AS room_internal,",
                    "            br.adults,\n            br.children_qty,\n            br.babies,\n            COALESCE(r.is_internal, 0) AS room_internal,",
                ],
                [
                    "            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.departure_date = c.dt\n                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)\n                ELSE 0\n            END), 0) AS DepAdult,",
                    "            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.departure_date = c.dt\n                THEN COALESCE(er.adults, 0)\n                ELSE 0\n            END), 0) AS DepAdult,\n            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.departure_date = c.dt\n                THEN COALESCE(er.children_qty, 0)\n                ELSE 0\n            END), 0) AS DepChild,\n            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.departure_date = c.dt\n                THEN COALESCE(er.babies, 0)\n                ELSE 0\n            END), 0) AS DepBaby,",
                ],
                [
                    "            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt\n                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)\n                ELSE 0\n            END), 0) AS ArrAdult,",
                    "            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt\n                THEN COALESCE(er.adults, 0)\n                ELSE 0\n            END), 0) AS ArrAdult,\n            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt\n                THEN COALESCE(er.children_qty, 0)\n                ELSE 0\n            END), 0) AS ArrChild,\n            COALESCE(SUM(CASE\n                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt\n                THEN COALESCE(er.babies, 0)\n                ELSE 0\n            END), 0) AS ArrBaby,",
                ],
                [
                    $oldOccAdult,
                    $newOccAdult,
                ],
                [
                    "            DepAdult,\n            ArrRooms,\n            ArrAdult,\n            OccRooms,\n            OccAdult,",
                    "            DepAdult,\n            DepChild,\n            DepBaby,\n            ArrRooms,\n            ArrAdult,\n            ArrChild,\n            ArrBaby,\n            OccRooms,\n            OccAdult,\n            OccChild,\n            OccBaby,",
                ],
                [
                    "        CAST(COALESCE(ROUND(Revenue / NULLIF(RoomAvible, 0), 0), 0) AS DECIMAL(15,2)) AS RevPAR,\n        OOO\n    FROM daily_calc",
                    "        CAST(COALESCE(ROUND(Revenue / NULLIF(RoomAvible, 0), 0), 0) AS DECIMAL(15,2)) AS RevPAR,\n        OOO,\n        DepChild,\n        DepBaby,\n        ArrChild,\n        ArrBaby,\n        OccChild,\n        OccBaby\n    FROM daily_calc",
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [
                    "               COALESCE(NULLIF(b.external_booking_code, ''), CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END) AS reference_code,",
                    "               COALESCE(NULLIF(TRIM(b.external_booking_code), ''), '') AS reference_code,",
                ],
                [
                    "            SELECT b.id, CONCAT(v_prefix, b.id), COALESCE(NULLIF(b.external_booking_code, ''), b.booking_name),",
                    "            SELECT b.id, CONCAT(v_prefix, b.id), COALESCE(NULLIF(TRIM(b.external_booking_code), ''), ''),",
                ],
            ],
        ];
    }

    private function syncFieldSchema(bool $rollback): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('report_data_sources')) {
            return;
        }

        foreach ($db->table('report_data_sources')->where('object_name', 'rpt_room_forecast')->get(['id', 'field_schema']) as $source) {
            $fields = json_decode($source->field_schema ?? '[]', true);
            if (! is_array($fields)) {
                continue;
            }

            if ($rollback) {
                $fields = array_values(array_filter(
                    $fields,
                    static fn ($item) => ! in_array($item['name'] ?? '', self::RESERVE_FIELDS, true)
                ));
            } else {
                $existing = array_column($fields, 'name');
                foreach (self::RESERVE_FIELDS as $name) {
                    if (! in_array($name, $existing, true)) {
                        $fields[] = ['name' => $name, 'type' => 'integer', 'nullable' => false];
                    }
                }
            }

            $db->table('report_data_sources')->where('id', $source->id)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
