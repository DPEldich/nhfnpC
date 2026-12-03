<?php
use App\Core\View;
$path = 'product.php?' . http_build_query(['slug' => $product['slug'], 'sku' => $selected['sku']]);
?>
<nav class="detail-bar" aria-label="Nội dung sản phẩm"><div class="shell">
    <a href="<?= e(url('catalog.php?category=' . $category['slug'])) ?>">‹ <?= e($category['name']) ?></a>
    <div><?php foreach (['overview' => 'Tổng quan', 'specs' => 'Thông số', 'reviews' => 'Đánh giá', 'questions' => 'Hỏi đáp'] as $anchor => $label): ?>
        <a data-section="<?= e($anchor) ?>" href="<?= e(url($path . '#' . $anchor)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?></div>
</div></nav>
<div class="shell detail-page">
    <nav class="shop-crumb" aria-label="Đường dẫn"><a href="<?= e(url('index.php')) ?>">Cửa hàng</a><span>›</span>
        <a href="<?= e(url('catalog.php')) ?>">Danh mục</a><span>›</span><?= e($category['name']) ?></nav>
    <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
    <section class="detail-hero" id="overview">
        <div class="gallery">
            <div class="gallery-main"><img id="gallery-photo" src="<?= e(asset($selected['image_url'])) ?>" alt="<?= e($product['name'] . ' — ' . $selected['variant_name']) ?>"<?= is_opaque_image($selected['image_url']) ? ' data-opaque="1"' : '' ?>></div>
            <?php if (count($product['images']) > 1): ?><div class="gallery-strip" aria-label="Ảnh sản phẩm">
                <?php foreach ($product['images'] as $i => $photo): ?>
                    <button type="button" data-photo="<?= e(asset($photo['image_url'])) ?>" data-owner="<?= e($photo['variant_id']) ?>"
                            aria-pressed="<?= e($photo['image_url'] === $selected['image_url'] ? 'true' : 'false') ?>" aria-label="Xem ảnh <?= e($i + 1) ?>">
                        <img src="<?= e(asset($photo['image_url'])) ?>" alt=""<?= is_opaque_image($photo['image_url']) ? ' data-opaque="1"' : '' ?>>
                    </button>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </div>
        <div class="configuration">
            <p class="eyebrow detail-brand"><?= e($product['brand']) ?></p>
            <h1><?= e($product['name']) ?></h1><p class="detail-intro"><?= e($product['short_description']) ?></p>
            <div class="sku-summary" aria-live="polite">
                <?php foreach ($options as $option):
                    $displayPrice = $option['effective_price'] ?? ($option['sale_price'] ?? $option['price']);
                    $flash = $option['flash_sale'] ?? null;
                ?><div data-panel="<?= e($option['sku']) ?>" <?= $option['id'] === $selected['id'] ? '' : 'hidden' ?>>
                    <?php if ($flash): ?><p class="detail-flash">Flash Sale · Còn <?= e($flash['remaining']) ?> suất<?= $flash['max_per_user'] ? ' · Tối đa ' . e($flash['max_per_user']) . '/khách' : '' ?></p><?php endif; ?>
                    <p class="detail-price price"><?= e(format_vnd($displayPrice)) ?>
                        <?php if ($displayPrice < $option['price']): ?><del><?= e(format_vnd($option['price'])) ?></del><?php endif; ?></p>
                    <p class="sku-meta">
                        <?php if (!empty($option['is_showroom'])): ?>
                            <span class="stock is-showroom">Chỉ trưng bày tại showroom</span>
                        <?php else: ?>
                            <span class="stock <?= $option['available'] ? 'in-stock' : '' ?>"><?= e($option['available'] ? 'Còn ' . $option['available'] . ($option['components'] ? ' bộ có thể ráp' : ' sản phẩm') : 'Hết hàng') ?></span>
                        <?php endif; ?>
                        <span>SKU <?= e($option['sku']) ?></span>
                    </p>
                    <?php if (!empty($option['is_showroom'])): ?><p class="detail-showroom-note"><?= e(\App\Services\PcGamingCurator::showroomNotice()) ?></p><?php endif; ?>
                </div><?php endforeach; ?>
            </div>
            <?php $isGroupPicker = count($options) > 1 && ($product['product_type'] ?? '') === 'prebuilt_pc'; ?>
            <h2 class="option-title"><?= e($isGroupPicker ? 'Chọn cấu hình (' . count($options) . ' phiên bản)' : 'Chọn phiên bản') ?></h2>
            <div class="sku-options<?= count($options) > 4 ? ' is-scrollable' : '' ?>">
                <?php foreach ($options as $option):
                    $displayPrice = $option['effective_price'] ?? ($option['sale_price'] ?? $option['price']);
                    $flash = $option['flash_sale'] ?? null;
                    $maxQty = $option['available'];
                    if ($flash) $maxQty = min($maxQty, $flash['remaining'], $flash['max_per_user'] ?? $maxQty);
                    $optionStatus = !empty($option['is_showroom'])
                        ? $option['showroom_badge']
                        : ($option['available'] ? ('Sẵn ' . $option['available'] . ($option['components'] ? ' bộ' : '')) : 'Tạm hết');
                ?>
                    <a class="apple-option-card sku-option" data-sku="<?= e($option['sku']) ?>" data-id="<?= e($option['id']) ?>"
                       data-available="<?= e($option['available']) ?>" data-max="<?= e(max(1, $maxQty)) ?>" data-showroom="<?= e(!empty($option['is_showroom']) ? '1' : '0') ?>" data-image="<?= e(asset($option['image_url'])) ?>" data-alt="<?= e($product['name'] . ' — ' . $option['variant_name']) ?>"
                       aria-current="<?= e($selected['id'] === $option['id'] ? 'true' : 'false') ?>"
                       href="<?= e(url('product.php?' . http_build_query(['slug' => $product['slug'], 'sku' => $option['sku']]))) ?>">
                        <span class="sku-option-main">
                            <span class="sku-option-title"><?= e($option['variant_name']) ?><?php if ($flash): ?> <small class="sale-chip">Flash Sale</small><?php endif; ?></span>
                            <small class="sku-option-sub"><?= e($option['sku'] . ' · ' . $optionStatus) ?></small>
                        </span>
                        <strong class="price"><?= e(format_vnd($displayPrice)) ?></strong>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php
                $selFlash = $selected['flash_sale'] ?? null;
                $selMax = $selected['available'];
                if ($selFlash) $selMax = min($selMax, $selFlash['remaining'], $selFlash['max_per_user'] ?? $selMax);
            ?>
            <form method="post" action="<?= e(url('cart.php')) ?>" class="bag-buy-form mt-3">
                <?= csrf_field() ?><input type="hidden" name="action" value="add">
                <input type="hidden" id="bag-sku" name="sku" value="<?= e($selected['sku']) ?>">
                <div class="qty-picker" role="group" aria-label="Chọn số lượng">
                    <button type="button" class="qty-step" data-step="-1" aria-label="Giảm số lượng" <?= $selected['available'] ? '' : 'disabled' ?>>−</button>
                    <input type="number" id="bag-qty" name="qty" value="1" min="1" max="<?= e(max(1, $selMax)) ?>" inputmode="numeric" aria-label="Số lượng" <?= $selected['available'] ? '' : 'disabled' ?>>
                    <button type="button" class="qty-step" data-step="1" aria-label="Tăng số lượng" <?= $selected['available'] ? '' : 'disabled' ?>>+</button>
                </div>
                <button class="btn-apple" id="bag-add" <?= $selected['available'] ? '' : 'disabled' ?>><?= e(!empty($selected['is_showroom']) ? 'Chỉ trưng bày tại showroom' : ($selected['available'] ? 'Thêm vào giỏ hàng' : 'Tạm hết hàng')) ?></button>
            </form>
        </div>
    </section>
    <?php if (!empty($product['description'])): ?><section class="detail-section"><h2>Mô tả sản phẩm</h2>
        <p class="product-description"><?= e($product['description']) ?></p></section><?php endif; ?>
    <section class="detail-section" id="specs"><h2>Thông số kỹ thuật</h2>
        <?php foreach ($options as $option): ?><div data-panel="<?= e($option['sku']) ?>" <?= $option['id'] === $selected['id'] ? '' : 'hidden' ?>>
            <?php if ($option['components']): ?><h3>Cấu hình <?= e($option['variant_name']) ?></h3>
                <div class="table-responsive"><table class="table spec-table"><thead><tr><th>Linh kiện</th><th>Phiên bản</th><th>SL</th><th>Bảo hành</th></tr></thead><tbody>
                    <?php foreach ($option['components'] as $part): ?><tr><th scope="row"><?= e($part['name']) ?></th>
                        <td><?= e($part['variant_name']) ?><small><?= e($part['sku']) ?></small></td><td><?= e($part['quantity']) ?></td><td><?= e($part['warranty_months']) ?> tháng</td></tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
            <dl class="tech-specs"><div><dt>Thương hiệu</dt><dd><?= e($product['brand']) ?></dd></div>
                <?php foreach ($option['specs'] as $spec): ?><div><dt><?= e($spec['name']) ?></dt>
                    <dd><?= e(trim(implode(' / ', $spec['values']) . ' ' . $spec['unit'])) ?></dd></div><?php endforeach; ?>
                <div><dt>Bảo hành</dt><dd><?= e($product['warranty_months'] ? $product['warranty_months'] . ' tháng' : 'Theo từng linh kiện') ?></dd></div>
            </dl>
        </div><?php endforeach; ?>
    </section>
    <?php View::partial('product_feedback', compact('reviews', 'eligible', 'myReview', 'questions', 'names', 'path', 'customer')); ?>
</div>
