<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Bao ve CSRF cho Form POST va AJAX Fetch (X-CSRF-Token).
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION[self::SESSION_KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $provided = null): bool
    {
        $sessionToken = $_SESSION[self::SESSION_KEY] ?? '';
        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        $candidate = $provided
            ?? Request::header('X-CSRF-Token')
            ?? (is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '');

        return $candidate !== '' && hash_equals($sessionToken, $candidate);
    }
}
