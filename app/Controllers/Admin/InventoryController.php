<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{FinanceModel, ProductModel, SerialModel, SupplierModel};
use App\Services\{AdminAccess, RetailStock};
use DomainException;

final class InventoryController
{
    public function index(): void
    {
        $page = AdminAccess::page('inventory');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                if (Request::post('action') === 'expense') {
                    RetailStock::expense((int) Request::post('id'), $page['user']['id']);
                } else {
                    $token = Request::post('token');
                    if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) throw new DomainException('Phiếu không hợp lệ.');
                    if (empty($_SESSION['inventory_imports'][$token])) {
                        RetailStock::receive($_POST, $page['user']['id']);
                        $_SESSION['inventory_imports'][$token] = true;
                    }
                }
                Response::redirect('admin/inventory.php?saved=1', 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $tab = Request::get('tab', 'receipts');
        $type = Request::get('type', ''); $reason = Request::get('reason', ''); $status = Request::get('status', ''); $q = (string) Request::get('q', '');
        $catalog = RetailStock::catalog();
        $skus = array_column(ProductModel::variantsAll(), 'sku', 'id');
        $receipts = array_reverse(array_filter(RetailStock::receipts(), fn ($r) => (!$type || $r['receipt_type'] === $type) && (!$reason || $r['reason'] === $reason)));
        $serials = array_filter(SerialModel::all(), fn ($s) => (!$status || $s['status'] === $status) && stripos($s['serial_code'] . ' ' . ($skus[$s['variant_id']] ?? ''), $q) !== false);
        View::render('admin/inventory', $page + compact('error', 'tab', 'catalog', 'skus', 'type', 'reason', 'status', 'q', 'receipts', 'serials') + [
            'paid' => FinanceModel::paidEventKeys(), 'suppliers' => SupplierModel::all(),
            'pageStyles' => ['css/retail.css'], 'pageScripts' => ['js/admin/inventory.js']], 'admin');
    }
}
