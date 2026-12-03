<?php use App\Core\View; ?>
<section class="shell newsroom">
    <h1>Tin công nghệ</h1>
    <?php if ($featured): ?>
        <a class="news-hero" href="<?= e(url('news-detail.php?slug=' . rawurlencode($featured['slug']))) ?>">
            <div class="news-art"><img src="<?= e(asset($featured['thumbnail_url'])) ?>" alt="" fetchpriority="high"<?= is_opaque_image($featured['thumbnail_url']) ? ' data-opaque="1"' : '' ?>></div>
            <div class="news-copy"><p class="eyebrow">Bài nổi bật</p>
                <h2><?= e($featured['title']) ?></h2><p><?= e($featured['summary']) ?></p>
                <time datetime="<?= e(substr($featured['published_at'], 0, 10)) ?>"><?= e(format_date($featured['published_at'])) ?></time>
            </div>
        </a>
    <?php else: ?><p>Chưa có bài viết được xuất bản.</p><?php endif; ?>
    <?php if ($posts): ?><section class="news-more"><h2>Các bài viết khác</h2>
        <?php View::partial('news_grid', compact('posts')); ?>
    </section><?php endif; ?>
</section>
