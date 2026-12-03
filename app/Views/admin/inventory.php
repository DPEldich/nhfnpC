<?php use App\Core\View;
$tabs = ['receipts' => 'Phiếu nhập / xuất', 'stock' => 'Tồn kho bán hàng', 'import' => 'Nhập hàng từ NCC', 'serials' => 'Tra cứu serial'];
$reasons = ['supplier_import' => 'Nhập từ NCC', 'order_sale' => 'Xuất bán', 'customer_return' => 'Khách trả hàng', 'warranty_replacement' => 'Đổi bảo hành'];
$states = ['in_stock' => 'Trong kho', 'reserved' => 'Đã giữ', 'sold' => 'Đã bán', 'warranty_processing' => 'Đang bảo hành', 'quarantine' => 'Cách ly', 'returned_to_supplier' => 'Đã trả NCC', 'defective' => 'Lỗi'];
$stateTone = ['in_stock' => 'status-success', 'reserved' => 'status-warning', 'sold' => 'status-info', 'warranty_processing' => 'status-warning', 'quarantine' => 'status-danger', 'returned_to_supplier' => 'status-neutral', 'defective' => 'status-danger'];
$stockFilters = ['low' => "Tồn thấp ({$lowStockMin}–{$lowStockMax} SP)", 'out' => 'Hết hàng (0 SP)', 'in' => 'Còn hàng (> 0 SP)'];
$exportSerialUrl = url('admin/export.php?' . http_build_query(array_filter(['dataset' => 'serials', 'q' => $q, 'status' => $status])));
$exportStockUrl = url('admin/export.php?' . http_build_query(array_filter(['dataset' => 'stock', 'q' => $q, 'stock' => $stock, 'ptype' => $ptype])));
?>
<header class="report-heading"><h1>Kho &amp; serial</h1></header>
<nav class="retail-tabs"><?php foreach ($tabs as $k => $name): ?><a href="<?= e(url('admin/inventory.php?tab=' . $k)) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach; ?></nav>
<?php if ($error): ?><p class="alert alert-danger" role="alert"><?= e($error) ?></p><?php elseif (isset($_GET['saved'])): ?><p class="alert alert-success">Đã ghi nhận giao dịch kho.</p><?php endif; ?>
<section class="retail-panel">
<?php if ($tab === 'import'): ?>
    <h2>Lập phiếu nhập</h2>
    <form method="post" data-multiple><?= csrf_field() ?><input type="hidden" name="token" value="<?= e(bin2hex(random_bytes(16))) ?>">
        <label>Nhà cung cấp<select name="supplier" class="form-select" required><option value="">Chọn đối tác</option><?php foreach ($suppliers as $s): if ($s['status'] !== 'active') continue; ?><option value="<?= e($s['id']) ?>"><?= e($s['company_name']) ?></option><?php endforeach; ?></select></label>
        <?php View::partial('retail_lines', ['catalog' => $catalog, 'import' => true]); ?>
        <button class="btn-apple">Lưu phiếu nhập</button>
    </form>
