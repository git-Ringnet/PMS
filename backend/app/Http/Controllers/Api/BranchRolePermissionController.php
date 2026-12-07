<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BranchRolePermission;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BranchRolePermissionController extends Controller
{
    public function matrix(Request $request, Role $role)
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $validated = $request->validate([
            'system_branch_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists($system . '.system_branches', 'id')],
            'application_code' => 'nullable|string|max:20',
        ]);
        $applicationCode = strtoupper($validated['application_code'] ?? config('database_domains.default_application_code'));
        $selectedIds = BranchRolePermission::query()
            ->where('system_branch_id', $validated['system_branch_id'])
            ->where('role_id', $role->id)
            ->pluck('permission_id');

        $permissions = Permission::query()
            ->where('application_code', $applicationCode)
            ->orderBy('module')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Permission $permission) => [
                ...$permission->toArray(),
                'granted' => $selectedIds->contains($permission->id),
            ])
            ->groupBy('module');

        return response()->json([
            'success' => true,
            'data' => [
                'role' => $role,
                'system_branch_id' => (int) $validated['system_branch_id'],
                'application_code' => $applicationCode,
                'permissions' => $permissions,
            ],
        ]);
    }

    public function sync(Request $request, Role $role)
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $validated = $request->validate([
            'system_branch_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists($system . '.system_branches', 'id')],
            'application_code' => 'nullable|string|max:20',
            'permission_ids' => 'present|array',
            'permission_ids.*' => ['integer', \Illuminate\Validation\Rule::exists($system . '.permissions', 'id')],
        ]);
        $applicationCode = strtoupper($validated['application_code'] ?? config('database_domains.default_application_code'));
        $selectedPermissions = Permission::query()
            ->where('application_code', $applicationCode)
            ->whereIn('id', $validated['permission_ids'])
            ->get(['id', 'screen_code', 'action']);

        // Quyền Add/Edit/Delete luôn kéo theo View của cùng màn hình.
        $requiredViewIds = Permission::query()
            ->where('application_code', $applicationCode)
            ->where('action', 'view')
            ->whereIn('screen_code', $selectedPermissions->where('action', '!=', 'view')->pluck('screen_code')->filter())
            ->pluck('id');
        $validIds = $selectedPermissions->pluck('id')->merge($requiredViewIds)->unique();
        $beforeIds = BranchRolePermission::query()
            ->where('system_branch_id', $validated['system_branch_id'])
            ->where('role_id', $role->id)
            ->whereIn('permission_id', Permission::where('application_code', $applicationCode)->pluck('id'))
            ->pluck('permission_id');

        DB::connection($system)->transaction(function () use ($system, $role, $validated, $validIds, $applicationCode) {
            $applicationPermissionIds = Permission::where('application_code', $applicationCode)->pluck('id');
            BranchRolePermission::query()
                ->where('system_branch_id', $validated['system_branch_id'])
                ->where('role_id', $role->id)
                ->whereIn('permission_id', $applicationPermissionIds)
                ->delete();

            foreach ($validIds as $permissionId) {
                BranchRolePermission::create([
                    'system_branch_id' => $validated['system_branch_id'],
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                ]);
            }
        });

        // Checklist TC_HT_06 dòng 33: một dòng log tổng hợp quyền cấp thêm / bỏ, ghi bằng tên màn hình.
        \App\Services\ActivityLogService::record('Modify', \App\Support\SystemLogText::rolePermissionSync(
            $role, (int) $validated['system_branch_id'], $applicationCode, $beforeIds->map(fn ($id) => (int) $id), $validIds->map(fn ($id) => (int) $id)->values()
        ), ['screen' => \App\Support\SystemLogText::SCREEN_ROLES, 'target_type' => 'Role', 'target_id' => $role->id, 'target_label' => $role->name], $request);

        return response()->json(['success' => true, 'message' => 'Đã lưu phân quyền theo chi nhánh.']);
    }

    public function storeScreen(Request $request)
    {
        $validated = $request->validate([
            'application_code' => 'required|string|max:20',
            'module' => 'required|string|max:20',
            'screen_code' => 'required|string|max:50',
            'screen_name' => 'required|string|max:120',
            'path' => 'nullable|string|max:150',
            'screen_type' => 'required|in:screen,report,feature',
        ]);

        $appCode = strtoupper($validated['application_code']);
        $rawScreen = Str::lower($validated['screen_code']);
        $modulePrefix = Str::lower($validated['module']);
        $baseScreen = str_starts_with($rawScreen, $modulePrefix . '.') ? $rawScreen : $modulePrefix . '.' . $rawScreen;

        $appPrefix = Str::lower($appCode);
        $created = [];
        foreach (['view', 'add', 'edit', 'delete'] as $action) {
            $defaultApplication = strtoupper(config('database_domains.default_application_code'));
            $code = ($appCode === $defaultApplication || str_starts_with($baseScreen, $appPrefix . '.'))
                ? $baseScreen . '.' . $action
                : $appPrefix . '.' . $baseScreen . '.' . $action;

            $created[] = Permission::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $validated['screen_name'] . ' - ' . ucfirst($action),
                    'module' => strtoupper($validated['module']),
                    'description' => null,
                    'application_code' => $appCode,
                    'screen_code' => $baseScreen,
                    'screen_name' => $validated['screen_name'],
                    'path' => $validated['path'] ?? null,
                    'action' => $action,
                    'screen_type' => $validated['screen_type'],
                    'sort_order' => (int) Permission::max('sort_order') + 1,
                    'is_custom' => true,
                ]
            );
        }

        return response()->json(['success' => true, 'data' => $created], 201);
    }

    /** Task 574: danh sách màn hình phân quyền (xem lại màn hình đã có, có bao nhiêu vai trò đang dùng). */
    public function screens(Request $request)
    {
        $applicationCode = $request->filled('application_code') ? strtoupper($request->input('application_code')) : null;
        $permissions = Permission::query()
            ->whereNotNull('screen_code')
            ->when($applicationCode, fn ($query) => $query->where('application_code', $applicationCode))
            ->orderBy('module')->orderBy('sort_order')
            ->get();

        $roleCounts = BranchRolePermission::query()
            ->whereIn('permission_id', $permissions->pluck('id'))
            ->get(['role_id', 'permission_id'])
            ->groupBy('permission_id');

        $data = $permissions->groupBy('screen_code')->map(function ($rows, $screenCode) use ($roleCounts) {
            $first = $rows->first();
            $roleIds = $rows->flatMap(fn ($row) => ($roleCounts[$row->id] ?? collect())->pluck('role_id'))->unique();

            return [
                'screen_code' => $screenCode,
                'screen_name' => $first->screen_name,
                'module' => $first->module,
                'application_code' => $first->application_code,
                'path' => $first->path,
                'screen_type' => $first->screen_type,
                'actions' => $rows->pluck('action')->unique()->values()->all(),
                'role_count' => $roleIds->count(),
                'is_custom' => $rows->contains(fn ($row) => (bool) $row->is_custom),
            ];
        })->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function updateScreen(Request $request, string $screenCode)
    {
        $validated = $request->validate([
            'screen_name' => 'required|string|max:120',
            'path' => 'nullable|string|max:150',
            'screen_type' => 'nullable|in:screen,report,feature',
        ]);
        $rows = Permission::where('screen_code', $screenCode)->get();
        abort_if($rows->isEmpty(), 404, 'Không tìm thấy màn hình.');

        $before = $rows->first();
        foreach ($rows as $row) {
            $row->update([
                'screen_name' => $validated['screen_name'],
                'path' => $validated['path'] ?? null,
                'screen_type' => $validated['screen_type'] ?? $row->screen_type,
            ]);
        }

        \App\Services\ActivityLogService::record('Modify', "* Sửa màn hình phân quyền \"{$screenCode}\": \"{$before->screen_name}\" → \"{$validated['screen_name']}\"",
            ['screen' => \App\Support\SystemLogText::SCREEN_ROLES, 'target_type' => 'Permission', 'target_id' => $before->id, 'target_label' => $validated['screen_name']], $request);

        return response()->json(['success' => true, 'message' => 'Đã cập nhật màn hình.']);
    }

    public function destroyScreen(Request $request, string $screenCode)
    {
        $rows = Permission::where('screen_code', $screenCode)->get();
        abort_if($rows->isEmpty(), 404, 'Không tìm thấy màn hình.');

        if (! $rows->contains(fn ($row) => (bool) $row->is_custom)) {
            return response()->json([
                'success' => false,
                'message' => 'Màn hình mặc định của hệ thống đang được dùng để kiểm tra quyền nên không xóa được. Có thể sửa tên hoặc bỏ tích quyền ở từng vai trò.',
            ], 403);
        }

        $ids = $rows->pluck('id');
        $roleCount = BranchRolePermission::whereIn('permission_id', $ids)->distinct()->count('role_id');
        if ($roleCount > 0 && ! $request->boolean('force')) {
            return response()->json([
                'success' => false,
                'message' => "Màn hình đang được cấp cho {$roleCount} vai trò. Xóa sẽ gỡ quyền này khỏi các vai trò đó.",
                'role_count' => $roleCount,
            ], 422);
        }

        $system = config('database_domains.system_connection', 'mysql_system');
        $screenName = $rows->first()->screen_name;
        DB::connection($system)->transaction(function () use ($ids) {
            BranchRolePermission::whereIn('permission_id', $ids)->delete();
            DB::connection(config('database_domains.system_connection', 'mysql_system'))->table('role_permissions')->whereIn('permission_id', $ids)->delete();
            Permission::whereIn('id', $ids)->delete();
        });

        \App\Services\ActivityLogService::record('Delete', "* Xóa màn hình phân quyền \"{$screenCode}\" ({$screenName})",
            ['screen' => \App\Support\SystemLogText::SCREEN_ROLES, 'target_type' => 'Permission', 'target_id' => $ids->first(), 'target_label' => $screenName], $request);

        return response()->json(['success' => true, 'message' => 'Đã xóa màn hình.']);
    }

    public function copyRole(Request $request, Role $sourceRole)
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', \Illuminate\Validation\Rule::unique($system . '.roles', 'code')],
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'system_branch_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists($system . '.system_branches', 'id')],
            'application_code' => 'nullable|string|max:20',
        ], [
            // Checklist TC_HT_04 dòng 24: báo lỗi rõ ràng để màn Copy phân quyền không im lặng.
            'code.required' => 'Vui lòng nhập Mã quyền mới.',
            'code.max' => 'Mã quyền mới tối đa 30 ký tự.',
            'code.unique' => "Mã quyền \"{$request->input('code')}\" đã tồn tại, vui lòng nhập mã khác.",
            'name.required' => 'Vui lòng nhập Tên quyền mới.',
            'name.max' => 'Tên quyền mới tối đa 100 ký tự.',
            'system_branch_id.required' => 'Vui lòng chọn chi nhánh.',
        ]);

        $newRole = DB::connection($system)->transaction(function () use ($sourceRole, $validated) {
            $role = Role::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? $sourceRole->description,
                'level' => $sourceRole->level,
                'department_scope' => $sourceRole->department_scope,
                'is_active' => true,
                'allow_historical_date_actions' => $sourceRole->allow_historical_date_actions,
            ]);

            $applicationCode = strtoupper($validated['application_code'] ?? config('database_domains.default_application_code'));
            $permissionIds = BranchRolePermission::query()
                ->where('system_branch_id', $validated['system_branch_id'])
                ->where('role_id', $sourceRole->id)
                ->whereIn('permission_id', Permission::where('application_code', $applicationCode)->pluck('id'))
                ->pluck('permission_id');

            foreach ($permissionIds as $permissionId) {
                BranchRolePermission::create([
                    'system_branch_id' => $validated['system_branch_id'],
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                ]);
            }

            return $role;
        });

        $copied = BranchRolePermission::where('role_id', $newRole->id)->where('system_branch_id', $validated['system_branch_id'])->count();
        \App\Services\ActivityLogService::record('Add', \App\Support\SystemLogText::roleCopy(
            $sourceRole, $newRole, (int) $validated['system_branch_id'], strtoupper($validated['application_code'] ?? config('database_domains.default_application_code')), $copied
        ), ['screen' => \App\Support\SystemLogText::SCREEN_ROLES, 'target_type' => 'Role', 'target_id' => $newRole->id, 'target_label' => $newRole->name], $request);

        return response()->json(['success' => true, 'data' => $newRole], 201);
    }
}
