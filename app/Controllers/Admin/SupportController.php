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
        if (!in_array($tab, ['chat', 'news', 'feedback'], true)) $tab = 'chat';
        $rawFilter = Request::string('filter', Request::string('filter', '', 'post'));
        $filter = ($tab === 'chat' && $rawFilter === 'unassigned') ? 'unassigned' : '';
        $id = Request::int('id');
        if ($id <= 0 && Request::method() === 'POST') $id = Request::int('id', 0, 'post');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                SupportDesk::staff($_POST, $page['user']['id']);
                $redirect = ['tab' => $tab];
                if ($filter !== '') $redirect['filter'] = $filter;
                if ($id > 0) $redirect['id'] = $id;
                Response::redirect('admin/support.php?' . http_build_query($redirect), 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $chats = ChatModel::allConversations($filter !== '' ? $filter : null);
        $chat = $id > 0 ? (array_column($chats, null, 'id')[$id] ?? ChatModel::findConversation($id)) : ($chats[0] ?? null);
        $messages = $chat ? SupportDesk::messages((int) $chat['id']) : [];
        $version = hash('sha256', serialize([
            'chats' => $chats,
            'selected' => $chat ? [(int) $chat['id'], $chat['status'], $chat['assigned_staff_id']] : null,
        ]));
        if (Request::get('poll') === '1') Response::ok(['messages' => $messages, 'version' => $version]);
        $posts = ContentModel::allPosts();
        $edit = array_column($posts, null, 'id')[Request::int('edit')] ?? null;
        $people = array_column(UserModel::all(true), null, 'id');
        View::render('admin/support', $page + compact('tab', 'filter', 'id', 'error', 'chats', 'chat', 'messages', 'posts', 'edit', 'people', 'version') + [
            'chatTotalCount' => ChatModel::countAll(),
            'chatUnassignedCount' => ChatModel::countOpenUnassigned(),
            'products' => array_column(ProductModel::all(), 'name', 'id'),
            'reviews' => ContentModel::allReviews(), 'questions' => ContentModel::allQuestions(), 'thumbnails' => SupportDesk::thumbnails(),
            'pageStyles' => ['css/retail.css', 'css/after-sales.css'], 'pageScripts' => ['js/core/api.js', 'js/admin/support.js']], 'admin');
    }
}
