<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\OrderModel;
use App\Services\AdminAccess;
use App\Services\BuyerAuth;
use App\Services\BuyerOrders;
use App\Services\PcUpgradeService;
use App\Services\ShoppingCart;

final class InvoiceController
{
    public function show(): void
    {
        $code = Request::get('code', '');
        $code = is_string($code) ? $code : '';
        $adminView = Request::get('view') === 'admin';
        if ($adminView) {
            AdminAccess::page('orders');
            $match = $code !== '' ? OrderModel::findByCode($code) : null;
            $order = $match ? BuyerOrders::details($match) : null;
        } else {
            $order = $this->buyerInvoice($code);
        }
        if (!$order) http_response_code(404);
        View::render('storefront/invoice', [
            'pageTitle' => 'Hóa đơn — nhfnpC', 'order' => $order, 'adminView' => $adminView, 'fromOrders' => $adminView && Request::get('from') === 'orders',
            'upgradeMachines' => (!$adminView && $order) ? PcUpgradeService::eligibleMachinesForOrder($order, (int) ($order['customer_id'] ?? 0)) : [],
            'bagCount' => $adminView ? 0 : ShoppingCart::count(BuyerAuth::current()),
            'payments' => BuyerOrders::PAYMENTS + ['cash' => 'Tiền mặt tại quầy', 'card' => 'Thẻ tại quầy'], 'pageScripts' => ['storefront/invoice.js'],
        ], 'checkout');
    }

    private function buyerInvoice(string $code): ?array
    {
        $buyer = BuyerAuth::requireBuyer($code === '' ? 'invoice.php' : 'invoice.php?code=' . rawurlencode($code));
        if ($code === '') {
            $latestCode = OrderModel::latestCodeByCustomer($buyer['id']);
            if ($latestCode) Response::redirect('invoice.php?code=' . rawurlencode($latestCode));
        }
        return BuyerOrders::invoice($buyer['id'], $code);
    }
}
