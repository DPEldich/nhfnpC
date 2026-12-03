<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Models\ProductModel;

final class SearchController
{
    public function index(): void
    {
        $query = Request::get('q', '');
        if (!is_string($query) || mb_strlen($query) > 150) {
            Response::error('Từ khóa không hợp lệ.', 422);
        }
        $items = [];
        foreach (ProductModel::searchQuick($query, 20) as $row) {
            $items[] = [
                'id' => $row['id'],
                'url' => url('product.php?' . http_build_query([
                    'slug' => $row['slug'],
                    'sku' => $row['sku'],
                ])),
                'name' => $row['name'],
                'sku' => $row['sku'],
                'product_type' => $row['product_type'],
                'image_url' => asset($row['image_url']),
                'price' => $row['price'],
                'is_flash_sale' => $row['is_flash_sale'],
                'matching_variants' => $row['matching_variants'],
                'total_variants' => $row['total_variants'],
                'is_showroom' => $row['is_showroom'],
            ];
        }
        Response::ok(['items' => $items]);
    }
}
