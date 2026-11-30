<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NUMBER_MARKER = "/* pms-number-format:legacy-comma */\n";

    private const FULL_SYNC_REFERENCES = [
        'CANCELLED_BOOKINGS_STANDARD' => 'cancelled_bookings_reference.php',
        'CANCELLED_ROOMS_STANDARD' => 'cancelled_rooms_reference.php',
        'TRANSPORTATION_STANDARD' => 'transportation_reference.php',
        'RETURNING_GUESTS_STANDARD' => 'returning_guests_reference.php',
        'VIP_GUESTS_STANDARD' => 'vip_guests_reference.php',
        'SALESPERSON_REVENUE_SUMMARY_REFERENCE' => 'salesperson_revenue_summary_reference.php',
        'RECEPTION_CASHIER_SHIFT_REFERENCE' => 'reception_cashier_shift_reference.php',
        'RECEPTION_REVENUE_ARMY_REFERENCE' => 'reception_revenue_army_reference.php',
        'SUMMARY_SERVICE_INVOICES_REFERENCE' => 'summary_service_invoices_reference.php',
        'DEPOSITS_SUMMARY_REFERENCE' => 'deposits_summary_reference.php',
    ];

    private const PORTRAIT_OVERRIDES = [
        'RECEPTION_REVENUE_ARMY_REFERENCE',
        'SUMMARY_SERVICE_INVOICES_REFERENCE',
        'RECEPTION_CASHIER_SHIFT_REFERENCE',
        'DEPOSITS_SUMMARY_REFERENCE',
        'CANCELLED_BOOKINGS_STANDARD',
        'CANCELLED_ROOMS_STANDARD',
        'TRANSPORTATION_STANDARD',
        'RETURNING_GUESTS_STANDARD',
    ];

    private const NUMERIC_ONLY_TEMPLATES = [
        'DAILY_SUMMARY_REFERENCE',
        'DAILY_SUMMARY',
        'TWO_PERIOD_REVENUE_REFERENCE',
        'TWO_PERIOD_REVENUE',
        'SALESPERSON_REVENUE_DETAIL_REFERENCE',
        'UNPAID_SERVICE_BILLS_REFERENCE',
        'UNPAID_SERVICE_BILLS',
        'EXPECTED_ROOM_REVENUE_NIGHT_AUDIT_REFERENCE',
        'EXPECTED_ROOM_REVENUE_REFERENCE',
        'DEPOSITS_SALE_REFERENCE',
        'DEPOSITS_SALE',
        'ROOM_RATE_STATISTICS_REFERENCE',
        'INHOUSE_GUESTS_STANDARD',
    ];

    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::FULL_SYNC_REFERENCES as $report => $file) {
            $path = database_path('report_templates/'.$file);
            if (! file_exists($path)) {
                continue;
            }
            $ref = require $path;
            $def = method_exists($ref, 'definition') ? $ref->definition() : null;
            $rc = new ReflectionClass($ref);
            $css = (string) ($def['css'] ?? ($rc->hasMethod('css') ? $rc->getMethod('css')->invoke($ref) : ''));
            if (! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = self::NUMBER_MARKER.$css;
            }
            $html = (string) ($def['content_html'] ?? ($rc->hasMethod('html') ? $rc->getMethod('html')->invoke($ref) : ''));
            $blocks = $def['content_json'] ?? null;
            if ($blocks === null && $rc->hasMethod('blocks')) {
                $blocks = $rc->getMethod('blocks')->invoke($ref);
            }
            $size = (string) ($def['page_size'] ?? ($rc->hasMethod('pageSize') ? $rc->getMethod('pageSize')->invoke($ref) : 'A4'));
            $ori = in_array($report, self::PORTRAIT_OVERRIDES, true)
                ? 'portrait'
                : (string) ($def['page_orientation'] ?? ($rc->hasMethod('pageOrientation') ? $rc->getMethod('pageOrientation')->invoke($ref) : 'landscape'));

            $payload = [
                'page_size' => $size,
                'page_orientation' => $ori,
                'css' => $css,
                'content_html' => $html,
                'updated_at' => now(),
            ];
            if ($blocks !== null) {
                $payload['content_json'] = json_encode($blocks, JSON_UNESCAPED_UNICODE);
            }
            $db->table('templates')->where('report', $report)->update($payload);
        }

        $templates = $db->table('templates')->whereIn('report', self::NUMERIC_ONLY_TEMPLATES)->get();
        $templates = $db->table('templates')->whereIn('report', array_merge(array_keys(self::FULL_SYNC_REFERENCES), self::NUMERIC_ONLY_TEMPLATES))->get();
        foreach ($templates as $tpl) {
            $css = (string) ($tpl->css ?? '');
            if (! str_contains($css, 'pms-number-format:legacy-comma')) {
            $html = (string) ($tpl->content_html ?? '');
            $newCss = str_contains($css, 'pms-number-format:legacy-comma') ? $css : self::NUMBER_MARKER.$css;
            $newHtml = preg_replace_callback('/<td([^>]*)>(\s*\{\{[^}]*\|number\}\}\s*)<\/td>/i', static function (array $m): string {
                if (str_contains($m[1], 'data-pms-value-type')) {
                    return $m[0];
                }
                return '<td'.$m[1].' data-pms-value-type="number">'.$m[2].'</td>';
            }, $html) ?? $html;

            if ($newCss !== $css || $newHtml !== $html) {
                $db->table('templates')->where('id', $tpl->id)->update([
                    'css' => self::NUMBER_MARKER.$css,
                    'css' => $newCss,
                    'content_html' => $newHtml,
                    'updated_at' => now(),
                ]);
            }
        }

        $this->addUiCheckbox($db, 'RECEPTION_CASHIER_SHIFT', 'p_show_company', 'Hiển thị công ty', 0);
        $this->addUiCheckbox($db, 'DEPOSITS_SALE', 'p_show_company', 'Hiển thị công ty', 0);
        $this->addUiCheckbox($db, 'TWO_PERIOD_REVENUE', 'p_group_by_date', 'Nhóm theo ngày', 0);
    }

    public function down(): void
    {
        // Idempotent forward-fix migration.
    }

    private function addUiCheckbox($db, string $code, string $name, string $label, int $default): void
    {
        $def = $db->table('report_definitions')->where('code', $code)->first();
        if (! $def) {
            return;
        }
        $ui = json_decode((string) $def->parameter_ui_schema, true) ?: [];
        if (! in_array($name, array_column($ui, 'name'), true)) {
            $ui[] = ['name' => $name, 'label' => $label, 'control' => 'checkbox', 'default' => $default];
            $db->table('report_definitions')->where('id', $def->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
