<?php

namespace App\Support;

use App\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phân quyền màn hình 08/12 (góp ý lần 3, theo khung hệ thống cũ): mỗi phân hệ có danh sách màn hình và bộ quyền riêng.
 * Màn hình dùng ở nhiều phân hệ (vd "Booking" ở Lễ tân và Sales) có một bản quyền riêng cho phân hệ thứ hai
 * (permissions.alias_of = mã gốc, alias_scope = phân hệ hoặc "phân hệ:tab"). Khi thao tác trong phân hệ đó
 * (header X-Module / X-Screen), mọi kiểm tra quyền gốc được đổi sang bản riêng -> tích Lễ tân không ảnh hưởng Sales.
 */
final class ModuleScreens
{
    /** Bản quyền riêng có sẵn: [phạm vi, màn hình gốc, màn hình riêng, tên màn hình, quyền Xem cấp thêm từ mã]. */
    public const ALIASES = [
        ['SALE', 'fo.room_map', 'sales.fo.room_map', 'Sơ đồ phòng', []],
        ['SALE', 'fo.room_availability', 'sales.fo.room_availability', 'Phòng trống', []],
        ['SALE', 'fo.room_plan', 'sales.fo.room_plan', 'Kế hoạch phòng', []],
        ['SALE', 'fo.booking', 'sales.fo.booking', 'Booking', []],
        ['SALE', 'fo.room_manage', 'sales.fo.room_manage', 'Quản lý phòng', []],
        ['SALE', 'fo.shift_work', 'sales.fo.shift_work', 'Danh sách công việc', []],
        ['SALE', 'fo.general_search', 'sales.fo.general_search', 'Tìm kiếm chung', []],
        ['SALE', 'mgmt.activity_log', 'sales.mgmt.activity_log', 'Lịch sử thao tác', []],
        // 09/12: Khóa phòng ở Sales tách khỏi khóa phòng trên Sơ đồ / Kế hoạch phòng của Lễ tân
        ['SALE', 'fo.room_lock', 'sales.fo.room_lock', 'Khóa phòng', []],
        ['SALE:allotment-detail', 'fo.allotment', 'fo.allotment_detail', 'Chi tiết allotment', []],
        ['SALE:allotment-report', 'fo.allotment', 'fo.allotment_report', 'Báo cáo allotment', []],
        ['FO:residence-declaration', 'fo.guest', 'fo.residence', 'Khai báo tạm trú', []],
        ['FO:split-old-services', 'fo.night_audit', 'fo.split_old_services', 'Tách dịch vụ ngày cũ', []],
        ['HK', 'fo.room_map', 'hkm.fo.room_map', 'Sơ đồ phòng', ['hk.view']],
        ['HK', 'fo.room_plan', 'hkm.fo.room_plan', 'Kế hoạch phòng', ['hk.view']],
        ['HK', 'fo.room_lock', 'hkm.fo.room_lock', 'Khóa phòng', ['hk.room.status']],
        ['HK', 'mgmt.activity_log', 'hkm.mgmt.activity_log', 'Lịch sử thao tác', []],
        ['HK:minibar', 'hk.service', 'hk.minibar', 'Minibar', []],
        ['HK:laundry', 'hk.service', 'hk.laundry', 'Giặt ủi', []],
        ['HK:compensation', 'hk.service', 'hk.compensation', 'Đền bù', []],
        ['HK:invoice-search', 'hk.service', 'hk.invoice_search', 'Tra cứu hóa đơn buồng phòng', []],
    ];

    /** Màn hình mới chưa từng có quyền: mã => [phân hệ, tên, [action => [tên quyền, cấp sẵn từ mã]]]. */
    public const NEW_SCREENS = [
        'fo.reservation' => ['FO', 'Đặt phòng (Sales) - vào phân hệ', ['view' => ['Vào phân hệ Đặt phòng (Sales)', ['fo.booking.view']]]],
        'fo.print_breakfast' => ['FO', 'In phiếu ăn sáng', ['view' => ['In phiếu ăn sáng', ['fo.frontdesk.view']]]],
        'hk.create_menu' => ['HK', 'Tạo menu', [
            'view' => ['Xem tạo menu', ['hk.warehouse.manage', 'config.housekeeping.view']],
            'edit' => ['Sửa menu buồng phòng', ['hk.warehouse.manage']],
            'add' => ['Thêm nhóm / sản phẩm menu', ['hk.create_menu.create', 'hk.create_menu.edit', 'hk.warehouse.manage']],
            'delete' => ['Xóa nhóm / sản phẩm menu', ['hk.create_menu.edit', 'hk.warehouse.manage']],
        ]],
    ];

