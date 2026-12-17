<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->syncTemplates(false);
    }

    public function down(): void
    {
        $this->syncTemplates(true);
    }

    private function syncTemplates(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $this->updateDepositsSaleAllocation($db, $rollback);
            $this->updateBookingLogTemplate($db, $rollback);
            $this->updateStarletTemplate($db, $rollback);
            $this->updateCancelledPaymentsSignature($db, $rollback);
            $this->updateTotalRevenueTemplate($db, $rollback);
            $this->updateCssTemplates($db, $rollback);
        });
    }

    private function exclusiveTemplate(Connection $db, string $code): ?object
    {
        $template = $db->table('templates')->where('report', $code.'_REFERENCE')->lockForUpdate()->first();
        if (! $template) {
            return null;
        }

        $reports = $db->table('report_definition_template as pivot')
            ->join('report_definitions as report', 'report.id', '=', 'pivot.report_definition_id')
            ->where('pivot.template_id', $template->id)
            ->pluck('report.code')
            ->all();

        return $reports === [$code] ? $template : null;
    }

    private function updateDepositsSaleAllocation(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'DEPOSITS_SALE');
        if (! $template) {
            return;
        }

        $oldHead = <<<'HTML'
      <tr>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 18%; text-align: center; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;">HTTT</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 14%; text-align: center; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;">Mã Thu Ngân</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 12%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Thu Ngân</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 12%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Đặt Cọc</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 18%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Thu Ngân + Đặt Cọc</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 13%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Hoàn Tiền</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 13%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Tổng</th>
      </tr>
HTML;
        $newHead = <<<'HTML'
      <tr>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 24%; text-align: center; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;">HTTT</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 14%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Thu Ngân</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 14%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Đặt Cọc</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 20%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Thu Ngân + Đặt Cọc</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 14%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Hoàn Tiền</th>
        <th style="padding: 6px 8px; font-weight: bold; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1; width: 14%; text-align: right; font-weight: bold; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111111; background-color: #d9deea; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: nowrap;">Tổng</th>
      </tr>
HTML;
        $oldRowLive = <<<'HTML'
<tbody>      <tr class="pms-detail-row" data-source="currency_allocations">
        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; text-align: center; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; font-weight: normal; color: #111111; background-color: #ffffff; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.PaymentMethodName}}</td>
        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; text-align: center; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; font-weight: normal; color: #111111; background-color: #ffffff; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.CashierCode}}</td>
HTML;
        $newRowLive = <<<'HTML'
<tbody>      <tr class="pms-detail-row" data-source="currency_allocations">
        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; text-align: left; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; font-weight: normal; color: #111111; background-color: #ffffff; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.PaymentMethodName}}</td>
HTML;
        $oldRowRef = <<<'HTML'
<tbody>      <tr class="pms-detail-row" data-source="currency_allocations">
        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; text-align: center; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; font-weight: normal; color: #111111; background-color: #ffffff; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;">{{item.PaymentMethodName}}</td>
        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; text-align: center; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; font-weight: normal; color: #111111; background-color: #ffffff; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;">{{item.CashierCode}}</td>
HTML;
        $newRowRef = <<<'HTML'
<tbody>      <tr class="pms-detail-row" data-source="currency_allocations">
        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; text-align: left; vertical-align: middle; font-family: Arial, Helvetica, sans-serif; font-size: 10px; font-weight: normal; color: #111111; background-color: #ffffff; border: 1px solid #aeb5c0; padding-top: 4px; padding-right: 3px; padding-bottom: 4px; padding-left: 3px; line-height: 1.1; overflow-wrap: anywhere; white-space: normal;">{{item.PaymentMethodName}}</td>
