<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\MockData;
use App\Data\DemoStore;
use DomainException;

final class ProductFeedback
{
    public function __construct(private int $userId)
    {
        $_SESSION['product_reviews'] ??= MockData::rows('product_reviews');
        $_SESSION['product_questions'] ??= MockData::rows('product_questions');
    }

    private function purchasedItem(int $productId): ?array
    {
        $orders = array_column(MockData::rows('orders'), null, 'id');
        $variants = array_column(MockData::rows('product_variants'), 'product_id', 'id');
        foreach (MockData::rows('order_items') as $item) {
            $order = $orders[$item['order_id']];
            if ($order['customer_id'] === $this->userId && $order['order_status'] === 'completed'
                && $order['payment_status'] === 'paid' && $variants[$item['variant_id']] === $productId) {
                return $item;
            }
        }
        return null;
    }

    public function forProduct(int $productId): array
    {
        $visible = static fn ($row) => $row['product_id'] === $productId && $row['status'] === 'visible';
        $refundedOrders = array_column(array_filter(MockData::rows('orders'), static fn ($o) => $o['payment_status'] === 'refunded'), null, 'id');
        $refundedItems = array_column(array_filter(MockData::rows('order_items'), static fn ($i) => isset($refundedOrders[$i['order_id']])), null, 'id');
        $reviews = array_filter($_SESSION['product_reviews'], static fn ($row) => $visible($row) && !isset($refundedItems[$row['order_item_id']]));
        $questions = array_filter($_SESSION['product_questions'], $visible);
        $item = $this->purchasedItem($productId);
        $byItem = array_column($reviews, null, 'order_item_id');
        $threads = [];
        foreach ($questions as $row) {
            if ($row['parent_id'] === null) $threads[$row['id']] = $row + ['replies' => []];
        }
        foreach ($questions as $row) {
            if (isset($threads[$row['parent_id']])) $threads[$row['parent_id']]['replies'][] = $row;
        }
        return [
            'reviews' => $reviews, 'questions' => $threads, 'eligible' => $item !== null,
            'myReview' => $byItem[$item['id'] ?? 0] ?? null,
            'names' => array_column(MockData::rows('users'), 'full_name', 'id'),
        ];
    }

    public function saveReview(int $productId, mixed $rating, mixed $comment): void
    {
        $item = $this->purchasedItem($productId);
        if (!$item) throw new DomainException('Chỉ khách đã mua và thanh toán sản phẩm này mới có thể đánh giá.');
        $stars = filter_var($rating, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        if (!$stars || !is_string($comment) || mb_strlen(trim($comment)) > 2000) {
            throw new DomainException('Chọn từ 1 đến 5 sao và nhập tối đa 2.000 ký tự.');
        }
        $reviews = &$_SESSION['product_reviews'];
        $index = array_search($item['id'], array_column($reviews, 'order_item_id'), true);
        $index = $index === false ? count($reviews) : $index;
        $reviews[$index] = [
            'id' => $reviews[$index]['id'] ?? count($reviews) + 1, 'product_id' => $productId,
            'user_id' => $this->userId, 'order_item_id' => $item['id'], 'rating' => $stars,
            'comment' => trim($comment), 'status' => 'visible',
        ];
    }

    public function ask(int $productId, mixed $content): void
    {
        if (!$this->userId) throw new DomainException('Vui lòng đăng nhập để gửi câu hỏi.');
        if (!is_string($content) || trim($content) === '' || mb_strlen(trim($content)) > 2000) {
            throw new DomainException('Nhập câu hỏi từ 1 đến 2.000 ký tự.');
        }
        $_SESSION['product_questions'][] = [
            'id' => count($_SESSION['product_questions']) + 1, 'product_id' => $productId,
            'user_id' => $this->userId, 'parent_id' => null, 'content' => trim($content), 'status' => 'visible',
        ];
    }
}
