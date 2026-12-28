<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

/**
 * Dòng 648: Báo cáo thống kê mã giá phòng, cột Trẻ em = trẻ em + em bé.
 */
class RoomRateStatisticsChildrenIncludeBabiesTest extends TestCase
{
    public function test_patch_matches_store_once_and_counts_babies(): void
    {
        $dir = dirname(__DIR__, 3).'/database/migrations/';
        $store = file_get_contents($dir.'2026_09_18_140000_create_room_rate_statistics_report.php');
        $migration = require $dir.'2026_12_23_110000_room_rate_statistics_children_include_babies.php';
        $patches = (fn () => $this->patches())->call($migration);

        $this->assertSame(['rpt_room_rate_statistics'], array_keys($patches));
        [[$from, $to]] = $patches['rpt_room_rate_statistics'];
        $this->assertSame(1, substr_count($store, $from));
        $this->assertStringNotContainsString($to, $store);
        $this->assertStringContainsString('COALESCE(pt.babies, 0)', $to);
        $this->assertStringNotContainsString($from, str_replace($from, $to, $store));
    }
}
