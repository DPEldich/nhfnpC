<option value="">Tất cả</option>
<?php foreach ($brands as $brand): ?>
    <option value="<?= e($brand['slug']) ?>"><?= e($brand['name']) ?></option>
<?php endforeach; ?>
