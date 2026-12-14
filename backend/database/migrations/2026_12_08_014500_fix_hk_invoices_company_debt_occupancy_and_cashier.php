<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const HK_SHIFT_REPORTS = [
        'LAUNDRY_INVOICES',
        'BREAKAGE_INVOICES',
        'MINIBAR_INVOICES',
        'LAUNDRY_INVOICES_BY_PRODUCT',
        'BREAKAGE_INVOICES_BY_PRODUCT',
        'MINIBAR_INVOICES_BY_PRODUCT',
    ];

    private const OCCUPANCY_REPORTS = [
        'COMPANY_OCCUPANCY_DETAIL',
        'COMPANY_OCCUPANCY',
    ];

    // Exact signatures and bodies installed by the 2026-11-26 snapshot migrations.
    private const OCCUPANCY_SNAPSHOT_SHA256 = [
        'rpt_company_occupancy' => '9480bd00589d8bfbf4cbf011388b9b429b55e0bcbb30cacc86bd9c92ce2fdf0d',
        'rpt_company_occupancy_detail' => 'c27393c2fa713099d9178cbded34d31caeffd96f03c3031b7048d2590a27cf90',
    ];

    private const BACKUP_KEY = '_previous_lookup_20261208_0145';

    // Bản snapshot Night Audit (migration 2026_11_04/2026_11_23) đã viết lại 2 procedure này;
    // patch bên dưới chỉ dành cho bản cũ, gặp bản snapshot thì bỏ qua để không chặn migrate.
    private const OCCUPANCY_SNAPSHOT_MARKERS = [
        'rpt_company_occupancy' => 'night_audit_company_occupancy_snapshots',
        'rpt_company_occupancy_detail' => 'night_audit_company_occupancy_snapshots',
    ];

    public function up(): void
    {
        $this->applyProcedurePatches(false);
        $this->updateUiSchemas(false);
    }

    public function down(): void
    {
        $this->updateUiSchemas(true);
        $this->applyProcedurePatches(true);
    }

    private function applyProcedurePatches(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $patches = $this->patches();
        foreach (self::OCCUPANCY_SNAPSHOT_SHA256 as $name => $expectedHash) {
            $definition = $db->selectOne('SHOW CREATE PROCEDURE `'.$name.'`', [], false);
            $sql = str_replace("\r\n", "\n", (string) ($definition->{'Create Procedure'} ?? ''));
            $header = '/\ACREATE\b[^\n]*?\bPROCEDURE[ \t]+`?'.preg_quote($name, '/').'`?[ \t]*(\(.*)\z/is';
            if (preg_match($header, $sql, $match) !== 1) {
                continue;
            }

            // MariaDB indents this routine characteristic in SHOW CREATE.
            $signatureAndBody = preg_replace('/^[ \t]+(READS SQL DATA\nBEGIN)$/m', '$1', $match[1], 1);
            $isKnownSnapshot = hash('sha256', rtrim($signatureAndBody, "; \t\n\r")) === $expectedHash;
            $isLaterSnapshot = str_contains($signatureAndBody, self::OCCUPANCY_SNAPSHOT_MARKERS[$name])
                && str_contains($signatureAndBody, 'COALESCE(rs.is_availability, rs_legacy.is_availability, 1)');
            if ($isKnownSnapshot || $isLaterSnapshot) {
                unset($patches[$name]);
            }
        }

        (new ReportProcedurePatch)->apply($patches, $rollback);
    }

    private function patches(): array
    {
        return [
            'rpt_company_debt_legacy_dtx_v2' => [
                [
                    "        WHERE p.payment_method_id = 'AC'\n          AND COALESCE(p.pack2, '') = ''\n          AND p.edit_flag = 0",
                    "        WHERE p.payment_method_id = 'AC'\n          AND COALESCE(p.pack2, '') = ''\n          AND (UPPER(COALESCE(hs.division, '')) <> 'ARMY' OR COALESCE(p.department_id, '') <> 'FB')\n          AND p.edit_flag = 0",
                ],
            ],
            'rpt_company_occupancy' => [
                [
                    "    SELECT COUNT(*) INTO v_total_rooms \n      FROM rooms \n     WHERE COALESCE(is_internal, 0) = 0;",
                    "    SELECT COUNT(*) INTO v_total_rooms \n      FROM rooms \n     WHERE COALESCE(room_number, '') NOT LIKE '0%'\n       AND COALESCE(is_internal, 0) = 0;",
                ],
                [
                    "            COALESCE((SELECT SUM(br1.adults + br1.children_qty) FROM booking_rooms br1 WHERE br1.booking_id = b.id AND br1.status NOT IN (3,100)), 1) AS GuestQty,",
                    "            CASE WHEN sb.ServiceId = 'RM' AND COALESCE(rnb.is_room_night, 1) = 1 THEN COALESCE(NULLIF(COALESCE(rnb.adult, 0) + COALESCE(rnb.child, 0), 0), br.adults + br.children_qty, 1) ELSE 0 END AS GuestQty,",
                ],
                [
                    <<<'SQL'
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        INNER JOIN tmp_cal tc ON tc.cal_date >= v_from_future 
                             AND tc.cal_date <= v_to_future
                             AND tc.cal_date >= br.arrival_date 
                             AND tc.cal_date < br.departure_date
        LEFT JOIN companies c ON c.id = b.company_id
        LEFT JOIN markets m ON m.id = b.market_id
        LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
        WHERE b.deleted_at IS NULL 
          AND b.status NOT IN (3, 4)
          AND br.status NOT IN (3, 100)
SQL,
                    <<<'SQL'
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        INNER JOIN tmp_cal tc ON tc.cal_date >= v_from_future 
                             AND tc.cal_date <= v_to_future
                             AND (
                                 (tc.cal_date >= br.arrival_date AND tc.cal_date < br.departure_date)
                                 OR (br.arrival_date = br.departure_date AND tc.cal_date = br.arrival_date AND COALESCE(br.is_day_use, 0) = 1)
                             )
        LEFT JOIN companies c ON c.id = b.company_id
        LEFT JOIN markets m ON m.id = b.market_id
        LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE b.deleted_at IS NULL 
          AND br.deleted_at IS NULL
          AND b.status NOT IN (3, 4)
          AND br.status NOT IN (3, 100)
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
SQL,
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [
                    <<<'SQL'
            1 AS RoomNight,
            GREATEST(COALESCE(br.adults + br.children_qty, 1), 1) AS GuestNight,
            CASE WHEN COALESCE(br.rate_code, '') = 'FOC' OR COALESCE(br.rate, 0) = 0 THEN 1 ELSE 0 END AS Foc,
            CASE WHEN COALESCE(br.rate_code, '') = 'HU' THEN 1 ELSE 0 END AS Hu,
            COALESCE(br.rate, 0) AS RoomRevenue,
            0 AS FbRevenue,
            0 AS OtherRevenue,
            COALESCE(br.rate, 0) AS OriginalAmount,
            COALESCE((SELECT rc.code FROM room_classes rc WHERE rc.id = br.room_class_id LIMIT 1), 'STD') AS RoomType,
            COALESCE((SELECT COALESCE(g.nationality_code, 'VNM') FROM booking_room_guests brg INNER JOIN guests g ON g.id = brg.guest_id WHERE brg.booking_room_id = br.id ORDER BY brg.is_primary DESC, brg.id LIMIT 1), 'VNM') AS Nationality
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        LEFT JOIN companies c ON c.id = b.company_id
        LEFT JOIN markets m ON m.id = b.market_id
        LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
        WHERE b.deleted_at IS NULL 
          AND b.status NOT IN (3, 4)
          AND br.status NOT IN (3, 100)
          AND (br.arrival_date <= v_to_future AND br.departure_date > v_from_future)
SQL,
                    <<<'SQL'
            GREATEST(
                DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to_future, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from_future)),
                IF(br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1, 1, 0)
            ) AS RoomNight,
            GREATEST(
                DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to_future, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from_future)),
                IF(br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1, 1, 0)
            ) * GREATEST(COALESCE(br.adults + br.children_qty, 1), 1) AS GuestNight,
            CASE WHEN COALESCE(br.rate_code, '') = 'FOC' OR COALESCE(br.rate, 0) = 0 THEN
                GREATEST(
                    DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to_future, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from_future)),
                    IF(br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1, 1, 0)
                ) ELSE 0 END AS Foc,
            CASE WHEN COALESCE(br.rate_code, '') = 'HU' THEN
                GREATEST(
                    DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to_future, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from_future)),
                    IF(br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1, 1, 0)
                ) ELSE 0 END AS Hu,
            GREATEST(
                DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to_future, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from_future)),
                IF(br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1, 1, 0)
            ) * COALESCE(br.rate, 0) AS RoomRevenue,
            0 AS FbRevenue,
            0 AS OtherRevenue,
            GREATEST(
                DATEDIFF(LEAST(br.departure_date, DATE_ADD(v_to_future, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from_future)),
                IF(br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1, 1, 0)
            ) * COALESCE(br.rate, 0) AS OriginalAmount,
            COALESCE((SELECT rc.code FROM room_classes rc WHERE rc.id = br.room_class_id LIMIT 1), 'STD') AS RoomType,
            COALESCE((SELECT COALESCE(g.nationality_code, 'VNM') FROM booking_room_guests brg INNER JOIN guests g ON g.id = brg.guest_id WHERE brg.booking_room_id = br.id ORDER BY brg.is_primary DESC, brg.id LIMIT 1), 'VNM') AS Nationality
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        LEFT JOIN companies c ON c.id = b.company_id
        LEFT JOIN markets m ON m.id = b.market_id
        LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE b.deleted_at IS NULL 
          AND br.deleted_at IS NULL
          AND b.status NOT IN (3, 4)
          AND br.status NOT IN (3, 100)
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (
              (br.arrival_date <= v_to_future AND br.departure_date > v_from_future)
              OR (br.arrival_date = br.departure_date AND br.arrival_date BETWEEN v_from_future AND v_to_future AND COALESCE(br.is_day_use, 0) = 1)
          )
SQL,
                ],
                [
                    "    ORDER BY ArrivalDate, BookingCode;",
                    "    ORDER BY STR_TO_DATE(ArrivalDate, '%d/%m/%Y'), BookingCode;",
                ],
            ],
            'rpt_laundry_invoices' => $this->hkInvoicePatches(),
            'rpt_breakage_invoices' => $this->hkInvoicePatches(),
            'rpt_minibar_invoices' => $this->hkInvoicePatches(),
            'rpt_laundry_free_invoices' => $this->hkFreeInvoicePatches(),
            'rpt_breakage_free_invoices' => $this->hkFreeInvoicePatches(),
            'rpt_minibar_free_invoices' => $this->hkFreeInvoicePatches(),
            'rpt_minibar_invoices_by_product' => [
                [
                    "               AVG(d.Rate) AS Rate, SUM(d.Quantity * d.Rate) AS Amount,",
                    "               AVG(d.TotalAmount / NULLIF(d.Quantity, 0)) AS Rate, SUM(d.Quantity * d.Rate) AS Amount, AVG(d.Rate) AS StandardRate,",
                ],
                [
                    "    SELECT ROW_NUMBER() OVER (ORDER BY sub.DateGroup, sub.ProductType, sub.Product) AS ID,\n           sub.DateGroup, sub.ProductType, sub.MaProduct, sub.Product, sub.Currency,\n           sub.Quantity, sub.Rate, sub.Amount, sub.DiscountAmount, sub.Total, sub.ProductTypeId",
                    "    SELECT ROW_NUMBER() OVER (ORDER BY sub.DateGroup, sub.ProductType, sub.Product) AS ID,\n           sub.DateGroup, sub.ProductType, sub.MaProduct, sub.Product, sub.Currency,\n           sub.Quantity, sub.Rate, sub.Amount, sub.StandardRate, sub.DiscountAmount, sub.Total, sub.ProductTypeId",
                ],
            ],
            'rpt_cancelled_invoices_payments_with_date' => [
                [
                    "        WHERE duong.status = 3\n          AND duong.edit_flag = 1\n          AND duong.deleted_at IS NULL",
                    "        WHERE duong.status = 3\n          AND duong.edit_flag = 1\n          AND duong.amount > 0\n          AND am.amount < 0\n          AND duong.deleted_at IS NULL",
                ],
            ],
        ];
    }

    private function hkInvoicePatches(): array
    {
        return [
            [
                "                WHEN pay.PaymentMethod = 'CL' OR (",
                "                WHEN pay.PaymentMethod = 'CL' OR COALESCE(h.FOCType, 0) <> 0 OR (",
            ],
            [
                "          AND (p_shift IS NULL OR p_shift = '' OR sb.Ca LIKE CONCAT('%', p_shift, '%'))\n          AND (p_department IS NULL OR p_department = '' OR sb.DepartmentId LIKE CONCAT('%', p_department, '%'))\n          AND (p_user IS NULL OR p_user = '' OR sb.Username LIKE CONCAT('%', p_user, '%'))",
                "          AND (p_shift IS NULL OR p_shift = '' OR COALESCE(sb.Ca, CAST(h.BillShift AS CHAR), '') LIKE CONCAT('%', p_shift, '%'))\n          AND (p_department IS NULL OR p_department = '' OR COALESCE(sb.DepartmentId, h.Department, '') LIKE CONCAT('%', p_department, '%'))\n          AND (p_user IS NULL OR p_user = '' OR COALESCE(sb.Username, h.BillUsername, '') LIKE CONCAT('%', p_user, '%'))",
            ],
            [
                "        WHERE (UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'ALL' AND Status IN ('Post', 'Free'))",
                "        WHERE (UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'ALL' AND Status IN ('Post', 'Free', 'Correct'))",
            ],
        ];
    }

    private function hkFreeInvoicePatches(): array
    {
        return [
            [
                "          AND (\n              pay.PaymentMethod = 'CL'\n              OR (",
                "          AND (\n              (COALESCE(h.FOCType, 0) <> 0 AND COALESCE(h.BillEdit, 0) = 0 AND h.Status = 1 AND (sb.Ma IS NULL OR (COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 4)))\n              OR pay.PaymentMethod = 'CL'\n              OR (",
            ],
        ];
    }

    private function updateUiSchemas(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $codes = array_merge(self::HK_SHIFT_REPORTS, self::OCCUPANCY_REPORTS);
            $reports = $db->table('report_definitions')
                ->whereIn('code', $codes)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($reports as $report) {
                $schema = json_decode($report->parameter_ui_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                $updated = $schema;

                foreach ($updated as &$parameter) {
                    $name = $parameter['name'] ?? '';
                    if (in_array($report->code, self::HK_SHIFT_REPORTS, true) && $name === 'p_shift') {
                        $source = $parameter['options_source'] ?? '';
                        if (! $rollback && $source === 'report-shifts') {
                            $parameter['options_source'] = 'sale-deposit-shifts';
                            $parameter[self::BACKUP_KEY] = 'report-shifts';
                        } elseif ($rollback && ($parameter[self::BACKUP_KEY] ?? null) === 'report-shifts') {
                            $parameter['options_source'] = 'report-shifts';
                            unset($parameter[self::BACKUP_KEY]);
                        }
                    }

                    if (in_array($report->code, self::OCCUPANCY_REPORTS, true) && $name === 'p_segment') {
                        if (! $rollback && empty($parameter['options_source'])) {
                            $parameter['options_source'] = 'markets';
                            $parameter[self::BACKUP_KEY] = $parameter['options'] ?? [];
                            $parameter['options'] = [];
                        } elseif ($rollback && array_key_exists(self::BACKUP_KEY, $parameter)) {
                            unset($parameter['options_source']);
                            $parameter['options'] = $parameter[self::BACKUP_KEY];
                            unset($parameter[self::BACKUP_KEY]);
                        }
                    }
                }
                unset($parameter);

                if ($updated !== $schema) {
                    $db->table('report_definitions')->where('id', $report->id)->update([
                        'parameter_ui_schema' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
};