HTML;
        $oldFooter = '<tr class="pms-custom-row allocation-total"><td colspan="2" style="padding: 6px 8px; text-align: left; background-color: #d9deea; color: #111111; border-color: #aeb5c0; font-size: 10px; font-weight: bold">Tổng</td>';
        $newFooter = '<tr class="pms-custom-row allocation-total"><td colspan="1" style="padding: 6px 8px; text-align: center; background-color: #d9deea; color: #111111; border-color: #aeb5c0; font-size: 10px; font-weight: bold">Tổng</td>';

        $html = (string) $template->content_html;
        if ($rollback) {
            if (str_contains($html, $newRowLive)) {
                $html = str_replace([$newHead, $newRowLive, $newFooter], [$oldHead, $oldRowLive, $oldFooter], $html);
            } elseif (str_contains($html, $newRowRef)) {
                $html = str_replace([$newHead, $newRowRef, $newFooter], [$oldHead, $oldRowRef, $oldFooter], $html);
            }
        } else {
            if (str_contains($html, $oldRowLive)) {
                $html = str_replace([$oldHead, $oldRowLive, $oldFooter], [$newHead, $newRowLive, $newFooter], $html);
            } elseif (str_contains($html, $oldRowRef)) {
                $html = str_replace([$oldHead, $oldRowRef, $oldFooter], [$newHead, $newRowRef, $newFooter], $html);
            }
        }

        $json = $template->content_json;
        if ($json !== null) {
            $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            foreach ($blocks['detail'] ?? [] as $index => $block) {
                if (($block['id'] ?? null) !== 'deposits_sale_allocation') {
                    continue;
                }
                if ($rollback) {
                    $hasCashier = collect($block['columns'] ?? [])->contains(fn ($c) => ($c['value'] ?? '') === 'item.CashierCode');
                    if (! $hasCashier && count($block['columns'] ?? []) === 6) {
                        $cashierCol = [
                            'header' => 'Mã Thu Ngân',
                            'value' => 'item.CashierCode',
                            'width' => '14%',
                            'align' => 'center',
                            'headerStyle' => $block['columns'][0]['headerStyle'] ?? ['textAlign' => 'center'],
                            'cellStyle' => $block['columns'][0]['cellStyle'] ?? ['textAlign' => 'center'],
                        ];
                        $widths = ['18%', '12%', '12%', '18%', '13%', '13%'];
                        foreach ($block['columns'] as $colIndex => $col) {
                            $block['columns'][$colIndex]['width'] = $widths[$colIndex];
                        }
                        $block['columns'][0]['align'] = 'center';
                        array_splice($block['columns'], 1, 0, [$cashierCol]);
                        $block['customRows'][0]['cells'][0]['colspan'] = 2;
                        $block['customRows'][0]['cells'][0]['align'] = 'left';
                    }
                } else {
                    $filtered = array_values(array_filter(
                        $block['columns'] ?? [],
                        static fn ($col) => ($col['value'] ?? '') !== 'item.CashierCode'
                    ));
                    if (count($filtered) === 6) {
                        $widths = ['24%', '14%', '14%', '20%', '14%', '14%'];
                        foreach ($filtered as $colIndex => $col) {
                            $filtered[$colIndex]['width'] = $widths[$colIndex];
                        }
                        $filtered[0]['align'] = 'left';
                        $block['columns'] = $filtered;
                        $block['customRows'][0]['cells'][0]['colspan'] = 1;
                        $block['customRows'][0]['cells'][0]['align'] = 'center';
                    }
                }
                $blocks['detail'][$index] = $block;
            }
            $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $html,
            'content_json' => $json,
            'updated_at' => now(),
        ]);
    }

    private function updateBookingLogTemplate(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'BOOKING_LOG_BY_TIME');
        if (! $template) {
            return;
        }

        $oldTable = <<<'HTML'
<table class="bklog-table">
  <colgroup>
    <col style="width:3%"><col style="width:6%"><col style="width:7%"><col style="width:5%"><col style="width:8%">
    <col style="width:10%"><col style="width:4%"><col style="width:6%"><col style="width:6%"><col style="width:6%">
    <col style="width:4%"><col style="width:4%"><col style="width:3%"><col style="width:8%"><col style="width:7%">
    <col style="width:7%"><col style="width:6%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Nhân Viên</th>
      <th>Thời Gian Đặt</th>
      <th>Mã ĐP</th>
      <th>Tên Đoàn / Khách</th>
      <th>Công Ty / TA</th>
      <th>Loại</th>
      <th>Trạng Thái</th>
      <th>Ngày Đến</th>
      <th>Ngày Đi</th>
      <th>Phòng/Đêm</th>
      <th>Khách</th>
      <th>Ăn Sáng</th>
      <th>Loại Phòng</th>
      <th>Số Phòng</th>
      <th>Giá BQ (ARR)</th>
      <th>Tổng Tiền Phòng</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.STT}}</td>
      <td class="center" data-pms-value-type="string">{{row.Clerk}}</td>
      <td class="center" data-pms-value-type="string">{{row.ReservationTime}}</td>
      <td class="center" data-pms-value-type="string">{{row.BookingID}}</td>
      <td class="left" data-pms-value-type="string">{{row.GroupName}}</td>
      <td class="left" data-pms-value-type="string">{{row.CompanyName}}</td>
      <td class="center" data-pms-value-type="string">{{row.StatusBooking}}</td>
      <td class="center" data-pms-value-type="string">{{row.Status}}</td>
      <td class="center" data-pms-value-type="string">{{row.ARV}}</td>
      <td class="center" data-pms-value-type="string">{{row.DEPT}}</td>
      <td class="center" data-pms-value-type="string">{{row.Rms}}</td>
      <td class="num" data-pms-value-type="number">{{row.Gst|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Breakfast|number}}</td>
      <td class="left" data-pms-value-type="string">{{row.RoomType}}</td>
      <td class="left" data-pms-value-type="string">{{row.RoomAssigned}}</td>
      <td class="num" data-pms-value-type="number">{{row.ARR|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TLLRev|number}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="11" class="right">Tổng Cộng ({{summary.row_count}} lượt đặt)</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Gst|number}}</td>
      <td colspan="3"></td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.ARR|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TLLRev|number}}</td>
    </tr>
  </tfoot>
