<?php use App\Core\View; ?>
<header class="admin-topbar">
    <button class="icon-btn d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#admin-menu" aria-controls="admin-menu" aria-label="Mở menu"><?php View::partial('icon', ['name' => 'list']); ?></button>
    <span class="admin-crumb"><span class="crumb-parent">Quản trị <span aria-hidden="true">/</span> </span><strong><?= e($pageTitle) ?></strong></span>
    <div class="admin-tools">
        <a class="store-link" href="<?= e(url('index.php')) ?>">Xem cửa hàng ›</a>
        <?php View::partial('admin_theme'); ?>
        <span class="user-pill"><?= e($user['full_name']) ?> • <?= e($user['role']) ?></span>
        <form method="post" action="<?= e(url('admin/login.php')) ?>"><?= csrf_field() ?>
            <button class="logout" name="action" value="logout">Đăng xuất</button>
        </form>
    </div>
</header>
