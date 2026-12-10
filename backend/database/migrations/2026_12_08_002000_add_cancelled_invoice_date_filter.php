<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE = 'RPT_CANCELLED_INVOICES_PAYMENTS';
    private const REPORT = 'CANCELLED_INVOICES_PAYMENTS';
    private const ORIGINAL = 'rpt_cancelled_invoices_payments';
    private const WITH_DATE_FILTER = 'rpt_cancelled_invoices_payments_with_date';
    private const PARAMETER = 'p_show_dep_date';

    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $source = $db->table('report_data_sources')->where('code', self::SOURCE)->first();
        if (! $source || $source->object_name === self::WITH_DATE_FILTER) {
            return;
        }
        if ($source->object_name !== self::ORIGINAL) {
            throw new RuntimeException('Unexpected data source for the cancelled invoices report.');
        }

        $definition = $db->selectOne('SHOW CREATE PROCEDURE `'.self::ORIGINAL.'`', [], false);
        $sql = str_replace("\r\n", "\n", $definition->{'Create Procedure'});
        $replacements = [
            'PROCEDURE `'.self::ORIGINAL.'`(' => 'PROCEDURE `'.self::WITH_DATE_FILTER.'`(',
            'IN p_sort_type VARCHAR(10)' => "IN p_sort_type VARCHAR(10),\n    IN p_show_dep_date TINYINT",
            'AND CAST(am.Date AS DATE) BETWEEN v_from AND v_to' => <<<'SQL'
AND (
              (COALESCE(p_show_dep_date, 1) = 1 AND CAST(am.Date AS DATE) BETWEEN v_from AND v_to)
              OR (p_show_dep_date = 0 AND CAST(am.UpdatedDate AS DATE) = v_from)
          )
SQL,
        ];
        foreach ($replacements as $before => $after) {
            if (substr_count($sql, $before) !== 1) {
                throw new RuntimeException('Unexpected SQL in the cancelled invoices report.');
            }
            $sql = str_replace($before, $after, $sql);
        }

        $mode = $db->selectOne('SELECT @@SESSION.sql_mode AS mode', [], false)->mode;
        $db->statement('SET SESSION sql_mode = ?', [$definition->sql_mode]);
        try {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::WITH_DATE_FILTER.'`');
            $db->unprepared($sql);
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$mode]);
        }

        $this->switchSource(false);
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->switchSource(true);
        $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::WITH_DATE_FILTER.'`');
    }

    private function switchSource(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $source = $db->table('report_data_sources')->where('code', self::SOURCE)->lockForUpdate()->first();
            if (! $source || $source->object_name !== ($rollback ? self::WITH_DATE_FILTER : self::ORIGINAL)) {
                return;
            }
            $report = $db->table('report_definitions')->where('code', self::REPORT)->lockForUpdate()->first();
            if (! $report || $report->report_data_source_id !== $source->id) {
                throw new RuntimeException('Cancelled invoices report is using a different data source.');
            }

            $parameters = json_decode($source->parameter_schema, true, flags: JSON_THROW_ON_ERROR);
            $ui = json_decode($report->parameter_ui_schema, true, flags: JSON_THROW_ON_ERROR);
            if ($rollback) {
                $parameters = array_values(array_filter($parameters, static fn ($field) => $field['name'] !== self::PARAMETER));
                $ui = array_values(array_filter($ui, static fn ($field) => $field['name'] !== self::PARAMETER));
            } else {
                if (in_array(self::PARAMETER, array_column($parameters, 'name'), true)
                    || in_array(self::PARAMETER, array_column($ui, 'name'), true)) {
                    throw new RuntimeException('Cancelled invoices date option already exists.');
                }
                $parameters[] = [
                    'name' => self::PARAMETER, 'mode' => 'IN', 'data_type' => 'tinyint',
                    'database_type' => 'tinyint', 'position' => 10, 'required' => false,
                ];
                $ui[] = [
                    'name' => self::PARAMETER, 'label' => 'Lọc theo ngày nghiệp vụ', 'control' => 'checkbox',
                    'default' => true, 'required' => false, 'visible_when' => ['parameter' => 'p_mode', 'equals' => 'BILL'],
                ];
            }

            $db->table('report_data_sources')->where('id', $source->id)->update([
                'object_name' => $rollback ? self::ORIGINAL : self::WITH_DATE_FILTER,
                'parameter_schema' => json_encode($parameters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
            $db->table('report_definitions')->where('id', $report->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        });
    }
};
