<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (require database_path('report_templates/report_layout_uat_20261203.php'))->apply('revenue_legend', false);
    }

    public function down(): void
    {
        (require database_path('report_templates/report_layout_uat_20261203.php'))->apply('revenue_legend', true);
    }
};