</table>
HTML;

        $newTable = <<<'HTML'
<table class="bklog-table">
  <colgroup>
    <col style="width:2.5%"><col style="width:5%"><col style="width:6.5%"><col style="width:4.5%"><col style="width:8%">
    <col style="width:8.5%"><col style="width:3.5%"><col style="width:5.5%"><col style="width:5.5%"><col style="width:5.5%">
    <col style="width:3%"><col style="width:4.5%"><col style="width:3.5%"><col style="width:3%"><col style="width:6.5%">
    <col style="width:5%"><col style="width:6%"><col style="width:6.5%"><col style="width:7.5%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Nhân Viên</th>
      <th>Thời Gian Đặt</th>
      <th>Mã ĐP</th>
      <th>Tên Đoàn / Khách</th>
      <th>Công Ty / TA</th>
      <th>Loại</th>
      <th>Trạng Thái</th>
      <th>Ngày Đến</th>
      <th>Ngày Đi</th>
      <th>Đêm</th>
      <th>Phòng/Đêm</th>
      <th>Khách</th>
      <th>BF</th>
      <th>Loại Phòng</th>
      <th>Số Phòng</th>
      <th>Giá BQ (ARR)</th>
      <th>Tổng Tiền Phòng</th>
      <th>Ghi Chú ĐK</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.STT}}</td>
      <td class="center" data-pms-value-type="string">{{row.Clerk}}</td>
      <td class="center" data-pms-value-type="string">{{row.ReservationTime}}</td>
      <td class="center" data-pms-value-type="string">{{row.BookingID}}</td>
      <td class="left" data-no-translate data-pms-value-type="string">{{row.GroupName}}</td>
      <td class="left" data-no-translate data-pms-value-type="string">{{row.CompanyName}}</td>
      <td class="center" data-pms-value-type="string">{{row.StatusBooking}}</td>
      <td class="center" data-pms-value-type="string">{{row.Status}}</td>
      <td class="center" data-pms-value-type="string">{{row.ARV}}</td>
      <td class="center" data-pms-value-type="string">{{row.DEPT}}</td>
      <td class="num" data-pms-value-type="number">{{row.Night|number}}</td>
      <td class="center" data-pms-value-type="string">{{row.Rms}}</td>
      <td class="num" data-pms-value-type="number">{{row.Gst|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Breakfast|number}}</td>
      <td class="left" data-pms-value-type="string">{{row.RoomType}}</td>
      <td class="left" data-pms-value-type="string">{{row.RoomAssigned}}</td>
      <td class="num" data-pms-value-type="number">{{row.ARR|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TLLRev|number}}</td>
      <td class="left" data-no-translate data-pms-value-type="string">{{row.Note}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="12" class="right">Tổng ({{summary.row_count}})</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Gst|number}}</td>
      <td colspan="4"></td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TLLRev|number}}</td>
      <td></td>
    </tr>
  </tfoot>
