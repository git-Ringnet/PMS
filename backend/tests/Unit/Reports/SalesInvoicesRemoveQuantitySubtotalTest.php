<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

/**
 * Dòng 646: Báo cáo hóa đơn bán hàng bỏ ô "Số lượng:" ở dòng tổng ngày (cả bản thiết kế), rollback trả lại như cũ.
 */
class SalesInvoicesRemoveQuantitySubtotalTest extends TestCase
{
    private function migration(): object
    {
        return require dirname(__DIR__, 3).'/database/migrations/2026_12_23_120000_sales_invoices_room_column_and_checkout_link.php';
    }

    private function design(): array
    {
        return ['detail' => [[
            'customRows' => [[
                'id' => 'sales_invoices_day_subtotal',
                'cells' => [
                    ['id' => 'sub_label', 'content' => 'Tổng ngày', 'colspan' => 2],
                    ['id' => 'sub_blank', 'content' => '', 'colspan' => 3, 'style' => ['textAlign' => 'center']],
                    ['id' => 'sub_qty', 'content' => 'Số lượng:', 'colspan' => 1, 'fontWeight' => 'bold', 'style' => ['textAlign' => 'center', 'fontWeight' => 'bold']],
                    ['id' => 'sub_total', 'content' => '{{group.sum.Amount}}', 'colspan' => 1],
                ],
            ]],
        ]]];
    }

    public function test_design_drops_quantity_cell_and_rollback_restores_it(): void
    {
        $migration = $this->migration();
        $patch = fn (array $json, bool $rollback) => (fn () => $this->patchDesign($json, $rollback))->call($migration);

        $original = $this->design();
        $patched = $patch($original, false);
        $cells = $patched['detail'][0]['customRows'][0]['cells'];

        $this->assertSame(['sub_label', 'sub_blank', 'sub_total'], array_column($cells, 'id'));
        $this->assertSame(4, $cells[1]['colspan']);
        $this->assertSame($patched, $patch($patched, false), 'Chạy lại không đổi gì');

        $restored = $patch($patched, true);
        $this->assertSame(array_column($original['detail'][0]['customRows'][0]['cells'], 'id'), array_column($restored['detail'][0]['customRows'][0]['cells'], 'id'));
        $this->assertSame(3, $restored['detail'][0]['customRows'][0]['cells'][1]['colspan']);
        $this->assertSame('Số lượng:', $restored['detail'][0]['customRows'][0]['cells'][2]['content']);
    }
}
