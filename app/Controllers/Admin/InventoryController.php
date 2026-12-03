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
        $tab = Request::string('tab', 'receipts');
        if (!in_array($tab, ['receipts', 'import', 'serials'], true)) $tab = 'receipts';
        $type = Request::string('type');
        $reason = Request::string('reason');
        $status = Request::string('status');
        $q = Request::string('q');
        $pageNum = max(1, Request::int('page', 1));
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                if (Request::post('action') === 'expense') {
                    RetailStock::expense((int) Request::post('id'), $page['user']['id']);
                    $back = array_filter(['type' => $type, 'reason' => $reason, 'saved' => '1']);
                    Response::redirect('admin/inventory.php?' . http_build_query($back), 303);
                } else {
                    $token = Request::post('token');
                    if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) throw new DomainException('Phiếu không hợp lệ.');
                    if (empty($_SESSION['inventory_imports'][$token])) {
                        RetailStock::receive($_POST, $page['user']['id']);
                        $_SESSION['inventory_imports'][$token] = true;
                    }
                    Response::redirect('admin/inventory.php?saved=1', 303);
                }
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $catalog = RetailStock::catalog();
        $skus = array_column(ProductModel::variantsAll(), 'sku', 'id');
        $receipts = $tab === 'receipts'
            ? array_reverse(array_filter(RetailStock::receipts(), fn ($r) => (!$type || $r['receipt_type'] === $type) && (!$reason || $r['reason'] === $reason)))
            : [];
        $serialPaged = $tab === 'serials'
            ? SerialModel::browsePaginated($status, $q, $pageNum, 20)
            : ['rows' => [], 'page' => 1, 'per_page' => 20, 'total' => 0, 'total_pages' => 1];
        $serials = $serialPaged['rows'];
        View::render('admin/inventory', $page + compact('error', 'tab', 'catalog', 'skus', 'type', 'reason', 'status', 'q', 'receipts', 'serials') + [
            'serialTotal' => $serialPaged['total'],
            'serialPage' => $serialPaged['page'],
            'serialTotalPages' => $serialPaged['total_pages'],
            'paid' => FinanceModel::paidEventKeys(), 'suppliers' => SupplierModel::all(),
            'pageStyles' => ['css/retail.css'], 'pageScripts' => ['js/admin/inventory.js']], 'admin');
    }
}
