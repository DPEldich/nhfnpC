<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Response;
use App\Data\MockData;

final class AdminAccess
{
    private const PAGES = [
        'Tổng quan' => [
            'index' => ['Bảng điều khiển', 'grid', ['ADMIN', 'QLY']],
        ],
        'Bán hàng' => [
            'orders' => ['Đơn hàng', 'bag', ['ADMIN', 'QLY', 'NV']],
            'pos' => ['Bán tại quầy', 'ticket-perforated', ['ADMIN', 'NV']],
        ],
        'Hàng hóa' => [
            'products' => ['Sản phẩm', 'cpu', ['ADMIN', 'QLY']],
            'promotions' => ['Khuyến mãi', 'lightning-charge-fill', ['ADMIN', 'QLY']],
        ],
        'Tài khoản' => [
            'users' => ['Người dùng', 'person-circle', ['ADMIN', 'QLY']],
        ],
        'Vận hành' => [
            'inventory' => ['Kho & serial', 'box', ['ADMIN', 'QLY']],
            'warranty' => ['Bảo hành', 'clock', ['ADMIN', 'NV']],
            'support' => ['Trung tâm hỗ trợ', 'chat-dots', ['ADMIN', 'NV']],
            'ncc-portal' => ['Cổng nhà cung cấp', 'box', ['ADMIN', 'NCC']],
        ],
    ];

    public static function navigation(string $role): array
    {
        $groups = [];
        foreach (self::PAGES as $group => $pages) {
            foreach ($pages as $key => [$label, $icon, $roles]) {
                if (in_array($role, $roles, true)) $groups[$group][$key] = compact('label', 'icon');
            }
        }
        return $groups;
    }

    public static function home(string $role): string
    {
        return 'admin/' . (['NV' => 'pos', 'NCC' => 'ncc-portal'][$role] ?? 'index') . '.php';
    }

    public static function current(): ?array
    {
        $id = $_SESSION['admin_user']['id'] ?? null;
        if (!$id) return null;
        $user = UserManagement::identity($id);
        if ($user && self::navigation($user['role'])) return $user;
        self::logout();
        return null;
    }

    public static function signIn(string $email, string $password): bool
    {
        $roles = array_column(MockData::rows('roles'), 'code', 'id');
        foreach (MockData::rows('users') as $user) {
            $role = $roles[$user['role_id']];
            if (strcasecmp($user['email'], $email) !== 0 || $user['status'] !== 'active'
                || !empty($user['deleted_at']) || !self::navigation($role)
                || !password_verify($password, $user['password_hash'])) continue;
            session_regenerate_id(true);
            unset($_SESSION['_csrf_token']);
            $_SESSION['admin_user'] = ['id' => $user['id'], 'full_name' => $user['full_name'], 'role' => $role];
            return true;
        }
        return false;
    }

    public static function logout(): void
    {
        unset($_SESSION['admin_user'], $_SESSION['_csrf_token']);
        session_regenerate_id(true);
    }

    public static function page(string $key): array
    {
        $user = self::current();
        if (!$user) Response::redirect('admin/login.php', 303);
        $navigation = self::navigation($user['role']);
        foreach ($navigation as $pages) {
            if (isset($pages[$key])) {
                return ['user' => $user, 'navigation' => $navigation, 'activePage' => $key, 'pageTitle' => $pages[$key]['label']];
            }
        }
        Response::redirect(self::home($user['role']), 303);
    }
}
