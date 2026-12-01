<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const REPORTS = [
        'REVENUE_BY_DEPARTURE_DATE_REFERENCE' => 'revenue_by_departure_date_reference.php',
        'RECEPTION_REVENUE_ARMY_REFERENCE' => 'reception_revenue_army_reference.php',
        'SUMMARY_SERVICE_INVOICES_REFERENCE' => 'summary_service_invoices_reference.php',
        'RECEPTION_CASHIER_SHIFT_REFERENCE' => 'reception_cashier_shift_reference.php',
        'DEPOSITS_SUMMARY_REFERENCE' => 'deposits_summary_reference.php',
    ];

    private const NUMBER_ATTRIBUTE = ' data-pms-value-type="number"';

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

        foreach (self::REPORTS as $report => $file) {
            $definition = (require database_path('report_templates/'.$file))->definition();
            $portrait = in_array($report, [
                'RECEPTION_REVENUE_ARMY_REFERENCE',
                'SUMMARY_SERVICE_INVOICES_REFERENCE',
                'RECEPTION_CASHIER_SHIFT_REFERENCE',
                'DEPOSITS_SUMMARY_REFERENCE',
            ], true);
            $expectedCss = $portrait ? "/* pms-number-format:legacy-comma */\n".$definition['css'] : $definition['css'];
            $expectedOrientation = $portrait ? 'portrait' : $definition['page_orientation'];
            $newHtml = $definition['content_html'];
            $oldHtml = str_replace(self::NUMBER_ATTRIBUTE, '', $newHtml);
            if ($oldHtml === $newHtml) {
                throw new RuntimeException('Numeric cell markers are missing from report reference: '.$report);
            }

            $template = $db->table('templates')->where('report', $report)->first();
            if ($template === null) {
                Log::warning('Report template is absent on the current database.', ['report' => $report]);
                continue;
            }
            if ($template->content_html === ($apply ? $newHtml : $oldHtml)) {
                continue;
            }
            if ($template->content_html !== ($apply ? $oldHtml : $newHtml)
                || json_decode((string) $template->content_json, true) !== $definition['content_json']
                || $template->css !== $expectedCss
                || strtoupper((string) $template->page_size) !== strtoupper((string) $definition['page_size'])
                || strtolower((string) $template->page_orientation) !== strtolower((string) $expectedOrientation)) {
                Log::warning('Customized report template was left unchanged.', ['report' => $report, 'database' => $db->getDatabaseName()]);
                continue;
            }

            $db->table('templates')->where('id', $template->id)->update([
                'content_html' => $apply ? $newHtml : $oldHtml,
                'updated_at' => now(),
            ]);
        }
    }
};
