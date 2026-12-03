<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Ranh gioi xu ly ngoai le tap trung cho HTTP request (khong can thiep CLI).
 * Tra ve HTTP 500 da khu nhay cam (JSON envelope cho AJAX/API, HTML sach cho trinh duyet)
 * va ghi log chan doan an toan tren server.
 */
final class ErrorHandler
{
    public const PUBLIC_MESSAGE = 'Hệ thống đang gặp sự cố tạm thời. Vui lòng thử lại sau.';

    public static function register(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        set_exception_handler([self::class, 'handleException']);
    }

    public static function handleException(Throwable $e): never
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $method = Request::method();
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '/';
        $asJson = Request::isAjax() || self::isApiPath($path);
        $payload = self::buildResponse($e, $asJson, $method, $path);

        error_log($payload['log']);

        if (!headers_sent()) {
            http_response_code($payload['status']);
            header('Content-Type: ' . $payload['content_type']);
        }
        echo $payload['body'];
        exit(1);
    }

    public static function buildResponse(Throwable $e, bool $asJson, string $method = 'GET', string $path = '/'): array
    {
        $ref = bin2hex(random_bytes(4));
        $log = sprintf(
            '[nhfnpC][500][ref=%s] %s %s — %s: %s in %s:%d',
            $ref,
            strtoupper($method),
            $path,
            get_class($e),
            self::sanitizeMessage($e->getMessage()),
            $e->getFile(),
            $e->getLine()
        );

        if ($asJson) {
            return [
                'status' => 500,
                'content_type' => 'application/json; charset=utf-8',
                'body' => (string) json_encode([
                    'ok' => false,
                    'message' => self::PUBLIC_MESSAGE,
                    'data' => null,
                    'meta' => (object) [],
                    'errors' => (object) [],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'log' => $log,
                'ref' => $ref,
            ];
        }

        $home = function_exists('url') ? url('index.php') : '/';
        $safeMsg = htmlspecialchars(self::PUBLIC_MESSAGE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeHome = htmlspecialchars($home, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeRef = htmlspecialchars($ref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = <<<HTML
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>500 — Sự cố hệ thống | nhfnpC</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#F5F5F7;color:#1D1D1F;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text","Be Vietnam Pro",sans-serif;padding:24px}
main{max-width:460px;width:100%;background:#FFFFFF;border:1px solid rgba(0,0,0,.08);border-radius:18px;padding:32px;text-align:center}
h1{margin:0 0 8px;font-size:24px;font-weight:600}
p{margin:0 0 20px;color:#6E6E73;line-height:1.5}
small{display:block;margin-bottom:20px;color:#6E6E73}
a{display:inline-block;padding:10px 20px;border-radius:999px;background:#0071E3;color:#FFFFFF;text-decoration:none;font-weight:500}
</style>
</head>
<body>
<main role="alert">
<h1>Đã xảy ra sự cố hệ thống</h1>
<p>{$safeMsg}</p>
<small>Mã tham chiếu: {$safeRef}</small>
<a href="{$safeHome}">Quay về trang chủ</a>
</main>
</body>
</html>
HTML;

        return [
            'status' => 500,
            'content_type' => 'text/html; charset=utf-8',
            'body' => $html,
            'log' => $log,
            'ref' => $ref,
        ];
    }

    public static function sanitizeMessage(string $message): string
    {
        $clean = preg_replace('/[\r\n\t]+/', ' ', $message) ?? $message;
        $clean = preg_replace(
            '/(password|passwd|secret|token|csrf|authorization|cookie|hash)\s*([=:]\s*)(\'[^\']*\'|"[^"]*"|\S+)/iu',
            '$1$2[REDACTED]',
            $clean
        ) ?? $clean;
        $clean = preg_replace('/\b[a-f0-9]{32,64}\b/i', '[REDACTED_HEX]', $clean) ?? $clean;
        if (mb_strlen($clean, 'UTF-8') > 400) {
            $clean = mb_substr($clean, 0, 400, 'UTF-8') . '...';
        }
        return trim($clean);
    }

    private static function isApiPath(string $path): bool
    {
        return (bool) preg_match('#(?:^|/)api/#', $path);
    }
}
