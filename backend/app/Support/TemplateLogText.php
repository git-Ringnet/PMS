<?php

namespace App\Support;

use App\Models\Template;
use App\Services\ActivityLogService;

/**
 * Task 606: lịch sử thao tác của màn "Mẫu in & Chứng từ" ghi rõ thao tác, tên mẫu, nhóm và phiên bản,
 * thay cho mô tả tự sinh theo tên bảng ("Cập nhật Mẫu in & Chứng từ TemplateVersion :").
 */
class TemplateLogText
{
    private const SCREEN = 'Mẫu in & Chứng từ';

    /** Trường thiết kế → nhãn; nội dung dài nên chỉ ghi là có thay đổi. */
    private const CONTENT_FIELDS = ['content_json', 'content_html', 'css'];

    private const FIELDS = [
        'name' => 'Tên mẫu',
        'group' => 'Nhóm',
        'report' => 'Báo cáo',
        'page_size' => 'Khổ giấy',
        'page_orientation' => 'Hướng giấy',
        'margin_top' => 'Lề trên',
        'margin_bottom' => 'Lề dưới',
        'margin_left' => 'Lề trái',
        'margin_right' => 'Lề phải',
    ];

    public static function record(string $action, string $description, Template|\App\Models\PrintTemplateSlot $target): void
    {
        ActivityLogService::record($action, $description, [
            'force_screen' => self::SCREEN,
            'module' => 'config',
            'target_type' => class_basename($target),
            'target_id' => $target->getKey(),
            'target_label' => $target->name,
        ]);
    }

    public static function name(Template $template): string
    {
        return "{$template->name} - Nhóm: {$template->group}";
    }

    /** Danh sách thay đổi giữa bản trước và sau khi lưu; rỗng nghĩa là không đổi gì. */
    public static function changes(Template $before, Template $after): array
    {
        $changes = [];
        foreach (self::FIELDS as $field => $label) {
            $old = (string) $before->{$field};
            $new = (string) $after->{$field};
            if ($old !== $new) {
                $changes[] = "{$label}: " . ($old !== '' ? $old : '(trống)') . ' -> ' . ($new !== '' ? $new : '(trống)');
            }
        }
        foreach (self::CONTENT_FIELDS as $field) {
            if (json_encode($before->{$field}) !== json_encode($after->{$field})) {
                $changes[] = 'Nội dung thiết kế';
                break;
            }
        }
        if ((string) $before->report_data_source_id !== (string) $after->report_data_source_id
            || json_encode($before->parameter_defaults ?: []) !== json_encode($after->parameter_defaults ?: [])) {
            $changes[] = 'Nguồn dữ liệu / tham số';
        }

        return $changes;
    }
}
