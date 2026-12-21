<?php

namespace Tests\Unit\Reports;

use App\Services\TemplateRendererService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportGuestGroupingIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('report_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->foreignId('report_data_source_id')->nullable();
        });
        Schema::create('report_data_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('object_name');
            $table->json('field_schema');
            $table->timestamps();
        });
        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->string('report');
            $table->json('content_json');
            $table->text('content_html');
            $table->text('css');
            $table->timestamps();
        });
        Schema::create('report_definition_template', function (Blueprint $table): void {
            $table->foreignId('report_definition_id');
            $table->foreignId('template_id');
        });
    }

    public function test_vip_migration_updates_only_the_linked_standard_and_is_reversible(): void
    {
        $reference = require database_path('report_templates/vip_guests_reference.php');
        $old = $reference->definition(true);
        $old['content_json']['detail'][0]['style']['fontSize'] = '13px';
        $old['content_html'] .= '<div>Custom footer</div>';
        $standard = $this->createTemplate('VIP_GUESTS_STANDARD', 'VIP_GUESTS', $old);
        $custom = $this->createTemplate('VIP_GUESTS_CUSTOM', 'OTHER_REPORT', $old);
        $migration = require database_path('migrations/2026_12_08_008000_sync_vip_guest_group_with_designer.php');

        $migration->up();
        $updated = DB::table('templates')->find($standard);
        $this->assertSame($reference->html().'<div>Custom footer</div>', $updated->content_html);
        $table = json_decode($updated->content_json, true)['detail'][0];
        $this->assertSame('GuestType', $table['groups'][0]['field']);
        $this->assertSame('13px', $table['style']['fontSize']);
        $this->assertSame($old['css'], $updated->css);
        $this->assertSame($old['content_html'], DB::table('templates')->find($custom)->content_html);

        $migration->up();
        $this->assertEquals($updated, DB::table('templates')->find($standard));
        $migration->down();
        $this->assertSame($old['content_html'], DB::table('templates')->find($standard)->content_html);
    }

    public function test_checked_out_template_groups_actual_days_and_counts_distinct_rooms(): void
    {
        $reference = require database_path('report_templates/checked_out_guests_reference.php');
        $old = $reference->definition(false);
        $template = $this->createTemplate('CHECKED_OUT_GUESTS_STANDARD', 'CHECKED_OUT_GUESTS', $old);
        $source = DB::table('report_data_sources')->insertGetId([
            'code' => 'CHECKED_OUT_GUESTS', 'object_name' => 'rpt_checked_out_guests', 'field_schema' => '[]',
        ]);
        DB::table('report_definitions')->where('code', 'CHECKED_OUT_GUESTS')->update(['report_data_source_id' => $source]);
        $migration = require database_path('migrations/2026_12_08_010000_group_checked_out_guests_by_day_and_show_totals.php');
        $migration->up();
        $saved = DB::table('templates')->find($template);

        $table = json_decode($saved->content_json, true)['detail'][0];
        $this->assertSame(['CheckoutDateGroup', 'BookingGroupKey', 'BookingNote'], array_column($table['groups'], 'field'));
        // Legacy 2026_12_08_010000 migration leaves already-upgraded 10-column templates untouched.
        $this->assertSame('[]', DB::table('report_data_sources')->find($source)->field_schema);
        $rows = [
            ['CheckoutDateGroup' => '2026-09-05', 'CheckoutDateDisplay' => '05/09/2026', 'BookingGroupKey' => 'A', 'BookingName' => 'Nhóm A', 'BookingNote' => '', 'RentalRoomId' => 'R1', 'GuestName' => 'A1', 'NumOfDays' => 1, 'RoomNote' => ''],
            ['CheckoutDateGroup' => '2026-09-04', 'CheckoutDateDisplay' => '04/09/2026', 'BookingGroupKey' => 'A', 'BookingName' => 'Nhóm A', 'BookingNote' => '', 'RentalRoomId' => 'R2', 'GuestName' => 'A2', 'NumOfDays' => 1, 'RoomNote' => ''],
            ['CheckoutDateGroup' => '2026-09-04', 'CheckoutDateDisplay' => '04/09/2026', 'BookingGroupKey' => 'A', 'BookingName' => 'Nhóm A', 'BookingNote' => '', 'RentalRoomId' => 'R2', 'GuestName' => 'A3', 'NumOfDays' => 1, 'RoomNote' => ''],
        ];
        $html = app(TemplateRendererService::class)->render($saved->content_html, $saved->css, [
            'parameters' => ['p_show_booking' => 1, 'p_show_note' => 0],
            'rows' => $rows,
        ]);
        $this->assertSame(1, substr_count($html, 'Ngày trả phòng: 04/09/2026'));
        $this->assertSame(1, substr_count($html, 'Ngày trả phòng: 05/09/2026'));
        $this->assertLessThan(strpos($html, 'Ngày trả phòng: 05/09/2026'), strpos($html, 'Ngày trả phòng: 04/09/2026'));
        $this->assertMatchesRegularExpression('~<tfoot>.*?Tổng số phòng</b></td><td[^>]*><b>2</b></td>.*?Tổng số khách</b></td><td[^>]*><b>3</b></td>.*?</tfoot>~s', $html);

        $migration->down();
        $this->assertSame($old['content_html'], DB::table('templates')->find($template)->content_html);
        $this->assertSame('[]', DB::table('report_data_sources')->find($source)->field_schema);
    }

    private function createTemplate(string $templateCode, string $reportCode, array $definition): int
    {
        $reportId = DB::table('report_definitions')->insertGetId(['code' => $reportCode]);
        $templateId = DB::table('templates')->insertGetId([
            'report' => $templateCode,
            'content_json' => json_encode($definition['content_json'], JSON_UNESCAPED_UNICODE),
            'content_html' => $definition['content_html'],
            'css' => $definition['css'],
        ]);
        DB::table('report_definition_template')->insert(['report_definition_id' => $reportId, 'template_id' => $templateId]);

        return $templateId;
    }
}
