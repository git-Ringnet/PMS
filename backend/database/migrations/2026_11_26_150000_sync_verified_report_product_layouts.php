<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TEMPLATES = [
        'COMPANY_DEBT_LEGACY_DTX_V3' => 'company_debt_reference.php',
        'LAUNDRY_INVOICES_BY_PRODUCT_STANDARD' => 'laundry_invoices_by_product_reference.php',
        'BREAKAGE_INVOICES_BY_PRODUCT_STANDARD' => 'breakage_invoices_by_product_reference.php',
    ];

    private const PRODUCT_REPORTS = [
        'LAUNDRY_INVOICES_BY_PRODUCT',
        'BREAKAGE_INVOICES_BY_PRODUCT',
        'MINIBAR_INVOICES_BY_PRODUCT',
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::TEMPLATES as $report => $providerFile) {
            $definition = (require database_path('report_templates/'.$providerFile))->definition();
            DB::table('templates')->where('report', $report)->update([
                'content_html' => $definition['content_html'],
                'content_json' => json_encode($definition['content_json'], JSON_UNESCAPED_UNICODE),
                'css' => $definition['css'],
                'updated_at' => now(),
            ]);
        }

        foreach (self::PRODUCT_REPORTS as $code) {
            $report = DB::table('report_definitions')->where('code', $code)->first(['id', 'parameter_ui_schema']);
            if (! $report) {
                continue;
            }
            $schema = json_decode((string) $report->parameter_ui_schema, true);
            if (! is_array($schema)) {
                continue;
            }
            foreach ($schema as &$parameter) {
                if (($parameter['name'] ?? '') === 'p_freeitem') {
                    $parameter['active_label'] = 'Miễn phí';
                    $parameter['inactive_label'] = 'Hàng bán';
                }
            }
            unset($parameter);
            DB::table('report_definitions')->where('id', $report->id)->update([
                'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Không hoàn nguyên template hoặc metadata có thể đã được người dùng chỉnh sau cập nhật.
    }
};
