<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Localizes remaining English UI labels in report schemas & templates without altering
 * any submitted values, SP parameters, or business logic:
 *  - #3 DEPARTING_ROOMS: 'Room Rate' -> 'Giá phòng', 'Services Amount' -> 'Tiền dịch vụ'
 *  - #23 RETURNING_GUESTS (tpl #23): 'Guest Name:' -> 'Tên khách:', 'ID/Passport:' -> 'CCCD/Hộ chiếu:', 'Total visit:' -> 'Số lần lưu trú:'
 *  - #25/#26/#27 LAUNDRY/BREAKAGE/MINIBAR_INVOICES: p_view_type labels 'Post'/'Free'/'Correct' -> Vietnamese
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->updateLabels($db, 'DEPARTING_ROOMS', [
            'p_show_room_rate' => 'Giá phòng',
            'p_show_services_amount' => 'Tiền dịch vụ',
        ]);

        foreach (['LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES'] as $code) {
            $this->updateOptionLabels($db, $code, 'p_view_type', [
                'post' => 'Hóa đơn bán',
                'free' => 'Miễn phí',
                'correct' => 'Hủy - Điều chỉnh',
            ]);
        }

        $this->replaceTemplateText($db, 23, [
            'Guest Name:' => 'Tên khách:',
            'ID/Passport:' => 'CCCD/Hộ chiếu:',
            'Total visit:' => 'Số lần lưu trú:',
        ]);
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->updateLabels($db, 'DEPARTING_ROOMS', [
            'p_show_room_rate' => 'Room Rate',
            'p_show_services_amount' => 'Services Amount',
        ]);

        foreach (['LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES'] as $code) {
            $this->updateOptionLabels($db, $code, 'p_view_type', [
                'post' => 'Post',
                'free' => 'Free',
                'correct' => 'Correct',
            ]);
        }

        $this->replaceTemplateText($db, 23, [
            'Tên khách:' => 'Guest Name:',
            'CCCD/Hộ chiếu:' => 'ID/Passport:',
            'Số lần lưu trú:' => 'Total visit:',
        ]);
    }

    private function updateLabels($db, string $code, array $labelMap): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) return;
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        foreach ($ui as &$field) {
            $name = $field['name'] ?? '';
            if (isset($labelMap[$name])) {
                $field['label'] = $labelMap[$name];
            }
        }
        unset($field);
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function updateOptionLabels($db, string $code, string $fieldName, array $map): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) return;
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        foreach ($ui as &$field) {
            if (($field['name'] ?? '') !== $fieldName || empty($field['options'])) continue;
            foreach ($field['options'] as &$opt) {
                $val = (string)($opt['value'] ?? '');
                if (isset($map[$val])) {
                    $opt['label'] = $map[$val];
                }
            }
            unset($opt);
        }
        unset($field);
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function replaceTemplateText($db, int $templateId, array $map): void
    {
        $tpl = $db->table('templates')->where('id', $templateId)->first();
        if (!$tpl) return;
        $html = str_replace(array_keys($map), array_values($map), (string)$tpl->content_html);
        $json = str_replace(array_keys($map), array_values($map), (string)$tpl->content_json);
        $db->table('templates')->where('id', $templateId)->update([
            'content_html' => $html,
            'content_json' => $json,
            'updated_at' => now(),
        ]);
    }
};
