<?php use App\Core\View; ?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<?php View::partial('store_head', ['pageTitle' => $pageTitle . ' — nhfnpC', 'pageStyles' => array_merge(['css/admin.css'], $pageStyles ?? [])]); ?>
<body class="admin-shell">
<a class="skip-link" href="#admin-main">Đến nội dung chính</a>
<aside id="admin-menu" class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" aria-label="Cổng nhà cung cấp">
<div class="admin-brand-row"><a class="brand" href="<?= e(url('admin/ncc-portal.php')) ?>"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</a><button class="icon-btn d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-menu" aria-label="Đóng menu"><?php View::partial('icon', ['name' => 'x-lg']); ?></button></div>
<nav><h2>Cổng đối tác</h2><?php foreach (['claims' => ['Phiếu bảo hành từ Store', 'clock'], 'profile' => ['Thông tin đối tác', 'person-circle']] as $key => [$label, $icon]): ?><a href="<?= e(url('admin/ncc-portal.php?'.http_build_query(['tab'=>$key,'partner'=>$partner['id'] ?? 0]))) ?>" <?= ($profile===($key==='profile'))?'aria-current="page"':'' ?>><?php View::partial('icon', ['name' => $icon]); ?><?= e($label) ?></a><?php endforeach; ?></nav></aside>
<div class="admin-pane">
    <?php View::partial('admin_topbar', compact('user', 'pageTitle')); ?>
    <main class="admin-main" id="admin-main"><?= $content ?></main>
</div>
<?php View::partial('flash_toast'); ?>
<script defer src="<?= e(asset('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script defer src="<?= e(asset('assets/js/core/theme.js')) ?>"></script>
<?php foreach ($pageScripts ?? [] as $script): ?><script defer src="<?= e(asset('assets/' . $script)) ?>"></script><?php endforeach; ?>
</body></html>
