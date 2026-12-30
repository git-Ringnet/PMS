<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix 3 Excel issues dated 30/12/2026 (R656, R657, R658):
 *  - R656 (#14 SUPPLEMENTARY_SERVICES, rpt_supplementary_services):
 *      Exclude stale service rows whose service_date >= DATE(COALESCE(br.CheckoutDate, br.departure_date))
 *      on BOTH booking_room_services and booking_child_breakfast_details branches, while keeping
 *      legitimate day-use services (arrival = checkout AND is_day_use = 1 AND service_date = arrival).
 *  - R657 (#70 RPT_ROOM_TYPE_STATISTICS, rpt_room_type_statistics + tpl #94):
 *      1) Return DateGroup + clean RoomType (no inline "dd/mm/yyyy · " prefix) + per-day weighted
 *         subtotal columns (DayADR, DayShare, DayOccupancy); group by DateGroup with daily "Tổng:"
 *         subtotal row when p_group_day = 1 (hidden cleanly when p_group_day = 0).
 *      2) Exclude internal rooms (COALESCE(r.is_internal,0)=0) and sort with COALESCE(orders, 2147483647).
 *      3) Read historical inventory, ooo, and room_available from night_audit_room_type_snapshots
 *         when i.dt < business_day and that date has a snapshot (including snapshot-only classes whose
 *         rooms no longer exist today), falling back to live rooms/room_locks otherwise.
 *      4) Preserve ROUND on ADR & TotalADR (2026_12_30_180000) and legacy LT372 note wording.
 *  - R658 (#18 INHOUSE_GUESTS, rpt_inhouse_guests + tpl #18):
 *      1) Emit DayRoomCount (1 on first row per (StayDate, RentalRoomId), 0 otherwise) so daily
 *         "Tổng ngày" subtotals and multi-day grand totals sum daily rooms consistently
 *         (e.g. 32 + 18 = 50 on 07/09..08/09, matching #04 INHOUSE_ROOMS and guest-night basis).
 *      2) Use COUNT(DISTINCT StayDate, RentalRoomId) for TotalRoom and NationalityRoomCount.
 *      3) Add "Tổng ngày" pms-group-custom-row at data-group-level="0" and switch both main and
 *         nationality-summary grand total footers to {{aggregate.rows.sum.DayRoomCount}}.
 */
return new class extends Migration
{
    private const TPL94_BACKUP_NOTE = 'backup:2026_12_30_200000_r657_tpl94';

    private const TPL18_BACKUP_NOTE = 'backup:2026_12_30_200000_r658_tpl18';

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->updateTemplate94Up();
        $this->updateTemplate18Up();
        $this->updateFieldSchemasUp();
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->updateFieldSchemasDown();
        $this->restoreTemplateFromBackup(18, self::TPL18_BACKUP_NOTE);
        $this->restoreTemplateFromBackup(94, self::TPL94_BACKUP_NOTE);
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $rtsDailyOld = <<<'SQL'
    ), daily AS (
        SELECT i.dt,i.id,i.code,i.name,i.orders,i.inventory,
               COALESCE((SELECT MAX(s.ooo) FROM night_audit_room_type_snapshots s
                         WHERE s.snapshot_date=i.dt AND s.room_type_code=i.code AND s.room_type=i.name),i.locked) ooo,
               COALESCE(a.rev,0) rev,COALESCE(a.rm,0) rm,COALESCE(a.nights,0) nights,COALESCE(a.hu,0) hu
        FROM inventory i LEFT JOIN amounts a ON a.dt=i.dt AND a.class_id=i.id
        UNION ALL
        SELECT dt,0,'','Booking Revenue',2147483647,0,0,rev,rm,0,0 FROM amounts
        WHERE class_id IS NULL AND COALESCE(p_room_class_id,'') IN ('','0') AND rev<>0
    ), grouped AS (
        SELECT period_start,id,code,name,orders,
               SUM(inventory) inv,SUM(ooo) blocked,SUM(inventory-ooo) available,
               SUM(rev) revenue,SUM(IF(include_other,rev,rm)) adr_base,SUM(nights) occupied,SUM(hu) house_use
        FROM (SELECT daily.*, IF(p_group_day=1,dt,p_from_date) AS period_start FROM daily) bucket
        GROUP BY period_start,id,code,name,orders
    ), metrics AS (
        SELECT g.*,SUM(revenue) OVER (PARTITION BY period_start) period_rev,
               SUM(available) OVER (PARTITION BY period_start) period_av,
               ROW_NUMBER() OVER (ORDER BY period_start,orders,id) seq
        FROM grouped g
    )
    SELECT code RoomTypeCode, CONCAT(IF(p_group_day=1,DATE_FORMAT(period_start,'%d/%m/%Y · '),''),name) RoomType,
           inv Inventory, blocked OOO, available RoomAvailable, occupied NoOfNight, house_use HU,
           ROUND(adr_base/COALESCE(NULLIF(occupied-house_use,0),1),0) ADR, revenue Rev, /* rts_round_adr */
           COALESCE(100.0*revenue/NULLIF(period_rev,0),0) RevenuePercent,
           COALESCE(100.0*occupied/NULLIF(period_av,0),0) OccupancyPercent,
           IF(seq=1,ROUND(SUM(adr_base) OVER()/COALESCE(NULLIF(SUM(occupied-house_use) OVER(),0),1),0),0) TotalADR, /* rts_round_tadr */
           IF(seq=1 AND SUM(revenue) OVER()<>0,100,0) TotalShare,
           IF(seq=1,COALESCE(100.0*SUM(occupied) OVER()/NULLIF(SUM(available) OVER(),0),0),0) TotalOccupancy
    FROM metrics ORDER BY seq;
