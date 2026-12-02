<div class="modal fade" id="supplier-modal" tabindex="-1" aria-labelledby="supplier-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
<form class="modal-content directory-form" method="post" action="<?= e(url('admin/users.php?tab=suppliers')) ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="supplier"><div class="modal-header"><h2 id="supplier-title">Thêm nhà cung cấp</h2></div>
    <div class="modal-body"><p class="alert alert-danger" role="alert" hidden></p>
        <label>Tên công ty<input class="form-control" name="company_name" required maxlength="200"></label>
        <label>Mã nhà cung cấp<input class="form-control" name="code" required maxlength="50"></label>
        <label>Người liên hệ<input class="form-control" name="contact_name" maxlength="150"></label>
        <label>Điện thoại công ty<input class="form-control" type="tel" name="phone" required maxlength="20"></label>
        <label>Email liên hệ<input class="form-control" type="email" name="email" maxlength="150"></label>
        <label>Địa chỉ<input class="form-control" name="address" maxlength="255"></label>
        <label>Mã số thuế<input class="form-control" name="tax_code" maxlength="50"></label>
        <label>Tài khoản cổng NCC<select class="form-select" name="user_id"><option value="new">Tạo tài khoản NCC mới</option>
            <?php foreach ($available as $u): ?><option value="<?= e($u['id']) ?>"><?= e($u['full_name'] . ' · ' . $u['email']) ?></option><?php endforeach; ?></select></label>
        <div data-new-login><label>Email đăng nhập<input class="form-control" type="email" name="login_email" autocomplete="username" required maxlength="150"></label>
            <label>Mật khẩu đăng nhập<input class="form-control" type="password" name="password" minlength="6" required autocomplete="new-password"></label></div>
    </div><div class="modal-footer"><button type="button" class="subtle-button" data-bs-dismiss="modal">Hủy</button><button class="btn-apple">Lưu nhà cung cấp</button></div>
</form></div></div>
