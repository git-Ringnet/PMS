<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definition = (require database_path('report_templates/company_debt_reference.php'))->definition();

        DB::table('templates')->where('report', 'COMPANY_DEBT_LEGACY_DTX_V3')->update([
            'content_html' => $definition['content_html'],
            'content_json' => json_encode($definition['content_json'], JSON_UNESCAPED_UNICODE),
            'css' => $definition['css'],
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Không hoàn nguyên template có thể đã được người dùng chỉnh sau cập nhật.
    }
};
