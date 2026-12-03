<?php
use App\Core\View;

$componentCategories = array_filter($categories, static fn (array $category): bool => $category['slug'] === 'linh-kien-pc');
$otherCategories = array_diff_key($categories, $componentCategories);
?>
<a class="skip-link" href="<?= e(url(basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']) . '#main')) ?>">Đến nội dung chính</a>
<header class="site-header">
    <nav class="shell topbar" aria-label="Điều hướng chính">
        <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="nhfnpC — Trang chủ"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</a>
        <div class="main-nav">
            <button type="button" data-curtain="category-curtain" aria-controls="category-curtain" aria-expanded="false">Danh mục <?php View::partial('icon', ['name' => 'chevron-down']); ?></button>
            <?php if ($componentCategories): ?>
                <button type="button" data-curtain="components-curtain" aria-controls="components-curtain" aria-expanded="false">Linh Kiện PC <?php View::partial('icon', ['name' => 'chevron-down']); ?></button>
            <?php endif; ?>
            <a href="<?= e(url('catalog.php?category=pc-gaming')) ?>">PC Gaming</a>
            <a href="<?= e(url('build-pc.php')) ?>">Build PC Studio</a>
            <a href="<?= e(url('warranty.php')) ?>">Bảo hành</a>
        <a href="<?= e(url('news.php')) ?>">Tin công nghệ</a>
        </div>
        <div class="tools">
            <button class="icon-btn" data-curtain="search-curtain" aria-controls="search-curtain" aria-expanded="false" aria-label="Tìm kiếm"><?php View::partial('icon', ['name' => 'search']); ?></button>
            <button class="icon-btn theme-switch" data-theme-switch aria-label="Đổi giao diện"><span class="sun"><?php View::partial('icon', ['name' => 'sun']); ?></span><span class="moon"><?php View::partial('icon', ['name' => 'moon-stars']); ?></span></button>
            <a class="icon-btn bag-btn text-reset" href="<?= e(url('cart.php')) ?>"  aria-label="Giỏ hàng, <?= e($bagCount) ?> sản phẩm"><?php View::partial('icon', ['name' => 'bag']); ?><span><?= e($bagCount) ?></span></a>
            <a class="icon-btn account-btn text-reset" href="<?= e(url($customer ? 'account.php' : 'auth.php')) ?>" aria-label="Tài khoản"><?php View::partial('icon', ['name' => 'person-circle']); ?></a>
            <button class="icon-btn mobile-nav-btn" data-bs-toggle="offcanvas" data-bs-target="#mobile-nav" aria-controls="mobile-nav" aria-label="Mở menu"><?php View::partial('icon', ['name' => 'list']); ?></button>
        </div>
    </nav>
    <?php View::partial('mega_menu', ['categories' => $otherCategories, 'mobile' => false]); ?>
    <?php if ($componentCategories): ?>
        <?php View::partial('mega_menu', [
            'categories' => $componentCategories,
            'mobile' => false,
            'curtainId' => 'components-curtain',
            'showAllProducts' => false,
        ]); ?>
    <?php endif; ?>
    <?php View::partial('search_curtain'); ?>
</header>
<button class="curtain-shade" aria-label="Đóng bảng điều hướng" hidden tabindex="-1"></button>
<aside class="offcanvas offcanvas-end" tabindex="-1" id="mobile-nav" aria-labelledby="mobile-title">
    <div class="offcanvas-header"><h2 id="mobile-title">Danh mục</h2><button class="icon-btn" data-bs-dismiss="offcanvas" aria-label="Đóng menu"><?php View::partial('icon', ['name' => 'x-lg']); ?></button></div>
    <div class="offcanvas-body">
        <?php View::partial('mega_menu', ['categories' => $componentCategories + $otherCategories, 'mobile' => true]); ?>
        <a href="<?= e(url('build-pc.php')) ?>">Build PC Studio</a>
        <a href="<?= e(url('warranty.php')) ?>">Bảo hành</a>
        <a href="<?= e(url('news.php')) ?>">Tin công nghệ</a>
    </div>
</aside>
