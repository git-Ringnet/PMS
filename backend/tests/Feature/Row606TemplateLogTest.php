<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\PrintTemplateSlot;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Task 606: lịch sử thao tác màn Mẫu in & Chứng từ ghi rõ thao tác, tên mẫu, phiên bản. */
class Row606TemplateLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->withRole('super_admin')->create());
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'group' => 'T606', 'name' => 'Phiếu thu A', 'page_size' => 'A4', 'page_orientation' => 'portrait',
            'content_json' => ['a' => 1], 'content_html' => '<p>1</p>', 'css' => '',
        ], $override);
    }

    /** Mỗi thao tác sinh đúng MỘT dòng log. */
    private function logOf(\Closure $action): ActivityLog
    {
        $last = (int) ActivityLog::max('id');
        $action();
        $logs = ActivityLog::where('id', '>', $last)->get();
        $this->assertCount(1, $logs, $logs->pluck('description')->implode(' | '));
        $this->assertSame('Mẫu in & Chứng từ', $logs[0]->component);
        $this->assertStringNotContainsString('TemplateVersion', $logs[0]->description);

        return $logs[0];
    }

    public function test_every_template_operation_writes_one_readable_log(): void
    {
        $log = $this->logOf(fn () => $this->postJson('/api/templates', $this->payload())->assertCreated());
        $this->assertSame('* Thêm mới mẫu in: Phiếu thu A - Nhóm: T606 - Phiên bản: 1.0', $log->description);
        $id = Template::where('group', 'T606')->value('id');

        $log = $this->logOf(fn () => $this->putJson("/api/templates/{$id}", $this->payload(['name' => 'Phiếu thu B', 'page_size' => 'A5', 'content_html' => '<p>2</p>']))->assertOk());
        $this->assertSame('* Cập nhật mẫu in: Phiếu thu B - Nhóm: T606 - Phiên bản: 1.0 -> 1.1 - Thay đổi: Tên mẫu: Phiếu thu A -> Phiếu thu B, Khổ giấy: A4 -> A5, Nội dung thiết kế', $log->description);

        $log = $this->logOf(fn () => $this->postJson("/api/templates/{$id}/duplicate")->assertOk());
        $this->assertSame('* Sao chép mẫu in: Phiếu thu B -> Phiếu thu B - Sao chép - Nhóm: T606', $log->description);
        $copyId = Template::where('name', 'Phiếu thu B - Sao chép')->value('id');

        $log = $this->logOf(fn () => $this->postJson("/api/templates/{$copyId}/make-default")->assertOk());
        $this->assertSame('* Đặt mẫu in mặc định: Phiếu thu B - Sao chép - Nhóm: T606', $log->description);

        $log = $this->logOf(fn () => $this->postJson("/api/templates/{$copyId}/remove-default")->assertOk());
        $this->assertSame('* Hủy mẫu in mặc định: Phiếu thu B - Sao chép - Nhóm: T606', $log->description);

        $versionId = Template::find($id)->versions()->where('version', '1.0')->value('id');
        $log = $this->logOf(fn () => $this->postJson("/api/templates/{$id}/rollback", ['version_id' => $versionId])->assertOk());
        $this->assertSame('* Khôi phục mẫu in: Phiếu thu B - Nhóm: T606 về phiên bản 1.0 - Phiên bản mới: 2.1', $log->description);

        $log = $this->logOf(fn () => $this->deleteJson("/api/templates/{$copyId}")->assertOk());
        $this->assertSame('* Xóa mẫu in: Phiếu thu B - Sao chép - Nhóm: T606 - Phiên bản: 1.0', $log->description);
        $this->assertSame('Cancel', $log->action);
    }

    public function test_changing_design_of_a_print_slot_is_logged(): void
    {
        $template = Template::create($this->payload(['version' => '1.0']));
        $slot = new PrintTemplateSlot(['code' => 'T606_SLOT', 'group' => 'T606', 'name' => 'Phiếu thu quầy']);
        $slot->save();

        $log = $this->logOf(fn () => $this->putJson('/api/print-template-slots/T606_SLOT', ['template_id' => $template->id])->assertOk());
        $this->assertSame('* Đổi thiết kế của mẫu in "Phiếu thu quầy": (chưa chọn) -> Phiếu thu A', $log->description);
    }

    public function test_rendering_a_template_is_not_logged(): void
    {
        $template = Template::create($this->payload(['version' => '1.0']));
        $last = (int) ActivityLog::max('id');

        $this->postJson("/api/templates/{$template->id}/render", ['data' => ['x' => 1]])->assertOk();

        $this->assertSame($last, (int) ActivityLog::max('id'));
    }
}
