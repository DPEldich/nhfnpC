<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Services\SupportDesk;
use App\Services\BuyerAuth;

final class ChatController
{
    public function messages(): void
    {
        $id = BuyerAuth::current()['id'] ?? null;
        $guest = $_SESSION['guest_chat_key'] ??= bin2hex(random_bytes(24));
        $text = null;
        if (Request::method() === 'POST') {
            if (!Csrf::verify()) {
                Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
            }
            $text = Request::json()['message'] ?? null;
            if (!is_string($text) || trim($text) === '' || mb_strlen($text) > 1000) {
                Response::error('Nhập tin nhắn từ 1 đến 1.000 ký tự.', 422);
            }
        } elseif (Request::method() !== 'GET') {
            header('Allow: GET, POST');
            Response::error('Phương thức không hợp lệ.', 405);
        }
        Response::ok(['items' => SupportDesk::buyerChat($id,$guest,$text)]);
    }
}
