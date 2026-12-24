<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORT = 'ROOM_TYPE_STATISTICS_REFERENCE';
    private const OLD_NOTE = '<p>Giá phòng TB loại trừ đêm phòng nội bộ (HU) khỏi mẫu số. Công suất từng loại tính trên tổng phòng có thể bán.</p>';

    public function up(): void
    {
        $this->applyNote(false);
    }

    public function down(): void
    {
        $this->applyNote(true);
    }

    private function applyNote(bool $rollback): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $template = require database_path('report_templates/room_type_statistics_reference.php');
        $note = $template->blocks()['footer'][0];
        $rule = collect(explode("\n", $template->css()))->first(fn ($line) => str_starts_with($line, '.rt-note '));
        $db->transaction(function () use ($db, $rollback, $note, $rule): void {
            $rows = $db->table('templates')->where('report', self::REPORT)
                ->where('version', $rollback ? '1.1' : '1.0')->lockForUpdate()->get();
            foreach ($rows as $row) {
                $blocks = json_decode($row->content_json, true, flags: JSON_THROW_ON_ERROR);
                $from = $rollback ? $note['content'] : self::OLD_NOTE;
                // Fresh installs already include the rule before @media, not as an appended patch.
                if ($rollback && ! str_ends_with($row->css, "\n".$rule)) {
                    continue;
                }
                if (substr_count($row->content_html, $from) !== 1
                    || ($blocks['footer'] ?? null) !== ($rollback ? [$note] : [])) {
                    continue;
                }
                // Change only the stock footer. Keep any other local layout and styles.
                $blocks['footer'] = $rollback ? [] : [$note];
                $db->table('templates')->where('id', $row->id)->update([
                    'content_html' => str_replace($from, $rollback ? self::OLD_NOTE : $note['content'], $row->content_html),
                    'content_json' => json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'css' => $rollback ? str_replace("\n".$rule, '', $row->css) : $row->css."\n".$rule,
                    'version' => $rollback ? '1.0' : '1.1',
                    'updated_at' => now(),
                ]);
            }
        });
    }
};
