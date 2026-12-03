<?php use App\Core\View; ?>
<section class="buyer-auth purchase">
    <div class="auth-symbol"><?php View::partial('icon', ['name' => 'person-circle']); ?></div>
    <h1>Tài khoản nhfnpC</h1>
    <?php if ($next === 'cart.php' || $next === 'checkout.php'): ?><p class="subtle">Đăng nhập để tiếp tục <?= $next === 'cart.php' ? 'đến giỏ hàng' : 'thanh toán' ?>.</p><?php endif; ?>
    <div class="segments auth-tabs" role="group" aria-label="Thao tác tài khoản">
        <button type="button" data-mode="login" aria-pressed="true">Đăng nhập</button>
        <button type="button" data-mode="register" aria-pressed="false">Tạo tài khoản mới</button>
    </div>
    <form class="buyer-form" id="auth-form" action="<?= e(url('auth.php?next=' . rawurlencode($next))) ?>" method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="login">
        <?php foreach ([
            ['full_name','Họ tên','text','name',150,'Nguyễn Văn A'],
            ['email','Email','email','email',150,'ten@example.com'],
            ['phone','Số điện thoại','tel','tel',10,'0912345678'],
            ['password','Mật khẩu','password','current-password',72,'Tối thiểu 6 ký tự'],
            ['confirm_password','Xác nhận mật khẩu','password','new-password',72,'Nhập lại mật khẩu'],
        ] as [$name,$label,$type,$auto,$max,$placeholder]): $signup = !in_array($name, ['email','password'], true); ?>
            <div class="auth-field" <?= $signup ? 'data-signup hidden' : '' ?>>
                <label for="auth-<?= e($name) ?>"><?= e($label) ?></label>
                <div class="input-wrap">
                    <input class="form-control" id="auth-<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" autocomplete="<?= e($auto) ?>"
                           placeholder="<?= e($placeholder) ?>" maxlength="<?= e($max) ?>" aria-describedby="error-<?= e($name) ?>" required <?= $signup ? 'disabled' : '' ?>>
                    <?php if ($type === 'password'): ?><button type="button" class="reveal" aria-pressed="false" aria-label="Hiện <?= e(mb_strtolower($label)) ?>" aria-controls="auth-<?= e($name) ?>">Hiện</button><?php endif; ?>
                </div>
                <small class="field-error" id="error-<?= e($name) ?>"></small>
            </div>
        <?php endforeach; ?>
        <p class="field-error" role="alert" id="auth-alert"></p>
        <button class="btn-apple primary-wide" type="submit">Đăng nhập</button>
    </form>
    <details class="demo-hint"><summary>Tài khoản dùng thử</summary>
        <p>Người mua <strong>kh1@pcstore.vn</strong><br>Nhân viên <strong>nv2@pcstore.vn</strong><br>Mật khẩu chung <strong>123456</strong></p>
    </details>
</section>
