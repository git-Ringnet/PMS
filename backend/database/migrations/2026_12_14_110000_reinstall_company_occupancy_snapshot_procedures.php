<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cài lại Công suất công ty / Chi tiết công suất công ty bản số chụp Sang ngày.
 *
 * Có DB đã chạy đủ các migration bản snapshot nhưng procedure sau đó bị ghi đè lại bằng bản cũ
 * 30/10 (tính ngày quá khứ trực tiếp từ service_bills). Bảng migrations vẫn ghi đã chạy nên
 * migrate không tự sửa. Migration này kiểm tra từng DB: còn bản cũ thì dựng lại bằng chính
 * các migration nguồn theo đúng thứ tự; đã là bản snapshot thì bỏ qua.
 */
return new class extends Migration
{
    private const SNAPSHOT_MARKER = 'night_audit_company_occupancy_snapshots';

    private const PROCEDURES = ['rpt_company_occupancy', 'rpt_company_occupancy_detail'];

    // Thứ tự dựng lại: bản snapshot + sửa ngày hệ thống (cả 2 procedure), sửa số đêm (chi tiết),
    // rồi các patch ngày hôm nay/tương lai 2026_12_10.
    private const SOURCES = [
        '2026_11_26_140000_fix_company_occupancy_system_date_fallback.php',
        '2026_11_26_190000_align_company_occupancy_detail_nights.php',
        '2026_12_10_120000_fix_company_occupancy_snapshot_live_rows.php',
    ];

    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || ! $this->needsReinstall($db)) {
            return;
        }

        foreach (self::SOURCES as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        if ($this->needsReinstall($db)) {
            throw new RuntimeException('Không cài lại được procedure Công suất công ty bản số chụp Sang ngày.');
        }
    }

    public function down(): void
    {
        // Không trả về bản cũ: bản cũ đếm sai FOC, số khách và không dùng số chụp Sang ngày.
    }

    private function needsReinstall($db): bool
    {
        foreach (self::PROCEDURES as $procedure) {
            $exists = $db->selectOne(
                'SELECT COUNT(*) AS c FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = ? AND ROUTINE_NAME = ?',
                ['PROCEDURE', $procedure]
            );
            if ((int) ($exists->c ?? 0) === 0) {
                return true;
            }

            $definition = $db->selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`', [], false);
            if (! str_contains((string) ($definition->{'Create Procedure'} ?? ''), self::SNAPSHOT_MARKER)) {
                return true;
            }
        }

        return false;
    }
};
