<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\{CategoryModel, ProductModel};
use App\Services\StorefrontContext;

final class CatalogController
{
    private const PER_PAGE = 12;

    public function index(): void
    {
        header('Vary: Accept');
        $filters = $this->readFilters();
        $page = max(1, Request::int('page', 1));
        if (Request::isAjax()) {
            if (!is_string(Request::get('category', ''))) {
                Response::error('Danh mục không hợp lệ.', 422);
            }
            $result = ProductModel::catalogQuery($filters, $page, self::PER_PAGE);
            $items = array_map($this->formatItem(...), $result['items']);
            Response::ok(['items' => $items, 'facets' => (object) $result['facets']], 'Thành công', $result['meta']);
        }
        View::render('storefront/catalog', [
            'pageTitle' => 'Danh mục sản phẩm — nhfnpC',
            'brands' => CategoryModel::brands(),
            'perPage' => self::PER_PAGE,
            'pageStyles' => ['css/catalog-product.css'],
            'pageScripts' => ['storefront/catalog.js'],
        ] + StorefrontContext::data(), 'storefront');
    }

    private function readFilters(): array
    {
        $str = static fn (string $key): string => is_string(Request::get($key, '')) ? trim((string) Request::get($key, '')) : '';
        $num = static function (string $key): ?float {
            $raw = Request::get($key);
            if (!is_string($raw) || trim($raw) === '' || !is_numeric($raw)) return null;
            return max(0.0, (float) $raw);
        };
        $attrs = [];
        foreach ($_GET as $k => $v) {
            if (is_string($k) && str_starts_with($k, 'attr_') && is_string($v) && trim($v) !== '') {
                $attrs[substr($k, 5)] = trim($v);
            }
        }
        $sort = $str('sort');
        if (!in_array($sort, ['newest', 'price_asc', 'price_desc'], true)) $sort = 'newest';
        return [
            'q' => mb_substr($str('q'), 0, 150),
            'category' => $str('category'),
            'brand' => $str('brand'),
            'min_price' => $num('min_price'),
            'max_price' => $num('max_price'),
            'sort' => $sort,
            'attrs' => $attrs,
        ];
    }

    private function formatItem(array $item): array
    {
        $variant = $item['variant'];
        $variant['image_url'] = asset((string) $variant['image_url']);
        $item['url'] = url('product.php?' . http_build_query([
            'slug' => $item['slug'],
            'sku' => $variant['sku'],
        ]));
        $item['variant'] = $variant;
        return $item;
    }
}
