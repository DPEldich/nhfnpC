<?php use App\Core\View; ?>
<header class="report-heading">
    <div><h1>Tổng quan tài chính</h1><p>Kỳ báo cáo <span aria-hidden="true">·</span> <?= e($range) ?></p></div>
    <button class="btn-apple" data-bs-toggle="modal" data-bs-target="#entry-modal"><?php View::partial('icon', ['name' => 'plus-lg']); ?> Ghi phiếu Thu / Chi khác</button>
</header>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= e($error) ?></p><?php endif; ?>
<?php if ($flash): ?><p role="status" class="alert alert-success" data-flash><?= e($flash) ?></p><?php endif; ?>
<div class="kpi-grid">
    <?php
        $net = $totals['income'] - $totals['expense'];
        foreach ([
            ['Tổng thu', 'income', 'arrow-up-right', format_vnd($totals['income']), $counts['income'] . ' giao dịch thu', ''],
            ['Tổng chi', 'expense', 'arrow-up-right', format_vnd($totals['expense']), $counts['expense'] . ' giao dịch chi', ''],
            ['Dòng tiền ròng', 'net', 'sliders2', format_vnd($net), 'Tổng thu trừ tổng chi', $net < 0 ? 'Âm ròng' : ''],
            ['Chờ xử lý', 'queue', 'clock', $pending . ' / ' . $open, 'Đơn chờ duyệt / Bảo hành mở', ''],
        ] as [$label, $class, $icon, $value, $caption, $alertBadge]):
    ?>
        <article class="kpi<?= $alertBadge !== '' ? ' kpi-negative' : '' ?>"><div class="kpi-label"><span class="kpi-icon <?= e($class) ?>"><?php View::partial('icon', ['name' => $icon]); ?></span><?= e($label) ?><?php if ($alertBadge !== ''): ?><span class="status-pill status-danger kpi-badge"><?= e($alertBadge) ?></span><?php endif; ?></div>
            <strong><?= e($value) ?></strong><small><?= e($caption) ?></small></article>
    <?php endforeach; ?>
</div>
<?php if (!empty($queues)): ?>
<section class="ops-queue-section" aria-labelledby="ops-queue-heading">
    <h2 id="ops-queue-heading" class="ops-section-title">Việc cần xử lý</h2>
    <?php View::partial('ops_queue_tiles', compact('queues')); ?>
</section>
<?php endif; ?>
<section class="report-panel finance-panel" aria-labelledby="finance-heading">
    <div class="panel-heading">
        <div><h2 id="finance-heading">Thống kê thu chi</h2></div>
        <form id="finance-filter" method="get" action="<?= e(url('admin/index.php')) ?>">
            <?php foreach (['from', 'to', 'sort'] as $field): ?><input type="hidden" name="<?= e($field) ?>" value="<?= e($filters[$field]) ?>"><?php endforeach; ?>
            <div class="segments" aria-label="Kỳ thống kê"><?php foreach ($periods as $key => $label): ?>
                <button name="period" value="<?= e($key) ?>" aria-pressed="<?= e($key === $period ? 'true' : 'false') ?>"><?= e($label) ?></button>
            <?php endforeach; ?></div>
            <input class="form-control" name="date" aria-label="Ngày báo cáo" type="date" required value="<?= e($date) ?>">
        </form>
    </div>
    <div class="chart-meta"><span>Đơn vị: VNĐ</span><div><i class="series-dot income"></i>Thu <i class="series-dot expense"></i>Chi</div></div>
    <div class="chart-area"><canvas id="finance-chart" role="img" aria-label="Biểu đồ cột so sánh tổng thu và tổng chi theo kỳ" data-buckets="<?= e(json_encode($buckets, JSON_THROW_ON_ERROR)) ?>"></canvas></div>
