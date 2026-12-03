<?php use App\Core\View; ?>
<section class="shell workspace">
    <header class="workspace-heading"><p class="eyebrow">Tài khoản</p><h1><?= e($buyer['full_name']) ?></h1></header>
    <div class="account-grid">
        <nav class="account-menu" aria-label="Tài khoản cá nhân">
            <?php foreach ($menu as $key => $label): ?>
                <a href="<?= e(url('account.php?section=' . $key)) ?>" <?= $key === $section ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            <form method="post" action="<?= e(url('auth.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button>Đăng xuất</button></form>
        </nav>
        <div class="account-content"><h2><?= e($menu[$section]) ?></h2>
            <?php if (!empty($error)): ?><p class="alert alert-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
            <?php if ($notice): ?><p class="account-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
            <?php if ($section === 'orders'): ?>
                <form class="history-filter" method="get" action="<?= e(url('account.php')) ?>"><label for="order-status">Trạng thái</label>
                    <select id="order-status" class="form-select" name="status"><option value="">Tất cả trạng thái</option>
                    <?php foreach ($statuses as $key => $label): ?><option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                    <button class="soft-button">Lọc</button></form>
                <?php if (!$orders): ?><p class="surface-card">Chưa có đơn hàng<?= $status ? ' ở trạng thái này' : '' ?>.</p><?php endif; ?>
                <?php foreach ($orders as $order) View::partial('account_order', compact('order', 'statuses', 'eligible', 'reviewLinks')); ?>
                <?php if (($orderTotalPages ?? 1) > 1) View::partial('pagination', [
                    'totalPages' => $orderTotalPages, 'page' => $orderPage ?? 1, 'path' => 'account.php',
                    'params' => array_filter(['section' => 'orders', 'status' => $status]),
                ]); ?>
            <?php elseif ($section === 'profile'): ?>
                <form class="surface-card account-form" method="post" action="<?= e(url('account.php')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
                    <label>Email đăng nhập<input class="form-control" type="email" value="<?= e($buyer['email']) ?>" disabled></label>
                    <label>Họ và tên<input class="form-control" name="full_name" required minlength="2" maxlength="150" value="<?= e($buyer['full_name']) ?>"></label>
                    <label>Số điện thoại<input class="form-control" name="phone" type="tel" required pattern="0[0-9]{9}" maxlength="10" value="<?= e($buyer['phone']) ?>"></label>
                    <button class="btn-apple">Lưu thay đổi</button>
                </form>
            <?php elseif ($section === 'addresses'): ?>
                <?php $addrFields = ['receiver_name' => 'Họ tên người nhận', 'receiver_phone' => 'Số điện thoại', 'province' => 'Tỉnh / Thành phố', 'district' => 'Quận / Huyện', 'ward' => 'Phường / Xã', 'street_address' => 'Số nhà, tên đường']; ?>
                <?php if (!$addresses): ?><p class="surface-card">Sổ địa chỉ đang trống. Thêm địa chỉ mới bên dưới để đặt hàng nhanh hơn.</p><?php endif; ?>
                <?php foreach ($addresses as $a): ?><article class="surface-card address-card">
                    <div class="address-head"><div><h3><?= e($a['receiver_name']) ?></h3>
                        <p><?= e($a['receiver_phone']) ?><?php if ($a['is_default']): ?> · <strong class="default-tag">Địa chỉ mặc định</strong><?php endif; ?></p>
                        <p><?= e(implode(', ', [$a['street_address'], $a['ward'], $a['district'], $a['province']])) ?></p></div>
                    <div class="order-actions">
                        <?php if (!$a['is_default']): ?><form method="post" action="<?= e(url('account.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="default_address"><input type="hidden" name="address_id" value="<?= e($a['id']) ?>"><button class="soft-button">Đặt mặc định</button></form><?php endif; ?>
                        <form method="post" action="<?= e(url('account.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_address"><input type="hidden" name="address_id" value="<?= e($a['id']) ?>"><button class="soft-button danger-soft-button">Xóa</button></form>
                    </div></div>
                    <details class="order-panel"><summary>Chỉnh sửa địa chỉ</summary>
                        <form class="account-form address-fields" method="post" action="<?= e(url('account.php')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="update_address"><input type="hidden" name="address_id" value="<?= e($a['id']) ?>">
                            <?php foreach ($addrFields as $f => $lbl): ?><label><?= e($lbl) ?><input class="form-control" name="<?= e($f) ?>" value="<?= e($a[$f]) ?>" required <?= $f === 'receiver_phone' ? 'type="tel" pattern="0[0-9]{9}" maxlength="10"' : 'maxlength="255"' ?>></label><?php endforeach; ?>
                            <label class="form-check address-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" <?= $a['is_default'] ? 'checked' : '' ?>> Đặt làm địa chỉ mặc định</label>
                            <button class="btn-apple">Lưu địa chỉ</button>
                        </form>
                    </details>
                </article><?php endforeach; ?>
                <section class="surface-card"><h3>Thêm địa chỉ giao hàng mới</h3>
                    <form class="account-form address-fields mt-3" method="post" action="<?= e(url('account.php')) ?>" id="add-address-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="add_address">
                        <?php foreach ($addrFields as $f => $lbl): ?><label><?= e($lbl) ?><input class="form-control" name="<?= e($f) ?>" value="<?= e($f === 'receiver_name' ? $buyer['full_name'] : ($f === 'receiver_phone' ? $buyer['phone'] : '')) ?>" required <?= $f === 'receiver_phone' ? 'type="tel" pattern="0[0-9]{9}" maxlength="10"' : 'maxlength="255"' ?>></label><?php endforeach; ?>
                        <label class="form-check address-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" <?= !$addresses ? 'checked' : '' ?>> Đặt làm địa chỉ mặc định</label>
                        <button class="btn-apple">Thêm vào sổ địa chỉ</button>
                    </form>
                </section>
            <?php elseif ($section === 'warranty'): ?>
                <?php if (!$claims): ?><p class="surface-card">Chưa có yêu cầu bảo hành. Bạn có thể gửi yêu cầu từ đơn hàng đã hoàn tất.</p><?php endif; ?>
                <?php foreach ($claims as $claim):
                    $cPill = match ($claim['status']) {
                        'completed' => 'status-success',
                        'rejected' => 'status-danger',
                        'submitted', 'supplier_processing' => 'status-warning',
                        default => 'status-info',
                    };
                ?><article class="surface-card"><p class="studio-meta"><?= e(format_datetime($claim['created_at'])) ?></p>
                    <div class="address-head"><h3><?= e($claim['claim_code']) ?></h3><span class="status-pill <?= e($cPill) ?>"><?= e($claimStatuses[$claim['status']]) ?></span></div>
                    <p><?= e($serialCodes[$claim['serial_id']] ?? '') ?></p><p><?= e($claim['issue_description']) ?></p></article><?php endforeach; ?>
                <a class="soft-button" href="<?= e(url('warranty.php')) ?>">Tra cứu bảo hành</a>
                <a class="soft-button" href="<?= e(url('account.php?status=completed')) ?>">Xem đơn đã hoàn tất</a>
            <?php else: ?>
                <?php if (!$builds): ?><p>Bạn chưa lưu cấu hình PC nào.</p><?php endif; ?>
                <?php foreach ($builds as $build): ?><article class="surface-card"><h3><?= e($build['name']) ?></h3>
                    <p><?= e(array_sum($build['items'])) ?> linh kiện</p>
                    <div class="order-actions build-card-actions">
                        <a class="soft-button" href="<?= e(url('build-pc.php?build=' . rawurlencode($build['id']))) ?>">Mở cấu hình</a>
                        <?php if (array_sum($build['items']) > 0): ?>
                            <a class="soft-button" href="<?= e(url('build-quote.php?build=' . rawurlencode($build['id']))) ?>">In báo giá</a>
                        <?php endif; ?>
                    </div>
                </article><?php endforeach; ?>
                <a class="btn-apple" href="<?= e(url('build-pc.php')) ?>">Đến Build PC Studio</a>
            <?php endif; ?>
        </div>
    </div>
</section>
