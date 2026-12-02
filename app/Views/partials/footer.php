<?php use App\Core\View; ?>
<footer><div class="shell footer-grid">
    <div><a class="brand" href="<?= e(url('index.php')) ?>"><?php View::partial('icon', ['name' => 'cpu']); ?> nhfnpC</a><p>PC, linh kiện &amp; gaming gear.</p></div>
    <div><h2>Cửa hàng</h2><a href="<?= e(url('catalog.php')) ?>">Danh mục sản phẩm</a><a href="<?= e(url('index.php#flash-sale')) ?>">Flash Sale Cyber Week</a></div>
    <div><h2>Khám phá</h2><a href="<?= e(url('build-pc.php')) ?>">Build PC Studio</a><a href="<?= e(url('warranty.php')) ?>">Bảo hành</a>
        <a href="<?= e(url('news.php')) ?>">Tin công nghệ</a></div>
</div></footer>
