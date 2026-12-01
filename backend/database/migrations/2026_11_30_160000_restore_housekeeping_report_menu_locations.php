<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORTS = [
        'LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES',
        'LAUNDRY_INVOICES_BY_PRODUCT', 'BREAKAGE_INVOICES_BY_PRODUCT', 'MINIBAR_INVOICES_BY_PRODUCT',
        'LAUNDRY_FREE_INVOICES', 'BREAKAGE_FREE_INVOICES', 'MINIBAR_FREE_INVOICES',
    ];

    public function up(): void
    {
        // Metadata only: preserve activation, permissions, order and other locations.
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('report_definitions')) {
            return;
        }

        $db->transaction(function () use ($db): void {
            $reports = $db->table('report_definitions')
                ->whereIn('code', self::REPORTS)->lockForUpdate()->get(['id', 'menu_locations']);

            foreach ($reports as $report) {
                $locations = $report->menu_locations === null
                    ? []
                    : json_decode($report->menu_locations, true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($locations) || ! array_is_list($locations)) {
                    throw new RuntimeException('Invalid report menu_locations for report ID '.$report->id);
                }
                if (in_array('housekeeping', $locations, true)) {
                    continue;
                }

                $locations[] = 'housekeeping';
                $db->table('report_definitions')->where('id', $report->id)->update([
                    'menu_locations' => json_encode($locations, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Forward-only: removing this location could remove an existing user setting.
        // Restore the reviewed pre-deployment metadata backup for a targeted rollback.
    }
};
