<?php if (!$mobile): ?><div id="category-curtain" class="curtain" hidden><?php endif; ?>
<div class="<?= $mobile ? '' : 'shell' ?>"><a class="d-inline-flex align-items-center py-3" href="<?= e(url('catalog.php')) ?>">Tất cả sản phẩm ›</a></div>
<?php if (!$mobile): ?><div class="shell mega-grid pt-0"><?php endif; ?>
<?php foreach ($categories as $parent): ?>
    <?php if ($mobile): ?><details><summary><?= e($parent['name']) ?></summary><?php else: ?><section><h2><?= e($parent['name']) ?></h2><?php endif; ?>
        <a href="<?= e(url('catalog.php?category=' . $parent['slug'])) ?>">Tất cả <?= e($parent['name']) ?></a>
        <?php foreach ($parent['children'] ?? [] as $child): ?>
            <a href="<?= e(url('catalog.php?category=' . $child['slug'])) ?>"><?= e($child['name']) ?></a>
        <?php endforeach; ?>
    <?php if ($mobile): ?></details><?php else: ?></section><?php endif; ?>
<?php endforeach; ?>
<?php if (!$mobile): ?></div></div><?php endif; ?>
