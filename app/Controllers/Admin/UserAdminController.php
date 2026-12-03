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
        $rawTab = Request::get('tab');
        $tab = in_array($rawTab, ['accounts', 'staff', 'suppliers'], true) ? $rawTab : 'accounts';
        if (Request::method() === 'POST') $this->submit($page['user']['id'], $tab);

        $roles = UserManagement::roles();
        $nvRoleId = UserModel::roleIdByCode('NV');
        $partners = SupplierModel::all();
        $all = UserModel::all(true);
        $names = array_column($all, 'email', 'id');
        $linked = array_column($partners, 'id', 'user_id');
        $available = array_filter($all, static fn ($u) => $roles[$u['role_id']]['code'] === 'NCC' && empty($u['deleted_at'])
            && $u['status'] === 'active' && !isset($linked[$u['id']]));

        $role = $tab === 'staff' ? 'NV' : (is_string(Request::get('role')) ? Request::get('role') : '');
        $rawStatus = is_string(Request::get('status')) ? Request::get('status') : '';
        $status = $tab === 'staff'
            ? (in_array($rawStatus, ['active', 'blocked', 'deleted'], true) ? $rawStatus : '')
            : $rawStatus;
        $q = $tab === 'staff' ? Request::string('q') : '';
        $rows = $tab === 'staff' ? UserModel::searchByRole('NV', $q, $status) : $all;
        $accounts = $this->formatAccounts($rows, $roles, $page['user']['role'], $tab === 'staff' ? '' : $role, $status);

        $notice = $_SESSION['user_notice'] ?? '';
        unset($_SESSION['user_notice']);
        View::render('admin/users', $page + compact('roles', 'accounts', 'partners', 'available', 'names', 'role', 'status', 'q', 'tab', 'nvRoleId', 'notice') + [
            'canCreate' => $page['user']['role'] === 'ADMIN', 'pageStyles' => ['css/admin-products.css', 'css/admin-operations.css'],
            'pageScripts' => ['js/core/api.js', 'js/admin/users.js'],
        ], 'admin');
    }

    private function formatAccounts(array $users, array $roles, string $actorRole, string $roleFilter, string $statusFilter): array
    {
        $accounts = [];
        foreach ($users as $u) {
            $r = $roles[$u['role_id']];
            $state = !empty($u['deleted_at']) ? 'deleted' : $u['status'];
            if (($roleFilter && $roleFilter !== $r['code']) || ($statusFilter && $statusFilter !== $state) || (!$statusFilter && $state === 'deleted')) {
                continue;
            }
            $actions = array_filter(['edit', $state === 'blocked' ? 'unblock' : 'block', 'delete'], static fn ($a) =>
                $state !== 'deleted' && UserManagement::allowed($actorRole, $a, $r));
            $accounts[] = array_intersect_key($u, array_flip(['id', 'role_id', 'full_name', 'email', 'phone', 'blocked_reason', 'deleted_at', 'revision']))
                + compact('state', 'actions') + ['role' => $r];
        }
        return $accounts;
    }

    private function submit(int $actor, string $tab): never
    {
        if (!Csrf::verify()) Response::error('Phiên làm việc đã hết hạn. Hãy tải lại trang.', 403);
        $form = array_filter($_POST, 'is_string');
        $action = $form['action'] ?? '';
        $formScope = $form['scope'] ?? '';
        if ($tab === 'staff' || $formScope === 'staff') {
            $scope = 'staff';
        } elseif ($tab === 'suppliers' || $formScope === 'suppliers') {
            $scope = 'suppliers';
        } else {
            $scope = 'accounts';
        }
        if ($scope === 'suppliers' && $action !== 'supplier') {
            Response::error('Thao tác không hợp lệ trong tab nhà cung cấp.', 422);
        }
        try {
            $result = UserManagement::apply($actor, $action, $form, $scope === 'staff' ? 'NV' : null);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
        $notice = $this->actionNotice($action, $scope, $result['user'] ?? null);
        $_SESSION['user_notice'] = $notice;
        Response::ok(['message' => $notice]);
    }

    private function actionNotice(string $action, string $scope, ?array $user): string
    {
        $label = $user ? $user['full_name'] . ' (' . $user['email'] . ')' : '';
        return match ($action) {
            'supplier' => 'Đã thêm đối tác nhà cung cấp.',
            'create'   => ($scope === 'staff' ? 'Đã tạo tài khoản nhân viên ' : 'Đã tạo tài khoản ') . $label . '.',
            'edit'     => 'Đã lưu thay đổi tài khoản ' . $label . '.',
            'block'    => 'Đã khóa tài khoản ' . $label . '. Phiên đăng nhập hiện tại sẽ bị vô hiệu hóa ở lần truy cập kế tiếp.',
            'unblock'  => 'Đã mở khóa tài khoản ' . $label . '.',
            'delete'   => 'Đã xóa mềm tài khoản ' . $label . '. Lịch sử đơn hàng, thu chi và bảo hành vẫn được lưu giữ.',
            default    => 'Đã cập nhật tài khoản.',
        };
    }
}
