<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{AccountDirectory, MockData};
use DomainException;

final class UserManagement
{
    public static function roles(): array
    {
        return array_column(MockData::rows('roles'), null, 'id');
    }

    public static function identity(int $id): ?array
    {
        $row = array_column(AccountDirectory::rows('users'), null, 'id')[$id] ?? null;
        if (!$row || !empty($row['deleted_at']) || $row['status'] !== 'active') return null;
        $safe = array_intersect_key($row, array_flip(['id', 'role_id', 'full_name', 'email', 'phone']));
        return $safe + ['role' => self::roles()[$row['role_id']]['code']];
    }

    public static function allowed(string $actor, string $operation, array $role): bool
    {
        if ($actor === 'ADMIN') return $role['priority'] < 100;
        return $actor === 'QLY' && in_array($operation, ['block', 'unblock'], true) && in_array($role['code'], ['NV', 'KH'], true);
    }

    public static function registerBuyer(array $form): array
    {
        return AccountDirectory::change(static function (array &$directory) use ($form) {
            $role = array_column(self::roles(), 'id', 'code')['KH'];
            return self::save($directory['users'], $form, $role);
        });
    }

    public static function apply(int $actorId, string $action, array $form): void
    {
        AccountDirectory::change(static function (array &$directory) use ($actorId, $action, $form) {
            $users = &$directory['users'];
            $byId = array_column($users, null, 'id');
            $roles = self::roles();
            $actor = $byId[$actorId] ?? null;
            if (!$actor || !empty($actor['deleted_at']) || $actor['status'] !== 'active') throw new DomainException('Tài khoản không còn quyền truy cập.');
            $who = $roles[$actor['role_id']]['code'];
            if ($action === 'supplier' && in_array($who, ['ADMIN', 'QLY'], true)) {
                self::supplier($directory, $form, $actorId);
                return;
            }
            $target = $action === 'create' ? null : ($byId[(int)($form['id'] ?? 0)] ?? null);
            if ($action !== 'create' && (!$target || !empty($target['deleted_at']))) throw new DomainException('Không tìm thấy tài khoản đang quản lý.');
            if ($action !== 'create' && isset($form['revision']) && (string)($target['revision'] ?? 0) !== $form['revision'])
                throw new DomainException('Tài khoản đã thay đổi. Hãy tải lại danh sách.');
            $role = $roles[$target['role_id'] ?? (int)($form['role_id'] ?? 0)] ?? null;
            if (!$role || !self::allowed($who, $action, $role)) throw new DomainException('Bạn không có quyền thực hiện thao tác với vai trò này.');
            if ($action === 'create' || $action === 'edit') {
                $newRole = $roles[(int)($form['role_id'] ?? 0)] ?? null;
                if (!$newRole || !self::allowed($who, $action, $newRole)) throw new DomainException('Vai trò được chọn vượt quyền quản lý.');
                if ($target && in_array($target['id'], array_column($directory['suppliers'], 'user_id'), true) && $newRole['code'] !== 'NCC')
                    throw new DomainException('Tài khoản đã liên kết với đối tác cần giữ vai trò NCC.');
                self::save($users, $form, $newRole['id'], $action === 'edit' ? $target : null);
                return;
            }
            $index = array_search($target['id'], array_column($users, 'id'), true);
            $users[$index]['revision'] = ($target['revision'] ?? 0) + 1;
            if ($action === 'delete') {
                $users[$index]['deleted_at'] = date('Y-m-d H:i:s');
                return;
            }
            if (!in_array($action, ['block', 'unblock'], true)) throw new DomainException('Thao tác không hợp lệ.');
            $block = $action === 'block';
            if (($target['status'] === 'blocked') === $block) throw new DomainException('Trạng thái tài khoản đã thay đổi.');
            $reason = trim($form['blocked_reason'] ?? '');
            if ($block && ($reason === '' || mb_strlen($reason) > 255)) throw new DomainException('Nhập lý do khóa từ 1 đến 255 ký tự.');
            $users[$index]['status'] = $block ? 'blocked' : 'active';
            $users[$index]['blocked_by'] = $block ? $actorId : null;
            $users[$index]['blocked_reason'] = $block ? $reason : null;
        });
    }