    /** Tiền tố mã của bản riêng khi "Thêm màn hình" vào một phân hệ. */
    public const PREFIX = ['SALE' => 'sales.', 'HK' => 'hkm.', 'FO' => 'fom.'];

    public const ROUTES = ['/reservation' => 'SALE', '/frontdesk' => 'FO', '/housekeeping' => 'HK'];

    /** Màn hình cho phép thêm vào phân hệ khác (tab => màn hình gốc), khớp ModuleMenuItem::TABS. */
    public const BORROWABLE = [
        'room-map' => 'fo.room_map',
        'room-plan' => 'fo.room_plan',
        'available' => 'fo.room_availability',
        'search' => 'fo.general_search',
        'history' => 'mgmt.activity_log',
    ];

    /** Mã của bản riêng ứng với một mã gốc. */
    public static function aliasCode(string $baseScreen, string $target, string $code, ?string $action): string
    {
        if ($code === $baseScreen) {
            return $target;
        }
        if (str_starts_with($code, $baseScreen . '.')) {
            return $target . substr($code, strlen($baseScreen));
        }

        return $target . '.' . ($action ?: 'view');
    }

    /** Các quyền gốc của một màn hình (màn hình không có screen_code thì là chính mã đó). */
    private static function baseRows($db, string $baseScreen)
    {
        return $db->table('permissions')->whereNull('alias_of')
            ->where(fn ($query) => $query->where('screen_code', $baseScreen)->orWhere(fn ($q) => $q->whereNull('screen_code')->where('code', $baseScreen)))
            ->orderBy('sort_order')->get();
    }

    /**
     * Tạo (hoặc cập nhật) bản quyền riêng của một màn hình cho một phân hệ. $copyGrants: vai trò đang có quyền gốc
     * được cấp bản riêng tương ứng (dùng khi nâng cấp để không ai mất quyền); thêm màn hình mới thì để trống.
     */
    public static function createAlias(string $scope, string $baseScreen, string $target, string $name, bool $copyGrants = true, array $viewAlsoFrom = [], bool $regrant = false, bool $custom = false): array
    {
        $db = DB::connection(config('database_domains.system_connection', 'mysql_system'));
        $order = (int) $db->table('permissions')->max('sort_order');
        $created = [];
        foreach (self::baseRows($db, $baseScreen) as $row) {
            // "Tách dịch vụ ngày cũ" dùng bản riêng của quyền Sang ngày nhưng không có chức năng No-show.
            if ($baseScreen === 'fo.night_audit' && $row->screen_type === 'feature') {
                continue;
            }
            // Kế hoạch phòng của Buồng phòng chỉ để xem; Sales không được giao phòng -> không tạo ô quyền thừa.
            if ($baseScreen === 'fo.room_plan' && $row->screen_type === 'feature'
                && (str_starts_with($scope, 'HK') || (str_starts_with($scope, 'SALE') && $row->action === 'checkin'))) {
                continue;
            }
            $code = self::aliasCode($baseScreen, $target, $row->code, $row->action);
            $values = [
                'name' => $row->name,
                'module' => str_starts_with($scope, 'HK') ? 'HK' : ($row->module ?: 'FO'),
                'application_code' => $row->application_code,
                'screen_code' => $target,
                'screen_name' => $name,
                'action' => $row->action ?: 'view',
                'screen_type' => $row->screen_type ?: 'screen',
                // Màn thêm bằng "+ Thêm màn hình" (hoặc mở ở Cấu hình menu cũ) xóa được; màn có sẵn của phân hệ thì không.
                'is_custom' => $custom,
                'alias_of' => $row->code,
                'alias_scope' => $scope,
                'updated_at' => now(),
            ];
            $id = $db->table('permissions')->where('code', $code)->value('id');
            $isNew = ! $id;
            if ($id) {
                $db->table('permissions')->where('id', $id)->update($values);
            } else {
                $id = $db->table('permissions')->insertGetId($values + ['code' => $code, 'sort_order' => ++$order, 'created_at' => now()]);
                $created[] = $code;
            }
            if ($copyGrants && ($isNew || $regrant)) {
                $sources = [$row->code];
                if (($row->action ?: 'view') === 'view') {
                    $sources = array_merge($sources, $viewAlsoFrom);
                }
                self::grantLike($db, $id, $sources);
            }
        }
        self::forget();

        return $created;
    }

