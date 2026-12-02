<?php use App\Core\View; ?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<?php View::partial('store_head', ['pageTitle' => $pageTitle . ' — nhfnpC', 'pageStyles' => ['css/admin.css']]); ?>
<body class="admin-login">
<main><?= $content ?></main>
<script defer src="<?= e(asset('assets/js/core/theme.js')) ?>"></script>
</body></html>
