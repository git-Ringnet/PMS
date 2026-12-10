<?php

namespace Tests\Unit\Reports;

use App\Http\Controllers\Api\ReportDefinitionController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Tests\TestCase;

class ReportFilterIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('report_data_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('source_type');
            $table->string('object_name');
            $table->json('parameter_schema');
        });
        Schema::create('report_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedBigInteger('report_data_source_id');
            $table->json('parameter_ui_schema');
            $table->timestamps();
        });
    }

    public function test_only_supported_invoice_sources_receive_the_missing_parameter(): void
    {
        DB::table('report_data_sources')->insert([
            ['id' => 1, 'source_type' => 'procedure', 'object_name' => 'rpt_unpaid_service_bills', 'parameter_schema' => '[{"name":"p_outlet"}]'],
            ['id' => 2, 'source_type' => 'procedure', 'object_name' => 'rpt_sales_invoices', 'parameter_schema' => '[{"name":"p_outlet"}]'],
            ['id' => 3, 'source_type' => 'procedure', 'object_name' => 'rpt_custom_sales_invoices', 'parameter_schema' => '[{"name":"p_outlet"}]'],
        ]);
        DB::table('report_definitions')->insert([
            ['code' => 'UNPAID_SERVICE_BILLS', 'report_data_source_id' => 1, 'parameter_ui_schema' => '[{"name":"p_company"}]'],
            ['code' => 'SALES_INVOICES', 'report_data_source_id' => 2, 'parameter_ui_schema' => '[]'],
            ['code' => 'SUM_OTHER', 'report_data_source_id' => 2, 'parameter_ui_schema' => '[]'],
        ]);

        $migration = require database_path('migrations/2026_12_08_005000_configure_outlet_for_two_invoice_reports.php');
        $migration->up();
        $sales = json_decode($this->schemaFor('SALES_INVOICES'), true)[0];
        $unpaid = json_decode($this->schemaFor('UNPAID_SERVICE_BILLS'), true);
        $this->assertSame('p_outlet', $sales['name']);
        $this->assertSame('outlets', $sales['options_source']);
        $this->assertSame('', $sales['default']);
        $this->assertSame(['p_company', 'p_outlet'], array_column($unpaid, 'name'));
        $this->assertSame('text', $unpaid[1]['control']);
        $this->assertSame('[]', $this->schemaFor('SUM_OTHER'));

        $migration->up();
        $this->assertSame([$sales], json_decode($this->schemaFor('SALES_INVOICES'), true));
        $sales['label'] = 'Điểm bán tùy chỉnh';
        DB::table('report_definitions')->where('code', 'SALES_INVOICES')->update(['parameter_ui_schema' => json_encode([$sales])]);
        $migration->down();
        $this->assertSame('Điểm bán tùy chỉnh', json_decode($this->schemaFor('SALES_INVOICES'), true)[0]['label']);
        $this->assertSame([['name' => 'p_company']], json_decode($this->schemaFor('UNPAID_SERVICE_BILLS'), true));

        DB::table('report_definitions')->where('code', 'SALES_INVOICES')->update([
            'report_data_source_id' => 3,
            'parameter_ui_schema' => '[]',
        ]);
        $migration->up();
        $this->assertSame('[]', $this->schemaFor('SALES_INVOICES'));
    }

    public function test_cashier_and_deposit_use_existing_configured_lookups_in_isolation(): void
    {
        $fields = [
            ['name' => 'p_shift', 'options_source' => 'report-shifts', 'cascade_shift_times' => ['from' => 'p_from_time', 'to' => 'p_to_time']],
            ['name' => 'p_department', 'options_source' => 'service-departments'],
        ];
        $before = json_encode($fields);
        $custom = json_encode([['name' => 'p_shift', 'options_source' => 'custom-shifts']]);
        DB::table('report_definitions')->insert([
            ['code' => 'RECEPTION_CASHIER_SHIFT', 'report_data_source_id' => 1, 'parameter_ui_schema' => $before],
            ['code' => 'DEPOSITS_SUMMARY', 'report_data_source_id' => 2, 'parameter_ui_schema' => $custom],
            ['code' => 'LAUNDRY_INVOICES', 'report_data_source_id' => 3, 'parameter_ui_schema' => $before],
        ]);

        $migration = require database_path('migrations/2026_12_08_007000_use_configured_cashier_and_deposit_lookups.php');
        $migration->up();
        $after = $this->schemaFor('RECEPTION_CASHIER_SHIFT');
        $cashier = json_decode($after, true);
        $this->assertSame(['sale-deposit-shifts', 'sale-deposit-departments'], array_column($cashier, 'options_source'));
        $this->assertSame($fields[0]['cascade_shift_times'], $cashier[0]['cascade_shift_times']);
        $this->assertSame($custom, $this->schemaFor('DEPOSITS_SUMMARY'));
        $this->assertSame($before, $this->schemaFor('LAUNDRY_INVOICES'));

        $migration->up();
        $this->assertSame($after, $this->schemaFor('RECEPTION_CASHIER_SHIFT'));
        $migration->down();
        $this->assertSame($before, $this->schemaFor('RECEPTION_CASHIER_SHIFT'));
        $this->assertSame($custom, $this->schemaFor('DEPOSITS_SUMMARY'));
    }

    public function test_parameter_schema_accepts_existing_market_and_rate_code_lookups(): void
    {
        $controller = app(ReportDefinitionController::class);
        $rules = (new ReflectionMethod($controller, 'parameterUiSchemaRules'))->invoke($controller, 'required');
        $schema = ['parameter_ui_schema' => [
            ['name' => 'p_segment', 'control' => 'select', 'options_source' => 'markets'],
            ['name' => 'p_rate_code', 'control' => 'multi-select', 'options_source' => 'rate-codes'],
            ['name' => 'p_outlet', 'control' => 'select', 'options_source' => 'outlets'],
        ]];

        $this->assertTrue(Validator::make($schema, $rules)->passes());
        $schema['parameter_ui_schema'][0]['options_source'] = 'unknown-source';
        $this->assertTrue(Validator::make($schema, $rules)->errors()->has('parameter_ui_schema.0.options_source'));
    }

    private function schemaFor(string $code): string
    {
        return DB::table('report_definitions')->where('code', $code)->value('parameter_ui_schema');
    }
}
