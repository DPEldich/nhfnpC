<?php use App\Core\View; ?>
<?php if (!$quote['items']): ?>
    <div class="empty-bag"><h2>Giỏ hàng đang trống</h2><a class="btn-apple" href="<?= e(url('catalog.php')) ?>">Khám phá sản phẩm</a></div>
<?php else: ?>
<div class="purchase-grid"><div>
    <h2 class="section-label"><?= e($quote['count']) ?> sản phẩm</h2>
    <?php foreach ($quote['items'] as $line): ?>
        <article class="bag-row">
            <a href="<?= e(url('product.php?' . http_build_query(['slug' => $line['slug'], 'sku' => $line['sku_snapshot']]))) ?>">
                <img src="<?= e(asset($line['image_url'])) ?>" alt="<?= e($line['product_name_snapshot']) ?>"<?= is_opaque_image($line['image_url']) ? ' data-opaque="1"' : '' ?>></a>
            <div class="bag-detail"><h3><?= e($line['product_name_snapshot']) ?></h3>
                <p><?= e($line['variant_name']) ?></p>
                <?php if ($line['flash_sale_item_id']): ?><span class="sale-note">Flash Sale · Tối đa <?= e($line['max_per_user']) ?>/khách</span><?php endif; ?>
                <small>Đơn giá <?= e(format_vnd($line['unit_price'])) ?></small>
                <form method="post" action="<?= e(url('cart.php')) ?>" class="quantity-form">
                    <?= csrf_field() ?><input type="hidden" name="sku" value="<?= e($line['sku_snapshot']) ?>">
                    <div class="stepper"><button name="action" value="minus" aria-label="Giảm số lượng">−</button>
                        <span><?= e($line['quantity']) ?></span><button name="action" value="plus" aria-label="Tăng số lượng">+</button></div>
                    <button class="link-control danger-link" name="action" value="remove">Xóa</button>
                </form>
            </div><strong class="line-price"><?= e(format_vnd($line['line_total'])) ?></strong>
        </article>
    <?php endforeach; ?>
    <a class="back-link" href="<?= e(url('catalog.php')) ?>">‹ Tiếp tục mua sắm</a>
</div><aside class="purchase-summary"><h2>Tóm tắt giỏ hàng</h2>
    <?php if ($buyer['role'] !== 'NV'): ?><form method="post" action="<?= e(url('cart.php')) ?>" class="coupon-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="coupon">
        <label for="coupon">Mã giảm giá</label><div><input class="form-control" id="coupon" name="coupon" maxlength="40" value="<?= e($quote['coupon']) ?>" placeholder="GIAM500K">
        <button class="secondary-action">Áp dụng</button></div><small>GIAM500K giảm 500.000 ₫ cho đơn từ 15 triệu.</small>
    </form><?php endif; ?>
    <?php View::partial('order_totals', compact('quote')); ?>
    <a class="btn-apple primary-wide" href="<?= e(url('checkout.php')) ?>">Thanh toán</a>
    <p class="summary-note">Mỗi đơn dùng một ưu đãi cấp đơn. Tài khoản NV tự giảm 10%, tối đa 2.000.000 ₫.</p>
</aside></div>
<?php endif; ?>
