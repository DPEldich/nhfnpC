<?php
declare(strict_types=1);

/**
 * Bootstrap trung tam cho ung dung nhfnpC.
 * - Nap cau hinh, khoi tao Session an toan, dang ky PSR-4 autoloader cho namespace App\.
 * - Cung cap cac ham helper nho gon cho View (e, url, asset, format_vnd, csrf_token, csrf_field).
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('VIEW_DIR', __DIR__ . '/Views');

$appConfig = require APP_ROOT . '/config/app.php';
$GLOBALS['app_config'] = $appConfig;

date_default_timezone_set($appConfig['timezone'] ?? 'Asia/Ho_Chi_Minh');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = APP_DIR . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

App\Core\ErrorHandler::register();

if (!function_exists('app_config')) {
    function app_config(string $key, mixed $default = null): mixed
    {
        return $GLOBALS['app_config'][$key] ?? $default;
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = rtrim((string) app_config('base_url', ''), '/');
        $clean = ltrim($path, '/');
        if ($clean === '') {
            return $base === '' ? '/' : $base . '/';
        }
        return ($base === '' ? '/' : $base . '/') . $clean;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url(ltrim($path, '/'));
    }
}

if (!function_exists('format_vnd')) {
    function format_vnd(int|float|string|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '0 ₫';
        }
        $num = (float) $amount;
        return ($num < 0 ? '−' : '') . number_format(abs($num), 0, ',', '.') . ' ₫';
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $value, string $fallback = '—'): string
    {
        if ($value === null || trim($value) === '') {
            return $fallback;
        }
        $ts = strtotime($value);
        return $ts === false ? $value : date('d/m/Y', $ts);
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(?string $value, string $fallback = '—'): string
    {
        if ($value === null || trim($value) === '') {
            return $fallback;
        }
        $ts = strtotime($value);
        return $ts === false ? $value : date('d/m/Y · H:i', $ts);
    }
}

if (!function_exists('format_currency_text')) {
    function format_currency_text(string $text): string
    {
        return (string) (preg_replace('/(\d)\s*đ(?![a-zà-ỹ])/iu', '$1 ₫', $text) ?? $text);
    }
}

if (!function_exists('is_opaque_image')) {
    function is_opaque_image(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }
        $clean = strtolower(parse_url($path, PHP_URL_PATH) ?: $path);
        if (str_ends_with($clean, '.jpg') || str_ends_with($clean, '.jpeg')) {
            return true;
        }
        $base = basename($clean);
        return in_array($base, [
            'cpu-amd-ryzen-7-7800x3d.png',
            'chuot-logitech-g304-lightspeed-black.png',
            'ban-phim-co-dareu-ek104-black.png',
            'case-deepcool-ch370-matx-black.webp',
            'case-deepcool-ch370-matx-white.webp',
            'cooler-deepcool-assassin-iv.webp',
        ], true);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return App\Core\Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return App\Core\Csrf::field();
    }
}
