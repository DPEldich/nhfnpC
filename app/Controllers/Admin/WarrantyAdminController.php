<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{InventoryModel, WarrantyModel};
use App\Services\{AdminAccess, OperationalQueues, WarrantyDesk};
use DomainException;

final class WarrantyAdminController
{
    public function index(): void
    {
        $page = AdminAccess::page('warranty');
        $id = Request::int('id');
        $status = Request::string('status');
        $q = strtoupper(Request::string('q'));
        $receipt = strtoupper(Request::string('receipt'));
        $stale = in_array(Request::string('stale'), ['1', 'true', 'on'], true);
        $pageNum = max(1, Request::int('page', 1));
        $staleDays = OperationalQueues::settings()['stale_warranty_days'];
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                if (Request::post('action') === 'intake') $id = WarrantyDesk::intake($_POST, $page['user']['id']);
                else WarrantyDesk::advance($_POST, $page['user'], false);
                $redirectParams = array_filter([
                    'status' => $status,
                    'q' => $q,
                    'receipt' => $receipt,
                    'stale' => $stale ? '1' : null,
                    'page' => $pageNum > 1 ? $pageNum : null,
                    'id' => $id > 0 ? $id : null,
                ], static fn ($v) => $v !== null && $v !== '');
                Response::redirect('admin/warranty.php' . ($redirectParams ? '?' . http_build_query($redirectParams) : ''), 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $paged = WarrantyModel::browseForStaffPaginated($status !== '' ? $status : null, $q, $pageNum, 25, $stale, $staleDays);
        $selectedClaim = $id > 0 ? WarrantyModel::findForStaffById($id) : null;
        $intakeLines = $receipt !== '' ? InventoryModel::eligibleSaleLinesByReceiptCode($receipt) : null;
        View::render('admin/warranty', $page + WarrantyDesk::details($paged['rows'], $id, true, $selectedClaim, $intakeLines) + compact('status', 'q', 'receipt', 'stale', 'staleDays', 'error') + [
            'currentPage' => $paged['page'], 'totalPages' => $paged['total_pages'],
            'pageStyles' => ['css/retail.css', 'css/after-sales.css'], 'pageScripts' => ['js/admin/warranty.js'],
        ], 'admin');
    }
}
