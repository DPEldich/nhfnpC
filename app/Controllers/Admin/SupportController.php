<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{ChatModel, ContentModel, ProductModel, UserModel};
use App\Services\{AdminAccess, SupportDesk};
use DomainException;

final class SupportController
{
    public function index(): void
    {
        $page = AdminAccess::page('support');
        $tab = Request::string('tab', 'chat');
        $id = Request::int('id');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                SupportDesk::staff($_POST, $page['user']['id']);
                Response::redirect('admin/support.php?' . http_build_query(compact('tab', 'id')), 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $chats = ChatModel::allConversations();
        $chat = $id ? (array_column($chats, null, 'id')[$id] ?? null) : ($chats[0] ?? null);
        $messages = $chat ? SupportDesk::messages($chat['id']) : [];
        if (Request::get('poll') === '1') Response::ok(['messages' => $messages, 'version' => hash('sha256', serialize($chats))]);
        $posts = ContentModel::allPosts();
        $edit = array_column($posts, null, 'id')[Request::int('edit')] ?? null;
        $people = array_column(UserModel::all(true), null, 'id');
        View::render('admin/support', $page + compact('tab', 'id', 'error', 'chats', 'chat', 'messages', 'posts', 'edit', 'people') + [
            'version' => hash('sha256', serialize($chats)), 'products' => array_column(ProductModel::all(), 'name', 'id'),
            'reviews' => ContentModel::allReviews(), 'questions' => ContentModel::allQuestions(), 'thumbnails' => SupportDesk::thumbnails(),
            'pageStyles' => ['css/retail.css', 'css/after-sales.css'], 'pageScripts' => ['js/core/api.js', 'js/admin/support.js']], 'admin');
    }
}
