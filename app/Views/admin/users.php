<?php use App\Core\View;
$isStaff = $tab === 'staff';
$isAccounts = $tab === 'accounts';
$heading = match ($tab) {
    'staff' => 'Nhân viên',
    'suppliers' => 'Đối tác nhà cung cấp',
    default => 'Tài khoản người dùng',
};
$stateLabels = ['active' => 'Hoạt động', 'blocked' => 'Đã khóa', 'deleted' => 'Đã xóa mềm'];
$actionLabels = ['edit' => 'Sửa', 'block' => 'Khóa', 'unblock' => 'Mở khóa', 'delete' => 'Xóa mềm'];
?>
<header class="report-heading">
    <h1><?= e($heading) ?></h1>
    <?php if ($tab === 'suppliers'): ?>
        <button type="button" class="btn-apple" data-bs-toggle="modal" data-bs-target="#supplier-modal">
            <?php View::partial('icon', ['name' => 'plus-lg']); ?> Thêm Nhà cung cấp
        </button>
    <?php elseif ($canCreate): ?>
        <button type="button" class="btn-apple" data-bs-toggle="modal" data-bs-target="#user-modal" data-operation="create"
            data-scope="<?= e($isStaff ? 'staff' : 'accounts') ?>"
            data-nv-role-id="<?= e($nvRoleId) ?>">
            <?php View::partial('icon', ['name' => 'plus-lg']); ?> <?= $isStaff ? 'Thêm nhân viên' : 'Thêm người dùng' ?>
        </button>
    <?php endif; ?>
</header>

<nav class="ops-tabs" aria-label="Quản lý tài khoản">
    <a href="<?= e(url('admin/users.php')) ?>" <?= $isAccounts ? 'aria-current="page"' : '' ?>>Tài khoản người dùng</a>
    <a href="<?= e(url('admin/users.php?tab=staff')) ?>" <?= $isStaff ? 'aria-current="page"' : '' ?>>Nhân viên</a>
    <a href="<?= e(url('admin/users.php?tab=suppliers')) ?>" <?= $tab === 'suppliers' ? 'aria-current="page"' : '' ?>>Đối tác nhà cung cấp</a>
</nav>

<?php if ($notice): ?>
    <p class="alert alert-success" role="status"><?= e($notice) ?></p>
<?php endif; ?>

<?php if ($isStaff || $isAccounts):
    $filterId = $isStaff ? 'staff-filters' : 'account-filters';
    $filterTitle = $isStaff ? 'Tìm & lọc nhân viên' : 'Bộ lọc tài khoản';
    $listTitle = $isStaff ? 'Danh sách nhân viên (NV)' : 'Danh sách tài khoản';
    $listNote = $isStaff
        ? ($canCreate
            ? 'ADMIN tạo, sửa, khóa/mở khóa và xóa mềm tài khoản nhân viên (NV). Lịch sử giao dịch luôn được lưu giữ.'
            : 'QLY chỉ được khóa và mở khóa tài khoản nhân viên (NV). Phiên bị khóa sẽ mất hiệu lực ở yêu cầu kế tiếp.')
        : ($canCreate ? 'ADMIN quản lý các tài khoản có mức ưu tiên dưới 100.' : 'QLY được khóa và mở khóa tài khoản NV, KH.');
    $countSuffix = $isStaff ? ' nhân viên' : ' tài khoản';
    $emptyMsg = $isStaff ? 'Không có tài khoản nhân viên phù hợp.' : 'Không có tài khoản phù hợp.';
