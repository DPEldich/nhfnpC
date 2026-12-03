<?php use App\Core\View; ?>
<div class="login-top"><?php View::partial('admin_theme'); ?></div>
<section class="login-card">
    <div class="login-mark"><?php View::partial('icon', ['name' => 'cpu']); ?></div>
    <p class="login-brand">nhfnpC</p>
    <h1>Đăng nhập quản trị</h1>
    <p class="login-roles">ADMIN • QLY • NV • NCC</p>
    <form method="post" action="<?= e(url('admin/login.php')) ?>">
        <?= csrf_field() ?>
        <?php if ($error): ?><p role="alert" class="alert alert-danger"><?= e($error) ?></p><?php endif; ?>
        <label for="admin-email">Email</label><input class="form-control" id="admin-email" name="email" type="email" required maxlength="150" autocomplete="username" placeholder="ten@pcstore.vn" value="<?= e($email) ?>">
        <label for="admin-password">Mật khẩu</label>
        <div class="input-wrap">
            <input class="form-control" id="admin-password" name="password" type="password" required autocomplete="current-password" placeholder="Nhập mật khẩu quản trị">
            <button type="button" class="reveal" data-password-toggle aria-controls="admin-password" aria-pressed="false" aria-label="Hiện mật khẩu">Hiện</button>
        </div>
        <button class="btn-apple" type="submit">Đăng nhập</button>
    </form>
    <a class="back-store" href="<?= e(url('index.php')) ?>">‹ Quay lại cửa hàng nhfnpC</a>
</section>
