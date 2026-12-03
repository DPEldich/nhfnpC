<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ContentModel
{
    public static function publishedPosts(): array
    {
        return Database::fetchAll(
            "SELECT * FROM posts
             WHERE status = 'published' AND published_at IS NOT NULL AND published_at <= NOW()
             ORDER BY published_at DESC, id DESC"
        );
    }

    public static function allPosts(): array
    {
        return Database::fetchAll('SELECT * FROM posts ORDER BY id DESC');
    }

    public static function findPostById(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM posts WHERE id = ?', [$id]);
    }

    public static function savePost(?int $id, array $data): int
    {
        if ($id) {
            Database::execute(
                'UPDATE posts SET title = ?, slug = ?, thumbnail_url = ?, summary = ?, content = ?, status = ?, published_at = ? WHERE id = ?',
                [$data['title'], $data['slug'], $data['thumbnail_url'], $data['summary'], $data['content'], $data['status'], $data['published_at'], $id]
            );
            return $id;
        }
        Database::execute(
            'INSERT INTO posts (author_id, title, slug, thumbnail_url, summary, content, status, view_count, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)',
            [$data['author_id'], $data['title'], $data['slug'], $data['thumbnail_url'], $data['summary'], $data['content'], $data['status'], $data['published_at']]
        );
        return Database::lastInsertId();
    }

    public static function purchasedOrderItemForReview(int $userId, int $productId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        return Database::fetchOne(
            "SELECT oi.*
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             JOIN product_variants pv ON pv.id = oi.variant_id
             WHERE o.customer_id = ? AND o.order_status = 'completed' AND o.payment_status = 'paid'
               AND pv.product_id = ?
               AND NOT EXISTS (
                   SELECT 1 FROM inventory_receipts ir
                   WHERE ir.order_id = o.id AND ir.reason = 'customer_return'
               )
             ORDER BY oi.id ASC LIMIT 1",
            [$userId, $productId]
        );
    }

    public static function visibleReviewsForProduct(int $productId): array
    {
        return Database::fetchAll(
            "SELECT pr.*
             FROM product_reviews pr
             JOIN order_items oi ON oi.id = pr.order_item_id
             JOIN orders o ON o.id = oi.order_id
             WHERE pr.product_id = ?
               AND pr.status = 'visible'
               AND o.order_status = 'completed'
               AND o.payment_status = 'paid'
               AND NOT EXISTS (
                   SELECT 1 FROM inventory_receipts ir
                   WHERE ir.order_id = o.id AND ir.reason = 'customer_return'
               )
             ORDER BY pr.id ASC",
            [$productId]
        );
    }

    public static function allReviews(): array
    {
        return Database::fetchAll('SELECT * FROM product_reviews ORDER BY id DESC');
    }

    public static function upsertReview(int $productId, int $userId, int $orderItemId, int $rating, string $comment): void
    {
        $eligible = Database::fetchOne(
            "SELECT o.id AS order_id, pr.id AS review_id
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             JOIN product_variants pv ON pv.id = oi.variant_id
             LEFT JOIN product_reviews pr ON pr.order_item_id = oi.id AND pr.user_id = o.customer_id AND pr.product_id = pv.product_id
             WHERE oi.id = ? AND o.customer_id = ? AND pv.product_id = ?
               AND o.order_status = 'completed' AND o.payment_status = 'paid'
               AND NOT EXISTS (
                   SELECT 1 FROM inventory_receipts ir
                   WHERE ir.order_id = o.id AND ir.reason = 'customer_return'
               )
             FOR UPDATE",
            [$orderItemId, $userId, $productId]
        );
        if (!$eligible) {
            throw new \DomainException('Chỉ khách đã mua và thanh toán sản phẩm này mới có thể đánh giá.');
        }
        if (!empty($eligible['review_id'])) {
            Database::execute(
                'UPDATE product_reviews SET rating = ?, comment = ? WHERE id = ?',
                [$rating, $comment, (int) $eligible['review_id']]
            );
            return;
        }
        $inserted = Database::execute(
            "INSERT INTO product_reviews (product_id, user_id, order_item_id, rating, comment, status)
             SELECT pv.product_id, o.customer_id, oi.id, ?, ?, 'visible'
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             JOIN product_variants pv ON pv.id = oi.variant_id
             WHERE oi.id = ? AND o.customer_id = ? AND pv.product_id = ?
               AND o.order_status = 'completed' AND o.payment_status = 'paid'
               AND NOT EXISTS (
                   SELECT 1 FROM inventory_receipts ir
                   WHERE ir.order_id = o.id AND ir.reason = 'customer_return'
               )",
            [$rating, $comment, $orderItemId, $userId, $productId]
        );
        if ($inserted !== 1) {
            throw new \DomainException('Chỉ khách đã mua và thanh toán sản phẩm này mới có thể đánh giá.');
        }
    }

    public static function setReviewStatus(int $id, string $status): void
    {
        if ($status === 'visible') {
            $eligible = Database::fetchValue(
                "SELECT 1
                 FROM product_reviews pr
                 JOIN order_items oi ON oi.id = pr.order_item_id
                 JOIN orders o ON o.id = oi.order_id
                 WHERE pr.id = ? AND o.order_status = 'completed' AND o.payment_status = 'paid'
                   AND NOT EXISTS (
                       SELECT 1 FROM inventory_receipts ir
                       WHERE ir.order_id = o.id AND ir.reason = 'customer_return'
                   )
                 LIMIT 1",
                [$id]
            );
            if (!$eligible) {
                throw new \DomainException('Không thể hiển thị đánh giá của đơn đã hủy, trả hàng hoặc hoàn tiền.');
            }
        }
        Database::execute('UPDATE product_reviews SET status = ? WHERE id = ?', [$status, $id]);
    }

    public static function hideReviewsForOrder(int $orderId): void
    {
        Database::execute(
            "UPDATE product_reviews pr
             JOIN order_items oi ON oi.id = pr.order_item_id
             SET pr.status = 'hidden'
             WHERE oi.order_id = ?",
            [$orderId]
        );
    }

    public static function visibleQuestionsForProduct(int $productId): array
    {
        return Database::fetchAll(
            "SELECT * FROM product_questions WHERE product_id = ? AND status = 'visible' ORDER BY id ASC",
            [$productId]
        );
    }

    public static function allQuestions(): array
    {
        return Database::fetchAll('SELECT * FROM product_questions ORDER BY id ASC');
    }

    public static function addQuestion(int $productId, int $userId, string $content, ?int $parentId = null): int
    {
        Database::execute(
            "INSERT INTO product_questions (product_id, user_id, parent_id, content, status)
             VALUES (?, ?, ?, ?, 'visible')",
            [$productId, $userId, $parentId, $content]
        );
        return Database::lastInsertId();
    }

    public static function setQuestionStatus(int $id, string $status): void
    {
        Database::execute('UPDATE product_questions SET status = ? WHERE id = ?', [$status, $id]);
    }
}
