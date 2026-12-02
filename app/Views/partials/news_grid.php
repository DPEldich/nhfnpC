<div class="news-grid">
    <?php foreach ($posts as $item): ?>
        <article><a class="news-tile" href="<?= e(url('news-detail.php?slug=' . rawurlencode($item['slug']))) ?>">
            <div class="news-art"><img src="<?= e(asset($item['thumbnail_url'])) ?>" alt="" loading="lazy"></div>
            <div class="news-copy"><time datetime="<?= e(substr($item['published_at'], 0, 10)) ?>"><?= e(date('d/m/Y', strtotime($item['published_at']))) ?></time>
                <h3><?= e($item['title']) ?></h3></div>
        </a></article>
    <?php endforeach; ?>
</div>
