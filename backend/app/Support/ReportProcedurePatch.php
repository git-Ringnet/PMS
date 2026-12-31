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
                $literalFrom = substr_count($updated, $from);
                $literalTo = substr_count($updated, $to);
                if ($literalTo === 1 && $literalFrom === 0) {
                    continue;
                }
                if ($literalFrom === 1 && $literalTo === 0) {
                    $updated = str_replace($from, $to, $updated);
                    continue;
                }
                if ($this->matchSnippet($updated, $to) === 1 && $this->matchSnippet($updated, $from) === 0) {
                    continue;
                }
                $pattern = $this->commentTolerantPattern($from);
                if ($pattern !== null && $literalTo === 0) {
                    $count = preg_match_all($pattern, $updated);
                    if ($count === 1) {
                        $replaced = preg_replace_callback($pattern, static fn (): string => $to, $updated, 1, $appliedCount);
                        if ($replaced !== null && $appliedCount === 1) {
                            $updated = $replaced;
                            continue;
                        }
                    }
                }
                throw new RuntimeException('Unexpected SQL in '.$name.'. No report procedures have been changed.');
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

    private function matchSnippet(string $haystack, string $needle): int
    {
        $literal = substr_count($haystack, $needle);
        if ($literal > 0) {
            return $literal;
        }
        $pattern = $this->commentTolerantPattern($needle);
        if ($pattern === null) {
            return 0;
        }

        return (int) preg_match_all($pattern, $haystack);
    }

    /**
     * Build a regex that tolerates stripped inline /* ... *\/ comments left out by mysqldump/backup tools.
     * Returns null when the snippet has no inline block comments.
     */
    private function commentTolerantPattern(string $snippet): ?string
    {
        if (! str_contains($snippet, '/*')) {
            return null;
        }
        $parts = preg_split('/([ \t]*\/\*.*?\*\/[ \t]*)/s', $snippet, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts) || count($parts) < 3) {
            return null;
        }
        $regex = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $regex .= '(?:[ \t]*\/\*.*?\*\/[ \t]*|[ \t]*)';
            } else {
                $regex .= preg_quote($part, '/');
            }
        }

        return '/'.$regex.'/s';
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
