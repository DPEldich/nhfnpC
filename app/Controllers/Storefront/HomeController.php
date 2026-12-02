<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\View;
use App\Services\StorefrontContext;
use App\Data\MockData;

final class HomeController
{
    public function index(): void
    {
        $products = array_filter(MockData::products(), static fn ($p) => $p['is_active']);
        $bySlug = array_column(MockData::rows('categories'), null, 'slug');
        $slug = Request::get('category', '');
        $category = is_string($slug) ? ($bySlug[$slug] ?? null) : null;
        $selected = [];
        if ($category !== null) {
            $ids = array_column(MockData::categories()[$category['id']]['children'] ?? [], 'id');
            $ids[] = $category['id'];
            $selected = array_filter($products, static fn ($p) => in_array($p['category_id'], $ids, true));
        }
        $featured = array_filter($products, static fn ($p) => $p['is_featured'] && $p['product_type'] === 'component');
        $gear = array_filter($products, static fn ($p) => in_array($p['product_type'], ['gear', 'accessory'], true));
        $hero = array_column($products, null, 'slug')['pc-gaming-i5-14400f-rtx-5060ti'] ?? null;
        View::render('storefront/home', [
            'pageTitle' => 'nhfnpC — PC Gaming, Linh kiện & Gaming Gear',
            'hero' => $hero,
            'rail' => $this->categoryRail($products, $bySlug),
            'category' => $category, 'selected' => $selected, 'featured' => $featured, 'gear' => $gear,
            'flashSale' => MockData::flashSale($products),
            'coupon' => array_column(MockData::rows('promotions'), null, 'code')['GIAM500K'],
            'posts' => array_slice(MockData::publishedPosts(), 0, 2),
            'pageScripts' => ['storefront/home.js'],
        ] + StorefrontContext::data(), 'storefront');
    }

    private function categoryRail(array $products, array $bySlug): array
    {
        $samples = array_column(array_reverse($products), null, 'category_id');
        $rail = [];
        foreach (['pc-gaming' => 'PC Gaming', 'cpu' => 'CPU', 'vga' => 'Card đồ họa',
            'mainboard' => 'Bo mạch chủ', 'ram' => 'RAM', 'ssd' => 'Ổ cứng SSD',
            'man-hinh' => 'Màn hình', 'ban-phim' => 'Bàn phím', 'chuot' => 'Chuột gaming'] as $slug => $name) {
            $sample = $samples[$bySlug[$slug]['id']] ?? null;
            if (!$sample) continue;
            $rail[] = ['slug' => $slug, 'name' => $name, 'image_url' => $sample['default_variant']['image_url']];
        }
        return $rail;
    }
}
