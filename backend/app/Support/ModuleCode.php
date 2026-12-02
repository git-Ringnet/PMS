<?php

namespace App\Support;

final class ModuleCode
{
    public const RESERVATION = 'SALE';
    public const FRONTDESK = 'FO';
    public const HOUSEKEEPING = 'HK';

    public static function normalize(?string $value, string $default = self::RESERVATION): string
    {
        return match (strtolower(trim((string) $value))) {
            'sale', 'reservation' => self::RESERVATION,
            'fo', 'frontdesk', 'reception' => self::FRONTDESK,
            'hk', 'housekeeping' => self::HOUSEKEEPING,
            default => $default,
        };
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
        return [self::RESERVATION, self::FRONTDESK, self::HOUSEKEEPING];
    }
}
