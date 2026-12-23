<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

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
        $patches = [
            'rpt_cancelled_invoices_payments_with_date' => [
                [
                    <<<'SQL'
            END AS Room1,
            COALESCE(NULLIF(srv.name, ''), duong.ServiceId, '')
SQL,
                    <<<'SQL'
            END AS Room1,
            CONCAT(v_prefix, COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id)) AS CheckoutBookingCode,
            pt.id AS CheckoutRoomId,
            COALESCE(NULLIF(srv.name, ''), duong.ServiceId, '')
SQL,
                ],
                [
                    <<<'SQL'
            END AS Room1,
            COALESCE(NULLIF(pm.name, ''), duong.payment_method_id, 'Cash')
SQL,
                    <<<'SQL'
            END AS Room1,
            CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), pt.booking_id)) AS CheckoutBookingCode,
            pt.id AS CheckoutRoomId,
            COALESCE(NULLIF(pm.name, ''), duong.payment_method_id, 'Cash')
SQL,
                ],
                [
                    <<<'SQL'
          AND (
              (COALESCE(duong.amount, 0) < 0 AND COALESCE(am.amount, 0) > 0)
              OR (COALESCE(duong.amount, 0) = 0 AND COALESCE(am.amount, 0) = 0 AND duong.id > am.id)
          )
SQL,
                    <<<'SQL'
          -- am is the original payment. A refund has a positive reversal.
          AND COALESCE(duong.amount, 0) = -COALESCE(am.amount, 0)
          AND CASE
              WHEN duong.legacy_id IS NOT NULL AND am.legacy_id IS NOT NULL
                   AND duong.legacy_id <> am.legacy_id THEN duong.legacy_id > am.legacy_id
              WHEN duong.created_at IS NOT NULL AND am.created_at IS NOT NULL
                   AND duong.created_at <> am.created_at THEN duong.created_at > am.created_at
              ELSE duong.id > am.id
          END
SQL,
                ],
                [
                    <<<'SQL'
ABS(COALESCE(am.amount, 0)) AS AmountAm
SQL,
                    <<<'SQL'
COALESCE(am.amount, 0) AS AmountAm
SQL,
                ],
                [
                    <<<'SQL'
ABS(COALESCE(duong.amount, 0)) AS AmountDuong
SQL,
                    <<<'SQL'
-COALESCE(duong.amount, 0) AS AmountDuong
SQL,
                ],
                [
                    <<<'SQL'
ABS(COALESCE(duong.TotalAmount0, duong.Amount, 0)) AS AmountDuong
SQL,
                    <<<'SQL'
COALESCE(duong.TotalAmount0, duong.Amount, 0) AS AmountDuong
SQL,
                ],
                [
                    <<<'SQL'
COALESCE(am.UpdatedDate, duong.UpdatedDate)
SQL,
                    <<<'SQL'
COALESCE(duong.UpdatedDate, duong.CreatedDate, duong.Date)
SQL,
                ],
            ],
            'rpt_day_use_rooms' => [
                [
                    <<<'SQL'
AND DATE(prev.arrival_date) < DATE(br.arrival_date)
SQL,
                    <<<'SQL'
AND prev.status = 100 AND prev.id <> br.id
SQL,
                ],
            ],
            'rpt_transportation' => [
                [
                    <<<'SQL'
pickup_dropoff AS PickupDropoff,
        transport.note AS Note,
SQL,
                    <<<'SQL'
CASE WHEN transport.pickup_dropoff = 'null' THEN '' ELSE COALESCE(transport.pickup_dropoff, '') END AS PickupDropoff,
        CASE WHEN transport.note = 'null' THEN '' ELSE COALESCE(transport.note, '') END AS Note,
SQL,
                ],
            ],
            'rpt_room_forecast' => [
                [
                    <<<'SQL'
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND v_is_room_night_day_use = 1
                             )
                         )
                     )
                 )
                THEN er.id
SQL,
                    <<<'SQL'
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
                             )
                         )
                     )
                 )
                THEN er.id
SQL,
                ],
                [
                    <<<'SQL'
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND v_is_room_night_day_use = 1
                             )
                         )
                     )
                 )
                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0)) + COALESCE(er.children_qty, 0)
SQL,
                    <<<'SQL'
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
                             )
                         )
                     )
                 )
                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0)) + COALESCE(er.children_qty, 0)
SQL,
                ],
                [
                    <<<'SQL'
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND v_is_room_night_day_use = 1
                             )
                         )
                     )
                 )
                 AND UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%'
SQL,
                    <<<'SQL'
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
                             )
                         )
                     )
                 )
                 AND UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%'
SQL,
                ],
                [
                    <<<'SQL'
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND v_is_room_night_day_use = 1
                             )
                         )
                     )
                 )
                 AND COALESCE(er.room_internal, 0) = 0
SQL,
                    <<<'SQL'
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
                             )
                         )
                     )
                 )
                 AND COALESCE(er.room_internal, 0) = 0
SQL,
                ],
                [
                    <<<'SQL'
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt))
                 AND er.is_day_use = 1
                 AND COALESCE(prs.has_rm, 0) = 0
                THEN CASE
SQL,
                    <<<'SQL'
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1) AND er.arrival_date = c.dt AND er.departure_date = c.dt))
                 AND er.is_day_use = 1
                 AND COALESCE(prs.has_rm, 0) = 0
                THEN CASE
SQL,
                ],
            ],
        ];
        // Normalize nowdoc newlines on Windows before checking the procedure guards.
        foreach ($patches as $name => $pairs) {
            foreach ($pairs as $index => $pair) {
                $patches[$name][$index] = str_replace("\r\n", "\n", $pair);
            }
        }

        return $patches;
    }
};
