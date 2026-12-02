<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Response;
use App\Data\DemoStore;
use App\Data\MockData;
use DomainException;

final class BuyerAuth
{
    public static function current(): ?array
    {
        return $_SESSION['store_buyer'] ?? null;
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
        $hash = password_hash($form['password'], PASSWORD_DEFAULT);
        return DemoStore::update('users', static function (array &$rows) use ($form, $hash) {
            $all = array_merge(MockData::rows('users'), $rows);
            foreach ($all as $row) {
                if (strcasecmp($form['email'], $row['email']) === 0) throw new DomainException('Email đã được đăng ký.');
                if ($form['phone'] === $row['phone']) throw new DomainException('Số điện thoại đã được đăng ký.');
            }
            $roles = array_column(MockData::rows('roles'), 'id', 'code');
            $user = [
                'id' => max(array_column($all, 'id')) + 1, 'role_id' => $roles['KH'], 'status' => 'active',
                'full_name' => $form['full_name'], 'email' => strtolower($form['email']), 'phone' => $form['phone'],
                'password_hash' => $hash,
            ];
            $rows[] = $user;
            return $user;
        });
    }

    public static function authenticate(string $email, string $password): array
    {
        foreach (array_merge(MockData::rows('users'), DemoStore::rows('users')) as $row) {
            if (strcasecmp($email, $row['email']) !== 0 || !password_verify($password, $row['password_hash'])) continue;
            $role = array_column(MockData::rows('roles'), 'code', 'id')[$row['role_id']];
            if ($row['status'] !== 'active' || !in_array($role, ['KH', 'NV'], true)) {
                throw new DomainException('Tài khoản này không thể đăng nhập cửa hàng.');
            }
            return $row;
        }
        throw new DomainException('Email hoặc mật khẩu chưa đúng.');
    }

    public static function signIn(array $row): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_csrf_token'], $_SESSION['warranty_pos_order']);
        $_SESSION['store_buyer'] = array_intersect_key($row, array_flip(['id', 'role_id', 'full_name', 'email', 'phone']));
        $_SESSION['store_buyer']['role'] = array_column(MockData::rows('roles'), 'code', 'id')[$row['role_id']];
    }

    public static function logout(): void
    {
        unset($_SESSION['warranty_pos_order'], $_SESSION['store_buyer'], $_SESSION['_csrf_token'], $_SESSION['pending_add']);
        session_regenerate_id(true);
    }
}
