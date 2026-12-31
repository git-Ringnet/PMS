<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1) Fix MySQL 8 GTID Error 1786 risk in rpt_daily_summary by splitting
 *    `CREATE TEMPORARY TABLE tmp_ds_occ (...) AS SELECT ...` into
 *    `CREATE TEMPORARY TABLE ...; INSERT INTO ... SELECT ...;`.
 * 2) Wrap `Bảng Phân Bổ Tiền Tệ` + `.sales-invoices-allocation-table` in
 *    `data-pms-keep-together="1"` on SALES_INVOICES_REFERENCE (tpl #45).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        $this->fixDailySummaryTempTable($db);
        $this->wrapSalesInvoicesAllocation($db);
    }

    public function down(): void
    {
        // Intentionally left empty to avoid reintroducing GTID errors or broken page breaks.
    }

    private function fixDailySummaryTempTable($db): void
    {
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $row = $db->selectOne("SHOW CREATE PROCEDURE `rpt_daily_summary`");
        if (! $row) {
            return;
        }
        $sql = (string) ($row->{'Create Procedure'} ?? '');
        if (! preg_match('/CREATE\s+TEMPORARY\s+TABLE\s+tmp_ds_occ\s*\([^)]+\)(?:\s+ENGINE=\w+\s+DEFAULT\s+CHARSET=\w+\s+COLLATE=\w+)?\s+AS\s*\n/i', $sql, $m)) {
            return;
        }

        $header = preg_replace('/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?PROCEDURE\s+/i', 'CREATE PROCEDURE ', $sql);
        $patched = preg_replace(
            '/(CREATE\s+TEMPORARY\s+TABLE\s+tmp_ds_occ\s*\([^)]+\)(?:\s+ENGINE=\w+\s+DEFAULT\s+CHARSET=\w+\s+COLLATE=\w+)?)\s+AS\s*\n/i',
            "$1;\n    INSERT INTO tmp_ds_occ (room_id, actual_arrival, is_hu, has_posted_rm)\n",
            $header,
            1
        );

        if ($patched && $patched !== $header) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_daily_summary`');
            $db->unprepared($patched);
        }
    }

    private function wrapSalesInvoicesAllocation($db): void
    {
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }
        $tpl = $db->table('templates')->where('report', 'SALES_INVOICES_REFERENCE')->first();
        if (! $tpl) {
            return;
        }
        $html = (string) $tpl->content_html;
        if (str_contains($html, 'data-pms-keep-together="1"')) {
            return;
        }

        $pattern = '/(<h2[^>]*>Bảng Phân Bổ Tiền Tệ<\/h2>\s*<table\b[^>]*class="[^"]*sales-invoices-allocation-table[^"]*"[^>]*>.*?<\/table>)/is';
        $updated = preg_replace(
            $pattern,
            '<div class="sales-invoices-allocation-section" data-pms-keep-together="1" style="break-inside: avoid; page-break-inside: avoid;">$1</div>',
            $html,
            1
        );

        if ($updated && $updated !== $html) {
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $updated,
                'updated_at' => now(),
            ]);
        }
    }
};
