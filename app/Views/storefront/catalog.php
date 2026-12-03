<?php use App\Core\View; ?>
<div class="shell shop-page" id="catalog" data-endpoint="<?= e(url('catalog.php')) ?>" data-per-page="<?= e($perPage) ?>">
    <nav class="shop-crumb" aria-label="Đường dẫn"><a href="<?= e(url('index.php')) ?>">Cửa hàng</a><span>›</span> Danh mục</nav>
    <h1>Danh mục sản phẩm<span>.</span></h1>
    <form id="catalog-filter" class="advanced-filter" action="<?= e(url('catalog.php')) ?>" method="get">
        <label>Tên sản phẩm<input class="form-control" name="q" type="search" placeholder="Tìm theo tên sản phẩm" maxlength="150"></label>
        <label>Danh mục<select name="category" class="form-select">
            <option value="">Tất cả danh mục</option>
            <?php foreach ($categories as $parent): ?><optgroup label="<?= e($parent['name']) ?>">
                <option value="<?= e($parent['slug']) ?>">Tất cả <?= e($parent['name']) ?></option>
                <?php foreach ($parent['children'] ?? [] as $child): ?><option value="<?= e($child['slug']) ?>"><?= e($child['name']) ?></option><?php endforeach; ?>
            </optgroup><?php endforeach; ?>
        </select></label>
        <label>Thương hiệu<select name="brand" class="form-select"><?php View::partial('brand_options', compact('brands')); ?></select></label>
        <label>Giá từ (₫)<input class="form-control" name="min_price" type="number" min="0" step="1" placeholder="0"></label>
        <label>Giá đến (₫)<input class="form-control" name="max_price" type="number" min="0" step="1" placeholder="Tối đa"></label>
        <div class="filter-actions"><button class="btn-apple">Áp dụng</button><a class="reset-filter" href="<?= e(url('catalog.php')) ?>">Đặt lại</a></div>
    </form>
    <div class="catalog-layout">
        <aside class="offcanvas-lg offcanvas-bottom catalog-sidebar" tabindex="-1" id="filter-sheet" aria-labelledby="filters-title">
            <div class="filter-heading"><h2 id="filters-title">Bộ lọc</h2><button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#filter-sheet" aria-label="Đóng bộ lọc"></button></div>
            <div class="facet-body">
                <details open><summary>Danh mục</summary><div class="category-tree">
                    <a href="<?= e(url('catalog.php')) ?>" data-category="">Tất cả sản phẩm</a>
                    <?php foreach ($categories as $parent): ?>
                        <?php if (!empty($parent['children'])): ?><details class="tree-branch"><summary><?= e($parent['name']) ?></summary><?php endif; ?>
                        <a href="<?= e(url('catalog.php?category=' . $parent['slug'])) ?>" data-category="<?= e($parent['slug']) ?>"><?= e(empty($parent['children']) ? $parent['name'] : 'Tất cả ' . $parent['name']) ?></a>
                        <?php foreach ($parent['children'] ?? [] as $child): ?>
                            <a class="tree-child" href="<?= e(url('catalog.php?category=' . $child['slug'])) ?>" data-category="<?= e($child['slug']) ?>"><?= e($child['name']) ?></a>
                        <?php endforeach; ?>
                        <?php if (!empty($parent['children'])): ?></details><?php endif; ?>
                    <?php endforeach; ?>
                </div></details>
                <label>Khoảng giá<select id="price-preset" class="form-select">
                    <option value="">Tất cả mức giá</option><option value="0,1999999">Dưới 2 triệu</option>
                    <option value="2000000,9999999">Từ 2 đến dưới 10 triệu</option><option value="10000000,">Từ 10 triệu</option>
                    <option value="custom" hidden>Tùy chọn</option>
                </select></label>
                <label>Thương hiệu<select id="facet-brand" class="form-select"><?php View::partial('brand_options', compact('brands')); ?></select></label>
                <div id="technical-filters"></div>
            </div>
            <button class="btn-apple d-lg-none m-3" data-bs-dismiss="offcanvas" data-bs-target="#filter-sheet">Xem kết quả</button>
        </aside>
        <section class="result-area" aria-labelledby="result-title">
            <div class="result-heading"><h2 id="result-title">Sản phẩm</h2>
                <button class="filter-toggle d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#filter-sheet">Bộ lọc</button>
                <label class="sort-label">Sắp xếp<select id="catalog-sort" class="form-select">
                    <option value="newest">Mới nhất</option><option value="price_asc">Giá tăng</option><option value="price_desc">Giá giảm</option>
                </select></label>
            </div>
            <div id="filter-chips" class="filter-chips"></div>
            <p id="catalog-status" class="result-status" role="status">Đang tải sản phẩm…</p>
            <div id="catalog-grid" class="product-grid"></div>
            <div id="catalog-pages"></div>
            <noscript>Hãy bật JavaScript để dùng bộ lọc và phân trang.</noscript>
        </section>
    </div>
    <template id="catalog-card-template">
        <article class="bento-card product-card">
            <a class="product-open text-reset" href="<?= e(url('product.php')) ?>">
                <span class="product-photo"><img src="" alt="" loading="lazy"></span>
                <span class="product-brand"></span>
                <strong></strong>
                <span class="price"></span>
                <span class="open-mark"><?php View::partial('icon', ['name' => 'arrow-up-right']); ?></span>
            </a>
        </article>
    </template>
</div>
