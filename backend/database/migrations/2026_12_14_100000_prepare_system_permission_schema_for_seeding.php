<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('database_domains.system_connection', 'mysql_system'));
        $columns = array_column($schema->getColumns('permissions'), null, 'name');

        if ($columns === []) {
            return;
        }

        $hasShortAction = preg_match('/^varchar\((\d+)\)$/i', $columns['action']['type'] ?? '', $matches)
            && (int) $matches[1] < 30;

        $schema->table('permissions', function (Blueprint $table) use ($columns, $hasShortAction) {
            if ($hasShortAction) {
                $table->string('action', 30)->nullable()->change();
            }
            if (! isset($columns['is_custom'])) {
                $table->boolean('is_custom')->default(false)->after('sort_order');
            }
            if (! isset($columns['is_hidden'])) {
                $table->boolean('is_hidden')->default(false)->after('is_custom');
            }
            if (! isset($columns['alias_of'])) {
                $table->string('alias_of', 120)->nullable()->after('is_hidden');
            }
            if (! isset($columns['alias_scope'])) {
                $table->string('alias_scope', 60)->nullable()->after('alias_of')->index();
            }
        });
    }

    public function down(): void
    {
        // Preserve existing permissions and schema shared with the earlier RBAC migrations.
    }
};
