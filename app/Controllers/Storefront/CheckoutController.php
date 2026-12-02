<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Data\ProductCatalog;
use App\Services\BuyerAuth;
use App\Services\BuyerOrders;
use App\Services\ShoppingCart;
use DomainException;

final class CheckoutController
{
    public function index(): void
    {
        $buyer = BuyerAuth::requireBuyer('checkout.php');
        $cart = new ShoppingCart($buyer);
        $error = '';
        if (Request::method() === 'POST') {
            if (!Csrf::verify()) Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
            try {
                $code = ProductCatalog::readConsistently(static fn () => BuyerOrders::place($buyer, new ShoppingCart($buyer), $_POST));
                Response::redirect('invoice.php?code=' . rawurlencode($code), 303);
            } catch (DomainException $e) {
                http_response_code(422);
                $error = $e->getMessage();
                $cart = new ShoppingCart($buyer);
            }
        }
        $quote = $cart->quote();
        if (!$quote['count']) Response::redirect('cart.php');
        View::render('storefront/checkout', [
            'pageTitle' => 'Thanh toán — nhfnpC', 'buyer' => $buyer, 'quote' => $quote,
            'preview' => $cart->quote(true), 'addresses' => BuyerOrders::addresses($buyer['id']),
            'payments' => BuyerOrders::PAYMENTS, 'error' => $error, 'entered' => $_POST,
            'pageScripts' => ['storefront/checkout.js'],
        ], 'checkout');
    }
}
