<section class="report-panel order-panel" id="order-panel" aria-labelledby="order-title">
    <div class="panel-heading"><div><h2 id="order-title"><?= e($order['order_code']) ?></h2><p><?= e($order['customer_name']) ?> · <?= e($order['customer_phone']) ?></p></div>
        <a class="ops-link" href="<?= e(url('invoice.php?' . http_build_query(['code' => $order['order_code'], 'view' => 'admin','from' => 'orders']))) ?>">In hóa đơn ›</a></div>
    <?php if ($order['order_status'] !== 'cancelled'): ?>
        <ol class="order-steps" aria-label="Tiến độ đơn"><?php $reached = true; foreach ($steps as $key => $step): $current = $key === $order['order_status']; ?>
            <li class="<?= $reached ? 'reached' : '' ?>" <?= $current ? 'aria-current="step"' : '' ?>><span></span><?= e($step) ?></li>
        <?php if ($current) $reached = false; endforeach; ?></ol>
    <?php else: ?><p class="order-terminal"><?= !empty($order['returned_at']) ? 'Đã nhận lại hàng' : 'Đơn hàng đã hủy' ?></p><?php endif; ?>
    <div class="order-content"><p><?= e($order['shipping_address'] ?: 'Nhận tại quầy') ?></p>
        <ul class="order-lines"><?php foreach ($order['items'] as $line): ?><li><div><?= e($line['product_name_snapshot']) ?><small><?= e($line['sku_snapshot']) ?></small>
                <?php foreach ($line['components'] ?: [$line] as $part): if (!$part['serials']) continue; ?>
                    <small><?= e($part['component_name_snapshot'] ?? 'Serial') ?> · <?= e(implode(', ', array_column($part['serials'], 'serial_code'))) ?></small>
                <?php endforeach; ?></div>
            <span>× <?= e($line['quantity']) ?></span></li><?php endforeach; ?></ul>
        <p><strong><?= e(format_vnd($order['total_amount'])) ?></strong> · <span class="status-pill <?= e(['paid' => 'status-success', 'unpaid' => 'status-warning', 'refunded' => 'status-neutral'][$order['payment_status']] ?? 'status-neutral') ?>"><?= e(['unpaid' => 'Chưa thu tiền','paid' => 'Đã thu tiền','refunded' => 'Đã hoàn tiền'][$order['payment_status']]) ?></span></p>
        <?php if ($actions):
            $destructiveOps = ['cancel', 'return', 'refund'];
            $positiveActions = array_values(array_diff($actions, $destructiveOps));
            $dangerActions = array_values(array_intersect($actions, $destructiveOps));
        ?><form method="post" action="<?= e(url($path)) ?>" id="order-actions">
            <?= csrf_field() ?><input type="hidden" name="action">
            <div class="order-action-bar">
                <?php if ($positiveActions): ?><div class="operation-buttons"><?php foreach ($positiveActions as $action): ?><button type="button" class="<?= in_array($action, ['confirm', 'ship', 'complete'], true) ? 'btn-apple' : 'subtle-button' ?>"
                    data-operation="<?= e($action) ?>" data-bs-toggle="modal" data-bs-target="#confirm-order"><?= e($labels[$action]) ?></button><?php endforeach; ?></div><?php endif; ?>
                <?php if ($dangerActions): ?><div class="operation-buttons operation-danger"><?php foreach ($dangerActions as $action): ?><button type="button" class="subtle-button danger-outline-btn"
                    data-operation="<?= e($action) ?>" data-bs-toggle="modal" data-bs-target="#confirm-order"><?= e($labels[$action]) ?></button><?php endforeach; ?></div><?php endif; ?>
            </div>
            <div class="modal fade" id="confirm-order" tabindex="-1" aria-labelledby="confirm-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                <div class="modal-header"><h2 id="confirm-title">Xác nhận thao tác</h2></div><div class="modal-body"><strong><?= e($order['order_code']) ?></strong><p id="order-effect" class="mt-2"></p>
                <label id="return-inspection" hidden><input type="checkbox" name="inspected" value="1"> Hàng không serial đã kiểm tra đạt, nhập lại tồn bán được</label></div>
                <div class="modal-footer"><button type="button" class="subtle-button" data-bs-dismiss="modal">Quay lại</button><button class="btn-apple" data-confirm-order-btn>Xác nhận</button></div>
            </div></div></div>
        </form><?php endif; ?>
    </div>
</section>
