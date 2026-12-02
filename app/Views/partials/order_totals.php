<dl class="order-totals">
    <div><dt>Tạm tính</dt><dd><?= e(format_vnd($quote['subtotal'])) ?></dd></div>
    <div><dt><?= e(($quote['promotion']['code'] ?? null) ?: ($quote['promotion'] ? 'Ưu đãi nhân viên' : 'Giảm giá')) ?></dt>
        <dd><?= e(($quote['discount_amount'] ? '−' : '') . format_vnd($quote['discount_amount'])) ?></dd></div>
    <div><dt>Phí giao hàng</dt><dd><?= e($quote['shipping_fee'] ? format_vnd($quote['shipping_fee']) : 'Miễn phí') ?></dd></div>
    <div class="grand-total"><dt>Tổng cộng</dt><dd><?= e(format_vnd($quote['total_amount'])) ?></dd></div>
</dl>