<?php elseif ($tab === 'stock'): ?>
    <div class="panel-heading px-0 pt-0">
        <div><h2>Tồn kho SKU đang bán</h2><p class="retail-muted mb-0">Số lượng khả dụng thực tế gồm cả PC ráp sẵn tính động theo BOM linh kiện.</p></div>
        <div class="panel-actions"><span class="muted"><?= e($stockTotal) ?> SKU</span><a class="subtle-button" href="<?= e($exportStockUrl) ?>"><?php View::partial('icon', ['name' => 'download']); ?> Xuất CSV</a></div>
    </div>
    <button type="button" class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#stock-filter">Bộ lọc</button>
    <div class="offcanvas-lg offcanvas-bottom retail-filter" id="stock-filter" tabindex="-1" aria-label="Bộ lọc tồn kho"><div class="offcanvas-header"><h2>Bộ lọc</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#stock-filter" aria-label="Đóng"></button></div>
        <form class="retail-fields" method="get" action="<?= e(url('admin/inventory.php')) ?>"><input type="hidden" name="tab" value="stock">
            <label>Tìm SKU / Tên sản phẩm<input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="VD: RTX, NCPC..."></label>
            <label>Mức tồn<select class="form-select" name="stock"><option value="">Tất cả mức tồn</option><?php foreach ($stockFilters as $k => $n): ?><option value="<?= e($k) ?>" <?= $stock === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label>Loại sản phẩm<select class="form-select" name="ptype"><option value="">Tất cả loại</option><?php foreach ($productTypes as $k => $n): ?><option value="<?= e($k) ?>" <?= $ptype === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <button class="subtle-button">Lọc tồn kho</button><?php if ($q !== '' || $stock !== '' || $ptype !== ''): ?><a class="ops-link" href="<?= e(url('admin/inventory.php?tab=stock')) ?>">Xóa bộ lọc</a><?php endif; ?>
        </form>
    </div>
    <div class="table-responsive"><table class="admin-table"><thead><tr><th>SKU</th><th>Sản phẩm</th><th>Loại</th><th>Danh mục · Hãng</th><th class="numeric">Khả dụng</th><th>Trạng thái</th></tr></thead><tbody>
        <?php foreach ($stockRows as $row):
            $avail = (int) $row['available_qty'];
            if ($avail <= 0) {
                [$badgeClass, $badgeText] = ['status-danger', 'Hết hàng'];
            } elseif ($avail <= $lowStockMax && $avail >= $lowStockMin) {
                [$badgeClass, $badgeText] = ['status-warning', 'Sắp hết'];
            } else {
                [$badgeClass, $badgeText] = ['status-success', 'Đủ hàng'];
            }
            $metaParts = array_filter([$row['category_name'], $row['brand_name']]);
        ?>
        <tr>
            <td class="nowrap"><strong><?= e($row['sku']) ?></strong></td>
            <td><?= e($row['product_name']) ?><?php if ($row['variant_name'] !== '' && $row['variant_name'] !== $row['product_name']): ?><small><?= e($row['variant_name']) ?></small><?php endif; ?></td>
            <td class="nowrap"><?= e($productTypes[$row['product_type']] ?? $row['product_type']) ?><?php if ($row['product_type'] === 'prebuilt_pc'): ?><small><?= $row['bom_count'] > 0 ? 'Tính theo BOM' : 'Chưa cấu hình BOM' ?></small><?php endif; ?></td>
            <td><?= e($metaParts ? implode(' · ', $metaParts) : '—') ?></td>
            <td class="numeric"><strong><?= e($avail) ?></strong></td>
            <td><span class="status-pill <?= e($badgeClass) ?>"><?= e($badgeText) ?></span></td>
        </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php if (!$stockRows): ?><p class="empty-state">Không có SKU nào khớp điều kiện tồn kho.</p><?php endif; ?>
    <?php if (($stockTotalPages ?? 1) > 1): ?><div class="mt-3"><?php View::partial('pagination', ['totalPages' => $stockTotalPages, 'page' => $stockPage ?? 1, 'path' => 'admin/inventory.php', 'params' => array_filter(['tab' => 'stock', 'q' => $q, 'stock' => $stock, 'ptype' => $ptype])]); ?></div><?php endif; ?>