</table>
HTML;

        $oldColumns = [
            ['header' => 'STT', 'value' => 'row.STT', 'width' => '3%', 'align' => 'center'],
            ['header' => 'Nhân Viên', 'value' => 'row.Clerk', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Thời Gian Đặt', 'value' => 'row.ReservationTime', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Mã ĐP', 'value' => 'row.BookingID', 'width' => '5%', 'align' => 'center'],
            ['header' => 'Tên Đoàn / Khách', 'value' => 'row.GroupName', 'width' => '8%', 'align' => 'left'],
            ['header' => 'Công Ty / TA', 'value' => 'row.CompanyName', 'width' => '10%', 'align' => 'left'],
            ['header' => 'Loại', 'value' => 'row.StatusBooking', 'width' => '4%', 'align' => 'center'],
            ['header' => 'Trạng Thái', 'value' => 'row.Status', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Ngày Đến', 'value' => 'row.ARV', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DEPT', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Phòng/Đêm', 'value' => 'row.Rms', 'width' => '4%', 'align' => 'center'],
            ['header' => 'Khách', 'value' => 'row.Gst', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Ăn Sáng', 'value' => 'row.Breakfast', 'width' => '3%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '8%', 'align' => 'left'],
            ['header' => 'Số Phòng', 'value' => 'row.RoomAssigned', 'width' => '7%', 'align' => 'left'],
            ['header' => 'Giá BQ (ARR)', 'value' => 'row.ARR', 'width' => '7%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Tổng Tiền Phòng', 'value' => 'row.TLLRev', 'width' => '6%', 'align' => 'right', 'format' => 'number'],
        ];
        $oldCustomRows = [['id' => 'bklog_total', 'scope' => 'table', 'cells' => [
            ['type' => 'text', 'content' => 'Tổng Cộng ({{summary.row_count}} lượt đặt)', 'colspan' => 11, 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Gst', 'format' => 'number'],
            ['type' => 'text', 'content' => '', 'colspan' => 3],
            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.ARR', 'format' => 'number'],
            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TLLRev', 'format' => 'number'],
        ]]];

        $newColumns = [
            ['header' => 'STT', 'value' => 'row.STT', 'width' => '2.5%', 'align' => 'center'],
            ['header' => 'Nhân Viên', 'value' => 'row.Clerk', 'width' => '5%', 'align' => 'center'],
            ['header' => 'Thời Gian Đặt', 'value' => 'row.ReservationTime', 'width' => '6.5%', 'align' => 'center'],
            ['header' => 'Mã ĐP', 'value' => 'row.BookingID', 'width' => '4.5%', 'align' => 'center'],
            ['header' => 'Tên Đoàn / Khách', 'value' => 'row.GroupName', 'width' => '8%', 'align' => 'left'],
            ['header' => 'Công Ty / TA', 'value' => 'row.CompanyName', 'width' => '8.5%', 'align' => 'left'],
            ['header' => 'Loại', 'value' => 'row.StatusBooking', 'width' => '3.5%', 'align' => 'center'],
            ['header' => 'Trạng Thái', 'value' => 'row.Status', 'width' => '5.5%', 'align' => 'center'],
            ['header' => 'Ngày Đến', 'value' => 'row.ARV', 'width' => '5.5%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DEPT', 'width' => '5.5%', 'align' => 'center'],
            ['header' => 'Đêm', 'value' => 'row.Night', 'width' => '3%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Phòng/Đêm', 'value' => 'row.Rms', 'width' => '4.5%', 'align' => 'center'],
            ['header' => 'Khách', 'value' => 'row.Gst', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'BF', 'value' => 'row.Breakfast', 'width' => '3%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '6.5%', 'align' => 'left'],
            ['header' => 'Số Phòng', 'value' => 'row.RoomAssigned', 'width' => '5%', 'align' => 'left'],
            ['header' => 'Giá BQ (ARR)', 'value' => 'row.ARR', 'width' => '6%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Tổng Tiền Phòng', 'value' => 'row.TLLRev', 'width' => '6.5%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Ghi Chú ĐK', 'value' => 'row.Note', 'width' => '7.5%', 'align' => 'left'],
        ];
        $newCustomRows = [['id' => 'bklog_total', 'scope' => 'table', 'cells' => [
            ['type' => 'text', 'content' => 'Tổng ({{summary.row_count}})', 'colspan' => 12, 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Gst', 'format' => 'number'],
            ['type' => 'text', 'content' => '', 'colspan' => 4],
            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TLLRev', 'format' => 'number'],
            ['type' => 'text', 'content' => ''],
        ]]];

        $html = $rollback
            ? str_replace($newTable, $oldTable, (string) $template->content_html)
            : str_replace($oldTable, $newTable, (string) $template->content_html);

        $json = $template->content_json;
        if ($json !== null) {
            $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            if (($blocks['detail'][0]['id'] ?? null) === 'bklog_table') {
                $blocks['detail'][0]['columns'] = $rollback ? $oldColumns : $newColumns;
                $blocks['detail'][0]['customRows'] = $rollback ? $oldCustomRows : $newCustomRows;
                $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
        }

        $appendix = "\n.bklog-table { font-size: 8px; line-height: 1.2; } .bklog-table th, .bklog-table td { padding: 3px 2px; }\n";
        $css = $this->toggleCssAppendix((string) $template->css, $appendix, $rollback);

        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $html,
            'content_json' => $json,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    private function updateStarletTemplate(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'STARLET_ROOM_FORECAST');
        if (! $template) {
            return;
        }

        $oldTable = <<<'HTML'
<table class="starlet-table">
  <colgroup>
    <col style="width:6.5%"><col style="width:4%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:4%">
    <col style="width:4%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:4%"><col style="width:4.5%">
    <col style="width:4.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%">
    <col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%">
    <col style="width:8.5%"><col style="width:7.5%"><col style="width:7%" data-tc-bc-lt-11-starlet="1"><col style="width:4%"><col style="width:4%">
  </colgroup>
  <thead>
    <tr>
      <th>Ngày</th>
      <th>Tổng Phòng</th>
      <th>OOO</th>
      <th>OOS</th>
      <th>Bán Được</th>
      <th>Đã Thuê</th>
      <th>Nội Bộ (HU)</th>
      <th>Miễn Phí</th>
      <th>Có Thu Phí</th>
      <th>Công Suất (%)</th>
      <th>CS Thu Phí (%)</th>
      <th>DEF</th>
      <th>TEN</th>
      <th>ALM</th>
      <th>Đến</th>
      <th>Đi</th>
      <th>Day Use</th>
      <th>No-Show</th>
      <th>Hủy</th>
      <th>Khách</th>
      <th>Doanh Thu Phòng</th>
      <th>Giá BQ (ARR)</th>
      <th data-tc-bc-lt-11-starlet="1">RevPAR</th><th>SERI</th><th>ALOS</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="string">{{row.DateDisplay}}</td>
      <td class="num" data-pms-value-type="number">{{row.TotalRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OutOfOrder|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OutOfService|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.InventoryAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OccRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.HouseUse|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Complimentary|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PaidOcc|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PercentOcc|percent}}</td>
      <td class="num" data-pms-value-type="number">{{row.PercentOccPaid|percent}}</td>
      <td class="num" data-pms-value-type="number">{{row.DefRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TenRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.AlmRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.ArrRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DepRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DayUseRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.NoShowRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.CancelledRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TotalPax|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.RMRev|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.AvgRate|number}}</td>
      <td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet="1">{{row.RevPAR|number}}</td><td class="num" data-pms-value-type="number">{{row.SeriRooms|number}}</td><td class="num" data-pms-value-type="number">{{row.ALOS}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td class="center">Tổng Kỳ</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OutOfOrder|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OutOfService|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.InventoryAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OccRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.HouseUse|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Complimentary|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.PaidOcc|number}}</td>
      <td class="center" data-pms-value-type="string">—</td>
      <td class="center" data-pms-value-type="string">—</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DefRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TenRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.AlmRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.ArrRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DepRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DayUseRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NoShowRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.CancelledRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalPax|number}}</td>
      <td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet="1">{{aggregate.rows.sum.RMRev|number}}</td><td class="center" data-tc-bc-lt-11-starlet-total="1">—</td><td class="center" data-tc-bc-lt-11-starlet-total="1">—</td>
      <td class="center" data-pms-value-type="string">—</td>
      <td class="center" data-pms-value-type="string">—</td>
    </tr>
  </tfoot>
</table>
HTML;

        $newTable = <<<'HTML'
<table class="starlet-table">
  <colgroup>
    <col style="width:6.5%"><col style="width:3.5%"><col style="width:3%"><col style="width:3%"><col style="width:3.5%">
    <col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:4.7%">
    <col style="width:4.2%"><col style="width:3%"><col style="width:3%"><col style="width:3%"><col style="width:3%">
    <col style="width:3%"><col style="width:3%"><col style="width:3%"><col style="width:3%"><col style="width:3.5%">
    <col style="width:8.5%"><col style="width:7.5%"><col style="width:6.6%" data-tc-bc-lt-11-starlet="1"><col style="width:3.5%"><col style="width:4%">
  </colgroup>
  <thead>
    <tr>
      <th>Ngày</th>
      <th>Tổng Phòng</th>
      <th>OOO</th>
      <th>OOS</th>
      <th>Bán Được</th>
      <th>Đã Thuê</th>
      <th>Nội Bộ (HU)</th>
      <th>Miễn Phí</th>
      <th>Có Thu Phí</th>
      <th>Công Suất (%)</th>
      <th>CS Thu Phí (%)</th>
      <th>DEF</th>
      <th>TEN</th>
      <th>ALM</th>
      <th>Đến</th>
      <th>Đi</th>
      <th>Day Use</th>
      <th>No-Show</th>
      <th>Hủy</th>
      <th>Khách</th>
      <th>Doanh Thu Phòng</th>
      <th>Giá BQ (ARR)</th>
      <th data-tc-bc-lt-11-starlet="1">RevPAR</th><th>SERI</th><th>ALOS</th>
    </tr>
    <tr class="starlet-col-numbers">
      <th></th><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th><th>6</th><th>7</th><th>8</th><th>9</th><th>10</th><th>11</th><th>12</th><th>13</th><th>14</th><th>15</th><th>16</th><th>17</th><th>18</th><th>19</th><th>20</th><th>21</th><th>22</th><th>23</th><th>24</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="string">{{row.DateDisplay}}</td>
      <td class="num" data-pms-value-type="number">{{row.TotalRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OutOfOrder|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OutOfService|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.InventoryAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OccRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.HouseUse|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Complimentary|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PaidOcc|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PercentOcc|percent}}</td>
      <td class="num" data-pms-value-type="number">{{row.PercentOccPaid|percent}}</td>
      <td class="num" data-pms-value-type="number">{{row.DefRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TenRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.AlmRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.ArrRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DepRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DayUseRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.NoShowRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.CancelledRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TotalPax|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.RMRev|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.AvgRate|number}}</td>
      <td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet="1">{{row.RevPAR|number}}</td><td class="num" data-pms-value-type="number">{{row.SeriRooms|number}}</td><td class="num" data-pms-value-type="number">{{row.ALOS|number}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td class="center">Tổng</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OutOfOrder|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OutOfService|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.InventoryAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OccRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.HouseUse|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Complimentary|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.PaidOcc|number}}</td>
      <td class="num" data-pms-value-type="number">{{starlet_totals.PercentOcc|percent}}</td>
      <td class="num" data-pms-value-type="number">{{starlet_totals.PercentOccPaid|percent}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DefRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TenRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.AlmRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.ArrRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DepRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DayUseRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NoShowRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.CancelledRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalPax|number}}</td>
      <td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet="1">{{aggregate.rows.sum.RMRev|number}}</td>
      <td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet-total="1">{{starlet_totals.AvgRate|number}}</td>
      <td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet-total="1">{{starlet_totals.RevPAR|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.SeriRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{starlet_totals.ALOS|number}}</td>
    </tr>
  </tfoot>
</table>
<div class="starlet-notes" data-no-translate>
  <div><b>Note:</b></div>
  <div>4. Total Avai Rms = Total Room - OOO</div>
  <div>5. Total Rm OCC = DEF + TEN + SERI + ALM + Day Used + COMP + HU</div>
  <div>9. %OCC = Total Rm OCC / Total Avai Rms</div>
  <div>20. Fcst Rm Rev = Revenue (RM,ER)</div>
  <div>21. Avg Rm Rate (w/o HU) = Revenue RM / (Total Rm OCC - HU)</div>
  <div>22. Rev Par = Fcst Rm Rev / Total Avai Rms</div>
  <div>24. ALOS = Total Rm OCC / PAX</div>
</div>
HTML;

        $html = $rollback
            ? str_replace($newTable, $oldTable, (string) $template->content_html)
            : str_replace($oldTable, $newTable, (string) $template->content_html);

        $json = $template->content_json;
        if ($json !== null) {
            $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $newWidths = ['6.5%', '3.5%', '3%', '3%', '3.5%', '3.5%', '3.5%', '3.5%', '3.5%', '4.7%', '4.2%', '3%', '3%', '3%', '3%', '3%', '3%', '3%', '3%', '3.5%', '8.5%', '7.5%', '6.6%', '3.5%', '4%'];
            $oldWidths = ['6.5%', '4%', '3.5%', '3.5%', '4%', '4%', '3.5%', '3.5%', '4%', '4.5%', '4.5%', '3.5%', '3.5%', '3.5%', '3.5%', '3.5%', '3.5%', '3.5%', '3.5%', '3.5%', '8.5%', '7.5%', '7%', '4%', '4%'];
            if (($blocks['detail'][0]['id'] ?? null) === 'st_table') {
                $widths = $rollback ? $oldWidths : $newWidths;
                foreach ($blocks['detail'][0]['columns'] ?? [] as $colIndex => $col) {
                    if (isset($widths[$colIndex])) {
                        $blocks['detail'][0]['columns'][$colIndex]['width'] = $widths[$colIndex];
                    }
                    if (($col['value'] ?? '') === 'row.ALOS') {
                        if ($rollback) {
                            unset($blocks['detail'][0]['columns'][$colIndex]['format']);
                        } else {
                            $blocks['detail'][0]['columns'][$colIndex]['format'] = 'number';
                        }
                    }
                }
                if (! $rollback && isset($blocks['detail'][0]['customRows'][0]['cells'])) {
                    $blocks['detail'][0]['customRows'][0]['cells'][0]['content'] = 'Tổng';
                    $blocks['detail'][0]['customRows'][0]['cells'][9] = ['type' => 'binding', 'binding' => 'starlet_totals.PercentOcc', 'format' => 'percent', 'align' => 'right'];
                    $blocks['detail'][0]['customRows'][0]['cells'][10] = ['type' => 'binding', 'binding' => 'starlet_totals.PercentOccPaid', 'format' => 'percent', 'align' => 'right'];
                    $blocks['detail'][0]['customRows'][0]['cells'][21] = ['type' => 'binding', 'binding' => 'starlet_totals.AvgRate', 'format' => 'number', 'align' => 'right'];
                    $blocks['detail'][0]['customRows'][0]['cells'][22] = ['type' => 'binding', 'binding' => 'starlet_totals.RevPAR', 'format' => 'number', 'align' => 'right'];
                    $blocks['detail'][0]['customRows'][0]['cells'][23] = ['id' => 'tc_lt_11_seri_total', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.SeriRooms', 'format' => 'number', 'align' => 'right'];
                    $blocks['detail'][0]['customRows'][0]['cells'][24] = ['id' => 'tc_lt_11_alos_total', 'type' => 'binding', 'binding' => 'starlet_totals.ALOS', 'format' => 'number', 'align' => 'right'];
                } elseif ($rollback && isset($blocks['detail'][0]['customRows'][0]['cells'])) {
                    $blocks['detail'][0]['customRows'][0]['cells'][0]['content'] = 'Tổng Kỳ';
                    $blocks['detail'][0]['customRows'][0]['cells'][9] = ['type' => 'text', 'content' => '—', 'align' => 'center'];
                    $blocks['detail'][0]['customRows'][0]['cells'][10] = ['type' => 'text', 'content' => '—', 'align' => 'center'];
                    $blocks['detail'][0]['customRows'][0]['cells'][21] = ['type' => 'text', 'content' => '—', 'align' => 'center'];
                    $blocks['detail'][0]['customRows'][0]['cells'][22] = ['type' => 'text', 'content' => '—', 'align' => 'center'];
                    $blocks['detail'][0]['customRows'][0]['cells'][23] = ['id' => 'tc_lt_11_seri_total', 'type' => 'text', 'content' => '—', 'align' => 'center'];
                    $blocks['detail'][0]['customRows'][0]['cells'][24] = ['id' => 'tc_lt_11_alos_total', 'type' => 'text', 'content' => '—', 'align' => 'center'];
                }
            }
            if ($rollback) {
                $blocks['footer'] = [];
            } else {
                $blocks['footer'] = [[
                    'id' => 'st_notes',
                    'type' => 'text',
                    'content' => '<div class="starlet-notes" data-no-translate><div><b>Note:</b></div><div>4. Total Avai Rms = Total Room - OOO</div><div>5. Total Rm OCC = DEF + TEN + SERI + ALM + Day Used + COMP + HU</div><div>9. %OCC = Total Rm OCC / Total Avai Rms</div><div>20. Fcst Rm Rev = Revenue (RM,ER)</div><div>21. Avg Rm Rate (w/o HU) = Revenue RM / (Total Rm OCC - HU)</div><div>22. Rev Par = Fcst Rm Rev / Total Avai Rms</div><div>24. ALOS = Total Rm OCC / PAX</div></div>',
                ]];
            }
            $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $css = (string) $template->css;
        $legacyFmt = '/* pms-number-format:legacy-comma */';
        $decimalFmt = '/* pms-number-format:en-us-decimal */';
        $css = $rollback ? str_replace($decimalFmt, $legacyFmt, $css) : str_replace($legacyFmt, $decimalFmt, $css);
        $appendix = "\n.starlet-table { font-size: 7.5px; line-height: 1.15; } .starlet-table th, .starlet-table td { padding: 2.5px 1.5px; } .starlet-notes { margin-top: 8px; font-size: 8.5px; line-height: 1.4; page-break-inside: avoid; }\n";
        $css = $this->toggleCssAppendix($css, $appendix, $rollback);

        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $html,
            'content_json' => $json,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    private function updateCancelledPaymentsSignature(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'CANCELLED_INVOICES_PAYMENTS');
        if (! $template) {
            return;
        }

        $oldSig = <<<'HTML'
<div class="signature-grid">
  <div class="sig-col"><b>FOM</b></div>
  <div class="sig-col"><b>ACC</b></div>
  <div class="sig-col"><b>GM</b></div>
</div>
HTML;
        $newSig = <<<'HTML'
<table class="signature-grid" style="width: 100%; border-collapse: collapse; border: none; margin-top: 28px; page-break-inside: avoid;">
  <tbody>
    <tr>
      <td style="width: 33.333%; text-align: center; border: none; font-weight: bold;">FOM</td>
      <td style="width: 33.333%; text-align: center; border: none; font-weight: bold;">ACC</td>
      <td style="width: 33.333%; text-align: center; border: none; font-weight: bold;">GM</td>
    </tr>
  </tbody>
</table>
HTML;
        $html = $rollback
            ? str_replace($newSig, $oldSig, (string) $template->content_html)
            : str_replace($oldSig, $newSig, (string) $template->content_html);

        $json = $template->content_json;
        if ($json !== null) {
            $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $oldJsonSig = '<div class="signature-grid"><div class="sig-col"><b>FOM</b></div><div class="sig-col"><b>ACC</b></div><div class="sig-col"><b>GM</b></div></div>';
            array_walk_recursive($blocks, static function (&$value) use ($oldSig, $oldJsonSig, $newSig, $rollback): void {
                if (! is_string($value)) {
                    return;
                }
                if ($rollback) {
                    $value = str_replace($newSig, $oldJsonSig, $value);
                } else {
                    $value = str_replace([$oldSig, $oldJsonSig], [$newSig, $newSig], $value);
                }
            });
            $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $appendix = "\n/* TC_BC_LT_11_EXPORTS CANCELLED_INVOICES_PAYMENTS */\nbody, body [style*=\"font-family\"] { font-family: Roboto, \"DejaVu Sans\", sans-serif !important; }\ntable.signature-grid { display: table !important; width: 100%; border-collapse: collapse; }\n";
        $css = $this->toggleCssAppendix((string) $template->css, $appendix, $rollback);

        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $html,
            'content_json' => $json,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    private function updateTotalRevenueTemplate(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'TOTAL_REVENUE');
        if (! $template) {
            return;
        }

        $oldCols = '<colgroup><col style="width:6.5%">'.str_repeat('<col style="width:5.15%">', 17).'<col style="width:6.5%"></colgroup>';
        $newCols = '<colgroup><col style="width:6.4%">'.str_repeat('<col style="width:5.1%">', 17).'<col style="width:6.9%"></colgroup>';
        $html = $rollback
            ? str_replace($newCols, $oldCols, (string) $template->content_html)
            : str_replace($oldCols, $newCols, (string) $template->content_html);

        $json = $template->content_json;
        if ($json !== null) {
            $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            array_walk_recursive($blocks, static function (&$value) use ($oldCols, $newCols, $rollback): void {
                if (! is_string($value)) {
                    return;
                }
                $value = $rollback
                    ? str_replace($newCols, $oldCols, $value)
                    : str_replace($oldCols, $newCols, $value);
            });
            $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $appendix = "\n.tr-table { font-size: 7.4px; } .tr-table th, .tr-table td { padding: 2.5px 1.5px; } .tr-summary { page-break-inside: avoid; }\n";
        $css = $this->toggleCssAppendix((string) $template->css, $appendix, $rollback);

        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $html,
            'content_json' => $json,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    private function updateCssTemplates(Connection $db, bool $rollback): void
    {
        $items = [
            'MANAGEMENT_REVENUE_STATISTICS' => [
                'decimal' => true,
                'css' => "\n/* TC_BC_LT_11_EXPORTS MANAGEMENT_REVENUE_STATISTICS */\nbody, body [style*=\"font-family\"] { font-family: Roboto, \"DejaVu Sans\", sans-serif !important; }\n.mgmt-table { font-size: 9.5px; } .mgmt-table th, .mgmt-table td { padding: 3px 4px; }\n",
            ],
            'NATIONALITY_STATISTICS' => [
                'decimal' => false,
                'css' => "\n/* TC_BC_LT_11_EXPORTS NATIONALITY_STATISTICS */\nbody, body [style*=\"font-family\"] { font-family: Roboto, \"DejaVu Sans\", sans-serif !important; }\n.nationality-table { font-size: 8.5px; } .nationality-table th, .nationality-table td { padding: 3px 2px; }\n",
            ],
            'SALES_INVOICES' => [
                'decimal' => false,
                'css' => "\n/* TC_BC_LT_11_EXPORTS SALES_INVOICES */\nbody, body [style*=\"font-family\"] { font-family: Roboto, \"DejaVu Sans\", sans-serif !important; }\n.sales-invoices-table { font-size: 8.5px; } .sales-invoices-table th, .sales-invoices-table td { padding: 2.5px 2px; }\n",
            ],
            'DAILY_FRONTDESK' => [
                'decimal' => false,
                'css' => "\n/* TC_BC_LT_11_EXPORTS DAILY_FRONTDESK */\nbody, body [style*=\"font-family\"] { font-family: Roboto, \"DejaVu Sans\", sans-serif !important; }\n",
            ],
            'ACCOMMODATION_REGISTER_DK14' => [
                'decimal' => false,
                'css' => "\n/* TC_BC_LT_11_EXPORTS ACCOMMODATION_REGISTER_DK14 */\n.dk14-table { font-size: 8.5px; } .dk14-table th, .dk14-table td { padding: 3px 2px; }\n",
            ],
            'SERVICE_REVENUE_DETAIL' => [
                'decimal' => false,
                'css' => "\n/* TC_BC_LT_11_EXPORTS SERVICE_REVENUE_DETAIL */\n.srd-table { font-size: 7.5px; } .srd-table th, .srd-table td { padding: 2.5px 1.5px; } .srd-outlets { page-break-inside: avoid; }\n",
            ],
        ];

        foreach ($items as $code => $config) {
            $template = $this->exclusiveTemplate($db, $code);
            if (! $template) {
                continue;
            }
            $css = (string) $template->css;
            if ($config['decimal']) {
                $legacyFmt = '/* pms-number-format:legacy-comma */';
                $decimalFmt = '/* pms-number-format:en-us-decimal */';
                $css = $rollback ? str_replace($decimalFmt, $legacyFmt, $css) : str_replace($legacyFmt, $decimalFmt, $css);
            }
            $css = $this->toggleCssAppendix($css, $config['css'], $rollback);
            if ($css !== $template->css) {
                $db->table('templates')->where('id', $template->id)->update([
                    'css' => $css,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function toggleCssAppendix(string $css, string $appendix, bool $rollback): string
    {
        if ($rollback) {
            return str_replace($appendix, '', $css);
        }

        return str_contains($css, $appendix) ? $css : $css.$appendix;
    }
};
