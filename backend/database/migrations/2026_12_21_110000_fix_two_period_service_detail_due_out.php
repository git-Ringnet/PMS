<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wave 3 (R624 TWO_PERIOD_REVENUE + R593 SERVICE_REVENUE_DETAIL + R612 DUE_OUT_ROOMS):
 * - R624: Bổ sung CheckoutRoomId & CheckoutBookingCode trong rpt_two_period_revenue, nâng cấp mẫu
 *   TWO_PERIOD_REVENUE_REFERENCE (font 9.5px Roboto, Title Case <th>, numeric Excel, data-no-translate).
 * - R593: Guard '0' cho RentalRoomId1/2 và fallback tên khách chuyển booking trong rpt_service_revenue_detail;
 *   chuyển bảng tổng hợp thứ 2 (service_revenue_detail_outlets) sang khối Designer `type: 'table'`
 *   để chỉnh sửa/co giãn/thêm/xóa cột đồng bộ; đồng bộ mặc định p_view_free giữa ui_schema & parameter_defaults.
 * - R612: Fallback giờ đi theo cấu hình StandardCheckOutTime ('12:00') khi cả departure_time & CheckoutTime NULL;
 *   đồng bộ mẫu DUE_OUT_ROOMS_STANDARD (font 10.5px Roboto, content_json ↔ content_html).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());

        if ($db->getDriverName() === 'mysql') {
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_two_period_revenue`');
            $db->unprepared($this->twoPeriodProcedureUp());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_service_revenue_detail`');
            $db->unprepared($this->serviceDetailProcedureUp());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_due_out_rooms`');
            $db->unprepared($this->dueOutProcedureUp());
        }

        $this->updateTwoPeriodMetadataAndTemplate($db, false);
        $this->updateServiceDetailMetadataAndTemplate($db, false);
        $this->updateDueOutTemplate($db, false);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());

        if ($db->getDriverName() === 'mysql') {
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_two_period_revenue`');
            $db->unprepared($this->twoPeriodProcedureDown());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_service_revenue_detail`');
            $db->unprepared($this->serviceDetailProcedureDown());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_due_out_rooms`');
            $db->unprepared($this->dueOutProcedureDown());
        }

        $this->updateTwoPeriodMetadataAndTemplate($db, true);
        $this->updateServiceDetailMetadataAndTemplate($db, true);
        $this->updateDueOutTemplate($db, true);
    }

    private function updateTwoPeriodMetadataAndTemplate($db, bool $rollback): void
    {
        $source = $db->table('report_data_sources')->where('object_name', 'rpt_two_period_revenue')->first();
        if ($source) {
            $fields = json_decode((string) ($source->field_schema ?? '[]'), true);
            if (is_array($fields)) {
                $extra = ['CheckoutRoomId', 'CheckoutBookingCode'];
                if ($rollback) {
                    $fields = array_values(array_filter($fields, static fn ($f) => ! in_array($f['name'] ?? '', $extra, true)));
                } else {
                    $existing = array_column($fields, 'name');
                    foreach ($extra as $fieldName) {
                        if (! in_array($fieldName, $existing, true)) {
                            $fields[] = ['name' => $fieldName, 'type' => 'string', 'nullable' => true];
                        }
                    }
                }
                $db->table('report_data_sources')->where('id', $source->id)->update([
                    'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }

        $tpl = $db->table('templates')->where('report', 'TWO_PERIOD_REVENUE_REFERENCE')->first();
        if ($tpl && ! $rollback) {
            $reference = (require database_path('report_templates/two_period_revenue_reference.php'))->definition();
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_json' => json_encode($reference['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $reference['content_html'],
                'css' => $reference['css'],
                'updated_at' => now(),
            ]);
        }
    }

    private function updateServiceDetailMetadataAndTemplate($db, bool $rollback): void
    {
        // Đồng bộ mặc định p_view_free giữa parameter_ui_schema và template parameter_defaults
        $def = $db->table('report_definitions')->where('code', 'SERVICE_REVENUE_DETAIL')->first();
        if ($def) {
            $schema = json_decode((string) ($def->parameter_ui_schema ?? '[]'), true);
            if (is_array($schema)) {
                foreach ($schema as &$param) {
                    if (($param['name'] ?? '') === 'p_view_free') {
                        $param['default'] = $rollback ? true : false;
                    }
                }
                unset($param);
                $db->table('report_definitions')->where('id', $def->id)->update([
                    'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }

        // Chuyển bảng tổng hợp thứ 2 (service_revenue_detail_outlets) sang khối Designer type='table'
        $tpl = $db->table('templates')->where('report', 'SERVICE_REVENUE_DETAIL_REFERENCE')->first();
        if (! $tpl) {
            return;
        }
        $blocks = json_decode((string) ($tpl->content_json ?? 'null'), true);
        if (! is_array($blocks) || ! is_array($blocks['detail'] ?? null)) {
            return;
        }

        if ($rollback) {
            $nextDetail = [];
            foreach ($blocks['detail'] as $block) {
                if (($block['id'] ?? '') === 'service_revenue_detail_outlets_title') {
                    continue;
                }
                if (($block['id'] ?? '') === 'service_revenue_detail_outlets' && ($block['type'] ?? '') === 'table') {
                    $nextDetail[] = [
                        'id' => 'service_revenue_detail_outlets',
                        'type' => 'text',
                        'content' => '<h2 class="srd-subtitle">Tổng doanh thu theo dịch vụ</h2><table class="srd-outlets"><thead><tr><th>Dịch Vụ</th><th>Giá Gốc</th><th>Phí Dịch Vụ</th><th>Thuế</th><th>Tổng</th></tr></thead><tbody><tr class="pms-detail-row" data-source="service_summary"><td>{{item.ServiceName}}</td><td class="num">{{item.OriginalRate|number}}</td><td class="num">{{item.ServiceChargeAmount|number}}</td><td class="num">{{item.TaxAmount|number}}</td><td class="num">{{item.Amount|number}}</td></tr></tbody></table>',
                    ];
                    continue;
                }
                $nextDetail[] = $block;
            }
            $blocks['detail'] = $nextDetail;
        } else {
            $hasTitle = false;
            foreach ($blocks['detail'] as $block) {
                if (($block['id'] ?? '') === 'service_revenue_detail_outlets_title') {
                    $hasTitle = true;
                }
            }
            $serviceSummaryTable = [
                'id' => 'service_revenue_detail_outlets',
                'type' => 'table',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'srd-outlets',
                'dataSource' => 'service_summary',
                'columns' => [
                    ['id' => 'srd_sum_service', 'field' => 'ServiceName', 'header' => 'Dịch Vụ', 'value' => 'item.ServiceName', 'width' => '36%', 'align' => 'left', 'format' => '', 'headerStyle' => ['textAlign' => 'center']],
                    ['id' => 'srd_sum_orig', 'field' => 'OriginalRate', 'header' => 'Giá Gốc', 'value' => 'item.OriginalRate', 'width' => '16%', 'align' => 'right', 'format' => 'number', 'headerStyle' => ['textAlign' => 'center']],
                    ['id' => 'srd_sum_sc', 'field' => 'ServiceChargeAmount', 'header' => 'Phí Dịch Vụ', 'value' => 'item.ServiceChargeAmount', 'width' => '16%', 'align' => 'right', 'format' => 'number', 'headerStyle' => ['textAlign' => 'center']],
                    ['id' => 'srd_sum_tax', 'field' => 'TaxAmount', 'header' => 'Thuế', 'value' => 'item.TaxAmount', 'width' => '16%', 'align' => 'right', 'format' => 'number', 'headerStyle' => ['textAlign' => 'center']],
                    ['id' => 'srd_sum_amount', 'field' => 'Amount', 'header' => 'Tổng', 'value' => 'item.Amount', 'width' => '16%', 'align' => 'right', 'format' => 'number', 'headerStyle' => ['textAlign' => 'center']],
                ],
                'customRows' => [],
            ];
            $nextDetail = [];
            foreach ($blocks['detail'] as $block) {
                if (($block['id'] ?? '') === 'service_revenue_detail_outlets') {
                    if (! $hasTitle) {
                        $nextDetail[] = [
                            'id' => 'service_revenue_detail_outlets_title',
                            'type' => 'text',
                            'content' => '<h2 class="srd-subtitle">Tổng doanh thu theo dịch vụ</h2>',
                        ];
                    }
                    $nextDetail[] = $serviceSummaryTable;
                    continue;
                }
                $nextDetail[] = $block;
            }
            $blocks['detail'] = $nextDetail;
        }

        $db->table('templates')->where('id', $tpl->id)->update([
            'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function updateDueOutTemplate($db, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'DUE_OUT_ROOMS_STANDARD')->first();
        if ($tpl && ! $rollback) {
            $reference = (require database_path('report_templates/due_out_rooms_reference.php'))->definition();
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_json' => json_encode($reference['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $reference['content_html'],
                'css' => $reference['css'],
                'updated_at' => now(),
            ]);
        }
    }

    private function twoPeriodProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_two_period_revenue`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_department VARCHAR(50),
    IN p_outlet VARCHAR(50),
    IN p_services VARCHAR(1000),
    IN p_user VARCHAR(50),
    IN p_order_by VARCHAR(20),
    IN p_order_direction VARCHAR(4),
    IN p_group_by_day TINYINT,
    IN p_show_registration TINYINT,
    IN p_show_dep_date TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_order_by VARCHAR(20) DEFAULT 'MA';
    DECLARE v_order_direction VARCHAR(4) DEFAULT 'ASC';

    SET v_order_by = CASE UPPER(TRIM(COALESCE(p_order_by, '')))
        WHEN 'DATE' THEN 'DATE'
        WHEN 'INVOICEID' THEN 'INVOICEID'
        WHEN 'ROOM' THEN 'ROOM'
        ELSE 'MA'
    END;
    SET v_order_direction = CASE UPPER(TRIM(COALESCE(p_order_direction, '')))
        WHEN 'DESC' THEN 'DESC'
        ELSE 'ASC'
    END;

    WITH sbd_agg AS (
        SELECT
            d.BillServiceId,
            SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0)) AS DetailOriginalRate,
            SUM(COALESCE(d.ServiceChargeAmount, 0)) AS DetailServiceChargeAmount,
            SUM(COALESCE(d.SpecialTaxAmount, 0)) AS DetailSpecialTaxAmount,
            SUM(COALESCE(d.TaxAmount, 0)) AS DetailTaxAmount
        FROM service_bill_details AS d
        GROUP BY d.BillServiceId
    ),
    base_rows AS (
        SELECT
            sb.Ma AS Ma,
            COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, 0) AS BookingKey,
            COALESCE(
                CONCAT(
                    COALESCE(hs.prefix_booking_id, ''),
                    COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
                ),
                ''
            ) AS RegisterID2,
            COALESCE(
                CONCAT(
                    COALESCE(hs.prefix_booking_id, ''),
                    COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
                ),
                ''
            ) AS CheckoutBookingCode,
            COALESCE(
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                CASE
                    WHEN NULLIF(sb.RegisterId1, 0) IS NOT NULL AND sb.RegisterId1 <> NULLIF(sb.RegisterID2, 0) THEN (
                        SELECT CASE WHEN COUNT(*) = 1 THEN MIN(tr.id) END
                        FROM booking_rooms AS tr
                        WHERE tr.booking_id = sb.RegisterID2
                          AND tr.status IN (0, 1, 2)
                          AND tr.deleted_at IS NULL
                    )
                    ELSE NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
                END,
                ''
            ) AS CheckoutRoomId,
            DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') AS ArrivalDateVW,
            DATE_FORMAT(COALESCE(br.CheckoutDate, br.departure_date, b.departure_date), '%d/%m/%Y') AS DepartureDateVW,
            COALESCE(NULLIF(b.booking_name, ''), NULLIF(sb.Guest, ''), '') AS Guest,
            DATE_FORMAT(sb.Date, '%d/%m/%Y') AS DateHDDV,
            COALESCE(sb.DescriptionServive, '') AS DescriptionServive,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                            * 100.0 / NULLIF(100.0 + COALESCE(sb.SpecialTax, 0), 0)
                            * 100.0 / NULLIF(100.0 + COALESCE(sb.ServiceCharge, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailOriginalRate
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                        * 100.0 / NULLIF(100.0 + COALESCE(srv.special_tax, srv_out.special_tax, 0), 0)
                        * 100.0 / NULLIF(100.0 + COALESCE(srv.service_charge, srv_out.service_charge, 0), 0)
                    )
                END,
                2
            ) AS OriginalRate,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                            * 100.0 / NULLIF(100.0 + COALESCE(sb.SpecialTax, 0), 0)
                            * COALESCE(sb.ServiceCharge, 0)
                            / NULLIF(100.0 + COALESCE(sb.ServiceCharge, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailServiceChargeAmount
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                        * 100.0 / NULLIF(100.0 + COALESCE(srv.special_tax, srv_out.special_tax, 0), 0)
                        * COALESCE(srv.service_charge, srv_out.service_charge, 0)
                        / NULLIF(100.0 + COALESCE(srv.service_charge, srv_out.service_charge, 0), 0)
                    )
                END,
                2
            ) AS ServiceChargeAmount,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                            * COALESCE(sb.SpecialTax, 0)
                            / NULLIF(100.0 + COALESCE(sb.SpecialTax, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailSpecialTaxAmount
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                        * COALESCE(srv.special_tax, srv_out.special_tax, 0)
                        / NULLIF(100.0 + COALESCE(srv.special_tax, srv_out.special_tax, 0), 0)
                    )
                END,
                2
            ) AS SpecialTaxAmount,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0)
                            * COALESCE(sb.Tax, 0)
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailTaxAmount
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0)
                        * COALESCE(srv.tax, srv_out.tax, 0)
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                    )
                END,
                2
            ) AS TaxAmount,
            COALESCE(sb.TotalAmount0, sb.Amount, 0) AS Amount,
            COALESCE(NULLIF(si.pack1, ''), method_summary.PaymentMethod, '') AS PaymentMethod,
            COALESCE(c.name, 'KHÁCH LẺ') AS Company,
            COALESCE(sb.Username, '') AS Username,
            COALESCE(sb.OpenTime, '') AS OpenTime,
            COALESCE(sb.Outlet, '') AS Outlet,
            COALESCE(o.name, sb.Outlet, '') AS OutletName,
            COALESCE(sb.ServiceId, '') AS ServiceId,
            COALESCE(srv.name, srv_out.name, sb.ServiceId, '') AS FirstNameService,
            DATE_FORMAT(si.invoice_date, '%Y-%m-%d') AS DateHDBH,
            DATE_FORMAT(si.invoice_date, '%d/%m/%Y') AS DateHDBHLabel,
            sb.InvoiceId AS InvoiceId,
            COALESCE(br.room_number, '') AS Room,
            DATE(sb.Date) AS ServiceDateSort,
            DATE(si.invoice_date) AS InvoiceDateSort
        FROM service_bills AS sb
        INNER JOIN sales_invoices AS si
            ON si.id = sb.InvoiceId
        LEFT JOIN sbd_agg AS da
            ON da.BillServiceId = sb.Ma
        LEFT JOIN (
            SELECT
                p.invoice_id,
                GROUP_CONCAT(DISTINCT p.payment_method_id ORDER BY p.payment_method_id SEPARATOR ', ') AS PaymentMethod,
                MAX(CASE WHEN COALESCE(pm.is_free, 0) = 0 THEN 1 ELSE 0 END) AS HasNonFreeMethod
            FROM payments AS p
            LEFT JOIN payment_methods AS pm
                ON pm.code = p.payment_method_id
            WHERE p.invoice_id IS NOT NULL
              AND p.edit_flag = 0
            GROUP BY p.invoice_id
        ) AS method_summary
            ON method_summary.invoice_id = si.id
        LEFT JOIN booking_rooms AS br
            ON br.id = COALESCE(
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
            )
        LEFT JOIN bookings AS b
            ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
        LEFT JOIN companies AS c
            ON c.id = COALESCE(b.company_id, sb.CompanyId2)
        LEFT JOIN hotel_services AS srv
            ON srv.code = sb.ServiceId
        LEFT JOIN hotel_services AS srv_out
            ON srv_out.code = sb.Outlet
        LEFT JOIN outlets AS o
            ON o.code = sb.Outlet
        LEFT JOIN hotel_settings AS hs
            ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.PaymentId IS NOT NULL
          AND si.invoice_date IS NOT NULL
          AND sb.Date IS NOT NULL
          AND (
              (
                  NULLIF(si.pack1, '') IS NOT NULL
                  AND NOT EXISTS (
                      SELECT 1
                      FROM payment_methods AS pm
                      WHERE pm.code = si.pack1
                        AND pm.is_free = 1
                  )
              )
              OR (
                  NULLIF(si.pack1, '') IS NULL
                  AND COALESCE(method_summary.HasNonFreeMethod, 0) = 1
              )
          )
          AND (
              (COALESCE(p_show_dep_date, 1) = 1
                  AND si.invoice_date >= p_from_date
                  AND si.invoice_date < DATE_ADD(p_to_date, INTERVAL 1 DAY))
              OR
              (COALESCE(p_show_dep_date, 1) = 0
                  AND DATE(sb.Date) = p_from_date)
          )
          AND (
              YEAR(sb.Date) <> YEAR(si.invoice_date)
              OR MONTH(sb.Date) <> MONTH(si.invoice_date)
          )
          AND (COALESCE(TRIM(p_department), '') = '' OR sb.DepartmentId = TRIM(p_department))
          AND (COALESCE(TRIM(p_outlet), '') = '' OR sb.Outlet = TRIM(p_outlet))
          AND (COALESCE(TRIM(p_user), '') = '' OR sb.Username = TRIM(p_user))
          AND (
              COALESCE(TRIM(p_services), '') = ''
              OR FIND_IN_SET(
                  UPPER(sb.ServiceId),
                  UPPER(REPLACE(TRIM(p_services), ' ', ''))
              ) > 0
          )
    )
    SELECT
        ROW_NUMBER() OVER (
            ORDER BY
                CASE WHEN COALESCE(p_group_by_day, 0) = 1 THEN base.InvoiceDateSort END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.BookingKey END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.BookingKey END DESC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.Ma END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.Ma END DESC,
                CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
                CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
                CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'ASC' THEN base.InvoiceId END ASC,
                CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'DESC' THEN base.InvoiceId END DESC,
                CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'ASC' THEN base.Room END ASC,
                CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'DESC' THEN base.Room END DESC,
                base.BookingKey ASC,
                base.Ma ASC
        ) AS STT,
        base.Ma,
        base.RegisterID2,
        base.CheckoutBookingCode,
        base.CheckoutRoomId,
        base.ArrivalDateVW,
        base.DepartureDateVW,
        base.Guest,
        base.DateHDDV,
        base.DescriptionServive,
        base.OriginalRate,
        base.ServiceChargeAmount,
        base.SpecialTaxAmount,
        base.TaxAmount,
        base.Amount,
        base.PaymentMethod,
        base.Company,
        base.Username,
        base.OpenTime,
        base.Outlet,
        base.OutletName,
        base.ServiceId,
        base.FirstNameService,
        base.DateHDBH,
        base.DateHDBHLabel,
        base.InvoiceId,
        base.Room
    FROM base_rows AS base
    ORDER BY
        CASE WHEN COALESCE(p_group_by_day, 0) = 1 THEN base.InvoiceDateSort END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.BookingKey END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.BookingKey END DESC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.Ma END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.Ma END DESC,
        CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
        CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
        CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'ASC' THEN base.InvoiceId END ASC,
        CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'DESC' THEN base.InvoiceId END DESC,
        CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'ASC' THEN base.Room END ASC,
        CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'DESC' THEN base.Room END DESC,
        base.BookingKey ASC,
        base.Ma ASC;
END
SQL;
    }

    private function twoPeriodProcedureDown(): string
    {
        return str_replace(
            [
                "            COALESCE(\n                CONCAT(\n                    COALESCE(hs.prefix_booking_id, ''),\n                    COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)\n                ),\n                ''\n            ) AS CheckoutBookingCode,\n            COALESCE(\n                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),\n                CASE\n                    WHEN NULLIF(sb.RegisterId1, 0) IS NOT NULL AND sb.RegisterId1 <> NULLIF(sb.RegisterID2, 0) THEN (\n                        SELECT CASE WHEN COUNT(*) = 1 THEN MIN(tr.id) END\n                        FROM booking_rooms AS tr\n                        WHERE tr.booking_id = sb.RegisterID2\n                          AND tr.status IN (0, 1, 2)\n                          AND tr.deleted_at IS NULL\n                    )\n                    ELSE NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')\n                END,\n                ''\n            ) AS CheckoutRoomId,\n",
                "        base.CheckoutBookingCode,\n        base.CheckoutRoomId,\n",
                "COALESCE(br.CheckoutDate, br.departure_date, b.departure_date)",
            ],
            [
                '',
                '',
                'COALESCE(br.departure_date, b.departure_date)',
            ],
            $this->twoPeriodProcedureUp()
        );
    }

    private function serviceDetailProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_service_revenue_detail`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(5),
    IN p_to_time VARCHAR(5),
    IN p_department VARCHAR(10),
    IN p_outlet VARCHAR(10),
    IN p_user VARCHAR(50),
    IN p_services VARCHAR(2000),
    IN p_view_free TINYINT,
    IN p_unpaid_only TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_to_date DATE;
    DECLARE v_from_date DATE;
    DECLARE v_by_time TINYINT;
    DECLARE v_from_time TIME;
    DECLARE v_to_time TIME;
    DECLARE v_services VARCHAR(2000);

    SET v_to_date = COALESCE(p_to_date, p_from_date, CURRENT_DATE());
    SET v_from_date = LEAST(COALESCE(p_from_date, v_to_date), v_to_date);
    SET v_by_time = IF(COALESCE(p_view_by_time, 0) = 1, 1, 0);
    SET v_from_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_from_time), '')), '00:00:00'), '00:00:00');
    SET v_to_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_to_time), '')), '23:59:00'), '23:59:59');
    SET v_services = UPPER(REPLACE(COALESCE(p_services, ''), ' ', ''));

    WITH bill_lines AS (
        SELECT
            sb.Ma AS bill_id,
            sb.PaymentId AS payment_id,
            DATE(sb.Date) AS bill_date,
            COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, NULLIF(sb.RegisterId1, 0)) AS booking_id,
            br.room_number,
            CASE WHEN br.booking_id = b.id THEN br.id END AS checkout_room_id,
            COALESCE(br.arrival_date, b.arrival_date) AS arrival_date,
            COALESCE(br.CheckoutDate, br.departure_date, b.departure_date) AS departure_date,
            COALESCE(
                NULLIF(TRIM(sb.Guest), ''),
                (
                    SELECT g2.full_name
                    FROM booking_room_guests brg2
                    INNER JOIN guests g2 ON g2.id = brg2.guest_id
                    WHERE brg2.booking_room_id = br.id
                      AND COALESCE(TRIM(g2.full_name), '') <> ''
                    ORDER BY COALESCE(brg2.is_primary, 0) DESC, brg2.id ASC
                    LIMIT 1
                ),
                NULLIF(TRIM(b.booking_name), ''),
                ''
            ) AS guest_name,
            COALESCE(sb.DescriptionServive, '') AS description,
            UPPER(TRIM(COALESCE(sb.Outlet, ''))) AS outlet_code,
            UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS sb_department_id,
            COALESCE(sb.Username, '') AS username,
            CASE
                WHEN UPPER(TRIM(COALESCE(d.ServiceId, ''))) = 'BF'
                     AND UPPER(TRIM(COALESCE(sb.ServiceId, ''))) <> 'RM'
                    THEN 'BS'
                ELSE UPPER(TRIM(COALESCE(d.ServiceId, '')))
            END AS service_id,
            COALESCE(d.OriginalRate, 0) AS original_rate,
            COALESCE(d.ServiceChargeAmount, 0) AS service_charge_amount,
            COALESCE(d.TaxAmount, 0) AS tax_amount,
            COALESCE(d.Amount, 0) AS amount
        FROM service_bills AS sb
        INNER JOIN service_bill_details AS d
            ON d.BillServiceId = sb.Ma
        LEFT JOIN booking_rooms AS br ON br.id = CASE
            WHEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0') IS NOT NULL
                THEN TRIM(sb.RentalRoomId2)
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
        LEFT JOIN bookings AS b
            ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, NULLIF(sb.RegisterId1, 0))
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= DATE_SUB(v_from_date, INTERVAL 1 DAY)
          AND sb.Date < DATE_ADD(v_to_date, INTERVAL 1 DAY)
          AND TIMESTAMP(DATE(sb.Date), COALESCE(NULLIF(TIME(sb.Date), '00:00:00'), TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00'))
              BETWEEN TIMESTAMP(DATE_SUB(v_from_date, INTERVAL v_by_time DAY), v_from_time)
                  AND TIMESTAMP(v_to_date, v_to_time)
          AND (COALESCE(TRIM(p_outlet), '') = '' OR sb.Outlet = TRIM(p_outlet))
          AND (COALESCE(TRIM(p_user), '') = '' OR sb.Username = TRIM(p_user))
          AND (COALESCE(p_unpaid_only, 0) = 0 OR sb.PaymentId IS NULL)
          AND (
              NULLIF(TRIM(CAST(sb.PaymentId AS CHAR)), '') IS NULL
              OR EXISTS (
                  SELECT 1
                  FROM payments AS p
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
              )
          )
    ),
    grouped AS (
        SELECT
            bl.bill_id, bl.payment_id, bl.bill_date, bl.booking_id, bl.room_number,
            bl.checkout_room_id, bl.arrival_date, bl.departure_date, bl.guest_name, bl.description,
            bl.outlet_code, bl.username, bl.service_id,
            SUM(bl.original_rate) AS original_rate,
            SUM(bl.service_charge_amount) AS service_charge_amount,
            SUM(bl.tax_amount) AS tax_amount,
            SUM(bl.amount) AS amount
        FROM bill_lines AS bl
        LEFT JOIN hotel_services AS srv_d ON srv_d.code = bl.service_id
        LEFT JOIN departments AS dep_d ON dep_d.id = srv_d.department_id
        WHERE (v_services IN ('', '*') OR FIND_IN_SET(bl.service_id, v_services) > 0)
          AND (
              COALESCE(TRIM(p_department), '') = ''
              OR (
                  (COALESCE(TRIM(p_outlet), '') <> '' OR v_services NOT IN ('', '*'))
                  AND bl.sb_department_id = UPPER(TRIM(p_department))
              )
              OR (
                  COALESCE(TRIM(p_outlet), '') = ''
                  AND v_services IN ('', '*')
                  AND (
                      (UPPER(TRIM(p_department)) = 'HK' AND bl.service_id IN ('MB', 'LA', 'BR'))
                      OR (UPPER(TRIM(p_department)) = 'FO' AND bl.sb_department_id = 'FO' AND bl.service_id NOT IN ('BF', 'BS', 'MB', 'LA', 'BR'))
                      OR (UPPER(TRIM(p_department)) = 'FB' AND (bl.sb_department_id = 'FB' OR bl.service_id IN ('BF', 'BS') OR (UPPER(COALESCE(dep_d.code, '')) = 'FB' AND bl.service_id <> 'SR')))
                      OR (UPPER(TRIM(p_department)) NOT IN ('HK', 'FO', 'FB') AND bl.sb_department_id = UPPER(TRIM(p_department)))
                  )
              )
          )
        GROUP BY bl.bill_id, bl.payment_id, bl.bill_date, bl.booking_id, bl.room_number,
            bl.checkout_room_id, bl.arrival_date, bl.departure_date, bl.guest_name, bl.description,
            bl.outlet_code, bl.username, bl.service_id
    ),
    payment_modes AS (
        SELECT
            g_key.payment_key AS payment_id,
            GROUP_CONCAT(DISTINCT p.payment_method_id ORDER BY p.payment_method_id SEPARATOR ', ') AS payment_mode
        FROM (
            SELECT DISTINCT g.payment_id AS payment_key
            FROM grouped AS g
            WHERE g.payment_id IS NOT NULL
        ) AS g_key
        INNER JOIN payments AS p
            ON (p.payment_id = g_key.payment_key OR (p.legacy_id IS NOT NULL AND p.legacy_id = g_key.payment_key))
        WHERE COALESCE(p.edit_flag, 0) = 0
          AND p.deleted_at IS NULL
          AND COALESCE(p.status, 0) <> 3
        GROUP BY g_key.payment_key
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY g.bill_date, g.service_id, g.bill_id) AS STT,
        g.bill_id AS BillId,
        DATE_FORMAT(g.bill_date, '%d/%m/%Y') AS BillDate,
        CASE WHEN g.booking_id IS NULL THEN '' ELSE CONCAT(COALESCE(hs.prefix_booking_id, ''), g.booking_id) END AS BookingCode,
        COALESCE(g.room_number, '') AS Room,
        COALESCE(g.checkout_room_id, '') AS CheckoutRoomId,
        g.guest_name AS GuestName,
        COALESCE(DATE_FORMAT(g.arrival_date, '%d/%m/%Y'), '') AS ArrivalDate,
        COALESCE(DATE_FORMAT(g.departure_date, '%d/%m/%Y'), '') AS DepartureDate,
        g.service_id AS ServiceId,
        CASE
            WHEN g.service_id = 'BF' THEN CONCAT('BF - ', COALESCE(srv.name, 'Ăn sáng'), ' (tách từ tiền phòng)')
            WHEN g.service_id = 'BS' THEN CONCAT('BF - ', COALESCE(bf.name, 'Ăn sáng'))
            WHEN srv.name IS NULL OR srv.name = '' THEN g.service_id
            ELSE CONCAT(g.service_id, ' - ', srv.name)
        END AS ServiceName,
        g.description AS Description,
        g.original_rate AS OriginalRate,
        g.service_charge_amount AS ServiceChargeAmount,
        g.tax_amount AS TaxAmount,
        g.amount AS Amount,
        CASE WHEN g.payment_id IS NULL THEN '' ELSE CAST(g.payment_id AS CHAR) END AS PaymentId,
        COALESCE(pmode.payment_mode, '') AS PaymentMode,
        g.username AS Username,
        CASE
            WHEN o.name IS NULL OR o.name = '' THEN g.outlet_code
            ELSE CONCAT(g.outlet_code, ' - ', o.name)
        END AS OutletName
    FROM grouped AS g
    LEFT JOIN hotel_services AS srv
        ON srv.code = g.service_id
    LEFT JOIN hotel_services AS bf
        ON bf.code = 'BF'
    LEFT JOIN outlets AS o
        ON o.code = g.outlet_code
    LEFT JOIN payment_modes AS pmode
        ON pmode.payment_id = g.payment_id
    LEFT JOIN hotel_settings AS hs
        ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
    ORDER BY g.bill_date, g.service_id, g.bill_id;
END
SQL;
    }

    private function serviceDetailProcedureDown(): string
    {
        return str_replace(
            [
                "COALESCE(br.CheckoutDate, br.departure_date, b.departure_date)",
                "NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0')",
                "NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')",
            ],
            [
                'COALESCE(br.departure_date, b.departure_date)',
                "NULLIF(TRIM(sb.RentalRoomId2), '')",
                "NULLIF(TRIM(sb.RentalRoomId1), '')",
            ],
            $this->serviceDetailProcedureUp()
        );
    }

    private function dueOutProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_due_out_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_class_id BIGINT,
    IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_std_checkout_time VARCHAR(5) DEFAULT '12:00';

    SELECT COALESCE(TIME_FORMAT(TIME(NULLIF(TRIM(value), '')), '%H:%i'), '12:00')
      INTO v_std_checkout_time
      FROM hotel_configs
     WHERE LOWER(name) = 'standardcheckouttime'
     LIMIT 1;
    IF v_std_checkout_time IS NULL OR v_std_checkout_time = '' THEN
        SET v_std_checkout_time = '12:00';
    END IF;

    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(LEAST(DATE(br0.arrival_date), DATE(COALESCE(br0.actual_arrival_date, br0.arrival_date)))) AS node_arrival,
            br0.arrival_time AS node_arrival_time,
            0 AS depth
        FROM booking_rooms AS br0
        WHERE br0.deleted_at IS NULL
          AND br0.status IN (0, 1, 2)
        UNION ALL
        SELECT
            cw.leaf_id,
            prev.id AS node_id,
            DATE(LEAST(DATE(prev.arrival_date), DATE(COALESCE(prev.actual_arrival_date, prev.arrival_date)))) AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1
        FROM chain_walk AS cw
        INNER JOIN booking_rooms AS prev
            ON prev.move_room = cw.node_id
           AND prev.id <> cw.node_id
           AND prev.deleted_at IS NULL
        WHERE cw.depth < 10
    ),
    chain_agg AS (
        SELECT
            leaf_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CAST(node_arrival AS CHAR), '') ORDER BY depth DESC), ',', 1), '') AS DATE) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            GROUP_CONCAT(DISTINCT CAST(node_id AS CHAR) ORDER BY depth DESC SEPARATOR ',') AS chain_room_ids
        FROM chain_walk
        GROUP BY leaf_id
    )
    SELECT
        CASE
            WHEN base.RoomQuantity = 1 THEN CAST(SUM(base.RoomQuantity) OVER (
                PARTITION BY base.DepartureDateSort
                ORDER BY base.RoomOrder, base.RentalRoomId, base.IsMainGuest DESC, base.GuestName
                ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
            ) AS UNSIGNED)
            ELSE NULL
        END AS STT,
        base.*
    FROM (
        SELECT
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS DepartureDateSort,
            DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y') AS DepartureDateGroup,
            1 AS PeriodGroup,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) ELSE NULL END AS BookingCode,
            CASE WHEN brg.is_primary = 1 THEN b.id ELSE NULL END AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomType,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y'),
                ' - ',
                COALESCE(
                    TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i'),
                    v_std_checkout_time
                )
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), ca.chain_arrival_date))
                        ELSE br.ActutalNumOfDays
                    END
                ELSE NULL
            END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.adults, 0) ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS Child,
            CASE
                WHEN brg.is_primary = 1
                    THEN CONCAT(COALESCE(br.adults, 0), ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))
                ELSE NULL
            END AS AdultChild,
            b.company_id AS CompanyId,
            c.name AS Company,
            b.booking_name AS BookingName,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(rs.vietnamese, rs.name) ELSE NULL END AS BookingStatusName,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            brg.is_primary AS IsMainGuest,
            r.orders AS RoomOrder,
            CASE WHEN brg.is_primary = 1 THEN 1 ELSE 0 END AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg
            ON brg.booking_room_id = br.id
           AND brg.status IN (0, 1, 2)
           AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')

        UNION ALL

        SELECT
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS DepartureDateSort,
            DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y') AS DepartureDateGroup,
            1 AS PeriodGroup,
            NULL AS BookingCode,
            NULL AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            NULL AS Room,
            NULL AS RoomType,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y'),
                ' - ',
                COALESCE(
                    TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i'),
                    v_std_checkout_time
                )
            ) AS DepartureDate,
            NULL AS RoomNight,
            NULL AS ExtraBed,
            NULL AS Adult,
            NULL AS Child,
            NULL AS AdultChild,
            b.company_id AS CompanyId,
            c.name AS Company,
            b.booking_name AS BookingName,
            NULL AS BookingStatusName,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            -1 AS IsMainGuest,
            r.orders AS RoomOrder,
            0 AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        INNER JOIN booking_children AS bc
            ON (
                EXISTS (
                    SELECT 1
                    FROM booking_room_children AS brc
                    WHERE brc.booking_child_id = bc.id
                      AND brc.booking_room_id = br.id
                      AND brc.status IN (0, 1, 2)
                      AND (brc.actual_checkout_date IS NULL OR DATE(brc.actual_checkout_date) >= DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
                )
                OR (
                    NOT EXISTS (SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc.id)
                    AND FIND_IN_SET(bc.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0
                    AND bc.child_status IN (0, 1, 2)
                )
            )
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND EXISTS (
              SELECT 1
              FROM booking_room_guests AS eligible_guest
              WHERE eligible_guest.booking_room_id = br.id
                AND eligible_guest.status IN (0, 1, 2)
                AND (eligible_guest.actual_checkout_date IS NULL OR DATE(eligible_guest.actual_checkout_date) >= DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
          )
    ) AS base
    ORDER BY base.DepartureDateSort, base.RoomOrder, base.RentalRoomId,
        base.IsMainGuest DESC, base.GuestName;
END
SQL;
    }

    private function dueOutProcedureDown(): string
    {
        return str_replace(
            [
                "    DECLARE v_std_checkout_time VARCHAR(5) DEFAULT '12:00';\n\n    SELECT COALESCE(TIME_FORMAT(TIME(NULLIF(TRIM(value), '')), '%H:%i'), '12:00')\n      INTO v_std_checkout_time\n      FROM hotel_configs\n     WHERE LOWER(name) = 'standardcheckouttime'\n     LIMIT 1;\n    IF v_std_checkout_time IS NULL OR v_std_checkout_time = '' THEN\n        SET v_std_checkout_time = '12:00';\n    END IF;\n\n",
                "                ' - ',\n                COALESCE(\n                    TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i'),\n                    v_std_checkout_time\n                )",
            ],
            [
                '',
                "                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))",
            ],
            $this->dueOutProcedureUp()
        );
    }
};
