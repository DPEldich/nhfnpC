<?php foreach ($categories as $parent): ?>
    <?php if (!empty($parent['children'])): ?>
        <optgroup label="<?= e($parent['name']) ?>">
        <?php if ($includeParents): ?><option value="<?= e($parent['id']) ?>" <?= (string)$parent['id'] === (string)$selected ? 'selected' : '' ?>>Tất cả <?= e($parent['name']) ?></option><?php endif; ?>
        <?php foreach ($parent['children'] as $child): ?><option value="<?= e($child['id']) ?>" <?= (string)$child['id'] === (string)$selected ? 'selected' : '' ?>><?= e($child['name']) ?></option><?php endforeach; ?>
        </optgroup>
    <?php else: ?><option value="<?= e($parent['id']) ?>" <?= (string)$parent['id'] === (string)$selected ? 'selected' : '' ?>><?= e($parent['name']) ?></option><?php endif; ?>
<?php endforeach; ?>