    /** Màn hình mới chưa có quyền gốc: tạo quyền và cấp sẵn cho vai trò đang có mã nguồn. */
    public static function createScreen(string $screen, string $module, string $name, array $actions, bool $regrant = false): void
    {
        $db = DB::connection(config('database_domains.system_connection', 'mysql_system'));
        $order = (int) $db->table('permissions')->max('sort_order');
        $application = $db->table('permissions')->where('code', 'like', strtolower($module) . '.%')->value('application_code') ?: 'PMS';
        foreach ($actions as $action => $definition) {
            [$label, $sources] = $definition;
            $dbAction = $definition[2] ?? $action;
            $code = $screen . '.' . $action;
            if ($existing = $db->table('permissions')->where('code', $code)->value('id')) {
                $db->table('permissions')->where('id', $existing)->update([
                    'name' => $label,
                    'screen_name' => $name,
                    'action' => $dbAction,
                    'updated_at' => now(),
                ]);
                if ($regrant) {
                    self::grantLike($db, $existing, $sources);
                }
                continue;
            }
            $id = $db->table('permissions')->insertGetId([
                'code' => $code, 'name' => $label, 'module' => $module, 'application_code' => $application,
                'screen_code' => $screen, 'screen_name' => $name, 'action' => $dbAction, 'screen_type' => 'screen',
                'is_custom' => false, 'sort_order' => ++$order, 'created_at' => now(), 'updated_at' => now(),
            ]);
            self::grantLike($db, $id, $sources);
        }
    }

