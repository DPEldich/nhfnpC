<?php use App\Core\View; ?>
<header class="report-heading"><h1><?= $tab === 'accounts' ? 'Tài khoản người dùng' : 'Đối tác nhà cung cấp' ?></h1>
    <?php if ($tab === 'suppliers'): ?><button class="btn-apple" data-bs-toggle="modal" data-bs-target="#supplier-modal"><?php View::partial('icon', ['name' => 'plus-lg']); ?> Thêm Nhà cung cấp</button>
    <?php elseif ($canCreate): ?><button class="btn-apple" data-bs-toggle="modal" data-bs-target="#user-modal" data-operation="create"><?php View::partial('icon', ['name' => 'plus-lg']); ?> Thêm người dùng</button><?php endif; ?></header>
<nav class="ops-tabs" aria-label="Quản lý tài khoản"><a href="<?= e(url('admin/users.php')) ?>" <?= $tab === 'accounts' ? 'aria-current="page"' : '' ?>>Tài khoản người dùng</a>
    <a href="<?= e(url('admin/users.php?tab=suppliers')) ?>" <?= $tab === 'suppliers' ? 'aria-current="page"' : '' ?>>Đối tác nhà cung cấp</a></nav>
<?php if ($notice): ?><p class="alert alert-success" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($tab === 'accounts'): ?>
    <button class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#account-filters">Bộ lọc tài khoản</button>
    <section class="report-panel filter-panel offcanvas-lg offcanvas-bottom" id="account-filters" tabindex="-1" aria-label="Bộ lọc tài khoản">
    <div class="offcanvas-header"><h2>Bộ lọc tài khoản</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#account-filters" aria-label="Đóng"></button></div>
    <form class="user-filters" method="get" action="<?= e(url('admin/users.php')) ?>">
        <label>Vai trò<select class="form-select" name="role"><option value="">Tất cả vai trò</option><?php foreach ($roles as $r): ?>
            <option value="<?= e($r['code']) ?>" <?= $role === $r['code'] ? 'selected' : '' ?>><?= e($r['code'] . ' · ' . $r['priority']) ?></option><?php endforeach; ?></select></label>
        <label>Trạng thái<select class="form-select" name="status"><option value="">Tất cả tài khoản hiện có</option><?php foreach (['active' => 'Hoạt động','blocked' => 'Đã khóa','deleted' => 'Đã xóa mềm'] as $s => $label): ?>
            <option value="<?= e($s) ?>" <?= $s === $status ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <button class="subtle-button">Lọc tài khoản</button><a class="ops-link" href="<?= e(url('admin/users.php')) ?>">Xóa bộ lọc</a>
    </form></section>
    <section class="report-panel"><div class="panel-heading"><div><h2>Danh sách tài khoản</h2><p><?= $canCreate ? 'ADMIN quản lý các tài khoản có mức ưu tiên dưới 100.' : 'QLY được khóa và mở khóa tài khoản NV, KH.' ?></p></div><span class="muted"><?= e(count($accounts)) ?> tài khoản</span></div>
        <div class="table-responsive"><table class="admin-table ops-table"><thead><tr><th>Người dùng</th><th>Vai trò</th><th>Điện thoại</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>
        <?php foreach ($accounts as $u):
            $statePill = ['active' => 'status-success', 'blocked' => 'status-danger', 'deleted' => 'status-neutral'][$u['state']] ?? 'status-neutral';
        ?><tr><td><strong><?= e($u['full_name']) ?></strong><small><?= e($u['email']) ?></small></td>
            <td><?= e($u['role']['code']) ?><small>Ưu tiên <?= e($u['role']['priority']) ?></small></td><td><?= e($u['phone'] ?: '—') ?></td>
            <td><span class="status-pill <?= e($statePill) ?>"><?= e(['active'=>'Hoạt động','blocked'=>'Đã khóa','deleted'=>'Đã xóa mềm'][$u['state']]) ?></span>
                <?php if ($u['state'] === 'blocked'): ?><small><?= e($u['blocked_reason'] ?? '') ?></small><?php endif; ?></td>
            <td><div class="operation-buttons" data-account="<?= e(json_encode(array_intersect_key($u, array_flip(['id','full_name','email','phone','role_id','revision'])), JSON_UNESCAPED_UNICODE)) ?>">
                <?php foreach ($u['actions'] as $a):
                    $btnCls = match ($a) { 'block' => 'ops-link ops-warning', 'delete' => 'ops-link ops-danger', default => 'ops-link' };
                ?><button type="button" class="<?= e($btnCls) ?>" data-operation="<?= e($a) ?>" data-bs-toggle="modal"
                    data-bs-target="<?= $a === 'edit' ? '#user-modal' : '#account-action' ?>"><?= e(['edit'=>'Sửa','block'=>'Khóa','unblock'=>'Mở khóa','delete'=>'Xóa mềm'][$a]) ?></button><?php endforeach; ?>
                <?php if (!$u['actions']): ?>—<?php endif; ?></div></td></tr><?php endforeach; ?>
        </tbody></table></div><?php if (!$accounts): ?><p class="empty-state">Không có tài khoản phù hợp.</p><?php endif; ?></section>
    <?php View::partial('admin_user_modals', compact('canCreate','roles')); ?>
<?php else: ?>
    <section class="report-panel"><div class="panel-heading"><h2>Danh sách đối tác</h2><span class="muted"><?= e(count($partners)) ?> nhà cung cấp</span></div>
        <div class="table-responsive"><table class="admin-table ops-table"><thead><tr><th>Nhà cung cấp</th><th>Người liên hệ</th><th>Tài khoản cổng NCC</th><th>Địa chỉ</th><th>Trạng thái</th></tr></thead><tbody>
        <?php foreach ($partners as $p): ?><tr><td><strong><?= e($p['company_name']) ?></strong><small><?= e($p['code']) ?></small></td>
            <td><?= e($p['contact_name'] ?: '—') ?><small><?= e($p['phone']) ?></small></td><td><?= e($names[$p['user_id']]) ?></td>
            <td><?= e($p['address'] ?: '—') ?></td><td><span class="status-pill <?= $p['status'] === 'active' ? 'status-success' : 'status-neutral' ?>"><?= $p['status'] === 'active' ? 'Đang hợp tác' : 'Ngừng hợp tác' ?></span></td></tr><?php endforeach; ?>
        </tbody></table></div></section>
    <?php View::partial('admin_supplier_modal', compact('available')); ?>
<?php endif; ?>