<?php elseif ($tab === 'serials'): ?>
    <div class="panel-heading px-0 pt-0"><h2>Tra cứu serial</h2><div class="panel-actions"><span class="muted"><?= e($serialTotal) ?> serial</span><a class="subtle-button" href="<?= e($exportSerialUrl) ?>"><?php View::partial('icon', ['name' => 'download']); ?> Xuất CSV</a></div></div>
    <button type="button" class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#serial-filter">Bộ lọc</button>
    <div class="offcanvas-lg offcanvas-bottom retail-filter" id="serial-filter" tabindex="-1" aria-label="Bộ lọc"><div class="offcanvas-header"><h2>Bộ lọc</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#serial-filter" aria-label="Đóng"></button></div><form class="retail-fields" method="get" action="<?= e(url('admin/inventory.php')) ?>"><input type="hidden" name="tab" value="serials"><label>Serial hoặc SKU<input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="VD: SN-RTX5060TI-001"></label>
    <label>Trạng thái<select class="form-select" name="status"><option value="">Tất cả trạng thái</option><?php foreach ($states as $k => $n): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label><button class="subtle-button">Tra cứu</button><?php if ($q !== '' || $status !== ''): ?><a class="ops-link" href="<?= e(url('admin/inventory.php?tab=serials')) ?>">Xóa bộ lọc</a><?php endif; ?></form></div>
    <div class="table-responsive"><table class="admin-table"><thead><tr><th>Serial</th><th>SKU</th><th>Trạng thái</th><th>Hết bảo hành</th></tr></thead><tbody><?php foreach ($serials as $s): ?><tr><td class="nowrap"><strong><?= e($s['serial_code']) ?></strong></td><td class="nowrap"><?= e($skus[$s['variant_id']] ?? '—') ?></td><td><span class="status-pill <?= e($stateTone[$s['status']] ?? 'status-neutral') ?>"><?= e($states[$s['status']] ?? $s['status']) ?></span></td><td class="nowrap"><?= e(format_date($s['warranty_end_date'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$serials): ?><p class="empty-state">Không tìm thấy serial.</p><?php endif; ?>
    <?php if (($serialTotalPages ?? 1) > 1): ?><div class="mt-3"><?php View::partial('pagination', ['totalPages' => $serialTotalPages, 'page' => $serialPage ?? 1, 'path' => 'admin/inventory.php', 'params' => array_filter(['tab' => 'serials', 'q' => $q, 'status' => $status])]); ?></div><?php endif; ?>
<?php else: ?>
    <div class="panel-heading px-0 pt-0"><h2>Phiếu nhập / xuất kho</h2><span class="muted"><?= e(count($receipts)) ?> phiếu</span></div>
    <button type="button" class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#receipt-filter">Bộ lọc</button>
    <div class="offcanvas-lg offcanvas-bottom retail-filter" id="receipt-filter" tabindex="-1" aria-label="Bộ lọc"><div class="offcanvas-header"><h2>Bộ lọc</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#receipt-filter" aria-label="Đóng"></button></div><form class="retail-fields" method="get" action="<?= e(url('admin/inventory.php')) ?>"><label>Loại phiếu<select class="form-select" name="type"><option value="">Tất cả</option><option value="import" <?= $type === 'import' ? 'selected' : '' ?>>Nhập</option><option value="export" <?= $type === 'export' ? 'selected' : '' ?>>Xuất</option></select></label>
    <label>Lý do<select class="form-select" name="reason"><option value="">Tất cả</option><?php foreach ($reasons as $k => $n): ?><option value="<?= e($k) ?>" <?= $reason === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label><button class="subtle-button">Lọc phiếu</button><?php if ($type !== '' || $reason !== ''): ?><a class="ops-link" href="<?= e(url('admin/inventory.php')) ?>">Xóa bộ lọc</a><?php endif; ?></form></div>
    <div class="table-responsive"><table class="admin-table"><thead><tr><th>Mã phiếu</th><th>Ngày lập</th><th>Lý do</th><th class="numeric">Giá trị</th><th>Sổ chi</th></tr></thead><tbody><?php foreach ($receipts as $r): ?><tr><td class="nowrap"><strong><?= e($r['receipt_code']) ?></strong></td><td class="nowrap"><?= e(format_datetime($r['receipt_date'])) ?></td><td><?= e($reasons[$r['reason']]) ?></td><td class="numeric"><?= e(isset($r['total_amount']) ? format_vnd($r['total_amount']) : '—') ?></td><td>
    <?php if ($r['reason'] === 'supplier_import' && $r['total_amount']): if (isset($paid['import:' . $r['id']])): ?><span class="status-pill status-success">Đã ghi chi</span><?php else: ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="expense"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="subtle-button">Ghi sổ Chi nhập kho</button></form><?php endif; else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$receipts): ?><p class="empty-state">Không có phiếu phù hợp.</p><?php endif; ?>
<?php endif; ?>
</section>
