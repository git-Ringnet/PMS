<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\HousekeepingOutlet;
use App\Models\HousekeepingServiceBill;
use App\Models\HousekeepingServiceBillDetail;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ReportDataSource;
use App\Models\ReportDefinition;
use App\Models\Role;
use App\Models\RoomClass;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\SystemDateRoll;
use App\Models\Template;
use App\Models\User;
use App\Services\Reports\CompanyDebtDataAdapter;
use App\Services\TemplateRendererService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Tasks562_563_566_584ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithPermissions(array $codes): User
    {
        $user = User::factory()->create();
        $role = Role::create([
            'code' => 'test_role_' . $user->id,
            'name' => 'Test Role',
            'level' => 5,
            'department_scope' => 'FO',
            'is_active' => true,
        ]);
        foreach ($codes as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_quick_transfer_relinks_housekeeping_bill_service_id_while_preserving_original_booking_and_room(): void
    {
        $this->artisan('db:seed', ['--class' => 'BookingStatusSeeder']);
        $user = $this->createUserWithPermissions(['fo.service.edit', 'fo.service.view', 'hk.service.bill']);
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $class = RoomClass::firstOrCreate(['code' => 'STD'], ['name' => 'Standard']);

        $originBooking = Booking::create([
            'booking_name' => 'Origin BK',
            'arrival_date' => '2026-08-06',
            'departure_date' => '2026-08-08',
            'num_of_days' => 2,
            'booking_date' => '2026-08-06',
            'created_by' => $user->username,
        ]);
        $originRoom = BookingRoom::create([
            'id' => 'HK-101',
            'booking_id' => $originBooking->id,
            'room_class_id' => $class->id,
            'arrival_date' => '2026-08-06',
            'departure_date' => '2026-08-08',
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 500000,
        ]);
        $sameBookingRoom = BookingRoom::create([
            'id' => 'HK-102',
            'booking_id' => $originBooking->id,
            'room_class_id' => $class->id,
            'arrival_date' => '2026-08-06',
            'departure_date' => '2026-08-08',
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 500000,
        ]);
        $sameBookingGuest = Guest::create(['full_name' => 'Same Booking Guest']);
        BookingRoomGuest::create([
            'booking_room_id' => $sameBookingRoom->id,
            'guest_id' => $sameBookingGuest->id,
            'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);

        $targetBooking = Booking::create([
            'booking_name' => 'Target BK',
            'arrival_date' => '2026-08-06',
            'departure_date' => '2026-08-08',
            'num_of_days' => 2,
            'booking_date' => '2026-08-06',
            'status' => Booking::STATUS_CHECKIN,
            'created_by' => $user->username,
        ]);
        $targetRoom = BookingRoom::create([
            'id' => 'HK-201',
            'booking_id' => $targetBooking->id,
            'room_class_id' => $class->id,
            'arrival_date' => '2026-08-06',
            'departure_date' => '2026-08-08',
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 500000,
        ]);
        $guest = Guest::create(['full_name' => 'Target Guest']);
        BookingRoomGuest::create([
            'booking_room_id' => $targetRoom->id,
            'guest_id' => $guest->id,
            'is_primary' => true,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);

        $originSb = ServiceBill::create([
            'Date' => '2026-08-06',
            'OpenTime' => '10:00',
            'DepartmentId' => 'HK',
            'ServiceId' => 'MB',
            'Outlet' => 'MB',
            'Guest' => 'Origin Guest',
            'DescriptionServive' => 'Minibar',
            'Username' => $user->username,
            'Amount' => 50000,
            'Quantity' => 1,
            'Status' => 1,
            'Edit' => 0,
            'RegisterId1' => $originBooking->id,
            'RegisterID2' => $originBooking->id,
            'RentalRoomId1' => $originRoom->id,
            'RentalRoomId2' => $originRoom->id,
            'Room' => '101',
        ]);
        ServiceBillDetail::create([
            'BillServiceId' => $originSb->Ma,
            'Ma' => 1,
            'DepartmentId' => 'HK',
            'ServiceId' => 'MB',
            'OriginalRate' => 50000,
            'Amount' => 50000,
            'Quantity' => 1,
        ]);

        $hkBill = HousekeepingServiceBill::create([
            'BookingId' => $originBooking->id,
            'Date' => '2026-08-06',
            'Department' => 'HK',
            'RoomNo' => '101',
            'NumOfRoom' => '101',
            'BillServiceId' => $originSb->Ma,
            'BillOriginalAmount' => 50000,
            'BillAmount' => 50000,
            'BillTotalAmount' => 50000,
            'BillEdit' => 0,
            'Status' => 1,
            'Outlet' => 'MB',
        ]);
        HousekeepingServiceBillDetail::create([
            'BillId' => $hkBill->Ma,
            'DetailId' => 1,
            'Product' => 'Pepsi',
            'Rate' => 50000,
            'Quantity' => 1,
            'TotalAmount' => 50000,
            'Deleted' => 0,
        ]);

        // 1. Quick-transfer within same booking: originRoom -> sameBookingRoom
        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$sameBookingRoom->id}/services/quick-transfer", [
                'bill_ids' => [$originSb->Ma],
                'target_guest_id' => $sameBookingGuest->id,
            ])
            ->assertSuccessful();

        $midSb = ServiceBill::where('RentalRoomId2', $sameBookingRoom->id)
            ->where('Edit', 0)
            ->where('Status', 1)
            ->sole();

        $hkBill->refresh();
        $this->assertSame((int) $midSb->Ma, (int) $hkBill->BillServiceId);
        $this->assertSame((int) $originBooking->id, (int) $hkBill->BookingId);
        $this->assertSame('101', (string) $hkBill->RoomNo);

        // 2. Cross-booking folio transfer: sameBookingRoom -> targetBooking / targetRoom
        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$sameBookingRoom->id}/services/folio", [
                'service_bill_ids' => [$midSb->Ma],
                'target_booking_id' => $targetBooking->id,
                'target_room_id' => $targetRoom->id,
                'target_guest_id' => $guest->id,
            ])
            ->assertSuccessful();

        $finalSb = ServiceBill::where('RentalRoomId2', $targetRoom->id)
            ->where('Edit', 0)
            ->where('Status', 1)
            ->sole();

        $hkBill->refresh();
        $this->assertSame((int) $finalSb->Ma, (int) $hkBill->BillServiceId);
        // Legacy SP6000 preserves original BookingId, RoomNo, NumOfRoom across both transfers
        $this->assertSame((int) $originBooking->id, (int) $hkBill->BookingId);
        $this->assertSame('101', (string) $hkBill->RoomNo);
        $this->assertSame('101', (string) $hkBill->NumOfRoom);
    }

    public function test_report_definition_accepts_pill_toggle_schema_and_renders_checkout_links_only_for_company_debt(): void
    {
        $user = $this->createUserWithPermissions(['config.template.edit', 'mgmt.report.view']);

        $source = ReportDataSource::create([
            'code' => 'RPT_TEST_SRC',
            'name' => 'Test Source',
            'schema_name' => 'pms',
            'object_name' => 'rpt_test_src',
            'source_type' => 'procedure',
            'is_active' => true,
        ]);

        $template = Template::create([
            'name' => 'Company Debt Link Test',
            'group' => 'report',
            'version' => 1,
            'content_html' => '<table><tr class="pms-detail-row" data-source="rows"><td>{{row.BookingId}}</td><td>{{row.Room}}</td></tr></table>',
            'content_json' => json_encode([]),
            'css' => '',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 5,
            'margin_right' => 5,
            'margin_bottom' => 5,
            'margin_left' => 5,
            'is_active' => true,
        ]);

        $companyDebtReport = ReportDefinition::create([
            'code' => 'COMPANY_DEBT',
            'name' => 'Công nợ công ty',
            'group' => 'Lễ tân',
            'report_data_source_id' => $source->id,
            'parameter_ui_schema' => [],
            'is_active' => true,
        ]);
        $companyDebtReport->templates()->attach($template->id, ['is_default' => true]);

        $otherReport = ReportDefinition::create([
            'code' => 'MINIBAR_INVOICES',
            'name' => 'Minibar',
            'group' => 'Lễ tân',
            'report_data_source_id' => $source->id,
            'parameter_ui_schema' => [],
            'is_active' => true,
        ]);
        $otherReport->templates()->attach($template->id, ['is_default' => true]);

        $this->actingAs($user)
            ->patchJson("/api/report-definitions/{$otherReport->id}/parameter-ui-schema", [
                'parameter_ui_schema' => [[
                    'name' => 'p_freeitem',
                    'label' => 'Hàng bán',
                    'control' => 'pill-toggle',
                    'inactive_label' => 'Hàng bán',
                    'active_label' => 'Miễn phí',
                    'default' => 0,
                ]],
            ])
            ->assertSuccessful()
            ->assertJsonPath('data.parameter_ui_schema.0.inactive_label', 'Hàng bán')
            ->assertJsonPath('data.parameter_ui_schema.0.active_label', 'Miễn phí');

        $companyHtml = $this->actingAs($user)
            ->postJson("/api/report-definitions/{$companyDebtReport->id}/render", [
                'template_id' => $template->id,
                'data' => [
                    'rows' => [
                        ['BookingId' => 'GAL10', 'Room' => '101', 'CheckoutRoomId' => 'R101', 'CompanyName' => 'ACME', 'TotalAmount' => 100000],
                        ['BookingId' => 'GAL11', 'Room' => '', 'CheckoutRoomId' => '', 'CompanyName' => 'BETA', 'TotalAmount' => 200000],
                    ],
                ],
            ])
            ->assertSuccessful()
            ->json('html');

        $this->assertStringContainsString('data-pms-booking="GAL10" data-pms-target="checkout" data-pms-room="R101" data-pms-room-no="101"', $companyHtml);
        $this->assertStringContainsString('data-pms-booking="GAL11" data-pms-target="checkout" data-pms-room="" data-pms-room-no=""', $companyHtml);

        $otherHtml = $this->actingAs($user)
            ->postJson("/api/report-definitions/{$otherReport->id}/render", [
                'template_id' => $template->id,
                'data' => [
                    'rows' => [
                        ['BookingId' => 'GAL10', 'Room' => '101'],
                    ],
                ],
            ])
            ->assertSuccessful()
            ->json('html');

        $this->assertStringContainsString('data-pms-booking="GAL10"', $otherHtml);
        $this->assertStringNotContainsString('data-pms-target="checkout"', $otherHtml);
    }

    public function test_company_debt_and_minibar_product_templates_render_with_updated_alignment_and_exclude_checkout_room_id_from_fields(): void
    {
        $adapted = (new CompanyDebtDataAdapter())->adapt([
            'fields' => [['name' => 'BookingId'], ['name' => 'CheckoutRoomId'], ['name' => 'SettlementItems']],
            'rows' => [[
                'BookingId' => 'GAL99',
                'Room' => '105',
                'CheckoutRoomId' => '1050',
                'CompanyId' => 1,
                'CompanyName' => 'ACME',
                'TotalAmount' => 150000,
                'PaidAmount' => 50000,
                'RemainingAmount' => 100000,
                'PaymentId' => 500,
                'DateGroup' => '06/08/2026',
                'SettlementItems' => [[
                    'SettlementId' => 1,
                    'Date' => '07/08/2026',
                    'PaymentMethod' => 'Tiền mặt',
                    'Reference' => 'Thu nợ',
                    'Amount' => 50000,
                    'Username' => 'nguyenthothang',
                ]],
            ]],
        ]);

        $this->assertSame([['name' => 'BookingId']], $adapted['fields']);
        $this->assertSame('1050', $adapted['rows'][0]['CheckoutRoomId']);

        $companyTemplate = require database_path('report_templates/company_debt_reference.php');
        $companyRendered = $companyTemplate->render(array_merge($adapted, [
            'hotel' => ['logo' => '', 'address' => 'Test'],
            'report' => ['generated_by' => 'Admin', 'generated_at' => '07/08/2026', 'generated_date' => '07/08/2026'],
            'parameters' => ['p_from_date' => '06/08/2026', 'p_to_date' => '07/08/2026'],
        ]), app(TemplateRendererService::class));

        $this->assertStringContainsString('<td colspan="2">Hình thức thanh toán</td><td colspan="2">Ghi chú</td><td>Tổng tiền</td><td colspan="3">NV thanh toán</td>', $companyRendered);
        $this->assertStringContainsString('<td colspan="6">Số tiền còn nợ</td><td class="money">100.000</td><td colspan="3"></td>', $companyRendered);

        $minibarProductTemplate = require database_path('report_templates/minibar_invoices_by_product_reference.php');
        $minibarRendered = $minibarProductTemplate->render([
            'hotel' => ['logo' => '', 'address' => 'Test'],
            'report' => ['generated_by' => 'Admin', 'generated_at' => '07/08/2026'],
            'parameters' => ['p_from_date' => '06/08/2026', 'p_to_date' => '07/08/2026', 'p_group_by_date' => 1],
            'rows' => [[
                'ID' => 1,
                'DateGroup' => '06/08/2026',
                'ProductType' => 'Nước ngọt',
                'Product' => 'Coca Cola',
                'Currency' => 'Lon',
                'Rate' => 20000,
                'Quantity' => 2,
                'Amount' => 40000,
                'DiscountAmount' => 0,
                'Total' => 40000,
            ]],
        ], app(TemplateRendererService::class));

        $this->assertStringContainsString('Ngày: 06/08/2026', $minibarRendered);
        $this->assertStringContainsString('date_subtotal_label', $minibarProductTemplate->blocks()['detail'][0]['customRows'][2]['cells'][0]['id']);
        $this->assertStringContainsString('fontWeight', json_encode($minibarProductTemplate->blocks()['detail'][0]['customRows'][2]));
    }
}
