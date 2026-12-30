<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fixes verified bugs & UI gaps surfaced by the 2026-12-29 full 69-report audit (excluding
 * `customeraccountbalancereport`, explicitly deferred by user):
 *  - #12 CANCELLED_ROOMS (`rpt_cancelled_rooms`): honor `p_division = '__all__'` (was returning 0 rows)
 *  - #23 RETURNING_GUESTS (`rpt_returning_guests`): fall back to `g.id_number` when `g.passport_number` is blank
 *  - #69 MANAGEMENT_REVENUE_STATISTICS (`rpt_management_revenue_statistics`): include Outlet 'FO' in FB-02
 *    so FO/FO/BF (250k) + FO/FO/BD (360k) roll into section totals (FO+HK+FB+MC == TOT-01)
 *  - #67 BOOKING_LOG_BY_TIME:
 *      + `rpt_booking_log_by_time`: align 0-night ARR between summary & detail; emit `BookingGroupHeader`
 *      + `templates.id = 73`: add `data-visible-by="parameters.p_show_detail"` branching:
 *          * OFF (`falsy`): legacy flat 19-col table
 *          * ON (`truthy`): legacy grouped hierarchical 12-col table (Booking group header + group total + grand total)
 *      + `templates.id = 73` `parameter_defaults`: clear `0` -> `""` for `p_source_code`, `p_booking_status`, `p_market_segment`
 *  - Convert 5 split-date reports (#64, #67, #68, #69, #70) to unified `date-range` picker
 *  - Standardize English option labels (`All`, `Charge`, `No Charge`, `ASC`, `DESC`) to Vietnamese (values unchanged)
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $this->patchCancelledRoomsUp($db);
        $this->patchReturningGuestsUp($db);
        $this->patchMgmtRevStatsUp($db);
        $this->patchBookingLogSpUp($db);
        $this->patchBookingLogTemplateUp($db);
        $this->patchUiSchemasUp($db);
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $this->patchUiSchemasDown($db);
        $this->patchBookingLogSpDown($db);
        $this->patchMgmtRevStatsDown($db);
        $this->patchReturningGuestsDown($db);
        $this->patchCancelledRoomsDown($db);
    }

    private function patchCancelledRoomsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_cancelled_rooms');
        if (str_contains($sql, "p_division = '__all__'")) {
            return;
        }
        $old = "OR p_division = '__current__'\n          OR CAST(p_division AS BINARY) = CAST(hs.division AS BINARY)";
        $new = "OR p_division = '__current__'\n          OR p_division = '__all__'\n          OR CAST(p_division AS BINARY) = CAST(hs.division AS BINARY)";
        $sql = $this->replaceOnce($sql, $old, $new, 'cancelled_rooms up __all__');
        $this->recreateProc($db, 'rpt_cancelled_rooms', $sql);
    }

    private function patchCancelledRoomsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_cancelled_rooms');
        if (!str_contains($sql, "p_division = '__all__'")) {
            return;
        }
        $old = "OR p_division = '__current__'\n          OR p_division = '__all__'\n          OR CAST(p_division AS BINARY) = CAST(hs.division AS BINARY)";
        $new = "OR p_division = '__current__'\n          OR CAST(p_division AS BINARY) = CAST(hs.division AS BINARY)";
        $sql = $this->replaceOnce($sql, $old, $new, 'cancelled_rooms down __all__');
        $this->recreateProc($db, 'rpt_cancelled_rooms', $sql);
    }

    private function patchReturningGuestsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_returning_guests');
        if (str_contains($sql, 'NULLIF(TRIM(g.id_number)')) {
            return;
        }
        $oldSel = 'g.passport_number AS passport,';
        $newSel = "COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), '')) AS passport,";
        $sql = $this->replaceOnce($sql, $oldSel, $newSel, 'returning_guests up select');

        $oldWhere = "AND NULLIF(TRIM(g.passport_number), '') IS NOT NULL";
        $newWhere = "AND COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), '')) IS NOT NULL";
        $sql = $this->replaceOnce($sql, $oldWhere, $newWhere, 'returning_guests up where');
        $this->recreateProc($db, 'rpt_returning_guests', $sql);
    }

    private function patchReturningGuestsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_returning_guests');
        if (!str_contains($sql, 'NULLIF(TRIM(g.id_number)')) {
            return;
        }
        $oldSel = "COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), '')) AS passport,";
        $newSel = 'g.passport_number AS passport,';
        $sql = $this->replaceOnce($sql, $oldSel, $newSel, 'returning_guests down select');

        $oldWhere = "AND COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), '')) IS NOT NULL";
        $newWhere = "AND NULLIF(TRIM(g.passport_number), '') IS NOT NULL";
        $sql = $this->replaceOnce($sql, $oldWhere, $newWhere, 'returning_guests down where');
        $this->recreateProc($db, 'rpt_returning_guests', $sql);
    }

    private function patchMgmtRevStatsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_management_revenue_statistics');
        if (str_contains($sql, "COALESCE(sb.Outlet, '') IN ('', 'RC', 'FO')")) {
            return;
        }
        $old = "COALESCE(sb.Outlet, '') IN ('', 'RC') OR sb.DepartmentId = 'FB'";
        $new = "COALESCE(sb.Outlet, '') IN ('', 'RC', 'FO') OR sb.DepartmentId = 'FB'";
        $sql = $this->replaceOnce($sql, $old, $new, 'mgmt_rev_stats up FO outlet');
        $this->recreateProc($db, 'rpt_management_revenue_statistics', $sql);
    }

    private function patchMgmtRevStatsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_management_revenue_statistics');
        if (!str_contains($sql, "COALESCE(sb.Outlet, '') IN ('', 'RC', 'FO')")) {
            return;
        }
        $old = "COALESCE(sb.Outlet, '') IN ('', 'RC', 'FO') OR sb.DepartmentId = 'FB'";
        $new = "COALESCE(sb.Outlet, '') IN ('', 'RC') OR sb.DepartmentId = 'FB'";
        $sql = $this->replaceOnce($sql, $old, $new, 'mgmt_rev_stats down FO outlet');
        $this->recreateProc($db, 'rpt_management_revenue_statistics', $sql);
    }

    private function patchBookingLogSpUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_booking_log_by_time');
        if (str_contains($sql, 'BookingGroupHeader')) {
            return;
        }

        // 1. Align 0-night ARR in summary branch with detail branch (SUM(r.rev) instead of 0)
        $oldArr = 'ROUND(CASE WHEN SUM(r.room_nights) > 0 THEN SUM(r.rev) / SUM(r.room_nights) ELSE 0 END, 0) AS ARR,';
        $newArr = 'ROUND(CASE WHEN SUM(r.room_nights) > 0 THEN SUM(r.rev) / SUM(r.room_nights) ELSE SUM(r.rev) END, 0) AS ARR,';
        $sql = $this->replaceOnce($sql, $oldArr, $newArr, 'bklog up arr');

        // 2. Add BookingGroupHeader + RoomNightsNum columns in detail branch
        $oldDetTail = "CASE WHEN r.breakfast = 1 THEN 'BF' ELSE '' END AS Breakfast\n        FROM tmp_bklog_rooms r";
        $newDetTail = "CASE WHEN r.breakfast = 1 THEN 'BF' ELSE '' END AS Breakfast,\n            CONCAT(r.booking_code, ' - ', r.group_name, ' - Company : ', r.company_name, ' - M.Segment : ', r.bk_type, ' - Status : ', r.status_name, CASE WHEN TRIM(COALESCE(r.note, '')) <> '' THEN CONCAT(' | Ghi chú: ', r.note) ELSE '' END) AS BookingGroupHeader,\n            r.room_nights AS RoomNightsNum\n        FROM tmp_bklog_rooms r";
        $sql = $this->replaceOnce($sql, $oldDetTail, $newDetTail, 'bklog up detail header');

        // 3. Add same columns in summary branch for schema parity
        $oldSumTail = "CASE WHEN MAX(r.breakfast) = 1 THEN 'BF' ELSE '' END AS Breakfast\n    FROM tmp_bklog_rooms r";
        $newSumTail = "CASE WHEN MAX(r.breakfast) = 1 THEN 'BF' ELSE '' END AS Breakfast,\n        CONCAT(r.booking_code, ' - ', r.group_name, ' - Company : ', r.company_name, ' - M.Segment : ', r.bk_type, ' - Status : ', r.status_name, CASE WHEN TRIM(COALESCE(r.note, '')) <> '' THEN CONCAT(' | Ghi chú: ', r.note) ELSE '' END) AS BookingGroupHeader,\n        SUM(r.room_nights) AS RoomNightsNum\n    FROM tmp_bklog_rooms r";
        $sql = $this->replaceOnce($sql, $oldSumTail, $newSumTail, 'bklog up summary header');

        $this->recreateProc($db, 'rpt_booking_log_by_time', $sql);

        // Keep data source field_schema in sync
        $ds = $db->table('report_data_sources')->where('code', 'BOOKING_LOG_BY_TIME')->first();
        if ($ds) {
            $fields = json_decode($ds->field_schema ?? '[]', true) ?: [];
            $existingNames = array_column($fields, 'name');
            if (!in_array('BookingGroupHeader', $existingNames, true)) {
                $fields[] = ['name' => 'BookingGroupHeader', 'type' => 'string', 'nullable' => false];
            }
            if (!in_array('RoomNightsNum', $existingNames, true)) {
                $fields[] = ['name' => 'RoomNightsNum', 'type' => 'integer', 'nullable' => false];
            }
            $db->table('report_data_sources')->where('id', $ds->id)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function patchBookingLogSpDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_booking_log_by_time');
        if (!str_contains($sql, 'BookingGroupHeader')) {
            return;
        }
        $sql = $this->replaceOnce(
            $sql,
            'ROUND(CASE WHEN SUM(r.room_nights) > 0 THEN SUM(r.rev) / SUM(r.room_nights) ELSE SUM(r.rev) END, 0) AS ARR,',
            'ROUND(CASE WHEN SUM(r.room_nights) > 0 THEN SUM(r.rev) / SUM(r.room_nights) ELSE 0 END, 0) AS ARR,',
            'bklog down arr'
        );
        $sql = $this->replaceOnce(
            $sql,
            "CASE WHEN r.breakfast = 1 THEN 'BF' ELSE '' END AS Breakfast,\n            CONCAT(r.booking_code, ' - ', r.group_name, ' - Company : ', r.company_name, ' - M.Segment : ', r.bk_type, ' - Status : ', r.status_name, CASE WHEN TRIM(COALESCE(r.note, '')) <> '' THEN CONCAT(' | Ghi chú: ', r.note) ELSE '' END) AS BookingGroupHeader,\n            r.room_nights AS RoomNightsNum\n        FROM tmp_bklog_rooms r",
            "CASE WHEN r.breakfast = 1 THEN 'BF' ELSE '' END AS Breakfast\n        FROM tmp_bklog_rooms r",
            'bklog down detail header'
        );
        $sql = $this->replaceOnce(
            $sql,
            "CASE WHEN MAX(r.breakfast) = 1 THEN 'BF' ELSE '' END AS Breakfast,\n        CONCAT(r.booking_code, ' - ', r.group_name, ' - Company : ', r.company_name, ' - M.Segment : ', r.bk_type, ' - Status : ', r.status_name, CASE WHEN TRIM(COALESCE(r.note, '')) <> '' THEN CONCAT(' | Ghi chú: ', r.note) ELSE '' END) AS BookingGroupHeader,\n        SUM(r.room_nights) AS RoomNightsNum\n    FROM tmp_bklog_rooms r",
            "CASE WHEN MAX(r.breakfast) = 1 THEN 'BF' ELSE '' END AS Breakfast\n    FROM tmp_bklog_rooms r",
            'bklog down summary header'
        );
        $this->recreateProc($db, 'rpt_booking_log_by_time', $sql);

        $ds = $db->table('report_data_sources')->where('code', 'BOOKING_LOG_BY_TIME')->first();
        if ($ds) {
            $fields = array_values(array_filter(
                json_decode($ds->field_schema ?? '[]', true) ?: [],
                fn($f) => !in_array($f['name'] ?? '', ['BookingGroupHeader', 'RoomNightsNum'], true)
            ));
            $db->table('report_data_sources')->where('id', $ds->id)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function patchBookingLogTemplateUp($db): void
    {
        $tpl = $db->table('templates')->where('id', 73)->first();
        if (!$tpl) {
            return;
        }

        // Fix `0 ×` placeholder on #67 selects by clearing `0` defaults to `""`
        $defaults = json_decode($tpl->parameter_defaults ?? '{}', true) ?: [];
        foreach (['p_source_code', 'p_booking_status', 'p_market_segment'] as $key) {
            if (array_key_exists($key, $defaults) && (string) $defaults[$key] === '0') {
                $defaults[$key] = '';
            }
        }

        $html = <<<'HTML'
<div class="report-header">
  <div class="hotel-header">
    <div class="hotel-logo">{{hotel.logo}}</div>
    <div class="hotel-information">
      <div><b>Địa Chỉ:</b> {{hotel.address}}</div>
      <div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div>
    </div>
  </div>
  <hr class="header-divider">
  <h1>NHẬT KÝ ĐẶT PHÒNG THEO THỜI GIAN</h1>
  <p class="period"><b>Ngày:</b> {{parameters.p_start_date}} &nbsp; ~ &nbsp; {{parameters.p_end_date}}</p>
</div>
<section class="pms-conditional-block" data-condition-id="bklog_summary" data-visible-by="parameters.p_show_detail" data-visible-when="falsy">
  <table class="bklog-table">
    <colgroup>
      <col style="width:2.5%"><col style="width:5%"><col style="width:6.5%"><col style="width:4.5%"><col style="width:8%">
      <col style="width:8%"><col style="width:3.5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:5.5%">
      <col style="width:3%"><col style="width:4.5%"><col style="width:3.5%"><col style="width:3%"><col style="width:6.5%">
      <col style="width:5%"><col style="width:6%"><col style="width:6.5%"><col style="width:7.5%">
    </colgroup>
    <thead>
      <tr>
        <th>STT</th>
        <th>Người Tạo</th>
        <th>Ngày Tạo</th>
        <th>Mã ĐK</th>
        <th>Tên ĐK</th>
        <th>Công Ty / TA</th>
        <th>Thị Trường</th>
        <th>Trạng Thái</th>
        <th>Ngày Đến</th>
        <th>Ngày Đi</th>
        <th>Đêm</th>
        <th>SLP/Đêm</th>
        <th>SLK</th>
        <th>BF</th>
        <th>Loại Phòng</th>
        <th>Phòng</th>
        <th>Giá Phòng TB</th>
        <th>Tổng Doanh Thu</th>
        <th>Ghi Chú ĐK</th>
      </tr>
    </thead>
    <tbody>
      <tr class="pms-detail-row" data-source="rows">
        <td class="center" data-pms-value-type="number">{{row.STT}}</td>
        <td class="center" data-pms-value-type="string">{{row.Clerk}}</td>
        <td class="center" data-pms-value-type="string">{{row.ReservationTime}}</td>
        <td class="center" data-pms-value-type="string">{{row.BookingID}}</td>
        <td class="left" data-no-translate data-pms-value-type="string">{{row.GroupName}}</td>
        <td class="left" data-no-translate data-pms-value-type="string">{{row.CompanyName}}</td>
        <td class="center" data-pms-value-type="string">{{row.Type}}</td>
        <td class="center" data-pms-value-type="string">{{row.Status}}</td>
        <td class="center" data-pms-value-type="string">{{row.ARV}}</td>
        <td class="center" data-pms-value-type="string">{{row.DEPT}}</td>
        <td class="num" data-pms-value-type="number">{{row.Night|number}}</td>
        <td class="center" data-pms-value-type="string">{{row.Rms}}</td>
        <td class="num" data-pms-value-type="number">{{row.Gst|number}}</td>
        <td class="center" data-pms-value-type="string">{{row.Breakfast}}</td>
        <td class="left" data-pms-value-type="string">{{row.RoomType}}</td>
        <td class="left" data-pms-value-type="string">{{row.RoomAssigned}}</td>
        <td class="num" data-pms-value-type="number">{{row.ARR|number}}</td>
        <td class="num" data-pms-value-type="number">{{row.TLLRev|number}}</td>
        <td class="left" data-no-translate data-pms-value-type="string">{{row.Note}}</td>
      </tr>
    </tbody>
    <tfoot>
      <tr class="report-total-row">
        <td colspan="12" class="right">Tổng ({{summary.row_count}})</td>
        <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Gst|number}}</td>
        <td colspan="4"></td>
        <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TLLRev|number}}</td>
        <td></td>
      </tr>
    </tfoot>
  </table>
