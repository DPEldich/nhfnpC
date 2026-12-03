<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{InventoryModel, WarrantyModel};
use App\Services\{AdminAccess, WarrantyDesk};
use DomainException;

final class WarrantyAdminController
{
    public function index(): void
    {
        $page = AdminAccess::page('warranty');
        $id = Request::int('id');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                if (Request::post('action') === 'intake') $id = WarrantyDesk::intake($_POST, $page['user']['id']);
                else WarrantyDesk::advance($_POST, $page['user'], false);
                Response::redirect('admin/warranty.php?id=' . $id, 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $status = Request::string('status');
        $q = strtoupper(Request::string('q'));
        $receipt = strtoupper(Request::string('receipt'));
        $pageNum = max(1, Request::int('page', 1));
        $paged = WarrantyModel::browseForStaffPaginated($status !== '' ? $status : null, $q, $pageNum, 25);
        $selectedClaim = $id > 0 ? WarrantyModel::findForStaffById($id, $status !== '' ? $status : null) : null;
        $intakeLines = $receipt !== '' ? InventoryModel::eligibleSaleLinesByReceiptCode($receipt) : null;
        View::render('admin/warranty', $page + WarrantyDesk::details($paged['rows'], $id, true, $selectedClaim, $intakeLines) + compact('status', 'q', 'receipt', 'error') + [
            'currentPage' => $paged['page'], 'totalPages' => $paged['total_pages'],
            'pageStyles' => ['css/retail.css', 'css/after-sales.css'], 'pageScripts' => ['js/admin/warranty.js'],
        ], 'admin');
    }
}
