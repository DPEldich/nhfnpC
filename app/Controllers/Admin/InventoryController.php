<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{FinanceModel, InventoryModel, ProductModel, SerialModel, SupplierModel};
use App\Services\{AdminAccess, OperationalQueues, ProductEditor, RetailStock};
use DomainException;

final class InventoryController
{
    public function index(): void
    {
        $page = AdminAccess::page('inventory');
        $tab = Request::string('tab', 'receipts');
        if (!in_array($tab, ['receipts', 'stock', 'import', 'serials'], true)) $tab = 'receipts';
        $type = Request::string('type');
        $reason = Request::string('reason');
        $status = Request::string('status');
        $stock = Request::string('stock');
        if (!in_array($stock, ['', 'low', 'out', 'in'], true)) $stock = '';
        $ptype = Request::string('ptype');
        if (!isset(ProductEditor::TYPES[$ptype])) $ptype = '';
        $q = Request::string('q');
        $pageNum = max(1, Request::int('page', 1));
        $error = Request::method() === 'POST' ? $this->handlePost($page['user']['id'], $type, $reason) : '';
        $ops = OperationalQueues::settings();
        $receipts = $tab === 'receipts'
            ? array_reverse(array_filter(RetailStock::receipts(), fn ($r) => (!$type || $r['receipt_type'] === $type) && (!$reason || $r['reason'] === $reason)))
            : [];
        $serialPaged = $tab === 'serials'
            ? SerialModel::browsePaginated($status, $q, $pageNum, 20)
            : ['rows' => [], 'page' => 1, 'per_page' => 20, 'total' => 0, 'total_pages' => 1];
        $stockPaged = $tab === 'stock'
            ? InventoryModel::sellableStockPaginated($q, $stock, $ptype, $ops['low_stock_min'], $ops['low_stock_max'], $pageNum, 25)
            : ['rows' => [], 'page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 1];

        View::render('admin/inventory', $page + compact('error', 'tab', 'type', 'reason', 'status', 'stock', 'ptype', 'q', 'receipts') + [
            'catalog' => RetailStock::catalog(),
            'skus' => array_column(ProductModel::variantsAll(), 'sku', 'id'),
            'serials' => $serialPaged['rows'], 'serialTotal' => $serialPaged['total'], 'serialPage' => $serialPaged['page'], 'serialTotalPages' => $serialPaged['total_pages'],
            'stockRows' => $stockPaged['rows'], 'stockTotal' => $stockPaged['total'], 'stockPage' => $stockPaged['page'], 'stockTotalPages' => $stockPaged['total_pages'],
            'lowStockMin' => $ops['low_stock_min'], 'lowStockMax' => $ops['low_stock_max'], 'productTypes' => ProductEditor::TYPES,
            'paid' => FinanceModel::paidEventKeys(), 'suppliers' => SupplierModel::all(),
            'pageStyles' => ['css/retail.css'], 'pageScripts' => ['js/admin/inventory.js'],
        ], 'admin');
    }

    private function handlePost(int $userId, string $type, string $reason): string
    {
        try {
            if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
            if (Request::post('action') === 'expense') {
                RetailStock::expense((int) Request::post('id'), $userId);
                $back = array_filter(['type' => $type, 'reason' => $reason, 'saved' => '1']);
                Response::redirect('admin/inventory.php?' . http_build_query($back), 303);
            }
            $token = Request::post('token');
            if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) throw new DomainException('Phiếu không hợp lệ.');
            if (empty($_SESSION['inventory_imports'][$token])) {
                RetailStock::receive($_POST, $userId);
                $_SESSION['inventory_imports'][$token] = true;
            }
            Response::redirect('admin/inventory.php?saved=1', 303);
        } catch (DomainException $e) {
            return $e->getMessage();
        }
    }
}
