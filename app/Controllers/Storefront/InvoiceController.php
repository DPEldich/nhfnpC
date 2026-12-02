<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AdminAccess;
use App\Services\BuyerAuth;
use App\Services\BuyerOrders;

final class InvoiceController
{
    public function show(): void
    {
        $code = Request::get('code', '');
        $code = is_string($code) ? $code : '';
        $adminView = Request::get('view') === 'admin';
        if ($adminView) {
            AdminAccess::page('orders');
            $match = array_column(BuyerOrders::all(), null, 'order_code')[$code] ?? null;
            $order = $match ? BuyerOrders::details($match) : null;
        } else {
            $order = $this->buyerInvoice($code);
        }
        if (!$order) http_response_code(404);
        View::render('storefront/invoice', [
            'pageTitle' => 'Hóa đơn — nhfnpC', 'order' => $order, 'adminView' => $adminView, 'fromOrders' => $adminView && Request::get('from') === 'orders',
            'payments' => BuyerOrders::PAYMENTS + ['cash' => 'Tiền mặt tại quầy'], 'pageScripts' => ['storefront/invoice.js'],
        ], 'checkout');
    }

    private function buyerInvoice(string $code): ?array
    {
        $buyer = BuyerAuth::requireBuyer($code === '' ? 'invoice.php' : 'invoice.php?code=' . rawurlencode($code));
        if ($code === '') {
            $latest = BuyerOrders::history($buyer['id'])[0] ?? null;
            if ($latest) Response::redirect('invoice.php?code=' . rawurlencode($latest['order_code']));
        }
        return BuyerOrders::invoice($buyer['id'], $code);
    }
}
