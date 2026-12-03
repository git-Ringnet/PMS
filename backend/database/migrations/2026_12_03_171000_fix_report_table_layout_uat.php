<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (require database_path('report_templates/report_layout_uat_20261203.php'))->apply('tables', false);
    }

    public function down(): void
    {
        (require database_path('report_templates/report_layout_uat_20261203.php'))->apply('tables', true);
    }
};
