<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{SupplierModel, UserModel};
use DomainException;

final class UserManagement
{
    public static function roles(): array
    {
        return UserModel::roles();
    }

    public static function identity(int $id): ?array
    {
        $row = UserModel::findById($id);
        if (!$row || !empty($row['deleted_at']) || $row['status'] !== 'active') return null;
        $safe = array_intersect_key($row, array_flip(['id', 'role_id', 'full_name', 'email', 'phone']));
        return $safe + ['role' => $row['role']];
    }

    public static function allowed(string $actor, string $operation, array $role): bool
    {
        if ($actor === 'ADMIN') return $role['priority'] < 100;
        return $actor === 'QLY' && in_array($operation, ['block', 'unblock'], true) && in_array($role['code'], ['NV', 'KH'], true);
    }

    public static function registerBuyer(array $form): array
    {
        return Database::transaction(static function () use ($form): array {
            $roleId = UserModel::roleIdByCode('KH');
            return self::saveUser($form, $roleId);
        });
    }

    public static function apply(int $actorId, string $action, array $form, ?string $requiredRoleCode = null): ?array
    {
        return Database::transaction(static function () use ($actorId, $action, $form, $requiredRoleCode): ?array {
            $roles = UserModel::roles();
            $actor = UserModel::findById($actorId);
            if (!$actor || !empty($actor['deleted_at']) || $actor['status'] !== 'active') {
                throw new DomainException('Tài khoản không còn quyền truy cập.');
            }
            $who = $actor['role'];
            if ($action === 'supplier' && $requiredRoleCode === null && in_array($who, ['ADMIN', 'QLY'], true)) {
                self::createSupplier($form, $actorId);
                return null;
            }
            $scopedRoleId = null;
            if ($requiredRoleCode !== null) {
                $scopedRoleId = UserModel::roleIdByCode($requiredRoleCode);
                if (!$scopedRoleId) {
                    throw new DomainException('Vai trò quản lý không hợp lệ.');
                }
                if ($action === 'supplier') {
                    throw new DomainException('Thao tác không thuộc phạm vi quản lý nhân viên.');
                }
                if ($action === 'create') {
                    if (isset($form['role_id']) && $form['role_id'] !== '' && (int) $form['role_id'] !== $scopedRoleId) {
                        throw new DomainException('Tab Nhân viên chỉ cho phép tạo tài khoản vai trò ' . $requiredRoleCode . '.');
                    }
                    $form['role_id'] = (string) $scopedRoleId;
                }
            }
            $target = $action === 'create' ? null : UserModel::findById((int) ($form['id'] ?? 0), true);
            $expectedRev = null;
            if ($action !== 'create') {
                if (!$target || !empty($target['deleted_at'])) {
                    throw new DomainException('Không tìm thấy tài khoản đang quản lý.');
                }
                if ($requiredRoleCode !== null && ($roles[$target['role_id']]['code'] ?? '') !== $requiredRoleCode) {
                    throw new DomainException('Thao tác trên tab Nhân viên chỉ áp dụng cho tài khoản vai trò ' . $requiredRoleCode . '.');
                }
                $rev = filter_var($form['revision'] ?? null, FILTER_VALIDATE_INT);
                if ($rev === false || (int) $target['revision'] !== $rev) {
                    throw new DomainException('Tài khoản đã thay đổi. Hãy tải lại danh sách.');
                }
                $expectedRev = $rev;
            }
            $role = $roles[$target['role_id'] ?? (int) ($form['role_id'] ?? 0)] ?? null;
            if (!$role || !self::allowed($who, $action, $role)) {
                throw new DomainException('Bạn không có quyền thực hiện thao tác với vai trò này.');
            }
            if ($action === 'create' || $action === 'edit') {
                if ($action === 'edit' && $requiredRoleCode !== null) {
                    if (isset($form['role_id']) && $form['role_id'] !== '' && (int) $form['role_id'] !== $scopedRoleId) {
                        throw new DomainException('Không thể chuyển đổi vai trò khỏi ' . $requiredRoleCode . ' trong tab Nhân viên.');
                    }
                    $form['role_id'] = (string) $scopedRoleId;
                }
                $newRole = $roles[(int) ($form['role_id'] ?? 0)] ?? null;
                if (!$newRole || !self::allowed($who, $action, $newRole)) {
                    throw new DomainException('Vai trò được chọn vượt quyền quản lý.');
                }
                if ($target && SupplierModel::userLinked($target['id']) && $newRole['code'] !== 'NCC') {
                    throw new DomainException('Tài khoản đã liên kết với đối tác cần giữ vai trò NCC.');
                }
                $saved = self::saveUser($form, $newRole['id'], $action === 'edit' ? $target : null, $expectedRev);
                return ['action' => $action, 'user' => $saved];
            }
            if ($action === 'delete') {
                UserModel::softDelete($target['id'], $expectedRev);
                return ['action' => 'delete', 'user' => $target];
            }
            if (!in_array($action, ['block', 'unblock'], true)) {
                throw new DomainException('Thao tác không hợp lệ.');
            }
            $block = $action === 'block';
            if (($target['status'] === 'blocked') === $block) {
                throw new DomainException('Trạng thái tài khoản đã thay đổi.');
            }
            $reason = trim((string) ($form['blocked_reason'] ?? ''));
            if ($block && ($reason === '' || mb_strlen($reason) > 255)) {
                throw new DomainException('Nhập lý do khóa từ 1 đến 255 ký tự.');
            }
            UserModel::setStatus($target['id'], $block ? 'blocked' : 'active', $block ? $actorId : null, $block ? $reason : null, $expectedRev);
            return ['action' => $action, 'user' => UserModel::findById($target['id']) ?? $target];
        });
    }

