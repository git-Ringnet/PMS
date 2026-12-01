<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $source = require database_path('migrations/2026_11_20_110000_align_company_debt_reports_with_legacy_contract.php');
        $sql = (new ReflectionMethod($source, 'paidProcedure'))->invoke($source);
        $changes = [
            "p.id AS DebtRowKey," => "p.id AS DebtRowKey,\n            p.legacy_id AS LegacyDebtRowKey,\n            p.legacy_pack5 AS LegacyPaidFlag,",
            "CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(b.id, p.booking_id, '')) AS BookingId," => "CASE WHEN b.id IS NULL THEN NULL ELSE CONCAT(COALESCE(hs.prefix_booking_id, ''), b.id) END AS BookingId,",
            "COALESCE(br.departure_date, DATE_ADD(b.arrival_date, INTERVAL b.num_of_days DAY))" => "COALESCE(br.CheckoutDate, DATE_ADD(b.arrival_date, INTERVAL b.num_of_days DAY))",
            "COALESCE(s.amount, 0) AS AmountTT," => "s.amount AS AmountTT,",
            "LEFT JOIN bookings AS b ON b.id = p.booking_id AND b.deleted_at IS NULL\n        LEFT JOIN booking_rooms AS br ON br.id = p.booking_room_id AND br.deleted_at IS NULL" => "LEFT JOIN booking_rooms AS br ON br.id = p.booking_room_id\n        LEFT JOIN bookings AS b ON b.id = COALESCE(p.booking_id, br.booking_id)",
            "LEFT JOIN companies AS c ON c.id = p.company_id" => "LEFT JOIN companies AS c ON c.id = COALESCE(b.company_id, p.company_id)",
            "GREATEST(0, dp.AmountCN - dp.PaidRunning) AS RemainAmount," => "dp.AmountCN - dp.PaidRunning AS RemainAmount,",
            "CASE WHEN dp.PaidTotal >= dp.AmountCN THEN '☑' ELSE '' END AS IsPaidMarker," => "CASE WHEN dp.LegacyDebtRowKey IS NOT NULL THEN CASE WHEN dp.LegacyPaidFlag = '1' THEN '☑' ELSE '' END\n                 WHEN dp.PaidTotal >= dp.AmountCN THEN '☑' ELSE '' END AS IsPaidMarker,",
            "CASE WHEN dp.PaymentSortNo = dp.DebtRowCount THEN GREATEST(0, dp.AmountCN - dp.PaidTotal) ELSE 0 END AS RemainAmountForTotal" => "CASE WHEN dp.PaymentSortNo = dp.DebtRowCount THEN dp.AmountCN - dp.PaidTotal ELSE 0 END AS RemainAmountForTotal",
        ];
        foreach ($changes as $before => $after) {
            if (substr_count($sql, $before) !== 1) {
                throw new RuntimeException("Không xác định được cấu trúc sp_294 mới: {$before}");
            }
            $sql = str_replace($before, $after, $sql);
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_paid_company_debts_legacy_army_v2`');
        DB::unprepared($sql);
    }

    public function down(): void
    {
        // Không hoàn nguyên phép tính công nợ hoặc dữ liệu lịch sử.
    }
};
