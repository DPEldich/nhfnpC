<?php
declare(strict_types=1);

namespace App\Data;

use RuntimeException;

/** Persistent additions to the UI fixtures. Files live outside the document root. */
final class DemoStore
{
    private static function path(string $table): string
    {
        $owner = function_exists('posix_geteuid') ? posix_geteuid() : get_current_user();
        $dir = sys_get_temp_dir() . '/nhfnpc-demo-' . substr(hash('sha256', APP_ROOT . $owner), 0, 16);
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
            throw new RuntimeException('Không mở được kho dữ liệu demo.');
        }
        return $dir . '/' . $table . '.json';
    }

    public static function rows(string $table): array
    {
        $path = self::path($table);
        if (!is_file($path)) return [];
        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Serialize uniqueness checks and publish a complete snapshot with an atomic rename. */
    public static function update(string $table, callable $change): mixed
    {
        return self::withLock($table, LOCK_EX, static function () use ($table, $change) {
            $path = self::path($table);
            $rows = self::rows($table);
            $result = $change($rows);
            $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $temp = tempnam(dirname($path), 'save-');
            try {
                if (!$temp || file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $path)) {
                    throw new RuntimeException('Không lưu được dữ liệu. Vui lòng thử lại.');
                }
                return $result;
            } finally {
                if ($temp && is_file($temp)) unlink($temp);
            }
        });
    }

    public static function withLock(string $table, int $mode, callable $operation): mixed
    {
        $lock = fopen(self::path($table) . '.lock', 'c');
        if (!$lock || !flock($lock, $mode)) throw new RuntimeException('Không khóa được kho dữ liệu demo.');
        try {
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
