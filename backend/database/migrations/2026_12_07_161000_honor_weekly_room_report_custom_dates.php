<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patch(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patch(), true);
    }

    private function patch(): array
    {
        return ['rpt_weekly_room_report' => [[
            <<<'SQL'
    SET v_start_date = DATE_SUB(
        COALESCE(p_from_date, CURRENT_DATE()),
        INTERVAL WEEKDAY(COALESCE(p_from_date, CURRENT_DATE())) DAY
    );
    SET v_end_date = DATE_ADD(v_start_date, INTERVAL 6 DAY);
SQL,
            <<<'SQL'
    IF p_from_date IS NOT NULL AND p_to_date IS NOT NULL THEN
        IF p_from_date > p_to_date THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ngày bắt đầu phải trước hoặc bằng ngày kết thúc';
        END IF;
        SET v_start_date = p_from_date;
        SET v_end_date = p_to_date;
    ELSE
        SET v_start_date = DATE_SUB(
            COALESCE(p_from_date, CURRENT_DATE()),
            INTERVAL WEEKDAY(COALESCE(p_from_date, CURRENT_DATE())) DAY
        );
        SET v_end_date = DATE_ADD(v_start_date, INTERVAL 6 DAY);
    END IF;
SQL,
        ]]];
    }
};
