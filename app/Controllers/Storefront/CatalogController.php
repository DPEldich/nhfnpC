<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\StorefrontContext;
use App\Data\MockData;

final class CatalogController
{
    public function index(): void
    {
        $products = array_filter(MockData::products(), static fn ($p) => $p['is_active']);
        header('Vary: Accept');
        if (Request::isAjax()) {
            $category = Request::get('category', '');
            if (!is_string($category)) Response::error('Danh mục không hợp lệ.', 422);
            Response::ok(['items' => $this->dataset($products, $category)]);
        }
        View::render('storefront/catalog', [
            'pageTitle' => 'Danh mục sản phẩm — nhfnpC',
            'brands' => MockData::rows('brands'),
            'products' => $products,
            'perPage' => 6,
            'pageStyles' => ['css/catalog-product.css'],
            'pageScripts' => ['storefront/catalog.js'],
        ] + StorefrontContext::data(), 'storefront');
    }

    private function dataset(array $products, string $scope): array
    {
        $categories = array_column(MockData::rows('categories'), null, 'id');
        $brands = array_column(MockData::rows('brands'), 'slug', 'id');
        $items = [];
        foreach ($products as $product) {
            $category = $categories[$product['category_id']];
            $parent = $categories[$category['parent_id']]['slug'] ?? null;
            if ($scope !== '' && $scope !== $category['slug'] && $scope !== $parent) continue;
            $variants = [];
            foreach ($product['variants'] as $variant) {
                if (!$variant['is_active']) continue;
                $specs = array_filter(MockData::specifications($product, $variant), static fn ($s) => $s['filterable']);
                $variants[] = [
                    'sku' => $variant['sku'], 'is_default' => $variant['is_default'],
                    'price' => $variant['sale_price'] ?? $variant['price'],
                    'image_url' => asset($variant['image_url']), 'attributes' => $specs,
                ];
            }
            if (!$variants) continue;
            $items[] = [
                'id' => $product['id'], 'name' => $product['name'], 'brand' => $brands[$product['brand_id']],
                'category' => $category['slug'], 'parent' => $parent,
                'created_at' => $product['created_at'] ?? '', 'variants' => $variants,
            ];
        }
        return $items;
    }
}
