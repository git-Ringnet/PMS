<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CSS_MARKER = "/* pms-number-format:legacy-comma */\n/* pms-xl-css:015500 */\n";

    private const NUMERIC_FIELDS = [
        'rate', 'roomrate', 'ratetotal', 'standardrate', 'extrabedrate', 'amount', 'totalamount',
        'discountamount', 'netamount', 'paidamount', 'remainingamount', 'maxdebt', 'recreditlimit',
        'total', 'originalrate', 'originalratehdbh', 'servicechargeamount', 'servicechargeamounthdbh',
        'specialtax', 'billspecialtaxbh', 'tax', 'taxamount', 'billtaxbh', 'price', 'amountservices',
        'quantity', 'qty', 'roomnight', 'nightcount', 'numofdays', 'roomcount', 'guestcount',
        'totalguest', 'totalroom', 'adult', 'adults', 'infant', 'babies', 'child', 'children',
        'childrennk', 'childmp', 'childrennobreakfast', 'childkas', 'infantchild', 'totalpax',
        'extrabed', 'extrabedquantity', 'extrabedtotal', 'days', 'earlycheckoutdays', 'socanceldate',
        'roomquantity', 'roomtypepercent', 'percentoccupancy', 'percentoccupancy1', 'occupancyrate',
        'revpar', 'avgrate', 'avgrate2', 'averagerate', 'averagerateoriginal', 'actualadr', 'rackadr',
        'roomavible', 'deprooms', 'depadult', 'arrrooms', 'arradult', 'occrooms', 'occadult',
        'houseuse', 'focall', 'foc', 'hu', 'roomsales', 'rm', 'rmday', 'eb', 'er', 'revenue',
        'roomrevenue', 'fbrevenue', 'otherrevenue', 'totalrevenue', 'breakfastadultamount',
        'breakfastchildamount', 'breakfastchildextraamount', 'breakfasttotalamount',
        'breakfastsplitdown', 'breakfastcharge', 'roomcharge', 'extraperson', 'extraroomcharge',
        'tour', 'transportation', 'miscel', 'minibar', 'laundry', 'broken', 'food_res',
        'beverage_res', 'other_res', 'cash', 'card', 'voucher', 'city', 'dpcash', 'dpcard',
        'credit', 'transfer', 'banktransfer', 'deposit', 'balance', 'stt', 'nights', 'guests',
        'arr_rooms', 'arr_guests', 'dep_rooms', 'dep_guests', 'occ_rooms', 'occ_guests',
        'occupancy_rate', 'percentage', 'noofnight', 'noofroom', 'guestnight', 'malecount',
        'femalecount', 'othercount', 'nationalityguestcount', 'nationalityroomcount',
        'nationalitypercent', 'nationalitymalecount', 'nationalityfemalecount',
        'nationalityothercount', 'datetotaladults', 'datetotalchildren', 'datetotalchildrennk',
        'datetotalpax', 'datetotalbreakfastadultamount', 'datetotalbreakfastchildamount',
        'datetotalbreakfastchildextraamount', 'datetotalbreakfasttotalamount', 'datetotalrooms',
        'reporttotaladults', 'reporttotalchildren', 'reporttotalchildrennk', 'reporttotalpax',
        'reporttotalbreakfastadultamount', 'reporttotalbreakfastchildamount',
        'reporttotalbreakfastchildextraamount', 'reporttotalbreakfasttotalamount',
        'reporttotalamount', 'reportdiscountamount', 'reportnetamount',
    ];

    public function up(): void
    {
        $this->runMigration(false);
    }

    public function down(): void
    {
        $this->runMigration(true);
    }

    private function runMigration(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $templates = $db->table('templates')->orderBy('id')->lockForUpdate()->get();
            foreach ($templates as $tpl) {
                $html = (string) ($tpl->content_html ?? '');
                $css = (string) ($tpl->css ?? '');

                if ($rollback) {
                    if (str_starts_with($css, self::CSS_MARKER)) {
                        $css = substr($css, strlen(self::CSS_MARKER));
                    }
                    $html = preg_replace('/ data-pms-value-type="(?:number|string)" data-pms-xl-mig="015500"/i', '', $html);
                } else {
                    if (! str_contains($css.$html, 'pms-number-format:legacy-comma')) {
                        $css = self::CSS_MARKER.$css;
                    }
                    $html = preg_replace_callback('/<td([^>]*)>(.*?)<\/td>/is', function (array $m): string {
                        $attrs = $m[1];
                        $inner = $m[2];
                        if (stripos($attrs, 'data-pms-value-type') !== false || ! str_contains($inner, '{{')) {
                            return $m[0];
                        }
                        $type = $this->classifyCell($inner);
                        if ($type === null) {
                            return $m[0];
                        }
                        return '<td'.$attrs.' data-pms-value-type="'.$type.'" data-pms-xl-mig="015500">'.$inner.'</td>';
                    }, $html);
                }

                if ($html !== (string) ($tpl->content_html ?? '') || $css !== (string) ($tpl->css ?? '')) {
                    $db->table('templates')->where('id', $tpl->id)->update([
                        'content_html' => $html,
                        'css' => $css,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function classifyCell(string $inner): ?string
    {
        $plain = trim(strip_tags(html_entity_decode($inner, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($plain === '') {
            return null;
        }
        if (str_contains($plain, '/') || str_contains($plain, '~') || str_contains($plain, ':') || str_contains($plain, '%')) {
            if (preg_match('/\{\{[^}]+\|percent\}\}/i', $inner)) {
                return 'number';
            }
            if (preg_match('/^\s*\{\{[^}]+\}\}\s*%?\s*$/', $plain) && ! str_contains($plain, '/')) {
                return 'number';
            }
            return 'string';
        }
        if (! preg_match_all('/\{\{([^}]+)\}\}/', $inner, $matches)) {
            return null;
        }
        if (count($matches[1]) !== 1 || trim($plain) !== $matches[0][0]) {
            if (preg_match('/^Tổng.*\{\{[^}]+\}\}/u', $plain) && count($matches[1]) === 1) {
                return 'string';
            }
            return 'string';
        }

        $expr = trim($matches[1][0]);
        if (str_ends_with($expr, '|number') || str_ends_with($expr, '|percent')) {
            return 'number';
        }
        if (preg_match('/^(?:aggregate|totals|group\.(?:sum|distinct|distinct_count|count)|summary\.row_count|room_type_summary_total|revenue\.sum)/i', $expr)) {
            return 'number';
        }
        $base = explode('|', $expr)[0];
        $parts = explode('.', $base);
        $field = strtolower(end($parts));

        if (in_array($field, self::NUMERIC_FIELDS, true)) {
            return 'number';
        }

        return 'string';
    }
};
