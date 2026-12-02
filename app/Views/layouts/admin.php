<?php use App\Core\View; ?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<?php View::partial('store_head', ['pageTitle' => $pageTitle . ' — nhfnpC', 'pageStyles' => array_merge(['css/admin.css'], $pageStyles ?? [])]); ?>
<body class="admin-shell">
<a class="skip-link" href="#admin-main">Đến nội dung chính</a>
<?php View::partial('admin_sidebar', compact('user', 'navigation', 'activePage')); ?>
<div class="admin-pane">
    <?php View::partial('admin_topbar', compact('user', 'pageTitle')); ?>
    <main class="admin-main" id="admin-main"><?= $content ?></main>
</div>
<?php View::partial('flash_toast'); ?>
<script defer src="<?= e(asset('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script defer src="<?= e(asset('assets/js/core/theme.js')) ?>"></script>
<?php foreach ($pageScripts ?? [] as $script): ?><script defer src="<?= e(asset('assets/' . $script)) ?>"></script><?php endforeach; ?>
</body></html>
