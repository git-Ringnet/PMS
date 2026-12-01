<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const REPORTS = [
        'RECEPTION_REVENUE_ARMY_REFERENCE' => 'reception_revenue_army_reference.php',
        'SUMMARY_SERVICE_INVOICES_REFERENCE' => 'summary_service_invoices_reference.php',
        'CANCELLED_BOOKINGS_STANDARD' => 'cancelled_bookings_reference.php',
        'TRANSPORTATION_STANDARD' => 'transportation_reference.php',
        'RETURNING_GUESTS_STANDARD' => 'returning_guests_reference.php',
        'RECEPTION_CASHIER_SHIFT_REFERENCE' => 'reception_cashier_shift_reference.php',
        'DEPOSITS_SUMMARY_REFERENCE' => 'deposits_summary_reference.php',
    ];

    private const NUMBER_MARKER = "/* pms-number-format:legacy-comma */\n";

    public function up(): void
    {
        $this->sync(true);
    }

    public function down(): void
    {
        $this->sync(false);
    }

    private function sync(bool $apply): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::REPORTS as $report => $referenceFile) {
            $reference = require database_path('report_templates/'.$referenceFile);
            $definition = method_exists($reference, 'definition') ? $reference->definition() : null;
            $reflection = new ReflectionClass($reference);
            $oldCss = $definition['css'] ?? $reflection->getMethod('css')->invoke($reference);
            $expectedHtml = $definition['content_html'] ?? $reflection->getMethod('html')->invoke($reference);
            $expectedBlocks = $definition['content_json'] ?? $reflection->getMethod('blocks')->invoke($reference);

            $template = $db->table('templates')->where('report', $report)->first();
            if ($template === null) {
                Log::warning('Report template is absent on the current database.', ['report' => $report, 'database' => $db->getDatabaseName()]);
                continue;
            }

            $expectedCss = $apply ? $oldCss : self::NUMBER_MARKER.$oldCss;
            $expectedOrientation = $apply ? 'landscape' : 'portrait';
            if ($template->css !== $expectedCss
                || strtolower((string) $template->page_orientation) !== $expectedOrientation
                || strtoupper((string) $template->page_size) !== 'A4'
                || json_decode((string) $template->content_json, true) !== $expectedBlocks
                || $template->content_html !== $expectedHtml) {
                Log::warning('Customized report template was left unchanged.', ['report' => $report, 'database' => $db->getDatabaseName()]);
                continue;
            }

            $db->table('templates')->where('id', $template->id)->update([
                'page_orientation' => $apply ? 'portrait' : 'landscape',
                'css' => $apply ? self::NUMBER_MARKER.$oldCss : $oldCss,
                'updated_at' => now(),
            ]);
        }
    }
};