SQL;

        $rtsDailyNew = <<<'SQL'
    ), snap_dates AS (
        SELECT DISTINCT snapshot_date
        FROM night_audit_room_type_snapshots
        WHERE snapshot_date BETWEEN p_from_date AND p_to_date
    ), snap_rows AS (
        SELECT s.snapshot_date,
               s.room_type_id,
               s.room_type_code,
               MAX(s.room_type) AS room_type,
               MAX(s.inventory) AS inventory,
               MAX(s.ooo) AS ooo,
               MAX(s.room_available) AS room_available
        FROM night_audit_room_type_snapshots s
        WHERE s.snapshot_date BETWEEN p_from_date AND p_to_date
        GROUP BY s.snapshot_date, s.room_type_id, s.room_type_code
    ), daily AS (
        SELECT i.dt,i.id,i.code,i.name,COALESCE(i.orders,2147483647) orders,
               IF(i.dt<business_day AND sd.snapshot_date IS NOT NULL, COALESCE(sn.inventory,0), i.inventory) inventory,
               IF(i.dt<business_day AND sd.snapshot_date IS NOT NULL, COALESCE(sn.ooo,0), i.locked) ooo,
               IF(i.dt<business_day AND sd.snapshot_date IS NOT NULL, COALESCE(sn.room_available,sn.inventory-sn.ooo,0), i.inventory-i.locked) avail,
               COALESCE(a.rev,0) rev,COALESCE(a.rm,0) rm,COALESCE(a.nights,0) nights,COALESCE(a.hu,0) hu
        FROM inventory i
        LEFT JOIN snap_dates sd ON sd.snapshot_date=i.dt
        LEFT JOIN snap_rows sn ON sn.snapshot_date=i.dt
            AND (sn.room_type_id=i.id OR (sn.room_type_id IS NULL AND sn.room_type_code=i.code))
        LEFT JOIN amounts a ON a.dt=i.dt AND a.class_id=i.id
        UNION ALL
        SELECT sr.snapshot_date,COALESCE(rc.id,sr.room_type_id,0),COALESCE(rc.code,sr.room_type_code,''),
               COALESCE(rc.name,sr.room_type,''),COALESCE(rc.orders,2147483647),
               sr.inventory,sr.ooo,COALESCE(sr.room_available,sr.inventory-sr.ooo),
               COALESCE(a.rev,0),COALESCE(a.rm,0),COALESCE(a.nights,0),COALESCE(a.hu,0)
        FROM snap_rows sr
        LEFT JOIN room_classes rc ON rc.id=sr.room_type_id OR (sr.room_type_id IS NULL AND rc.code=sr.room_type_code)
        LEFT JOIN amounts a ON a.dt=sr.snapshot_date AND a.class_id=COALESCE(rc.id,sr.room_type_id)
        WHERE sr.snapshot_date<business_day
          AND (sr.inventory>0 OR sr.ooo>0 OR COALESCE(a.rev,0)<>0 OR COALESCE(a.nights,0)<>0)
          AND (COALESCE(p_room_class_id,'') IN ('','0') OR COALESCE(rc.id,sr.room_type_id)=p_room_class_id)
          AND NOT EXISTS (
              SELECT 1 FROM inventory i2
              WHERE i2.dt=sr.snapshot_date
                AND (i2.id=sr.room_type_id OR (sr.room_type_id IS NULL AND i2.code=sr.room_type_code))
          )
        UNION ALL
        SELECT dt,0,'','Booking Revenue',2147483647,0,0,0,rev,rm,0,0 FROM amounts
        WHERE class_id IS NULL AND COALESCE(p_room_class_id,'') IN ('','0') AND rev<>0
    ), grouped AS (
        SELECT period_start,id,code,name,orders,
               SUM(inventory) inv,SUM(ooo) blocked,SUM(avail) available,
               SUM(rev) revenue,SUM(IF(include_other,rev,rm)) adr_base,SUM(nights) occupied,SUM(hu) house_use
        FROM (SELECT daily.*, IF(p_group_day=1,dt,p_from_date) AS period_start FROM daily) bucket
        GROUP BY period_start,id,code,name,orders
    ), metrics AS (
        SELECT g.*,
               SUM(revenue) OVER (PARTITION BY period_start) period_rev,
               SUM(available) OVER (PARTITION BY period_start) period_av,
               SUM(adr_base) OVER (PARTITION BY period_start) period_adr_base,
               SUM(occupied) OVER (PARTITION BY period_start) period_occ,
               SUM(house_use) OVER (PARTITION BY period_start) period_hu,
               ROW_NUMBER() OVER (ORDER BY period_start,COALESCE(orders,2147483647),id) seq
        FROM grouped g
    )
    SELECT /* r657_grp */ DATE_FORMAT(period_start,'%d/%m/%Y') DateGroup,
           code RoomTypeCode, name RoomType,
           inv Inventory, blocked OOO, available RoomAvailable, occupied NoOfNight, house_use HU,
           ROUND(adr_base/COALESCE(NULLIF(occupied-house_use,0),1),0) ADR, revenue Rev, /* rts_round_adr */
           COALESCE(100.0*revenue/NULLIF(period_rev,0),0) RevenuePercent,
           COALESCE(100.0*occupied/NULLIF(period_av,0),0) OccupancyPercent,
           ROUND(period_adr_base/COALESCE(NULLIF(period_occ-period_hu,0),1),0) DayADR,
           IF(period_rev<>0,100,0) DayShare,
           COALESCE(100.0*period_occ/NULLIF(period_av,0),0) DayOccupancy,
           IF(seq=1,ROUND(SUM(adr_base) OVER()/COALESCE(NULLIF(SUM(occupied-house_use) OVER(),0),1),0),0) TotalADR, /* rts_round_tadr */
           IF(seq=1 AND SUM(revenue) OVER()<>0,100,0) TotalShare,
           IF(seq=1,COALESCE(100.0*SUM(occupied) OVER()/NULLIF(SUM(available) OVER(),0),0),0) TotalOccupancy
    FROM metrics ORDER BY seq;
