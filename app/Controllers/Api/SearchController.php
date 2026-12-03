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
                'url' => url('product.php?slug=' . rawurlencode($row['slug'])),
                'name' => $row['name'],
                'image_url' => asset($row['image_url']),
                'price' => $row['price'],
                'is_flash_sale' => $row['is_flash_sale'],
            ];
        }
        Response::ok(['items' => $items]);
    }
}
