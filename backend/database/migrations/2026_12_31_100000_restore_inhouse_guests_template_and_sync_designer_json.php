<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Restores INHOUSE_GUESTS_STANDARD (template #18) after accidental Designer save
 * and synchronizes its content_json (blocks) with the runtime HTML/CSS contract.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $tpl = $db->table('templates')->where('report', 'INHOUSE_GUESTS_STANDARD')->first();
        if (! $tpl) {
            return;
        }

        $ref = require database_path('report_templates/inhouse_guests_reference.php');
        $ref->apply();
    }

    public function down(): void
    {
        // Intentionally left empty to avoid destroying user-edited templates.
    }
};
