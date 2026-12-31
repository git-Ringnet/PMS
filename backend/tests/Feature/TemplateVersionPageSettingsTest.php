<?php

namespace Tests\Feature;

use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateVersionPageSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->withRole('branch_admin')->create();
    }

    public function test_versions_persist_and_rollback_page_settings_and_ignore_noop_diffs(): void
    {
        $this->actingAs($this->user);

        // 1. Create v1.0 with distinct page settings.
        $basePayload = [
            'group' => 'Report',
            'name' => 'Test Version Settings',
            'report' => 'TEST_VERSION_SETTINGS',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 12,
            'margin_bottom' => 10,
            'margin_left' => 8,
            'margin_right' => 6,
            'parameter_defaults' => ['p_from' => '01/01/2026', 'p_to' => '31/01/2026'],
            'content_json' => [
                'header' => [['id' => 'h1', 'type' => 'text', 'content' => 'Header V1']],
                'detail' => [],
                'footer' => [],
            ],
            'content_html' => '<div>Header V1</div>',
            'css' => 'body { font-size: 10px; }',
        ];

        $createRes = $this->postJson('/api/templates', $basePayload)->assertStatus(201);
        $templateId = $createRes->json('data.id');

        $v1 = TemplateVersion::where('template_id', $templateId)->firstOrFail();
        $this->assertSame('1.0', $v1->version);
        $this->assertSame('A4', $v1->page_size);
        $this->assertSame('portrait', $v1->page_orientation);
        $this->assertSame(12, $v1->margin_top);
        $this->assertSame(10, $v1->margin_bottom);
        $this->assertSame(8, $v1->margin_left);
        $this->assertSame(6, $v1->margin_right);

        // 2. Saving with reordered JSON keys and stringified integer margins must NOT create a new version.
        $noopPayload = array_merge($basePayload, [
            'margin_top' => '12',
            'margin_bottom' => '10',
            'margin_left' => '8',
            'margin_right' => '6',
            'parameter_defaults' => ['p_to' => '31/01/2026', 'p_from' => '01/01/2026'],
            'content_json' => [
                'footer' => [],
                'detail' => [],
                'header' => [['content' => 'Header V1', 'type' => 'text', 'id' => 'h1']],
            ],
            'save_mode' => 'version',
        ]);
        $noopRes = $this->putJson("/api/templates/{$templateId}", $noopPayload)->assertStatus(200);
        $this->assertSame('1.0', $noopRes->json('data.version'));
        $this->assertSame(1, TemplateVersion::where('template_id', $templateId)->count());

        // 3. Updating a small page setting creates v1.1 storing the new page settings.
        $v2Payload = array_merge($basePayload, [
            'page_size' => 'A5',
            'page_orientation' => 'landscape',
            'margin_top' => 20,
            'note' => 'Đổi khổ giấy sang A5 ngang',
            'save_mode' => 'version',
        ]);
        $updateRes = $this->putJson("/api/templates/{$templateId}", $v2Payload)->assertStatus(200);
        $this->assertSame('1.1', $updateRes->json('data.version'));
        $this->assertSame(2, TemplateVersion::where('template_id', $templateId)->count());

        $v2 = TemplateVersion::where('template_id', $templateId)->where('version', '1.1')->firstOrFail();
        $this->assertSame('A5', $v2->page_size);
        $this->assertSame('landscape', $v2->page_orientation);
        $this->assertSame(20, $v2->margin_top);

        // 4. Duplicate preserves page settings on duplicated template's v1.0.
        $dupRes = $this->postJson("/api/templates/{$templateId}/duplicate")->assertStatus(200);
        $dupId = $dupRes->json('data.id');
        $dupV1 = TemplateVersion::where('template_id', $dupId)->firstOrFail();
        $this->assertSame('A5', $dupV1->page_size);
        $this->assertSame('landscape', $dupV1->page_orientation);
        $this->assertSame(20, $dupV1->margin_top);

        // 5. Rollback to v1.0 restores all 6 page settings and records them on v2.1.
        $this->postJson("/api/templates/{$templateId}/rollback", [
            'version_id' => $v1->id,
        ])->assertStatus(200);

        $restored = Template::findOrFail($templateId);
        $this->assertSame('2.1', $restored->version);
        $this->assertSame('A4', $restored->page_size);
        $this->assertSame('portrait', $restored->page_orientation);
        $this->assertSame(12, $restored->margin_top);
        $this->assertSame(10, $restored->margin_bottom);
        $this->assertSame(8, $restored->margin_left);
        $this->assertSame(6, $restored->margin_right);

        $rollbackVersion = TemplateVersion::where('template_id', $templateId)->where('version', '2.1')->firstOrFail();
        $this->assertSame('A4', $rollbackVersion->page_size);
        $this->assertSame('portrait', $rollbackVersion->page_orientation);
        $this->assertSame(12, $rollbackVersion->margin_top);
        $this->assertSame(6, $rollbackVersion->margin_right);
    }

    public function test_rollback_to_legacy_version_without_page_settings_preserves_current_settings(): void
    {
        $this->actingAs($this->user);

        $template = Template::create([
            'group' => 'Report',
            'name' => 'Legacy Rollback Test',
            'report' => 'LEGACY_ROLLBACK_TEST',
            'page_size' => 'A3',
            'page_orientation' => 'landscape',
            'margin_top' => 15,
            'margin_bottom' => 14,
            'margin_left' => 13,
            'margin_right' => 12,
            'content_json' => ['header' => [], 'detail' => [], 'footer' => []],
            'content_html' => '<div>New</div>',
            'css' => '',
            'version' => '1.1',
        ]);

        $legacyVersion = TemplateVersion::create([
            'template_id' => $template->id,
            'version' => '1.0',
            'content_json' => ['header' => [], 'detail' => [], 'footer' => []],
            'content_html' => '<div>Old</div>',
            'css' => '',
            'note' => 'Legacy version without page columns',
        ]);

        $this->postJson("/api/templates/{$template->id}/rollback", [
            'version_id' => $legacyVersion->id,
        ])->assertStatus(200);

        $restored = $template->fresh();
        $this->assertSame('<div>Old</div>', $restored->content_html);
        $this->assertSame('A3', $restored->page_size);
        $this->assertSame('landscape', $restored->page_orientation);
        $this->assertSame(15, $restored->margin_top);
        $this->assertSame(14, $restored->margin_bottom);
        $this->assertSame(13, $restored->margin_left);
        $this->assertSame(12, $restored->margin_right);
    }

    public function test_renderer_strips_empty_and_whitespace_placeholders_to_blank(): void
    {
        $renderer = app(\App\Services\TemplateRendererService::class);
        $rendered = $renderer->render(
            '<table><tbody><tr class="pms-detail-row" data-source="rows"><td id="a">{{}}</td><td id="b">{{ }}</td><td id="c">{{|number}}</td><td id="d">{{row.Name}}</td></tr></tbody></table>',
            '',
            ['rows' => [['Name' => 'Guest A']]]
        );

        $this->assertStringContainsString('<td id="a"></td>', $rendered);
        $this->assertStringContainsString('<td id="b"></td>', $rendered);
        $this->assertStringContainsString('<td id="c"></td>', $rendered);
        $this->assertStringContainsString('<td id="d">Guest A</td>', $rendered);
        $this->assertStringNotContainsString('{{', $rendered);
    }
}
