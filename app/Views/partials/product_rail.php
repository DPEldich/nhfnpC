<?php
use App\Core\View;

if (empty($products)) {
    return;
}
$sectionId = 'pc-section-' . $slug;
$headingId = 'pc-heading-' . $slug;
$railId = 'pc-rail-' . $slug;
?>
<section class="home-section pc-rail-section" id="<?= e($sectionId) ?>" aria-labelledby="<?= e($headingId) ?>">
    <div class="section-head">
        <h2 id="<?= e($headingId) ?>"><?= e($title) ?></h2>
        <div class="rail-actions">
            <a class="rail-all" href="<?= e(url('catalog.php?category=' . rawurlencode($slug))) ?>">Xem tất cả ›</a>
            <div class="rail-controls">
                <button type="button" class="circle-btn" data-scroll="-1" aria-controls="<?= e($railId) ?>" aria-label="<?= e($title . ' trước') ?>"><?php View::partial('icon', ['name' => 'chevron-left']); ?></button>
                <button type="button" class="circle-btn" data-scroll="1" aria-controls="<?= e($railId) ?>" aria-label="<?= e($title . ' tiếp theo') ?>"><?php View::partial('icon', ['name' => 'chevron-right']); ?></button>
            </div>
        </div>
    </div>
    <div class="product-rail" id="<?= e($railId) ?>">
        <?php foreach ($products as $product) View::partial('product_card', compact('product')); ?>
    </div>
</section>
