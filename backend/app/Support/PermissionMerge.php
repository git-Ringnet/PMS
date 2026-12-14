<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task 597-603 (note 10/12): một chức năng chỉ còn MỘT ô tích trong bảng phân quyền.
 * Các ô trùng bị ẩn khỏi bảng; quyền cũ đằng sau (API / màn hình khác vẫn đang kiểm tra) được tự tính theo ô còn lại
 * mỗi lần lưu phân quyền: có tích ô nguồn thì có quyền cũ, bỏ tích hết thì mất.
 */
final class PermissionMerge
{
    /** Quyền ẩn khỏi bảng phân quyền (cả bản riêng theo phân hệ). */
    public const HIDDEN = [
        // 599: "Thao tác nhanh trên sơ đồ" (ô Xem chính là quyền vào Lễ tân, vẫn giữ ở đầu phân hệ)
        'fo.frontdesk.add', 'fo.frontdesk.edit', 'fo.frontdesk.delete',
        // 601: "Thanh toán & thu tiền" -> các ô trong màn Hóa đơn
        'fo.payment.view', 'fo.payment.create', 'fo.payment.edit', 'fo.payment.delete',
        // 602: "Nhận phòng / trả phòng" -> Sơ đồ phòng (nhận phòng), Hóa đơn (trả phòng)
        'fo.checkin', 'fo.checkout', 'fo.checkin_checkout.view', 'fo.checkin_checkout.edit',
        // 600: dòng "Chuyển phòng" -> ô Chuyển phòng trong Sơ đồ phòng / Kế hoạch phòng
        'fo.room.move', 'fo.room_move.view', 'fo.room_move.edit', 'fo.room_move.delete',
        // 597: "Xử lý No-show" -> ô trong Sang ngày
        'fo.booking.noshow', 'fo.noshow.view', 'fo.noshow.edit', 'fo.noshow.cancel',
        // 603 ý 1: "Trạng thái phòng" -> ô Đổi trạng thái phòng trong Sơ đồ phòng (Buồng phòng)
        'hk.room_status.view', 'hk.room_status.add', 'hk.room_status.delete', 'hk.room.status',
        // 603 ý 2: Post / Hủy / In bill buồng phòng -> ô Thêm / Xóa / Xem
        'hk.service.post_bill', 'hk.service.cancel_bill', 'hk.service.print_bill',
    ];

    /** Quyền cũ => các ô nguồn (tính cả bản riêng theo phân hệ của ô nguồn). Có một ô nguồn là có quyền. */
    public const IMPLIED = [
        'fo.checkin' => ['fo.room_map.quick_checkin', 'fo.room_map.undo_checkin', 'fo.booking.checkin', 'fo.room_plan.checkin'],
        'fo.checkout' => ['fo.bill.checkout'],
        'fo.room.move' => ['fo.room_map.room_move', 'fo.room_plan.room_move'],
        'fo.booking.noshow' => ['fo.night_audit.noshow', 'fo.booking.noshow_charge'],
        'fo.payment.view' => ['fo.bill.view', 'fo.bill.pay', 'fo.bill.prepay'],
        'fo.payment.create' => ['fo.bill.pay', 'fo.bill.prepay', 'fo.bill.debt'],
        'fo.payment.edit' => ['fo.bill.desc_edit'],
        'fo.payment.delete' => ['fo.bill.pay_delete'],
        'hk.room.status' => ['hkm.fo.room_map.room_status'],
        'hk.room_status.add' => ['hkm.fo.room_map.room_status'],
        'hk.room_status.view' => ['hkm.fo.room_map.room_status'],
    ];

    /** Chức năng ẩn => ô Xem / Thêm / Xóa cùng màn hình (mỗi bản theo phân hệ / tab đi theo ô của chính nó). */
    public const SAME_SCREEN = [
        'hk.service.post_bill' => 'hk.service.bill',
        'hk.service.cancel_bill' => 'hk.service.delete',
        'hk.service.print_bill' => 'hk.service.view',
    ];

    /** Chức năng mới của đợt này. */
    private const NEW_FEATURE_SCREENS = ['fo.night_audit', 'fo.room_plan'];

    private static function db()
    {
        return DB::connection(config('database_domains.system_connection', 'mysql_system'));
    }

