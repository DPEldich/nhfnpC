<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Csrf, Request, Response, View};
use App\Services\{BuyerAuth, BuyerOrders, OrderReorder, StorefrontContext};

final class ReorderController
{
    public function index(): void
    {
        $code = $this->resolveCode();
        $next = preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $code) === 1
            ? 'reorder.php?code=' . $code
            : 'account.php';
        $buyer = BuyerAuth::requireBuyer($next);
        $isPost = Request::method() === 'POST';
        if ($isPost && !Csrf::verify()) {
            Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
        }

        $order = BuyerOrders::ownOrder((int) $buyer['id'], $code);
        if (!$order) {
            $this->renderNotFound();
            return;
        }

        $state = $isPost
            ? $this->handlePost($buyer, $order)
            : $this->initialState($buyer, $order);

        View::render('storefront/reorder', $state + [
            'pageTitle' => 'Mua lại ' . $order['order_code'] . ' — nhfnpC',
            'pageStyles' => ['css/reorder.css'],
            'pageScripts' => ['storefront/reorder.js'],
        ] + StorefrontContext::data());
    }

    private function handlePost(array $buyer, array $order): array
    {
        $result = OrderReorder::confirm($buyer, $order, $_POST);
        if (!empty($result['ok'])) {
            Response::redirect('cart.php', 303);
        }

        http_response_code(422);
        return [
            'preview' => $result['preview'],
            'stale' => (bool) ($result['stale'] ?? false),
            'staleReasons' => $result['stale_reasons'] ?? [],
            'errors' => $result['errors'] ?? [],
            'retainedChecked' => $result['retained_checked'] ?? [],
            'retainedQtys' => $result['retained_qtys'] ?? [],
        ];
    }

    private function initialState(array $buyer, array $order): array
    {
        return [
            'preview' => OrderReorder::preview($buyer, $order),
            'stale' => false,
            'staleReasons' => [],
            'errors' => [],
            'retainedChecked' => [],
            'retainedQtys' => [],
        ];
    }

    private function renderNotFound(): void
    {
        http_response_code(404);
        View::render('storefront/reorder', [
            'pageTitle' => 'Không tìm thấy đơn hàng — nhfnpC',
            'preview' => null,
            'stale' => false,
            'staleReasons' => [],
            'errors' => [],
            'retainedChecked' => [],
            'retainedQtys' => [],
            'pageStyles' => ['css/reorder.css'],
            'pageScripts' => [],
        ] + StorefrontContext::data());
    }

    private function resolveCode(): string
    {
        $get = Request::get('code');
        $post = Request::method() === 'POST' ? Request::post('code') : null;
        if (is_string($get) && trim($get) !== '') {
            if (is_string($post) && trim($post) !== '' && trim($post) !== trim($get)) {
                return '';
            }
            return trim($get);
        }
        return is_string($post) ? trim($post) : '';
    }
}