    private static function saveUser(array $form, int $roleId, ?array $old = null, ?int $expectedRev = null): array
    {
        $name = trim((string) ($form['full_name'] ?? ''));
        $email = strtolower(trim((string) ($form['email'] ?? '')));
        $phone = trim((string) ($form['phone'] ?? ''));
        $password = (string) ($form['password'] ?? '');
        if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            throw new DomainException('Kiểm tra họ tên và địa chỉ email.');
        }
        if ($phone !== '' && !preg_match('/^0\d{9}$/D', $phone)) {
            throw new DomainException('Số điện thoại phải có 10 chữ số, bắt đầu bằng 0.');
        }
        if ((!$old || $password !== '') && (mb_strlen($password) < 6 || strlen($password) > 72 || str_contains($password, "\0"))) {
            throw new DomainException('Mật khẩu cần ít nhất 6 ký tự và tối đa 72 byte.');
        }
        if (UserModel::emailOrPhoneExists($email, $phone ?: null, $old['id'] ?? null)) {
            throw new DomainException('Email hoặc số điện thoại đã được sử dụng.');
        }
        $payload = [
            'role_id' => $roleId,
            'full_name' => $name,
            'email' => $email,
            'phone' => $phone ?: null,
            'password_hash' => $password !== '' ? password_hash($password, PASSWORD_BCRYPT) : $old['password_hash'],
        ];
        return $old ? UserModel::update($old['id'], $payload, $expectedRev) : UserModel::create($payload);
    }

    private static function createSupplier(array $f, int $actorId): void
    {
        $fields = [];
        foreach (['code' => 50, 'company_name' => 200, 'contact_name' => 150, 'phone' => 20, 'email' => 150, 'address' => 255, 'tax_code' => 50] as $key => $limit) {
            $fields[$key] = trim((string) ($f[$key] ?? ''));
            if (mb_strlen($fields[$key]) > $limit) throw new DomainException('Thông tin nhà cung cấp quá dài.');
        }
        if (!$fields['code'] || !$fields['company_name'] || !preg_match('/^[+0-9 ()-]{7,20}$/D', $fields['phone'])
            || strlen(preg_replace('/\D/', '', $fields['phone'])) < 7 || ($fields['email'] !== '' && !filter_var($fields['email'], FILTER_VALIDATE_EMAIL))) {
            throw new DomainException('Kiểm tra mã, tên công ty, điện thoại và email.');
        }
        if (SupplierModel::codeExists($fields['code'])) {
            throw new DomainException('Mã nhà cung cấp đã tồn tại.');
        }
        $roleId = UserModel::roleIdByCode('NCC');
        if (($f['user_id'] ?? '') === 'new') {
            $user = self::saveUser([
                'full_name' => $fields['contact_name'] ?: $fields['company_name'],
                'email' => $f['login_email'] ?? '',
                'password' => $f['password'] ?? '',
            ], $roleId);
        } else {
            $user = UserModel::findById((int) ($f['user_id'] ?? 0), true);
        }
        if (!$user || $user['role_id'] !== $roleId || $user['status'] !== 'active' || !empty($user['deleted_at'])
            || SupplierModel::userLinked($user['id'])) {
            throw new DomainException('Cần một tài khoản NCC hoạt động chưa liên kết.');
        }
        SupplierModel::create($fields + ['user_id' => $user['id'], 'created_by' => $actorId]);
    }
}
