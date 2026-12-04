<?php use App\Core\View;
$activeFilters = array_filter($filters, static fn (string $value): bool => $value !== '');
$postAction = url('admin/products.php' . ($activeFilters ? '?' . http_build_query($activeFilters) : ''));
?>
<header class="report-heading"><h1>Sản phẩm</h1>
    <a class="btn-apple" href="<?= e(url('admin/product-form.php')) ?>"><?php View::partial('icon', ['name' => 'plus-lg']); ?>Thêm sản phẩm</a></header>
<?php if ($error || $notice): ?><p class="alert <?= $error ? 'alert-danger' : 'alert-success' ?>" role="<?= $error ? 'alert' : 'status' ?>"><?= e($error ?: $notice) ?></p><?php endif; ?>
<button class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#product-filters">Bộ lọc sản phẩm</button>
<section class="report-panel filter-panel offcanvas-lg offcanvas-bottom" id="product-filters" tabindex="-1" aria-label="Bộ lọc sản phẩm">
    <div class="offcanvas-header"><h2>Bộ lọc sản phẩm</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#product-filters" aria-label="Đóng"></button></div>
    <form class="product-filters" method="get" action="<?= e(url('admin/products.php')) ?>">
        <label>Tên hoặc SKU<input class="form-control" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Tìm sản phẩm"></label>
        <label>Danh mục<select class="form-select" name="category"><option value="">Tất cả danh mục</option>
            <?php View::partial('admin_category_options', ['categories' => $categories, 'selected' => $filters['category'], 'includeParents' => true]); ?>
        </select></label>
        <label>Thương hiệu<select class="form-select" name="brand"><option value="">Tất cả thương hiệu</option>
            <?php foreach ($brands as $b): ?><option value="<?= e($b['id']) ?>" <?= $filters['brand'] === (string)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Loại sản phẩm<select class="form-select" name="type"><option value="">Tất cả loại</option>
            <?php foreach ($types as $k => $label): ?><option value="<?= e($k) ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></label>
        <label>Trạng thái<select class="form-select" name="status"><option value="">Tất cả trạng thái</option>
            <option value="1" <?= $filters['status'] === '1' ? 'selected' : '' ?>>Đang hiển thị</option><option value="0" <?= $filters['status'] === '0' ? 'selected' : '' ?>>Đã ẩn</option>
        </select></label>
        <div class="filter-actions"><button class="subtle-button">Lọc</button><a href="<?= e(url('admin/products.php')) ?>">Xóa bộ lọc</a></div>
    </form>
</section>
<section class="report-panel">
    <div class="panel-heading"><h2>Danh sách sản phẩm</h2><span class="muted"><?= e(count($rows)) ?> sản phẩm</span></div>
    <div class="table-responsive"><table class="admin-table product-list">
        <thead><tr><th>Sản phẩm / SKU mặc định</th><th>Danh mục</th><th class="numeric">Giá niêm yết</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($rows as $p):
            $v = $p['default_variant'] ?? null;
            $removal = $p['removal'];
            $action = $removal['action'];
            $thumb = (string) ($v['image_url'] ?? '');
            $skuText = $v ? $v['sku'] : '—';
            $priceText = $v ? format_vnd($v['price']) : '—';
        ?><tr>
            <td><div class="product-summary"><?php if ($thumb !== ''): ?><img src="<?= e(asset($thumb)) ?>" alt="" loading="lazy"<?= is_opaque_image($thumb) ? ' data-opaque="1"' : '' ?>><?php endif; ?>
                <div><strong><?= e($p['name']) ?></strong><small><?= e($skuText) ?> · <?= e(count($p['variants'])) ?> SKU</small></div></div></td>
            <td><?= e($p['category_name']) ?><small><?= e($p['brand']) ?></small></td>
            <td class="numeric"><?= e($priceText) ?></td>
            <td>
                <span class="status-pill <?= $p['is_active'] ? 'status-success' : 'status-neutral' ?>"><?= $p['is_active'] ? 'Đang hiển thị' : 'Đã ẩn' ?></span>
                <?php if ($removal['status_note'] !== ''): ?><small><?= e($removal['status_note']) ?></small><?php endif; ?>
            </td>
            <td class="product-actions-cell">
                <div class="row-actions">
                    <a class="ops-link" href="<?= e(url('admin/product-form.php?slug=' . rawurlencode($p['slug']))) ?>">Sửa</a>
                    <?php if ($action === 'hide' || $action === 'soft_delete' || $action === 'delete'): ?>
                        <button type="button"
                            class="<?= $action === 'hide' ? 'row-action-hide' : 'row-action-delete' ?>"
                            data-bs-toggle="modal"
                            data-bs-target="#remove-product"
                            data-id="<?= e($p['id']) ?>"
                            data-name="<?= e($p['name']) ?>"
                            data-revision="<?= e($p['revision'] ?? 0) ?>"
                            data-history="<?= e(implode(' ', $removal['history_reasons'] ?? [])) ?>"
                            data-intent="<?= e($action) ?>"><?= $action === 'hide' ? 'Ẩn' : ($action === 'soft_delete' ? 'Xóa mềm' : 'Xóa') ?></button>
                    <?php elseif ($action === 'blocked'): ?>
                        <span class="status-pill status-warning">Không thể xóa</span>
                    <?php endif; ?>
                </div>
                <?php if ($action === 'blocked' && $removal['reasons']): ?>
                    <ul class="removal-reasons">
                        <?php foreach ($removal['reasons'] as $reason): ?>
                            <li><?= e($reason) ?></li>
                        <?php endforeach; ?>
                        <?php foreach ($removal['links'] ?? [] as $link): ?>
                            <li><a class="ops-link" href="<?= e(url($link['href'])) ?>"><?= e($link['label']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if (!$rows): ?><p class="empty-state">Không tìm thấy sản phẩm phù hợp.</p><?php endif; ?>
</section>
<div class="modal fade" id="remove-product" tabindex="-1" aria-labelledby="remove-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="<?= e($postAction) ?>">
        <?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="revision"><input type="hidden" name="intent">
        <div class="modal-header"><h2 id="remove-title">Xóa / Ẩn sản phẩm</h2></div><div class="modal-body"><strong data-product-name></strong><p class="mt-2 mb-0" data-consequence></p></div>
        <div class="modal-footer"><button class="subtle-button" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn-apple" type="submit" data-confirm>Xác nhận</button></div>
    </form></div></div>
