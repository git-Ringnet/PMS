<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORT_DATES = [
        'NATIONALITY_STATISTICS' => ['p_from_date', 'p_to_date'],
        'ACCOMMODATION_REGISTER_DK14' => ['p_from_date', 'p_to_date'],
        'ACCOMMODATION_REPORT_DK13' => ['p_from_date', 'p_to_date', 'p_from_compare_date', 'p_to_compare_date'],
        'BOOKING_LOG_BY_TIME' => ['p_start_date', 'p_end_date'],
        'STARLET_ROOM_FORECAST' => ['p_from_date', 'p_to_date'],
    ];

    private const FILTERS = [
        'NATIONALITY_STATISTICS' => [
            'p_national' => [
                ['control' => 'text', 'label' => 'Mã quốc tịch'],
                ['control' => 'select', 'label' => 'Quốc tịch', 'options_source' => 'report-nationalities'],
            ],
            'p_guest_type' => [
                ['control' => 'text'],
                ['control' => 'select', 'options_source' => 'report-guest-types'],
            ],
        ],
        'BOOKING_LOG_BY_TIME' => [
            'p_source_code' => [
                ['control' => 'number', 'label' => 'Mã nguồn khách (ID)', 'default' => 0],
                ['control' => 'select', 'label' => 'Nguồn khách', 'default' => '', 'options_source' => 'report-customer-sources'],
            ],
        ],
        'SERVICE_REVENUE_DETAIL' => [
            'p_services' => [
                ['options_source' => 'hotel-services'],
                ['options_source' => 'revenue-detail-services'],
            ],
            'p_view_free' => [
                ['default' => false],
                ['default' => true],
            ],
        ],
    ];

    private const EXTRA_FIELDS = [
        'rpt_deposits_sale' => ['CreatedDate' => 'string'],
        'rpt_accommodation_register_dk14' => [
            'MaleBirthday' => 'string', 'FemaleBirthday' => 'string', 'IdentityDocument' => 'string',
            'ArrivalStamp' => 'string', 'DepartureStamp' => 'string', 'NotificationContact' => 'string',
            'NotificationRecipient' => 'string', 'RegistrationRemarks' => 'string',
        ],
        'rpt_accommodation_report_dk13' => ['IncreaseCount' => 'integer', 'DecreaseCount' => 'integer', 'Remarks' => 'string'],
        'rpt_starlet_room_forecast' => ['SeriRooms' => 'integer', 'ALOS' => 'number'],
    ];

    public function up(): void
    {
        $this->updateFilters(false);
        $this->updateFields(false);
    }

    public function down(): void
    {
        $this->updateFields(true);
        $this->updateFilters(true);
    }

    private function updateFields(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            foreach (self::EXTRA_FIELDS as $object => $extra) {
                $source = $db->table('report_data_sources')->where('object_name', $object)->lockForUpdate()->first();
                if (! $source || $source->field_schema === null) {
                    continue;
                }

                $fields = json_decode($source->field_schema, true, flags: JSON_THROW_ON_ERROR);
                $updated = $fields;
                foreach ($extra as $name => $type) {
                    $field = ['name' => $name, 'type' => $type, 'nullable' => in_array($name, [
                        'CreatedDate', 'IncreaseCount', 'DecreaseCount', 'MaleBirthday', 'FemaleBirthday',
                    ], true)];
                    if ($rollback) {
                        $updated = array_values(array_filter($updated, static fn ($item) => $item !== $field));
                    } elseif (! in_array($name, array_column($updated, 'name'), true)) {
                        $updated[] = $field;
                    }
                }
                if ($updated !== $fields) {
                    $db->table('report_data_sources')->where('id', $source->id)->update([
                        'field_schema' => json_encode($updated, JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function updateFilters(bool $rollback): void
    {
        [$previous, $replacement] = $rollback ? ['$today', 'current_date'] : ['current_date', '$today'];
        $db = DB::connection();
        $db->transaction(function () use ($db, $previous, $replacement, $rollback): void {
            foreach (array_keys(self::REPORT_DATES + self::FILTERS) as $code) {
                $report = $db->table('report_definitions')->where('code', $code)->lockForUpdate()->first();
                if (! $report || $report->parameter_ui_schema === null) {
                    continue;
                }

                $schema = json_decode($report->parameter_ui_schema, true, flags: JSON_THROW_ON_ERROR);
                $updated = $schema;
                foreach ($updated as &$field) {
                    $name = $field['name'] ?? '';
                    if (in_array($name, self::REPORT_DATES[$code] ?? [], true)
                        && ($field['default'] ?? null) === $previous) {
                        $field['default'] = $replacement;
                    }
                    $filter = self::FILTERS[$code][$name] ?? null;
                    if ($filter !== null) {
                        [$from, $to] = $rollback ? array_reverse($filter) : $filter;
                        if (array_intersect_key($field, $from) == $from) {
                            $field = array_replace(array_diff_key($field, array_diff_key($from, $to)), $to);
                        }
                    }
                }
                unset($field);

                if ($schema !== $updated) {
                    $db->table('report_definitions')->where('id', $report->id)->update([
                        'parameter_ui_schema' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
};
