<?php if (!empty($queues)): ?>
<div class="staff-queue-grid ops-queue-grid" data-count="<?= e(count($queues)) ?>">
    <?php foreach ($queues as $queue):
        $count = (int) $queue['count'];
    ?>
        <a class="staff-tile ops-tile" href="<?= e(url($queue['href'])) ?>">
            <span class="staff-tile-head">
                <span class="staff-tile-icon"><?php \App\Core\View::partial('icon', ['name' => $queue['icon']]); ?></span>
                <span class="staff-tile-title"><?= e($queue['title']) ?></span>
                <span class="staff-tile-chevron" aria-hidden="true"><?php \App\Core\View::partial('icon', ['name' => 'chevron-right']); ?></span>
            </span>
            <strong class="staff-tile-count<?= $count === 0 ? ' is-zero' : '' ?>"><?= e($count) ?></strong>
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
