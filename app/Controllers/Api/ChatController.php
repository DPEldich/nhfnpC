<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Data\MockData;
use App\Services\BuyerAuth;

final class ChatController
{
    public function messages(): void
    {
        $id = BuyerAuth::current()['id'] ?? null;
        $key = $id ?? 'guest';
        $demo = array_column(MockData::rows('chat_conversations'), 'id', 'customer_id');
        $conversation = $id ? ($demo[$id] ?? null) : null;
        $_SESSION['buyer_chats'][$key] ??= array_values(array_filter(MockData::rows('chat_messages'),
            static fn ($row) => $row['conversation_id'] === $conversation));
        $messages = &$_SESSION['buyer_chats'][$key];
        if (Request::method() === 'POST') {
            if (!Csrf::verify()) {
                Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
            }
            $text = Request::json()['message'] ?? null;
            if (!is_string($text) || trim($text) === '' || mb_strlen($text) > 1000) {
                Response::error('Nhập tin nhắn từ 1 đến 1.000 ký tự.', 422);
            }
            $messages[] = [
                'id' => count($messages) + 1, 'conversation_id' => $conversation,
                'sender_id' => $id, 'sender_type' => 'customer', 'message' => trim($text),
                'created_at' => date('Y-m-d H:i:s'), 'is_read' => 0,
            ];
        } elseif (Request::method() !== 'GET') {
            header('Allow: GET, POST');
            Response::error('Phương thức không hợp lệ.', 405);
        }
        Response::ok(['items' => $messages]);
    }
}
