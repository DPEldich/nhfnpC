<?php use App\Core\View; ?>
<header class="report-heading"><h1>Đơn hàng</h1></header>
<?php if ($error || $notice): ?><div class="alert <?= $error ? 'alert-danger' : 'alert-success' ?>" role="status"><?= e($error ?: $notice) ?></div><?php endif; ?>
<button class="subtle-button d-lg-none mb-3" data-bs-toggle="offcanvas" data-bs-target="#order-filters">Bộ lọc đơn hàng</button>
<section class="report-panel filter-panel offcanvas-lg offcanvas-bottom" id="order-filters" tabindex="-1" aria-label="Bộ lọc đơn hàng">
    <div class="offcanvas-header"><h2>Bộ lọc đơn hàng</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#order-filters" aria-label="Đóng"></button></div>
    <form class="product-filters order-filters" action="<?= e(url('admin/orders.php')) ?>" method="get">
        <label>Mã đơn, tên hoặc điện thoại<input class="form-control" name="q" type="search" value="<?= e($filters['q']) ?>"></label>
        <label>Tình trạng đơn<select class="form-select" name="status"><option value="">Tất cả tình trạng</option>
            <?php foreach ($statuses as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Kênh bán<select class="form-select" name="channel"><option value="">Tất cả kênh</option><option value="online" <?= $filters['channel'] === 'online' ? 'selected' : '' ?>>Online</option>
            <option value="offline_pos" <?= $filters['channel'] === 'offline_pos' ? 'selected' : '' ?>>POS tại quầy</option></select></label>
        <label>Từ ngày<input class="form-control" type="date" name="from" value="<?= e($filters['from']) ?>"></label>
        <label>Đến ngày<input class="form-control" type="date" name="to" value="<?= e($filters['to']) ?>"></label>
        <label>Tỉnh / Thành phố<select class="form-select" name="province" data-locations="<?= e(json_encode($locations, JSON_UNESCAPED_UNICODE)) ?>"><option value="">Tất cả tỉnh thành</option>
            <?php foreach (array_keys($locations) as $p): ?><option value="<?= e($p) ?>" <?= $filters['province'] === $p ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label>
        <label>Quận / Huyện<select class="form-select" name="district" <?= !$filters['province'] ? 'disabled' : '' ?>><option value="">Tất cả quận huyện</option>
            <?php foreach ($locations[$filters['province']] ?? [] as $d): ?><option value="<?= e($d) ?>" <?= $filters['district'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></label>
        <div class="filter-actions"><button class="subtle-button">Lọc đơn</button><a href="<?= e(url('admin/orders.php')) ?>">Xóa bộ lọc</a></div>
    </form>
</section>
<section class="report-panel"><div class="panel-heading"><h2>Danh sách đơn hàng</h2><div class="panel-actions"><span class="muted"><?= e(count($rows)) ?> đơn</span><?php if (!empty($canExportCsv)): ?><a class="subtle-button" href="<?= e(url('admin/export.php?' . http_build_query(['dataset' => 'orders'] + $query))) ?>"><?php View::partial('icon', ['name' => 'download']); ?> Xuất CSV</a><?php endif; ?></div></div>
<div class="table-responsive"><table class="admin-table ops-table"><thead><tr><th>Đơn hàng</th><th>Khách hàng</th><th>Giao hàng</th><th class="numeric">Tổng tiền</th><th>Tình trạng</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r):
    $ordBadge = !empty($r['returned_at']) ? 'status-warning' : match ($r['order_status']) {
        'completed' => 'status-success',
        'pending' => 'status-warning',
        'cancelled' => 'status-danger',
        default => 'status-info',
    };
?><tr><td><strong><?= e($r['order_code']) ?></strong><small><?= e(format_datetime($r['created_at'])) ?> · <?= $r['order_channel'] === 'online' ? 'Online' : 'POS' ?></small></td>
<td><?= e($r['customer_name']) ?><small><?= e($r['customer_phone']) ?></small></td><td><?= e($r['order_channel'] !== 'online' ? 'Tại quầy' : ($r['district'] ?: '—')) ?><small><?= e($r['province']) ?></small></td>
<td class="numeric"><?= e(format_vnd($r['total_amount'])) ?></td><td><span class="status-pill <?= e($ordBadge) ?>"><?= e(!empty($r['returned_at']) ? 'Đã trả hàng' : $statuses[$r['order_status']]) ?></span></td>
<td><a class="ops-link" href="<?= e(url('admin/orders.php?' . http_build_query($query + ['selected' => $r['order_code']]) . '#order-panel')) ?>">Xử lý ›</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php if (!$rows): ?><p class="empty-state">Không có đơn hàng phù hợp.</p><?php endif; ?></section>
<?php if ($order): View::partial('admin_order_panel', compact('order','actions','labels','steps','path')); endif; ?>
