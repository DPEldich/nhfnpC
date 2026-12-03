<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\StorefrontContext;
use App\Services\BuyerAuth;
use App\Services\ShoppingCart;
use DomainException;

final class CartController
{
    public function index(): void
    {
        $post = Request::method() === 'POST';
        if ($post && !Csrf::verify()) Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
        $action = Request::post('action');
        $sku = Request::post('sku');
        $qty = $action === 'add' ? max(1, Request::int('qty', 1, 'post')) : 1;
        if ($post && $action === 'add' && is_string($sku) && !BuyerAuth::current()) $_SESSION['pending_add'] = ['sku' => $sku, 'qty' => $qty];
        $buyer = BuyerAuth::requireBuyer('cart.php');
        $cart = new ShoppingCart($buyer, !($post && $action === 'add'));
        $error = $_SESSION['cart_notice'] ?? '';
        unset($_SESSION['cart_notice']);
        if ($post) {
            try {
                if ($action === 'coupon') $cart->voucher(is_string(Request::post('coupon')) ? Request::post('coupon') : '');
                else $cart->change(is_string($action) ? $action : '', is_string($sku) ? $sku : '', $qty);
            } catch (DomainException $e) {
                if (Request::isAjax()) Response::error($e->getMessage(), 422);
                $error = $e->getMessage();
            }
            if (!$error && !Request::isAjax()) Response::redirect('cart.php', 303);
        }
        $quote = $cart->quote();
        if (Request::isAjax()) {
            Response::ok(['html' => View::fragment('cart_contents', compact('quote', 'buyer')), 'count' => $quote['count']]);
        }
        View::render('storefront/cart', [
            'pageTitle' => 'Giỏ hàng — nhfnpC', 'quote' => $quote, 'buyer' => $buyer, 'error' => $error,
            'pageStyles' => ['css/purchase.css'], 'pageScripts' => ['storefront/cart.js'],
        ] + StorefrontContext::data());
    }
}
