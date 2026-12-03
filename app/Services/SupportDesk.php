<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{ChatModel, ContentModel};
use DomainException;

final class SupportDesk
{
    public static function value(mixed $v, int $max): string
    {
        if (!is_string($v) || trim($v) === '' || mb_strlen(trim($v)) > $max) {
            throw new DomainException('Nội dung cần từ 1 đến ' . $max . ' ký tự.');
        }
        return trim($v);
    }

    public static function buyerChat(?int $buyer, string $guest, ?string $text): array
    {
        if ($text !== null) {
            $clean = self::value($text, 1000);
            $convId = Database::transaction(static function () use ($buyer, $guest, $clean): int {
                $conv = ChatModel::findLatestForOwner($buyer, $guest, true);
                $id = $conv ? (int) $conv['id'] : ChatModel::createConversation($buyer, $guest);
                ChatModel::findConversation($id, true);
                ChatModel::addMessage($id, $buyer, 'customer', $clean);
                return $id;
            }, 'READ COMMITTED');
            return ChatModel::messages($convId);
        }
        $conv = ChatModel::findLatestForOwner($buyer, $guest, false);
        return $conv ? ChatModel::messages((int) $conv['id']) : [];
    }

    public static function attachGuest(string $token, int $buyer): void
    {
        Database::transaction(static function () use ($token, $buyer): void {
            ChatModel::attachGuestToCustomer($token, $buyer);
        }, 'READ COMMITTED');
    }

    public static function messages(int $id): array
    {
        return ChatModel::messages($id);
    }

    public static function staff(array $f, int $actor): void
    {
        Database::transaction(static function () use ($f, $actor): void {
            $op = (string) ($f['action'] ?? '');
            $id = (int) ($f['id'] ?? 0);
            if ($op === 'post') {
                self::savePost($f, $actor, $id ?: null);
                return;
            }
            if (in_array($op, ['reply', 'moderate'], true)) {
                $isReview = ($f['type'] ?? '') === 'review';
                if ($op === 'moderate') {
                    $status = (string) ($f['status'] ?? '');
                    if (!in_array($status, ['visible', 'hidden'], true)) {
                        throw new DomainException('Trạng thái không hợp lệ.');
                    }
                    if ($isReview) ContentModel::setReviewStatus($id, $status);
                    else ContentModel::setQuestionStatus($id, $status);
                } else {
                    if ($isReview) throw new DomainException('Chọn câu hỏi gốc.');
                    $q = Database::fetchOne('SELECT id, product_id, parent_id FROM product_questions WHERE id = ?', [$id]);
                    if (!$q || $q['parent_id'] !== null) throw new DomainException('Chọn câu hỏi gốc.');
                    ContentModel::addQuestion((int) $q['product_id'], $actor, self::value($f['text'] ?? '', 2000), $id);
                }
                return;
            }

            $c = ChatModel::findConversation($id, true);
            if (!$c) throw new DomainException('Không tìm thấy hội thoại.');
            if ($c['status'] !== 'open') throw new DomainException('Hội thoại đã đóng.');
            if ($op === 'assign') {
                if (!ChatModel::assignAtomic($id, $actor)) {
                    throw new DomainException('Hội thoại đã có nhân viên khác tiếp nhận.');
                }
                return;
            }
            if ((int) ($c['assigned_staff_id'] ?? 0) !== $actor) {
                throw new DomainException('Chỉ nhân viên đang phụ trách mới được xử lý.');
            }
            if ($op === 'send') {
                ChatModel::addMessage($id, $actor, 'staff', self::value($f['text'] ?? '', 1000));
            } elseif ($op === 'close') {
                ChatModel::closeConversation($id);
            } else {
                throw new DomainException('Thao tác không hợp lệ.');
            }
        }, 'READ COMMITTED');
    }

    public static function thumbnails(): array
    {
        return array_map(
            static fn ($p) => substr($p, strlen(APP_ROOT) + 1),
            glob(APP_ROOT . '/assets/images/{products,extra}/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: []
        );
    }

    private static function savePost(array $f, int $actor, ?int $id): void
    {
        $old = $id ? ContentModel::findPostById($id) : null;
        if ($id && !$old) throw new DomainException('Không tìm thấy bài viết.');
        $status = (string) ($f['status'] ?? '');
        if (!in_array($status, ['draft', 'published', 'hidden'], true)
            || !in_array($f['thumbnail'] ?? '', self::thumbnails(), true)) {
            throw new DomainException('Chọn trạng thái và ảnh bìa hợp lệ.');
        }
        $slug = self::value($f['slug'] ?? '', 180);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new DomainException('Đường dẫn chỉ gồm chữ thường, số và dấu gạch nối.');
        }
        $dup = $id
            ? Database::fetchValue('SELECT 1 FROM posts WHERE slug = ? AND id <> ? LIMIT 1', [$slug, $id])
            : Database::fetchValue('SELECT 1 FROM posts WHERE slug = ? LIMIT 1', [$slug]);
        if ($dup) throw new DomainException('Đường dẫn đã được sử dụng.');
        $content = self::value($f['content'] ?? '', 60000);
        ContentModel::savePost($id, [
            'author_id' => $old ? (int) $old['author_id'] : $actor,
            'title' => self::value($f['title'] ?? '', 200),
            'slug' => $slug,
            'thumbnail_url' => (string) $f['thumbnail'],
            'summary' => self::value($f['summary'] ?? '', 500),
            'content' => '<p>' . implode('</p><p>', array_map('e', preg_split('/\R+/u', $content))) . '</p>',
            'status' => $status,
            'published_at' => $status === 'published' ? ($old['published_at'] ?? date('Y-m-d H:i:s')) : null,
        ]);
    }
}
