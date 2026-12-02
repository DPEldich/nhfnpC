<section class="detail-section" id="reviews"><h2>Đánh giá đã mua</h2>
    <div class="feedback-grid"><div>
        <?php if (!$reviews): ?><p class="muted">Chưa có đánh giá cho sản phẩm này.</p><?php endif; ?>
        <?php foreach ($reviews as $review): ?><article class="feedback-entry">
            <strong><?= e($names[$review['user_id']]) ?></strong><span class="buyer-label">Đã mua hàng</span>
            <p class="stars" aria-label="<?= e($review['rating']) ?> trên 5 sao"><?= e(str_repeat('★', $review['rating']) . str_repeat('☆', 5 - $review['rating'])) ?></p>
            <p><?= e($review['comment']) ?></p>
        </article><?php endforeach; ?>
    </div><div class="feedback-box">
        <?php if ($eligible): ?>
            <form method="post" action="<?= e(url($path . '#reviews')) ?>">
                <?= csrf_field() ?><input type="hidden" name="kind" value="review">
                <h3><?= $myReview ? 'Đánh giá của bạn' : 'Viết đánh giá' ?></h3>
                <label>Số sao<select class="form-select" name="rating" required>
                    <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= e($i) ?>" <?= ($myReview['rating'] ?? 5) === $i ? 'selected' : '' ?>><?= e($i) ?> sao</option><?php endfor; ?>
                </select></label>
                <label>Nhận xét<textarea class="form-control" maxlength="2000" rows="3" name="comment"><?= e($myReview['comment'] ?? '') ?></textarea></label>
                <button class="btn-apple"><?= $myReview ? 'Cập nhật đánh giá' : 'Gửi đánh giá' ?></button>
            </form>
        <?php else: ?><h3>Viết đánh giá</h3><p>Bạn có thể đánh giá sản phẩm sau khi đơn mua đã hoàn tất và thanh toán.</p><?php endif; ?>
    </div></div>
</section>
<section class="detail-section" id="questions"><h2>Hỏi đáp tư vấn</h2>
    <div class="feedback-grid"><div>
        <?php if (!$questions): ?><p class="muted">Chưa có câu hỏi về sản phẩm này.</p><?php endif; ?>
        <?php foreach ($questions as $question): ?><article class="feedback-entry">
            <strong><?= e($names[$question['user_id']]) ?></strong><p><?= e($question['content']) ?></p>
            <?php foreach ($question['replies'] as $reply): ?><div class="reply">
                <strong><?= e($names[$reply['user_id']]) ?></strong><p><?= e($reply['content']) ?></p>
            </div><?php endforeach; ?>
        </article><?php endforeach; ?>
    </div><?php if (!$customer): ?><div class="feedback-box">
        <a class="btn-apple" href="<?= e(url('auth.php?next=' . rawurlencode($path . '#questions'))) ?>">Đăng nhập để hỏi sản phẩm</a>
    </div><?php else: ?><form class="feedback-box" method="post" action="<?= e(url($path . '#questions')) ?>">
        <?= csrf_field() ?><input type="hidden" name="kind" value="question">
        <label>Câu hỏi của bạn<textarea class="form-control" rows="3" name="content" maxlength="2000" required></textarea></label>
        <button class="btn-apple">Gửi câu hỏi</button>
    </form><?php endif; ?></div>
</section>
