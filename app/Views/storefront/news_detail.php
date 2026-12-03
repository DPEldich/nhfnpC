<?php use App\Core\View; ?>
<div class="shell newsroom">
    <div class="news-reading-col">
        <a class="back-news" href="<?= e(url('news.php')) ?>">‹ Tin công nghệ</a>
        <?php if (!$post): ?>
            <h1>Không tìm thấy bài viết</h1><p>Bài viết này chưa được xuất bản hoặc đã được gỡ.</p>
        <?php else: ?>
            <article class="news-story">
                <header><time datetime="<?= e(substr($post['published_at'], 0, 10)) ?>"><?= e(format_date($post['published_at'])) ?></time>
                    <h1><?= e($post['title']) ?></h1><p class="story-lead"><?= e($post['summary']) ?></p>
                    <?php if ($author): ?><p class="story-byline">Tác giả · <?= e($author) ?></p><?php endif; ?>
                </header>
                <div class="news-art"><img src="<?= e(asset($post['thumbnail_url'])) ?>" alt="<?= e($post['title']) ?>"<?= is_opaque_image($post['thumbnail_url']) ? ' data-opaque="1"' : '' ?>></div>
                <?php foreach ($paragraphs as $paragraph): ?><p><?= e($paragraph) ?></p><?php endforeach; ?>
            </article>
            <?php if ($related): ?><section class="news-more"><h2>Bài viết liên quan</h2>
                <?php View::partial('news_grid', ['posts' => $related]); ?>
            </section><?php endif; ?>
        <?php endif; ?>
    </div>
</div>
