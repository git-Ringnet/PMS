<?php

namespace Database\ReportPatches;

use Illuminate\Database\Connection;
use PDO;
use RuntimeException;
use Throwable;

final class HkInvoiceProcedures
{
    // Snapshot and validate all definitions before any implicitly committing DDL.
    public static function apply(Connection $connection, bool $productsAndFree, bool $rollback, array $changes): void
    {
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $pdo = $connection->getPdo();
        $pending = [];
        $reports = ['rpt_laundry_invoices', 'rpt_breakage_invoices', 'rpt_minibar_invoices'];
        if ($productsAndFree) {
            foreach (['laundry', 'breakage', 'minibar'] as $slug) {
                $reports[] = "rpt_{$slug}_free_invoices";
                $reports[] = "rpt_{$slug}_invoices_by_product";
            }
        }

        foreach ($reports as $name) {
            $exists = $pdo->prepare("SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE()
                AND routine_name = ? AND routine_type = 'PROCEDURE'");
            $exists->execute([$name]);
            if (! $exists->fetchColumn()) {
                continue;
            }

            $row = $pdo->query('SHOW CREATE PROCEDURE '.$name)->fetch(PDO::FETCH_ASSOC);
            $sql = $row['Create Procedure'] ?? '';
            if (! str_contains($sql, 'READS SQL DATA')) {
                throw new RuntimeException("Cannot read HK report definition for {$name}.");
            }
            foreach ($changes as $change) {
                if (($change[2] ?? '') === 'invoice' && str_ends_with($name, '_by_product')) {
                    continue;
                }
                [$before, $after] = $change;
                [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
                if (substr_count($sql, $to) === 1 && ! str_contains($sql, $from)) {
                    continue;
                }
                if (substr_count($sql, $from) !== 1 || str_contains($sql, $to)) {
                    throw new RuntimeException("Unrecognized HK SQL for {$name}.");
                }
                $sql = str_replace($from, $to, $sql);
            }
            if ($sql !== $row['Create Procedure']) {
                $pending[$name] = [$row, $sql];
            }
        }

        if ($pending === []) {
            return;
        }

        // SHOW CREATE preserves each branch's parameters, definer, filters and other customizations.
        $session = $pdo->query('SELECT @@sql_mode AS sql_mode, @@character_set_client AS character_set_client,
            @@collation_connection AS collation_connection')->fetch(PDO::FETCH_ASSOC);
        $context = static function (array $values) use ($pdo): void {
            foreach (['sql_mode', 'character_set_client', 'collation_connection'] as $key) {
                $pdo->exec("SET SESSION {$key} = ".$pdo->quote($values[$key]));
            }
        };
        $changed = [];
        try {
            foreach ($pending as $name => [$row, $sql]) {
                $context($row);
                $pdo->exec('DROP PROCEDURE '.$name);
                $changed[$name] = $row;
                $pdo->exec($sql);
            }
        } catch (Throwable $error) {
            // MySQL procedure DDL commits immediately, so restore the original definitions explicitly.
            foreach (array_reverse($changed, true) as $name => $row) {
                $context($row);
                $pdo->exec('DROP PROCEDURE IF EXISTS '.$name);
                $pdo->exec($row['Create Procedure']);
            }
            throw $error;
        } finally {
            $context($session);
        }
    }
}
