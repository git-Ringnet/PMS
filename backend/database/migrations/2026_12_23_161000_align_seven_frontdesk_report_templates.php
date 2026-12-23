<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BACKUP = 'FO16:611-629:';
    // Only patch the audited stock HTML, designer data and CSS. Never substitute an entire user-edited design.
    private const STOCK = [
        'CHECKED_IN_GUESTS_STANDARD' => '6c00613d4c6eb655912e6e9982819d34d486c89698faf29490b0105876a173ab',
        'CHECKED_OUT_GUESTS_STANDARD' => 'bc02ee6f41804233ad14ea5ac284d491f38916e42e56eb8255c2f79becb9a169',
        'EXPECTED_BREAKFAST_ARMY_SUMMARY' => '261b0b1dcc469ddac6cafc06f4fa557b1b780682d1eeecf95fd30871b7a50d1f',
        'EXPECTED_BREAKFAST_DETAIL' => '7d3d7070b300bcbc649b645747ec31165f11f1a117bb8800c25454a7f73b48b1',
        'EXPECTED_BREAKFAST_DTX_SUMMARY' => '0e652e34e9b105a90f8aeefa82cd38da5998cb123ffcc7d89f231d965bb482cb',
        'TRANSPORTATION_STANDARD' => '0cd2d8606e3faabfa1a161e47a18d3560dbe29e39573f4a02cea69ee27d383a3',
    ];

    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('template_versions')) {
            return;
        }

        $db->transaction(function () use ($db): void {
            foreach ($db->table('templates')->whereIn('report', array_keys(self::STOCK))->lockForUpdate()->get() as $row) {
                if (hash('sha256', str_replace("\r", '', $row->content_html.$row->content_json.$row->css)) !== self::STOCK[$row->report]) {
                    continue;
                }
                $html = $row->content_html;
                $json = $row->content_json;
                $css = $row->css;
                switch ($row->report) {
                    case 'EXPECTED_BREAKFAST_DETAIL':
                        $provider = require database_path('report_templates/expected_breakfast_detail_reference.php');
                        $html = $provider->html();
                        $json = json_encode($provider->blocks(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                        $css = $provider->css();
                        break;
                    case 'EXPECTED_BREAKFAST_ARMY_SUMMARY':
                    case 'EXPECTED_BREAKFAST_DTX_SUMMARY':
                        $html = str_replace('{{row.DateTotalRooms|default:group.count}}', '{{group.count}}', $html);
                        break;
                    case 'TRANSPORTATION_STANDARD':
                        $html = str_replace(
                            ['class="pms-group-custom-row" data-group-level="0"', 'class="total-label"', 'class="total-value"'],
                            ['class="pms-group-custom-row" data-group-level="1"', 'class="total-label" style="text-align:left"', 'class="total-value" style="text-align:left"'],
                            $html
                        );
                        $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                        $blocks['detail'][0]['customRows'][0]['level'] = 1;
                        foreach ([0, 1] as $index) {
                            $blocks['detail'][0]['customRows'][0]['cells'][$index]['align'] = 'left';
                        }
                        $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                        break;
                    default:
                        $html = str_replace('sum.NumOfDays', 'sum.RoomNight', $html);
                        $json = str_replace('sum.NumOfDays', 'sum.RoomNight', $json);
                }
                $db->table('template_versions')->insert([
                    'template_id' => $row->id, 'version' => $row->version,
                    'report_data_source_id' => $row->report_data_source_id, 'parameter_defaults' => $row->parameter_defaults,
                    'content_html' => $row->content_html, 'content_json' => $row->content_json, 'css' => $row->css,
                    'note' => self::BACKUP.hash('sha256', $html.$json.$css), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $db->table('templates')->where('id', $row->id)->update([
                    'content_html' => $html, 'content_json' => $json, 'css' => $css, 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('template_versions')) {
            return;
        }
        $db->transaction(function () use ($db): void {
            foreach ($db->table('template_versions')->where('note', 'like', self::BACKUP.'%')->lockForUpdate()->get() as $saved) {
                $row = $db->table('templates')->where('id', $saved->template_id)->lockForUpdate()->first();
                if (! $row || $saved->note !== self::BACKUP.hash('sha256', $row->content_html.$row->content_json.$row->css)) {
                    throw new RuntimeException('Template has changed since the report migration. Preserve edits before rollback.');
                }
                $db->table('templates')->where('id', $row->id)->update([
                    'content_html' => $saved->content_html, 'content_json' => $saved->content_json,
                    'css' => $saved->css, 'updated_at' => now(),
                ]);
                $db->table('template_versions')->where('id', $saved->id)->delete();
            }
        });
    }
};