    private static function grantLike($db, int $permissionId, array $sourceCodes): void
    {
        $sourceIds = $db->table('permissions')->whereIn('code', $sourceCodes)->pluck('id');
        if ($sourceIds->isEmpty()) {
            return;
        }
        $schema = Schema::connection($db->getName());
        if ($schema->hasTable('branch_role_permissions')) {
            $pairs = $db->table('branch_role_permissions')->whereIn('permission_id', $sourceIds)
                ->get(['system_branch_id', 'role_id'])->unique(fn ($row) => $row->system_branch_id . ':' . $row->role_id);
            foreach ($pairs as $pair) {
                $key = ['system_branch_id' => $pair->system_branch_id, 'role_id' => $pair->role_id, 'permission_id' => $permissionId];
                if (! $db->table('branch_role_permissions')->where($key)->exists()) {
                    $db->table('branch_role_permissions')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
        if ($schema->hasTable('role_permissions')) {
            foreach ($db->table('role_permissions')->whereIn('permission_id', $sourceIds)->distinct()->pluck('role_id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }

    /** Tạo đủ quyền theo phân hệ (gọi từ migration và RbacMatrixSeeder; chạy lại nhiều lần không sao). */
    public static function sync(bool $regrant = false): void
    {
        foreach (self::NEW_SCREENS as $screen => [$module, $name, $actions]) {
            self::createScreen($screen, $module, $name, $actions, $regrant);
        }
        self::mergeCreateMenuAddPermission();
        foreach (self::ALIASES as [$scope, $base, $target, $name, $viewAlsoFrom]) {
            self::createAlias($scope, $base, $target, $name, true, $viewAlsoFrom, $regrant);
        }
        self::syncMenuItems();
        self::forget();
    }

    private static function mergeCreateMenuAddPermission(): void
    {
        $db = DB::connection(config('database_domains.system_connection', 'mysql_system'));
        $db->transaction(function () use ($db): void {
            $legacy = $db->table('permissions')->where('code', 'hk.create_menu.create')->lockForUpdate()->first();
            if (! $legacy) {
                return;
            }

            $permissionId = $db->table('permissions')->where('code', 'hk.create_menu.add')->value('id');
            if (! $permissionId) {
                return;
            }

            self::grantLike($db, (int) $permissionId, [$legacy->code]);
            $db->table('permissions')->where('id', $legacy->id)->delete();
        });
    }

    /**
     * Màn đã mở ở Cấu hình menu (task 575, trước khi gộp vào "+ Thêm màn hình") mà phân hệ chưa có bản quyền riêng:
     * tạo bản riêng (xóa được) và cấp cho vai trò đang có quyền gốc để không ai mất quyền vào màn đó.
     */
    public static function syncMenuItems(): void
    {
        try {
            $items = \App\Models\ModuleMenuItem::query()->get(['module_route', 'tab', 'label']);
        } catch (\Throwable) {
            return;
        }
        $builtIn = array_map(fn ($alias) => $alias[0] . '|' . $alias[1], self::ALIASES);
        foreach ($items as $item) {
            $scope = self::ROUTES[$item->module_route] ?? null;
            $base = self::BORROWABLE[$item->tab] ?? null;
            if (! $scope || $scope === 'FO' || ! $base || in_array($scope . '|' . $base, $builtIn, true)) {
                continue;
            }
            $name = $item->label ?: (\App\Models\ModuleMenuItem::TABS[$item->tab] ?? $base);
            self::createAlias($scope, $base, self::PREFIX[$scope] . $base, $name, true, [], false, true);
        }
    }

    /** [đường dẫn phân hệ, tab] của màn đã thêm vào phân hệ (theo mã màn hình bản riêng), null nếu không phải. */
    public static function menuTabOf(string $screenCode): ?array
    {
        foreach (self::ROUTES as $route => $scope) {
            foreach (self::BORROWABLE as $tab => $base) {
                if ($scope !== 'FO' && $screenCode === self::PREFIX[$scope] . $base) {
                    return [$route, $tab];
                }
            }
        }

        return null;
    }

    /** [phạm vi => [mã gốc => mã riêng]]. Lưu trong container (mỗi request / mỗi test một bản). */
    public static function aliasMap(): array
    {
        if (app()->bound('module_screens.aliases')) {
            return app('module_screens.aliases');
        }
        $map = [];
        try {
            foreach (Permission::query()->whereNotNull('alias_scope')->get(['code', 'alias_of', 'alias_scope']) as $row) {
                $map[$row->alias_scope][$row->alias_of] = $row->code;
            }
        } catch (\Throwable) {
            $map = [];
        }
        app()->instance('module_screens.aliases', $map);

        return $map;
    }

    public static function forget(): void
    {
        app()->forgetInstance('module_screens.aliases');
    }

    /** Mã quyền thật cần kiểm tra khi đang ở phân hệ $module, màn hình (tab) $tab. */
    public static function resolve(string $code, ?string $module, ?string $tab = null): string
    {
        if (! $module) {
            return $code;
        }
        $map = self::aliasMap();
        if ($tab && isset($map["$module:$tab"][$code])) {
            return $map["$module:$tab"][$code];
        }

        return $map[$module][$code] ?? $code;
    }

    /** Phân hệ đang thao tác của request: chỉ Đặt phòng / Lễ tân / Buồng phòng, các trang khác không đổi mã. */
    public static function scopeOf(?Request $request): array
    {
        if (! $request) {
            return [null, null];
        }
        $raw = strtolower(trim((string) $request->header('X-Module', '')));
        $module = match ($raw) {
            'reservation', 'sale' => 'SALE',
            'frontdesk', 'fo' => 'FO',
            'housekeeping', 'hk' => 'HK',
            default => null,
        };
        $tab = trim((string) $request->header('X-Screen', '')) ?: ($module ? 'room-map' : null);

        return [$module, $tab];
    }

    public static function resolveForRequest(string $code): string
    {
        if (! app()->bound('request')) {
            return $code;
        }
        [$module, $tab] = self::scopeOf(app('request'));

        return self::resolve($code, $module, $tab);
    }
}
