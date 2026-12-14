<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Phân quyền chức năng trong màn hình (call khách 08/12): mỗi nút/thao tác trên một màn hình là một quyền riêng
 * nằm dưới màn hình đó trong bảng phân quyền (mã <màn hình>.<chức năng>, screen_type = 'feature').
 * Không có quyền thì nút bị tô xám và API gọi từ màn hình đó (header X-Screen) bị chặn.
 *
 * Mỗi màn hình:
 *  - tabs: giá trị X-Screen (tab trên URL) của màn hình.
 *  - features: key => [tên hiển thị, nhóm quyền cũ để cấp mặc định khi nâng cấp
 *    (vai trò có ĐỦ mọi quyền trong một nhóm thì được cấp chức năng)].
 *  - routes: "METHOD uri" của API -> các chức năng được phép (có 1 trong số đó là đủ).
 */
class ScreenFeatures
{
    /** Quyền vào màn hình (vai trò đang vào được màn thì giữ nguyên các thao tác trước đây chưa bị giới hạn). */
    private const ROOM_MAP_ACCESS = [['fo.room_map.view'], ['fo.frontdesk.view'], ['fo.booking.view'], ['hk.view']];

    public const SCREENS = [
        'fo.bill' => [
            'tabs' => ['checkout'],
            'features' => [
                'service_add' => ['Thêm dịch vụ', [['fo.service.add']]],
                'hk_service' => ['Thêm dịch vụ buồng phòng', [['fo.service.add'], ['hk.service.bill']]],
                'split' => ['Tách dịch vụ / tách cọc', [['fo.service.edit']]],
                'transfer' => ['Chuyển dịch vụ / chuyển cọc / kéo chuyển folio', [['fo.service.edit']]],
                'merge' => ['Tập hợp dịch vụ', [['fo.service.edit']]],
                'service_del' => ['Xóa dịch vụ', [['fo.service.delete']]],
                'desc_edit' => ['Sửa mô tả bill', [['fo.service.edit']]],
                'prepay' => ['Thanh toán trước', [['fo.payment.create']]],
                'pay' => ['Thanh toán', [['fo.payment.create', 'fo.bill.create']]],
                'pay_delete' => ['Xóa thanh toán', [['fo.payment.create']]],
                'debt' => ['Thanh toán công nợ', [['fo.payment.create']]],
                'print' => ['In hóa đơn / in bill', [['fo.bill.view']]],
                'vat_print' => ['In VAT', [['fo.bill.view']]],
                'vat_cancel' => ['Hủy VAT', [['fo.bill.edit']]],
                'checkout' => ['Trả phòng (kể cả trả phòng sớm)', [['fo.checkout']]],
            ],
            'routes' => [
                'POST api/booking-room-services/post-fo-service-bill' => ['service_add'],
                'POST api/booking-room-services/post-room-charge' => ['service_add'],
                'POST api/booking-rooms/{roomId}/services' => ['service_add'],
                'POST api/rooms/{room_number}/service-folio' => ['service_add', 'hk_service'],
                'POST api/booking-room-services/post-housekeeping-bill' => ['hk_service'],
                'POST api/booking-rooms/{roomId}/services/split-folio' => ['split'],
                'POST api/payments/{id}/split' => ['split'],
                'PATCH api/booking-rooms/{roomId}/services/folio' => ['transfer'],
                'POST api/payments/transfer' => ['transfer'],
                'POST api/payments/{id}/transfer' => ['transfer'],
                'PATCH api/payments/{id}/folio' => ['transfer'],
                'POST api/booking-rooms/{roomId}/services/quick-transfer' => ['merge'],
                'POST api/booking-rooms/{roomId}/services/cancel' => ['service_del'],
                'DELETE api/booking-rooms/{roomId}/services/bulk' => ['service_del'],
                'PATCH api/service-bills/{billId}/description' => ['desc_edit'],
                'PUT api/payments/{id}' => ['desc_edit'],
                'POST api/bookings/{bookingId}/payments' => ['prepay'],
                'POST api/bookings/{bookingId}/settle-payment' => ['pay'],
                'POST api/virtual-room-folios/{roomId}/settle-payment' => ['pay'],
                'DELETE api/payments/{id}' => ['pay_delete'],
                'POST api/payments/{id}/debt-settlements' => ['debt'],
                'DELETE api/payments/{id}/debt-settlements/{settlementId}' => ['debt'],
                'POST api/booking-rooms/{roomId}/guests/{guestId}/checkout' => ['checkout'],
                'POST api/booking-rooms/{roomId}/guests/{guestId}/restore-checkout' => ['checkout'],
                'POST api/booking-rooms/{roomId}/checkout' => ['checkout'],
                'POST api/bookings/{bookingId}/checkout-preview' => ['checkout'],
                'POST api/bookings/{bookingId}/checkout' => ['checkout'],
                'POST api/booking-rooms/{roomId}/children/{childId}/checkout' => ['checkout'],
                'POST api/booking-rooms/{roomId}/restore-checkout' => ['checkout'],
                'POST api/bookings/{bookingId}/restore-checkout' => ['checkout'],
            ],
        ],

        // Sơ đồ phòng: menu chuột phải trên ô phòng (Lễ tân / Đặt phòng / Buồng phòng).
        'fo.room_map' => [
            'tabs' => ['room-map'],
            'features' => [
                'open_booking' => ['Mở đăng ký', [['fo.booking.view']]],
                'quick_checkin' => ['Nhận phòng / giao phòng nhanh', [['fo.checkin']]],
                'undo_checkin' => ['Hủy nhận phòng', [['fo.checkin']]],
                'deposit' => ['Đặt cọc', [['fo.deposit.view'], ['fo.deposit.create']]],
                'open_bill' => ['Mở hóa đơn / nhóm hóa đơn', [['fo.bill.view']]],
                'hk_service' => ['Thêm dịch vụ buồng phòng', [['hk.service.bill']]],
                'room_move' => ['Chuyển phòng', [['fo.room.move']]],
                'notice' => ['Thông báo', [['fo.booking.edit']]],
                'room_status' => ['Đổi trạng thái phòng / chỉ báo buồng phòng', self::ROOM_MAP_ACCESS],
                'print' => ['In phiếu ăn sáng / mẫu đăng ký', self::ROOM_MAP_ACCESS],
                'room_info' => ['Xem thông tin phòng', self::ROOM_MAP_ACCESS],
            ],
            'routes' => [
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/check-in' => ['quick_checkin'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/undo-checkin' => ['undo_checkin'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/move' => ['room_move'],
                'POST api/bookings/{booking}/notifications' => ['notice'],
                'PUT api/rooms/{id}/status' => ['room_status'],
                'PUT api/rooms/{id}/housekeeping-flags' => ['room_status'],
                'POST api/rooms/bulk-status' => ['room_status'],
                'POST api/rooms/bulk-housekeeping-flags' => ['room_status'],
            ],
        ],

        // Màn đăng ký (Tạo đăng ký / Đặt phòng): thanh công cụ trên cùng và khung Chức năng bên phải.
        'fo.booking' => [
            'tabs' => ['create-res'],
            'features' => [
                'new_booking' => ['Tạo đăng ký mới', [['fo.booking.create']]],
                'edit_booking' => ['Sửa / cập nhật đăng ký', [['fo.booking.edit']]],
                'copy_booking' => ['Nhân bản đăng ký', [['fo.booking.create']]],
                'delete_booking' => ['Xóa đăng ký', [['fo.booking.cancel']]],
                'restore_booking' => ['Khôi phục đăng ký / phòng hủy', [['fo.booking.edit']]],
                'assign_room' => ['Gán / gỡ số phòng, tự động gán phòng', [['fo.booking.edit']]],
                'upgrade_room' => ['Nâng hạng phòng', [['fo.booking.edit']]],
                'cancel_room' => ['Hủy phòng', [['fo.booking.cancel']]],
                'checkin' => ['Giao phòng (check-in)', [['fo.checkin']]],
                'noshow_charge' => ['Charge / khôi phục noshow', [['fo.booking.noshow']]],
                'extra_service' => ['Thêm / xóa dịch vụ bổ sung', [['fo.booking.edit']]],
                'lock_move' => ['Khóa / mở chuyển phòng', [['fo.booking.edit']]],
                'notice' => ['Thông báo', [['fo.booking.edit']]],
                'deposit' => ['Đặt cọc', [['fo.deposit.view'], ['fo.deposit.create']]],
                'open_bill' => ['Mở hóa đơn', [['fo.bill.view']]],
                'export_excel' => ['Xuất Excel / in đăng ký', [['fo.booking.view']]],
            ],
            'routes' => [
                'POST api/bookings' => ['new_booking'],
                'PUT api/bookings/{booking}' => ['edit_booking'],
                'PUT api/bookings/{bookingId}/rooms/{roomId}' => ['edit_booking'],
                'POST api/bookings/{bookingId}/rooms/bulk-update' => ['edit_booking'],
                'POST api/bookings/{bookingId}/bulk-update-guests' => ['edit_booking'],
                'POST api/bookings/{booking}/add-rooms' => ['edit_booking'],
                'POST api/bookings/{id}/copy' => ['copy_booking'],
                'DELETE api/bookings/{booking}' => ['delete_booking'],
                'POST api/bookings/{id}/restore' => ['restore_booking'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/auto-assign' => ['assign_room'],
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/unassign' => ['assign_room'],
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/upgrade' => ['upgrade_room'],
                'DELETE api/bookings/{bookingId}/rooms/{roomId}/cancel' => ['cancel_room'],
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/check-in' => ['checkin'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/charge-noshow' => ['noshow_charge'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/revert-noshow' => ['noshow_charge'],
                'POST api/bookings/{id}/revert-noshow' => ['noshow_charge'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/lock-move' => ['lock_move'],
                'DELETE api/bookings/{bookingId}/rooms/{roomId}/lock-move' => ['lock_move'],
                'POST api/bookings/{booking}/notifications' => ['notice'],
                'PUT api/bookings/{booking}/notifications/{notification}' => ['notice'],
                'DELETE api/bookings/{booking}/notifications/{notification}' => ['notice'],
                'POST api/bookings/export-registration-xlsx' => ['export_excel'],
            ],
        ],

        // Buồng phòng: post bill (Thêm dịch vụ / Minibar / Giặt ủi / Đền bù) và Tra cứu hóa đơn.
        'hk.service' => [
            'tabs' => ['add-service', 'minibar', 'laundry', 'compensation', 'invoice-search'],
            'features' => [
                'post_bill' => ['Post bill dịch vụ buồng phòng', [['hk.service.bill'], ['fo.service.add'], ['fo.service.edit']]],
                'cancel_bill' => ['Hủy hóa đơn buồng phòng', [['hk.service.delete']]],
                'print_bill' => ['In hóa đơn buồng phòng', [['hk.service.view'], ['hk.service.bill']]],
            ],
            'routes' => [
                'POST api/booking-room-services/post-housekeeping-bill' => ['post_bill'],
                'POST api/rooms/{room_number}/service-folio' => ['post_bill'],
                'POST api/housekeeping/service-bills/{billId}/cancel' => ['cancel_bill'],
            ],
        ],

        // Buồng phòng: phân công dọn phòng.
        'hk.assign' => [
            'tabs' => ['print-tasks'],
            'features' => [
                'assign_rooms' => ['Phân công / sửa nhóm dọn phòng', [['hk.assign'], ['hk.assign.create']]],
                'remove_assign' => ['Xóa nhóm / bỏ phòng khỏi nhóm', [['hk.assign'], ['hk.assign.delete']]],
                'manage_staff' => ['Quản lý nhân viên buồng phòng', [['hk.assign']]],
                'print_assign' => ['In phiếu phân công', [['hk.assign.view'], ['hk.assign']]],
            ],
            'routes' => [
                'POST api/hk/assignments' => ['assign_rooms'],
                'POST api/hk/assignments/{assignmentId}/groups' => ['assign_rooms'],
                'POST api/hk/assignments/groups/{groupId}/rooms' => ['assign_rooms'],
                'PUT api/hk/assignments/groups/{groupId}' => ['assign_rooms'],
                'DELETE api/hk/assignments/groups/{groupId}' => ['remove_assign'],
                'DELETE api/hk/assignments/groups/{groupId}/rooms/{roomId}' => ['remove_assign'],
                'POST api/hk/staff' => ['manage_staff'],
                'PUT api/hk/staff/{id}' => ['manage_staff'],
                'DELETE api/hk/staff/{id}' => ['manage_staff'],
            ],
        ],

        // Task 597: No-show ở màn Sang ngày.
        'fo.night_audit' => [
            'tabs' => ['day-close'],
            'features' => [
                'noshow' => ['Xử lý No-show', [['fo.night_audit'], ['fo.booking.noshow']]],
            ],
            'routes' => [
                'POST api/night-audit/no-show' => ['noshow'],
                'POST api/night-audit/late-check-in' => ['noshow'],
            ],
        ],

        // Task 598: các thao tác trên Kế hoạch phòng có ô quyền riêng.
        'fo.room_plan' => [
            'tabs' => ['room-plan'],
            'features' => [
                'create_booking' => ['Tạo booking trên kế hoạch phòng', [['fo.booking.create']]],
                'checkin' => ['Giao phòng trên kế hoạch phòng', [['fo.checkin']]],
                'room_move' => ['Kéo chuyển phòng / nâng hạng', [['fo.room.move']]],
                'split' => ['Tách phòng', [['fo.booking.edit']]],
                'lock_move' => ['Khóa / mở di chuyển phòng', [['fo.booking.edit']]],
                'unassign' => ['Gỡ số phòng', [['fo.booking.edit']]],
                'cancel_room' => ['Hủy phòng trên kế hoạch phòng', [['fo.booking.cancel']]],
            ],
            'routes' => [
                'POST api/bookings' => ['create_booking'],
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/check-in' => ['checkin'],
                // Kéo thả đổi phòng trên Kế hoạch phòng gọi API cập nhật phòng.
                'PUT api/bookings/{bookingId}/rooms/{roomId}' => ['room_move'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/move' => ['room_move'],
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/upgrade' => ['room_move'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/split' => ['split'],
                'POST api/bookings/{bookingId}/rooms/{roomId}/lock-move' => ['lock_move'],
                'DELETE api/bookings/{bookingId}/rooms/{roomId}/lock-move' => ['lock_move'],
                'PATCH api/bookings/{bookingId}/rooms/{roomId}/unassign' => ['unassign'],
                'DELETE api/bookings/{bookingId}/rooms/{roomId}/cancel' => ['cancel_room'],
            ],
        ],

        // Kho buồng phòng.
        'hk.warehouse' => [
            'tabs' => ['inventory'],
            'features' => [
                'manage_warehouse' => ['Thêm / sửa / ẩn / xóa kho', [['hk.warehouse.manage']]],
                'daily_log' => ['Nhập / xuất kho hằng ngày', [['hk.warehouse.import'], ['hk.warehouse.manage']]],
                'transfer_stock' => ['Chuyển kho', [['hk.warehouse.manage']]],
                'stock_check' => ['Kiểm kê định kỳ', [['hk.warehouse.manage']]],
                'delete_check' => ['Xóa phiếu kiểm kê', [['hk.warehouse.delete'], ['hk.warehouse.manage']]],
                'export_stock' => ['Xuất Excel / thống kê kho', [['hk.warehouse.view']]],
            ],
            'routes' => [
                'POST api/warehouses' => ['manage_warehouse'],
                'PUT api/warehouses/{id}' => ['manage_warehouse'],
                'DELETE api/warehouses/{id}' => ['manage_warehouse'],
                'PUT api/inventory/logs' => ['daily_log'],
                'POST api/inventory/transfer' => ['transfer_stock'],
                'POST api/inventory/checks' => ['stock_check'],
                'POST api/inventory/checks/save' => ['stock_check'],
                'POST api/inventory/checks/sync-previous-month' => ['stock_check'],
                'POST api/inventory/checks/{id}/items' => ['stock_check'],
                'PUT api/inventory/checks/{id}/items/{itemId}' => ['stock_check'],
                'DELETE api/inventory/checks/{id}' => ['delete_check'],
            ],
        ],
    ];

    public static function code(string $screen, string $key): string
    {
        return $screen . '.' . $key;
    }

    /** Danh sách [screen_code, key, tên, nhóm quyền cũ] của mọi chức năng. */
    public static function all(): array
    {
        $rows = [];
        foreach (self::SCREENS as $screen => $definition) {
            foreach ($definition['features'] as $key => [$label, $sources]) {
                $rows[] = [$screen, $key, $label, $sources];
            }
        }

        return $rows;
    }

    public static function screenForRequest(Request $request): ?string
    {
        // Frontend gửi X-Screen = tab đang mở (vào module không chọn tab thì là room-map).
        $tab = trim((string) $request->header('X-Screen'));
        if ($tab === '') {
            return null;
        }
        foreach (self::SCREENS as $screen => $definition) {
            if (in_array($tab, $definition['tabs'], true)) {
                return $screen;
            }
        }

        return null;
    }

    /** Mã quyền chức năng áp cho request này (theo màn hình đang mở); null nếu API không thuộc chức năng nào của màn. */
    public static function codesFor(Request $request): ?array
    {
        $screen = self::screenForRequest($request);
        $route = $request->route();
        if (!$screen || !$route) {
            return null;
        }
        $keys = self::SCREENS[$screen]['routes'][strtoupper($request->method()) . ' ' . $route->uri()] ?? null;

        return $keys ? array_map(fn ($key) => self::code($screen, $key), $keys) : null;
    }

    /** Chức năng được cấp mặc định cho một tập quyền cũ (dùng cho migration nâng cấp và seeder vai trò mặc định). */
    public static function derive(array $codes): array
    {
        $owned = array_flip($codes);
        $result = [];
        foreach (self::all() as [$screen, $key, , $sourceGroups]) {
            foreach ($sourceGroups as $group) {
                if (count(array_diff_key(array_flip($group), $owned)) === 0) {
                    $result[] = self::code($screen, $key);
                    break;
                }
            }
        }

        return $result;
    }

    /** Mọi mã quyền cũ được dùng để cấp mặc định. */
    public static function sourceCodes(): array
    {
        return collect(self::all())->flatMap(fn ($row) => collect($row[3])->flatten())->unique()->values()->all();
    }

    public static function label(string $code): string
    {
        foreach (self::all() as [$screen, $key, $label]) {
            if (self::code($screen, $key) === $code) {
                return $label;
            }
        }

        return $code;
    }
}
