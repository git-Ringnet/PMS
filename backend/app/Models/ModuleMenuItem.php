<?php

namespace App\Models;

use App\Models\Concerns\UsesSystemConnection;
use Illuminate\Database\Eloquent\Model;

/** Task 575: màn hình (tab) mở thêm / đổi chế độ trong một module. */
class ModuleMenuItem extends Model
{
    use UsesSystemConnection;

    public const MODULES = ['/reservation', '/frontdesk', '/housekeeping'];

    /** Màn hình cho phép mở ở module khác (khóa tab dùng trong đường dẫn). */
    public const TABS = [
        'room-map' => 'Sơ đồ phòng',
        'room-plan' => 'Kế hoạch phòng',
        'available' => 'Phòng trống',
        'search' => 'Tìm kiếm chung',
        'history' => 'Lịch sử thao tác',
    ];

    public const MODES = ['view_only', 'full'];

    protected $table = 'module_menu_items';

    protected $fillable = ['module_route', 'tab', 'label', 'access_mode', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
