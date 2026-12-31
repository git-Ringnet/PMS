<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use App\Services\TemplateRendererService;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Nhãn hệ thống nằm trong dữ liệu báo cáo (Store trả về) được dịch và sửa lại được; dữ liệu thật giữ nguyên. */
class ReportDataLabelTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const SCOPE = 'template:Báo cáo thử';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->withRole('super_admin')->create(['username' => 'i18n_report_user']));
        foreach ([['vi', 'Tiếng Việt', true], ['en', 'English', false]] as [$code, $name, $default]) {
            Language::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_default' => $default, 'is_active' => true]);
        }
        foreach ([
            'Báo cáo' => 'Report', 'Đặt Cọc' => 'Deposit', 'Hoàn Trả' => 'Refund', 'Tiền Phòng' => 'Room Charge', 'Nam' => 'Male',
            'Ngày: {0} - Thị trường: {1}' => 'Date: {0} - Market: {1}', 'Không xác định' => 'Undetermined', 'Ghi chú tay' => 'Hand note',
        ] as $source => $en) {
            $this->saveTranslation($source, $en);
        }
    }

    private function saveTranslation(string $source, string $en, string $scope = ''): void
    {
        $this->putJson('/api/i18n/admin/entries', ['items' => [['source' => $source, 'values' => ['en' => $en], 'scope' => $scope]]])->assertOk();
        app(TranslationService::class)->forget();
    }

    private function renderReport(array $rows, array $options = []): string
    {
        $html = '<h1>Báo cáo</h1><table><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">'
            .'<tr class="pms-group-header" data-group-field="Type"><td>{{row.Type}} ({{group.count}})</td></tr>'
            .'<tr class="pms-detail-row"><td data-x="{{row.Type}}">{{row.Guest}}</td><td>{{row.Gender}}</td><td>{{row.Amount|number}}</td></tr></tbody></table>';

        return app(TemplateRendererService::class)->render($html, '', ['rows' => $rows], $options + ['lang' => 'en', 'data_labels' => true, 'translation_scope' => self::SCOPE]);
    }

    public function test_system_labels_are_translated_but_real_data_is_not(): void
    {
        $out = $this->renderReport([
            ['Type' => 'Đặt Cọc', 'Guest' => 'Nam', 'Gender' => 'Nam', 'Amount' => 1000],
            ['Type' => 'Hoàn Trả', 'Guest' => 'Ghi chú tay', 'Gender' => 'Nam', 'Amount' => 2000],
            ['Type' => 'Tiền Phòng: 45.20%', 'Guest' => 'Tom & Jerry', 'Gender' => '', 'Amount' => 1],
            ['Type' => 'Ngày: 01-09-2026 - Thị trường: Không xác định', 'Guest' => 'A', 'Gender' => '', 'Amount' => 1],
        ]);

        $this->assertStringContainsString('<h1>Report</h1>', $out);
        $this->assertStringContainsString('<td>Refund (1)</td>', $out);
        $this->assertStringContainsString('<td data-x="Đặt Cọc">Nam</td><td>Male</td><td>1,000</td>', $out);
        $this->assertStringContainsString('>Ghi chú tay</td>', $out);
        $this->assertStringContainsString('Room Charge: 45.20%', $out);
        $this->assertStringContainsString('Date: 01-09-2026 - Market: Undetermined', $out);
        $this->assertStringNotContainsString('data-i18n-src', $out);
        $this->assertDoesNotMatchRegularExpression('/[\x02\x03\x1F]/', $out);
    }

    public function test_edited_translation_is_kept_for_all_reports_or_only_one_template(): void
    {
        $rows = [['Type' => 'Đặt Cọc', 'Guest' => 'A', 'Gender' => '', 'Amount' => 1]];
        $this->saveTranslation('Đặt Cọc', 'Prepayment');
        $this->saveTranslation('Báo cáo', 'Statement', self::SCOPE);

        $out = $this->renderReport($rows);
        $this->assertStringContainsString('<h1>Statement</h1>', $out);
        $this->assertStringContainsString('Prepayment', $out);

        $other = $this->renderReport($rows, ['translation_scope' => 'template:Mẫu khác']);
        $this->assertStringContainsString('<h1>Report</h1>', $other);
        $this->assertStringContainsString('Prepayment', $other);
    }

    public function test_translation_mode_marks_labels_with_their_source(): void
    {
        $rows = [['Type' => 'Đặt Cọc', 'Guest' => 'Nguyễn Văn A', 'Gender' => 'Nam', 'Amount' => 1]];
        $out = $this->renderReport($rows, ['mark_labels' => true]);
        $this->assertStringContainsString('<span data-i18n-src="Báo cáo">Report</span>', $out);
        $this->assertStringContainsString('<span data-i18n-src="Đặt Cọc">Deposit</span>', $out);
        $this->assertStringContainsString('<span data-i18n-src="Nam">Male</span>', $out);
        $this->assertStringContainsString('>Nguyễn Văn A</td>', $out);
        $this->assertDoesNotMatchRegularExpression('/[\x02\x03\x1F]/', $out);
    }

    public function test_vietnamese_and_print_forms_are_unchanged(): void
    {
        $rows = [['Type' => 'Đặt Cọc', 'Guest' => 'A', 'Gender' => 'Nam', 'Amount' => 1]];
        $vi = $this->renderReport($rows, ['lang' => 'vi']);
        $this->assertSame($this->renderReport($rows, ['lang' => 'vi', 'data_labels' => false]), $vi);
        $this->assertStringContainsString('Đặt Cọc', $vi);

        // Hóa đơn / phiếu in không bật data_labels: chỉ dịch nhãn cố định như trước
        $this->assertStringContainsString('Đặt Cọc (', $this->renderReport($rows, ['data_labels' => false]));
    }

    public function test_hotel_address_is_converted_to_english_and_can_be_overridden(): void
    {
        $address = '195 Nguyễn Thiện Thuật, Phường Nha Trang, Tỉnh Khánh Hòa, Việt Nam';
        $render = fn (string $lang): string => app(TemplateRendererService::class)->render(
            '<p>Địa chỉ: {{hotel.address}}</p><p>&nbsp;&nbsp;{{hotel.address}}</p>', '', ['hotel' => ['address' => $address]],
            ['lang' => $lang, 'data_labels' => true, 'translation_scope' => self::SCOPE]
        );
        $english = '195 Nguyen Thien Thuat, Nha Trang Ward, Khanh Hoa Province, Vietnam';
        $this->assertSame(2, substr_count($render('en'), $english));
        $this->assertSame(2, substr_count($render('vi'), $address));

        $this->saveTranslation($address, '195 NTT Street, Nha Trang');
        $this->assertSame(2, substr_count($render('en'), '195 NTT Street, Nha Trang'));

        $this->assertSame('12 Tran Phu Street, Ward 5, District 1, Ho Chi Minh City', TranslationService::englishAddress('Số 12 đường Trần Phú, Phường 5, Q. 1, TP. Hồ Chí Minh'));
        $this->assertSame('3A Quan Tran, Nha Trang Ward', TranslationService::englishAddress('3A Quản Trạn, P.Nha Trang'));
    }

    public function test_unaccented_abbreviations_are_translated_only_in_reports(): void
    {
        $render = fn (array $options): string => app(TemplateRendererService::class)->render('<th> HTTT </th><td>{{x.v}}</td>', '', ['x' => ['v' => 'TM']], $options + ['lang' => 'en']);
        $this->assertStringContainsString('<th> Payment Method </th><td>TM</td>', $render(['data_labels' => true]));
        $this->assertStringContainsString('<th> HTTT </th>', $render([]));
        $this->assertStringContainsString('<th> HTTT </th>', $render(['data_labels' => true, 'lang' => 'vi']));

        $this->saveTranslation('HTTT', 'Pay by');
        $this->assertStringContainsString('<th> Pay by </th>', $render(['data_labels' => true]));
    }
}
