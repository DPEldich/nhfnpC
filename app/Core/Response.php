<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Chuan hoa dau ra JSON Envelope cho AJAX/API va dieu huong HTTP.
 */
final class Response
{
    public static function json(
        bool $ok,
        mixed $data = null,
        string $message = '',
        int $status = 200,
        array $meta = [],
        array $errors = []
    ): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'      => $ok,
            'message' => $message,
            'data'    => $data,
            'meta'    => (object) $meta,
            'errors'  => (object) $errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok(mixed $data = null, string $message = 'Thành công', array $meta = []): never
    {
        self::json(true, $data, $message, 200, $meta);
    }

    public static function error(string $message, int $status = 400, array $errors = []): never
    {
        self::json(false, null, $message, $status, [], $errors);
    }

    public static function redirect(string $path, int $status = 302): never
    {
        $target = preg_match('#^https?://#i', $path) ? $path : url($path);
        header('Location: ' . $target, true, $status);
        exit;
    }
}
