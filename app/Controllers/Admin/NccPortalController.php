<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\WarrantyModel;
use App\Services\{AdminAccess, WarrantyDesk};
use DomainException;

final class NccPortalController
{
    public function index(): void
    {
        $page = AdminAccess::page('ncc-portal');
        $partners = WarrantyDesk::partners($page['user']);
        $partner = $partners[Request::int('partner', array_key_first($partners) ?? 0)] ?? null;
        $profile = Request::get('tab') === 'profile';
        $id = Request::int('id');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                WarrantyDesk::advance($_POST, $page['user'], true);
                Response::redirect('admin/ncc-portal.php?id=' . $id, 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        $q = strtoupper(Request::string('q'));
        $pageNum = max(1, Request::int('page', 1));
        $paged = $partner
            ? WarrantyModel::browseForSupplierPaginated((int) $partner['id'], $q, $pageNum, 25)
            : ['rows' => [], 'page' => 1, 'total_pages' => 1];
        $selectedClaim = ($partner && $id > 0) ? WarrantyModel::findForSupplierById($id, (int) $partner['id']) : null;
        $statusCounts = $partner ? WarrantyModel::supplierStatusCounts((int) $partner['id']) : [];
        View::render('admin/ncc_portal', $page + WarrantyDesk::details($paged['rows'], $id, false, $selectedClaim) + compact('partner', 'partners', 'profile', 'error', 'q', 'statusCounts') + [
            'currentPage' => $paged['page'], 'totalPages' => $paged['total_pages'],
            'pageStyles' => ['css/retail.css', 'css/after-sales.css'],
        ], 'ncc');
    }
}
