<?php if (!$mobile): ?><div id="category-curtain" class="curtain" hidden><?php endif; ?>
<div class="<?= $mobile ? '' : 'shell' ?>"><a class="d-inline-flex align-items-center py-3" href="<?= e(url('catalog.php')) ?>">Tất cả sản phẩm ›</a></div>
<?php if (!$mobile): ?>
<?php
$columns = [];
foreach ($categories as $parent) {
    $count = 1 + count($parent['children'] ?? []);
    $columns[] = [
        'span' => $count >= 7 ? 2 : 1,
        'links' => $count,
        'items' => [$parent],
    ];
}
$totalSpan = static fn (array $cols): int => array_sum(array_column($cols, 'span'));
while ($totalSpan($columns) > 4) {
    $bestIdx = null;
    $bestCost = PHP_INT_MAX;
    $countCols = count($columns);
    for ($i = 0; $i < $countCols - 1; $i++) {
        if ($columns[$i]['span'] === 1 && $columns[$i + 1]['span'] === 1) {
            $cost = $columns[$i]['links'] + $columns[$i + 1]['links'];
            if ($cost < $bestCost) {
                $bestCost = $cost;
                $bestIdx = $i;
            }
        }
    }
    if ($bestIdx === null) {
        $singles = array_keys(array_filter($columns, static fn ($c) => $c['span'] === 1));
        if (count($singles) < 2) break;
        usort($singles, static fn ($a, $b) => $columns[$a]['links'] <=> $columns[$b]['links']);
        [$iA, $iB] = [$singles[0], $singles[1]];
        $columns[$iA]['items'] = array_merge($columns[$iA]['items'], $columns[$iB]['items']);
        $columns[$iA]['links'] += $columns[$iB]['links'];
        array_splice($columns, $iB, 1);
        continue;
    }
    $columns[$bestIdx]['items'] = array_merge($columns[$bestIdx]['items'], $columns[$bestIdx + 1]['items']);
    $columns[$bestIdx]['links'] += $columns[$bestIdx + 1]['links'];
    array_splice($columns, $bestIdx + 1, 1);
}
?>
<div class="shell mega-grid pt-0">
<?php foreach ($columns as $col): ?>
    <?php if ($col['span'] === 2): $parent = $col['items'][0]; ?>
        <section class="mega-wide"><h2><?= e($parent['name']) ?></h2>
            <div class="mega-subgrid">
                <?php
                    $links = array_merge(
                        [['slug' => $parent['slug'], 'label' => 'Tất cả ' . $parent['name']]],
                        array_map(static fn ($c) => ['slug' => $c['slug'], 'label' => $c['name']], $parent['children'] ?? [])
                    );
                    $half = (int) ceil(count($links) / 2);
                    foreach (array_chunk($links, $half) as $chunk):
                ?><div><?php foreach ($chunk as $lnk): ?><a href="<?= e(url('catalog.php?category=' . $lnk['slug'])) ?>"><?= e($lnk['label']) ?></a><?php endforeach; ?></div><?php endforeach; ?>
            </div>
        </section>
    <?php elseif (count($col['items']) > 1): ?>
        <div class="mega-stack"><?php foreach ($col['items'] as $parent): ?>
            <section><h2><?= e($parent['name']) ?></h2>
                <a href="<?= e(url('catalog.php?category=' . $parent['slug'])) ?>">Tất cả <?= e($parent['name']) ?></a>
                <?php foreach ($parent['children'] ?? [] as $child): ?><a href="<?= e(url('catalog.php?category=' . $child['slug'])) ?>"><?= e($child['name']) ?></a><?php endforeach; ?>
            </section>
        <?php endforeach; ?></div>
    <?php else: $parent = $col['items'][0]; ?>
        <section><h2><?= e($parent['name']) ?></h2>
            <a href="<?= e(url('catalog.php?category=' . $parent['slug'])) ?>">Tất cả <?= e($parent['name']) ?></a>
            <?php foreach ($parent['children'] ?? [] as $child): ?><a href="<?= e(url('catalog.php?category=' . $child['slug'])) ?>"><?= e($child['name']) ?></a><?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endforeach; ?>
</div></div>
<?php else: ?>
<?php foreach ($categories as $parent): ?>
    <details><summary><?= e($parent['name']) ?></summary>
        <a href="<?= e(url('catalog.php?category=' . $parent['slug'])) ?>">Tất cả <?= e($parent['name']) ?></a>
        <?php foreach ($parent['children'] ?? [] as $child): ?>
            <a href="<?= e(url('catalog.php?category=' . $child['slug'])) ?>"><?= e($child['name']) ?></a>
        <?php endforeach; ?>
    </details>
<?php endforeach; ?>
<?php endif; ?>