    /** [id quyền được tính => [id ô nguồn]] */
    private static function rules($db): array
    {
        $rows = $db->table('permissions')->get(['id', 'code', 'alias_of', 'alias_scope']);
        $byCode = $rows->keyBy('code');
        $rules = [];

        foreach (self::IMPLIED as $target => $sources) {
            $targetRow = $byCode->get($target);
            $sourceIds = $rows->filter(fn ($row) => in_array($row->code, $sources, true) || in_array($row->alias_of, $sources, true))->pluck('id')->all();
            if ($targetRow && $sourceIds) {
                $rules[$targetRow->id] = $sourceIds;
            }
        }

        foreach (self::SAME_SCREEN as $target => $source) {
            foreach ($rows->filter(fn ($row) => $row->code === $target || $row->alias_of === $target) as $targetRow) {
                $sourceRow = $targetRow->alias_of
                    ? $rows->first(fn ($row) => $row->alias_of === $source && $row->alias_scope === $targetRow->alias_scope)
                    : $byCode->get($source);
                if ($sourceRow) {
                    $rules[$targetRow->id] = [$sourceRow->id];
                }
            }
        }

        return $rules;
    }

    /** Tính lại các quyền ẩn theo những ô đang tích (dùng khi lưu bảng phân quyền). */
    public static function apply(array $selectedIds): array
    {
        $selected = array_fill_keys(array_map('intval', $selectedIds), true);
        foreach (self::rules(self::db()) as $target => $sources) {
            $on = false;
            foreach ($sources as $source) {
                if (isset($selected[$source])) {
                    $on = true;
                    break;
                }
            }
            if ($on) {
                $selected[$target] = true;
            } else {
                unset($selected[$target]);
            }
        }

        return array_keys($selected);
    }

