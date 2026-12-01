<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SOURCE_MIGRATION = '2026_11_23_170000_repair_housekeeping_invoice_legacy_contract.php';
    private const NUMBER_MARKER = '/* pms-number-format:legacy-comma */';

    private const REPORT_TEMPLATES = [
        'COMPANY_DEBT_LEGACY_DTX_V3' => 'company_debt_reference.php',
        'PAID_COMPANY_DEBTS_LEGACY_ARMY_V2' => 'paid_company_debts_reference.php',
        'COMPANY_OCCUPANCY_REFERENCE' => 'company_occupancy_reference.php',
        'COMPANY_OCCUPANCY_DETAIL_REFERENCE' => 'company_occupancy_detail_reference.php',
        'LAUNDRY_INVOICES_STANDARD' => 'laundry_invoices_reference.php',
        'BREAKAGE_INVOICES_STANDARD' => 'breakage_invoices_reference.php',
        'MINIBAR_INVOICES_STANDARD' => 'minibar_invoices_reference.php',
        'LAUNDRY_INVOICES_BY_PRODUCT_STANDARD' => 'laundry_invoices_by_product_reference.php',
        'BREAKAGE_INVOICES_BY_PRODUCT_STANDARD' => 'breakage_invoices_by_product_reference.php',
        'MINIBAR_INVOICES_BY_PRODUCT_STANDARD' => 'minibar_invoices_by_product_reference.php',
        'LAUNDRY_FREE_INVOICES_STANDARD' => 'laundry_free_invoices_reference.php',
        'BREAKAGE_FREE_INVOICES_STANDARD' => 'breakage_free_invoices_reference.php',
        'MINIBAR_FREE_INVOICES_STANDARD' => 'minibar_free_invoices_reference.php',
    ];

    private const GROUPED_PRODUCT_TEMPLATES = [
        'LAUNDRY_INVOICES_BY_PRODUCT_STANDARD',
        'BREAKAGE_INVOICES_BY_PRODUCT_STANDARD',
        'MINIBAR_INVOICES_BY_PRODUCT_STANDARD',
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('templates')) {
            return;
        }

        $source = require database_path('migrations/'.self::SOURCE_MIGRATION);
        $method = new ReflectionMethod($source, 'productProcedureSql');
        foreach (['LA' => 'LAUNDRY_INVOICES_BY_PRODUCT', 'BR' => 'BREAKAGE_INVOICES_BY_PRODUCT'] as $outlet => $code) {
            $procedure = 'rpt_'.strtolower($outlet === 'LA' ? 'laundry_invoices_by_product' : 'breakage_invoices_by_product');
            $sql = $method->invoke($source, $procedure, $outlet);
            $changes = [
                'MIN(d.ProductGroupId) AS ProductType,' => "MIN(d.ProductGroupId) AS ProductTypeId, COALESCE(MIN(c.name), CAST(MIN(d.ProductGroupId) AS CHAR), '') AS ProductType,",
                'LEFT JOIN payment_rollup pay ON pay.payment_id = sb.PaymentId' => 'LEFT JOIN payment_rollup pay ON pay.payment_id = sb.PaymentId'."\n    LEFT JOIN product_categories c ON c.id = d.ProductGroupId",
                'ORDER BY Product;' => 'ORDER BY MIN(d.ProductGroupId), MIN(h.Date), Product;',
            ];
            foreach ($changes as $before => $after) {
                if (substr_count($sql, $before) !== 1) {
                    throw new RuntimeException("Không xác định được cấu trúc nguồn của {$procedure}: {$before}");
                }
                $sql = str_replace($before, $after, $sql);
            }
            DB::unprepared('DROP PROCEDURE IF EXISTS `'.$procedure.'`');
            DB::unprepared($sql);

            if (Schema::hasTable('report_data_sources')) {
                $fieldSchema = DB::table('report_data_sources')->where('code', $code)->value('field_schema');
                $fields = json_decode((string) $fieldSchema, true);
                if (is_array($fields)) {
                    $hasTypeId = false;
                    foreach ($fields as &$field) {
                        if (($field['name'] ?? '') === 'ProductType') {
                            $field['type'] = 'string';
                        }
                        $hasTypeId = $hasTypeId || ($field['name'] ?? '') === 'ProductTypeId';
                    }
                    unset($field);
                    if (! $hasTypeId) {
                        $fields[] = ['name' => 'ProductTypeId', 'type' => 'number', 'nullable' => true];
                    }
                    DB::table('report_data_sources')->where('code', $code)->update([
                        'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        foreach (self::REPORT_TEMPLATES as $report => $providerFile) {
            $record = DB::table('templates')->where('report', $report)->first(['id', 'css']);
            if (! $record) {
                continue;
            }
            $changes = [
                'css' => rtrim((string) $record->css)."\n".self::NUMBER_MARKER,
                'updated_at' => now(),
            ];
            if (in_array($report, self::GROUPED_PRODUCT_TEMPLATES, true)) {
                $definition = (require database_path('report_templates/'.$providerFile))->definition();
                $changes['content_html'] = $definition['content_html'];
                $changes['content_json'] = json_encode($definition['content_json'], JSON_UNESCAPED_UNICODE);
            }
            if (str_contains((string) $record->css, self::NUMBER_MARKER)) {
                $changes['css'] = $record->css;
            }
            DB::table('templates')->where('id', $record->id)->update($changes);
        }
    }

    public function down(): void
    {
        // Giữ layout/định dạng đã được người dùng chỉnh sau migration.
    }
};
