<?php
$packColumns = static function (array $standardCategories): array {
    $columns = [];
    foreach ($standardCategories as $parent) {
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
            if (count($singles) < 2) {
                break;
            }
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
    return $columns;
};
?>
<?php if (!$mobile): ?>
<div id="<?= e($curtainId ?? 'category-curtain') ?>" class="curtain" hidden>
    <?php if ($showAllProducts ?? true): ?>
        <div class="shell mega-curtain-top"><a class="mega-all-products" href="<?= e(url('catalog.php')) ?>">Tất cả sản phẩm ›</a></div>
    <?php endif; ?>
    <div class="shell mega-curtain-body">
    <?php
    $blocks = [];
    $standardBuffer = [];
    foreach ($categories as $parent) {
        if (array_key_exists('menu_groups', $parent)) {
            if ($standardBuffer) {
                $blocks[] = ['type' => 'standard', 'items' => $standardBuffer];
                $standardBuffer = [];
            }
            $blocks[] = ['type' => 'expanded', 'item' => $parent];
        } else {
            $standardBuffer[] = $parent;
        }
    }
    if ($standardBuffer) {
        $blocks[] = ['type' => 'standard', 'items' => $standardBuffer];
    }
    ?>
    <?php foreach ($blocks as $block): ?>
        <?php if ($block['type'] === 'expanded'): $parent = $block['item']; $groups = $parent['menu_groups'] ?? []; ?>
            <section class="mega-expanded <?= e($parent['slug'] === 'pc-rap-san' ? 'mega-expanded--pc' : 'mega-expanded--parts') ?>" aria-label="<?= e($parent['name']) ?>">
                <div class="mega-section-head">
                    <h2><?= e($parent['name']) ?></h2>
                    <a class="mega-section-all" href="<?= e(url('catalog.php?category=' . rawurlencode($parent['slug']))) ?>">Tất cả <?= e($parent['name']) ?> ›</a>
                </div>
                <?php if ($groups): ?>
                    <div class="mega-groups-grid">
                        <?php foreach ($groups as $group): ?>
                            <div class="mega-group">
                                <h3><?= e($group['title']) ?></h3>
                                <ul class="mega-links<?= !empty($group['compact']) ? ' is-compact' : '' ?>">
                                    <?php foreach ($group['links'] as $lnk): ?>
                                        <li<?= !empty($lnk['span']) ? ' class="is-span"' : '' ?>><a href="<?= e(url($lnk['url'])) ?>"><?= e($lnk['label']) ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php else: $columns = $packColumns($block['items']); ?>
            <div class="mega-grid">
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
                            ?><div><?php foreach ($chunk as $lnk): ?><a href="<?= e(url('catalog.php?category=' . rawurlencode($lnk['slug']))) ?>"><?= e($lnk['label']) ?></a><?php endforeach; ?></div><?php endforeach; ?>
                        </div>
                    </section>
                <?php elseif (count($col['items']) > 1): ?>
                    <div class="mega-stack"><?php foreach ($col['items'] as $parent): ?>
                        <section><h2><?= e($parent['name']) ?></h2>
                            <a href="<?= e(url('catalog.php?category=' . rawurlencode($parent['slug']))) ?>">Tất cả <?= e($parent['name']) ?></a>
                            <?php foreach ($parent['children'] ?? [] as $child): ?><a href="<?= e(url('catalog.php?category=' . rawurlencode($child['slug']))) ?>"><?= e($child['name']) ?></a><?php endforeach; ?>
                        </section>
                    <?php endforeach; ?></div>
                <?php else: $parent = $col['items'][0]; ?>
                    <section><h2><?= e($parent['name']) ?></h2>
                        <a href="<?= e(url('catalog.php?category=' . rawurlencode($parent['slug']))) ?>">Tất cả <?= e($parent['name']) ?></a>
                        <?php foreach ($parent['children'] ?? [] as $child): ?><a href="<?= e(url('catalog.php?category=' . rawurlencode($child['slug']))) ?>"><?= e($child['name']) ?></a><?php endforeach; ?>
                    </section>
                <?php endif; ?>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
    </div>
</div>
<?php else: ?>
<a href="<?= e(url('catalog.php')) ?>">Tất cả sản phẩm ›</a>
<?php foreach ($categories as $parent): ?>
    <?php if (!empty($parent['menu_groups'])): ?>
        <details class="mobile-mega-parent"><summary><?= e($parent['name']) ?></summary>
            <a class="mobile-mega-all" href="<?= e(url('catalog.php?category=' . rawurlencode($parent['slug']))) ?>">Tất cả <?= e($parent['name']) ?></a>
            <?php foreach ($parent['menu_groups'] as $group): ?>
                <details class="mobile-mega-group"><summary><?= e($group['title']) ?></summary>
                    <?php foreach ($group['links'] as $lnk): ?>
                        <a href="<?= e(url($lnk['url'])) ?>"><?= e($lnk['label']) ?></a>
                    <?php endforeach; ?>
                </details>
            <?php endforeach; ?>
        </details>
    <?php else: ?>
        <details class="mobile-mega-parent"><summary><?= e($parent['name']) ?></summary>
            <a class="mobile-mega-all" href="<?= e(url('catalog.php?category=' . rawurlencode($parent['slug']))) ?>">Tất cả <?= e($parent['name']) ?></a>
            <?php foreach ($parent['children'] ?? [] as $child): ?>
                <a href="<?= e(url('catalog.php?category=' . rawurlencode($child['slug']))) ?>"><?= e($child['name']) ?></a>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
<?php endforeach; ?>
<?php endif; ?>
