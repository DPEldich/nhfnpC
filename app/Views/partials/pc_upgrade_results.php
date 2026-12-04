<?php
use App\Core\View;

$status = (string) ($preview['status'] ?? 'empty');
$order = $preview['order'];
$machine = $preview['machine'];
$query = $preview['query'];
$candidates = $preview['candidates'] ?? [];
$buyerOffer = $preview['buyer_offer'] ?? [];
$needLabel = $query['need'] === 'gpu' ? 'Đổi GPU' : 'Thêm RAM';
$minPrice = $preview['min_verified_price'] ?? null;

$thresholdParams = [
    'code' => $order['order_code'],
    'item' => $machine['order_item_id'],
    'need' => $query['need'],
    'budget' => $minPrice ?? $query['budget'],
];
$thresholdPath = 'pc-upgrade.php?' . http_build_query($thresholdParams);

$resetModifiedPath = 'pc-upgrade.php?' . http_build_query([
    'code' => $order['order_code'],
    'item' => $machine['order_item_id'],
    'need' => $query['need'],
    'budget' => $query['budget'],
]);
?>

<?php if ($stale): ?>
    <div class="upgrade-alert is-warning" id="upgrade-status-banner" role="alert">
        <h3>Thông tin giá, tồn kho hoặc giỏ hàng vừa cập nhật</h3>
        <?php if ($staleReasons): ?>
            <ul>
                <?php foreach ($staleReasons as $reason): ?>
                    <li><?= e($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($errors): ?>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php elseif ($errors): ?>
    <div class="upgrade-alert is-danger" id="upgrade-status-banner" role="alert">
        <h3>Không thể thêm vào giỏ hàng</h3>
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="upgrade-results-head">
    <h2 id="upgrade-results-heading" tabindex="-1">
        <?= e($needLabel . ' · Ngân sách ' . format_vnd($query['budget'])) ?>
    </h2>
    <p class="upgrade-subtle">
        Giá tính theo đơn giá hiện hành<?= !empty($buyerOffer['promo_name']) ? ' kèm ưu đãi nhân viên đang áp dụng' : '' ?>; chưa gồm mã giảm giá cấp đơn và phí vận chuyển.
    </p>
</div>

<?php if ($status === 'modified'): ?>
    <section class="upgrade-state-card is-neutral" aria-label="Đã ẩn gợi ý nâng cấp theo hóa đơn">
        <span class="status-pill status-neutral">Máy đã thay đổi cấu hình</span>
        <h3>Đã ẩn gợi ý mua hàng dựa trên hóa đơn cũ</h3>
        <p>Bạn đã xác nhận máy có thay đổi linh kiện ngoài hóa đơn nên thông số cũ trên hóa đơn không còn đủ độ tin cậy để gợi ý tự động.</p>
        <div class="upgrade-state-actions">
            <a class="btn-apple" href="<?= e(url('build-pc.php')) ?>">Mở Build PC Studio</a>
            <a class="upgrade-secondary-btn" href="<?= e(url('catalog.php')) ?>">Xem danh mục linh kiện</a>
            <a class="upgrade-link-btn" data-reset-modified="1" href="<?= e(url($resetModifiedPath)) ?>">Quay lại cấu hình theo hóa đơn</a>
        </div>
    </section>

<?php elseif ($status === 'invalid_input'): ?>
    <section class="upgrade-state-card is-danger" role="alert">
        <span class="status-pill status-danger">Ngân sách chưa hợp lệ</span>
        <h3>Vui lòng nhập ngân sách là số nguyên VNĐ</h3>
        <p><?= e($query['budget_error']) ?></p>
    </section>

<?php elseif ($status === 'verify'): ?>
    <section class="upgrade-state-card is-warning" aria-label="Cần kiểm tra bổ sung thông số">
        <span class="status-pill status-warning">Cần xác minh kỹ thuật</span>
        <h3>Chưa đủ dữ liệu xác minh để chốt gợi ý tự động</h3>
        <p>Hệ thống không gắn nút thêm vào giỏ hàng khi thông số tương thích thiết yếu hoặc lịch sử linh kiện chưa thể kiểm chứng đầy đủ:</p>
        <?php if (!empty($preview['verify_reasons'])): ?>
            <ul class="upgrade-reason-list">
                <?php foreach ($preview['verify_reasons'] as $reason): ?>
                    <li><?= e($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="upgrade-state-actions">
            <a class="btn-apple" href="<?= e(url('build-pc.php')) ?>">Kiểm tra thủ công tại Build PC Studio</a>
            <a class="upgrade-secondary-btn" href="<?= e(url('catalog.php?category=' . ($query['need'] === 'gpu' ? 'vga' : 'ram'))) ?>">Xem linh kiện <?= e($query['need'] === 'gpu' ? 'VGA' : 'RAM') ?></a>
        </div>
    </section>

<?php elseif ($status === 'over_budget'): ?>
    <section class="upgrade-state-card is-warning" aria-label="Vượt ngân sách đã nhập">
        <span class="status-pill status-warning">Vượt ngân sách</span>
        <h3>Chưa có phương án tương thích trong mức <?= e(format_vnd($query['budget'])) ?></h3>
        <?php if ($minPrice !== null): ?>
            <p>Phương án đã xác minh tương thích và còn hàng có tổng giá linh kiện mới thấp nhất hiện từ <strong><?= e(format_vnd($minPrice)) ?></strong>.</p>
            <div class="upgrade-state-actions">
                <a class="btn-apple" data-apply-budget="<?= e((string) $minPrice) ?>" href="<?= e(url($thresholdPath)) ?>">
                    Thử ngân sách <?= e(format_vnd($minPrice)) ?>
                </a>
                <a class="upgrade-secondary-btn" href="<?= e(url('catalog.php?category=' . ($query['need'] === 'gpu' ? 'vga' : 'ram'))) ?>">Xem tất cả <?= e($query['need'] === 'gpu' ? 'VGA' : 'RAM') ?></a>
            </div>
        <?php else: ?>
            <p>Hãy tăng mức ngân sách dự kiến và thử lại.</p>
        <?php endif; ?>
    </section>

<?php elseif ($status === 'shortage'): ?>
    <section class="upgrade-state-card is-danger" aria-label="Tạm hết hàng hoặc chạm giới hạn giỏ hàng">
        <span class="status-pill status-danger">Tạm hết hàng / Giới hạn giỏ</span>
        <h3>Các phương án phù hợp hiện không thể thêm thêm vào giỏ hàng</h3>
        <?php if (!empty($preview['shortage_reasons'])): ?>
            <ul class="upgrade-reason-list">
                <?php foreach ($preview['shortage_reasons'] as $reason): ?>
                    <li><?= e($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="upgrade-state-actions">
            <a class="btn-apple" href="<?= e(url('cart.php')) ?>">Kiểm tra giỏ hàng</a>
            <a class="upgrade-secondary-btn" href="<?= e(url('catalog.php?category=' . ($query['need'] === 'gpu' ? 'vga' : 'ram'))) ?>">Xem linh kiện khác</a>
        </div>
    </section>

<?php elseif ($status === 'empty' || !$candidates): ?>
    <section class="upgrade-state-card is-neutral" aria-label="Không có phương án phù hợp">
        <span class="status-pill status-neutral">Không có gợi ý phù hợp</span>
        <h3>Chưa tìm thấy phương án nâng cấp phù hợp hơn</h3>
        <p><?= e($preview['empty_reason'] ?: 'Không có linh kiện tương thích trong danh mục hiện hành.') ?></p>
        <div class="upgrade-state-actions">
            <a class="btn-apple" href="<?= e(url('build-pc.php')) ?>">Thử cấu hình mới ở Build PC Studio</a>
            <a class="upgrade-secondary-btn" href="<?= e(url('catalog.php')) ?>">Khám phá danh mục</a>
        </div>
    </section>

<?php else: ?>
    <p class="upgrade-ready-meta">
        <span>Tìm thấy <strong><?= e((string) count($candidates)) ?></strong> phương án đã kiểm tra tương thích (tối đa <?= e((string) \App\Services\PcUpgradeService::MAX_CANDIDATES) ?> gợi ý).</span>
        <?php if ($minPrice !== null): ?>
            <span aria-hidden="true">·</span>
            <span>Ngưỡng giá tương thích còn hàng từ <strong><?= e(format_vnd($minPrice)) ?></strong></span>
        <?php endif; ?>
    </p>

    <div class="upgrade-cards">
        <?php foreach ($candidates as $cand): ?>
            <article class="upgrade-card">
                <div class="upgrade-card-media">
                    <?php if ($cand['image_url'] !== ''): ?>
                        <a href="<?= e(url($cand['product_url'])) ?>" tabindex="-1">
                            <img src="<?= e(asset($cand['image_url'])) ?>" alt="<?= e($cand['product_name']) ?>"<?= is_opaque_image($cand['image_url']) ? ' data-opaque="1"' : '' ?>>
                        </a>
                    <?php else: ?>
                        <span class="upgrade-thumb-fallback" aria-hidden="true"><?php View::partial('icon', ['name' => 'cpu']); ?></span>
                    <?php endif; ?>
                </div>

                <div class="upgrade-card-body">
                    <div class="upgrade-badges">
                        <span class="status-pill status-success">Còn hàng</span>
                        <span class="status-pill status-info">
                            <?= e($cand['mode'] === 'add' ? ($cand['is_same_kit_add'] ? 'Cùng kit · Thêm' : 'Thêm linh kiện') : 'Thay linh kiện') ?>
                        </span>
                        <?php if ($cand['flash_sale'] !== null): ?>
                            <span class="sale-chip">Flash Sale</span>
                        <?php endif; ?>
                        <?php if ($cand['offer_discount'] > 0): ?>
                            <span class="status-pill status-info">Ưu đãi NV</span>
                        <?php endif; ?>
                    </div>

                    <h3>
                        <a href="<?= e(url($cand['product_url'])) ?>"><?= e($cand['product_name']) ?></a>
                    </h3>

                    <p class="upgrade-sku-line">
                        <?php if ($cand['variant_name'] !== ''): ?>
                            <span><?= e($cand['variant_name']) ?></span>
                            <span aria-hidden="true">·</span>
                        <?php endif; ?>
                        <span>SKU <strong><?= e($cand['sku']) ?></strong></span>
                        <span aria-hidden="true">·</span>
                        <span>SL thêm vào giỏ: <strong>×<?= e((string) $cand['add_qty']) ?></strong></span>
                    </p>

                    <p class="upgrade-improvement">
                        <strong>Cải thiện:</strong> <?= e($cand['improvement_label']) ?>
                        <span aria-hidden="true">·</span>
                        <span>Dự kiến: <?= e($cand['projected_summary']) ?></span>
                    </p>

                    <div class="upgrade-diff" aria-label="Thay đổi cấu hình">
                        <?php if (!empty($cand['change_summary']['add'])): ?>
                            <div class="upgrade-diff-row is-add">
                                <span class="upgrade-diff-tag">Thêm</span>
                                <span><?= e(implode(', ', $cand['change_summary']['add'])) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($cand['change_summary']['replace'])): ?>
                            <div class="upgrade-diff-row is-replace">
                                <span class="upgrade-diff-tag">Thay</span>
                                <span><?= e(implode('; ', $cand['change_summary']['replace'])) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($cand['change_summary']['keep'])): ?>
                            <div class="upgrade-diff-row is-keep">
                                <span class="upgrade-diff-tag">Giữ lại</span>
                                <span><?= e(implode(' · ', $cand['change_summary']['keep'])) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <ul class="upgrade-evidence">
                        <?php foreach ($cand['evidence'] as $ev): ?>
                            <li><?= e($ev) ?></li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if (!empty($cand['advisories'])): ?>
                        <div class="upgrade-advisories">
                            <?php foreach ($cand['advisories'] as $adv): ?>
                                <p><?= e($adv) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="upgrade-card-aside">
                    <div class="upgrade-pricing">
                        <span class="upgrade-price-caption">Tổng giá linh kiện mới</span>
                        <strong class="upgrade-total-price"><?= e(format_vnd($cand['effective_total'])) ?></strong>
                        <small class="upgrade-price-detail">
                            Đơn giá <?= e(format_vnd($cand['unit_price'])) ?> × <?= e((string) $cand['add_qty']) ?>
                            <?php if ($cand['list_price'] > $cand['unit_price']): ?>
                                · <del><?= e(format_vnd($cand['list_price'])) ?></del>
                            <?php endif; ?>
                        </small>
                        <?php if ($cand['offer_discount'] > 0): ?>
                            <small class="upgrade-offer-line">Đã trừ ưu đãi NV −<?= e(format_vnd($cand['offer_discount'])) ?></small>
                        <?php endif; ?>
                    </div>

                    <p class="upgrade-stock-line">
                        <span>Tồn kho: <?= e((string) $cand['stock_total']) ?></span>
                        <?php if ($cand['in_cart_qty'] > 0): ?>
                            <span aria-hidden="true">·</span>
                            <span>Trong giỏ: <?= e((string) $cand['in_cart_qty']) ?></span>
                        <?php endif; ?>
                        <span aria-hidden="true">·</span>
                        <span>Có thể thêm: <?= e((string) $cand['max_additional']) ?></span>
                    </p>

                    <form method="post" action="<?= e(url($canonicalPath)) ?>" class="upgrade-confirm-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="code" value="<?= e($order['order_code']) ?>">
                        <input type="hidden" name="item" value="<?= e((string) $machine['order_item_id']) ?>">
                        <input type="hidden" name="need" value="<?= e($query['need']) ?>">
                        <input type="hidden" name="budget" value="<?= e((string) $query['budget']) ?>">
                        <input type="hidden" name="modified" value="0">
                        <input type="hidden" name="preview_token" value="<?= e($preview['token']) ?>">
                        <input type="hidden" name="candidate_key" value="<?= e($cand['candidate_key']) ?>">
                        <input type="hidden" name="quoted_unit_price" value="<?= e((string) $cand['unit_price']) ?>">
                        <input type="hidden" name="quoted_total" value="<?= e((string) $cand['effective_total']) ?>">
                        <input type="hidden" name="quoted_qty" value="<?= e((string) $cand['add_qty']) ?>">
                        <button type="submit" class="btn-apple upgrade-confirm-btn">Thêm linh kiện mới vào giỏ</button>
                    </form>
                    <p class="upgrade-confirm-note">Chỉ thêm linh kiện mới vào giỏ hàng; linh kiện cũ giữ lại không bị tính tiền.</p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
