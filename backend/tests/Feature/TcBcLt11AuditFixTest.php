<?php

namespace Tests\Feature;

use App\Models\ReportDefinition;
use App\Models\Role;
use App\Models\Template;
use App\Models\User;
use App\Services\Reports\DepositsSaleDataAdapter;
use App\Services\Reports\ManagementRevenueStatisticsDataAdapter;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\Reports\TotalRevenueDataAdapter;
use App\Services\TemplateRendererService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\BaseDrawing;
use Tests\TestCase;

class TcBcLt11AuditFixTest extends TestCase
{
    use RefreshDatabase;

    private function actingSuperAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['code' => 'super_admin'],
            ['name' => 'Super Admin', 'level' => 1, 'is_active' => true]
        );
        $user = User::factory()->create(['username' => 'active_staff', 'is_active_user' => 1]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_deposits_sale_adapter_respects_p_show_company(): void
    {
        $adapter = app(DepositsSaleDataAdapter::class);
        $baseRow = [
            'GroupHeader' => 'Thu Ngân: Tiền mặt',
            'BookingCode' => 'NV120',
            'GuestInfo' => 'NV120 - NGUYEN VAN A',
            'CompanyName' => 'Công ty Du lịch Hải Đăng',
            'Amount' => 500000,
        ];

        $hidden = $adapter->adapt([
            'parameters' => ['p_show_company' => false],
            'rows' => [$baseRow],
        ]);
        $this->assertSame('NGUYEN VAN A', $hidden['rows'][0]['GuestInfo']);

        $shown = $adapter->adapt([
            'parameters' => ['p_show_company' => true],
            'rows' => [$baseRow],
        ]);
        $this->assertSame('NGUYEN VAN A — Công ty Du lịch Hải Đăng', $shown['rows'][0]['GuestInfo']);
    }

    public function test_total_revenue_adapter_maps_bc_and_kc_per_legacy_sp_018(): void
    {
        $adapter = app(TotalRevenueDataAdapter::class);

        $data = $adapter->adapt([
            'parameters' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-01'],
            'rows' => [
                ['period_code' => 'DAY', 'business_date' => '2026-09-01', 'service_id' => 'BC', 'department_id' => 'FB', 'is_room_bill' => 0, 'amount' => 150000],
                ['period_code' => 'DAY', 'business_date' => '2026-09-01', 'service_id' => 'KC', 'department_id' => 'FO', 'is_room_bill' => 0, 'amount' => 250000],
                ['period_code' => 'DAY', 'business_date' => '2026-09-01', 'service_id' => 'ER', 'department_id' => 'FO', 'is_room_bill' => 0, 'amount' => 100000],
            ],
        ]);

        $day = $data['revenue']['days'][0];
        $this->assertEquals(150000.0, $day['BF']);
        $this->assertEquals(250000.0, $day['Miscell']);
        $this->assertEquals(100000.0, $day['ER']);
        $this->assertEquals(150000.0, $day['FB']);
        $this->assertEquals(350000.0, $day['FO']);
    }

    public function test_management_revenue_adapter_renders_horizontal_days_and_exports_all_formats(): void
    {
        $rows = [
            [
                'RowOrder' => 1,
                'SectionGroup' => 'I. Doanh thu Tiền sảnh (FO)',
                'ItemCode' => 'FO-01',
                'ItemName' => '1. Tiền phòng lưu trú (Room Charge)',
                'SelectedAmount' => 3000000,
                'MtdAmount' => 5000000,
                'YtdAmount' => 12000000,
                'DailyValuesJson' => json_encode(['2026-09-01' => 1200000, '2026-09-02' => 1800000]),
            ],
            [
                'RowOrder' => 15,
                'SectionGroup' => 'I. Doanh thu Tiền sảnh (FO)',
                'ItemCode' => 'FO-SUM',
                'ItemName' => 'Cộng Doanh thu Tiền sảnh (FO Revenue)',
                'SelectedAmount' => 3000000,
                'MtdAmount' => 5000000,
                'YtdAmount' => 12000000,
                'DailyValuesJson' => json_encode(['2026-09-01' => 1200000, '2026-09-02' => 1800000]),
            ],
            [
                'RowOrder' => 43,
                'SectionGroup' => 'VI. Chỉ số Công suất & Vận hành (sp_065)',
                'ItemCode' => 'KPI-08',
                'ItemName' => 'Công suất phòng (%) (Occupancy %)',
                'SelectedAmount' => 68.5,
                'MtdAmount' => 60.25,
                'YtdAmount' => 55.0,
                'DailyValuesJson' => json_encode(['2026-09-01' => 65.0, '2026-09-02' => 72.0]),
            ],
        ];

        $enriched = app(ReportDatasetEnricher::class)->enrich(
            new ReportDefinition(['code' => 'MANAGEMENT_REVENUE_STATISTICS']),
            [
                'parameters' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-02', 'p_is_not_tax' => false],
                'fields' => ['RowOrder', 'SectionGroup', 'ItemCode', 'ItemName', 'SelectedAmount', 'MtdAmount', 'YtdAmount', 'DailyValuesJson'],
                'rows' => $rows,
                'hotel' => ['address' => '18 Tran Hung Dao', 'logo' => ''],
                'report' => ['generated_by' => 'admin', 'generated_at' => '02/09/2026 09:00'],
            ]
        );

        $this->assertNotContains('DailyValuesJson', $enriched['fields']);
        $this->assertArrayNotHasKey('DailyValuesJson', $enriched['rows'][0]);
        $this->assertSame('Đã gồm thuế & phí', $enriched['tax_mode_label']);

        $html = $enriched['horizontal_table_html'];
        foreach (['Khoản Mục / Chỉ Tiêu', '01/09/2026', '02/09/2026', 'Trong Kỳ', 'Lũy Kế Tháng (MTD)', 'Lũy Kế Năm (YTD)', '1,200,000', '1,800,000', '3,000,000', '68.50', 'report-total-row', 'pms-group-header'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $singleDay = app(ManagementRevenueStatisticsDataAdapter::class)->adapt([
            'parameters' => ['p_from_date' => '02/09/2026', 'p_to_date' => '02/09/2026', 'p_is_not_tax' => true],
            'rows' => [$rows[0]],
        ]);
        $this->assertStringContainsString('02/09/2026', $singleDay['horizontal_table_html']);
        $this->assertStringNotContainsString('>Trong Kỳ<', $singleDay['horizontal_table_html']);
        $this->assertSame('Chưa gồm thuế & phí', $singleDay['tax_mode_label']);

        $ref = require database_path('report_templates/management_revenue_statistics_reference.php');
        $def = $ref->definition();
        $template = new Template([
            'name' => $def['name'],
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
        ]);
        $rendered = app(TemplateRendererService::class)->render($def['content_html'], $def['css'], $enriched);
        $this->assertStringContainsString('BÁO CÁO THỐNG KÊ DOANH THU', $rendered);
        $this->assertStringContainsString('1,800,000', $rendered);

        $pdf = app(ReportExportService::class)->download('pdf', $template, $enriched, $rendered, 'MANAGEMENT_REVENUE_STATISTICS');
        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $docx = app(ReportExportService::class)->download('docx', $template, $enriched, $rendered, 'MANAGEMENT_REVENUE_STATISTICS');
        $this->assertSame(200, $docx->getStatusCode());
        ob_start();
        $docx->sendContent();
        $docxBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $docxBytes);

        $spreadsheet = app(ReportSpreadsheetExportService::class)->build($template, $rendered);
        ob_start();
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
        $xlsxBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $xlsxBytes);

        $sheet = $spreadsheet->getActiveSheet();
        $sheetText = json_encode($sheet->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('01/09/2026', $sheetText);
        $this->assertStringContainsString('02/09/2026', $sheetText);
        $this->assertStringContainsString('1,200,000', $sheetText);
        $this->assertContains(1200000.0, array_merge(...$sheet->toArray(null, false, false)));
    }

    public function test_lookups_companies_limit_above_200_and_users_includes_legacy_branch_staff(): void
    {
        $admin = $this->actingSuperAdmin();

        $companies = [];
        for ($i = 1; $i <= 250; $i++) {
            $companies[] = [
                'code' => sprintf('COMP%03d', $i),
                'name' => sprintf('Company %03d', $i),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('companies')->insert($companies);

        $companyItems = $this->actingAs($admin)->getJson('/api/report-lookups/companies')
            ->assertOk()
            ->json('data');
        $this->assertCount(250, $companyItems);

        if (Schema::hasTable('payments')) {
            DB::table('payments')->insert([
                'date' => '2026-09-01',
                'amount' => 100000,
                'payment_method_id' => 'CA',
                'created_by' => 'legacy_cashier_1',
                'username' => 'legacy_cashier_2',
                'edit_flag' => 0,
            ]);
        }

        $users = $this->actingAs($admin)->getJson('/api/report-lookups/users')
            ->assertOk()
            ->json('data');
        $values = array_column($users, 'value');
        $this->assertContains('active_staff', $values);
        if (Schema::hasTable('payments')) {
            $this->assertContains('legacy_cashier_1', $values);
            $this->assertContains('legacy_cashier_2', $values);
        }
    }

    public function test_report_definition_controller_accepts_time_control_disabled_when_and_object_layout(): void
    {
        $admin = $this->actingSuperAdmin();
        $dataSourceId = DB::table('report_data_sources')->insertGetId([
            'code' => 'RPT_TOTAL_REVENUE_TEST',
            'name' => 'Total Revenue Test',
            'source_type' => 'procedure',
            'schema_name' => 'pms',
            'object_name' => 'rpt_total_revenue',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $reportId = DB::table('report_definitions')->insertGetId([
            'code' => 'CUSTOM_TIME_REPORT',
            'name' => 'Báo cáo test',
            'group' => 'Báo cáo thống kê lễ tân',
            'report_data_source_id' => $dataSourceId,
            'parameter_ui_schema' => '[]',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'parameter_ui_schema' => [
                [
                    'name' => 'p_view_by_time',
                    'label' => 'Xem theo giờ',
                    'control' => 'checkbox',
                    'default' => false,
                    'layout' => ['group' => 'time_row', 'type' => 'two-column'],
                ],
                [
                    'name' => 'p_from_time',
                    'label' => 'Từ giờ',
                    'control' => 'time',
                    'default' => '00:00',
                    'disabled_when' => ['parameter' => 'p_view_by_time', 'truthy' => false],
                    'cascade_default_times' => ['from' => '00:00', 'to' => '23:59'],
                ],
            ],
        ];

        $response = $this->actingAs($admin)
            ->patchJson("/api/report-definitions/{$reportId}/parameter-ui-schema", $payload)
            ->assertOk();

        $saved = $response->json('data.parameter_ui_schema');
        $this->assertSame('time', $saved[1]['control']);
        $this->assertSame(['parameter' => 'p_view_by_time', 'truthy' => false], $saved[1]['disabled_when']);
        $this->assertSame(['group' => 'time_row', 'type' => 'two-column'], $saved[0]['layout']);
    }

    public function test_migration_2026_12_16_100000_is_idempotent_and_reversible(): void
    {
        $depTplId = DB::table('templates')->insertGetId([
            'group' => 'Báo cáo thống kê lễ tân',
            'name' => 'Đặt cọc',
            'report' => 'DEPOSITS_SALE_REFERENCE',
            'content_html' => '<div style="font-size: 10px"><th>Mô tả</th><td style="width: 12%; text-align: left;">x</td><td>Tổng Theo C.ty</td></div>',
            'content_json' => json_encode([
                'detail' => [['columns' => [['header' => 'Mô tả', 'value' => 'row.Description', 'width' => '28%', 'align' => 'left', 'headerStyle' => ['textAlign' => 'left', 'fontSize' => '10px']]]]],
            ], JSON_UNESCAPED_UNICODE),
            'css' => 'body { font-size: 10px; }',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $mgmtRef = (require database_path('report_templates/management_revenue_statistics_reference.php'))->definition();
        $mgmtTplId = DB::table('templates')->insertGetId([
            'group' => 'Báo cáo thống kê lễ tân',
            'name' => 'Điều hành',
            'report' => 'MANAGEMENT_REVENUE_STATISTICS_REFERENCE',
            'page_orientation' => 'portrait',
            'content_html' => '<table class="mgmt-table"></table>',
            'content_json' => '{"header":[],"detail":[],"footer":[]}',
            'css' => '.mgmt-table { font-size: 9.5px; }',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $dataSourceId = DB::table('report_data_sources')->insertGetId([
            'code' => 'RPT_TC11_TEST_DS',
            'name' => 'TC11 Test DS',
            'source_type' => 'procedure',
            'schema_name' => 'pms',
            'object_name' => 'rpt_deposits_sale',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $upsertReport = static function (string $code, string $name, int $dsId, array $schema): int {
            $existing = DB::table('report_definitions')->where('code', $code)->first();
            if ($existing) {
                DB::table('report_definitions')->where('id', $existing->id)->update([
                    'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                ]);

                return (int) $existing->id;
            }

            return DB::table('report_definitions')->insertGetId([
                'code' => $code,
                'name' => $name,
                'group' => 'Báo cáo thống kê lễ tân',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                'is_active' => true,
            ]);
        };

        $depId = $upsertReport('DEPOSITS_SALE', 'Tiền đặt cọc', $dataSourceId, [['name' => 'p_department', 'default' => 'MR']]);
        $cancelId = $upsertReport('CANCELLED_INVOICES_PAYMENTS', 'Hủy hóa đơn', $dataSourceId, [['name' => 'p_service', 'options_source' => 'hotel-services']]);
        $trId = $upsertReport('TOTAL_REVENUE', 'Tổng doanh thu', $dataSourceId, [['name' => 'p_from_time', 'control' => 'time']]);
        $mgmtId = $upsertReport('MANAGEMENT_REVENUE_STATISTICS', 'Điều hành', $dataSourceId, []);

        DB::table('report_definition_template')->whereIn('report_definition_id', [$depId, $mgmtId])->delete();
        DB::table('report_definition_template')->insert([
            ['report_definition_id' => $depId, 'template_id' => $depTplId, 'is_default' => true],
            ['report_definition_id' => $mgmtId, 'template_id' => $mgmtTplId, 'is_default' => true],
        ]);

        $migration = require database_path('migrations/2026_12_16_100000_complete_tc_bc_lt_11_audit_parity_and_fixes.php');
        $migration->up();
        $migration->up();

        $depSchema = json_decode((string) DB::table('report_definitions')->where('id', $depId)->value('parameter_ui_schema'), true);
        $this->assertSame('', $depSchema[0]['default']);

        $cancelSchema = json_decode((string) DB::table('report_definitions')->where('id', $cancelId)->value('parameter_ui_schema'), true);
        $this->assertSame('revenue-detail-services', $cancelSchema[0]['options_source']);
        $this->assertSame(['parameter' => 'p_mode', 'equals' => 'BILL'], $cancelSchema[0]['visible_when']);

        $trSchema = json_decode((string) DB::table('report_definitions')->where('id', $trId)->value('parameter_ui_schema'), true);
        $this->assertSame(['parameter' => 'p_view_by_time', 'truthy' => false], $trSchema[0]['disabled_when']);

        $depTpl = DB::table('templates')->where('id', $depTplId)->first();
        $this->assertStringContainsString('font-size: 12px', $depTpl->content_html);
        $this->assertStringContainsString('Mô Tả', $depTpl->content_html);
        $this->assertStringContainsString('Tổng Theo Nhóm', $depTpl->content_html);

        $mgmtTpl = DB::table('templates')->where('id', $mgmtTplId)->first();
        $this->assertSame($mgmtRef['content_html'], $mgmtTpl->content_html);
        $this->assertSame('landscape', $mgmtTpl->page_orientation);

        $migration->down();

        $depSchemaAfter = json_decode((string) DB::table('report_definitions')->where('id', $depId)->value('parameter_ui_schema'), true);
        $this->assertSame('MR', $depSchemaAfter[0]['default']);
        $cancelSchemaAfter = json_decode((string) DB::table('report_definitions')->where('id', $cancelId)->value('parameter_ui_schema'), true);
        $this->assertSame('hotel-services', $cancelSchemaAfter[0]['options_source']);
        $this->assertArrayNotHasKey('visible_when', $cancelSchemaAfter[0]);
        $trSchemaAfter = json_decode((string) DB::table('report_definitions')->where('id', $trId)->value('parameter_ui_schema'), true);
        $this->assertArrayNotHasKey('disabled_when', $trSchemaAfter[0]);
        $this->assertStringContainsString('Tổng Theo C.ty', (string) DB::table('templates')->where('id', $depTplId)->value('content_html'));
    }

    public function test_starlet_totals_use_room_rev_and_hotel_config_for_avg_rate(): void
    {
        $definition = new ReportDefinition(['code' => 'STARLET_ROOM_FORECAST']);
        $enricher = app(ReportDatasetEnricher::class);
        $payload = [
            'rows' => [
                [
                    'InventoryAvailable' => 5,
                    'OccRooms' => 2,
                    'HouseUse' => 1,
                    'PaidOcc' => 1,
                    'TotalPax' => 4,
                    'RMRev' => 1000000,
                    'RoomRev' => 1200000,
                ],
            ],
        ];

        if (Schema::hasTable('hotel_configs')) {
            DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['averageroomrateincludedothersroomrevenue'])->delete();
        }
        $defaultConfig = $enricher->enrich($definition, $payload);
        $this->assertEquals(1000000.0, $defaultConfig['starlet_totals']['AvgRate']);
        $this->assertEquals(240000.0, $defaultConfig['starlet_totals']['RevPAR']);

        if (Schema::hasTable('hotel_configs')) {
            DB::table('hotel_configs')->updateOrInsert(
                ['name' => 'AverageRoomRateIncludedOthersRoomRevenue'],
                ['value' => '0', 'updated_at' => now(), 'created_at' => now()]
            );
            $offConfig = $enricher->enrich($definition, $payload);
            $this->assertEquals(1000000.0, $offConfig['starlet_totals']['AvgRate']);

            DB::table('hotel_configs')->updateOrInsert(
                ['name' => 'AverageRoomRateIncludedOthersRoomRevenue'],
                ['value' => '1', 'updated_at' => now(), 'created_at' => now()]
            );

            $withOtherConfig = $enricher->enrich($definition, $payload);
            $this->assertEquals(1200000.0, $withOtherConfig['starlet_totals']['AvgRate']);
            $this->assertEquals(240000.0, $withOtherConfig['starlet_totals']['RevPAR']);
        }
    }

    public function test_migration_2026_12_16_120000_is_idempotent_and_reversible(): void
    {
        $dsId = DB::table('report_data_sources')->insertGetId([
            'code' => 'RPT_TC11_120000_DS',
            'name' => 'TC11 120000 DS',
            'source_type' => 'procedure',
            'schema_name' => 'pms',
            'object_name' => 'rpt_deposits_sale',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mkReport = static function (string $code, string $name, string $html, string $json, string $css) use ($dsId): int {
            $existing = DB::table('report_definitions')->where('code', $code)->first();
            if ($existing) {
                $rdId = (int) $existing->id;
                DB::table('report_definition_template')->where('report_definition_id', $rdId)->delete();
            } else {
                $rdId = DB::table('report_definitions')->insertGetId([
                    'code' => $code,
                    'name' => $name,
                    'group' => 'Báo cáo thống kê lễ tân',
                    'report_data_source_id' => $dsId,
                    'parameter_ui_schema' => '[]',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $tplId = DB::table('templates')->insertGetId([
                'group' => 'Báo cáo thống kê lễ tân',
                'name' => $name,
                'report' => $code,
                'content_html' => $html,
                'content_json' => $json,
                'css' => $css,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('report_definition_template')->insert([
                'report_definition_id' => $rdId,
                'template_id' => $tplId,
                'is_default' => true,
            ]);

            return $tplId;
        };

        $depHtmlOrig = '<div style="font-family: Arial, Helvetica, sans-serif;">Test</div>';
        $depJsonOrig = '{"detail":[{"fontFamily":"Arial"}]}';
        $depCssOrig = "body { font-size: 12px; }\n";
        $depTplId = $mkReport('DEPOSITS_SALE', 'Đặt cọc', $depHtmlOrig, $depJsonOrig, $depCssOrig);

        $stCssOrig = "body { font-family: Roboto, Arial, sans-serif; font-size: 12px; }\n";
        $stTplId = $mkReport('STARLET_ROOM_FORECAST', 'Starlet', '<table></table>', '{}', $stCssOrig);

        $migration = require database_path('migrations/2026_12_16_120000_complete_tc_bc_lt_11_full_100_parity.php');
        $migration->up();
        $up1Dep = DB::table('templates')->where('id', $depTplId)->first();
        $up1St = DB::table('templates')->where('id', $stTplId)->first();

        $migration->up();
        $up2Dep = DB::table('templates')->where('id', $depTplId)->first();
        $up2St = DB::table('templates')->where('id', $stTplId)->first();

        $this->assertSame($up1Dep->css, $up2Dep->css);
        $this->assertSame($up1Dep->content_html, $up2Dep->content_html);
        $this->assertSame($up1St->css, $up2St->css);

        $this->assertStringContainsString('Roboto, "DejaVu Sans", sans-serif', (string) $up2Dep->content_html);
        $this->assertStringContainsString('"fontFamily":"Roboto"', (string) $up2Dep->content_json);
        $this->assertStringContainsString('.report-header-band .hotel-information', (string) $up2Dep->css);
        $this->assertStringContainsString('font-size: 12px !important', (string) $up2Dep->css);
        $this->assertStringContainsString('font-family: Roboto, "DejaVu Sans", sans-serif;', (string) $up2St->css);

        $migration->down();

        $downDep = DB::table('templates')->where('id', $depTplId)->first();
        $downSt = DB::table('templates')->where('id', $stTplId)->first();
        $this->assertSame($depHtmlOrig, $downDep->content_html);
        $this->assertSame($depJsonOrig, $downDep->content_json);
        $this->assertSame($depCssOrig, $downDep->css);
        $this->assertSame($stCssOrig, $downSt->css);
    }

    public function test_spreadsheet_export_embeds_logos_for_all_header_variants_and_total_revenue_pie(): void
    {
        $exporter = app(ReportSpreadsheetExportService::class);
        $im = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($im);
        $pngBinary = ob_get_clean();
        imagedestroy($im);
        $pngLogo = 'data:image/png;base64,'.base64_encode((string) $pngBinary);

        $tpl = new Template(['name' => 'Header Check', 'page_size' => 'A4', 'page_orientation' => 'landscape']);
        $headerVariants = [
            '<div class="report-header-grid"><div class="hotel-logo"><img src="'.$pngLogo.'"></div><div class="hotel-information"><div><b>Địa chỉ:</b> 195</div></div></div><table><tr><th>A</th></tr><tr><td>1</td></tr></table>',
            '<div class="srd-header"><div class="hotel-logo"><img src="'.$pngLogo.'"></div><div class="srd-meta"><div><b>Địa chỉ:</b> 195</div></div></div><table><tr><th>A</th></tr><tr><td>1</td></tr></table>',
            '<div style="display:flex"><div style="width:30%"><div class="hotel-logo"><img src="'.$pngLogo.'"></div></div><div style="width:70%"><div class="hotel-information"><div><b>Địa chỉ:</b> 195</div></div></div></div><table><tr><th>A</th></tr><tr><td>1</td></tr></table>',
        ];

        foreach ($headerVariants as $variantHtml) {
            $spreadsheet = $exporter->build($tpl, $variantHtml);
            $drawings = $spreadsheet->getActiveSheet()->getDrawingCollection();
            $this->assertGreaterThanOrEqual(1, $drawings->count());
            $this->assertInstanceOf(BaseDrawing::class, $drawings[0]);
        }

        $trData = app(TotalRevenueDataAdapter::class)->adapt([
            'rows' => [
                ['period_code' => 'DAY', 'business_date' => '2026-08-29', 'department_id' => 'FO', 'service_id' => 'RM', 'is_room_bill' => 1, 'amount' => 1000000],
                ['period_code' => 'DAY', 'business_date' => '2026-08-29', 'department_id' => 'HK', 'service_id' => 'LA', 'is_room_bill' => 0, 'amount' => 250000],
            ],
        ], ['p_from_date' => '2026-08-29', 'p_to_date' => '2026-08-29']);
        $trData['hotel'] = ['name' => 'H', 'address' => '195 NTT', 'logo' => '<img src="'.$pngLogo.'">'];
        $trData['report'] = ['generated_by' => 'admin', 'generated_at' => '29/08/2026'];

        $trRef = (require database_path('report_templates/total_revenue_reference.php'))->definition();
        $trHtml = app(TemplateRendererService::class)->render($trRef['content_html'], $trRef['css'], $trData);
        $trHtmlWithImgPie = str_replace($trData['revenue']['chart_svg'], $trData['revenue']['chart_image'], $trHtml);

        $this->assertSame(2, $exporter->build($tpl, $trHtml)->getActiveSheet()->getDrawingCollection()->count());
        $this->assertSame(2, $exporter->build($tpl, $trHtmlWithImgPie)->getActiveSheet()->getDrawingCollection()->count());
    }

    public function test_migration_2026_12_16_150000_updates_templates_idempotently_and_rolls_back(): void
    {
        $dsId = DB::table('report_data_sources')->insertGetId([
            'code' => 'RPT_TC11_150000_DS',
            'name' => 'TC11 150000 DS',
            'source_type' => 'procedure',
            'schema_name' => 'pms',
            'object_name' => 'rpt_total_revenue',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mkReport = static function (string $code, string $name, string $html, string $json = '{}') use ($dsId): int {
            $rdId = DB::table('report_definitions')->insertGetId([
                'code' => $code,
                'name' => $name,
                'group' => 'Báo cáo thống kê lễ tân',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => '[]',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $tplId = DB::table('templates')->insertGetId([
                'group' => 'Báo cáo thống kê lễ tân',
                'name' => $name,
                'report' => $code,
                'content_html' => $html,
                'content_json' => $json,
                'css' => '',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('report_definition_template')->insert([
                'report_definition_id' => $rdId,
                'template_id' => $tplId,
                'is_default' => true,
            ]);

            return $tplId;
        };

        $trOrig = '<div class="tr-header">Logo</div><table><thead><tr><th>Tiền phòng</th><th>Ăn sáng (tách từ tiền phòng)</th></tr></thead></table>';
        $srdOrig = '<div class="srd-header">L</div><div class="srd-meta">M</div>';
        $cipOrig = '<div class="report-header-grid">C</div>';

        $trId = $mkReport('TOTAL_REVENUE', 'Tổng doanh thu', $trOrig);
        $srdId = $mkReport('SERVICE_REVENUE_DETAIL', 'DT Chi tiết', $srdOrig);
        $cipId = $mkReport('CANCELLED_INVOICES_PAYMENTS', 'Hủy HĐ', $cipOrig);

        $mig = require database_path('migrations/2026_12_16_150000_fix_remaining_tc_bc_lt_11_bugs.php');
        $mig->up();
        $up1 = [DB::table('templates')->find($trId)->content_html, DB::table('templates')->find($srdId)->content_html, DB::table('templates')->find($cipId)->content_html];
        $mig->up();
        $up2 = [DB::table('templates')->find($trId)->content_html, DB::table('templates')->find($srdId)->content_html, DB::table('templates')->find($cipId)->content_html];

        $this->assertSame($up1, $up2);
        $this->assertStringContainsString('<div class="tr-header hotel-header">', $up2[0]);
        $this->assertStringContainsString('<th>Tiền Phòng</th>', $up2[0]);
        $this->assertStringContainsString('<th>Ăn Sáng (Tách Từ Tiền Phòng)</th>', $up2[0]);
        $this->assertStringContainsString('<div class="srd-header hotel-header">', $up2[1]);
        $this->assertStringContainsString('<div class="srd-meta hotel-information">', $up2[1]);
        $this->assertStringContainsString('<div class="report-header-grid hotel-header">', $up2[2]);

        $mig->down();
        $this->assertSame($trOrig, DB::table('templates')->find($trId)->content_html);
        $this->assertSame($srdOrig, DB::table('templates')->find($srdId)->content_html);
        $this->assertSame($cipOrig, DB::table('templates')->find($cipId)->content_html);
    }
}
