<?php
$claimBadge = match ($claim['status']) {
    'completed' => 'status-success',
    'rejected' => 'status-danger',
    'submitted', 'supplier_processing' => 'status-warning',
    default => 'status-info',
};
?>
<article class="claim-progress">
    <h3><?= e($claim['claim_code']) ?></h3><p class="claim-state"><span class="status-pill <?= e($claimBadge) ?>"><?= e($statuses[$claim['status']]) ?></span></p>
    <ol class="claim-steps" aria-label="Sáu mốc bảo hành">
        <?php foreach ($stages as $label => $states):
            $active = in_array($claim['status'], $states, true);
            $reached = array_intersect($states, array_column($events, 'new_status')); ?>
            <li <?= $active ? 'aria-current="step"' : '' ?> class="<?= e($active || $reached ? 'reached' : '') ?>"><?= e($label) ?></li>
        <?php endforeach; ?>
    </ol>
    <h4>Nhật ký xử lý</h4>
    <ol class="claim-log">
        <?php foreach ($events as $event): ?><li>
            <time datetime="<?= e(str_replace(' ', 'T', $event['created_at'])) ?>"><?= e(format_datetime($event['created_at'])) ?></time>
            <strong><?= e($statuses[$event['new_status']]) ?></strong>
            <?php if ($authorized && $event['note']): ?><p><?= e($event['note']) ?></p><?php endif; ?>
        </li><?php endforeach; ?>
    </ol>
</article>
