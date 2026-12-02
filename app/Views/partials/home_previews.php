<?php foreach ($posts as $post): ?>
    <template id="post-<?= e($post['id']) ?>" data-title="<?= e($post['title']) ?>">
        <p><strong><?= e($post['summary']) ?></strong></p><p><?= e(strip_tags($post['content'])) ?></p>
    </template>
<?php endforeach; ?>
