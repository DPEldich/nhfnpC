<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Doc tham so GET, POST, JSON body va HTTP headers an toan.
 */
final class Request
{
    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public static function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    public static function string(string $key, string $default = '', string $source = 'get'): string
    {
        $bag = $source === 'post' ? $_POST : $_GET;
        return isset($bag[$key]) ? trim((string) $bag[$key]) : $default;
    }

    public static function int(string $key, int $default = 0, string $source = 'get'): int
    {
        $bag = $source === 'post' ? $_POST : $_GET;
        return isset($bag[$key]) && is_numeric($bag[$key]) ? (int) $bag[$key] : $default;
    }

    public static function json(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function header(string $name, ?string $default = null): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($_SERVER[$key]) ? trim((string) $_SERVER[$key]) : $default;
    }

    public static function isAjax(): bool
    {
        $xhr = strtolower((string) self::header('X-Requested-With', ''));
        $accept = strtolower((string) self::header('Accept', ''));
        return $xhr === 'xmlhttprequest' || str_contains($accept, 'application/json');
    }
}
