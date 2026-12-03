<?php
$claimBadge = static fn (string $st): string => match ($st) {
    'completed' => 'status-success',
    'rejected' => 'status-danger',
    'submitted', 'supplier_processing' => 'status-warning',
    default => 'status-info',
};
?>
<div class="table-responsive"><table class="admin-table claim-table"><thead><tr><th>Phiếu</th><th>SKU</th><th>Trạng thái</th><th>Cập nhật cuối</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr>
<td class="nowrap"><a class="table-link" href="<?= e(url($route.'?'.http_build_query($query+['id'=>$row['id']]).'#claim-detail')) ?>"><?= e($row['claim_code']) ?></a></td><td class="nowrap"><?= e($skus[$row['variant_id']]) ?></td><td><span class="status-pill <?= e($claimBadge($row['status'])) ?>"><?= e($statuses[$row['status']]) ?></span></td><td class="nowrap"><?= e(format_datetime($row['updated_at'] ?? null)) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$rows): ?><p class="empty-state">Chưa có phiếu phù hợp.</p><?php endif; ?>
