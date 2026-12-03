<?php use App\Core\View;
$exportParams = array_filter([
    'dataset' => 'sales',
    'from' => $filters['from'],
    'to' => $filters['to'],
    'category' => $filters['category'],
    'brand' => $filters['brand'],
    'channel' => $filters['channel'],
], static fn ($v) => $v !== null && $v !== '');
$exportUrl = url('admin/export.php?' . http_build_query($exportParams));
$hasCustomFilters = $filters['from'] !== $defaults['from']
    || $filters['to'] !== $defaults['to']
    || $filters['category'] !== ''
    || $filters['brand'] !== ''
    || $filters['channel'] !== ''
    || $error !== '';
?>
<header class="report-heading">
    <div>
        <h1>Báo cáo bán hàng</h1>
        <p>Đơn hoàn tất &amp; đã thanh toán (trừ trả hàng, hoàn tiền) <span aria-hidden="true">·</span> <?= e(format_date($filters['from'])) ?> – <?= e(format_date($filters['to'])) ?></p>
    </div>
    <a class="subtle-button" href="<?= e($exportUrl) ?>"><?php View::partial('icon', ['name' => 'download']); ?> Xuất CSV</a>
</header>

<?php if ($error): ?>
    <p role="alert" class="alert alert-danger"><?= e($error) ?></p>
<?php endif; ?>

<?php if (!$error && empty($summary['cost_available'])): ?>
    <p role="status" class="alert alert-warning">
        Có <?= e($summary['unavailable_item_count']) ?> dòng đơn hàng (thuộc <?= e($summary['unavailable_row_count']) ?> mặt hàng) thiếu hoặc chưa đủ chứng từ xuất kho bán hàng.
        Tổng giá vốn và lãi gộp tổng hợp được ẩn (<em>Chưa xác định</em>) để tránh sai lệch lợi nhuận.
    </p>
<?php endif; ?>

<div class="kpi-grid">
    <article class="kpi">
        <div class="kpi-label"><span class="kpi-icon queue"><?php View::partial('icon', ['name' => 'bag']); ?></span>Sản lượng bán</div>
        <strong><?= e($summary['total_qty']) ?></strong>
        <small><?= e($summary['order_count']) ?> đơn hàng · <?= e($summary['sku_count']) ?> nhóm SKU</small>
    </article>
    <article class="kpi">
        <div class="kpi-label"><span class="kpi-icon income"><?php View::partial('icon', ['name' => 'arrow-up-right']); ?></span>Doanh thu hàng thuần</div>
        <strong><?= e($summary['net_display']) ?></strong>
        <small>Đã phân bổ giảm giá đơn, không gồm phí vận chuyển</small>
    </article>
    <article class="kpi">
        <div class="kpi-label"><span class="kpi-icon expense"><?php View::partial('icon', ['name' => 'box']); ?></span>Giá vốn ghi nhận</div>
        <strong><?= e($summary['cost_display'] ?? 'Chưa xác định') ?></strong>
        <small><?= !empty($summary['cost_available']) ? 'Từ phiếu xuất bán (FIFO / serial lúc xuất)' : 'Thiếu chứng từ ở ' . e($summary['unavailable_item_count']) . ' dòng' ?></small>
    </article>
    <article class="kpi<?= !empty($summary['cost_available']) && str_starts_with((string) ($summary['profit_minor'] ?? ''), '-') ? ' kpi-negative' : '' ?>">
        <div class="kpi-label"><span class="kpi-icon net"><?php View::partial('icon', ['name' => 'sliders2']); ?></span>Lãi gộp</div>
        <strong><?= e($summary['profit_display'] ?? 'Chưa xác định') ?></strong>
        <small><?= !empty($summary['cost_available']) ? 'Doanh thu hàng thuần trừ giá vốn ghi nhận' : 'Ẩn do chưa đủ dữ liệu giá vốn' ?></small>
    </article>
</div>

