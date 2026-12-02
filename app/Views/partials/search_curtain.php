<?php use App\Core\View; ?>
<div class="curtain" id="search-curtain" hidden>
    <div class="shell search-inner" role="search">
        <label for="live-search">Tìm kiếm sản phẩm</label>
        <div class="search-field"><?php View::partial('icon', ['name' => 'search']); ?><input type="search" id="live-search" maxlength="150" autocomplete="off" placeholder="Tên sản phẩm, ví dụ RTX 5060" data-endpoint="<?= e(url('api/search.php')) ?>">
        <button class="icon-btn" data-close-curtain aria-label="Đóng tìm kiếm"><?php View::partial('icon', ['name' => 'x-lg']); ?></button></div>
        <p id="search-status" role="status"></p>
        <div id="search-results"></div>
        <a class="d-inline-flex align-items-center py-3" href="<?= e(url('catalog.php')) ?>">Tìm kiếm nâng cao ›</a>
    </div>
</div>
