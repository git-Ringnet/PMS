<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Strips literal empty placeholders ({{}}, {{ }}) left inside templates.content_html
 * by older Designer/compiler saves (for example RETURNING_GUESTS_STANDARD #23 v1.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $rows = $db->table('templates')
            ->where(function ($query) {
                $query->where('content_html', 'like', '%{{}}%')
                    ->orWhere('content_html', 'like', '%{{ }}%');
            })
            ->get(['id', 'content_html']);

        foreach ($rows as $row) {
            $cleaned = preg_replace('/\{\{\s*\}\}/', '', (string) $row->content_html);
            if ($cleaned !== null && $cleaned !== $row->content_html) {
                $db->table('templates')
                    ->where('id', $row->id)
                    ->update([
                        'content_html' => $cleaned,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally left empty; removing empty {{}} tokens is non-destructive.
    }
};
