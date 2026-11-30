<?php

namespace Tests\Unit\Reports;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HousekeepingInvoiceLegacySortTest extends TestCase
{
    public function test_ui_sort_values_follow_the_inverted_sp125_order_for_all_three_reports(): void
    {
        $migration = require database_path('migrations/2026_11_30_162000_align_housekeeping_invoice_sort_direction.php');
        DB::statement('CREATE TABLE test_bills (Ma INTEGER, Date TEXT)');
        DB::statement('CREATE TABLE test_hk (BillServiceId INTEGER, RoomNo TEXT)');
        DB::table('test_bills')->insert([
            ['Ma' => 11, 'Date' => '2026-06-03'],
            ['Ma' => 12, 'Date' => '2026-06-01'],
            ['Ma' => 13, 'Date' => '2026-06-02'],
        ]);
        DB::table('test_hk')->insert([
            ['BillServiceId' => 11, 'RoomNo' => '201'],
            ['BillServiceId' => 12, 'RoomNo' => '101'],
            ['BillServiceId' => 13, 'RoomNo' => '301'],
        ]);
        foreach (['rpt_laundry_invoices', 'rpt_breakage_invoices', 'rpt_minibar_invoices'] as $name) {
            // Execute the actual window ORDER BY expression from the procedure.
            preg_match('/ROW_NUMBER\(\) OVER \(ORDER BY(.*?)\) AS STT/s', $migration->procedureSql($name), $matches);
            $this->assertArrayHasKey(1, $matches);
            foreach (['MA' => [13, 12, 11], 'DATE' => [11, 13, 12], 'ROOM' => [13, 11, 12]] as $field => $descending) {
                foreach (['ASC' => $descending, 'DESC' => array_reverse($descending)] as $direction => $expected) {
                    $order = strtr($matches[1], ['p_order_by' => "'{$field}'", 'p_order_type' => "'{$direction}'"]);
                    $rows = DB::select('SELECT sb.Ma, ROW_NUMBER() OVER (ORDER BY '.$order.') AS STT FROM test_bills sb JOIN test_hk h ON h.BillServiceId = sb.Ma ORDER BY STT');
                    $this->assertSame($expected, array_column($rows, 'Ma'), $name.' '.$field.' '.$direction);
                }
            }
        }
    }

    public function test_repair_refuses_a_procedure_outside_the_assigned_reports(): void
    {
        $migration = require database_path('migrations/2026_11_30_162000_align_housekeeping_invoice_sort_direction.php');
        $this->expectException(\InvalidArgumentException::class);
        $migration->procedureSql('rpt_reception_cashier_shift');
    }
}
