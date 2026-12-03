<?php use App\Core\View; ?>
<section class="shell purchase purchase-page invoice-page quote-page">
<?php if (!$quote): ?>
    <h1>Không tìm thấy báo giá cấu hình</h1>
    <p class="subtle">Cấu hình không tồn tại hoặc không thuộc tài khoản của bạn.</p>
    <div class="invoice-actions no-print">
        <a class="btn-apple" href="<?= e(url('account.php?section=builds')) ?>">Cấu hình đã lưu</a>
        <a class="secondary-action" href="<?= e(url('build-pc.php')) ?>">Mở Build PC Studio</a>
    </div>
<?php else: ?>
    <article class="invoice quote-document">
        <div class="invoice-heading quote-heading">
            <div>
                <p class="invoice-brand"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</p>
                <h1>Báo giá cấu hình PC</h1>
            </div>
            <div class="quote-meta">
                <strong><?= e($quote['name']) ?></strong>
                <small>Lập ngày <time datetime="<?= e($quote['issued_at_iso']) ?>"><?= e($quote['issued_at_display']) ?></time></small>
            </div>
        </div>

        <?php if ($quote['is_empty']): ?>
            <p class="quote-empty-note">Cấu hình này chưa có linh kiện nào. Hãy chọn linh kiện trong Build PC Studio trước khi in báo giá.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table order-table quote-table">
                    <thead>
                        <tr>
                            <th scope="col">Linh kiện</th>
                            <th scope="col">SKU</th>
                            <th scope="col">Bảo hành</th>
                            <th scope="col" class="text-end quote-qty-col">SL</th>
                            <th scope="col" class="text-end">Đơn giá</th>
                            <th scope="col" class="text-end">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quote['items'] as $item): ?>
                            <tr>
                                <th scope="row">
                                    <?php if ($item['slot_label'] !== ''): ?>
                                        <small class="quote-slot-label"><?= e($item['slot_label']) ?></small>
                                    <?php endif; ?>
                                    <span class="quote-product-name"><?= e($item['product_name']) ?></span>
                                    <small><?= e($item['variant_name']) ?></small>
                                    <?php if (!$item['is_active']): ?>
                                        <span class="status-pill status-neutral quote-status-badge">Ngừng bán</span>
                                    <?php endif; ?>
                                </th>
                                <td class="quote-sku-cell"><?= e($item['sku']) ?></td>
                                <td class="quote-warranty-cell"><?= e($item['warranty_months']) ?> tháng</td>
                                <td class="text-end quote-qty-col"><?= e($item['quantity']) ?></td>
                                <td class="text-end quote-money-cell"><?= e(format_vnd($item['unit_price'])) ?></td>
                                <td class="text-end quote-money-cell"><?= e(format_vnd($item['line_total'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <dl class="order-totals invoice-total">
                <div><dt>Số lượng linh kiện</dt><dd><?= e($quote['total_quantity']) ?> sản phẩm</dd></div>
                <div class="grand-total"><dt>Tổng cộng</dt><dd><?= e(format_vnd($quote['grand_total'])) ?></dd></div>
            </dl>
        <?php endif; ?>
    </article>

    <div class="invoice-actions no-print">
        <?php if (!$quote['is_empty']): ?>
            <button type="button" class="btn-apple" id="print-quote">In báo giá</button>
        <?php endif; ?>
        <a class="<?= $quote['is_empty'] ? 'btn-apple' : 'secondary-action' ?>" href="<?= e(url('build-pc.php?build=' . rawurlencode((string) $quote['id']))) ?>">Mở trong Build PC Studio</a>
        <a class="secondary-action" href="<?= e(url('account.php?section=builds')) ?>">Cấu hình đã lưu</a>
    </div>
<?php endif; ?>
</section>
