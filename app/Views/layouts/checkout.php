<?php use App\Core\View;
$count = (int) ($bagCount ?? ($quote['count'] ?? 0));
?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<?php View::partial('store_head', ['pageTitle' => $pageTitle, 'pageStyles' => ['css/purchase.css']]); ?>
<body class="purchase-layout">
<header class="site-header"><nav class="shell topbar" aria-label="Điều hướng cửa hàng">
    <a class="brand" href="<?= e(url('index.php')) ?>"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</a>
    <div class="tools">
        <button class="icon-btn theme-switch" data-theme-switch aria-label="Đổi giao diện"><span class="sun"><?php View::partial('icon', ['name' => 'sun']); ?></span><span class="moon"><?php View::partial('icon', ['name' => 'moon-stars']); ?></span></button>
        <a class="icon-btn bag-btn text-reset" href="<?= e(url('cart.php')) ?>" aria-label="Giỏ hàng, <?= e($count) ?> sản phẩm"><?php View::partial('icon', ['name' => 'bag']); ?><span><?= e($count) ?></span></a>
        <a class="icon-btn account-btn text-reset" href="<?= e(url('account.php')) ?>" aria-label="Tài khoản"><?php View::partial('icon', ['name' => 'person-circle']); ?></a>
    </div>
</nav></header>
<main id="main"><?= $content ?></main>
<script defer src="<?= e(asset('assets/js/core/theme.js')) ?>"></script>
<?php foreach ($pageScripts ?? [] as $script): ?><script defer src="<?= e(asset('assets/js/' . $script)) ?>"></script><?php endforeach; ?>
</body></html>