    /** Chạy từ migration và RbacMatrixSeeder; chạy lại nhiều lần không sao. */
    public static function run(): void
    {
        $db = self::db();
        if (! Schema::connection($db->getName())->hasTable('permissions') || ! $db->table('permissions')->exists()) {
            return;
        }

        // Sang ngày do RolePermissionSeeder tạo, máy chỉ chạy RbacMatrixSeeder thì tạo ở đây.
        if (! $db->table('permissions')->where('code', 'fo.night_audit')->exists()) {
            $db->table('permissions')->insert([
                'code' => 'fo.night_audit', 'name' => 'Sang ngày / Đóng ngày hệ thống', 'module' => 'FO', 'application_code' => 'PMS',
                'screen_type' => 'screen', 'sort_order' => (int) $db->table('permissions')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Sang ngày trước đây không có screen_code nên không gắn được chức năng con.
        $db->table('permissions')->where('code', 'fo.night_audit')->whereNull('screen_code')
            ->update(['screen_code' => 'fo.night_audit', 'screen_name' => 'Sang ngày']);

        // Task 602: tên ô khớp với chữ "Nhận phòng" trên nút.
        $db->table('permissions')->where('code', 'fo.room_map.quick_checkin')->orWhere('alias_of', 'fo.room_map.quick_checkin')
            ->update(['name' => ScreenFeatures::label('fo.room_map.quick_checkin')]);

        $created = self::createNewFeatures($db);
        ModuleScreens::sync();
        if ($created) {
            self::copyToAliases($db, $created);
        }
        self::migrateGrants($db);

        $db->table('permissions')->whereIn('code', self::HIDDEN)->orWhereIn('alias_of', self::HIDDEN)->update(['is_hidden' => true]);
        ModuleScreens::forget();
    }

    private static function createNewFeatures($db): array
    {
        $order = (int) $db->table('permissions')->max('sort_order');
        $created = [];
        foreach (ScreenFeatures::all() as [$screen, $key, $name, $sourceGroups]) {
            if (! in_array($screen, self::NEW_FEATURE_SCREENS, true)) {
                continue;
            }
            $parent = $db->table('permissions')->where('screen_code', $screen)->where('screen_type', '<>', 'feature')->first();
            $code = ScreenFeatures::code($screen, $key);
            if (! $parent || $db->table('permissions')->where('code', $code)->exists()) {
                continue;
            }
            $id = $db->table('permissions')->insertGetId([
                'code' => $code, 'name' => $name, 'module' => $parent->module, 'application_code' => $parent->application_code,
                'screen_code' => $screen, 'screen_name' => $parent->screen_name, 'action' => $key, 'screen_type' => 'feature',
                'is_custom' => false, 'sort_order' => ++$order, 'created_at' => now(), 'updated_at' => now(),
            ]);
            // Vai trò đang thao tác được (theo quyền cũ) thì được tích sẵn.
            foreach ($sourceGroups as $group) {
                self::grantWhereHasAll($db, $id, $db->table('permissions')->whereIn('code', $group)->pluck('id')->all(), count($group));
            }
            $created[] = $code;
        }

        return $created;
    }

    /** Bản riêng theo phân hệ của chức năng mới: ModuleScreens::sync đã tạo và cấp theo chức năng gốc. */
    private static function copyToAliases($db, array $codes): void
    {
        foreach ($db->table('permissions')->whereIn('alias_of', $codes)->get(['id', 'alias_of']) as $alias) {
            $baseId = $db->table('permissions')->where('code', $alias->alias_of)->value('id');
            if ($baseId) {
                self::grantWhereHasAll($db, $alias->id, [$baseId], 1);
            }
        }
    }

    private static function migrateGrants($db): void
    {
        $ids = $db->table('permissions')->pluck('id', 'code');

        // 603 ý 2: vai trò đang post / hủy được bill thì được tích ô Thêm / Xóa tương ứng.
        foreach (self::rules($db) as $target => $sources) {
            $code = $ids->search($target);
            if ($code && str_ends_with($code, '.post_bill') || $code && str_ends_with($code, '.cancel_bill')) {
                self::grantWhereHasAll($db, $sources[0], [$target], 1);
            }
        }

        // 603 ý 1: ô Đổi trạng thái phòng ở Buồng phòng thay cho dòng Trạng thái phòng -> giữ đúng ai đang đổi được.
        $feature = $ids->get('hkm.fo.room_map.room_status');
        $old = array_values(array_filter([$ids->get('hk.room.status'), $ids->get('hk.room_status.add')]));
        if (! $feature || ! $old || ! $db->table('permissions')->where('id', $ids->get('hk.room.status'))->where(fn ($q) => $q->whereNull('is_hidden')->orWhere('is_hidden', false))->exists()) {
            return;
        }
        foreach (['branch_role_permissions' => ['system_branch_id', 'role_id'], 'role_permissions' => ['role_id']] as $table => $keys) {
            if (! Schema::connection($db->getName())->hasTable($table)) {
                continue;
            }
            $allowed = $db->table($table)->whereIn('permission_id', $old)->get($keys)->map(fn ($row) => implode(':', (array) $row))->flip();
            foreach ($db->table($table)->where('permission_id', $feature)->get($keys) as $row) {
                if (! $allowed->has(implode(':', (array) $row))) {
                    $db->table($table)->where((array) $row + ['permission_id' => $feature])->delete();
                }
            }
        }
        foreach ($old as $sourceId) {
            self::grantWhereHasAll($db, $feature, [$sourceId], 1);
        }
    }

    /** Cấp $permissionId cho mọi vai trò (theo chi nhánh) đang có đủ $needed quyền trong $sourceIds. */
    private static function grantWhereHasAll($db, int $permissionId, array $sourceIds, int $needed): void
    {
        if (count($sourceIds) < $needed || ! $sourceIds) {
            return;
        }
        $schema = Schema::connection($db->getName());
        if ($schema->hasTable('branch_role_permissions')) {
            $pairs = $db->table('branch_role_permissions')->whereIn('permission_id', $sourceIds)->get(['system_branch_id', 'role_id', 'permission_id'])
                ->groupBy(fn ($row) => $row->system_branch_id . ':' . $row->role_id)
                ->filter(fn ($rows) => $rows->pluck('permission_id')->unique()->count() >= $needed);
            foreach ($pairs as $rows) {
                $key = ['system_branch_id' => $rows[0]->system_branch_id, 'role_id' => $rows[0]->role_id, 'permission_id' => $permissionId];
                if (! $db->table('branch_role_permissions')->where($key)->exists()) {
                    $db->table('branch_role_permissions')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
        if ($schema->hasTable('role_permissions')) {
            $roles = $db->table('role_permissions')->whereIn('permission_id', $sourceIds)->get(['role_id', 'permission_id'])
                ->groupBy('role_id')->filter(fn ($rows) => $rows->pluck('permission_id')->unique()->count() >= $needed);
            foreach ($roles->keys() as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }
}
