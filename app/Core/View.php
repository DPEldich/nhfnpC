<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Bo render View + Layout + Partial gon nhe cho PHP thuan.
 */
final class View
{
    /**
     * Render trang view trong `app/Views/{view}.php`, boc ngoai bang `app/Views/layouts/{layout}.php`.
     */
    public static function render(string $view, array $data = [], ?string $layout = 'storefront'): void
    {
        $viewPath = self::resolvePath($view);
        $content = self::capture($viewPath, $data);

        if ($layout === null) {
            echo $content;
            return;
        }

        $layoutPath = self::resolvePath('layouts/' . $layout);
        echo self::capture($layoutPath, array_merge($data, ['content' => $content]));
    }

    /**
     * Nhung 1 partial tu `app/Views/partials/{partial}.php`.
     */
    public static function partial(string $partial, array $data = []): void
    {
        echo self::fragment($partial, $data);
    }

    public static function fragment(string $partial, array $data = []): string
    {
        return self::capture(self::resolvePath('partials/' . $partial), $data);
    }

    private static function resolvePath(string $relative): string
    {
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $relative), '/');
        $full = VIEW_DIR . '/' . $clean . '.php';
        if (!is_file($full)) {
            throw new RuntimeException('Khong tim thay file view: ' . $clean . '.php');
        }
        return $full;
    }

    private static function capture(string $filePath, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require $filePath;
        return (string) ob_get_clean();
    }
}