</section>
<section class="report-panel" aria-labelledby="journal-heading">
    <div class="panel-heading"><h2 id="journal-heading">Nhật ký giao dịch</h2><div class="panel-actions"><span class="muted"><?= e(count($journal)) ?> giao dịch</span><a class="subtle-button" href="<?= e(url('admin/export.php?' . http_build_query(['dataset' => 'finance', 'date' => $date, 'period' => $period]))) ?>"><?php View::partial('icon', ['name' => 'download']); ?> Xuất CSV</a></div></div>
    <div class="table-responsive"><table class="admin-table"><thead><tr><th>Ngày ghi sổ</th><th>Chứng từ / Nội dung</th><th>Loại</th><th class="numeric">Số tiền</th></tr></thead>
        <tbody><?php foreach ($journal as $row): ?><tr>
            <td class="nowrap"><?= e(format_datetime($row['transaction_date'])) ?></td>
            <td><strong><?= e($row['transaction_code']) ?></strong><small><?= e($row['description']) ?></small></td>
            <td><span class="ledger-type <?= e($row['type']) ?>"><?= $row['type'] === 'income' ? 'Thu' : 'Chi' ?></span></td>
            <td class="numeric"><?= e(format_vnd($row['amount'])) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if (!$journal): ?><p class="empty-state">Chưa có giao dịch trong kỳ này.</p><?php endif; ?>
</section>
<section class="report-panel" aria-labelledby="ranking-heading" id="ranking">
    <div class="panel-heading"><div><h2 id="ranking-heading">Top 5 khách hàng</h2><p>Xếp theo tổng tiền đơn đã hoàn tất và thanh toán.</p></div><a class="subtle-button" data-export-ranking href="<?= e(url('admin/export.php?' . http_build_query(['dataset' => 'top5', 'date' => $date, 'from' => $from, 'to' => $to, 'sort' => $sort]))) ?>"><?php View::partial('icon', ['name' => 'download']); ?> Xuất CSV</a></div>
    <form id="ranking-filter" class="ranking-filter" method="get" action="<?= e(url('admin/index.php#ranking')) ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="period" value="<?= e($period) ?>">
        <label>Từ ngày<input class="form-control" type="date" name="from" required value="<?= e($from) ?>"></label>
        <label>Đến ngày<input class="form-control" type="date" name="to" required value="<?= e($to) ?>"></label>
        <label>Sắp xếp tổng mua<select class="form-select" name="sort">
            <option value="desc" <?= $sort === 'desc' ? 'selected' : '' ?>>Giảm dần ↓</option><option value="asc" <?= $sort === 'asc' ? 'selected' : '' ?>>Tăng dần ↑</option>
        </select></label>
        <button class="subtle-button">Áp dụng</button>
    </form>
    <div class="table-responsive"><table class="admin-table" id="customer-table"><thead><tr><th>Hạng</th><th>Khách hàng</th><th>Chi tiết hóa đơn</th><th class="numeric">Tổng mua</th></tr></thead><tbody>
        <?php foreach ($customers as $customer): ?><tr data-rank="<?= e($customer['rank']) ?>">
            <td><span class="rank"><?= e($customer['rank']) ?></span></td>
            <td><strong><?= e($customer['name']) ?></strong><small><?= e(count($customer['orders'])) ?> đơn hàng</small></td>
            <td><?php foreach ($customer['orders'] as $order): ?><div class="invoice-ref"><a href="<?= e(url('invoice.php?code=' . rawurlencode($order['order_code']) . '&view=admin')) ?>"><?= e($order['order_code']) ?> ›</a><small><?= e(format_vnd($order['total_amount'])) ?></small></div><?php endforeach; ?></td>
            <td class="numeric"><?= e(format_vnd($customer['total'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if (!$customers): ?><p class="empty-state"><?= $from > $to ? 'Từ ngày phải trước hoặc bằng Đến ngày.' : 'Chưa có khách hàng đủ điều kiện trong khoảng ngày này.' ?></p><?php endif; ?>
</section>
<?php View::partial('admin_transaction', compact('filters', 'date', 'eventToken')); ?>
