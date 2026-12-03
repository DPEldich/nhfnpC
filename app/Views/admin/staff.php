<?php use App\Core\View; ?>
<div class="staff-workspace">
    <header class="report-heading">
        <h1>Bàn làm việc</h1>
        <a class="btn-apple staff-primary-cta" href="<?= e(url('admin/pos.php')) ?>">
            <?php View::partial('icon', ['name' => 'ticket-perforated']); ?>
            <span>Bán tại quầy</span>
        </a>
    </header>

    <section class="staff-section" aria-labelledby="staff-queue-heading">
        <h2 id="staff-queue-heading" class="staff-section-title">Việc cần xử lý</h2>
        <?php View::partial('ops_queue_tiles', compact('queues')); ?>
    </section>
</div>
