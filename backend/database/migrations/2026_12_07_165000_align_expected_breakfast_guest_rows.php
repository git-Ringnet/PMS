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
        $shared = [
            ["\n    LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id",
                "\n    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id"],
            ["\n        LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id",
                "\n        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id"],
            ["OR (d.report_date = COALESCE(brg.actual_arrival_date, br.arrival_date) AND br.arrival_time <= '09:30')",
                "OR (d.report_date = COALESCE(brg.actual_arrival_date, br.arrival_date) AND br.arrival_time <= '00:01')"],
            ["OR (d.report_date = br.arrival_date AND br.arrival_time <= '09:30')",
                "OR (d.report_date = br.arrival_date AND br.arrival_time <= '00:01')"],
            ['LEFT JOIN hotel_settings hs ON 1 = 1', 'LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)'],
        ];
        $detail = [
            <<<'SQL'
    LEFT JOIN nationalities n ON (
                n.asm_code = g.nationality_code
                OR n.nationality_id = g.nationality_code
                OR n.nationality_id2 = g.nationality_code
                OR n.nationality_code = g.nationality_code
            );
SQL,
            <<<'SQL'
    LEFT JOIN nationalities n ON n.id = (
        SELECT candidate.id
        FROM nationalities candidate
        WHERE candidate.asm_code = g.nationality_code
           OR candidate.nationality_id = g.nationality_code
           OR candidate.nationality_id2 = g.nationality_code
           OR candidate.nationality_code = g.nationality_code
        ORDER BY (candidate.nationality_code = g.nationality_code) DESC, candidate.id
        LIMIT 1
    );
SQL,
        ];

        return [
            'rpt_expected_breakfast_1' => $shared,
            'rpt_expected_breakfast_2' => [...$shared, $detail],
        ];
    }
};
