<?php
use App\Core\View;
use App\Services\PcGamingCurator;

$variant = $product['min_effective_variant'] ?? $product['default_variant'];
$price = $variant['effective_price'] ?? ($variant['sale_price'] ?? $variant['price']);
$variantCount = (int) ($product['active_variant_count'] ?? count(array_filter($product['variants'] ?? [], static fn ($v) => !empty($v['is_active']))));
$isPc = ($product['product_type'] ?? '') === 'prebuilt_pc';
$isShowroom = !empty($product['is_showroom']) || PcGamingCurator::isShowroomOnly($product, $variant);
$cardUrl = url('product.php?' . http_build_query(['slug' => $product['slug'], 'sku' => $variant['sku']]));
?>
<article class="bento-card product-card" data-product-id="<?= e($product['id']) ?>">
    <a class="product-open text-reset" href="<?= e($cardUrl) ?>">
        <span class="product-photo"><img src="<?= e(asset($variant['image_url'])) ?>" alt="" loading="lazy"<?= is_opaque_image($variant['image_url']) ? ' data-opaque="1"' : '' ?>></span>
        <span class="product-brand"><?= e($product['brand']) ?><?php if ($isShowroom): ?> <span class="showroom-chip"><?= e(PcGamingCurator::showroomBadge()) ?></span><?php endif; ?><?php if (!empty($variant['flash_sale'])): ?> <span class="sale-chip">Flash Sale</span><?php endif; ?></span>
        <strong><?= e($product['name']) ?></strong>
        <?php if ($isPc): ?><span class="product-card-meta"><?= e(PcGamingCurator::groupCountSummary($variantCount, $variantCount)) ?></span><?php endif; ?>
        <span class="price"><?= e((($isPc && $variantCount > 1) ? 'Từ ' : '') . format_vnd($price)) ?><?php if (!empty($variant['flash_sale']) && $variant['price'] > $price): ?> <del><?= e(format_vnd($variant['price'])) ?></del><?php endif; ?></span>
        <span class="open-mark"><?php View::partial('icon', ['name' => 'arrow-up-right']); ?></span>
    </a>
</article>
