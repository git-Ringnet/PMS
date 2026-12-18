<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Chi tiết công suất công ty:
 * - Booking có cả ngày đã sang ngày (số chụp) và ngày hôm nay / tương lai bị tách 2 dòng -> gộp 1 dòng / booking.
 * - Số đêm / Số phòng tính như hệ thống cũ sp_078 theo ngày đến - ngày đi của từng phòng (late check-in đã dời
 *   ngày đến của phòng), không theo ngày đến - ngày đi của cả đăng ký: late check-in không tính phí không còn
 *   bị tính đêm, phòng. Phòng Day Use (ngày đến = ngày đi) có 0 đêm.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_company_occupancy_detail' => [[
                "      FROM tmp_company_occ_detail\n"
                ."     WHERE RoomNight <> 0 OR RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue + FbRevenue + OtherRevenue <> 0\n"
                ."     ORDER BY CompanyName, ArrivalDate, BookingCode;",
                "      FROM (\n"
                ."        SELECT d.BookingId, MAX(d.BookingCode) BookingCode, MAX(d.ReferenceCode) ReferenceCode, d.CompanyCode, MAX(d.CompanyName) CompanyName,\n"
                ."               MAX(d.GuestName) GuestName, MAX(d.MarketSegment) MarketSegment, MAX(d.SourceCode) SourceCode,\n"
                ."               MAX(d.BookingDate) BookingDate, MAX(d.ArrivalDate) ArrivalDate, MAX(d.DepartureDate) DepartureDate,\n"
                ."               COALESCE(MAX(n.NoOfNight), 0) NoOfNight, COALESCE(MAX(n.NoOfRoom), 0) NoOfRoom,\n"
                ."               SUM(d.RoomNight) RoomNight, SUM(d.GuestNight) GuestNight, SUM(d.RoomRevenue) RoomRevenue, SUM(d.ExtraBedRevenue) ExtraBedRevenue,\n"
                ."               SUM(d.ChildSurchargeRevenue) ChildSurchargeRevenue, SUM(d.FbRevenue) FbRevenue, SUM(d.OtherRevenue) OtherRevenue, SUM(d.OriginalTotal) OriginalTotal,\n"
                ."               MAX(d.RoomType) RoomType, MAX(d.Nationality) Nationality\n"
                ."          FROM tmp_company_occ_detail d\n"
                ."          -- Số đêm / Số phòng như hệ thống cũ sp_078: theo ngày đến - ngày đi của từng phòng trong khoảng báo cáo\n"
                ."          LEFT JOIN (\n"
                ."            SELECT br.booking_id,\n"
                ."                   MAX(GREATEST(0, DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from)))) NoOfNight,\n"
                ."                   COUNT(DISTINCT br.id) NoOfRoom\n"
                ."              FROM booking_rooms br\n"
                ."              LEFT JOIN rooms r ON r.room_number = br.room_number\n"
                ."             WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)\n"
                ."               AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                ."               AND br.arrival_date <= v_to\n"
                ."               AND (COALESCE(br.CheckoutDate, br.departure_date) > v_from\n"
                ."                    OR (br.arrival_date = br.departure_date AND COALESCE(br.is_day_use, 0) = 1 AND br.arrival_date >= v_from))\n"
                ."             GROUP BY br.booking_id\n"
                ."          ) n ON n.booking_id = d.BookingId\n"
                ."         GROUP BY d.BookingId, d.CompanyCode\n"
                ."      ) t\n"
                ."     WHERE RoomNight <> 0 OR RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue + FbRevenue + OtherRevenue <> 0\n"
                ."     ORDER BY CompanyName, ArrivalDate, BookingCode;",
            ]],
        ];
    }
};
