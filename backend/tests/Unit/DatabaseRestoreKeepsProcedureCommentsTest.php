<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\DatabaseBackupController;
use Illuminate\Support\Facades\DB;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Khôi phục database phải giữ nguyên dòng ghi chú trong thủ tục,
 * vì có migration vá thủ tục theo đúng đoạn text (kể cả ghi chú).
 */
class DatabaseRestoreKeepsProcedureCommentsTest extends TestCase
{
    private const DUMP = <<<'SQL'
-- --------------------------------------------------------
-- Stored Procedures
-- --------------------------------------------------------

DELIMITER ;;
DROP PROCEDURE IF EXISTS `p_demo`;;
CREATE PROCEDURE `p_demo`()
BEGIN
    -- Return detail result
# ghi chú kiểu dấu thăng

    -- ghi chú kết thúc bằng dấu phân cách ;;
    SELECT 1;
END;;

DELIMITER ;
-- ghi chú ngoài thủ tục
SELECT 2;

SQL;

    private array $temp = [];

    protected function tearDown(): void
    {
        foreach ($this->temp as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function tempFile(string $content, string $suffix = '.sql'): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('pms_test_', true) . $suffix;
        file_put_contents($path, $content);
        $this->temp[] = $path;

        return $path;
    }

    private function invokePrivate(string $method, mixed ...$args): void
    {
        (new ReflectionMethod(DatabaseBackupController::class, $method))
            ->invoke(new DatabaseBackupController(), ...$args);
    }

    public function test_pdo_restore_keeps_comments_inside_procedure_body(): void
    {
        $sent = [];
        $connection = Mockery::mock();
        $connection->shouldReceive('statement')->andReturnTrue();
        $connection->shouldReceive('unprepared')->andReturnUsing(function (string $sql) use (&$sent) {
            $sent[] = $sql;

            return true;
        });
        DB::shouldReceive('connection')->andReturn($connection);

        $this->invokePrivate('executeRestoreViaPdoStream', 'any', $this->tempFile(self::DUMP));

        $this->assertCount(3, $sent, implode("\n=====\n", $sent));
        $this->assertSame('DROP PROCEDURE IF EXISTS `p_demo`', $sent[0]);
        $this->assertStringStartsWith('CREATE PROCEDURE', $sent[1]);
        $this->assertStringContainsString("    -- Return detail result\n# ghi chú kiểu dấu thăng\n\n", str_replace("\r", '', $sent[1]));
        $this->assertStringContainsString('-- ghi chú kết thúc bằng dấu phân cách ;;', $sent[1]);
        $this->assertStringEndsWith('END', $sent[1]);
        $this->assertSame('SELECT 2', $sent[2]);
    }

    public function test_cli_restore_tells_mysql_to_keep_comments(): void
    {
        $argsFile = $this->tempFile('', '.txt');
        if (PHP_OS_FAMILY === 'Windows') {
            $bin = $this->tempFile("@echo off\r\necho %* > \"{$argsFile}\"\r\n", '.bat');
        } else {
            $bin = $this->tempFile("#!/bin/sh\necho \"\$@\" > '{$argsFile}'\n", '.sh');
            chmod($bin, 0755);
        }

        $this->invokePrivate('executeRestoreViaCli', $bin, [
            'host' => '127.0.0.1', 'port' => '3306', 'username' => 'root', 'password' => '',
        ], $this->tempFile(self::DUMP), 'pms_demo');

        $this->assertStringContainsString('--comments', file_get_contents($argsFile));
    }
}
