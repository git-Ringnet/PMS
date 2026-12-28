<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\InfoBusinessController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InfoBusinessSystemBranchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Database hệ thống tách riêng với database chi nhánh (mặc định) như khi chạy thật
        config([
            'database.connections.system_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database_domains.system_connection' => 'system_test',
        ]);

        foreach (['system_test', config('database.default')] as $connection) {
            Schema::connection($connection)->create('system_branches', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
            });
        }

        Schema::connection('system_test')->create('info_businesses', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->unsignedBigInteger('system_branch_id')->nullable();
            $table->timestamps();
        });

        DB::connection('system_test')->table('system_branches')->insert(['id' => 1, 'name' => 'HKT 1']);
    }

    private function save(int $branchId): void
    {
        app(InfoBusinessController::class)->update(Request::create('/api/info-business', 'PUT', [
            'company_name' => 'Công ty thử',
            'system_branch_id' => $branchId,
        ]));
    }

    public function test_saves_branch_that_exists_in_system_database(): void
    {
        $this->save(1);

        $this->assertSame(1, (int) DB::connection('system_test')->table('info_businesses')->value('system_branch_id'));
    }

    public function test_rejects_branch_that_does_not_exist(): void
    {
        $this->expectException(ValidationException::class);

        $this->save(999);
    }
}
