<?php

use Illuminate\Support\Facades\DB;

return new class
{
    private const FINGERPRINT_FIELDS = [
        'content_json', 'content_html', 'css', 'page_size', 'page_orientation',
        'margin_top', 'margin_bottom', 'margin_left', 'margin_right',
    ];

    public function apply(string $kind, bool $rollback): void
    {
        $config = json_decode(file_get_contents(__DIR__.'/report_layout_uat_20261203.json'), true, flags: JSON_THROW_ON_ERROR);
        $db = DB::connection();

        $db->transaction(function () use ($db, $config, $kind, $rollback): void {
            foreach ($config['templates'] as $code => $profile) {
                if ($profile['kind'] !== $kind) {
                    continue;
                }

                $suffix = $this->stylesheet($profile, $config['column_widths']);
                $templates = $db->table('templates')->where('report', $code)->lockForUpdate()->get();
                foreach ($templates as $template) {
                    $reports = $db->table('report_definition_template AS pivot')
                        ->join('report_definitions AS report', 'report.id', '=', 'pivot.report_definition_id')
                        ->where('pivot.template_id', $template->id)
                        ->lockForUpdate()
                        ->pluck('report.code')->all();
                    if ($reports !== [$profile['report']]) {
                        continue;
                    }

                    $css = (string) $template->css;
                    $hasSuffix = str_ends_with($css, $suffix);
                    if ($rollback !== $hasSuffix) {
                        continue;
                    }

                    $base = $rollback ? substr($css, 0, -strlen($suffix)) : $css;
                    if (! in_array($this->fingerprint($template, $base), $profile['fingerprints'], true)) {
                        continue;
                    }

                    $db->table('templates')->where('id', $template->id)->update([
                        'css' => $rollback ? $base : $base.$suffix,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function stylesheet(array $profile, array $widthSets): string
    {
        $prefix = "\n\n/* pms: report layout UAT 2026-12-03 */\n";
        if ($profile['kind'] === 'revenue_legend') {
            return $prefix.<<<'CSS'
.tr-legend tbody { display: table-row-group; }
@supports (display: grid) {
    .tr-legend tbody { display: grid; grid-template-columns: repeat(2, auto); column-gap: 18px; }
}
CSS;
        }

        $tables = $profile['tables'];
        $css = $this->rule($tables, 'max-width: 100% !important; min-width: 0 !important; table-layout: fixed !important;');
        $css .= $this->rule($this->selectors($tables, [' > thead > tr > th', ' > tbody > tr > th', ' > tbody > tr > td', ' > tfoot > tr > th', ' > tfoot > tr > td']),
            'box-sizing: border-box; min-width: 0 !important; padding-left: 3px !important; padding-right: 3px !important; white-space: normal !important; word-wrap: break-word; overflow-wrap: anywhere; word-break: normal !important;');
        $css .= $this->rule($this->selectors($tables, [' > thead > tr > th span', ' > tbody > tr > td span', ' > tbody > tr > td a', ' > tfoot > tr > td span']),
            'white-space: inherit !important; overflow-wrap: inherit; word-break: inherit !important;');
        $css .= $this->rule($this->selectors($tables, [' > thead > tr > th']), 'text-align: center !important; vertical-align: middle !important;');

        if (isset($profile['width_set'])) {
            foreach ($widthSets[$profile['width_set']] as $index => $width) {
                $col = $index + 1;
                $css .= $this->rule($this->selectors($profile['width_tables'], [" > colgroup > col:nth-child($col)", " > thead > tr:first-child > th:nth-child($col)"]),
                    "width: {$width}% !important;");
            }
        }

        return $prefix.rtrim($css, "\n");
    }

    private function fingerprint(object $template, string $css): string
    {
        $parts = array_map(
            static fn (string $field) => str_replace("\r\n", "\n", $field === 'css' ? $css : (string) $template->{$field}),
            self::FINGERPRINT_FIELDS,
        );

        return hash('sha256', implode("\0", $parts));
    }

    private function selectors(array $tables, array $suffixes): array
    {
        $selectors = [];
        foreach ($tables as $table) {
            foreach ($suffixes as $suffix) {
                $selectors[] = $table.$suffix;
            }
        }

        return $selectors;
    }

    private function rule(array $selectors, string $declarations): string
    {
        return implode(",\n", $selectors).' { '.$declarations." }\n";
    }
};
