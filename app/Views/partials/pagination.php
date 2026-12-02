<?php if ($totalPages > 1): ?>
<nav class="pager" aria-label="Phân trang">
    <?php for ($number = 1; $number <= $totalPages; $number++): ?>
        <a class="icon-btn" <?= $number === $page ? 'aria-current="page"' : '' ?>
           href="<?= e(url($path . '?' . http_build_query(array_merge($params ?? [], ['page' => $number])))) ?>"><?= e($number) ?></a>
    <?php endfor; ?>
</nav>
<?php endif; ?>
