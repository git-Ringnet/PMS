<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModuleMenuItem;
use App\Services\ActivityLogService;
use App\Support\SystemLogText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Task 575: cấu hình menu cho các module (thêm màn hình sang module khác, chỉ cho xem). */
class ModuleMenuItemController extends Controller
{
    /** Mọi user đăng nhập đọc được để dựng menu; quản trị (?all=1) xem cả dòng đang tắt. */
    public function index(Request $request)
    {
        $user = $request->user();
        $all = $request->boolean('all') && $user->isAdmin();

        $rows = ModuleMenuItem::query()
            ->when(! $all, fn ($query) => $query->where('is_active', true))
            ->orderBy('module_route')->orderBy('sort_order')->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rows,
            'catalog' => ['modules' => ModuleMenuItem::MODULES, 'tabs' => ModuleMenuItem::TABS],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'module_route' => ['required', Rule::in(ModuleMenuItem::MODULES)],
            'tab' => ['required', Rule::in(array_keys(ModuleMenuItem::TABS)),
                Rule::unique((new ModuleMenuItem)->getConnectionName() . '.module_menu_items')->where('module_route', $request->input('module_route'))],
            'label' => 'nullable|string|max:120',
            'access_mode' => ['required', Rule::in(ModuleMenuItem::MODES)],
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ], [
            'tab.unique' => 'Màn hình này đã được cấu hình trong module đã chọn.',
            'module_route.in' => 'Module không hợp lệ.',
            'tab.in' => 'Màn hình không nằm trong danh sách cho phép mở sang module khác.',
        ]);

        $validated['is_active'] ??= true;
        $validated['sort_order'] ??= (int) ModuleMenuItem::where('module_route', $validated['module_route'])->max('sort_order') + 1;
        $item = ModuleMenuItem::create($validated);

        ActivityLogService::record('Add', $this->describe('Thêm', $item), $this->logContext($item), $request);

        return response()->json(['success' => true, 'data' => $item], 201);
    }

    public function update(Request $request, ModuleMenuItem $moduleMenuItem)
    {
        $validated = $request->validate([
            'label' => 'nullable|string|max:120',
            'access_mode' => ['sometimes', Rule::in(ModuleMenuItem::MODES)],
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0',
        ]);
        $moduleMenuItem->update($validated);

        ActivityLogService::record('Modify', $this->describe('Sửa', $moduleMenuItem), $this->logContext($moduleMenuItem), $request);

        return response()->json(['success' => true, 'data' => $moduleMenuItem->fresh()]);
    }

    public function destroy(Request $request, ModuleMenuItem $moduleMenuItem)
    {
        $moduleMenuItem->delete();

        ActivityLogService::record('Delete', $this->describe('Xóa', $moduleMenuItem), $this->logContext($moduleMenuItem), $request);

        return response()->json(['success' => true, 'message' => 'Đã xóa cấu hình menu.']);
    }

    private function describe(string $verb, ModuleMenuItem $item): string
    {
        $mode = $item->access_mode === 'view_only' ? 'chỉ xem' : 'đầy đủ';
        $state = $item->is_active ? 'đang bật' : 'đang tắt';

        return "* {$verb} cấu hình menu: màn hình \"" . (ModuleMenuItem::TABS[$item->tab] ?? $item->tab) . "\" trong module {$item->module_route} ({$mode}, {$state})";
    }

    private function logContext(ModuleMenuItem $item): array
    {
        return ['screen' => SystemLogText::SCREEN_ROLES, 'target_type' => 'ModuleMenuItem', 'target_id' => $item->id, 'target_label' => ModuleMenuItem::TABS[$item->tab] ?? $item->tab];
    }
}
