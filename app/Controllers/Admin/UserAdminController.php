<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{SupplierModel, UserModel};
use App\Services\{AdminAccess, UserManagement};
use DomainException;

final class UserAdminController
{
    public function index(): void
    {
        $page = AdminAccess::page('users');
        $tab = Request::get('tab') === 'suppliers' ? 'suppliers' : 'accounts';
        if (Request::method() === 'POST') $this->submit($page['user']['id']);
        $roles = UserManagement::roles();
        $partners = SupplierModel::all();
        $all = UserModel::all(true);
        $names = array_column($all, 'email', 'id');
        $linked = array_column($partners, 'id', 'user_id');
        $available = array_filter($all, static fn ($u) => $roles[$u['role_id']]['code'] === 'NCC' && empty($u['deleted_at'])
            && $u['status'] === 'active' && !isset($linked[$u['id']]));
        $role = is_string(Request::get('role')) ? Request::get('role') : '';
        $status = is_string(Request::get('status')) ? Request::get('status') : '';
        $accounts = [];
        foreach ($all as $u) {
            $r = $roles[$u['role_id']];
            $state = !empty($u['deleted_at']) ? 'deleted' : $u['status'];
            if (($role && $role !== $r['code']) || ($status && $status !== $state) || (!$status && $state === 'deleted')) continue;
            $actions = array_filter(['edit', $state === 'blocked' ? 'unblock' : 'block', 'delete'], static fn ($a) =>
                $state !== 'deleted' && UserManagement::allowed($page['user']['role'], $a, $r));
            $accounts[] = array_intersect_key($u, array_flip(['id','role_id','full_name','email','phone','blocked_reason','deleted_at','revision']))
                + compact('state', 'actions') + ['role' => $r];
        }
        $notice = $_SESSION['user_notice'] ?? '';
        unset($_SESSION['user_notice']);
        View::render('admin/users', $page + compact('roles','accounts','partners','available','names','role','status','tab','notice') + [
            'canCreate' => $page['user']['role'] === 'ADMIN', 'pageStyles' => ['css/admin-products.css', 'css/admin-operations.css'],
            'pageScripts' => ['js/core/api.js', 'js/admin/users.js'],
        ], 'admin');
    }

    private function submit(int $actor): never
    {
        if (!Csrf::verify()) Response::error('Phiên làm việc đã hết hạn. Hãy tải lại trang.', 403);
        $form = array_filter($_POST, 'is_string');
        try {
            UserManagement::apply($actor, $form['action'] ?? '', $form);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
        $_SESSION['user_notice'] = $form['action'] === 'supplier' ? 'Đã thêm đối tác nhà cung cấp.' : 'Đã cập nhật tài khoản.';
        Response::ok();
    }
}