SQL;

        return [
            'rpt_supplementary_services' => [
                [
                    "          AND brs.service_date >= p_from_date\n          AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)",
                    "          AND /* r656_brs */ brs.service_date >= p_from_date\n          AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)\n          AND (\n              DATE(brs.service_date) < DATE(COALESCE(br.CheckoutDate, br.departure_date))\n              OR (\n                  DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date))\n                  AND COALESCE(br.is_day_use, 0) = 1\n                  AND DATE(brs.service_date) = DATE(br.arrival_date)\n              )\n          )",
                ],
                [
                    "          AND bcbd.service_date >= p_from_date\n          AND bcbd.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)",
                    "          AND /* r656_bcbd */ bcbd.service_date >= p_from_date\n          AND bcbd.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)\n          AND (\n              DATE(bcbd.service_date) < DATE(COALESCE(br.CheckoutDate, br.departure_date))\n              OR (\n                  DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date))\n                  AND COALESCE(br.is_day_use, 0) = 1\n                  AND DATE(bcbd.service_date) = DATE(br.arrival_date)\n              )\n          )",
                ],
            ],
            'rpt_room_type_statistics' => [
                [
                    "WHERE COALESCE(c.legacy_is_day_use,1)=1 AND r.room_number NOT LIKE '0%'",
                    "WHERE /* r657_int */ COALESCE(c.legacy_is_day_use,1)=1 AND r.room_number NOT LIKE '0%' AND COALESCE(r.is_internal,0)=0",
                ],
                [
                    $rtsDailyOld,
                    $rtsDailyNew,
                ],
            ],
            'rpt_inhouse_guests' => [
                [
                    'COUNT(*) AS NationalityGuestCount, COUNT(DISTINCT RentalRoomId) AS NationalityRoomCount,',
                    'COUNT(*) AS NationalityGuestCount, COUNT(/* r658_nat */ DISTINCT StayDate, RentalRoomId) AS NationalityRoomCount,',
                ],
                [
                    'SELECT COUNT(*) AS TotalGuest, COUNT(DISTINCT RentalRoomId) AS TotalRoom FROM report_rows',
                    'SELECT COUNT(*) AS TotalGuest, COUNT(/* r658_tot */ DISTINCT StayDate, RentalRoomId) AS TotalRoom FROM report_rows',
                ],
                [
                    "    SELECT\n        report_rows.*,\n        (report_rows.Gender = 'M') AS GenderMale,",
                    "    SELECT\n        report_rows.*,\n        IF(ROW_NUMBER() OVER (PARTITION BY report_rows.StayDate, report_rows.RentalRoomId ORDER BY report_rows.RoomOrder, report_rows.IsMainGuest DESC, report_rows.Guest) = 1, 1, 0) AS /* r658_drc */ DayRoomCount,\n        (report_rows.Gender = 'M') AS GenderMale,",
                ],
            ],
        ];
    }

    private function backupTemplateIfNeeded(int $templateId, string $note): void
    {
        $db = DB::connection();
        $exists = $db->table('template_versions')
            ->where('template_id', $templateId)
            ->where('note', $note)
            ->exists();
        if ($exists) {
            return;
        }

        $tpl = $db->table('templates')->where('id', $templateId)->first();
        if (! $tpl) {
            return;
        }

        $db->table('template_versions')->insert([
            'template_id' => $templateId,
            'report_data_source_id' => $tpl->report_data_source_id ?? null,
            'parameter_defaults' => $tpl->parameter_defaults ?? null,
            'version' => (string) ($tpl->version ?? '1.0'),
            'content_json' => $tpl->content_json,
            'content_html' => $tpl->content_html,
            'css' => $tpl->css,
            'note' => $note,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function restoreTemplateFromBackup(int $templateId, string $note): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates') || ! $db->getSchemaBuilder()->hasTable('template_versions')) {
            return;
        }

        $backup = $db->table('template_versions')
            ->where('template_id', $templateId)
            ->where('note', $note)
            ->orderByDesc('id')
            ->first();
        if (! $backup) {
            return;
        }

        $db->table('templates')->where('id', $templateId)->update([
            'content_json' => $backup->content_json,
            'content_html' => $backup->content_html,
            'css' => $backup->css,
            'version' => $backup->version,
            'updated_at' => now(),
        ]);

        $db->table('template_versions')->where('id', $backup->id)->delete();
    }

    private function updateTemplate94Up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $tpl = $db->table('templates')->where('id', 94)->first();
        if (! $tpl) {
            return;
        }

        $this->backupTemplateIfNeeded(94, self::TPL94_BACKUP_NOTE);

        $ref = require database_path('report_templates/room_type_statistics_reference.php');
        $def = $ref->definition();

        $db->table('templates')->where('id', 94)->update([
            'content_html' => $def['content_html'],
            'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
            'css' => $def['css'],
            'updated_at' => now(),
        ]);
    }

    private function updateTemplate18Up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $tpl = $db->table('templates')->where('id', 18)->first();
        if (! $tpl) {
            return;
        }

        $this->backupTemplateIfNeeded(18, self::TPL18_BACKUP_NOTE);

        $html = (string) $tpl->content_html;
        $css = (string) $tpl->css;
        $json = json_decode((string) $tpl->content_json, true);

        $detailRowMarker = '<td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr></tbody>';
        $detailWithSubtotal = '<td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr><tr class="pms-group-custom-row date-total" data-group-level="0"><td colspan="2"><b>Tổng ngày ({{row.StayDateGroup}})</b></td><td data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.sum.DayRoomCount}}</b></td><td colspan="2"><b>Số khách</b></td><td data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.count}}</b></td><td colspan="4"></td></tr></tbody>';
        if (! str_contains($html, 'pms-group-custom-row date-total')) {
            if (substr_count($html, $detailRowMarker) !== 1) {
                throw new RuntimeException('tpl #18: cannot uniquely locate detail row end marker.');
            }
            $html = str_replace($detailRowMarker, $detailWithSubtotal, $html);
        }

        $html = str_replace(
            '{{aggregate.rows.distinct_count.RentalRoomId}}',
            '{{aggregate.rows.sum.DayRoomCount}}',
            $html
        );

        if (! str_contains($css, '.date-total td')) {
            $css .= "\n.date-total td { background: #eef2f7; font-weight: 700; }\n";
        }

        if (is_array($json)) {
            if (isset($json['detail'][0]) && is_array($json['detail'][0])) {
                $customRows = is_array($json['detail'][0]['customRows'] ?? null) ? $json['detail'][0]['customRows'] : [];
                $hasDateTotal = false;
                foreach ($customRows as $cr) {
                    if (($cr['id'] ?? '') === 'inhouse_guests_date_total') {
                        $hasDateTotal = true;
                        break;
                    }
                }
                if (! $hasDateTotal) {
                    $customRows[] = [
                        'id' => 'inhouse_guests_date_total',
                        'scope' => 'group',
                        'level' => 0,
                        'className' => 'date-total',
                        'cells' => [
                            ['type' => 'text', 'content' => 'Tổng ngày ({{row.StayDateGroup}})', 'colspan' => 2],
                            ['type' => 'binding', 'binding' => 'group.sum.DayRoomCount', 'format' => 'number'],
                            ['type' => 'text', 'content' => 'Số khách', 'colspan' => 2],
                            ['type' => 'binding', 'binding' => 'group.count', 'format' => 'number'],
                            ['type' => 'text', 'content' => '', 'colspan' => 4],
                        ],
                    ];
                }
                $json['detail'][0]['customRows'] = $customRows;
            }
            $encodedJson = json_encode($json, JSON_UNESCAPED_UNICODE);
            $encodedJson = str_replace(
                '{{aggregate.rows.distinct_count.RentalRoomId}}',
                '{{aggregate.rows.sum.DayRoomCount}}',
                (string) $encodedJson
            );
        } else {
            $encodedJson = (string) $tpl->content_json;
        }

        $db->table('templates')->where('id', 18)->update([
            'content_html' => $html,
            'content_json' => $encodedJson,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    private function updateFieldSchemasUp(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('report_data_sources')) {
            return;
        }

        $this->appendSchemaFields(18, [
            ['name' => 'DayRoomCount', 'type' => 'number', 'nullable' => false],
        ]);
        $this->appendSchemaFields(70, [
            ['name' => 'DateGroup', 'type' => 'string', 'nullable' => false],
            ['name' => 'DayADR', 'type' => 'number', 'nullable' => false],
            ['name' => 'DayShare', 'type' => 'number', 'nullable' => false],
            ['name' => 'DayOccupancy', 'type' => 'number', 'nullable' => false],
        ]);
    }

    private function updateFieldSchemasDown(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('report_data_sources')) {
            return;
        }

        $this->removeSchemaFields(18, ['DayRoomCount']);
        $this->removeSchemaFields(70, ['DateGroup', 'DayADR', 'DayShare', 'DayOccupancy']);
    }

    private function appendSchemaFields(int $dsId, array $newFields): void
    {
        $ds = DB::table('report_data_sources')->where('id', $dsId)->first(['field_schema']);
        if (! $ds) {
            return;
        }
        $fields = json_decode((string) $ds->field_schema, true);
        if (! is_array($fields)) {
            return;
        }
        $existing = array_column($fields, 'name');
        $changed = false;
        foreach ($newFields as $nf) {
            if (! in_array($nf['name'], $existing, true)) {
                $fields[] = $nf;
                $changed = true;
            }
        }
        if ($changed) {
            DB::table('report_data_sources')->where('id', $dsId)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function removeSchemaFields(int $dsId, array $names): void
    {
        $ds = DB::table('report_data_sources')->where('id', $dsId)->first(['field_schema']);
        if (! $ds) {
            return;
        }
        $fields = json_decode((string) $ds->field_schema, true);
        if (! is_array($fields)) {
            return;
        }
        $filtered = array_values(array_filter(
            $fields,
            static fn ($f): bool => ! in_array($f['name'] ?? '', $names, true)
        ));
        if (count($filtered) !== count($fields)) {
            DB::table('report_data_sources')->where('id', $dsId)->update([
                'field_schema' => json_encode($filtered, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
