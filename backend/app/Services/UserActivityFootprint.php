<?php

namespace App\Services;

use App\Models\SystemBranch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Task 573 (note 03/12): nhân viên đã có phát sinh thao tác trên hệ thống thì không được xóa.
 * Phát sinh = có log thao tác (trừ đăng nhập/đăng xuất), hoặc là người tạo đăng ký / người post bill,
 * ở chi nhánh đang dùng hoặc bất kỳ chi nhánh nào khác.
 */
class UserActivityFootprint
{
    private const NON_OPERATION_ACTIONS = ['login', 'login_failed', 'logout'];

    public static function exists(User $user): bool
    {
        foreach (self::connections() as $connection) {
            try {
                if (self::existsOn($connection, $user)) {
                    return true;
                }
            } catch (\Throwable $e) {
                // Không kiểm được chi nhánh nào thì coi như đã có phát sinh để không xóa nhầm.
                Log::warning("UserActivityFootprint: không kiểm được kết nối {$connection}: {$e->getMessage()}");

                return true;
            }
        }

        return false;
    }

    /** Kết nối chi nhánh đang dùng + kết nối của mọi chi nhánh khai báo trong hệ thống. */
    private static function connections(): array
    {
        $connections = [DB::getDefaultConnection()];
        try {
            $connections = array_merge($connections, SystemBranch::query()
                ->whereNotNull('db_connection')->where('db_connection', '!=', '')
                ->pluck('db_connection')->all());
        } catch (\Throwable $e) {
            Log::warning('UserActivityFootprint: không đọc được danh sách chi nhánh: '.$e->getMessage());
        }

        return array_values(array_unique(array_filter($connections, fn ($c) => config("database.connections.{$c}") !== null)));
    }

    private static function existsOn(string $connection, User $user): bool
    {
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);

        if ($schema->hasTable('activity_logs') && $db->table('activity_logs')
            ->where('user_id', $user->id)
            ->whereNotIn('action', self::NON_OPERATION_ACTIONS)
            ->exists()) {
            return true;
        }

        $username = trim((string) $user->username);
        if ($username === '') {
            return false;
        }

        foreach ([['bookings', 'created_by'], ['service_bills', 'Username'], ['service_bills', 'CreatedUser']] as [$table, $column]) {
            if ($schema->hasTable($table) && $schema->hasColumn($table, $column)
                && $db->table($table)->where($column, $username)->exists()) {
                return true;
            }
        }

        return false;
    }
}
