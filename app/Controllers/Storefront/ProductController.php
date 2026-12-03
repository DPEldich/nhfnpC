<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\{CategoryModel, ProductModel};
use App\Services\{PcGamingCurator, ProductFeedback, StorefrontContext};
use DomainException;

final class ProductController
{
    public function show(): void
    {
        $layout = StorefrontContext::data() + ['pageStyles' => ['css/catalog-product.css']];
        $product = $this->resolveProduct();
        if (!$product || !$product['is_active'] || !array_filter(array_column($product['variants'], 'is_active'))) {
            http_response_code(404);
            View::render('storefront/product_not_found', ['pageTitle' => 'Không tìm thấy sản phẩm'] + $layout);
            return;
        }
        $feedback = new ProductFeedback($layout['customer']['id'] ?? 0);
        $options = $this->buildOptions($product);
        $selected = $this->pickSelected($product, $options);
        $error = Request::method() === 'POST' ? $this->submit($product, $selected, $feedback) : '';
        View::render('storefront/product_detail', [
            'pageTitle' => $product['name'] . ' — nhfnpC', 'product' => $product,
            'options' => $options, 'selected' => $selected,
            'category' => CategoryModel::byId()[$product['category_id']],
            'error' => $error, 'pageScripts' => ['storefront/product.js'],
        ] + $feedback->forProduct($product['id']) + $layout, 'storefront');
    }

    private function resolveProduct(): ?array
    {
        $rawSlug = Request::get('slug');
        $rawSku = Request::get('sku');
        if (($rawSlug !== null && !is_string($rawSlug)) || ($rawSku !== null && !is_string($rawSku))) {
            return null;
        }
        $slug = is_string($rawSlug) ? trim($rawSlug) : null;
        $sku = is_string($rawSku) ? trim($rawSku) : '';

        if ($slug === '') {
            return null;
        }
        if ($slug !== null) {
            $product = ProductModel::findBySlug($slug);
            if ($product && $product['is_active']) {
                return $product;
            }
            $legacy = PcGamingCurator::resolveLegacySlug($slug);
            if ($legacy && Request::method() === 'GET') {
                Response::redirect('product.php?' . http_build_query([
                    'slug' => $legacy['slug'],
                    'sku' => $sku !== '' ? $sku : $legacy['sku'],
                ]), 302);
            }
            return $product;
        }
        if ($sku !== '') {
            return ProductModel::findBySku($sku);
        }
        return ProductModel::findBySlug('pc-gaming-i5-14400f-rtx-5060ti');
    }

    private function buildOptions(array $product): array
    {
        $variants = array_values(array_filter($product['variants'], static fn ($v) => $v['is_active']));
        if (($product['product_type'] ?? '') === 'prebuilt_pc') {
            usort($variants, static fn (array $a, array $b): int =>
                ($a['effective_price'] <=> $b['effective_price'])
                ?: ($b['is_default'] <=> $a['is_default'])
                ?: ($a['id'] <=> $b['id'])
            );
        }
        $options = [];
        foreach ($variants as $variant) {
            $isShowroom = PcGamingCurator::isShowroomOnly($product, $variant);
            $options[$variant['sku']] = $variant + [
                'specs' => array_replace(ProductModel::specifications($product, $variant), $this->buildSpecs($variant)),
                'available' => $isShowroom ? 0 : $this->available($variant),
                'is_showroom' => $isShowroom,
                'showroom_badge' => $isShowroom ? PcGamingCurator::showroomBadge() : '',
            ];
        }
        return $options;
    }

    private function pickSelected(array $product, array $options): array
    {
        $sku = Request::get('sku');
        if (is_string($sku) && isset($options[$sku])) {
            return $options[$sku];
        }
        $defaultSku = $product['default_variant']['sku'] ?? '';
        $default = $options[$defaultSku] ?? reset($options);
        if (($default['available'] ?? 0) > 0) {
            return $default;
        }
        foreach ($options as $option) {
            if (($option['available'] ?? 0) > 0) {
                return $option;
            }
        }
        return $default;
    }

    private function buildSpecs(array $variant): array
    {
        $wanted = [
            'cpu' => ['socket'], 'ram' => ['ram_type', 'ram_capacity_gb'],
            'vga' => ['vram_gb'], 'ssd' => ['storage_interface', 'storage_capacity_gb'],
            'psu' => ['psu_wattage'],
        ];
        $specs = [];
        foreach ($variant['components'] as $part) {
            foreach ($wanted[$part['slot_type']] ?? [] as $code) {
                if (!isset($part['specs'][$code])) continue;
                $spec = $part['specs'][$code];
                if (in_array($code, ['ram_capacity_gb', 'storage_capacity_gb'], true)) {
                    $spec['values'] = [(string) ((float) $spec['values'][0] * $part['quantity'])];
                    $spec['name'] = $code === 'ram_capacity_gb' ? 'Tổng dung lượng RAM' : 'Tổng dung lượng SSD';
                }
                $specs[$code] = $spec;
            }
        }
        return $specs;
    }

    private function available(array $variant): int
    {
        if (!$variant['components']) return $variant['stock_quantity'];
        return min(array_map(static fn ($p) => intdiv($p['stock_quantity'], $p['quantity']), $variant['components']));
    }

    private function submit(array $product, array $selected, ProductFeedback $feedback): string
    {
        if (!is_string(Request::post('_csrf_token')) || !Csrf::verify(Request::post('_csrf_token'))) {
            http_response_code(403);
            return 'Phiên không hợp lệ. Vui lòng tải lại trang.';
        }
        try {
            $kind = Request::post('kind');
            if ($kind === 'review') {
                $feedback->saveReview($product['id'], Request::post('rating'), Request::post('comment', ''));
            } elseif ($kind === 'question') {
                $feedback->ask($product['id'], Request::post('content'));
            } else {
                throw new DomainException('Yêu cầu không hợp lệ.');
            }
        } catch (DomainException $e) {
            http_response_code(422);
            return $e->getMessage();
        }
        $section = $kind === 'review' ? 'reviews' : 'questions';
        Response::redirect('product.php?' . http_build_query(['slug' => $product['slug'], 'sku' => $selected['sku']]) . '#' . $section, 303);
    }
}
