<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $patches = [
            'rpt_deposits_summary' => [
                [
                    <<<'SQL'
('DPR' = p.pack2 OR 'AP' = p.pack4)
SQL,
                    <<<'SQL'
(p.pack2 = 'DPR' AND COALESCE(p.pack4, '') <> 'AP')
SQL,
                ],
            ],
            'rpt_inhouse_guests' => [
                [
                    <<<'SQL'
CASE WHEN g.title IN ('Mr.', 'Dr.') THEN 'M' ELSE 'F' END AS Gender
SQL,
                    <<<'SQL'
CASE
            WHEN g.gender = 1 THEN 'M'
            WHEN g.gender = 2 THEN 'F'
            WHEN g.gender IS NULL AND TRIM(TRAILING '.' FROM TRIM(g.title)) IN ('Mr','Boy') THEN 'M'
            WHEN g.gender IS NULL AND TRIM(TRAILING '.' FROM TRIM(g.title)) IN ('Ms','Mrs','Girl') THEN 'F'
            ELSE 'U'
        END AS Gender
SQL,
                ],
            ],
            'rpt_checked_in_guests' => [
                [
                    <<<'SQL'
COALESCE(g.title, '') AS Title,
SQL,
                    <<<'SQL'
g.gender AS StoredGender, IFNULL(g.title, '') AS Title,
SQL,
                ],
                [
                    <<<'SQL'
COALESCE(bc.title, '') AS Title,
SQL,
                    <<<'SQL'
bc.gender AS StoredGender, IFNULL(bc.title, '') AS Title,
SQL,
                ],
                [
                    <<<'SQL'
CASE
            WHEN s.Title IN ('Mr.', 'Dr.') THEN 'M'
            ELSE 'F'
        END AS Gender
SQL,
                    <<<'SQL'
CASE
            WHEN s.StoredGender = 1 THEN 'M'
            WHEN s.StoredGender = 2 THEN 'F'
            WHEN s.StoredGender IS NULL AND TRIM(TRAILING '.' FROM TRIM(s.Title)) IN ('Mr','Boy') THEN 'M'
            WHEN s.StoredGender IS NULL AND TRIM(TRAILING '.' FROM TRIM(s.Title)) IN ('Ms','Mrs','Girl') THEN 'F'
            ELSE 'U'
        END AS Gender
SQL,
                ],
            ],
            'rpt_starlet_room_forecast' => [
                [
                    <<<'SQL'
WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
SQL,
                    <<<'SQL'
WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2, 100)
      AND NOT EXISTS (
          SELECT 1 FROM booking_rooms prior_room
          WHERE prior_room.booking_id = br.booking_id AND prior_room.status = 100
            AND prior_room.deleted_at IS NULL AND prior_room.move_room = br.id
      )
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
SQL,
                ],
                [
                    <<<'SQL'
MAX(COALESCE(rs.is_availability, 1)) AS is_avail
SQL,
                    <<<'SQL'
MAX(CASE WHEN br.is_day_use = 1 AND COALESCE(rnb.is_room_night, 0) = 0 THEN 0
                 ELSE COALESCE(rs.is_availability, 1) END) AS is_avail
SQL,
                ],
                [
                    <<<'SQL'
WHERE d.dt >= v_system_date AND COALESCE(rs.is_availability, 1) = 1
SQL,
                    <<<'SQL'
WHERE d.dt >= v_system_date AND NOT (br.status = 2 AND COALESCE(br.is_day_use, 0) = 1)
      AND COALESCE(rs.is_availability, 1) = 1
SQL,
                ],
            ],
            'rpt_daily_frontdesk' => [
                [
                    <<<'SQL'
`Date`, `DateFormatted`, `SegmentOrder`, `Segment`,
        `CheckinRoom`, `CheckoutRoom`, `InhouseRoom`, `DayUseRoom`,
        `BreakfastGuestNum`, `NoBreakfastGuestNum`, `Notes`, `CustomerFeedback`
SQL,
                    <<<'SQL'
`Date`, `DateFormatted`, `SegmentOrder`, `Segment`,
        CheckinRoom, CheckoutRoom,
        IF(InhouseRoom < 0, NULL, InhouseRoom) AS InhouseRoom,
        IF(InhouseRoom < 0, NULL, DayUseRoom) AS DayUseRoom,
        BreakfastGuestNum, NoBreakfastGuestNum,
        IF(InhouseRoom < 0, 'Thiếu hoặc lệch dữ liệu đêm trước', Notes) AS Notes,
        CustomerFeedback
SQL,
                ],
            ],
        ];

        // SHOW CREATE uses LF even when this file was checked out with CRLF.
        foreach ($patches as $name => $pairs) {
            foreach ($pairs as $index => $pair) {
                $patches[$name][$index] = str_replace("\r\n", "\n", $pair);
            }
        }

        return $patches;
    }
};
