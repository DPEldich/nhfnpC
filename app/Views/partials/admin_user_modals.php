<?php if ($canCreate): ?>
<div class="modal fade" id="user-modal" tabindex="-1" aria-labelledby="user-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
<form class="modal-content directory-form" method="post" action="<?= e(url('admin/users.php')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="action"><input type="hidden" name="revision">
    <div class="modal-header"><h2 id="user-title">Thêm người dùng</h2></div><div class="modal-body">
        <p class="alert alert-danger" role="alert" hidden></p>
        <label>Họ tên<input class="form-control" name="full_name" required maxlength="150"></label>
        <label>Email<input class="form-control" name="email" autocomplete="username" type="email" required maxlength="150"></label>
        <label>Điện thoại<input class="form-control" name="phone" type="tel" pattern="0[0-9]{9}" maxlength="10"></label>
        <label>Vai trò<select class="form-select" name="role_id" required><?php foreach ($roles as $r): if ($r['priority'] >= 100) continue; ?>
            <option value="<?= e($r['id']) ?>" <?= $r['code'] === 'KH' ? 'selected' : '' ?>><?= e($r['code'] . ' · ' . $r['priority']) ?></option><?php endforeach; ?></select></label>
        <label><span data-password-label>Mật khẩu</span><input class="form-control" name="password" type="password" minlength="6" autocomplete="new-password"></label>
    </div><div class="modal-footer"><button type="button" class="subtle-button" data-bs-dismiss="modal">Hủy</button><button class="btn-apple">Lưu tài khoản</button></div>
</form></div></div><?php endif; ?>
<div class="modal fade" id="account-action" tabindex="-1" aria-labelledby="account-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
<form class="modal-content directory-form" method="post" action="<?= e(url('admin/users.php')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="action"><input type="hidden" name="revision">
    <div class="modal-header"><h2 id="account-title">Cập nhật tài khoản</h2></div><div class="modal-body">
        <p class="alert alert-danger" role="alert" hidden></p><strong data-account-name></strong><p data-action-detail></p>
        <label data-reason>Lý do khóa<textarea class="form-control" name="blocked_reason" rows="2" maxlength="255"></textarea></label>
    </div><div class="modal-footer"><button type="button" class="subtle-button" data-bs-dismiss="modal">Quay lại</button><button class="btn-apple">Xác nhận</button></div>
</form></div></div>
