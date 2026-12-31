<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $dataPath = database_path('data/report_templates/synced_inspector_styles_20261231.json');
        if (! is_file($dataPath)) {
            return;
        }

        $payload = json_decode((string) file_get_contents($dataPath), true);
        if (! is_array($payload) || $payload === []) {
            return;
        }

        $now = now();
        foreach ($payload as $reportCode => $contentJson) {
            if (! is_string($reportCode) || trim($reportCode) === '' || ! is_array($contentJson)) {
                continue;
            }

            $encoded = json_encode($contentJson, JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                continue;
            }

            $existing = DB::table('templates')->where('report', $reportCode)->first(['id', 'content_json']);
            if (! $existing || $existing->content_json === $encoded) {
                continue;
            }

            DB::table('templates')
                ->where('id', $existing->id)
                ->update([
                    'content_json' => $encoded,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        // Non-destructive: do not overwrite later designer edits on rollback.
    }
};
