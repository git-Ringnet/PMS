<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReportPaginationAndLayoutWaves1To3MigrationTest extends TestCase
{
    private const MIGRATION = 'migrations/2026_12_23_100000_fix_report_pagination_and_layout_waves1_to_3.php';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.wave3_mig_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);
        DB::purge('wave3_mig_test');
        DB::setDefaultConnection('wave3_mig_test');

        // Minimal schema matching branch DBs where template_versions lacks report_data_source_id / parameter_defaults.
        DB::statement('CREATE TABLE templates (id INTEGER PRIMARY KEY AUTOINCREMENT, report TEXT, name TEXT, page_size TEXT, page_orientation TEXT, version TEXT, content_json TEXT, content_html TEXT, css TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE template_versions (id INTEGER PRIMARY KEY AUTOINCREMENT, template_id INTEGER, version TEXT, content_json TEXT, content_html TEXT, css TEXT, note TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
    }

    public function test_migration_static_architecture_and_single_connection_rules(): void
    {
        $path = database_path(self::MIGRATION);
        $this->assertFileExists($path);

        $source = (string) file_get_contents($path);
        $this->assertNotSame('', $source);

        $this->assertStringContainsString('DB::connection($this->getConnection())', $source);
        $this->assertStringContainsString("hasTable('templates')", $source);
        $this->assertStringContainsString("hasTable('template_versions')", $source);
        $this->assertStringNotContainsString('database_domains', $source);
        foreach (['mysql_hkt1', 'mysql_hkt2', 'mysql_hkt3', 'mysql_hkt4', 'branch_connections'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $source, "Migration must not reference {$forbidden}.");
        }
        $this->assertStringNotContainsString("'report_data_source_id'", $source);
        $this->assertStringNotContainsString("'parameter_defaults'", $source);
    }

    public function test_migration_patches_all_waves1_to_3_templates_idempotently_and_reverts_cleanly(): void
    {
        $originals = $this->seedRealisticPrePatchTemplates();

        $migration = require database_path(self::MIGRATION);

        // 1. First up()
        $migration->up();

        $afterUp1 = $this->snapshotAllTemplates();
        $this->assertPostPatchState($afterUp1, $originals);

        // Verify template_versions snapshots were created for every modified template (using minimal schema).
        $versionCountAfterUp1 = DB::table('template_versions')->count();
        $this->assertSame(count($originals), $versionCountAfterUp1, 'Every patched template must be snapshotted into template_versions prior to update.');
        foreach ($originals as $report => $orig) {
            $snap = DB::table('template_versions')->where('template_id', $orig['id'])->first();
            $this->assertNotNull($snap, "Snapshot missing for {$report}");
            $this->assertSame($orig['content_html'], $snap->content_html, "Snapshot HTML must preserve pre-patch state for {$report}");
            $this->assertSame($orig['css'], $snap->css, "Snapshot CSS must preserve pre-patch state for {$report}");
        }

        // 2. Second up() — 100% idempotent
        $migration->up();

        $afterUp2 = $this->snapshotAllTemplates();
        $this->assertSame($afterUp1, $afterUp2, 'Running up() a second time must produce identical DB state.');
        $this->assertSame($versionCountAfterUp1, DB::table('template_versions')->count(), 'Second up() must not insert duplicate template_versions snapshots.');

        // 3. down() — exact rollback of HTML, JSON, CSS, and page_orientation
        $migration->down();

        $afterDown = $this->snapshotAllTemplates();
        foreach ($originals as $report => $orig) {
            $cur = $afterDown[$report];
            $this->assertSame($orig['page_orientation'], $cur['page_orientation'], "down() must restore page_orientation for {$report}");
            $this->assertSame($orig['content_html'], $cur['content_html'], "down() must restore exact content_html for {$report}");
            $this->assertSame($orig['content_json'], $cur['content_json'], "down() must restore exact content_json for {$report}");
            $this->assertSame($orig['css'], $cur['css'], "down() must restore exact css for {$report}");
        }

        // 4. Re-apply up() after down() — identical to 1st up()
        $migration->up();

        $afterUp3 = $this->snapshotAllTemplates();
        $this->assertSame($afterUp1, $afterUp3, 'Re-applying up() after down() must cleanly restore the patched state.');
    }

    public function test_migration_is_safe_when_templates_table_is_missing(): void
    {
        DB::statement('DROP TABLE template_versions');
        DB::statement('DROP TABLE templates');

        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $migration->down();

        $this->assertFalse(DB::connection()->getSchemaBuilder()->hasTable('templates'));
    }

    public function test_synced_reference_template_files_match_wave3_contracts(): void
    {
        // VIP Guests reference
        $vip = require database_path('report_templates/vip_guests_reference.php');
        $vipDef = $vip->definition();
        $this->assertStringContainsString('<td class="group-value-cell" colspan="10"><span style="color: #ff1414; font-weight: bold;">{{row.GuestType}}</span></td>', $vipDef['content_html']);
        $this->assertCount(2, $vipDef['content_json']['detail'][0]['groups'][0]['headerCells']);
        $this->assertSame(10, $vipDef['content_json']['detail'][0]['groups'][0]['headerCells'][1]['colspan']);
        $this->assertStringContainsString('table-layout: fixed', $vipDef['css']);

        // Unpaid Service Bills reference
        $unpaid = (require database_path('report_templates/unpaid_service_bills_reference.php'))->definition();
        $this->assertEqualsWithDelta(100.0, array_sum($this->extractColgroupWidths($unpaid['content_html'])), 0.01);
        $this->assertStringContainsString('<div class="report-detail-band">', $unpaid['content_html']);

        // Reception Cashier Shift reference
        $cashier = (require database_path('report_templates/reception_cashier_shift_reference.php'))->definition();
        $this->assertSame('portrait', $cashier['page_orientation']);
        $this->assertStringContainsString('font-size: 12px', $cashier['css']);
        $this->assertStringContainsString('line-height: 1.2 !important', $cashier['css']);
        $this->assertStringContainsString('<section class="cashier-shift-allocation" data-pms-keep-together="1">', $cashier['content_html']);
        $this->assertStringContainsString('<div class="cashier-shift-signatures" data-pms-keep-together="1">', $cashier['content_html']);

        // Starlet reference
        $starlet = (require database_path('report_templates/starlet_room_forecast_reference.php'))->definition();
        $this->assertStringContainsString('<div class="report-detail-band">', $starlet['content_html']);
        $this->assertStringContainsString('white-space: normal', $starlet['css']);
        $this->assertStringNotContainsString('td.num { text-align: right; white-space: nowrap', $starlet['css']);

        // Deposits Summary reference
        $dep = (require database_path('report_templates/deposits_summary_reference.php'))->definition();
        $this->assertSame('landscape', $dep['page_orientation']);
        $depWidths = $this->extractColgroupWidths($dep['content_html']);
        $this->assertCount(13, $depWidths);
        $this->assertEqualsWithDelta(100.0, array_sum($depWidths), 0.01);

        // Management Revenue Statistics reference
        $mgmt = (require database_path('report_templates/management_revenue_statistics_reference.php'))->definition();
        $this->assertStringContainsString('table-layout: fixed', $mgmt['css']);
        $this->assertStringContainsString('.mgmt-chunk-title', $mgmt['css']);
        $this->assertStringContainsString('<div class="report-detail-band">{{horizontal_table_html}}</div>', $mgmt['content_html']);
    }

    // -------------------------------------------------------------------------
    // Fixtures & Assertions
    // -------------------------------------------------------------------------

    /** @return array<string, array<string, mixed>> */
    private function seedRealisticPrePatchTemplates(): array
    {
        $fixtures = [
            'VIP_GUESTS_STANDARD' => [
                'page_orientation' => 'landscape',
                'css' => "/* pms-number-format:legacy-comma */\n.vip-guests-table { width: 100%; border-collapse: collapse; font-size: 12px; }",
                'content_html' => <<<'HTML'
<div class="report-detail-band">
<table class="vip-guests-table">
  <colgroup><col style="width: 16%"><col style="width: 8%"><col style="width: 6.5%"><col style="width: 6.5%"><col style="width: 6.5%"><col style="width: 9.5%"><col style="width: 9.5%"><col style="width: 8%"><col style="width: 6.5%"><col style="width: 10.5%"><col style="width: 12.5%"></colgroup>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="GuestType">
    <tr class="pms-group-header" data-group-field="GuestType" data-group-level="0" data-group-sort="ASC">
      <td class="group-title-cell"><span style="color: #ff1414; font-weight: bold;">LOẠI KHÁCH:</span></td>
      <td class="group-value-cell"><span style="color: #ff1414; font-weight: bold;">{{row.GuestType}}</span></td>
      <td></td>
      <td></td>
      <td></td>
      <td></td>
      <td></td>
      <td></td>
      <td></td>
      <td></td>
      <td></td>
    </tr>
    <tr class="pms-detail-row"><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate|number}}</td></tr>
  </tbody>
</table>
</div>
HTML,
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'vip_guests_table',
                        'type' => 'table',
                        'groups' => [[
                            'field' => 'GuestType',
                            'headerCells' => [
                                ['id' => 'group_label_cell', 'type' => 'text', 'content' => '<span style="color: #ff1414; font-weight: bold;">LOẠI KHÁCH:</span>', 'colspan' => 1],
                                ['id' => 'group_value_cell', 'type' => 'text', 'content' => '<span style="color: #ff1414; font-weight: bold;">{{row.GuestType}}</span>', 'colspan' => 1],
                                ['id' => 'group_empty_3', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_4', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_5', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_6', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_7', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_8', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_9', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_10', 'type' => 'text', 'content' => '', 'colspan' => 1],
                                ['id' => 'group_empty_11', 'type' => 'text', 'content' => '', 'colspan' => 1],
                            ],
                        ]],
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'UNPAID_SERVICE_BILLS_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => "/* pms-number-format:legacy-comma */\n.unpaid-service-bills-table { width: 100%; table-layout: fixed; }",
                'content_html' => <<<'HTML'
<div class="report-header-band"><h1>BÁO CÁO HÓA ĐƠN DỊCH VỤ CHƯA THANH TOÁN</h1></div>
<table class="unpaid-service-bills-table">
  <colgroup>
    <col style="width:3%">
    <col style="width:5%">
    <col style="width:8%">
    <col style="width:13%">
    <col style="width:7%">
    <col style="width:7%">
    <col style="width:14%">
    <col style="width:11%">
    <col style="width:7%">
    <col style="width:5%">
    <col style="width:5%">
    <col style="width:7%">
    <col style="width:4%">
    <col style="width:5%">
    <col style="width:4%">
  </colgroup>
  <tbody><tr class="pms-detail-row"><td data-pms-value-type="number">{{row.TienQDTD|number}}</td></tr></tbody>
</table>
HTML,
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'unpaid_bills_table',
                        'type' => 'table',
                        'columns' => array_map(
                            static fn (string $w): array => ['width' => $w],
                            ['3%', '5%', '8%', '13%', '7%', '7%', '14%', '11%', '7%', '5%', '5%', '7%', '4%', '5%', '4%']
                        ),
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'RECEPTION_CASHIER_SHIFT_REFERENCE' => [
                'page_orientation' => 'portrait',
                'css' => "/* pms-number-format:legacy-comma */\nbody { font-family: Roboto, sans-serif; font-size: 12px; }\n.cashier-shift-section-title { text-align: center; }",
                'content_html' => '<div class="report-detail-band"><table class="cashier-shift-main-table"><tbody><tr><td data-pms-value-type="number">{{row.Amount|number}}</td></tr></tbody></table><section class="cashier-shift-allocation"><h2 class="cashier-shift-section-title">Bảng Phân Bổ Tiền Tệ</h2><table class="cashier-shift-summary-table"></table></section><h2 class="cashier-shift-section-title">Tổng Hợp Công Nợ Công Ty</h2><table class="cashier-shift-summary-table"></table></div><div class="report-footer-band"><div class="cashier-shift-signatures"><div>Nhân viên</div></div></div>',
                'content_json' => json_encode([
                    'footer' => [[
                        'id' => 'cashier_shift_signatures',
                        'type' => 'text',
                        'content' => '<div class="cashier-shift-signatures"><div>Nhân viên</div></div>',
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'STARLET_ROOM_FORECAST_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => "/* pms-number-format:en-us-decimal */\nbody { font-family: Roboto, sans-serif; font-size: 12px; }\n.starlet-table td.num { text-align: right; white-space: nowrap; }",
                'content_html' => '<div class="report-header"><h1>STARLET</h1></div><table class="starlet-table"><tbody><tr><td class="num" data-pms-value-type="number">{{row.RMRev|number}}</td></tr></tbody></table><div class="starlet-notes" data-no-translate><div><b>Note:</b></div></div>',
                'content_json' => json_encode([
                    'footer' => [[
                        'id' => 'st_notes',
                        'type' => 'text',
                        'content' => '<div class="starlet-notes" data-no-translate><div><b>Note:</b></div></div>',
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'CANCELLED_BOOKINGS_STANDARD' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ body { font-size: 8px; }',
                'content_html' => '<div class="report-detail-band"><table class="cancel-summary-table"><tbody><tr><td data-pms-xl-mig="015500">{{row.BookingCode}}</td></tr></tbody></table></div>',
                'content_json' => '{}',
            ],

            'DEPOSITS_SUMMARY_REFERENCE' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ table { width: 100%; table-layout: fixed; }',
                'content_html' => '<div class="report-detail-band"><table class="deposits-summary-table"><colgroup>' . str_repeat('<col style="width:auto">', 13) . '</colgroup><thead><tr><th>C1</th></tr></thead><tbody><tr><td data-pms-value-type="number">{{row.Amount|number}}</td></tr></tbody></table></div>',
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'table',
                        'type' => 'table',
                        'columns' => array_map(static fn (int $i): array => ['field' => 'F' . $i], range(1, 13)),
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'NO_SHOW_BY_DAY_STANDARD' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */ .no-show-day-table{width:100%;table-layout:fixed}@media print{thead{display:table-header-group}tfoot{display:table-footer-group}tr{break-inside:avoid}}',
                'content_html' => '<div class="report-header-band"><h1>NO SHOW BY DAY</h1></div><table class="no-show-day-table"><thead><tr><th>Phòng</th></tr></thead><tbody><tr><td data-pms-xl-mig="015500">{{row.Room}}</td></tr></tbody><tfoot><tr><td>Tổng</td></tr></tfoot></table>',
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'no_show_day_table',
                        'type' => 'table',
                        'columns' => array_map(
                            static fn (string $w): array => ['width' => $w],
                            ['6%', '8%', '15%', '12%', '8%', '8%', '8%', '5%', '8%', '5%', '9%', '8%', '4%', '12%']
                        ),
                    ]],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],

            'NO_SHOW_STANDARD' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */ .no-show-table{width:100%;table-layout:fixed}@media print{thead{display:table-header-group}tfoot{display:table-footer-group}tr{break-inside:avoid}}',
                'content_html' => '<div class="report-header-band"><h1>NO SHOW</h1></div><table class="no-show-table"><thead><tr><th>Phòng</th></tr></thead><tbody><tr><td data-pms-xl-mig="015500">{{row.Room}}</td></tr></tbody><tfoot><tr><td>Tổng</td></tr></tfoot></table>',
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'no_show_table',
                        'type' => 'table',
                        'columns' => array_map(
                            static fn (string $w): array => ['width' => $w],
                            ['6%', '8%', '15%', '12%', '8%', '8%', '5%', '8%', '5%', '9%', '8%', '4%', '12%']
                        ),
                    ]],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],

            'ROOM_MOVES_STANDARD' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */ .room-moves-table { width: 100%; table-layout: fixed; }',
                'content_html' => "<div class=\"report-detail-band\">\n<table class=\"room-moves-table\">\n<thead><tr><th>STT</th></tr></thead><tbody><tr><td data-pms-xl-mig=\"015500\">{{row.STT}}</td></tr></tbody></table>\n</div>",
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'room_moves_table',
                        'type' => 'table',
                        'columns' => array_map(
                            static fn (string $w): array => ['width' => $w],
                            ['4%', '8%', '14%', '9%', '6%', '11%', '8%', '9%', '7%', '8%', '11%', '8%', '8%', '9%']
                        ),
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'EARLY_CHECKOUT_ROOMS_STANDARD' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */ .early-checkout-table { width: 100%; table-layout: fixed; }',
                'content_html' => "<div class=\"report-detail-band\">\n  <table class=\"early-checkout-table\">\n    <thead><tr><th>STT</th></tr></thead><tbody><tr><td data-pms-xl-mig=\"015500\">{{row.STT}}</td></tr></tbody></table>\n</div>",
                'content_json' => json_encode([
                    'detail' => [[
                        'id' => 'early_checkout_table',
                        'type' => 'table',
                        'columns' => array_map(
                            static fn (string $w): array => ['width' => $w],
                            ['4%', '8%', '7%', '9%', '15%', '9%', '11%', '11%', '8%', '10%', '8%']
                        ),
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'TRANSPORTATION_STANDARD' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ .transportation-table { width: 100%; table-layout: fixed; }',
                'content_html' => '<div class="report-detail-band"><table class="transportation-table"><thead><tr><th>STT</th></tr></thead><tbody><tr><td data-pms-xl-mig="015500">{{row.STT}}</td></tr></tbody></table></div>',
                'content_json' => '{}',
            ],

            'RETURNING_GUESTS_STANDARD' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ .returning-table { width: 100%; table-layout: fixed; }',
                'content_html' => '<div class="report-header-band"><h1>KHÁCH QUAY LẠI</h1></div><table class="returning-table"><thead><tr><th>STT</th></tr></thead><tbody><tr><td data-pms-xl-mig="015500">{{row.BookingId}}</td></tr></tbody></table><div class="grand-total"><b>Tổng số khách:</b> 1</div>',
                'content_json' => '{}',
            ],

            'ARRIVING_ROOMS_STANDARD' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ .arrival-report-table { width: 100%; }',
                'content_html' => '<div class="report-detail-band"><table class="arrival-report-table"><tbody><tr><td>1</td></tr></tbody></table><div class="summary-section"><h2 class="summary-title">BẢNG KÊ</h2><table class="summary-table"></table></div></div>',
                'content_json' => '{}',
            ],

            'DEPARTING_ROOMS_STANDARD' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ .departure-report-table { width: 100%; }',
                'content_html' => "<div class=\"report-detail-band\"><table class=\"departure-report-table\"></table>\n  <h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>\n  <table class=\"room-type-summary-table\"><tbody><tr><td>DLX</td></tr></tbody></table>\n</div>",
                'content_json' => '{}',
            ],

            'INHOUSE_GUESTS_STANDARD' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ .inhouse-guests-table { width: 100%; }',
                'content_html' => '<div class="report-header-band"><h1>KHÁCH Ở</h1></div><table class="inhouse-guests-table"><tbody><tr><td>1</td></tr></tbody></table><table class="nationality-summary"><tbody><tr><td>VNM</td></tr></tbody></table>',
                'content_json' => '{}',
            ],

            'INHOUSE_ROOMS_STANDARD' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */ .inhouse-table { width: 100%; }',
                'content_html' => '<div class="inhouse-wrap"><table class="inhouse-table"></table></div><div class="summary-keep-together" data-pms-keep-together="1"></div>',
                'content_json' => '{}',
            ],

            'EXPECTED_ROOM_REVENUE_REFERENCE' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */ body { font-family: Roboto, sans-serif; font-size: 12px; }',
                'content_html' => '<div class="report-header-band"><h1>DT DỰ KIẾN</h1></div><table class="expected-room-revenue-table"><tbody><tr><td data-pms-value-type="number">{{row.RateTotal|number}}</td></tr></tbody></table>',
                'content_json' => '{}',
            ],

            'MANAGEMENT_REVENUE_STATISTICS_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:en-us-decimal */ body { font-family: Roboto, sans-serif; font-size: 12px; } .mgmt-table { width: 100%; }',
                'content_html' => "<div class=\"report-header\"><h1>ĐIỀU HÀNH</h1></div>\n{{horizontal_table_html}}\n<div class=\"report-footer-band\"><div class=\"grand-total\"><b>Tổng Số Chỉ Tiêu:</b> {{summary.row_count}}</div></div>",
                'content_json' => json_encode([
                    'footer' => [[
                        'id' => 'mgmt_footer',
                        'type' => 'text',
                        'content' => '<div class="report-footer-band"><div class="grand-total"><b>Tổng Số Chỉ Tiêu:</b> {{summary.row_count}}</div></div>',
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ],

            'CANCELLED_INVOICES_PAYMENTS_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */',
                'content_html' => '<table class="cancelled-invoices-payments-table"></table><table class="signature-grid" style="width: 100%;"><tbody><tr><td>FOM</td></tr></tbody></table>',
                'content_json' => '{}',
            ],

            'RECEPTION_REVENUE_ARMY_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */',
                'content_html' => '<div class="report-footer-band"><table class="reception-revenue-army-summary-table"></table><div style="display: flex; justify-content: space-between; margin-top: 18px; page-break-inside: avoid"><div>NGƯỜI LẬP</div></div></div>',
                'content_json' => '{}',
            ],

            'REVENUE_ARMY_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:legacy-comma */',
                'content_html' => '<div class="report-footer-band"><div class="signature-grid"><div>Kế Toán</div></div></div>',
                'content_json' => '{}',
            ],

            'DAILY_SUMMARY_REFERENCE' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */',
                'content_html' => '<div class="report-footer-band"><div class="signatures"><span>Người lập biểu</span></div></div>',
                'content_json' => '{}',
            ],

            'COMPANY_OCCUPANCY_DETAIL_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => 'body { font-family: Roboto, sans-serif; }',
                'content_html' => '<div class="report-footer-band"><div class="report-signatures"><div>Giám Đốc</div></div></div>',
                'content_json' => '{}',
            ],

            'SERVICE_REVENUE_DETAIL_REFERENCE' => [
                'page_orientation' => 'landscape',
                'css' => '/* pms-number-format:en-us-decimal */ .srd-table { width: 100%; }',
                'content_html' => '<table class="srd-table"></table><h2 class="srd-subtitle">Tổng</h2><table class="srd-outlets"></table>',
                'content_json' => '{}',
            ],

            'ACCOMMODATION_REPORT_DK13_REFERENCE' => [
                'page_orientation' => 'portrait',
                'css' => '/* pms-number-format:legacy-comma */',
                'content_html' => '<table class="dk13-table"></table><div class="report-footer-band"><div class="grand-total"><b>Tổng:</b> 1</div></div>',
                'content_json' => '{}',
            ],
        ];

        $seeded = [];
        foreach ($fixtures as $report => $data) {
            $id = (int) DB::table('templates')->insertGetId([
                'report' => $report,
                'name' => $report,
                'page_size' => 'A4',
                'page_orientation' => $data['page_orientation'],
                'version' => '1.0',
                'content_json' => $data['content_json'],
                'content_html' => $data['content_html'],
                'css' => $data['css'],
                'updated_at' => '2026-12-22 00:00:00',
            ]);
            $seeded[$report] = ['id' => $id] + $data;
        }

        return $seeded;
    }

    /** @return array<string, array<string, mixed>> */
    private function snapshotAllTemplates(): array
    {
        $rows = DB::table('templates')->orderBy('id')->get();
        $map = [];
        foreach ($rows as $row) {
            $map[$row->report] = [
                'id' => (int) $row->id,
                'page_orientation' => (string) $row->page_orientation,
                'content_html' => (string) $row->content_html,
                'content_json' => (string) $row->content_json,
                'css' => (string) $row->css,
            ];
        }

        return $map;
    }

    /**
     * @param array<string, array<string, mixed>> $after
     * @param array<string, array<string, mixed>> $originals
     */
    private function assertPostPatchState(array $after, array $originals): void
    {
        // 1. VIP_GUESTS_STANDARD
        $vip = $after['VIP_GUESTS_STANDARD'];
        $this->assertStringContainsString('<td class="group-value-cell" colspan="10"><span style="color: #ff1414; font-weight: bold;">{{row.GuestType}}</span></td>', $vip['content_html']);
        $this->assertStringNotContainsString('<td></td>', $vip['content_html']);
        $vipJson = json_decode($vip['content_json'], true);
        $this->assertCount(2, $vipJson['detail'][0]['groups'][0]['headerCells']);
        $this->assertSame(10, $vipJson['detail'][0]['groups'][0]['headerCells'][1]['colspan']);
        $this->assertStringContainsString('table-layout: fixed !important', $vip['css']);
        $this->assertStringContainsString('/* pms-number-format:legacy-comma */', $vip['css']);

        // 2. UNPAID_SERVICE_BILLS_REFERENCE
        $unpaid = $after['UNPAID_SERVICE_BILLS_REFERENCE'];
        $unpaidWidths = $this->extractColgroupWidths($unpaid['content_html']);
        $this->assertCount(15, $unpaidWidths);
        $this->assertEqualsWithDelta(100.0, array_sum($unpaidWidths), 0.01);
        $this->assertStringContainsString('<div class="report-detail-band"><table class="unpaid-service-bills-table">', $unpaid['content_html']);
        $unpaidJsonCols = json_decode($unpaid['content_json'], true)['detail'][0]['columns'];
        $this->assertEqualsWithDelta(100.0, array_sum(array_map(static fn (array $c): float => (float) rtrim($c['width'], '%'), $unpaidJsonCols)), 0.01);

        // 3. RECEPTION_CASHIER_SHIFT_REFERENCE
        $cashier = $after['RECEPTION_CASHIER_SHIFT_REFERENCE'];
        $this->assertSame('portrait', $cashier['page_orientation']);
        $this->assertStringContainsString('font-size: 12px', $cashier['css']);
        $this->assertStringContainsString('/* pms:wave3_pagination_start */', $cashier['css']);
        $this->assertStringContainsString('line-height: 1.2 !important', $cashier['css']);
        $this->assertStringContainsString('padding: 3px 3px !important', $cashier['css']);
        $this->assertStringContainsString('<section class="cashier-shift-allocation" data-pms-keep-together="1">', $cashier['content_html']);
        $this->assertStringContainsString('<div class="cashier-shift-signatures" data-pms-keep-together="1">', $cashier['content_html']);

        // 4. STARLET_ROOM_FORECAST_REFERENCE
        $starlet = $after['STARLET_ROOM_FORECAST_REFERENCE'];
        $this->assertStringContainsString('<div class="report-detail-band"><table class="starlet-table">', $starlet['content_html']);
        $this->assertStringContainsString('<div class="starlet-notes" data-no-translate data-pms-keep-together="1">', $starlet['content_html']);
        $this->assertStringContainsString('.starlet-table td.num {', $starlet['css']);
        $this->assertStringContainsString('white-space: normal !important', $starlet['css']);
        $this->assertStringContainsString('/* pms-number-format:en-us-decimal */', $starlet['css']);

        // 5 & 6. CANCELLED_BOOKINGS_STANDARD & DEPOSITS_SUMMARY_REFERENCE
        $this->assertSame('landscape', $after['CANCELLED_BOOKINGS_STANDARD']['page_orientation']);
        $dep = $after['DEPOSITS_SUMMARY_REFERENCE'];
        $this->assertSame('landscape', $dep['page_orientation']);
        $depWidths = $this->extractColgroupWidths($dep['content_html']);
        $this->assertCount(13, $depWidths);
        $this->assertEqualsWithDelta(100.0, array_sum($depWidths), 0.01);
        $this->assertStringNotContainsString('width:auto', $dep['content_html']);

        // 7. Missing <colgroup> tables (6 templates)
        $colgroupExpectations = [
            'NO_SHOW_BY_DAY_STANDARD' => 14,
            'NO_SHOW_STANDARD' => 13,
            'ROOM_MOVES_STANDARD' => 14,
            'EARLY_CHECKOUT_ROOMS_STANDARD' => 11,
            'TRANSPORTATION_STANDARD' => 10,
            'RETURNING_GUESTS_STANDARD' => 8,
        ];
        foreach ($colgroupExpectations as $code => $colCount) {
            $widths = $this->extractColgroupWidths($after[$code]['content_html']);
            $this->assertCount($colCount, $widths, "{$code} must have {$colCount} colgroup entries.");
            $this->assertEqualsWithDelta(100.0, array_sum($widths), 0.01, "{$code} colgroup widths must sum to 100%.");
        }
        foreach (['NO_SHOW_BY_DAY_STANDARD', 'NO_SHOW_STANDARD'] as $nsCode) {
            $this->assertStringContainsString('<div class="report-detail-band">', $after[$nsCode]['content_html']);
            $this->assertStringContainsString('tfoot{display:table-row-group}', $after[$nsCode]['css']);
            $this->assertStringNotContainsString('table-footer-group', $after[$nsCode]['css']);
        }
        $this->assertStringContainsString('<div class="report-detail-band"><table class="returning-table">', $after['RETURNING_GUESTS_STANDARD']['content_html']);

        // 8. Group 8 templates
        $this->assertStringContainsString('<div class="summary-section" data-pms-keep-together="1">', $after['ARRIVING_ROOMS_STANDARD']['content_html']);
        $this->assertStringContainsString('<div class="summary-section" data-pms-keep-together="1"><h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>', $after['DEPARTING_ROOMS_STANDARD']['content_html']);
        $this->assertStringContainsString('<div class="report-detail-band"><table class="inhouse-guests-table">', $after['INHOUSE_GUESTS_STANDARD']['content_html']);
        $this->assertStringContainsString('<div class="summary-section" data-pms-keep-together="1"><table class="nationality-summary">', $after['INHOUSE_GUESTS_STANDARD']['content_html']);
        $this->assertStringContainsString('margin-top: 0 !important', $after['INHOUSE_ROOMS_STANDARD']['css']);
        $this->assertStringContainsString('<div class="report-detail-band"><table class="expected-room-revenue-table">', $after['EXPECTED_ROOM_REVENUE_REFERENCE']['content_html']);

        $mgmt = $after['MANAGEMENT_REVENUE_STATISTICS_REFERENCE'];
        $this->assertStringContainsString('<div class="report-detail-band">{{horizontal_table_html}}</div>', $mgmt['content_html']);
        $this->assertStringContainsString('table-layout: fixed;', $mgmt['css']);
        $this->assertStringContainsString('.mgmt-chunk-title {', $mgmt['css']);
        $this->assertStringContainsString('/* pms-number-format:en-us-decimal */', $mgmt['css']);

        // Additional keep-together footer/signature/summary checks
        foreach ([
            'CANCELLED_INVOICES_PAYMENTS_REFERENCE',
            'RECEPTION_REVENUE_ARMY_REFERENCE',
            'REVENUE_ARMY_REFERENCE',
            'DAILY_SUMMARY_REFERENCE',
            'COMPANY_OCCUPANCY_DETAIL_REFERENCE',
            'SERVICE_REVENUE_DETAIL_REFERENCE',
            'ACCOMMODATION_REPORT_DK13_REFERENCE',
        ] as $ktCode) {
            $this->assertStringContainsString('data-pms-keep-together="1"', $after[$ktCode]['content_html'], "{$ktCode} must mark summary/signature container with data-pms-keep-together.");
        }

        // Preserve data-pms-xl-mig and data-pms-value-type counts identically across all templates
        foreach ($originals as $code => $orig) {
            $this->assertSame(
                substr_count($orig['content_html'], 'data-pms-xl-mig'),
                substr_count($after[$code]['content_html'], 'data-pms-xl-mig'),
                "data-pms-xl-mig count must be preserved for {$code}"
            );
            $this->assertSame(
                substr_count($orig['content_html'], 'data-pms-value-type'),
                substr_count($after[$code]['content_html'], 'data-pms-value-type'),
                "data-pms-value-type count must be preserved for {$code}"
            );
        }
    }

    /** @return list<float> */
    private function extractColgroupWidths(string $html): array
    {
        if (! preg_match('/<colgroup>(.*?)<\/colgroup>/is', $html, $cg)) {
            return [];
        }
        preg_match_all('/width\s*:\s*([0-9.]+)%/i', $cg[1], $m);

        return array_map('floatval', $m[1] ?? []);
    }
}
