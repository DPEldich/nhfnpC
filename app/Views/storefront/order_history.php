<section class="shell purchase purchase-page">
    <nav class="purchase-crumb"><a href="<?= e(url('index.php')) ?>">Cửa hàng</a><span>›</span>Tài khoản</nav>
    <div class="history-head"><div><h1>Lịch sử mua hàng<span>.</span></h1>
        <p class="subtle"><?= e($buyer['full_name']) ?> · <?= e($buyer['email']) ?></p></div>
        <form method="post" action="<?= e(url('auth.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="logout">
            <button class="secondary-action">Đăng xuất</button></form></div>
    <?php if (!$orders): ?><p>Bạn chưa có đơn hàng.</p><a class="btn-apple" href="<?= e(url('catalog.php')) ?>">Khám phá sản phẩm</a>
    <?php else: ?><div class="table-responsive"><table class="table order-table"><thead><tr><th>Mã đơn</th><th>Ngày đặt</th><th>Trạng thái</th><th>Tổng tiền</th><th></th></tr></thead><tbody>
        <?php foreach ($orders as $order): ?><tr><th><?= e($order['order_code']) ?></th><td><?= e(date('d/m/Y', strtotime($order['created_at']))) ?></td>
            <td><?= e(['pending' => 'Chờ xác nhận','confirmed' => 'Đã xác nhận','shipping' => 'Đang giao','completed' => 'Hoàn tất','cancelled' => 'Đã hủy'][$order['order_status']]) ?></td>
            <td><?= e(format_vnd($order['total_amount'])) ?></td><td><a href="<?= e(url('invoice.php?code=' . $order['order_code'])) ?>">Xem hóa đơn</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