<section class="retail-panel" aria-labelledby="sales-filter-heading">
    <div class="panel-heading px-0 pt-0">
        <h2 id="sales-filter-heading">Bộ lọc báo cáo</h2>
        <button type="button" class="subtle-button d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sales-filter">Bộ lọc</button>
    </div>
    <div class="offcanvas-lg offcanvas-bottom retail-filter" id="sales-filter" tabindex="-1" aria-label="Bộ lọc báo cáo bán hàng">
        <div class="offcanvas-header"><h2>Bộ lọc báo cáo</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sales-filter" aria-label="Đóng"></button></div>
        <form class="retail-fields" method="get" action="<?= e(url('admin/sales-report.php')) ?>">
            <label>Từ ngày<input class="form-control" type="date" name="from" required value="<?= e($filters['from']) ?>"></label>
            <label>Đến ngày<input class="form-control" type="date" name="to" required value="<?= e($filters['to']) ?>"></label>
            <label>Danh mục
                <select class="form-select" name="category">
                    <option value="">Tất cả danh mục</option>
                    <?php View::partial('admin_category_options', ['categories' => $categories, 'selected' => $filters['category'], 'includeParents' => true]); ?>
                </select>
            </label>
            <label>Thương hiệu
                <select class="form-select" name="brand">
                    <option value="">Tất cả thương hiệu</option>
                    <?php foreach ($brands as $b): ?>
                        <option value="<?= e($b['id']) ?>" <?= (string) $b['id'] === (string) $filters['brand'] ? 'selected' : '' ?>>
                            <?= e($b['name'] . (empty($b['is_active']) ? ' (Ngừng)' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Kênh bán
                <select class="form-select" name="channel">
                    <option value="">Tất cả kênh</option>
                    <?php foreach ($channels as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $filters['channel'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="subtle-button">Xem báo cáo</button>
            <?php if ($hasCustomFilters): ?><a class="ops-link" href="<?= e(url('admin/sales-report.php')) ?>">Mặc định tháng này</a><?php endif; ?>
        </form>
    </div>
</section>

<section class="report-panel" aria-labelledby="sales-table-heading">
    <div class="panel-heading">
        <div>
            <h2 id="sales-table-heading">Doanh số theo SKU &amp; tên hàng lúc bán</h2>
            <p>Hiển thị đơn hoàn tất theo trạng thái hiện tại trong khoảng ngày hoàn tất (GMT+7).</p>
        </div>
        <span class="muted"><?= e($summary['sku_count']) ?> mặt hàng</span>
    </div>

    <div class="table-responsive">
        <table class="admin-table sales-report-table">
            <thead>
                <tr>
                    <th>SKU lúc bán</th>
                    <th>Tên sản phẩm lúc bán</th>
                    <th>Danh mục</th>
                    <th>Thương hiệu</th>
                    <th class="numeric">SL bán</th>
                    <th class="numeric">Doanh thu thuần</th>
                    <th class="numeric">Giá vốn ghi nhận</th>
                    <th class="numeric">Lãi gộp</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row):
                    $negProfit = $row['cost_available'] && str_starts_with((string) ($row['profit_minor'] ?? ''), '-');
                ?>
                    <tr>
                        <td class="nowrap"><strong><?= e($row['sku']) ?></strong></td>
                        <td><?= e($row['product_name']) ?></td>
                        <td><?= e($row['category_label']) ?></td>
                        <td class="nowrap"><?= e($row['brand_name']) ?></td>
                        <td class="numeric"><?= e($row['qty']) ?></td>
                        <td class="numeric"><strong><?= e($row['net_display']) ?></strong></td>
                        <td class="numeric">
                            <?php if ($row['cost_available']): ?>
                                <?= e($row['cost_display']) ?>
                            <?php else: ?>
                                <span class="status-pill status-warning">Chưa xác định</span>
                            <?php endif; ?>
                        </td>
                        <td class="numeric<?= $negProfit ? ' sales-loss' : '' ?>">
                            <?php if ($row['cost_available']): ?>
                                <strong><?= e($row['profit_display']) ?></strong>
                            <?php else: ?>
                                <span class="status-pill status-warning">Chưa xác định</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($rows): ?>
                <tfoot>
                    <tr>
                        <th colspan="4">Tổng cộng</th>
                        <th class="numeric"><?= e($summary['total_qty']) ?></th>
                        <th class="numeric"><?= e($summary['net_display']) ?></th>
                        <th class="numeric"><?= e($summary['cost_display'] ?? 'Chưa xác định') ?></th>
                        <th class="numeric"><?= e($summary['profit_display'] ?? 'Chưa xác định') ?></th>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <?php if (!$rows): ?>
        <p class="empty-state"><?= $error ? 'Vui lòng điều chỉnh khoảng ngày hoặc bộ lọc hợp lệ để xem dữ liệu.' : 'Không có dữ liệu bán hàng hoàn tất khớp điều kiện trong kỳ báo cáo.' ?></p>
    <?php endif; ?>
</section>

<section class="report-panel" aria-labelledby="sales-def-heading">
    <div class="panel-heading"><div><h2 id="sales-def-heading">Quy ước tính số liệu báo cáo</h2></div></div>
    <dl class="sales-definitions">
        <dt>Đơn hợp lệ</dt>
        <dd>Chỉ tính đơn có trạng thái hiện tại <strong>Hoàn tất</strong> và <strong>Đã thanh toán</strong>, thuộc khung giờ GMT+7 từ <code>00:00:00</code> ngày bắt đầu đến hết ngày kết thúc theo thời điểm hoàn tất; tự động loại đơn đã trả hàng hoặc đã hoàn tiền.</dd>
        <dt>Doanh thu hàng thuần</dt>
        <dd>Tính từ thành tiền từng dòng hàng (<code>order_items</code>) sau khi phân bổ giảm giá toàn đơn theo tỷ lệ giá trị trước khi áp bộ lọc danh mục/thương hiệu; không bao gồm phí vận chuyển.</dd>
        <dt>Giá vốn ghi nhận</dt>
        <dd>Lấy từ phiếu xuất bán (<code>order_sale</code>) theo dòng trực tiếp hoặc tổng hợp từng linh kiện cấu thành đối với PC ráp sẵn (không đếm trùng sản lượng bộ PC). Hàng không serial dùng giá vốn lô FIFO lúc xuất; hàng serial dùng giá vốn đã chốt trên phiếu xuất (không dùng giá vốn live hiện tại). Dòng thiếu hoặc chưa đủ chứng từ xuất được đánh dấu <strong>Chưa xác định</strong>; giá vốn thật bằng <code>0 ₫</code> được giữ nguyên.</dd>
        <dt>Lãi gộp</dt>
        <dd>Bằng <code>Doanh thu hàng thuần − Giá vốn ghi nhận</code>. Khi có bất kỳ dòng nào thiếu dữ liệu giá vốn, tổng giá vốn và tổng lãi gộp được ẩn để tránh hiển thị lợi nhuận sai lệch.</dd>
    </dl>
</section>
