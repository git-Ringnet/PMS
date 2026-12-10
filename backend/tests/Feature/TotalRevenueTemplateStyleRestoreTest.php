<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Mẫu Báo cáo tổng doanh thu bị gắn cỡ chữ 13px khi "Lưu phiên bản" được nạp lại từ file gốc. */
class TotalRevenueTemplateStyleRestoreTest extends TestCase
{
    use RefreshDatabase;

    private array $definition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->definition = (require database_path('report_templates/total_revenue_reference.php'))->definition();
    }

    private function brokenBlocks(): array
    {
        $blocks = $this->definition['content_json'];
        foreach (['header', 'detail'] as $band) {
            foreach ($blocks[$band] as $index => $block) {
                $blocks[$band][$index]['style'] = ['fontSize' => '13px', 'color' => '#1e293b', 'textAlign' => 'left'];
            }
        }

        return $blocks;
    }

    private function seedTemplate(array $blocks, string $html): int
    {
        return DB::table('templates')->insertGetId([
            'group' => 'Báo cáo thống kê lễ tân',
            'name' => 'Báo cáo tổng doanh thu',
            'report' => 'TOTAL_REVENUE_REFERENCE',
            'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
            'content_html' => $html,
            'css' => $this->definition['css'],
            'version' => '1.1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_09_100000_restore_total_revenue_template_block_styles.php'))->up();
    }

    public function test_restores_template_saved_with_injected_font_size(): void
    {
        $id = $this->seedTemplate($this->brokenBlocks(), '<style>.x * { font-size: 13px !important; }</style>');

        $this->runMigration();

        $template = DB::table('templates')->find($id);
        $this->assertSame($this->definition['content_html'], $template->content_html);
        $this->assertSame($this->definition['content_json'], json_decode($template->content_json, true));
        $this->assertSame('1.2', $template->version);
        $this->assertSame(1, DB::table('template_versions')->where('template_id', $id)->count());
    }

    public function test_keeps_template_when_user_changed_content(): void
    {
        $blocks = $this->brokenBlocks();
        $blocks['header'][1]['content'] = '<h1>Tiêu đề khách tự sửa</h1>';
        $id = $this->seedTemplate($blocks, 'edited');

        $this->runMigration();

        $this->assertSame('edited', DB::table('templates')->find($id)->content_html);
        $this->assertSame(0, DB::table('template_versions')->where('template_id', $id)->count());
    }

    public function test_keeps_untouched_template(): void
    {
        $id = $this->seedTemplate($this->definition['content_json'], 'original');

        $this->runMigration();

        $this->assertSame('original', DB::table('templates')->find($id)->content_html);
    }
}
