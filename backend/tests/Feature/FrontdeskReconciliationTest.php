<?php

namespace Tests\Feature;

use App\Models\ReportDefinition;
use App\Models\User;
use App\Services\Reports\ReportPermissionService;
use App\Services\RoomManagementReportService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class FrontdeskReconciliationTest extends TestCase
{
    public function test_guest_lists_count_nights_once_for_a_shared_room(): void
    {
        foreach (['checked_in_guests', 'checked_out_guests'] as $name) {
            $template = require database_path("report_templates/{$name}_reference.php");
            $common = [
                'ArrivalDateGroup' => '30/08/2026', 'DepartureDateGroup' => '31/08/2026',
                'RentalRoomId' => 'R101', 'BookingGroupKey' => 'BK101', 'NumOfDays' => 2,
            ];
            $html = app(\App\Services\TemplateRendererService::class)->render($template->html(), '', [
                'parameters' => ['p_show_booking' => true],
                'rows' => [
                    $common + ['RoomNight' => 2, 'GuestName' => 'QA1'],
                    $common + ['RoomNight' => 0, 'GuestName' => 'QA2'],
                ],
            ]);
            $this->assertMatchesRegularExpression('/Tổng cộng:.*?Tổng số đêm\s*2/u', preg_replace('/\s+/u', ' ', strip_tags($html)));
            $this->assertStringContainsString('aggregate.rows.sum.RoomNight', json_encode($template->contentJson()));
        }
    }

    public function test_transfer_keeps_original_arrival_and_final_departure(): void
    {
        config(['database.connections.movements' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::setDefaultConnection('movements');
        DB::statement('CREATE TABLE bookings (id int, registration_status_id int, deleted_at text)');
        DB::statement('CREATE TABLE registration_statuses (id int, booking_status_id int, is_availability int)');
        DB::statement('CREATE TABLE booking_rooms (id text, booking_id int, room_number text, status int,
            arrival_date text, departure_date text, CheckoutDate text, move_room text, adults int,
            is_day_use int, ActutalNumOfDays int, NumOfDays int, deleted_at text)');
        DB::statement('INSERT INTO bookings VALUES (1, 1, NULL), (2, 1, NULL)');
        DB::statement("INSERT INTO booking_rooms
            (id,booking_id,room_number,status,arrival_date,departure_date,move_room,adults) VALUES
            ('a',1,'111',100,'2026-08-29','2026-08-30','b',2),
            ('b',1,'112',100,'2026-08-30','2026-08-30','c',2),
            ('c',1,'113',2,'2026-08-30','2026-08-31',NULL,2),
            ('d',2,'111',1,'2026-08-30','2026-08-31',NULL,1)");

        $empty = array_fill_keys(['arrival_room', 'arrival_guest', 'day_use', 'departure_room',
            'departure_guest', 'back_to_back', 'early_departure'], 0);
        $days = array_fill_keys(['2026-08-29', '2026-08-30', '2026-08-31'], $empty);
        $service = app(RoomManagementReportService::class);
        (new ReflectionMethod($service, 'fillMovements'))->invokeArgs($service, [
            &$days, Carbon::parse('2026-08-29'), Carbon::parse('2026-08-31'),
        ]);

        $this->assertSame([1, 1, 0], array_column($days, 'arrival_room'));
        $this->assertSame([2, 1, 0], array_column($days, 'arrival_guest'));
        $this->assertSame([0, 0, 2], array_column($days, 'departure_room'));
    }

    public function test_room_type_report_respects_branch_permission(): void
    {
        $report = new ReportDefinition;
        $report->code = 'ROOM_TYPE_STATISTICS';
        $user = new class extends User
        {
            public function isSuperAdmin(): bool
            {
                return false;
            }

            public function allPermissions(?int $branchId = null, ?string $applicationCode = null): Collection
            {
                return collect($branchId === 1 ? ['report.room_type_statistics.view'] : []);
            }
        };
        $policy = app(ReportPermissionService::class);
        $this->assertTrue($policy->canView($user, $report, 1));
        $this->assertFalse($policy->canView($user, $report, 2));
        $this->assertFalse($policy->canView(null, $report, 1));
    }

    public function test_room_type_designer_and_print_use_the_same_fields(): void
    {
        $template = require database_path('report_templates/room_type_statistics_reference.php');
        $note = $template->blocks()['footer'][0]['content'];
        $this->assertStringContainsString($note, $template->html());
        $this->assertSame([
            'Note (Ghi chú)',
            '-Room Revene = RM',
            '-Total OCC = Room sales + FOC + HU',
            '-ARR (w/o HU) = RM / (Total OCC - HU)',
            '-%OCC = Total OCC / Room Available',
        ], array_map('trim', explode('<br>', strip_tags($note, '<br>'))));
        $table = $template->blocks()['detail'][0];
        $this->assertCount(10, $table['columns']);
        foreach ($table['columns'] as $column) {
            $this->assertStringContainsString('{{'.$column['value'], $template->html());
        }
        foreach (array_slice($table['customRows'][0]['cells'], 2) as $cell) {
            $this->assertStringContainsString('{{'.$cell['binding'], $template->html());
        }
    }
}