</section><!--pms-condition-end:bklog_summary-->
<section class="pms-conditional-block" data-condition-id="bklog_detail" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">
  <table class="bklog-table bklog-detail-table">
    <colgroup>
      <col style="width:4%"><col style="width:8%"><col style="width:12%"><col style="width:9%"><col style="width:8%">
      <col style="width:8%"><col style="width:5%"><col style="width:7%"><col style="width:5%"><col style="width:9%">
      <col style="width:12%"><col style="width:13%">
    </colgroup>
    <thead>
      <tr>
        <th>STT</th>
        <th>Người Dùng</th>
        <th>Ngày ĐK</th>
        <th>Loại Phòng</th>
        <th>Ngày Đến</th>
        <th>Ngày Đi</th>
        <th>Đêm</th>
        <th>SLP/Đêm</th>
        <th>SLK</th>
        <th>Số Phòng</th>
        <th>Giá Phòng TB</th>
        <th>Tổng Doanh Thu</th>
      </tr>
    </thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="BookingID">
      <tr class="pms-group-header bklog-group-header" data-group-level="0" data-group-field="BookingID" data-group-sort="ASC">
        <td colspan="12" class="left" data-no-translate>{{row.BookingGroupHeader}}</td>
      </tr>
      <tr class="pms-detail-row">
        <td class="center" data-pms-value-type="number">{{row.STT}}</td>
        <td class="center" data-pms-value-type="string">{{row.Clerk}}</td>
        <td class="center" data-pms-value-type="string">{{row.ReservationTime}}</td>
        <td class="center" data-pms-value-type="string">{{row.RoomType}}</td>
        <td class="center" data-pms-value-type="string">{{row.ARV}}</td>
        <td class="center" data-pms-value-type="string">{{row.DEPT}}</td>
        <td class="num" data-pms-value-type="number">{{row.Night|number}}</td>
        <td class="center" data-pms-value-type="string">{{row.Rms}}</td>
        <td class="num" data-pms-value-type="number">{{row.Gst|number}}</td>
        <td class="center" data-pms-value-type="string">{{row.RoomAssigned}}</td>
        <td class="num" data-pms-value-type="number">{{row.ARR|number}}</td>
        <td class="num" data-pms-value-type="number">{{row.TLLRev|number}}</td>
      </tr>
      <tr class="pms-group-custom-row bklog-group-total" data-group-level="0">
        <td colspan="7" class="right">Tổng Theo ĐK ({{group.count}} phòng)</td>
        <td class="num" data-pms-value-type="number">{{group.sum.RoomNightsNum|number}}</td>
        <td class="num" data-pms-value-type="number">{{group.sum.Gst|number}}</td>
        <td colspan="2"></td>
        <td class="num" data-pms-value-type="number">{{group.sum.TLLRev|number}}</td>
      </tr>
    </tbody>
    <tfoot>
      <tr class="report-total-row">
        <td colspan="7" class="right">Tổng ({{summary.row_count}} phòng)</td>
        <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.RoomNightsNum|number}}</td>
        <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Gst|number}}</td>
        <td colspan="2"></td>
        <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TLLRev|number}}</td>
      </tr>
    </tfoot>
  </table>
