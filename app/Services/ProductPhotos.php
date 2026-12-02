<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{DemoStore, ProductCatalog};
use DomainException;

final class ProductPhotos
{
    private array $created = [];

    public function upload(array $files): array
    {
        $photos = [];
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $errors = $files['error'] ?? [];
        if (!is_array($errors)) throw new DomainException('Danh sách ảnh không hợp lệ.');
        foreach ($errors as $key => $error) {
            $temp = $files['tmp_name'][$key] ?? '';
            if ($error !== UPLOAD_ERR_OK || !is_string($temp) || !is_uploaded_file($temp)
                || filesize($temp) > app_config('upload_max')) throw new DomainException('Ảnh tải lên phải nhỏ hơn hoặc bằng 5 MB.');
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temp);
            if (!isset($extensions[$mime]) || (@getimagesize($temp)['mime'] ?? '') !== $mime)
                throw new DomainException('Chỉ chấp nhận ảnh JPG, PNG hoặc WebP hợp lệ.');
            $dir = APP_ROOT . '/uploads/products';
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new DomainException('Không tạo được thư mục ảnh.');
            $path = 'uploads/products/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
            if (!move_uploaded_file($temp, APP_ROOT . '/' . $path)) throw new DomainException('Không thể lưu ảnh sản phẩm.');
            $this->created[] = $photos[$key] = $path;
        }
        return $photos;
    }

    /** Keep gallery files referenced by another SKU or by a saved invoice. */
    public static function discardUnused(array $paths): void
    {
        $uploads = array_filter($paths, static fn ($path) => is_string($path)
            && preg_match('~^uploads/products/[a-f0-9]{32}\.(jpg|png|webp)$~D', $path));
        if (!$uploads) return;
        $used = array_merge(array_column(ProductCatalog::rows('product_images'), 'image_url'),
            array_column(ProductCatalog::rows('product_variants'), 'image_url'));
        foreach (DemoStore::rows('orders') as $order) array_push($used, ...array_column($order['items'], 'image_url'));
        foreach (array_unique(array_diff($uploads, $used)) as $path) {
            if (is_file(APP_ROOT . '/' . $path)) unlink(APP_ROOT . '/' . $path);
        }
    }

    public function rollback(): void
    {
        foreach ($this->created as $path) unlink(APP_ROOT . '/' . $path);
    }
}
