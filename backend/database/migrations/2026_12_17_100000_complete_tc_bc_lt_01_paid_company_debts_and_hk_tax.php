<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        // 1. Đồng bộ thuế/phí mặc định cho housekeeping_outlets đang để 0/0/0 từ hotel_services (Task 624).
        if (Schema::hasTable('housekeeping_outlets') && Schema::hasTable('hotel_services')) {
            DB::statement(<<<'SQL'
                UPDATE housekeeping_outlets AS ho
                INNER JOIN hotel_services AS hs
                    ON hs.code = COALESCE(NULLIF(TRIM(ho.service_code), ''), ho.code)
                SET
                    ho.default_service_charge_percent = COALESCE(hs.service_charge, 0),
                    ho.default_special_tax_percent = COALESCE(hs.special_tax, 0),
                    ho.default_tax_percent = COALESCE(hs.tax, 0)
                WHERE COALESCE(ho.default_service_charge_percent, 0) = 0
                  AND COALESCE(ho.default_special_tax_percent, 0) = 0
                  AND COALESCE(ho.default_tax_percent, 0) = 0
                  AND (COALESCE(hs.service_charge, 0) > 0 OR COALESCE(hs.special_tax, 0) > 0 OR COALESCE(hs.tax, 0) > 0)
            SQL);
        }

        // 2. Cập nhật SP rpt_paid_company_debts_legacy_army_v2 (Task 587 + Checklist D301):
        //    - Chuẩn hóa cận trên ngày (DATE(...) BETWEEN DATE(p_from_date) AND DATE(p_to_date)) tránh sót giao dịch cuối ngày.
        //    - Trả thêm CheckoutRoomId để double-click mã booking mở đúng Checkout.
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_paid_company_debts_legacy_army_v2`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_paid_company_debts_legacy_army_v2(
    IN p_from_date DATETIME,
    IN p_to_date DATETIME,
    IN p_view_type TINYINT,
    IN p_company_id BIGINT,
    IN p_group_by_company TINYINT,
    IN p_is_fb TINYINT
)
READS SQL DATA
BEGIN
    WITH debt_payments AS (
        SELECT
            p.id AS DebtRowKey,
            p.legacy_id AS LegacyDebtRowKey,
            p.legacy_pack5 AS LegacyPaidFlag,
            p.booking_room_id AS CheckoutRoomId,
            ROW_NUMBER() OVER (PARTITION BY p.id ORDER BY COALESCE(s.payment_date, '9999-12-31'), COALESCE(s.id, 0)) AS PaymentSortNo,
            COUNT(*) OVER (PARTITION BY p.id) AS DebtRowCount,
            CASE WHEN b.id IS NULL THEN NULL ELSE CONCAT(COALESCE(hs.prefix_booking_id, ''), b.id) END AS BookingId,
            DATE_FORMAT(p.date, '%d/%m/%Y') AS DateCN,
            COALESCE(r.room_number, br.room_number, '') AS Room,
            COALESCE(b.booking_name, p.guest_display, '') AS BookingName,
            CASE WHEN COALESCE(p_is_fb, 0) = 1 THEN NULL ELSE DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') END AS ArrivalDate,
            CASE WHEN COALESCE(p_is_fb, 0) = 1 THEN NULL ELSE DATE_FORMAT(COALESCE(br.CheckoutDate, DATE_ADD(b.arrival_date, INTERVAL b.num_of_days DAY)), '%d/%m/%Y') END AS DepartureDate,
            p.amount AS AmountCN,
            COALESCE(p.payment_method_id, 'AC') AS PaymentMethodCN,
            COALESCE(p.created_by, p.username, '') AS UserCN,
            DATE_FORMAT(s.payment_date, '%d/%m/%Y') AS DateTT,
            s.payment_date AS RawDateTT,
            s.amount AS AmountTT,
            COALESCE(s.payment_method_id, '') AS PaymentMethodTT,
            COALESCE(s.created_by, '') AS UserTT,
            COALESCE(s.description, '') AS Description,
            COALESCE(c.name, 'Chưa gán công ty') AS CompanyName,
            c.id AS CompanyId,
            s.id AS SettlementId,
            CASE WHEN COALESCE(p_view_type, 0) = 0 THEN DATE_FORMAT(p.date, '%d/%m/%Y') ELSE DATE_FORMAT(s.payment_date, '%d/%m/%Y') END AS DateGroup,
            CASE WHEN COALESCE(p_view_type, 0) = 0 THEN DATE(p.date) ELSE DATE(s.payment_date) END AS RawDateGroup,
            SUM(COALESCE(s.amount, 0)) OVER (
                PARTITION BY p.id
                ORDER BY COALESCE(s.payment_date, '9999-12-31'), COALESCE(s.id, 0)
                ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
            ) AS PaidRunning,
            SUM(COALESCE(s.amount, 0)) OVER (PARTITION BY p.id) AS PaidTotal
        FROM payments AS p
        LEFT JOIN payment_debt_settlements AS s
            ON (
                s.payment_id = p.id
                OR (s.payment_id IS NULL AND s.legacy_payment_table_id = p.legacy_id)
            )
           AND s.edit_flag = 0
        LEFT JOIN booking_rooms AS br ON br.id = p.booking_room_id
        LEFT JOIN bookings AS b ON b.id = COALESCE(p.booking_id, br.booking_id)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = COALESCE(b.company_id, p.company_id)
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        WHERE p.payment_method_id = 'AC'
          AND p.amount > 0
          AND p.edit_flag = 0
          AND (p_company_id IS NULL OR p_company_id = 0 OR p.company_id = p_company_id)
          AND (
              (COALESCE(p_is_fb, 0) = 0 AND (p.department_id IS NULL OR p.department_id <> 'FB'))
              OR (p_is_fb = 1 AND p.department_id = 'FB')
          )
          AND (
              (COALESCE(p_view_type, 0) = 0 AND DATE(p.date) BETWEEN DATE(p_from_date) AND DATE(p_to_date))
              OR (p_view_type = 1 AND DATE(s.payment_date) BETWEEN DATE(p_from_date) AND DATE(p_to_date))
          )
    ), final_rows AS (
        SELECT
            dp.*,
            CASE WHEN dp.PaymentSortNo = 1 THEN dp.AmountCN ELSE 0 END AS AmountCNForTotal,
            dp.AmountCN - dp.PaidRunning AS RemainAmount,
            CASE WHEN dp.LegacyDebtRowKey IS NOT NULL THEN CASE WHEN dp.LegacyPaidFlag = '1' THEN '☑' ELSE '' END
                 WHEN dp.PaidTotal >= dp.AmountCN THEN '☑' ELSE '' END AS IsPaidMarker,
            CASE WHEN dp.PaymentSortNo = dp.DebtRowCount THEN dp.AmountCN - dp.PaidTotal ELSE 0 END AS RemainAmountForTotal
        FROM debt_payments AS dp
    )
    SELECT
        fr.DebtRowKey, fr.CheckoutRoomId, fr.PaymentSortNo, fr.DebtRowCount, fr.BookingId, fr.DateCN,
        fr.Room, fr.BookingName, fr.ArrivalDate, fr.DepartureDate, fr.AmountCN,
        fr.AmountCNForTotal, fr.PaymentMethodCN, fr.UserCN, fr.DateTT, fr.AmountTT,
        fr.PaymentMethodTT, fr.RemainAmount, fr.RemainAmountForTotal, fr.UserTT,
        fr.Description, fr.CompanyName AS Company, fr.CompanyName, fr.CompanyId,
        fr.DateGroup, fr.IsPaidMarker,
        SUM(fr.AmountCNForTotal) OVER (PARTITION BY fr.DateGroup, fr.CompanyId) AS CompanyTotalDebt,
        SUM(COALESCE(fr.AmountTT, 0)) OVER (PARTITION BY fr.DateGroup, fr.CompanyId) AS CompanyTotalPaid,
        SUM(fr.RemainAmountForTotal) OVER (PARTITION BY fr.DateGroup, fr.CompanyId) AS CompanyRemaining,
        SUM(fr.AmountCNForTotal) OVER (PARTITION BY fr.DateGroup) AS DateTotalDebt,
        SUM(COALESCE(fr.AmountTT, 0)) OVER (PARTITION BY fr.DateGroup) AS DateTotalPaid,
        SUM(fr.RemainAmountForTotal) OVER (PARTITION BY fr.DateGroup) AS DateRemaining
    FROM final_rows AS fr
    ORDER BY
        CASE WHEN COALESCE(p_group_by_company, 0) = 1 THEN fr.CompanyName ELSE fr.RawDateGroup END ASC,
        CASE WHEN COALESCE(p_group_by_company, 0) = 1 THEN fr.RawDateGroup ELSE fr.CompanyName END ASC,
        fr.DebtRowKey ASC,
        fr.PaymentSortNo ASC;
END
SQL);

        // 3. Đồng bộ field_schema + template PAID_COMPANY_DEBTS (rowspan + subgroup footer + numeric XLSX markers).
        $now = now();
        $source = DB::table('report_data_sources')->where('code', 'PAID_COMPANY_DEBTS')->first();
        if ($source) {
            $fields = json_decode((string) ($source->field_schema ?? '[]'), true) ?: [];
            $hasCheckoutRoom = collect($fields)->contains(fn ($f) => ($f['name'] ?? '') === 'CheckoutRoomId');
            if (! $hasCheckoutRoom) {
                $fields[] = ['name' => 'CheckoutRoomId', 'label' => 'CheckoutRoomId', 'type' => 'string'];
                DB::table('report_data_sources')->where('id', $source->id)->update([
                    'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        $provider = require database_path('report_templates/paid_company_debts_reference.php');
        $def = $provider->definition();
        if (Schema::hasTable('templates')) {
            $templateIds = DB::table('templates')->where('report', 'PAID_COMPANY_DEBTS_REFERENCE')->pluck('id')->all();
            if (Schema::hasTable('report_definition_template')) {
                $linked = DB::table('report_definition_template AS rdt')
                    ->join('report_definitions AS rd', 'rd.id', '=', 'rdt.report_definition_id')
                    ->where('rd.code', 'PAID_COMPANY_DEBTS')
                    ->pluck('rdt.template_id')
                    ->all();
                $templateIds = array_values(array_unique(array_merge($templateIds, $linked)));
            }
            foreach (DB::table('templates')->whereIn('id', $templateIds)->get(['id', 'css']) as $tpl) {
                $css = $def['css'];
                if (str_contains((string) $tpl->css, 'pms-number-format:legacy-comma') && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                    $css = "/* pms-number-format:legacy-comma */\n" . $css;
                }
                DB::table('templates')->where('id', $tpl->id)->update([
                    'content_html' => $def['content_html'],
                    'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                    'css' => $css,
                    'page_size' => $def['page_size'],
                    'page_orientation' => $def['page_orientation'],
                    'margin_top' => $def['margin_top'],
                    'margin_right' => $def['margin_right'],
                    'margin_bottom' => $def['margin_bottom'],
                    'margin_left' => $def['margin_left'],
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Forward-only report parity fix.
    }
};
