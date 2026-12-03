<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\View;
use App\Models\{CategoryModel, ContentModel, ProductModel, PromotionModel};
use App\Services\{PcGamingCurator, StorefrontContext};

final class HomeController
{
    private const PREBUILT_ROWS = [
        'pc-gaming' => 'PC Gaming',
        'pc-van-phong' => 'PC Văn phòng',
        'pc-do-hoa' => 'PC Đồ họa',
        'pc-all-in-one' => 'PC All-in-One',
        'pc-mini' => 'PC Mini',
        'pc-ai' => 'PC AI',
    ];

    public function index(): void
    {
        $products = ProductModel::all(true);
        $bySlug = CategoryModel::bySlug();
        $slug = Request::get('category', '');
        $category = is_string($slug) ? ($bySlug[$slug] ?? null) : null;
        $selected = [];
        if ($category !== null) {
            $ids = array_column(CategoryModel::tree()[$category['id']]['children'] ?? [], 'id');
            $ids[] = $category['id'];
            $selected = array_filter($products, static fn ($p) => in_array($p['category_id'], $ids, true));
        }
        $featured = array_filter($products, static fn ($p) => $p['is_featured'] && $p['product_type'] === 'component');
        $gear = array_filter($products, static fn ($p) => $p['is_featured'] && in_array($p['product_type'], ['gear', 'accessory'], true));
        $hero = array_column($products, null, 'slug')['pc-gaming-i5-14400f-rtx-5060ti'] ?? null;
        View::render('storefront/home', [
            'pageTitle' => 'nhfnpC — PC Gaming, Linh kiện & Gaming Gear',
            'hero' => $hero,
            'rail' => $this->categoryRail($products, $bySlug),
            'prebuiltRows' => $category === null ? $this->prebuiltRows($products, $bySlug) : [],
            'category' => $category, 'selected' => $selected, 'featured' => $featured, 'gear' => $gear,
            'flashSales' => PromotionModel::flashSalesWithItems($products),
            'coupon' => PromotionModel::findPromotionByCode('GIAM500K') ?? ['code' => 'GIAM500K', 'discount_value' => 500000],
            'posts' => array_slice(ContentModel::publishedPosts(), 0, 2),
            'pageScripts' => ['storefront/home.js'],
        ] + StorefrontContext::data(), 'storefront');
    }

    private function prebuiltRows(array $products, array $bySlug): array
    {
        $byCategory = [];
        foreach ($products as $product) {
            if (($product['product_type'] ?? '') === 'prebuilt_pc' && !empty($product['active_variant_count'])) {
                $byCategory[(int) $product['category_id']][] = $product;
            }
        }
        $rows = [];
        foreach (self::PREBUILT_ROWS as $slug => $title) {
            $cat = $bySlug[$slug] ?? null;
            if (!$cat) continue;
            $items = $this->categoryPrebuiltItems($cat, $bySlug, $byCategory);
            if ($items) {
                $rows[] = ['slug' => $slug, 'title' => $title, 'products' => $this->rankPrebuiltProducts($items)];
            }
        }
        return $rows;
    }

    private function categoryPrebuiltItems(array $cat, array $bySlug, array $byCategory): array
    {
        $catId = (int) $cat['id'];
        $items = $byCategory[$catId] ?? [];
        foreach ($bySlug as $child) {
            if ((int) ($child['parent_id'] ?? 0) === $catId) {
                array_push($items, ...($byCategory[(int) $child['id']] ?? []));
            }
        }
        return $items;
    }

    private function rankPrebuiltProducts(array $items): array
    {
        $scored = [];
        foreach ($items as $product) {
            $scored[] = [
                'purchasable' => $this->isPrebuiltPurchasable($product) ? 1 : 0,
                'featured' => !empty($product['is_featured']) ? 1 : 0,
                'id' => (int) $product['id'],
                'product' => $product,
            ];
        }
        usort($scored, static fn (array $a, array $b): int =>
            ($b['purchasable'] <=> $a['purchasable'])
            ?: ($b['featured'] <=> $a['featured'])
            ?: ($a['id'] <=> $b['id'])
        );
        return array_column(array_slice($scored, 0, 8), 'product');
    }

    private function isPrebuiltPurchasable(array $product): bool
    {
        foreach ($product['variants'] ?? [] as $variant) {
            if (empty($variant['is_active']) || PcGamingCurator::isShowroomOnly($product, $variant)) {
                continue;
            }
            if ($this->variantAvailable($variant) > 0) {
                return true;
            }
        }
        return false;
    }

    private function variantAvailable(array $variant): int
    {
        if (empty($variant['components'])) {
            return max(0, (int) ($variant['stock_quantity'] ?? 0));
        }
        $counts = array_map(
            static fn (array $part): int => ($part['quantity'] ?? 0) > 0
                ? intdiv(max(0, (int) ($part['stock_quantity'] ?? 0)), (int) $part['quantity'])
                : 0,
            $variant['components']
        );
        return min($counts);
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
