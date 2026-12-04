<?php use App\Core\View; ?>
<section class="shell purchase purchase-page invoice-page">
<?php if (!$order): ?><h1>Không tìm thấy hóa đơn</h1><a href="<?= e(url($adminView ? ($fromOrders ? 'admin/orders.php' : 'admin/index.php') : 'account.php')) ?>"><?= $adminView ? ($fromOrders ? 'Quay lại đơn hàng' : 'Quay lại bảng điều khiển') : 'Xem lịch sử đơn hàng' ?></a>
<?php else: ?>
    <?php if (!$adminView): ?><div class="invoice-banner no-print"><span aria-hidden="true"><?php View::partial('icon', ['name' => 'check2']); ?></span><div><h2><?= e(!empty($order['returned_at']) ? 'Đã trả hàng' : (['pending' => 'Đặt hàng thành công', 'cancelled' => 'Đơn hàng đã hủy'][$order['order_status']] ?? 'Đã ghi nhận đơn hàng')) ?></h2>
        <p>Hóa đơn đã được lưu trong lịch sử mua hàng của bạn.</p></div></div><?php endif; ?>
    <article class="invoice"><div class="invoice-heading"><div><p class="invoice-brand"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</p><h1>Hóa đơn bán hàng</h1></div>
        <div><strong><?= e($order['order_code']) ?></strong><?php if ($order['order_status'] === 'cancelled'): ?><small><?= !empty($order['returned_at']) ? 'Đã trả hàng' : 'Đã hủy' ?></small><?php endif; ?><small><?= e(format_datetime($order['created_at'])) ?></small></div></div>
        <div class="invoice-parties"><div><h3>Người nhận</h3><strong><?= e($order['customer_name']) ?></strong><br><?= e($order['customer_phone']) ?><br><?= e($order['shipping_address']) ?></div>
            <div><h3>Thanh toán</h3><?= e($payments[$order['payment_method']] ?? $order['payment_method']) ?><br>
                <?= e(['paid' => 'Đã thanh toán','unpaid' => 'Chưa thanh toán','refunded' => 'Đã hoàn tiền'][$order['payment_status']]) ?></div></div>
        <div class="table-responsive"><table class="table order-table"><thead><tr><th>Sản phẩm</th><th>SL</th><th>Đơn giá</th><th>Thành tiền</th></tr></thead><tbody>
            <?php foreach ($order['items'] as $item): ?><tr><th><?= e($item['product_name_snapshot']) ?><small><?= e($item['sku_snapshot']) ?></small><?php if ($order['order_channel']==='offline_pos' && !empty($item['serials'])): ?><small>Serial · <?= e(implode(', ',array_column($item['serials'],'serial_code'))) ?></small><?php endif; ?></th>
                <td><?= e($item['quantity']) ?></td><td><?= e(format_vnd($item['unit_price'])) ?></td><td><?= e(format_vnd($item['line_total'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php foreach ($order['items'] as $item): if (!$item['components']) continue; ?>
            <h3>Cấu hình &amp; bảo hành · <?= e($item['sku_snapshot']) ?></h3>
            <div class="table-responsive"><table class="table order-table component-table"><thead><tr><th>Linh kiện</th><th>SKU</th><th>SL</th><th>Hạn bảo hành</th></tr></thead><tbody>
                <?php foreach ($item['components'] as $part): ?><tr><td><?= e($part['component_name_snapshot']) ?></td><td><?= e($part['sku_snapshot']) ?></td><td><?= e($part['quantity']) ?></td>
                    <td><?= e(!empty($part['warranty_end_date']) ? format_date($part['warranty_end_date']) : $part['warranty_months'] . ' tháng từ ngày bàn giao') ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endforeach; ?>
        <?php if ($adminView && isset($_SESSION['pos_secrets'][$order['order_code']])): ?><p>Mã bí mật bảo hành POS <strong><?= e($_SESSION['pos_secrets'][$order['order_code']]) ?></strong></p><?php endif; ?>
        <dl class="order-totals invoice-total"><div><dt>Tạm tính</dt><dd><?= e(format_vnd($order['subtotal'])) ?></dd></div>
            <div><dt>Giảm giá</dt><dd><?= e(($order['discount_amount'] ? '−' : '') . format_vnd($order['discount_amount'])) ?></dd></div>
            <div><dt>Phí giao hàng</dt><dd><?= e(format_vnd($order['shipping_fee'])) ?></dd></div>
            <div class="grand-total"><dt>Tổng cộng</dt><dd><?= e(format_vnd($order['total_amount'])) ?></dd></div></dl>
    </article>
    <?php $upgradeList = (!$adminView && !empty($upgradeMachines) && is_array($upgradeMachines)) ? $upgradeMachines : []; ?>
    <?php if (count($upgradeList) > 1): ?>
        <section class="no-print mb-3 p-3 rounded-4 border bg-body-tertiary">
            <h2 class="h6 mb-2">Nâng cấp PC từ hóa đơn này</h2>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($upgradeList as $idx => $m): ?>
                    <a class="secondary-action" href="<?= e(url('pc-upgrade.php?' . http_build_query(['code' => $order['order_code'], 'item' => $m['order_item_id']]))) ?>">
                        <?= e('Nâng cấp #' . ($idx + 1) . ' · ' . $m['label']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <div class="invoice-actions"><button class="btn-apple" id="print-invoice">In hóa đơn</button>
        <?php if (count($upgradeList) === 1): ?>
            <a class="secondary-action no-print" href="<?= e(url('pc-upgrade.php?' . http_build_query(['code' => $order['order_code'], 'item' => $upgradeList[0]['order_item_id']]))) ?>">Nâng cấp PC từ đơn này</a>
        <?php endif; ?>
        <a class="secondary-action" href="<?= e(url($adminView ? ($fromOrders ? 'admin/orders.php' : 'admin/index.php') : 'account.php')) ?>"><?= $adminView ? ($fromOrders ? 'Quay lại đơn hàng' : 'Quay lại bảng điều khiển') : 'Xem lịch sử đơn hàng' ?></a></div>
<?php endif; ?></section>
