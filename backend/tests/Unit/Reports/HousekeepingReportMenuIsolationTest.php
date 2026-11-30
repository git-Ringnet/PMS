<?php

namespace Tests\Unit\Reports;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HousekeepingReportMenuIsolationTest extends TestCase
{
    private function migration(): object
    {
        return require database_path('migrations/2026_11_30_160000_restore_housekeeping_report_menu_locations.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('report_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->text('menu_locations')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_in_menu')->default(true);
            $table->string('permission')->nullable();
            $table->text('parameter_ui_schema')->nullable();
            $table->timestamps();
        });
    }

    public function test_it_adds_only_the_missing_housekeeping_location_and_is_idempotent(): void
    {
        DB::table('report_definitions')->insert([
            ['code' => 'LAUNDRY_INVOICES', 'menu_locations' => '["frontdesk","management"]', 'permission' => 'hk.reports.view', 'is_active' => false, 'show_in_menu' => false, 'parameter_ui_schema' => '{"custom":true}'],
            ['code' => 'MINIBAR_INVOICES_BY_PRODUCT', 'menu_locations' => '["housekeeping","frontdesk"]', 'permission' => 'hk.reports.view', 'is_active' => true, 'show_in_menu' => true, 'parameter_ui_schema' => '[]'],
            ['code' => 'RECEPTION_CASHIER_SHIFT', 'menu_locations' => '["frontdesk"]', 'permission' => 'fo.reports.view', 'is_active' => true, 'show_in_menu' => true, 'parameter_ui_schema' => '[]'],
        ]);
        $before = DB::table('report_definitions')->orderBy('id')->get()->keyBy('code');
        $this->migration()->up();
        $after = DB::table('report_definitions')->orderBy('id')->get()->keyBy('code');

        $this->assertSame(['frontdesk', 'management', 'housekeeping'], json_decode($after['LAUNDRY_INVOICES']->menu_locations, true));
        foreach (['id', 'code', 'permission', 'is_active', 'show_in_menu', 'parameter_ui_schema', 'created_at'] as $field) {
            $this->assertSame($before['LAUNDRY_INVOICES']->$field, $after['LAUNDRY_INVOICES']->$field);
        }
        $this->assertEquals($before['MINIBAR_INVOICES_BY_PRODUCT'], $after['MINIBAR_INVOICES_BY_PRODUCT']);
        $this->assertEquals($before['RECEPTION_CASHIER_SHIFT'], $after['RECEPTION_CASHIER_SHIFT']);
        $this->migration()->up();
        $this->assertEquals($after, DB::table('report_definitions')->orderBy('id')->get()->keyBy('code'));
        $this->migration()->down();
        $this->assertEquals($after, DB::table('report_definitions')->orderBy('id')->get()->keyBy('code'));
    }

    public function test_invalid_metadata_aborts_the_batch_without_partial_changes(): void
    {
        DB::table('report_definitions')->insert([
            ['code' => 'LAUNDRY_INVOICES', 'menu_locations' => '[]'],
            ['code' => 'BREAKAGE_INVOICES', 'menu_locations' => '{"location":"frontdesk"}'],
        ]);
        try {
            $this->migration()->up();
            $this->fail('Invalid metadata must be reported rather than overwritten.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Invalid report menu_locations', $exception->getMessage());
        }
        $this->assertSame('[]', DB::table('report_definitions')->where('code', 'LAUNDRY_INVOICES')->value('menu_locations'));
    }
}