    private static function save(array &$users, array $form, int $roleId, ?array $old = null): array
    {
        $name = trim($form['full_name'] ?? '');
        $email = strtolower(trim($form['email'] ?? ''));
        $phone = trim($form['phone'] ?? '');
        $password = $form['password'] ?? '';
        if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150)
            throw new DomainException('Kiểm tra họ tên và địa chỉ email.');
        if ($phone !== '' && !preg_match('/^0\d{9}$/D', $phone)) throw new DomainException('Số điện thoại phải có 10 chữ số, bắt đầu bằng 0.');
        if ((!$old || $password !== '') && (mb_strlen($password) < 6 || strlen($password) > 72 || str_contains($password, "\0")))
            throw new DomainException('Mật khẩu cần ít nhất 6 ký tự và tối đa 72 byte.');
        foreach ($users as $u) {
            if (!empty($u['deleted_at']) || $u['id'] === ($old['id'] ?? null)) continue;
            if (strcasecmp($email, $u['email']) === 0 || ($phone !== '' && $phone === $u['phone'])) throw new DomainException('Email hoặc số điện thoại đã được sử dụng.');
        }
        $row = ['revision' => ($old['revision'] ?? 0) + 1, 'full_name' => $name, 'email' => $email, 'phone' => $phone ?: null, 'role_id' => $roleId,
            'password_hash' => $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : $old['password_hash']]
            + ($old ?? ['id' => max(array_column($users, 'id')) + 1, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s')]);
        if ($old) $users[array_search($old['id'], array_column($users, 'id'), true)] = $row;
        else $users[] = $row;
        return $row;
    }

    private static function supplier(array &$directory, array $f, int $actorId): void
    {
        $partners = &$directory['suppliers'];
        $fields = [];
        foreach (['code' => 50, 'company_name' => 200, 'contact_name' => 150, 'phone' => 20, 'email' => 150, 'address' => 255, 'tax_code' => 50] as $key => $limit) {
            $fields[$key] = trim($f[$key] ?? '');
            if (mb_strlen($fields[$key]) > $limit) throw new DomainException('Thông tin nhà cung cấp quá dài.');
        }
        if (!$fields['code'] || !$fields['company_name'] || !preg_match('/^[+0-9 ()-]{7,20}$/D', $fields['phone'])
            || strlen(preg_replace('/\D/', '', $fields['phone'])) < 7 || ($fields['email'] !== '' && !filter_var($fields['email'], FILTER_VALIDATE_EMAIL))) throw new DomainException('Kiểm tra mã, tên công ty, điện thoại và email.');
        foreach ($partners as $p) if (strcasecmp($p['code'], $fields['code']) === 0) throw new DomainException('Mã nhà cung cấp đã tồn tại.');
        $roleId = array_column(self::roles(), 'id', 'code')['NCC'];
        if (($f['user_id'] ?? '') === 'new') {
            $user = self::save($directory['users'], ['full_name' => $fields['contact_name'] ?: $fields['company_name'],
                'email' => $f['login_email'] ?? '', 'password' => $f['password'] ?? ''], $roleId);
        } else {
            $user = array_column($directory['users'], null, 'id')[(int)($f['user_id'] ?? 0)] ?? null;
        }
        if (!$user || $user['role_id'] !== $roleId || $user['status'] !== 'active' || !empty($user['deleted_at'])
            || in_array($user['id'], array_column($partners, 'user_id'), true)) throw new DomainException('Cần một tài khoản NCC hoạt động chưa liên kết.');
        $partners[] = $fields + ['id' => max([0, ...array_column($partners, 'id')]) + 1, 'user_id' => $user['id'],
            'created_by' => $actorId, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s')];
    }
}
