<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->apply(true);
    }

    public function down(): void
    {
        $this->apply(false);
    }

    private function apply(bool $forward): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || ! $db->getSchemaBuilder()->hasTable('bookings')) {
            return;
        }

        // Check every anchor before replacing any procedure. Preserve existing filters,
        // output aliases, sorting, and branch-specific settings outside these expressions.
        $changes = [];
        foreach ($this->patches() as $name => $pairs) {
            $ddl = $db->selectOne("SHOW CREATE PROCEDURE $name")->{'Create Procedure'};
            $sql = str_replace("\r\n", "\n", (string) $ddl);
            if (! preg_match('/^CREATE (?:DEFINER=.*? )?PROCEDURE \x60?'.preg_quote($name, '/').'\x60?\s*\(/i', $sql)
                || ! str_contains($sql, 'READS SQL DATA') || preg_match('/\bCALL\s+/i', $sql)) {
                throw new RuntimeException("Unexpected report definition for $name");
            }
            $new = $sql;
            foreach ($pairs as [$old, $replacement, $expected]) {
                [$from, $to] = $forward ? [$old, $replacement] : [$replacement, $old];
                if (substr_count($new, $to) === $expected) {
                    continue;
                }
                if (substr_count($new, $from) !== $expected) {
                    throw new RuntimeException("Unexpected guest report expression for $name");
                }
                $new = str_replace($from, $to, $new);
            }
            if ($new !== $sql) {
                $changes[$name] = [$sql, $new];
            }
        }

        if (isset($changes['rpt_vip_guests']) && $forward && ! $db->getSchemaBuilder()->hasColumn('booking_rooms', 'babies')) {
            throw new RuntimeException('Missing booking_rooms.babies');
        }

        $replaced = [];
        try {
            foreach ($changes as $name => [$sql, $new]) {
                $db->unprepared("DROP PROCEDURE $name");
                $replaced[$name] = $sql;
                $db->unprepared($new);
            }
            $db->transaction(fn () => $this->moveTransportTotal($forward));
        } catch (Throwable $error) {
            // DDL is not transactional in MySQL.
            foreach ($replaced as $name => $previous) {
                $db->unprepared("DROP PROCEDURE IF EXISTS $name");
                $db->unprepared($previous);
            }
            throw $error;
        }
    }

    private function patches(): array
    {
        $code = "JSON_UNQUOTE(JSON_EXTRACT(b.shuttle_info, CONCAT('$[', item_indexes.item_index, '].code')))";
        $count = 'COALESCE(br.children_qty, 0)';
        $newCount = "($count + COALESCE(br.babies, 0))";

        return [
            'rpt_transportation' => [
                ["$code AS code_number", "COALESCE(NULLIF($code, 'null'), '') AS code_number", 1],
                ["WHERE b.deleted_at IS NULL\n          AND JSON_UNQUOTE", "WHERE b.deleted_at IS NULL\n          AND COALESCE(b.status, 0) <> 3\n          AND JSON_UNQUOTE", 1],
            ],
            'rpt_returning_guests' => [
                // sp_291 applies the status predicate only when identifying the guests
                // in the selected period. Counting and displaying their history comes first.
                ["g.id AS guest_id,\n            g.passport_number", "g.id AS guest_id,\n            COALESCE(brg.status, br.status, 0) AS stay_status,\n            g.passport_number", 1],
                ["AND br.deleted_at IS NULL\n          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)\n          AND NULLIF(TRIM(g.passport_number)", "AND br.deleted_at IS NULL\n          AND NULLIF(TRIM(g.passport_number)", 1],
                ['WHERE ((b.arrival_date BETWEEN', "WHERE b.stay_status IN (0, 1, 2)\n          AND ((b.arrival_date BETWEEN", 1],
            ],
            'rpt_vip_guests' => [
                ["$count AS Child,", "$newCount AS Child,", 1],
                ["'/', $count) AS AdultChild", "'/', $newCount) AS AdultChild", 1],
            ],
        ];
    }

    private function moveTransportTotal(bool $forward): void
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('templates')) {
            return;
        }
        $template = DB::table('templates')->where('report', 'TRANSPORTATION_STANDARD')->lockForUpdate()->first();
        if (! $template) {
            return;
        }
        $label = '"id":"transportation_total_label","type":"text","content":"Tổng:","colspan":';
        $value = '"id":"transportation_total_value","type":"binding","binding":"group.count","content":"{{group.count}}","colspan":';
        $edits = [
            'content_json' => [
                [$label.'9,"align":"right"', $label.'2,"align":"left"'],
                [$value.'1,"align":"center"', $value.'8,"align":"left"'],
            ],
            'content_html' => [
                ['<td colspan="9" class="total-label">Tổng:</td><td class="total-value"', '<td colspan="2" class="total-label">Tổng:</td><td colspan="8" class="total-value"'],
            ],
            'css' => [
                ['.total-label { text-align: right !important; }', '.total-label { text-align: left !important; }'],
                ['.total-value { text-align: center !important; }', '.total-value { text-align: left !important; }'],
            ],
        ];
        $patch = [];
        foreach ($edits as $field => $pairs) {
            $part = $template->$field;
            foreach ($pairs as [$old, $new]) {
                [$from, $to] = $forward ? [$old, $new] : [$new, $old];
                // Preserve custom Designer templates rather than overwriting local layouts.
                if (substr_count($part, $from) !== 1) {
                    return;
                }
                $part = str_replace($from, $to, $part);
            }
            $patch[$field] = $part;
        }
        DB::table('templates')->where('id', $template->id)->update($patch);
    }
};
