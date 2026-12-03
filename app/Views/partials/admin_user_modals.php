<?php
$isStaffTab = ($tab ?? 'accounts') === 'staff';
$scopeValue = $isStaffTab ? 'staff' : 'accounts';
$modalAction = $isStaffTab
    ? url('admin/users.php?' . http_build_query(array_filter([
        'tab' => 'staff',
        'q' => $q ?? '',
        'status' => $status ?? '',
    ], static fn ($v) => $v !== '')))
    : url('admin/users.php');
?>
<?php if ($canCreate): ?>
<div class="modal fade" id="user-modal" tabindex="-1" aria-labelledby="user-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content directory-form" method="post" action="<?= e($modalAction) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id">
            <input type="hidden" name="action">
            <input type="hidden" name="revision">
            <input type="hidden" name="scope" value="<?= e($scopeValue) ?>">
            <div class="modal-header">
                <h2 id="user-title"><?= $isStaffTab ? 'Thêm nhân viên' : 'Thêm người dùng' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <p class="alert alert-danger" role="alert" tabindex="-1" hidden></p>
                <label>Họ tên<input class="form-control" name="full_name" required maxlength="150"></label>
                <label>Email<input class="form-control" name="email" autocomplete="username" type="email" required maxlength="150"></label>
                <label>Điện thoại<input class="form-control" name="phone" type="tel" pattern="0[0-9]{9}" maxlength="10" placeholder="0xxxxxxxxx"></label>
                <?php if ($isStaffTab): ?>
                    <label>Vai trò
                        <select class="form-select" disabled aria-label="Vai trò nhân viên">
                            <option selected>NV · 50 — Nhân viên</option>
                        </select>
                        <input type="hidden" name="role_id" value="<?= e($nvRoleId ?? '') ?>">
                    </label>
                <?php else: ?>
                    <label>Vai trò
                        <select class="form-select" name="role_id" required>
                            <?php foreach ($roles as $r): if ($r['priority'] >= 100) continue; ?>
                                <option value="<?= e($r['id']) ?>" <?= $r['code'] === 'KH' ? 'selected' : '' ?>><?= e($r['code'] . ' · ' . $r['priority']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label><span data-password-label>Mật khẩu</span><input class="form-control" name="password" type="password" minlength="6" autocomplete="new-password"></label>
            </div>
            <div class="modal-footer">
                <button type="button" class="subtle-button" data-bs-dismiss="modal">Hủy</button>
                <button class="btn-apple"><?= $isStaffTab ? 'Lưu nhân viên' : 'Lưu tài khoản' ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="account-action" tabindex="-1" aria-labelledby="account-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content directory-form" method="post" action="<?= e($modalAction) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id">
            <input type="hidden" name="action">
            <input type="hidden" name="revision">
            <input type="hidden" name="scope" value="<?= e($scopeValue) ?>">
            <div class="modal-header">
                <h2 id="account-title">Cập nhật tài khoản</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <p class="alert alert-danger" role="alert" tabindex="-1" hidden></p>
                <div class="account-confirm-target">
                    <strong data-account-name></strong>
                    <small data-account-meta></small>
                </div>
                <p data-action-detail class="mb-0"></p>
                <label data-reason>Lý do khóa (bắt buộc)
                    <textarea class="form-control" name="blocked_reason" rows="2" maxlength="255" placeholder="Nhập lý do khóa tài khoản (1–255 ký tự)"></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="subtle-button" data-bs-dismiss="modal">Quay lại</button>
                <button class="btn-apple">Xác nhận</button>
            </div>
        </form>
    </div>
</div>
