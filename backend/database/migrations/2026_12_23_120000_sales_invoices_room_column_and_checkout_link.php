<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Báo cáo hóa đơn bán hàng (dòng 646, 23/12):
 *  - Cột Phòng: bill của phòng hiện thêm số phòng (GAL41 - R:508); bill của đăng ký giữ C:GAL41.
 *  - Nhấp đúp cột Phòng mở màn hình hóa đơn của đăng ký (bill đăng ký) hoặc của đúng phòng (bill phòng):
 *    store trả thêm CheckoutBookingCode, CheckoutRoomId; ReportDefinitionController gắn liên kết khi hiển thị.
 *  - Bỏ chữ "Số lượng:" ở dòng tổng của ngày.
 */
return new class extends Migration
{
    private const REPORT_CODE = 'SALES_INVOICES';

    public function up(): void
    {
        (new ReportProcedurePatch())->apply($this->procedurePatches(), false);
        $this->patchTemplates(false);
    }

    public function down(): void
    {
        $this->patchTemplates(true);
        (new ReportProcedurePatch())->apply($this->procedurePatches(), true);
    }

    private function procedurePatches(): array
    {
        return [
            'rpt_sales_invoices' => [
                [
                    "            CASE\n"
                    ."                WHEN COALESCE(bh.booking_id, bh.legacy_booking_id) IS NULL THEN COALESCE(bh.room, '')\n"
                    ."                ELSE CONCAT('C:', v_division, COALESCE(bh.booking_id, bh.legacy_booking_id))\n"
                    ."            END AS Room,\n",
                    "            CASE\n"
                    ."                WHEN COALESCE(bh.booking_id, bh.legacy_booking_id, pt.booking_id) IS NULL THEN COALESCE(bh.room, '')\n"
                    ."                WHEN pt.id IS NOT NULL THEN CONCAT(v_division, COALESCE(bh.booking_id, bh.legacy_booking_id, pt.booking_id), ' - R:', COALESCE(NULLIF(pt.room_number, ''), REPLACE(COALESCE(bh.room, ''), 'R:', '')))\n"
                    ."                ELSE CONCAT('C:', v_division, COALESCE(bh.booking_id, bh.legacy_booking_id))\n"
                    ."            END AS Room,\n"
                    ."            CASE\n"
                    ."                WHEN COALESCE(bh.booking_id, bh.legacy_booking_id, pt.booking_id) IS NULL THEN ''\n"
                    ."                ELSE CONCAT(v_division, COALESCE(bh.booking_id, bh.legacy_booking_id, pt.booking_id))\n"
                    ."            END AS CheckoutBookingCode,\n"
                    ."            COALESCE(pt.id, '') AS CheckoutRoomId,\n",
                ],
                [
                    "        COALESCE(VATNo, '') AS VATNo\n    FROM base_invoices\n",
                    "        COALESCE(VATNo, '') AS VATNo,\n        CheckoutBookingCode,\n        CheckoutRoomId\n    FROM base_invoices\n",
                ],
            ],
        ];
    }

    private const SUB_QTY_HTML = "<td colspan=\"3\" style=\"text-align: center;\"></td>\n      <td colspan=\"1\" style=\"text-align: center; font-weight: bold;\">Số lượng:</td>";

    private const SUB_BLANK_HTML = '<td colspan="4" style="text-align: center;"></td>';

    /**
     * Dòng tổng của ngày: bỏ ô "Số lượng:" (ô trống phía trước nhận thêm 1 cột) ở cả HTML lẫn bản thiết kế,
     * để mở trình thiết kế rồi lưu lại vẫn giữ. Mẫu đã bị người dùng chỉnh khác thì giữ nguyên.
     */
    private function patchTemplates(bool $rollback): void
    {
        $templateIds = DB::table('report_definition_template as rdt')
            ->join('report_definitions as rd', 'rd.id', '=', 'rdt.report_definition_id')
            ->where('rd.code', self::REPORT_CODE)
            ->pluck('rdt.template_id');

        foreach (DB::table('templates')->whereIn('id', $templateIds)->get(['id', 'content_html', 'content_json']) as $template) {
            $html = str_replace("\r\n", "\n", (string) $template->content_html);
            [$from, $to] = $rollback ? [self::SUB_BLANK_HTML, self::SUB_QTY_HTML] : [self::SUB_QTY_HTML, self::SUB_BLANK_HTML];
            $updatedHtml = substr_count($html, $from) === 1 && ! str_contains($html, $to) ? str_replace($from, $to, $html) : $html;

            $json = json_decode((string) $template->content_json, true);
            $updatedJson = is_array($json) ? $this->patchDesign($json, $rollback) : null;

            $changes = [];
            if ($updatedHtml !== $html) {
                $changes['content_html'] = $updatedHtml;
            }
            if ($updatedJson !== null && $updatedJson !== $json) {
                $changes['content_json'] = json_encode($updatedJson, JSON_UNESCAPED_UNICODE);
            }
            if ($changes !== []) {
                DB::table('templates')->where('id', $template->id)->update($changes + ['updated_at' => now()]);
            }
        }
    }

    private function patchDesign(array $json, bool $rollback): array
    {
        foreach ($json['detail'] ?? [] as $detailIndex => $detail) {
            foreach ($detail['customRows'] ?? [] as $rowIndex => $row) {
                if (($row['id'] ?? '') !== 'sales_invoices_day_subtotal') {
                    continue;
                }
                $cells = $row['cells'] ?? [];
                $ids = array_column($cells, 'id');
                $blank = array_search('sub_blank', $ids, true);
                $qty = array_search('sub_qty', $ids, true);
                if ($blank === false) {
                    continue;
                }
                if (! $rollback && $qty === $blank + 1 && (int) ($cells[$blank]['colspan'] ?? 1) === 3) {
                    $cells[$blank]['colspan'] = 4;
                    array_splice($cells, $qty, 1);
                } elseif ($rollback && $qty === false && (int) ($cells[$blank]['colspan'] ?? 1) === 4) {
                    $restored = $cells[$blank];
                    $restored['id'] = 'sub_qty';
                    $restored['content'] = 'Số lượng:';
                    $restored['colspan'] = 1;
                    $restored['fontWeight'] = 'bold';
                    $restored['style'] = ($restored['style'] ?? []) + ['fontWeight' => 'bold'];
                    $cells[$blank]['colspan'] = 3;
                    array_splice($cells, $blank + 1, 0, [$restored]);
                }
                $json['detail'][$detailIndex]['customRows'][$rowIndex]['cells'] = $cells;
            }
        }

        return $json;
    }
};
