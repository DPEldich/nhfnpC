<?php use App\Core\View; ?>
<a class="back-store" href="<?= e(url('admin/products.php')) ?>">‹ Danh sách sản phẩm</a>
<header class="report-heading"><h1><?= $product ? 'Sửa sản phẩm' : 'Thêm sản phẩm' ?></h1>
    <button class="btn-apple" type="submit" form="product-editor">Lưu sản phẩm</button></header>
<div id="editor-error" class="alert alert-danger" role="alert" tabindex="-1" hidden></div>
<form id="product-editor" method="post" enctype="multipart/form-data"
    action="<?= e(url('admin/product-form.php' . ($product ? '?slug=' . rawurlencode($product['slug']) : ''))) ?>"
    data-editor="<?= e(json_encode($editor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($product['id'] ?? 0) ?>">
    <input type="hidden" name="revision" value="<?= e($product['revision'] ?? 0) ?>">
    <div class="product-columns"><div>
        <section class="report-panel editor-panel"><h2>Thông tin cơ bản</h2>
            <label>Tên sản phẩm<input class="form-control" name="name" required maxlength="255" value="<?= e($product['name'] ?? '') ?>"></label>
            <label>Đường dẫn (slug)<input class="form-control" name="slug" required maxlength="280" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($product['slug'] ?? '') ?>"></label>
            <label>Mô tả ngắn<textarea class="form-control" name="short_description" rows="2"><?= e($product['short_description'] ?? '') ?></textarea></label>
            <label>Mô tả chi tiết<textarea class="form-control" name="description" rows="4"><?= e($product['description'] ?? '') ?></textarea></label>
        </section>
        <section class="report-panel editor-panel"><div class="editor-heading"><h2>Biến thể SKU</h2><button type="button" class="subtle-button" id="add-variant"><?php View::partial('icon', ['name' => 'plus-lg']); ?> Thêm biến thể</button></div>
            <div class="table-responsive"><table class="admin-table variant-table"><thead><tr><th>Mã &amp; Tên biến thể</th><th>Giá niêm yết &amp; Giá ưu đãi (₫)</th><th>Mặc định</th><th></th></tr></thead><tbody id="variants"></tbody></table></div>
        </section>
        <section class="report-panel editor-panel"><h2>Thông số kỹ thuật (EAV)</h2>
            <label>Áp dụng cho<select class="form-select" id="spec-scope"></select></label>
            <p id="spec-empty" class="muted mt-3"></p>
            <table id="spec-table" class="admin-table"><thead><tr><th>Thông số</th><th>Giá trị</th></tr></thead><tbody id="spec-fields"></tbody></table>
        </section>
        <section class="report-panel editor-panel" id="bom-panel" hidden><h2>Cấu hình PC ráp sẵn (BOM)</h2>
            <label>SKU bộ PC<select class="form-select" id="bom-scope"></select></label>
            <p id="bom-hint" class="muted mt-2 mb-0" hidden></p>
            <div class="table-responsive"><table class="admin-table"><thead><tr><th>SKU linh kiện</th><th>SL</th><th></th></tr></thead><tbody id="bom-rows"></tbody></table></div>
            <button type="button" class="subtle-button" id="add-part"><?php View::partial('icon', ['name' => 'plus-lg']); ?> Thêm linh kiện</button>
        </section>
    </div><aside>
        <section class="report-panel editor-panel"><h2>Phân loại</h2>
            <label>Danh mục<select class="form-select" name="category_id" required><option value="">Chọn danh mục</option>
                <?php View::partial('admin_category_options', ['categories' => $categories, 'selected' => $product['category_id'] ?? '', 'includeParents' => false]); ?>
            </select></label>
            <label>Thương hiệu<select class="form-select" name="brand_id" required><option value="">Chọn thương hiệu</option>
                <?php foreach ($brands as $b): ?><option value="<?= e($b['id']) ?>" <?= ($product['brand_id'] ?? 0) === $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
            </select></label>
            <?php $allowedForForm = $product ? ($allowedTypes[(int) ($product['category_id'] ?? 0)] ?? array_keys($types)) : array_keys($types); ?>
            <label>Loại sản phẩm<select class="form-select" name="product_type"><?php foreach ($types as $key => $label):
                if (!in_array($key, $allowedForForm, true) && ($product['product_type'] ?? '') !== $key) continue; ?>
                <option value="<?= e($key) ?>" <?= ($product['product_type'] ?? 'component') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select><small class="muted" id="product-type-hint"></small></label>
            <label>Bảo hành (tháng)<input class="form-control" name="warranty_months" type="number" min="0" max="65535" required value="<?= e($product['warranty_months'] ?? 12) ?>"></label>
            <div class="product-switches"><?php foreach (['has_serial' => 'Quản lý serial', 'is_featured' => 'Sản phẩm nổi bật', 'is_active' => 'Hiển thị tại cửa hàng'] as $key => $label): ?>
                <label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="<?= e($key) ?>" <?= ($product[$key] ?? ($key !== 'is_featured')) ? 'checked' : '' ?>><?= e($label) ?></label>
            <?php endforeach; ?></div>
        </section>
        <section class="report-panel editor-panel"><h2>Ảnh sản phẩm</h2><p class="muted">JPG, PNG hoặc WebP, tối đa 5 MB mỗi ảnh. Chọn một ảnh đại diện.</p>
            <label>Thêm ảnh<input id="photos" class="form-control" type="file" accept="image/jpeg,image/png,image/webp" multiple></label>
            <div id="photo-grid"></div>
        </section>
    </aside></div>
    <div class="editor-footer"><a class="subtle-button" href="<?= e(url('admin/products.php')) ?>">Hủy</a><button class="btn-apple" type="submit">Lưu sản phẩm</button></div>
</form>
<template id="variant-template"><tr>
    <td><label class="variant-sub">Mã SKU<input data-field="sku" class="form-control" placeholder="Mã SKU" maxlength="80" required></label>
        <label class="variant-sub">Tên biến thể<input data-field="variant_name" class="form-control" placeholder="Tên biến thể" maxlength="150" required></label></td>
    <td><label class="variant-sub">Giá niêm yết (₫)<input data-field="price" class="form-control money-input" type="text" inputmode="decimal" placeholder="VD: 24.990.000" required><small class="money-caption" data-money-caption="price"></small></label>
        <label class="variant-sub">Giá ưu đãi (₫)<input data-field="sale_price" class="form-control money-input" type="text" inputmode="decimal" placeholder="Để trống nếu không giảm"><small class="money-caption" data-money-caption="sale_price"></small></label></td>
    <td><label class="radio-target"><input type="radio" name="default_variant" aria-label="SKU mặc định"></label></td>
    <td><button class="text-action danger-text" type="button" data-remove aria-label="Xóa biến thể">Xóa</button></td>
</tr></template>
<template id="part-template"><tr><td><select class="form-select" aria-label="SKU linh kiện"></select><small class="selected-part-caption" data-part-caption></small></td>
    <td><input class="form-control qty-field" type="number" min="1" step="1" aria-label="Số lượng linh kiện" required></td>
    <td><button class="text-action danger-text" type="button" aria-label="Xóa linh kiện">Xóa</button></td></tr></template>
