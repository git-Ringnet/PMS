<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->apply(false);
    }

    public function down(): void
    {
        $this->apply(true);
    }

    private function apply(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $procedures = new ReportProcedurePatch;
        $procedures->apply($this->procedureChanges(), $rollback);
        try {
            $db->transaction(function () use ($db, $rollback): void {
                $this->updateCashierTemplate($db, $rollback);
                $this->updateDepositOptions($db, $rollback);
            });
        } catch (Throwable $exception) {
            $procedures->apply($this->procedureChanges(), ! $rollback);
            throw $exception;
        }
    }

    private function procedureChanges(): array
    {
        return [
            'rpt_reception_cashier_shift' => [[
                "'' AS CardId",
                <<<'SQL'
CAST('' AS CHAR) AS CardId,
    CASE WHEN b.id IS NOT NULL THEN CONCAT(COALESCE(NULLIF(v_prefix, ''), 'BK'), b.id) END AS CheckoutBookingCode,
    CASE WHEN br.booking_id = b.id THEN CAST(br.id AS CHAR) END AS CheckoutRoomId
SQL,
            ]],
            'rpt_deposits_summary' => [
                [
                    "CASE WHEN COALESCE(p_option, 1) = 5 THEN 'Đã sử dụng' WHEN p.payment_id IS NULL OR p.payment_id = '' THEN 'Chưa sử dụng' ELSE 'Đã sử dụng' END AS DepositGroup",
                    "CASE WHEN COALESCE(TRIM(p.payment_id), '') IN ('', '0') THEN 'Chưa sử dụng' ELSE 'Đã sử dụng' END AS DepositGroup",
                ],
                [
                    "AND (p.pack2 = 'DPR' OR p.pack4 = 'AP')",
                    <<<'SQL'
AND ('DPR' = p.pack2 OR 'AP' = p.pack4)
      AND (
          COALESCE(p_option, 1) <> 6
          OR (
              COALESCE(TRIM(p.payment_id), '') NOT IN ('', '0')
              AND si.id IS NOT NULL
              AND COALESCE(si.status, 1) NOT IN (3, 4)
              AND COALESCE(si.payment_date, si.invoice_date) >= COALESCE(p_from_date, CURRENT_DATE())
              AND COALESCE(si.payment_date, si.invoice_date) < DATE_ADD(COALESCE(p_to_date, CURRENT_DATE()), INTERVAL 1 DAY)
          )
      )
SQL,
                ],
                [
                    'OR (COALESCE(p_option, 1) = 5 AND (',
                    'OR COALESCE(p_option, 1) = 6 OR (IFNULL(p_option, 1) = 5 AND (',
                ],
            ],
        ];
    }

    private function updateCashierTemplate(Connection $db, bool $rollback): void
    {
        $reference = require database_path('report_templates/reception_cashier_shift_reference.php');
        $templates = $db->table('templates')
            ->where('report', 'RECEPTION_CASHIER_SHIFT_REFERENCE')
            ->lockForUpdate()->get(['id', 'content_json', 'content_html', 'css']);

        foreach ($templates as $template) {
            $design = json_decode($template->content_json ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $css = (string) $template->css;
            $html = (string) $template->content_html;
            foreach ($design['detail'] ?? [] as $index => $block) {
                if (($block['id'] ?? null) !== 'cashier_shift_detail_table') {
                    continue;
                }
                $fields = array_column($block['columns'] ?? [], 'field');
                $companyIndex = array_search('Company', $fields, true);
                $guestIndex = array_search('GuestInfo', $fields, true);
                if ($companyIndex === false || $guestIndex === false
                    || ($rollback ? $companyIndex !== $guestIndex - 1 : $companyIndex !== count($fields) - 1)) {
                    continue;
                }

                $newIndex = $rollback ? count($fields) - 1 : $guestIndex;
                $html = $this->moveCompanyCells($html, $companyIndex, $newIndex, $rollback);
                $company = array_splice($block['columns'], $companyIndex, 1);
                $company[0]['header'] = $rollback ? 'Công ty' : 'Công Ty';
                array_splice($block['columns'], $newIndex, 0, $company);
                $design['detail'][$index] = $block;
            }

            foreach ($design['detail'] ?? [] as $index => $block) {
                if ($rollback && ($block['id'] ?? null) === 'cashier_shift_allocation') {
                    $html = preg_replace('~<section class="cashier-shift-allocation">(.*?)</section>~s', '$1', $html, 1, $count);
                    if ($count === 1) {
                        array_splice($design['detail'], $index, 1, $block['columns'][0]['blocks']);
                    }
                    break;
                }
                $next = $design['detail'][$index + 1] ?? [];
                if (! $rollback && ($block['id'] ?? null) === 'cashier_shift_currency_title'
                    && ($next['id'] ?? null) === 'cashier_shift_currency_table') {
                    $html = preg_replace(
                        '~(<h2 class="cashier-shift-section-title">Bảng Phân Bổ Tiền Tệ</h2>\s*<table\b.*?</table>)~s',
                        '<section class="cashier-shift-allocation">$1</section>',
                        $html, 1, $count
                    );
                    if ($count === 1) {
                        array_splice($design['detail'], $index, 2, [$reference->allocationGroup([$block, $next])]);
                    }
                    break;
                }
            }

            $paginationCss = "\n".$reference->paginationCss();
            if ($rollback) {
                $css = str_replace($paginationCss, '', $css);
            } elseif (! str_contains($css, $paginationCss)) {
                $css .= $paginationCss;
            }
            $db->table('templates')->where('id', $template->id)->update([
                'content_json' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'content_html' => $html,
                'css' => $css,
            ]);
        }
    }

    private function moveCompanyCells(string $html, int $from, int $to, bool $rollback): string
    {
        $updated = preg_replace_callback(
            '~(<section\b[^>]*data-condition-id="cashier_shift_detail_table"[^>]*>)(.*?)(</section>)~s',
            function (array $section) use ($from, $to, $rollback): string {
                $groups = [
                    ['~(<colgroup>)(.*?)(</colgroup>)~s', '~<col\b[^>]*>~', false],
                    ['~(<thead>\s*<tr\b[^>]*>)(.*?)(</tr>)~s', '~<th\b[^>]*>.*?</th>~s', true],
                    ['~(<tr\b[^>]*class="pms-detail-row"[^>]*>)(.*?)(</tr>)~s', '~<td\b[^>]*>.*?</td>~s', false],
                ];
                $body = $section[2];
                foreach ($groups as [$group, $cellPattern, $header]) {
                    $body = preg_replace_callback($group, function (array $matches) use ($cellPattern, $header, $from, $to, $rollback): string {
                        preg_match_all($cellPattern, $matches[2], $cells);
                        if (count($cells[0]) !== 11) {
                            throw new RuntimeException('Unexpected column count in the cashier template.');
                        }
                        $cells = $cells[0];
                        $company = array_splice($cells, $from, 1);
                        if ($header) {
                            $company[0] = $rollback
                                ? str_replace('Công Ty', 'Công ty', $company[0])
                                : str_replace('Công ty', 'Công Ty', $company[0]);
                        }
                        array_splice($cells, $to, 0, $company);

                        return $matches[1].implode('', $cells).$matches[3];
                    }, $body, 1, $count);
                    if ($count !== 1) {
                        throw new RuntimeException('Missing company column markup in the cashier template.');
                    }
                }

                return $section[1].$body.$section[3];
            },
            $html,
            1,
            $count
        );
        if ($updated === null || $count !== 1) {
            throw new RuntimeException('Unable to update the cashier template.');
        }

        return $updated;
    }

    private function updateDepositOptions(Connection $db, bool $rollback): void
    {
        $report = $db->table('report_definitions')->where('code', 'DEPOSITS_SUMMARY')->lockForUpdate()->first();
        if (! $report) {
            return;
        }

        $schema = json_decode($report->parameter_ui_schema, true, flags: JSON_THROW_ON_ERROR);
        $usedDeposit = [
            'label' => 'Cọc đã sử dụng trong kỳ',
            'value' => 6,
            'tooltip' => 'Các khoản cọc đã cấn vào hóa đơn. Lọc theo ngày thanh toán trên hóa đơn bán hàng.',
        ];
        foreach ($schema as &$parameter) {
            if (($parameter['name'] ?? null) !== 'p_option') {
                continue;
            }
            if ($rollback) {
                $parameter['options'] = array_values(array_filter(
                    $parameter['options'], static fn (array $option): bool => $option !== $usedDeposit
                ));
            } elseif (! in_array(6, array_column($parameter['options'], 'value'), false)) {
                $parameter['options'][] = $usedDeposit;
            }
            break;
        }
        unset($parameter);
        $db->table('report_definitions')->where('id', $report->id)->update([
            'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
};
