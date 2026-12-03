<?php use App\Core\View; ?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<?php View::partial('store_head', ['pageTitle' => $pageTitle, 'pageStyles' => $pageStyles ?? []]); ?>
<body class="storefront-layout">
    <?php View::partial('header', compact('categories', 'bagCount', 'customer')); ?>
    <main id="main"><?= $content ?></main>
    <?php View::partial('storefront_previews'); ?>
    <?php View::partial('footer'); ?>
    <?php View::partial('chat_widget'); ?>
    <?php View::partial('flash_toast'); ?>
    <script src="<?= e(asset('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
    <?php foreach (array_merge(['core/theme.js', 'core/api.js', 'core/ui.js', 'storefront/header.js', 'storefront/chat.js'], $pageScripts ?? []) as $script): ?>
        <script src="<?= e(asset('assets/js/' . $script)) ?>" defer></script>
    <?php endforeach; ?>
</body>
</html>
