<?php

namespace Tests\Unit\Reports;

use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CompanyOccupancySnapshotPatchTest extends TestCase
{
    public function test_branch_reset_preserves_snapshot_procedures_and_applies_other_patches(): void
    {
        $migration = $this->batchMigration();
        $patches = (new \ReflectionMethod($migration, 'patches'))->invoke($migration);
        $routines = $this->originalRoutines($patches);
        $this->mockRoutineStorage($routines);
        (require database_path('migrations/2026_11_26_140000_fix_company_occupancy_system_date_fallback.php'))->up();
        (require database_path('migrations/2026_11_26_190000_align_company_occupancy_detail_nights.php'))->up();

        // MariaDB 10.4 indents READS SQL DATA in SHOW CREATE.
        $snapshotNames = ['rpt_company_occupancy', 'rpt_company_occupancy_detail'];
        foreach ($snapshotNames as $name) {
            $routines[$name] = str_replace(
                ["CREATE PROCEDURE {$name}(", "\nREADS SQL DATA\n", "\n"],
                ["CREATE DEFINER=`test`@`localhost` PROCEDURE `{$name}`(", "\n    READS SQL DATA\n", "\r\n"],
                $routines[$name],
            );
        }
        $original = $routines;

        $migration->up();
        foreach ($patches as $name => $replacements) {
            if (in_array($name, $snapshotNames, true)) {
                $this->assertSame($original[$name], $routines[$name]);
                continue;
            }
            foreach ($replacements as [, $after]) {
                $this->assertStringContainsString($after, $routines[$name]);
            }
        }

        $updated = $routines;
        $migration->up();
        $this->assertSame($updated, $routines);
        $migration->down();
        $this->assertEquals($original, $routines);
    }

    public function test_old_occupancy_procedures_still_use_their_original_patches(): void
    {
        $migration = $this->batchMigration();
        $patches = (new \ReflectionMethod($migration, 'patches'))->invoke($migration);
        $routines = $this->originalRoutines($patches);
        $this->mockRoutineStorage($routines);

        $migration->up();

        foreach (['rpt_company_occupancy', 'rpt_company_occupancy_detail'] as $name) {
            foreach ($patches[$name] as [, $after]) {
                $this->assertStringContainsString($after, $routines[$name]);
            }
        }
    }

    public function test_unknown_occupancy_sql_stops_the_batch_before_any_change(): void
    {
        $migration = $this->batchMigration();
        $patches = (new \ReflectionMethod($migration, 'patches'))->invoke($migration);
        $routines = $this->originalRoutines($patches);
        $this->mockRoutineStorage($routines);
        (require database_path('migrations/2026_11_26_140000_fix_company_occupancy_system_date_fallback.php'))->up();
        $name = 'rpt_company_occupancy';
        $routines[$name] = str_replace('COALESCE(SUM(room_available), 1)', 'COALESCE(SUM(room_available), 2)', $routines[$name]);
        $original = $routines;

        try {
            $migration->up();
            $this->fail('Unexpected procedure SQL must stop the batch.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Unexpected SQL in '.$name, $error->getMessage());
            $this->assertSame($original, $routines);
        }
    }

    private function batchMigration(): object
    {
        return require database_path('migrations/2026_12_08_014500_fix_hk_invoices_company_debt_occupancy_and_cashier.php');
    }

    private function originalRoutines(array $patches): array
    {
        $routines = [];
        foreach ($patches as $name => $replacements) {
            $routines[$name] = "CREATE PROCEDURE {$name}()\nBEGIN\n"
                .implode("\n", array_column($replacements, 0))."\nEND";
        }

        return $routines;
    }

    private function mockRoutineStorage(array &$routines): void
    {
        $connection = Mockery::mock(MySqlConnection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('transaction');
        $connection->shouldReceive('statement')->with('SET SESSION sql_mode = ?', [''])->andReturn(true);
        $connection->shouldReceive('selectOne')->andReturnUsing(function (string $sql) use (&$routines) {
            if ($sql === 'SELECT @@SESSION.sql_mode AS sql_mode') {
                return (object) ['sql_mode' => ''];
            }
            preg_match('/\ASHOW CREATE PROCEDURE `([a-z0-9_]+)`\z/', $sql, $match);

            return (object) ['Create Procedure' => $routines[$match[1]], 'sql_mode' => ''];
        });
        $connection->shouldReceive('unprepared')->andReturnUsing(function (string $sql) use (&$routines): bool {
            if (preg_match('/\ADROP PROCEDURE (?:IF EXISTS )?`([a-z0-9_]+)`\z/', $sql, $match)) {
                unset($routines[$match[1]]);
            } elseif (preg_match('/\ACREATE .*?PROCEDURE `?([a-z0-9_]+)`?\(/', $sql, $match)) {
                $routines[$match[1]] = $sql;
            } else {
                $this->fail('Unexpected SQL: '.$sql);
            }

            return true;
        });

        DB::shouldReceive('connection')->andReturn($connection);
        DB::shouldReceive('getDefaultConnection')->andReturn('test');
    }
}
