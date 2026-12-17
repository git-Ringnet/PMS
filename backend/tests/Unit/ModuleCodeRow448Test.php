<?php

namespace Tests\Unit;

use App\Support\ModuleCode;
use PHPUnit\Framework\TestCase;

/**
 * Dòng 448: module Báo cáo quản lý (/reports) lưu bookings.module = MANAGE,
 * nhưng các luật nghiệp vụ (cọc, chặn hủy, giao phòng, sửa giá) chạy như Lễ tân.
 */
class ModuleCodeRow448Test extends TestCase
{
    public function test_management_module_is_stored_as_manage(): void
    {
        foreach (['reports', 'manage', 'MANAGE', 'mgmt'] as $value) {
            $this->assertSame(ModuleCode::MANAGE, ModuleCode::normalize($value), $value);
        }
        $this->assertContains(ModuleCode::MANAGE, ModuleCode::allowed());
    }

    public function test_management_module_follows_front_desk_rules(): void
    {
        $this->assertSame(ModuleCode::FRONTDESK, ModuleCode::rule('MANAGE'));
        $this->assertSame(ModuleCode::FRONTDESK, ModuleCode::rule('reports'));
    }

    public function test_other_modules_keep_their_rules(): void
    {
        $this->assertSame(ModuleCode::FRONTDESK, ModuleCode::rule('frontdesk'));
        $this->assertSame(ModuleCode::RESERVATION, ModuleCode::rule('reservation'));
        $this->assertSame(ModuleCode::HOUSEKEEPING, ModuleCode::rule('housekeeping'));
        $this->assertSame(ModuleCode::RESERVATION, ModuleCode::rule(null));
        $this->assertSame(ModuleCode::FRONTDESK, ModuleCode::rule(null, ModuleCode::FRONTDESK));
    }
}
