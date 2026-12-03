<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, View};
use App\Services\{AdminAccess, StaffWorkspace};

final class StaffController
{
    public function index(): void
    {
        $page = AdminAccess::page('staff');
        header('Cache-Control: no-store');
        if (!in_array(Request::method(), ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            http_response_code(405);
            return;
        }
        View::render('admin/staff', $page + StaffWorkspace::summary() + [
            'pageStyles' => ['css/staff.css'],
        ], 'admin');
    }
}
