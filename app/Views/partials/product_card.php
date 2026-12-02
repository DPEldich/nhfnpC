<?php use App\Core\View; $variant = $product['default_variant']; ?>
<article class="bento-card product-card" data-product-id="<?= e($product['id']) ?>">
    <a class="product-open text-reset" href="<?= e(url('product.php?slug=' . $product['slug'])) ?>">
        <span class="product-photo"><img src="<?= e(asset($variant['image_url'])) ?>" alt="" loading="lazy"></span>
        <span class="product-brand"><?= e($product['brand']) ?></span>
        <strong><?= e($product['name']) ?></strong>
        <span class="price"><?= e(format_vnd($variant['sale_price'] ?? $variant['price'])) ?></span>
        <span class="open-mark"><?php View::partial('icon', ['name' => 'arrow-up-right']); ?></span>
    </a>
</article>
