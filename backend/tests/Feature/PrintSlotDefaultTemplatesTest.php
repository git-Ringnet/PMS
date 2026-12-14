<?php

namespace Tests\Feature;

use App\Models\PrintTemplateSlot;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Note 11/12: mẫu in mặc định và chọn sẵn ở màn Mẫu in. */
class PrintSlotDefaultTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private const SLOTS = ['INVOICE', 'ROOM_MORNING_WORKSHEET', 'BREAKFAST_TICKET', 'REGISTRATION_CARD'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['username' => 'slot_user']));
    }

    public function test_four_slots_have_a_preselected_template_that_previews_without_leftover_placeholders(): void
    {
        foreach (self::SLOTS as $code) {
            $slot = PrintTemplateSlot::where('code', $code)->firstOrFail();
            $this->assertNotNull($slot->template_id, $code);
            $this->assertSame($slot->group, $slot->template->group);
            preg_match_all('/\{\{([a-z]+\.[a-z_]+)\}\}/', $slot->template->content_html, $used);
            $mock = app(\App\Services\TemplateRendererService::class)->getMockData($slot->group, $slot->template->name);
            foreach (array_unique($used[1]) as $path) {
                if (str_starts_with($path, 'service.') || str_starts_with($path, 'room.') || $path === 'hotel.website'
                    || in_array($path, ['payment.date', 'payment.description', 'payment.amount'], true)) {
                    continue;
                }
                $this->assertNotNull(data_get($mock, $path), "$code: $path");
            }
            $this->postJson("/api/print-template-slots/{$code}/render", [])->assertSuccessful();
        }
    }

    public function test_migration_keeps_a_chosen_template_and_is_safe_to_run_twice(): void
    {
        $own = Template::create(['name' => 'Mẫu riêng', 'group' => 'Invoice', 'content_html' => '<p>x</p>']);
        PrintTemplateSlot::where('code', 'INVOICE')->update(['template_id' => $own->id]);
        PrintTemplateSlot::where('code', 'BREAKFAST_TICKET')->update(['template_id' => null]);
        $count = Template::count();

        (require database_path('migrations/2026_12_11_100000_add_default_print_slot_templates.php'))->up();

        $this->assertSame($count, Template::count());
        $this->assertSame($own->id, PrintTemplateSlot::where('code', 'INVOICE')->value('template_id'));
        $this->assertNotNull(PrintTemplateSlot::where('code', 'BREAKFAST_TICKET')->value('template_id'));
    }

    public function test_blank_design_returns_422_so_the_screen_prints_the_built_in_sheet(): void
    {
        $blank = Template::create(['name' => 'Trống', 'group' => 'Invoice']);
        PrintTemplateSlot::where('code', 'INVOICE')->update(['template_id' => $blank->id]);
        $this->postJson('/api/print-template-slots/INVOICE/render', ['data' => ['a' => 1]])->assertStatus(422);
    }

    public function test_renders_many_pages_as_grid_or_one_per_sheet(): void
    {
        $pages = [['breakfast' => ['room_number' => 'R101']], ['breakfast' => ['room_number' => 'R102']]];
        $grid = $this->postJson('/api/print-template-slots/BREAKFAST_TICKET/render', ['pages' => $pages, 'columns' => 2])
            ->assertSuccessful()->json('html');
        $this->assertStringContainsString('R101', $grid);
        $this->assertStringContainsString('R102', $grid);
        $this->assertStringContainsString('repeat(2,minmax(0,1fr))', $grid);
        $this->assertSame(1, substr_count($grid, '<body>'));

        $sheets = $this->postJson('/api/print-template-slots/BREAKFAST_TICKET/render', ['pages' => $pages])->json('html');
        $this->assertSame(1, substr_count($sheets, 'page-break-after:always'));
    }

    public function test_invoice_rows_and_totals_do_not_mix(): void
    {
        $html = $this->postJson('/api/print-template-slots/INVOICE/render', ['data' => [
            'booking' => ['services' => [['name' => 'DV-A', 'amount' => '90,000']], 'payments' => [['description' => 'TT-A', 'amount' => '50,000']]],
            'payment' => ['total' => '90,000', 'paid' => '50,000', 'balance' => '40,000'],
        ]])->json('html');
        foreach (['DV-A', 'TT-A', '40,000'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('{{', $html);
    }
}
