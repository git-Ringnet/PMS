<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Báo cáo tổng doanh thu: trình thiết kế cũ gắn style mặc định (cỡ chữ 13px) cho các khối dựng sẵn
 * khi "Lưu phiên bản", sinh `font-size: 13px !important` đè lên CSS 8px của bảng nên số tiền bị xuống dòng.
 * Nạp lại mẫu từ file gốc, chỉ khi nội dung các khối vẫn y hệt bản gốc (chỉ khác style bị gắn thêm),
 * để không ghi đè chỉnh sửa thật của người dùng.
 */
return new class extends Migration
{
    private const TEMPLATE = 'TOTAL_REVENUE_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $template = $db->table('templates')->where('report', self::TEMPLATE)->first();
        if (! $template) {
            return;
        }

        $definition = (require database_path('report_templates/total_revenue_reference.php'))->definition();
        $current = json_decode((string) $template->content_json, true);
        if (! $this->onlyStylesAdded($current, $definition['content_json'])) {
            if (str_contains((string) $template->content_html, 'font-size: 13px !important')) {
                Log::warning('Total revenue template has user edits; style restore skipped.', ['template_id' => $template->id]);
            }

            return;
        }

        $db->transaction(function () use ($db, $template, $definition): void {
            $now = now();
            $version = number_format((float) $template->version + 0.1, 1);
            $contentJson = json_encode($definition['content_json'], JSON_UNESCAPED_UNICODE);

            $db->table('templates')->where('id', $template->id)->update([
                'content_json' => $contentJson,
                'content_html' => $definition['content_html'],
                'css' => $definition['css'],
                'version' => $version,
                'updated_at' => $now,
            ]);

            $db->table('template_versions')->insert([
                'template_id' => $template->id,
                'report_data_source_id' => $template->report_data_source_id,
                'parameter_defaults' => $template->parameter_defaults,
                'version' => $version,
                'content_json' => $contentJson,
                'content_html' => $definition['content_html'],
                'css' => $definition['css'],
                'note' => 'Khôi phục định dạng gốc (lỗi cỡ chữ 13px khi lưu phiên bản)',
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /** Mẫu đang lưu khác bản gốc ở style của khối (hoặc giống hệt), còn số khối / id / nội dung giữ nguyên. */
    private function onlyStylesAdded(mixed $current, array $original): bool
    {
        if (! is_array($current)) {
            return false;
        }

        $styled = false;
        foreach (['header', 'detail', 'footer'] as $band) {
            $currentBlocks = array_values($current[$band] ?? []);
            $originalBlocks = array_values($original[$band] ?? []);
            if (count($currentBlocks) !== count($originalBlocks)) {
                return false;
            }
            foreach ($originalBlocks as $index => $block) {
                $saved = $currentBlocks[$index];
                if (($saved['id'] ?? null) !== $block['id']
                    || ($saved['type'] ?? null) !== $block['type']
                    || ($saved['content'] ?? null) !== $block['content']
                    || ($saved['visible'] ?? true) === false
                    || ! empty($saved['visibleWhen'])) {
                    return false;
                }
                $styled = $styled || ! empty($saved['style']['fontSize']);
            }
        }

        return $styled;
    }

    public function down(): void
    {
        // Không hoàn tác: bản lỗi định dạng không cần khôi phục.
    }
};
