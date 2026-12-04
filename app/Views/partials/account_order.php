<?php
$code = $order['order_code'];
$parts = $eligible[$code];
$upgradeMachines = isset($upgradeEligible[$code]) && is_array($upgradeEligible[$code])
    ? $upgradeEligible[$code]
    : ($order['customer_id'] !== null ? \App\Services\PcUpgradeService::eligibleMachinesForOrder($order, (int) $order['customer_id']) : []);
$orderPill = !empty($order['returned_at']) ? 'status-warning' : match ($order['order_status']) {
    'completed' => 'status-success',
    'pending' => 'status-warning',
    'cancelled' => 'status-danger',
    default => 'status-info',
};
?>
<article class="surface-card history-card">
    <header><div><p class="studio-meta"><?= e(format_datetime($order['created_at'])) ?></p><h3><?= e($code) ?></h3></div>
        <span class="order-state status-pill <?= e($orderPill) ?>"><?= e(!empty($order['returned_at']) ? 'Đã trả hàng' : $statuses[$order['order_status']]) ?></span></header>
    <div class="order-items"><?php foreach ($order['items'] as $item): ?>
        <p><span><?= e($item['quantity']) ?> × <?= e($item['product_name_snapshot']) ?></span>
        <?php if ($order['order_status'] === 'completed' && $order['payment_status'] === 'paid' && isset($reviewLinks[$item['variant_id']])): ?>
            <a class="order-link" href="<?= e(url('product.php?slug=' . rawurlencode($reviewLinks[$item['variant_id']]) . '#reviews')) ?>">Đánh giá</a>
        <?php endif; ?></p>
    <?php endforeach; ?></div>
    <div class="order-footer">
        <p class="order-total">Tổng cộng <strong><?= e(format_vnd($order['total_amount'])) ?></strong></p>
        <div class="order-actions"><a class="soft-button" href="<?= e(url('reorder.php?code=' . rawurlencode($code))) ?>">Mua lại</a>
            <a class="soft-button" href="<?= e(url('invoice.php?code=' . rawurlencode($code))) ?>">Xem hóa đơn</a>
            <?php if (count($upgradeMachines) === 1): ?>
                <a class="soft-button" href="<?= e(url('pc-upgrade.php?' . http_build_query(['code' => $code, 'item' => $upgradeMachines[0]['order_item_id']]))) ?>">Nâng cấp PC</a>
            <?php elseif (count($upgradeMachines) > 1): ?>
                <form class="d-flex flex-wrap align-items-center gap-2 mw-100" method="get" action="<?= e(url('pc-upgrade.php')) ?>">
                    <input type="hidden" name="code" value="<?= e($code) ?>">
                    <select class="form-select w-auto mw-100" name="item" aria-label="<?= e('Chọn máy PC cần nâng cấp từ đơn ' . $code) ?>">
                        <?php foreach ($upgradeMachines as $idx => $m): ?>
                            <option value="<?= e((string) $m['order_item_id']) ?>"><?= e('Máy #' . ($idx + 1) . ' · ' . $m['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="soft-button">Nâng cấp PC</button>
                </form>
            <?php endif; ?>
            <?php if (in_array($order['order_status'], ['pending', 'confirmed'], true)): ?>
            <form method="post" data-cancel-order action="<?= e(url('account.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel">
                <input type="hidden" name="code" value="<?= e($code) ?>"><button class="soft-button danger-soft-button">Hủy đơn</button></form><?php endif; ?>
        </div>
    </div>
    <details class="order-panel"><summary>Chi tiết đơn hàng</summary>
        <p><?= e($order['customer_name']) ?> · <?= e($order['customer_phone']) ?><br><?= e($order['shipping_address']) ?></p>
        <?php foreach ($order['items'] as $item): foreach ($item['components'] ?: [$item] as $part): ?>
            <div class="serial-row"><strong><?= e($part['sku_snapshot']) ?></strong>
            <?php foreach ($part['serials'] ?? [] as $serial): ?>
                <div><?= e($serial['serial_code']) ?> · <?= e($serial['warranty_end_date'] ? 'Bảo hành đến ' . format_date($serial['warranty_end_date']) : 'Chưa bắt đầu bảo hành') ?></div>
            <?php endforeach; ?>
            <?php if (empty($part['serials'])): ?><small>Chưa ghi nhận serial · <?= e($part['warranty_months']) ?> tháng bảo hành</small><?php endif; ?></div>
        <?php endforeach; endforeach; ?>
    </details>
    <?php if ($parts): ?><details class="order-panel"><summary>Yêu cầu bảo hành</summary>
        <form class="warranty-form" method="post" action="<?= e(url('account.php')) ?>"><?= csrf_field() ?>
            <input type="hidden" name="code" value="<?= e($code) ?>"><input type="hidden" name="action" value="claim">
            <label>Linh kiện đã mua<select class="form-select" required name="serial"><?php foreach ($parts as $part): ?>
                <option value="<?= e($part['id']) ?>"><?= e($part['serial_code'] . ' · ' . $part['name']) ?></option><?php endforeach; ?></select></label>
            <label>Mô tả sự cố<textarea class="form-control" name="issue" maxlength="2000" rows="3" required></textarea></label>
            <button class="btn-apple">Gửi yêu cầu</button></form></details><?php endif; ?>
</article>
