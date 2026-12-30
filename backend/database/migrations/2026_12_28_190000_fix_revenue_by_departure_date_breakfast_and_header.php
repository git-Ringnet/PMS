<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix Task 639 (REVENUE_BY_DEPARTURE_DATE / tpl#54):
 * 1. rpt_revenue_by_departure_date: remove `AND fi.outlet = 'RC'` from BreakfastCharge
 *    so manually/auto-posted BC/BD/BF/FB (bill_service_code <> 'RM') land in Phí AS
 *    instead of falling into OtherRevenue (Doanh Thu Khác), while RM-split BF stays in
 *    BreakfastSplitdown (AS Từ Tiền Phòng).
 * 2. Template REVENUE_BY_DEPARTURE_DATE_REFERENCE: fix two-tier header colspans so
 *    FO = 7 and F&B Revenue = 5 (placing AS Từ Tiền Phòng squarely inside F&B Revenue).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->patchTemplate(false);
    }

    public function down(): void
    {
        $this->patchTemplate(true);
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_revenue_by_departure_date' => [
                [
                    "            ROUND(SUM(CASE WHEN fi.service_code IN ('BC', 'BD', 'BF', 'FB') AND fi.bill_service_code <> 'RM' AND fi.outlet = 'RC' THEN fi.amount ELSE 0 END), 0) AS BreakfastCharge,",
                    "            ROUND(SUM(CASE WHEN fi.service_code IN ('BC', 'BD', 'BF', 'FB') AND fi.bill_service_code <> 'RM' THEN fi.amount ELSE 0 END), 0) AS BreakfastCharge,",
                ],
            ],
        ];
    }

    private function patchTemplate(bool $rollback): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $tpl = $db->table('templates')->where('report', 'REVENUE_BY_DEPARTURE_DATE_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $htmlPairs = [
            ['<th colspan="8">FO</th>', '<th colspan="7">FO</th>'],
            ['<th colspan="4">F&B Revenue</th>', '<th colspan="5">F&B Revenue</th>'],
        ];
        $jsonPairs = [
            ['"label":"FO","colspan":8', '"label":"FO","colspan":7'],
            ['"label":"F&B Revenue","colspan":4', '"label":"F&B Revenue","colspan":5'],
        ];

        $html = (string) ($tpl->content_html ?? '');
        $json = (string) ($tpl->content_json ?? '');

        foreach ($htmlPairs as [$old, $new]) {
            [$from, $to] = $rollback ? [$new, $old] : [$old, $new];
            if (substr_count($html, $from) === 1 && ! str_contains($html, $to)) {
                $html = str_replace($from, $to, $html);
            }
        }
        foreach ($jsonPairs as [$old, $new]) {
            [$from, $to] = $rollback ? [$new, $old] : [$old, $new];
            if (substr_count($json, $from) === 1 && ! str_contains($json, $to)) {
                $json = str_replace($from, $to, $json);
            }
        }

        $db->table('templates')->where('id', $tpl->id)->update([
            'content_html' => $html,
            'content_json' => $json,
            'updated_at' => now(),
        ]);
    }
};
