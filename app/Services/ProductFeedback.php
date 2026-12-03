<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{ContentModel, UserModel};
use DomainException;

final class ProductFeedback
{
    public function __construct(private int $userId)
    {
    }

    public function forProduct(int $productId): array
    {
        $reviews = ContentModel::visibleReviewsForProduct($productId);
        $questions = ContentModel::visibleQuestionsForProduct($productId);
        $item = ContentModel::purchasedOrderItemForReview($this->userId, $productId);
        $byItem = array_column($reviews, null, 'order_item_id');
        $threads = [];
        foreach ($questions as $row) {
            if ($row['parent_id'] === null) $threads[$row['id']] = $row + ['replies' => []];
        }
        foreach ($questions as $row) {
            if (isset($threads[$row['parent_id']])) $threads[$row['parent_id']]['replies'][] = $row;
        }
        return [
            'reviews' => $reviews,
            'questions' => $threads,
            'eligible' => $item !== null,
            'myReview' => $item ? ($byItem[$item['id']] ?? null) : null,
            'names' => UserModel::namesMap(),
        ];
    }

    public function saveReview(int $productId, mixed $rating, mixed $comment): void
    {
        $item = ContentModel::purchasedOrderItemForReview($this->userId, $productId);
        if (!$item) throw new DomainException('Chỉ khách đã mua và thanh toán sản phẩm này mới có thể đánh giá.');
        $stars = filter_var($rating, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        if (!$stars || !is_string($comment) || mb_strlen(trim($comment)) > 2000) {
            throw new DomainException('Chọn từ 1 đến 5 sao và nhập tối đa 2.000 ký tự.');
        }
        Database::transaction(function () use ($productId, $item, $stars, $comment): void {
            ContentModel::upsertReview($productId, $this->userId, (int) $item['id'], (int) $stars, trim($comment));
        });
    }

    public function ask(int $productId, mixed $content): void
    {
        if (!$this->userId) throw new DomainException('Vui lòng đăng nhập để gửi câu hỏi.');
        if (!is_string($content) || trim($content) === '' || mb_strlen(trim($content)) > 2000) {
            throw new DomainException('Nhập câu hỏi từ 1 đến 2.000 ký tự.');
        }
        ContentModel::addQuestion($productId, $this->userId, trim($content), null);
    }
}
