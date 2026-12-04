<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Csrf, Request, Response, View};
use App\Services\{BuyerAuth, PcBuilds, ShoppingCart, StorefrontContext};
use DomainException;

final class BuildPcController
{
    public function index(): void
    {
        if (Request::method() === 'POST') $this->submit();
        $buyer = BuyerAuth::current();
        View::render('storefront/build_pc', [
            'pageTitle' => 'Build PC Studio — nhfnpC', 'slots' => PcBuilds::SLOTS,
            'studio' => ['parts' => PcBuilds::catalog(), 'multiple' => PcBuilds::MULTIPLE,
                'saved' => $buyer ? PcBuilds::saved($buyer['id']) : [],
                'owner' => $buyer['id'] ?? null, 'login' => url('auth.php?next=build-pc.php'),
                'cart' => url('cart.php'), 'quote' => url('build-quote.php')],
            'pageStyles' => ['css/account-build.css'], 'pageScripts' => ['storefront/build-compat.js', 'storefront/build-pc.js'],
        ] + StorefrontContext::data());
    }

    private function submit(): never
    {
        if (!Csrf::verify()) Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
        $buyer = BuyerAuth::requireBuyer('build-pc.php');
        $data = Request::json();
        try {
            switch ($data['action'] ?? '') {
                case 'save': case 'delete':
                    Response::ok(PcBuilds::persist($buyer['id'], $data, $data['action'] === 'delete'));
                case 'cart':
                    $catalog = PcBuilds::catalog();
                    $items = PcBuilds::items($data['items'] ?? null, $catalog);
                    $lines = [];
                    foreach ($items as $id => $quantity) $lines[$catalog[$id]['sku']] = $quantity;
                    (new ShoppingCart($buyer))->addItems($lines);
                    Response::ok(['redirect' => url('cart.php')]);
                default:
                    throw new DomainException('Thao tác không hợp lệ.');
            }
        } catch (DomainException $error) {
            Response::error($error->getMessage(), 422);
        }
    }
}
