<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORTS = ['RECEPTION_CASHIER_SHIFT', 'DEPOSITS_SUMMARY'];

    private const LOOKUPS = [
        'p_shift' => ['report-shifts', 'sale-deposit-shifts'],
        'p_department' => ['service-departments', 'sale-deposit-departments'],
    ];

    private const PREVIOUS_SOURCE = '_cashier_deposit_previous_lookup_20261208';

    public function up(): void
    {
        $this->updateLookups(false);
    }

    public function down(): void
    {
        $this->updateLookups(true);
    }

    private function updateLookups(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $reports = $db->table('report_definitions')
                ->whereIn('code', self::REPORTS)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($reports as $report) {
                $schema = json_decode($report->parameter_ui_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                $updated = $schema;
                foreach ($updated as &$parameter) {
                    $name = $parameter['name'] ?? '';
                    if (! isset(self::LOOKUPS[$name])) {
                        continue;
                    }
                    [$legacy, $configured] = self::LOOKUPS[$name];
                    $source = $parameter['options_source'] ?? '';
                    if (! $rollback && $source === $legacy) {
                        $parameter['options_source'] = $configured;
                        $parameter[self::PREVIOUS_SOURCE] = $legacy;
                    } elseif ($rollback && ($parameter[self::PREVIOUS_SOURCE] ?? null) === $legacy) {
                        if ($source === $configured) {
                            $parameter['options_source'] = $legacy;
                        }
                        unset($parameter[self::PREVIOUS_SOURCE]);
                    }
                }
                unset($parameter);

                if ($updated !== $schema) {
                    $db->table('report_definitions')->where('id', $report->id)->update([
                        'parameter_ui_schema' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
};
