<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Task 575: màn hình mở ở chế độ "chỉ xem" (cấu hình menu) gửi header X-Screen-Mode: view-only.
 * Mọi request thay đổi dữ liệu phát sinh từ màn đó bị từ chối ở API, dù người dùng có quyền thao tác ở màn gốc.
 */
class RejectViewOnlyScreenWrites
{
    /** Đường dẫn ghi nhưng không đổi dữ liệu nghiệp vụ (cài đặt cá nhân, xuất file, đăng xuất). */
    private const ALLOWED = ['api/user-settings', 'api/activity-logs/export', 'api/logout', 'api/broadcasting/auth'];

    public function handle(Request $request, Closure $next): Response
    {
        $viewOnly = strtolower((string) $request->header('X-Screen-Mode')) === 'view-only';

        if ($viewOnly && ! $request->isMethodSafe() && ! $request->is(...self::ALLOWED)) {
            return response()->json([
                'success' => false,
                'code' => 'VIEW_ONLY_SCREEN',
                'message' => 'Màn hình này đang ở chế độ chỉ xem, không thực hiện được thao tác thay đổi dữ liệu.',
            ], 403);
        }

        return $next($request);
    }
}
