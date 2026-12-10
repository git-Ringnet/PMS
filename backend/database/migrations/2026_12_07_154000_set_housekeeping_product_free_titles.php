<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TITLES = [
        'BREAKAGE_INVOICES_BY_PRODUCT_STANDARD' => 'laundry_product_title',
        'BREAKAGE_INVOICES_BY_PRODUCT_REFERENCE' => 'laundry_product_title',
        'MINIBAR_INVOICES_BY_PRODUCT_STANDARD' => 'minibar_product_title',
        'MINIBAR_INVOICES_BY_PRODUCT_REFERENCE' => 'minibar_product_title',
    ];

    private const CONDITION = 'parameters.p_freeitem';

    public function up(): void
    {
        $this->syncTitles(false);
    }

    public function down(): void
    {
        $this->syncTitles(true);
    }

    private function syncTitles(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $db->transaction(function () use ($db, $rollback): void {
            $templates = $db->table('templates')->whereIn('report', array_keys(self::TITLES))->lockForUpdate()
                ->get(['id', 'report', 'content_json', 'content_html']);
            foreach ($templates as $template) {
                if (! $template->content_json) {
                    continue;
                }
                $design = json_decode($template->content_json, true, flags: JSON_THROW_ON_ERROR);
                $header = $design['header'] ?? [];
                foreach ($header as $index => $title) {
                    if (($title['id'] ?? null) !== self::TITLES[$template->report] || ($title['type'] ?? null) !== 'text') {
                        continue;
                    }

                    $content = $title['content'] ?? '';
                    if (substr_count($content, '</h1>') !== 1) {
                        break;
                    }
                    $sale = array_replace($title, ['visibleWhen' => self::CONDITION, 'visibleWhenMode' => 'falsy']);
                    $free = array_replace($title, [
                        'id' => $title['id'].'_free',
                        'content' => str_replace('</h1>', ' - FREE</h1>', $content),
                        'visibleWhen' => self::CONDITION,
                    ]);
                    unset($free['visibleWhenMode']);
                    $compiled = $this->compileTitle($sale).$this->compileTitle($free);
                    $html = (string) $template->content_html;
                    if ($rollback) {
                        if ($sale !== $title || ($header[$index + 1] ?? null) !== $free || substr_count($html, $compiled) !== 1) {
                            break;
                        }
                        unset($title['visibleWhen'], $title['visibleWhenMode']);
                        array_splice($header, $index, 2, [$title]);
                        $html = str_replace($compiled, $content, $html);
                    } else {
                        if (! empty($title['visibleWhen']) || substr_count($html, $content) !== 1) {
                            break;
                        }
                        array_splice($header, $index, 1, [$sale, $free]);
                        $html = str_replace($content, $compiled, $html);
                    }

                    $design['header'] = $header;
                    $db->table('templates')->where('id', $template->id)->update([
                        'content_json' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'content_html' => $html,
                        'updated_at' => now(),
                    ]);
                    break;
                }
            }
        });
    }

    private function compileTitle(array $block): string
    {
        $id = $block['id'];
        $mode = ($block['visibleWhenMode'] ?? null) === 'falsy' ? ' data-visible-when="falsy"' : '';

        return '<section class="pms-conditional-block" data-condition-id="'.$id.'" data-visible-by="'.$block['visibleWhen'].'"'.$mode.'>'
            .$block['content'].'</section><!--pms-condition-end:'.$id.'-->';
    }
};
