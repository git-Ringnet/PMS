<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stores page size, orientation, and margins on template_versions so rollback
 * restores the complete page configuration instead of losing prior version settings.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'page_size',
        'page_orientation',
        'margin_top',
        'margin_bottom',
        'margin_left',
        'margin_right',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('template_versions')) {
            return;
        }

        Schema::table('template_versions', function (Blueprint $table) {
            if (! Schema::hasColumn('template_versions', 'page_size')) {
                $table->string('page_size', 50)->nullable()->after('parameter_defaults');
            }
            if (! Schema::hasColumn('template_versions', 'page_orientation')) {
                $table->string('page_orientation', 50)->nullable()->after('page_size');
            }
            if (! Schema::hasColumn('template_versions', 'margin_top')) {
                $table->integer('margin_top')->nullable()->after('page_orientation');
            }
            if (! Schema::hasColumn('template_versions', 'margin_bottom')) {
                $table->integer('margin_bottom')->nullable()->after('margin_top');
            }
            if (! Schema::hasColumn('template_versions', 'margin_left')) {
                $table->integer('margin_left')->nullable()->after('margin_bottom');
            }
            if (! Schema::hasColumn('template_versions', 'margin_right')) {
                $table->integer('margin_right')->nullable()->after('margin_left');
            }
        });

        // Backfill existing rows from their parent template only when still NULL.
        if (Schema::hasTable('templates')) {
            $db = DB::connection();
            $templates = $db->table('templates')->get([
                'id',
                'page_size',
                'page_orientation',
                'margin_top',
                'margin_bottom',
                'margin_left',
                'margin_right',
            ]);

            foreach ($templates as $tpl) {
                $db->table('template_versions')
                    ->where('template_id', $tpl->id)
                    ->whereNull('page_size')
                    ->whereNull('page_orientation')
                    ->whereNull('margin_top')
                    ->whereNull('margin_bottom')
                    ->whereNull('margin_left')
                    ->whereNull('margin_right')
                    ->update([
                        'page_size' => $tpl->page_size,
                        'page_orientation' => $tpl->page_orientation,
                        'margin_top' => $tpl->margin_top,
                        'margin_bottom' => $tpl->margin_bottom,
                        'margin_left' => $tpl->margin_left,
                        'margin_right' => $tpl->margin_right,
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('template_versions')) {
            return;
        }

        $drop = array_values(array_filter(
            self::COLUMNS,
            static fn (string $column): bool => Schema::hasColumn('template_versions', $column)
        ));

        if ($drop !== []) {
            Schema::table('template_versions', function (Blueprint $table) use ($drop) {
                $table->dropColumn($drop);
            });
        }
    }
};
