<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Response;
use App\Models\UserModel;
use DomainException;

final class BuyerAuth
{
    public static function current(): ?array
    {
        $id = $_SESSION['store_buyer']['id'] ?? null;
        if (!$id) return null;
        $user = UserManagement::identity((int) $id);
        if ($user && in_array($user['role'], ['KH', 'NV'], true)) return $user;
        self::logout();
        return null;
    }

    public static function requireBuyer(string $next): array
    {
        $buyer = self::current();
        if ($buyer) return $buyer;
        $path = 'auth.php?next=' . rawurlencode($next);
        if (Request::isAjax()) Response::json(false, ['redirect' => url($path)], 'Vui lòng đăng nhập.', 401);
        Response::redirect($path, 303);
    }

    public static function validation(array $form): array
    {
        $errors = [];
        $name = $form['full_name'];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) $errors['full_name'] = 'Nhập họ tên từ 2 đến 150 ký tự.';
        if (strlen($form['email']) > 150 || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Nhập địa chỉ email hợp lệ.';
        if (!preg_match('/^0[0-9]{9}$/D', $form['phone'])) $errors['phone'] = 'Nhập 10 chữ số, bắt đầu bằng 0.';
        if (mb_strlen($form['password']) < 6 || strlen($form['password']) > 72 || str_contains($form['password'], "\0")) $errors['password'] = 'Mật khẩu cần ít nhất 6 ký tự, tối đa 72 byte.';
        if ($form['password'] !== $form['confirm_password']) $errors['confirm_password'] = 'Hai mật khẩu chưa khớp.';
        return $errors;
    }

    public static function register(array $form): array
    {
        return UserManagement::registerBuyer($form);
    }

    public static function authenticate(string $email, string $password): array
    {
        $row = UserModel::findActiveByEmail(trim($email));
        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            throw new DomainException('Email hoặc mật khẩu chưa đúng.');
        }
        if ($row['status'] !== 'active' || !in_array($row['role'], ['KH', 'NV'], true)) {
            throw new DomainException('Tài khoản này không thể đăng nhập cửa hàng.');
        }
        return $row;
    }

    public static function signIn(array $row): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_csrf_token'], $_SESSION['warranty_pos_order']);
        if (isset($_SESSION['guest_chat_key'])) {
            SupportDesk::attachGuest($_SESSION['guest_chat_key'], (int) $row['id']);
            unset($_SESSION['guest_chat_key']);
        }
        $_SESSION['store_buyer'] = array_intersect_key($row, array_flip(['id', 'role_id', 'full_name', 'email', 'phone']));
        $_SESSION['store_buyer']['role'] = $row['role'] ?? (UserModel::roles()[$row['role_id']]['code'] ?? 'KH');
    }

    public static function logout(): void
    {
        unset($_SESSION['warranty_pos_order'], $_SESSION['store_buyer'], $_SESSION['_csrf_token'], $_SESSION['pending_add'], $_SESSION['guest_chat_key']);
        session_regenerate_id(true);
    }
}
