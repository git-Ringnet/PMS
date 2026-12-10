<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceBindings('row.', 'item.');
    }

    public function down(): void
    {
        $this->replaceBindings('item.', 'row.');
    }

    private function replaceBindings(string $from, string $to): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $db->transaction(function () use ($db, $from, $to): void {
            $templates = $db->table('templates')
                ->where('report', 'SUMMARY_SERVICE_INVOICES_REFERENCE')
                ->lockForUpdate()
                ->get(['id', 'content_json', 'content_html']);

            foreach ($templates as $template) {
                if (! $template->content_json) {
                    continue;
                }
                $design = json_decode((string) $template->content_json, true, flags: JSON_THROW_ON_ERROR);
                $bindings = [];
                foreach ($design['footer'] ?? [] as $index => $block) {
                    if (($block['type'] ?? null) !== 'table' || ($block['dataSource'] ?? null) !== 'service_summary') {
                        continue;
                    }
                    foreach ($block['columns'] ?? [] as $columnIndex => $column) {
                        $value = $column['value'] ?? null;
                        if (! in_array($value, [$from.'Label', $from.'Amount'], true)) {
                            continue;
                        }
                        $replacement = $to.substr($value, strlen($from));
                        $design['footer'][$index]['columns'][$columnIndex]['value'] = $replacement;
                        $bindings['{{'.$value.'}'] = '{{'.$replacement.'}';
                        $bindings['{{'.$value.'|'] = '{{'.$replacement.'|';
                    }
                }
                if ($bindings === []) {
                    continue;
                }

                $html = preg_replace_callback(
                    '/<tr\b[^>]*\bdata-source="service_summary"[^>]*>.*?<\/tr>/is',
                    static fn (array $matches): string => strtr($matches[0], $bindings),
                    (string) $template->content_html,
                    -1,
                    $count,
                );
                if ($count === 0 || $html === null) {
                    throw new RuntimeException('Missing compiled service_summary row in template '.$template->id);
                }

                $db->table('templates')->where('id', $template->id)->update([
                    'content_json' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'content_html' => $html,
                    'updated_at' => now(),
                ]);
            }
        });
    }
};
