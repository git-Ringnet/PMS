<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ReportProcedurePatch
{
    public function apply(array $patches, bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $changes = [];
        foreach ($patches as $name => $replacements) {
            $definition = $db->selectOne('SHOW CREATE PROCEDURE `'.$name.'`', [], false);
            $original = (string) ($definition->{'Create Procedure'} ?? '');
            $updated = str_replace("\r\n", "\n", $original);
            foreach ($replacements as [$before, $after]) {
                [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
                if (substr_count($updated, $to) === 1 && ! str_contains($updated, $from)) {
                    continue;
                }
                if (substr_count($updated, $from) !== 1 || str_contains($updated, $to)) {
                    throw new RuntimeException('Unexpected SQL in '.$name.'. No report procedures have been changed.');
                }
                $updated = str_replace($from, $to, $updated);
            }
            if ($updated !== str_replace("\r\n", "\n", $original)) {
                $changes[$name] = [$definition, $original, $updated];
            }
        }

        $sessionMode = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode;
        $applied = [];
        try {
            foreach ($changes as $name => [$definition, $original, $updated]) {
                $this->replace($db, $name, $definition->sql_mode, $original, $updated);
                $applied[$name] = [$definition, $original, $updated];
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($applied, true) as $name => [$definition, $original, $updated]) {
                $this->replace($db, $name, $definition->sql_mode, $updated, $original);
            }
            throw $exception;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function replace(Connection $db, string $name, string $sqlMode, string $previous, string $next): void
    {
        $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
        $db->unprepared('DROP PROCEDURE `'.$name.'`');
        try {
            $db->unprepared($next);
        } catch (Throwable $exception) {
            $db->unprepared($previous);
            throw $exception;
        }
    }
}
