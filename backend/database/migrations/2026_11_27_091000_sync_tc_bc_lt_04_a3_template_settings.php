<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const REPORTS = [
        'REVENUE_ARMY_REFERENCE' => 'revenue_army_reference.php',
        'REVENUE_BY_DEPARTURE_DATE_REFERENCE' => 'revenue_by_departure_date_reference.php',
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
            $definition = (require database_path('report_templates/'.$referenceFile))->definition();
            $oldCss = substr($definition['css'], strlen(self::NUMBER_MARKER));
            if (! str_starts_with($definition['css'], self::NUMBER_MARKER)) {
                throw new RuntimeException('Expected report number format marker is missing: '.$report);
            }

            $template = $db->table('templates')->where('report', $report)->first();
            if ($template === null) {
                Log::warning('Report template is absent on the current database.', ['report' => $report, 'database' => $db->getDatabaseName()]);
                continue;
            }

            $expectedCss = $apply ? $oldCss : $definition['css'];
            $expectedSize = $apply ? 'A4' : 'A3';
            if ($template->css !== $expectedCss
                || strtoupper((string) $template->page_size) !== $expectedSize
                || $template->page_orientation !== 'landscape'
                || json_decode((string) $template->content_json, true) !== $definition['content_json']
                || $template->content_html !== $definition['content_html']) {
                Log::warning('Customized report template was left unchanged.', ['report' => $report, 'database' => $db->getDatabaseName()]);
                continue;
            }

            $db->table('templates')->where('id', $template->id)->update([
                'page_size' => $apply ? 'A3' : 'A4',
                'css' => $apply ? $definition['css'] : $oldCss,
                'updated_at' => now(),
            ]);
        }
    }
};
