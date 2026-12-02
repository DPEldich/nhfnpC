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
            <?php if ($notice): ?><p class="account-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
            <?php if ($section === 'orders'): ?>
                <form class="history-filter" method="get" action="<?= e(url('account.php')) ?>"><label for="order-status">Trạng thái</label>
                    <select id="order-status" class="form-select" name="status"><option value="">Tất cả trạng thái</option>
                    <?php foreach ($statuses as $key => $label): ?><option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                    <button class="soft-button">Lọc</button></form>
                <?php if (!$orders): ?><p class="surface-card">Chưa có đơn hàng<?= $status ? ' ở trạng thái này' : '' ?>.</p><?php endif; ?>
                <?php foreach ($orders as $order) View::partial('account_order', compact('order', 'statuses', 'eligible', 'reviewLinks')); ?>
            <?php elseif ($section === 'profile'): ?>
                <dl class="surface-card profile-list"><?php foreach (['full_name' => 'Họ tên', 'email' => 'Email', 'phone' => 'Điện thoại'] as $field => $label): ?>
                    <dt><?= e($label) ?></dt><dd><?= e($buyer[$field]) ?></dd><?php endforeach; ?></dl>
            <?php elseif ($section === 'addresses'): ?>
                <?php if (!$addresses): ?><p class="surface-card">Sổ địa chỉ trống. Bạn có thể nhập địa chỉ nhận hàng khi thanh toán.</p><?php endif; ?>
                <?php foreach ($addresses as $a): ?><article class="surface-card"><h3><?= e($a['receiver_name']) ?></h3>
                    <p><?= e($a['receiver_phone']) ?><?= $a['is_default'] ? ' · Địa chỉ mặc định' : '' ?></p>
                    <p><?= e(implode(', ', [$a['street_address'], $a['ward'], $a['district'], $a['province']])) ?></p></article><?php endforeach; ?>
            <?php elseif ($section === 'warranty'): ?>
                <?php if (!$claims): ?><p class="surface-card">Chưa có yêu cầu bảo hành. Bạn có thể gửi yêu cầu từ đơn hàng đã hoàn tất.</p><?php endif; ?>
                <?php foreach ($claims as $claim): ?><article class="surface-card"><p class="studio-meta"><?= e($claim['created_at']) ?></p>
                    <h3><?= e($claim['claim_code']) ?></h3><strong><?= e($claimStatuses[$claim['status']]) ?></strong>
                    <p><?= e($serialCodes[$claim['serial_id']] ?? '') ?></p><p><?= e($claim['issue_description']) ?></p></article><?php endforeach; ?>
                <a class="soft-button" href="<?= e(url('warranty.php')) ?>">Tra cứu bảo hành</a>
                <a class="soft-button" href="<?= e(url('account.php?status=completed')) ?>">Xem đơn đã hoàn tất</a>
            <?php else: ?>
                <?php if (!$builds): ?><p>Bạn chưa lưu cấu hình PC nào.</p><?php endif; ?>
                <?php foreach ($builds as $build): ?><article class="surface-card"><h3><?= e($build['name']) ?></h3>
                    <p><?= e(array_sum($build['items'])) ?> linh kiện</p>
                    <a class="soft-button" href="<?= e(url('build-pc.php?build=' . rawurlencode($build['id']))) ?>">Mở cấu hình</a></article><?php endforeach; ?>
                <a class="btn-apple" href="<?= e(url('build-pc.php')) ?>">Đến Build PC Studio</a>
            <?php endif; ?>
        </div>
    </div>
</section>
