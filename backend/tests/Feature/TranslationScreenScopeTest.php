<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\TranslationValue;
use App\Models\User;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 524: dịch màn hình nào thì chỉ lưu cho màn hình đó.
 * Trước đây khóa bản dịch là chữ gốc dùng chung toàn hệ thống: sửa "Inhouse" ở một màn hình thì mọi màn hình đổi theo.
 */
class TranslationScreenScopeTest extends TestCase
{
    use RefreshDatabase;

    private const CHECKOUT = 'screen:/frontdesk?tab=checkout';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->withRole('super_admin')->create(['username' => 'i18n_scope_user']));
        foreach ([['vi', 'Tiếng Việt', true], ['en', 'English', false]] as [$code, $name, $default]) {
            Language::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_default' => $default, 'is_active' => true]);
        }
    }

    private function saveGlobal(string $source, string $en): void
    {
        $this->putJson('/api/i18n/admin/entries', ['items' => [['source' => $source, 'values' => ['en' => $en]]]])->assertOk();
    }

    public function test_screen_translation_only_applies_to_that_screen(): void
    {
        $this->saveGlobal('Đang ở', 'Inhouse');

        $this->putJson('/api/i18n/admin/entries', ['items' => [[
            'source' => 'Đang ở',
            'values' => ['en' => 'Staying'],
            'scope' => self::CHECKOUT,
            'scope_label' => 'Hóa đơn',
        ]]])->assertOk();

        $dictionary = $this->getJson('/api/i18n/dictionary/en')->assertOk()->json('data');

        // Bản dịch chung giữ nguyên cho các màn hình khác
        $this->assertSame('Inhouse', $dictionary['entries']['Đang ở']);
        // Màn hình Hóa đơn có bản dịch riêng
        $this->assertSame('Staying', $dictionary['scoped'][self::CHECKOUT]['entries']['Đang ở']);
        $this->assertSame('Hóa đơn', $dictionary['scoped'][self::CHECKOUT]['label']);

        $lookup = $this->getJson('/api/i18n/admin/lookup?source=' . urlencode('Đang ở') . '&scope=' . urlencode(self::CHECKOUT))
            ->assertOk()->json('data');
        $this->assertSame('Inhouse', $lookup['values']['en']['value']);
        $this->assertSame('Staying', $lookup['scoped']['en']);
        $this->assertSame('Hóa đơn', $lookup['overrides'][0]['label']);
    }

    public function test_editing_global_translation_does_not_change_screen_translation(): void
    {
        $this->saveGlobal('Đang ở', 'Inhouse');
        $this->putJson('/api/i18n/admin/entries', ['items' => [[
            'source' => 'Đang ở', 'values' => ['en' => 'Staying'], 'scope' => self::CHECKOUT,
        ]]])->assertOk();

        $this->saveGlobal('Đang ở', 'In-house');

        $dictionary = $this->getJson('/api/i18n/dictionary/en')->json('data');
        $this->assertSame('In-house', $dictionary['entries']['Đang ở']);
        $this->assertSame('Staying', $dictionary['scoped'][self::CHECKOUT]['entries']['Đang ở']);
    }

    public function test_clearing_screen_translation_falls_back_to_global(): void
    {
        $this->saveGlobal('Đang ở', 'Inhouse');
        $this->putJson('/api/i18n/admin/entries', ['items' => [[
            'source' => 'Đang ở', 'values' => ['en' => 'Staying'], 'scope' => self::CHECKOUT,
        ]]])->assertOk();

        $this->putJson('/api/i18n/admin/entries', ['items' => [[
            'source' => 'Đang ở', 'values' => ['en' => ''], 'scope' => self::CHECKOUT,
        ]]])->assertOk();

        $this->assertSame(0, TranslationValue::where('scope', self::CHECKOUT)->count());
        $dictionary = $this->getJson('/api/i18n/dictionary/en')->json('data');
        $this->assertSame('Inhouse', $dictionary['entries']['Đang ở']);
        $this->assertArrayNotHasKey(self::CHECKOUT, $dictionary['scoped']);
    }

    public function test_report_template_uses_its_own_translation(): void
    {
        $this->saveGlobal('Tổng cộng', 'Total');
        $scope = TranslationService::templateScope('Báo cáo công suất công ty');
        $this->putJson('/api/i18n/admin/entries', ['items' => [[
            'source' => 'Tổng cộng', 'values' => ['en' => 'Grand Total'], 'scope' => $scope,
        ]]])->assertOk();

        $service = app(TranslationService::class);
        $service->forget();
        $html = '<td>Tổng cộng</td><td>{{total}}</td>';

        $this->assertSame('<td>Grand Total</td><td>{{total}}</td>', $service->translateTemplateHtml($html, 'en', $scope));
        $this->assertSame('<td>Total</td><td>{{total}}</td>', $service->translateTemplateHtml($html, 'en', 'template:Mẫu khác'));
        $this->assertSame('<td>Total</td><td>{{total}}</td>', $service->translateTemplateHtml($html, 'en'));
    }

    public function test_admin_entries_list_shows_global_values_and_screen_overrides(): void
    {
        $this->saveGlobal('Đang ở', 'Inhouse');
        $this->putJson('/api/i18n/admin/entries', ['items' => [[
            'source' => 'Đang ở', 'values' => ['en' => 'Staying'], 'scope' => self::CHECKOUT, 'scope_label' => 'Hóa đơn',
        ]]])->assertOk();

        $row = collect($this->getJson('/api/i18n/admin/entries?search=' . urlencode('Đang ở'))->assertOk()->json('data'))
            ->firstWhere('source', 'Đang ở');

        // Bản dịch riêng không lẫn vào cột bản dịch chung
        $this->assertSame('Inhouse', $row['values']['en']['value']);
        $this->assertCount(1, $row['overrides']);
        $this->assertSame('Staying', $row['overrides'][0]['values']['en']);
    }
}
