<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            (new ReportProcedurePatch())->apply($this->patches(), false);
        }

        $db->transaction(function () use ($db): void {
            $this->syncServiceRevenueDetailHtmlAndWidth($db, false);
            $this->syncBookingLogColumnWidth($db, false);
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            $this->syncBookingLogColumnWidth($db, true);
            $this->syncServiceRevenueDetailHtmlAndWidth($db, true);
        });

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            (new ReportProcedurePatch())->apply($this->patches(), true);
        }
    }

    private function patches(): array
    {
        return [
            'rpt_cancelled_invoices_payments_with_date' => $this->cancelledPaymentsPatches(),
            'rpt_nationality_statistics_with_details' => $this->nationalityStatisticsPatches(),
            'rpt_accommodation_register_dk14' => $this->dk14Patches(),
            'rpt_accommodation_report_dk13' => $this->dk13Patches(),
        ];
    }

    private function cancelledPaymentsPatches(): array
    {
        return [
            [
                <<<'SQL'
            DATE_FORMAT(COALESCE(am.date, am.created_at), '%d/%m/%Y') AS CreatedDate,
            COALESCE(am.open_time, '') AS CreatedHour,
            ABS(COALESCE(am.amount, 0)) AS AmountAm,
            COALESCE(NULLIF(am.created_by, ''), am.username, '') AS CreatedUser,
            DATE_FORMAT(duong.date, '%d/%m/%Y') AS Date,
            COALESCE(duong.open_time, '') AS OpenTime,
SQL,
                <<<'SQL'
            DATE_FORMAT(COALESCE(am.date, am.created_at), '%d/%m/%Y') AS CreatedDate,
            COALESCE(TIME_FORMAT(am.open_time, '%H:%i'), '') AS CreatedHour,
            ABS(COALESCE(am.amount, 0)) AS AmountAm,
            COALESCE(NULLIF(am.created_by, ''), am.username, '') AS CreatedUser,
            DATE_FORMAT(duong.date, '%d/%m/%Y') AS Date,
            COALESCE(TIME_FORMAT(duong.open_time, '%H:%i'), '') AS OpenTime,
SQL,
            ],
        ];
    }

    private function nationalityStatisticsPatches(): array
    {
        return [
            [
                <<<'SQL'
        LEFT JOIN nationalities n ON n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
SQL,
                <<<'SQL'
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
SQL,
            ],
            [
                "                   'Passport', COALESCE(passport_number, ''), 'IdentityNumber', COALESCE(id_number, ''), 'Visa', COALESCE(visa_no, '')",
                "                   'FirstNameNationality', nationality_name, 'Passport', COALESCE(passport_number, ''), 'IdentityNumber', COALESCE(id_number, ''), 'Visa', COALESCE(visa_no, '')",
            ],
        ];
    }

    private function dk14Patches(): array
    {
        return [
            [
                <<<'SQL'
        COALESCE(n.nationality_id, g.nationality_code, '---') AS Nationality,
        COALESCE(n.nationality_name, n.nationality_name_en, 'Chưa xác định') AS FirstNameNationality,
        COALESCE(NULLIF(n.nationality_code, ''), CONCAT_WS(' - ', NULLIF(n.nationality_id, ''), NULLIF(n.nationality_name_en, '')), 'Unindentified') AS NationalityCode,
SQL,
                <<<'SQL'
        COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS Nationality,
        COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
        COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
SQL,
            ],
            [
                <<<'SQL'
    LEFT JOIN nationalities n ON n.id = (
        SELECT n2.id FROM nationalities n2
        WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
        ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
        LIMIT 1
    )
SQL,
                <<<'SQL'
    LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
      AND n.id = (
        SELECT n2.id FROM nationalities n2
        WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
        ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
        LIMIT 1
    )
SQL,
            ],
        ];
    }

    private function dk13Patches(): array
    {
        return [
            [
                <<<'SQL'
            COALESCE(n.nationality_id, g.nationality_code, '---') AS nat_id,
            COALESCE(
                NULLIF(n.nationality_code, ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(n.nationality_id, ''), NULLIF(n.nationality_name_en, '')), ''),
                'Unindentified'
            ) AS nat_display,
SQL,
                <<<'SQL'
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS nat_id,
            COALESCE(
                NULLIF(TRIM(n.nationality_code), ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''),
                'Unindentified'
            ) AS nat_display,
SQL,
            ],
            [
                <<<'SQL'
        LEFT JOIN nationalities n ON n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (0, 1, 2)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND COALESCE(br.move_room, 0) = 0
SQL,
                <<<'SQL'
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (0, 1, 2)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND COALESCE(NULLIF(TRIM(br.move_room), ''), '0') = '0'
SQL,
            ],
        ];
    }

    private function exclusiveTemplates(Connection $db, string $code): array
    {
        return $db->table('templates as t')
            ->join('report_definition_template as p', 'p.template_id', '=', 't.id')
            ->join('report_definitions as d', 'd.id', '=', 'p.report_definition_id')
            ->where('d.code', $code)
            ->select('t.id', 't.content_html', 't.content_json')
            ->get()
            ->filter(function ($tpl) use ($db, $code): bool {
                $codes = $db->table('report_definition_template as p2')
                    ->join('report_definitions as d2', 'd2.id', '=', 'p2.report_definition_id')
                    ->where('p2.template_id', $tpl->id)
                    ->pluck('d2.code')
                    ->unique()
                    ->values()
                    ->all();

                return $codes === [$code];
            })
            ->all();
    }

    private function syncServiceRevenueDetailHtmlAndWidth(Connection $db, bool $rollback): void
    {
        foreach ($this->exclusiveTemplates($db, 'SERVICE_REVENUE_DETAIL') as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $json = $tpl->content_json;

            if ($rollback) {
                $html = str_replace('<col style="width:4%"></colgroup>', '<col style="width:4.5%"></colgroup>', $html);
                $html = str_replace(
                    ['<tr class="pms-group-header"><td colspan="17" class="srd-group" data-pms-value-type="string" data-tc-bc-lt-11-srd="1">Ngày: {{row.BillDate}}</td></tr><tr class="pms-subgroup-header"><td colspan="17" class="srd-group" data-pms-value-type="string" data-tc-bc-lt-11-srd="1">Dịch vụ: {{row.ServiceName}}</td></tr>',
                     '<tr class="pms-detail-row" data-source="service_summary"><td data-pms-value-type="string" data-tc-bc-lt-11-srd="1">{{item.ServiceName}}</td>'],
                    ['<tr class="pms-group-header"><td colspan="17" class="srd-group" data-pms-value-type="string" data-pms-xl-mig="015500">Dịch vụ: {{row.ServiceName}}</td></tr>',
                     '<tr class="pms-detail-row" data-source="outlet_summary"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{item.OutletName}}</td>'],
                    $html
                );
            } else {
                $html = str_replace('<col style="width:4.5%"></colgroup>', '<col style="width:4%"></colgroup>', $html);
                $html = preg_replace(
                    '/<tr class="pms-group-header"><td[^>]*class="srd-group"[^>]*>Dịch vụ: \{\{row\.ServiceName\}\}<\/td><\/tr>(?!<tr class="pms-subgroup-header">)/',
                    '<tr class="pms-group-header"><td colspan="17" class="srd-group" data-pms-value-type="string" data-tc-bc-lt-11-srd="1">Ngày: {{row.BillDate}}</td></tr><tr class="pms-subgroup-header"><td colspan="17" class="srd-group" data-pms-value-type="string" data-tc-bc-lt-11-srd="1">Dịch vụ: {{row.ServiceName}}</td></tr>',
                    $html
                ) ?? $html;
                $html = preg_replace(
                    '/<tr class="pms-detail-row" data-source="outlet_summary"><td[^>]*>\{\{item\.OutletName\}\}<\/td>/',
                    '<tr class="pms-detail-row" data-source="service_summary"><td data-pms-value-type="string" data-tc-bc-lt-11-srd="1">{{item.ServiceName}}</td>',
                    $html
                ) ?? $html;
            }

            if ($json !== null && $json !== '') {
                $blocks = json_decode($json, true);
                if (is_array($blocks)) {
                    foreach ($blocks['detail'] ?? [] as $bi => $block) {
                        if (($block['id'] ?? null) !== 'service_revenue_detail_table') {
                            continue;
                        }
                        foreach ($block['columns'] ?? [] as $ci => $col) {
                            if (($col['value'] ?? null) === 'row.OutletName') {
                                $blocks['detail'][$bi]['columns'][$ci]['width'] = $rollback ? '4.5%' : '4%';
                            }
                        }
                    }
                    $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
            }

            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $json,
                'updated_at' => now(),
            ]);
        }
    }

    private function syncBookingLogColumnWidth(Connection $db, bool $rollback): void
    {
        foreach ($this->exclusiveTemplates($db, 'BOOKING_LOG_BY_TIME') as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $json = $tpl->content_json;
            $from = $rollback ? '<col style="width:8%"><col style="width:3.5%">' : '<col style="width:8.5%"><col style="width:3.5%">';
            $to = $rollback ? '<col style="width:8.5%"><col style="width:3.5%">' : '<col style="width:8%"><col style="width:3.5%">';
            $html = str_replace($from, $to, $html);

            if ($json !== null && $json !== '') {
                $blocks = json_decode($json, true);
                if (is_array($blocks)) {
                    foreach ($blocks['detail'] ?? [] as $bi => $block) {
                        if (($block['id'] ?? null) !== 'bklog_table') {
                            continue;
                        }
                        foreach ($block['columns'] ?? [] as $ci => $col) {
                            if (($col['value'] ?? null) === 'row.CompanyName' && in_array($col['width'] ?? '', ['8.5%', '8%'], true)) {
                                $blocks['detail'][$bi]['columns'][$ci]['width'] = $rollback ? '8.5%' : '8%';
                            }
                        }
                    }
                    $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
            }

            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $json,
                'updated_at' => now(),
            ]);
        }
    }
};
