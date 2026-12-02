<?php use App\Core\View; ?>
<aside id="admin-menu" class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" aria-label="Điều hướng quản trị">
    <div class="admin-brand-row"><a class="brand" href="<?= e(url(App\Services\AdminAccess::home($user['role']))) ?>"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</a>
        <button class="icon-btn d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-menu" aria-label="Đóng menu"><?php View::partial('icon', ['name' => 'x-lg']); ?></button></div>
    <nav><?php foreach ($navigation as $group => $pages): ?>
        <h2><?= e($group) ?></h2>
        <?php foreach ($pages as $key => $item): ?>
            <a href="<?= e(url('admin/' . $key . '.php')) ?>" <?= $activePage === $key ? 'aria-current="page"' : '' ?>>
                <?php View::partial('icon', ['name' => $item['icon']]); ?><?= e($item['label']) ?>
            </a>
        <?php endforeach; ?>
    <?php endforeach; ?></nav>
</aside>
