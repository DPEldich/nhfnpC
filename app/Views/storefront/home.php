<?php use App\Core\View; ?>
<div class="promo-bar">
    <?php View::partial('icon', ['name' => 'ticket-perforated']); ?> <span>Giảm <strong><?= e(format_vnd($coupon['discount_value'])) ?></strong> cho đơn từ 15 triệu</span>
    <button class="coupon" data-coupon="<?= e($coupon['code']) ?>" aria-label="Sao chép mã <?= e($coupon['code']) ?>"><?= e($coupon['code']) ?></button>
</div>
<div class="shell">
    <?php if ($hero): $variant = $hero['default_variant']; ?>
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-art" aria-hidden="true"><span class="orbit"></span></div>
        <div class="hero-copy">
            <p class="eyebrow hero-kicker"><span></span> PC GAMING RÁP SẴN</p>
            <h1 id="hero-title">nhfnpC<br>Gaming Pro<span>.</span></h1>
            <p class="hero-spec">Intel Core i5-14400F <span>×</span> GeForce RTX 5060 Ti</p>
            <p class="hero-price">Từ <strong><?= e(format_vnd($variant['sale_price'] ?? $variant['price'])) ?></strong></p>
            <a class="btn-apple hero-cta" href="<?= e(url('product.php?slug=' . $hero['slug'])) ?>">Khám phá cấu hình <?php View::partial('icon', ['name' => 'arrow-right']); ?></a>
        </div>
        <div class="hero-product"><img src="<?= e(asset($variant['image_url'])) ?>" alt="Bộ nhfnpC Gaming Pro với vỏ đen và quạt RGB" fetchpriority="high"></div>
    </section>
    <?php endif; ?>
    <section id="categories" class="category-section">
        <div class="section-head"><h2>Danh mục sản phẩm</h2>
            <div class="rail-controls"><button class="circle-btn" data-scroll="-1" aria-controls="category-rail" aria-label="Danh mục trước"><?php View::partial('icon', ['name' => 'chevron-left']); ?></button><button class="circle-btn" data-scroll="1" aria-controls="category-rail" aria-label="Danh mục tiếp theo"><?php View::partial('icon', ['name' => 'chevron-right']); ?></button></div>
        </div>
        <div class="category-rail" id="category-rail">
            <?php foreach ($rail as $item): ?>
                <a class="category-tile" href="<?= e(url('catalog.php?category=' . $item['slug'])) ?>">
                    <img src="<?= e(asset($item['image_url'])) ?>" alt=""<?= is_opaque_image($item['image_url']) ? ' data-opaque="1"' : '' ?>><span><?= e($item['name']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php if ($category): ?>
        <section id="selection" class="home-section">
            <div class="section-head"><h2><?= e($category['name']) ?></h2><a href="<?= e(url('index.php#categories')) ?>">Bỏ lọc</a></div>
            <?php if (!$selected): ?><p>Chưa có sản phẩm trong danh mục này.</p><?php endif; ?>
            <div class="product-grid"><?php foreach ($selected as $product) View::partial('product_card', compact('product')); ?></div>
        </section>
    <?php endif; ?>
    <section id="flash-sale" class="home-section sale-section"><?php foreach ($flashSales as $flashSale): ?>
        <div class="section-head">
            <div><p class="eyebrow sale-label"><?php View::partial('icon', ['name' => 'lightning-charge-fill']); ?> FLASH SALE</p><h2><?= e($flashSale['name']) ?><span class="accent-dot">.</span></h2></div>
            <div class="countdown" data-start="<?= e(strtotime($flashSale['start_at'])) ?>" data-end="<?= e(strtotime($flashSale['end_at'])) ?>"><span>Kết thúc sau</span><time></time></div>
        </div>
        <div class="split-grid">
            <?php foreach ($flashSale['items'] as $item): ?>
                <article class="sale-card bento-card">
                    <img loading="lazy" src="<?= e(asset($item['variant']['image_url'])) ?>" alt=""<?= is_opaque_image($item['variant']['image_url']) ? ' data-opaque="1"' : '' ?>>
                    <div><p class="product-brand"><?= e($item['product']['brand']) ?></p>
                        <h3><a class="text-btn text-reset" href="<?= e(url('product.php?slug=' . $item['product']['slug'])) ?>"><?= e($item['product']['name']) ?></a></h3>
                        <p class="price"><?= e(format_vnd($item['flash_price'])) ?> <del><?= e(format_vnd($item['variant']['price'])) ?></del></p>
                        <progress aria-label="Tiến độ bán" max="<?= e($item['quantity_limit']) ?>" value="<?= e($item['sold_count']) ?>"></progress>
                        <small>Đã bán <?= e($item['sold_count']) ?>/<?= e($item['quantity_limit']) ?></small>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?></section>
    <?php if (!$category) foreach ($prebuiltRows ?? [] as $row) View::partial('product_rail', $row); ?>
    <section class="split-grid home-section" id="studio" aria-label="Khám phá PC">
        <article class="collection gaming"><div><p class="eyebrow">PC RÁP SẴN</p><h2>PC Gaming.</h2>
            <a href="<?= e(url('catalog.php?category=pc-gaming')) ?>">Xem bộ sưu tập <?php View::partial('icon', ['name' => 'arrow-right']); ?></a></div>
            <img src="<?= e(asset('assets/images/products/case-msi-mpg-velox-100p.png')) ?>" alt="" loading="lazy"></article>
        <article class="collection studio"><div><p class="eyebrow">TỰ CHỌN LINH KIỆN</p><h2>Build PC Studio.</h2>
            <a class="text-btn" href="<?= e(url('build-pc.php')) ?>">Chọn linh kiện <?php View::partial('icon', ['name' => 'arrow-right']); ?></a></div>
            <img src="<?= e(asset('assets/images/extra/pc-gaming-xigmatek.png')) ?>" alt="" loading="lazy"></article>
    </section>
    <section class="home-section" id="featured">
        <div class="section-head"><h2>Linh kiện &amp; gear nổi bật</h2>
            <div class="segments" aria-label="Nhóm sản phẩm" role="group"><button aria-pressed="true" data-group="components">Linh kiện</button><button aria-pressed="false" data-group="gear">Gaming Gear</button></div>
        </div>
        <?php foreach (['components' => $featured, 'gear' => $gear] as $group => $items): ?>
            <div class="product-grid" data-products="<?= e($group) ?>" <?= $group === 'gear' ? 'hidden' : '' ?>>
                <?php foreach ($items as $product) View::partial('product_card', compact('product')); ?>
            </div>
        <?php endforeach; ?>
    </section>
    <section class="home-section" id="news">
        <div class="section-head"><h2>Tin công nghệ</h2><a href="<?= e(url('news.php')) ?>">Xem tất cả ›</a></div>
        <div class="split-grid">
            <?php foreach ($posts as $post): ?>
                <article class="news-card bento-card"><img src="<?= e(asset($post['thumbnail_url'])) ?>" alt="" loading="lazy"<?= is_opaque_image($post['thumbnail_url']) ? ' data-opaque="1"' : '' ?>>
                    <div><time datetime="<?= e(substr($post['published_at'], 0, 10)) ?>"><?= e(format_date($post['published_at'])) ?></time>
                    <h3><a class="text-btn text-reset" href="<?= e(url('news-detail.php?slug=' . rawurlencode($post['slug']))) ?>"><?= e($post['title']) ?></a></h3></div></article>
            <?php endforeach; ?>
        </div>
    </section>
</div>
