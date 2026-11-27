<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_MIGRATION = '2026_11_23_170000_repair_housekeeping_invoice_legacy_contract.php';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $source = require database_path('migrations/'.self::SOURCE_MIGRATION);
        $method = new ReflectionMethod($source, 'productProcedureSql');
        foreach (['LA' => 'rpt_laundry_invoices_by_product', 'BR' => 'rpt_breakage_invoices_by_product'] as $outlet => $procedure) {
            $sql = $method->invoke($source, $procedure, $outlet);
            $changes = [
                'MIN(d.ProductGroupId) AS ProductType,' => "MIN(d.ProductGroupId) AS ProductTypeId, COALESCE(MIN(c.name), CAST(MIN(d.ProductGroupId) AS CHAR), '') AS ProductType,",
                'LEFT JOIN payment_rollup pay ON pay.payment_id = sb.PaymentId' => 'LEFT JOIN payment_rollup pay ON pay.payment_id = sb.PaymentId'."\n    LEFT JOIN product_categories c ON c.id = d.ProductGroupId",
                'AVG(d.Rate) AS Rate,' => 'AVG(d.TotalAmount / NULLIF(d.Quantity, 0)) AS Rate,',
                'AVG(d.Rate + d.DiscountAmount / NULLIF(d.Quantity, 0)) AS StandardRate,' => 'AVG(d.Rate) AS StandardRate,',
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
        }

        $definition = (require database_path('report_templates/laundry_invoices_by_product_reference.php'))->definition();
        DB::table('templates')->where('report', 'LAUNDRY_INVOICES_BY_PRODUCT_STANDARD')->update([
            'content_html' => $definition['content_html'],
            'content_json' => json_encode($definition['content_json'], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Giữ số liệu và mẫu báo cáo đã được người dùng chỉnh sau migration.
    }
};
