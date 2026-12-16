<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dòng 406: bảo vệ thao tác ghi (thêm / sửa / xóa) của dữ liệu cấu hình.
 *
 * Request đọc (GET / HEAD / OPTIONS) đi qua vì danh mục cấu hình còn được dùng làm dữ liệu tra cứu
 * ở các màn hình nghiệp vụ (đặt phòng, lễ tân...). Request ghi kiểm tra như middleware 'permission'.
 *
 * Phân quyền màn hình 08/12: API thêm / sửa / xóa chuẩn (store / update / destroy) chỉ nhận đúng quyền của
 * thao tác đó (vd có quyền Thêm mà không có quyền Xóa thì không xóa được), khớp các ô Thêm / Sửa / Xóa trong bảng phân quyền.
 *
 * Dùng: ->middleware('permission.write:config.rooms.edit,system.setting')
 */
class RequireWritePermission
{
    private const ACTION_SUFFIXES = [
        'store' => ['add', 'create'],
        'update' => ['edit'],
        'destroy' => ['delete'],
    ];

    /** Task 603: thao tác ghi từ màn Tạo menu chỉ xét đúng ô Thêm / Sửa / Xóa của màn đó. */
    private const CREATE_MENU_ACTIONS = ['store' => 'add', 'importExcel' => 'add', 'update' => 'edit', 'bulkToggleActive' => 'edit', 'destroy' => 'delete'];

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        return app(RequirePermission::class)->handle($request, $next, ...self::forScreen($request, self::forAction($request, $permissions)));
    }

    private static function forScreen(Request $request, array $permissions): array
    {
        $action = self::CREATE_MENU_ACTIONS[$request->route()?->getActionMethod()] ?? null;
        $isMenuRoute = collect($permissions)->contains(fn ($permission) => str_starts_with($permission, 'hk.create_menu.'));
        if ($action === null || ! $isMenuRoute || trim((string) $request->header('X-Screen')) !== 'create-menu') {
            return $permissions;
        }

        $required = ['admin', 'system.setting', 'hk.create_menu.' . $action];
        if ($action === 'add') {
            $required[] = 'hk.create_menu.create';
        }
        return $required;
    }

    /** Bỏ các quyền Thêm / Sửa / Xóa không đúng thao tác của API resource; quyền khác (admin, *.manage...) giữ nguyên. */
    public static function forAction(Request $request, array $permissions): array
    {
        $method = $request->route()?->getActionMethod();
        $allowed = self::ACTION_SUFFIXES[$method] ?? null;
        if ($allowed === null) {
            return $permissions;
        }

        return array_values(array_filter($permissions, function ($permission) use ($allowed) {
            $suffix = substr(strrchr($permission, '.') ?: '', 1);
            $isAction = in_array($suffix, ['add', 'create', 'edit', 'delete'], true);

            return !$isAction || in_array($suffix, $allowed, true);
        }));
    }
}