?>
    <button type="button" class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#<?= e($filterId) ?>"><?= e($filterTitle) ?></button>
    <section class="report-panel filter-panel offcanvas-lg offcanvas-bottom" id="<?= e($filterId) ?>" tabindex="-1" aria-label="<?= e($filterTitle) ?>">
        <div class="offcanvas-header">
            <h2><?= e($filterTitle) ?></h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#<?= e($filterId) ?>" aria-label="Đóng"></button>
        </div>
        <form class="user-filters" method="get" action="<?= e(url('admin/users.php')) ?>">
            <?php if ($isStaff): ?>
                <input type="hidden" name="tab" value="staff">
                <label class="user-search-field">Tìm nhân viên (tên, email, SĐT)
                    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Nhập họ tên, email hoặc số điện thoại" maxlength="150">
                </label>
            <?php else: ?>
                <label>Vai trò
                    <select class="form-select" name="role">
                        <option value="">Tất cả vai trò</option>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= e($r['code']) ?>" <?= $role === $r['code'] ? 'selected' : '' ?>><?= e($r['code'] . ' · ' . $r['priority']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label>Trạng thái
                <select class="form-select" name="status">
                    <option value=""><?= e($isStaff ? 'Tất cả nhân viên hiện có' : 'Tất cả tài khoản hiện có') ?></option>
                    <?php foreach ($stateLabels as $s => $label): ?>
                        <option value="<?= e($s) ?>" <?= $s === $status ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="subtle-button"><?= $isStaff ? 'Tìm & lọc' : 'Lọc tài khoản' ?></button>
            <a class="ops-link" href="<?= e(url($isStaff ? 'admin/users.php?tab=staff' : 'admin/users.php')) ?>">Xóa bộ lọc</a>
        </form>
    </section>

    <section class="report-panel">
        <div class="panel-heading">
            <div>
                <h2><?= e($listTitle) ?></h2>
                <p><?= e($listNote) ?></p>
            </div>
            <span class="muted"><?= e(count($accounts) . $countSuffix) ?></span>
        </div>
        <div class="table-responsive">
            <table class="admin-table ops-table">
                <thead>
                    <tr>
                        <th><?= $isStaff ? 'Nhân viên' : 'Người dùng' ?></th>
                        <th>Vai trò</th>
                        <th>Điện thoại</th>
                        <th>Trạng thái</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($accounts as $u):
                        $statePill = ['active' => 'status-success', 'blocked' => 'status-danger', 'deleted' => 'status-neutral'][$u['state']] ?? 'status-neutral';
                        $payload = array_intersect_key($u, array_flip(['id', 'full_name', 'email', 'phone', 'role_id', 'revision'])) + ['role_code' => $u['role']['code']];
                    ?>
                        <tr>
                            <td><strong><?= e($u['full_name']) ?></strong><small><?= e($u['email']) ?></small></td>
                            <td><?= e($u['role']['code']) ?><small>Ưu tiên <?= e($u['role']['priority']) ?></small></td>
                            <td><?= e($u['phone'] ?: '—') ?></td>
                            <td>
                                <span class="status-pill <?= e($statePill) ?>"><?= e($stateLabels[$u['state']]) ?></span>
                                <?php if ($u['state'] === 'blocked' && !empty($u['blocked_reason'])): ?>
                                    <small><?= e($u['blocked_reason']) ?></small>
                                <?php elseif ($u['state'] === 'deleted'): ?>
                                    <small>Lịch sử đơn, thu chi &amp; bảo hành vẫn được giữ</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="operation-buttons" data-account="<?= e(json_encode($payload, JSON_UNESCAPED_UNICODE)) ?>">
                                    <?php foreach ($u['actions'] as $a):
                                        $btnCls = match ($a) { 'block' => 'ops-link ops-warning', 'delete' => 'ops-link ops-danger', default => 'ops-link' };
                                    ?>
                                        <button type="button" class="<?= e($btnCls) ?>" data-operation="<?= e($a) ?>" data-bs-toggle="modal"
                                            data-bs-target="<?= $a === 'edit' ? '#user-modal' : '#account-action' ?>"><?= e($actionLabels[$a]) ?></button>
                                    <?php endforeach; ?>
                                    <?php if (!$u['actions']): ?>—<?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$accounts): ?>
            <p class="empty-state"><?= e($emptyMsg) ?></p>
        <?php endif; ?>
    </section>
    <?php View::partial('admin_user_modals', compact('canCreate', 'roles', 'tab', 'nvRoleId', 'q', 'status')); ?>
<?php else: ?>
    <section class="report-panel"><div class="panel-heading"><h2>Danh sách đối tác</h2><span class="muted"><?= e(count($partners)) ?> nhà cung cấp</span></div>
        <div class="table-responsive"><table class="admin-table ops-table"><thead><tr><th>Nhà cung cấp</th><th>Người liên hệ</th><th>Tài khoản cổng NCC</th><th>Địa chỉ</th><th>Trạng thái</th></tr></thead><tbody>
        <?php foreach ($partners as $p): ?><tr><td><strong><?= e($p['company_name']) ?></strong><small><?= e($p['code']) ?></small></td>
            <td><?= e($p['contact_name'] ?: '—') ?><small><?= e($p['phone']) ?></small></td><td><?= e($names[$p['user_id']]) ?></td>
            <td><?= e($p['address'] ?: '—') ?></td><td><span class="status-pill <?= $p['status'] === 'active' ? 'status-success' : 'status-neutral' ?>"><?= $p['status'] === 'active' ? 'Đang hợp tác' : 'Ngừng hợp tác' ?></span></td></tr><?php endforeach; ?>
        </tbody></table></div></section>
    <?php View::partial('admin_supplier_modal', compact('available')); ?>
<?php endif; ?>