</section><!--pms-condition-end:bklog_detail-->
HTML;

        $css = (string) ($tpl->css ?? '');
        if (!str_contains($css, '.bklog-group-header')) {
            $css .= "\n.bklog-group-header td { background: #f1f5f9; font-weight: 600; text-align: left; padding: 5px 6px; }\n.bklog-group-total td { background: #f8fafc; font-weight: 600; }\n";
        }

        $db->table('templates')->where('id', 73)->update([
            'content_html' => $html,
            'css' => $css,
            'parameter_defaults' => json_encode($defaults, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function patchUiSchemasUp($db): void
    {
        // 1. Convert 5 split-date reports to unified `date-range` picker
        $splitDates = [
            'NATIONALITY_STATISTICS' => ['p_from_date', 'p_to_date'],
            'BOOKING_LOG_BY_TIME' => ['p_start_date', 'p_end_date'],
            'STARLET_ROOM_FORECAST' => ['p_from_date', 'p_to_date'],
            'MANAGEMENT_REVENUE_STATISTICS' => ['p_from_date', 'p_to_date'],
            'ROOM_TYPE_STATISTICS' => ['p_from_date', 'p_to_date'],
        ];
        foreach ($splitDates as $code => [$startKey, $endKey]) {
            $row = $db->table('report_definitions')->where('code', $code)->first();
            if (!$row) {
                continue;
            }
            $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
            foreach ($ui as &$f) {
                if (($f['name'] ?? '') === $startKey) {
                    $f['label'] = 'Ngày';
                    $f['control'] = 'date-range';
                    $f['range_end_parameter'] = $endKey;
                } elseif (($f['name'] ?? '') === $endKey) {
                    $f['label'] = 'Đến ngày';
                    $f['control'] = 'hidden';
                }
            }
            unset($f);
            $db->table('report_definitions')->where('id', $row->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }

        // 2. Standardize English option labels -> Vietnamese across all active reports (values untouched)
        $labelMap = [
            'All' => 'Tất cả',
            'Charge' => 'Thu phí',
            'No Charge' => 'Không thu phí',
            'ASC' => 'Tăng dần',
            'DESC' => 'Giảm dần',
        ];
        foreach ($db->table('report_definitions')->where('is_active', 1)->get() as $row) {
            $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
            $changed = false;
            foreach ($ui as &$f) {
                if (empty($f['options']) || !is_array($f['options'])) {
                    continue;
                }
                foreach ($f['options'] as &$opt) {
                    if (!is_array($opt)) {
                        continue;
                    }
                    $lbl = trim((string) ($opt['label'] ?? ''));
                    if (isset($labelMap[$lbl])) {
                        $opt['label'] = $labelMap[$lbl];
                        $changed = true;
                    }
                }
                unset($opt);
            }
            unset($f);
            if ($changed) {
                $db->table('report_definitions')->where('id', $row->id)->update([
                    'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function patchUiSchemasDown($db): void
    {
        $splitDates = [
            'NATIONALITY_STATISTICS' => ['p_from_date', 'p_to_date'],
            'BOOKING_LOG_BY_TIME' => ['p_start_date', 'p_end_date'],
            'STARLET_ROOM_FORECAST' => ['p_from_date', 'p_to_date'],
            'MANAGEMENT_REVENUE_STATISTICS' => ['p_from_date', 'p_to_date'],
            'ROOM_TYPE_STATISTICS' => ['p_from_date', 'p_to_date'],
        ];
        foreach ($splitDates as $code => [$startKey, $endKey]) {
            $row = $db->table('report_definitions')->where('code', $code)->first();
            if (!$row) {
                continue;
            }
            $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
            foreach ($ui as &$f) {
                if (($f['name'] ?? '') === $startKey) {
                    $f['label'] = 'Từ ngày';
                    $f['control'] = 'date';
                    unset($f['range_end_parameter']);
                } elseif (($f['name'] ?? '') === $endKey) {
                    $f['label'] = 'Đến ngày';
                    $f['control'] = 'date';
                }
            }
            unset($f);
            $db->table('report_definitions')->where('id', $row->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function getProcSql($db, string $procName): string
    {
        $rows = $db->select("SHOW CREATE PROCEDURE `{$procName}`");
        if (empty($rows)) {
            throw new RuntimeException("Procedure not found: {$procName}");
        }
        $sql = (string) ($rows[0]->{'Create Procedure'} ?? '');
        $sql = preg_replace('/CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE/', 'CREATE PROCEDURE', $sql);
        return str_replace("\r\n", "\n", $sql);
    }

    private function recreateProc($db, string $procName, string $sql): void
    {
        $db->unprepared("DROP PROCEDURE IF EXISTS `{$procName}`");
        $db->unprepared($sql);
    }

    private function replaceOnce(string $haystack, string $needle, string $replacement, string $label): string
    {
        $pos = strpos($haystack, $needle);
        if ($pos === false) {
            throw new RuntimeException("Patch anchor not found for {$label}");
        }
        return substr_replace($haystack, $replacement, $pos, strlen($needle));
    }
};
