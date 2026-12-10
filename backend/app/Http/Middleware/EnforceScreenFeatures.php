<?php

namespace App\Http\Middleware;

use App\Support\ScreenFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phân quyền chức năng trong màn hình (call khách 08/12): API gọi từ một màn hình (header X-Screen) mà thuộc
 * một chức năng của màn đó thì xét đúng quyền chức năng (vd fo.bill.hk_service), thay cho quyền chung của API.
 * Bỏ tích chức năng nào trong bảng phân quyền thì chặn đúng chức năng đó, kể cả khi user có quyền ở module khác.
 */
class EnforceScreenFeatures
{
    public const GRANTED = '_screen_feature_granted';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $codes = ScreenFeatures::codesFor($request);
        if (!$user || $codes === null || $user->isSuperAdmin()) {
            return $next($request);
        }

        $branchId = $request->attributes->get('_branch_id');
        foreach ($codes as $code) {
            if ($user->hasPermission($code, $branchId)) {
                $request->attributes->set(self::GRANTED, true);

                return $next($request);
            }
        }

        return response()->json([
            'success' => false,
            'code' => 'NO_FEATURE_PERMISSION',
            'message' => 'Bạn không có quyền: ' . ScreenFeatures::label($codes[0]) . '.',
            'required_permissions' => $codes,
        ], 403);
    }
}
