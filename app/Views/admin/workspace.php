<header class="report-heading"><h1><?= e($pageTitle) ?></h1></header>
<div class="report-panel table-responsive">
    <table class="admin-table"><thead><tr><?php foreach ($columns as $title): ?><th><?= e($title) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= e($cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
    <?php if (!$rows): ?><p class="empty-state">Chưa có dữ liệu trong mục này.</p><?php endif; ?>
</div>
