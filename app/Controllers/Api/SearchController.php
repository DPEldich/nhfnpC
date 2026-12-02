<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Data\MockData;

final class SearchController
{
    public function index(): void
    {
        $query = Request::get('q', '');
        if (!is_string($query) || mb_strlen($query) > 150) {
            Response::error('Từ khóa không hợp lệ.', 422);
        }
        $query = trim($query);
        $items = [];
        foreach (MockData::products() as $product) {
            if ($product['is_active'] && $query !== '' && mb_stripos($product['name'], $query) !== false) {
                $variant = $product['default_variant'];
                $items[] = [
                    'id' => $product['id'], 'url' => url('product.php?slug=' . $product['slug']), 'name' => $product['name'],
                    'image_url' => asset($variant['image_url']),
                    'price' => $variant['sale_price'] ?? $variant['price'],
                ];
            }
        }
        Response::ok(['items' => $items]);
    }
}
