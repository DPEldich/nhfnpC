<?php use App\Core\View; $variant = $product['default_variant']; $price = $variant['effective_price'] ?? ($variant['sale_price'] ?? $variant['price']); ?>
<article class="bento-card product-card" data-product-id="<?= e($product['id']) ?>">
    <a class="product-open text-reset" href="<?= e(url('product.php?slug=' . $product['slug'])) ?>">
        <span class="product-photo"><img src="<?= e(asset($variant['image_url'])) ?>" alt="" loading="lazy"<?= is_opaque_image($variant['image_url']) ? ' data-opaque="1"' : '' ?>></span>
        <span class="product-brand"><?= e($product['brand']) ?><?php if (!empty($variant['flash_sale'])): ?> <span class="sale-chip">Flash Sale</span><?php endif; ?></span>
        <strong><?= e($product['name']) ?></strong>
        <span class="price"><?= e(format_vnd($price)) ?><?php if (!empty($variant['flash_sale']) && $variant['price'] > $price): ?> <del><?= e(format_vnd($variant['price'])) ?></del><?php endif; ?></span>
        <span class="open-mark"><?php View::partial('icon', ['name' => 'arrow-up-right']); ?></span>
    </a>
</article>
