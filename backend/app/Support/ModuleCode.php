<?php

namespace App\Support;

final class ModuleCode
{
    public const RESERVATION = 'SALE';
    public const FRONTDESK = 'FO';
    public const HOUSEKEEPING = 'HK';
    // Dòng 448: module Báo cáo quản lý (/reports). Lưu riêng vào bookings.module, nghiệp vụ chạy như Lễ tân.
    public const MANAGE = 'MANAGE';

    public static function normalize(?string $value, string $default = self::RESERVATION): string
    {
        return match (strtolower(trim((string) $value))) {
            'sale', 'reservation' => self::RESERVATION,
            'fo', 'frontdesk', 'reception' => self::FRONTDESK,
            'hk', 'housekeeping' => self::HOUSEKEEPING,
            'manage', 'reports', 'mgmt' => self::MANAGE,
            default => $default,
        };
    }

    /**
     * Module dùng để áp luật nghiệp vụ: module Quản lý thao tác giống hệt Lễ tân (dòng 448),
     * chỉ khác giá trị lưu ở bookings.module.
     */
    public static function rule(?string $value, string $default = self::RESERVATION): string
    {
        $module = self::normalize($value, $default);

        return $module === self::MANAGE ? self::FRONTDESK : $module;
    }

    /**
     * Module mà request đang thao tác: header X-Module (frontend gửi theo đường dẫn) hoặc current_module.
     * Không có thông tin hoặc không nhận diện được thì trả về null (không coi là module nào).
     */
    public static function fromRequest(\Illuminate\Http\Request $request): ?string
    {
        $value = $request->header('X-Module') ?: $request->input('current_module');
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $module = self::normalize($value, '');

        return $module !== '' ? $module : null;
    }

    public static function allowed(): array
    {
        return [self::RESERVATION, self::FRONTDESK, self::HOUSEKEEPING, self::MANAGE];
    }
}
