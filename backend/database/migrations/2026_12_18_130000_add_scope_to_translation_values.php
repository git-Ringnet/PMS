<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task 524: bản dịch riêng theo màn hình / mẫu báo cáo.
 * scope = '' là bản dịch chung toàn hệ thống (như trước).
 * scope = 'screen:/frontdesk?tab=checkout' hoặc 'template:<tên mẫu>' là bản dịch chỉ áp dụng cho màn hình / mẫu đó.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('database_domains.system_connection', 'mysql_system'));
        if (! $schema->hasTable('translation_values') || $schema->hasColumn('translation_values', 'scope')) {
            return;
        }

        $schema->table('translation_values', function (Blueprint $table) {
            $table->string('scope', 191)->default('')->after('lang_code')
                ->comment("'' = toàn hệ thống; screen:<đường dẫn màn hình> hoặc template:<tên mẫu> = chỉ áp dụng ở đó");
            $table->string('scope_label', 255)->nullable()->after('scope')->comment('Tên màn hình / mẫu để hiển thị');
        });

        // Tạo khóa mới trước (vẫn bắt đầu bằng entry_id cho khóa ngoại) rồi mới bỏ khóa cũ
        $schema->table('translation_values', function (Blueprint $table) {
            $table->unique(['entry_id', 'lang_code', 'scope'], 'translation_values_entry_lang_scope_unique');
        });
        $schema->table('translation_values', function (Blueprint $table) {
            $table->dropUnique('translation_values_entry_id_lang_code_unique');
            $table->index('scope');
        });
    }

    public function down(): void
    {
        $connection = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($connection);
        if (! $schema->hasColumn('translation_values', 'scope')) {
            return;
        }

        \Illuminate\Support\Facades\DB::connection($connection)->table('translation_values')->where('scope', '!=', '')->delete();
        $schema->table('translation_values', function (Blueprint $table) {
            $table->unique(['entry_id', 'lang_code'], 'translation_values_entry_id_lang_code_unique');
        });
        $schema->table('translation_values', function (Blueprint $table) {
            $table->dropUnique('translation_values_entry_lang_scope_unique');
            $table->dropIndex(['scope']);
            $table->dropColumn(['scope', 'scope_label']);
        });
    }
};
