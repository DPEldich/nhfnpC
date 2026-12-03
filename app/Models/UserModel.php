<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class UserModel
{
    public static function roles(): array
    {
        return array_column(
            Database::fetchAll('SELECT id, code, name, priority, description FROM roles ORDER BY id ASC'),
            null,
            'id'
        );
    }

    public static function roleIdByCode(string $code): int
    {
        return (int) Database::fetchValue('SELECT id FROM roles WHERE code = ? LIMIT 1', [$code]);
    }

    public static function all(bool $includeDeleted = false): array
    {
        $sql = $includeDeleted
            ? 'SELECT * FROM users ORDER BY id ASC'
            : 'SELECT * FROM users WHERE deleted_at IS NULL ORDER BY id ASC';
        return array_map(self::normalizeUser(...), Database::fetchAll($sql));
    }

    public static function searchByRole(string $roleCode, string $query = '', string $status = ''): array
    {
        $where = ['r.code = ?'];
        $params = [$roleCode];
        if ($status === 'deleted') {
            $where[] = 'u.deleted_at IS NOT NULL';
        } elseif ($status === 'active' || $status === 'blocked') {
            $where[] = 'u.deleted_at IS NULL AND u.status = ?';
            $params[] = $status;
        } else {
            $where[] = 'u.deleted_at IS NULL';
        }

        $q = trim($query);
        if ($q !== '') {
            $like = '%' . strtr(mb_strtolower($q, 'UTF-8'), ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $where[] = "(LOWER(u.full_name) LIKE ? ESCAPE '\\\\' OR LOWER(u.email) LIKE ? ESCAPE '\\\\' OR LOWER(COALESCE(u.phone, '')) LIKE ? ESCAPE '\\\\')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = 'SELECT u.* FROM users u JOIN roles r ON r.id = u.role_id WHERE '
            . implode(' AND ', $where)
            . ' ORDER BY u.id ASC';
        return array_map(self::normalizeUser(...), Database::fetchAll($sql, $params));
    }

    public static function namesMap(): array
    {
        $rows = Database::fetchAll('SELECT id, full_name FROM users');
        return array_column($rows, 'full_name', 'id');
    }

    public static function findById(int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            // Lock only the target user row to avoid locking the shared roles row across users.
            $row = Database::fetchOne('SELECT * FROM users WHERE id = ? FOR UPDATE', [$id]);
            if (!$row) {
                return null;
            }
            $role = Database::fetchOne('SELECT code, priority FROM roles WHERE id = ?', [(int) $row['role_id']]);
            if (!$role) {
                return null;
            }
            $row['role'] = $role['code'];
            $row['role_priority'] = (int) $role['priority'];
            return self::normalizeUser($row);
        }
        $row = Database::fetchOne(
            'SELECT u.*, r.code AS role, r.priority AS role_priority
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = ?',
            [$id]
        );
        return $row ? self::normalizeUser($row) : null;
    }

    public static function findActiveByEmail(string $email): ?array
    {
        $row = Database::fetchOne(
            'SELECT u.*, r.code AS role, r.priority AS role_priority
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE LOWER(u.email) = LOWER(?) AND u.deleted_at IS NULL
             LIMIT 1',
            [$email]
        );
        return $row ? self::normalizeUser($row) : null;
    }

    public static function emailOrPhoneExists(string $email, ?string $phone, ?int $excludeId = null): bool
    {
        $params = [$email];
        $where = 'deleted_at IS NULL AND (LOWER(email) = LOWER(?)';
        if ($phone !== null && $phone !== '') {
            $where .= ' OR phone = ?';
            $params[] = $phone;
        }
        $where .= ')';
        if ($excludeId !== null) {
            $where .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        return (bool) Database::fetchValue("SELECT 1 FROM users WHERE {$where} LIMIT 1", $params);
    }

    public static function phoneExistsForOther(string $phone, int $excludeId): bool
    {
        return (bool) Database::fetchValue(
            'SELECT 1 FROM users WHERE deleted_at IS NULL AND phone = ? AND id <> ? LIMIT 1',
            [$phone, $excludeId]
        );
    }

    public static function create(array $data): array
    {
        Database::execute(
            "INSERT INTO users (role_id, full_name, email, phone, password_hash, status)
             VALUES (?, ?, ?, ?, ?, 'active')",
            [$data['role_id'], $data['full_name'], $data['email'], $data['phone'] ?: null, $data['password_hash']]
        );
        return self::findById(Database::lastInsertId());
    }

    public static function lockOwner(int $userId): ?array
    {
        // Lock only the owner user row so concurrent buyers sharing a role never contend on `roles`.
        $row = Database::fetchOne(
            "SELECT * FROM users
             WHERE id = ? AND deleted_at IS NULL AND status = 'active'
             FOR UPDATE",
            [$userId]
        );
        return $row ? self::normalizeUser($row) : null;
    }

    public static function update(int $id, array $data, ?int $expectedRevision = null): array
    {
        $sql = 'UPDATE users SET role_id = ?, full_name = ?, email = ?, phone = ?, password_hash = ?, revision = revision + 1, updated_at = NOW() WHERE id = ?';
        $params = [$data['role_id'], $data['full_name'], $data['email'], $data['phone'] ?: null, $data['password_hash'], $id];
        if ($expectedRevision !== null) {
            $sql .= ' AND revision = ?';
            $params[] = $expectedRevision;
        }
        if (Database::execute($sql, $params) !== 1) {
            throw new \DomainException('Tài khoản đã thay đổi. Hãy tải lại danh sách.');
        }
        return self::findById($id);
    }

    public static function updateProfile(int $id, string $fullName, string $phone): void
    {
        Database::execute(
            "UPDATE users SET full_name = ?, phone = ?, revision = revision + 1, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL AND status = 'active'",
            [$fullName, $phone, $id]
        );
    }

    public static function setStatus(int $id, string $status, ?int $blockedBy, ?string $reason, ?int $expectedRevision = null): void
    {
        $sql = 'UPDATE users SET status = ?, blocked_by = ?, blocked_reason = ?, revision = revision + 1, updated_at = NOW() WHERE id = ?';
        $params = [$status, $blockedBy, $reason, $id];
        if ($expectedRevision !== null) {
            $sql .= ' AND revision = ?';
            $params[] = $expectedRevision;
        }
        if (Database::execute($sql, $params) !== 1) {
            throw new \DomainException('Tài khoản đã thay đổi. Hãy tải lại danh sách.');
        }
    }

    public static function softDelete(int $id, ?int $expectedRevision = null): void
    {
        $sql = 'UPDATE users SET deleted_at = NOW(), revision = revision + 1, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL';
        $params = [$id];
        if ($expectedRevision !== null) {
            $sql .= ' AND revision = ?';
            $params[] = $expectedRevision;
        }
        if (Database::execute($sql, $params) !== 1) {
            throw new \DomainException('Tài khoản đã thay đổi. Hãy tải lại danh sách.');
        }
    }

    public static function addressesForUser(int $userId, bool $forUpdate = false): array
    {
        if ($forUpdate) {
            return Database::fetchAll(
                'SELECT * FROM user_addresses WHERE user_id = ? ORDER BY id ASC FOR UPDATE',
                [$userId]
            );
        }
        return Database::fetchAll(
            'SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC',
            [$userId]
        );
    }

    public static function findUserAddress(int $userId, int $addressId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        return Database::fetchOne(
            "SELECT * FROM user_addresses WHERE id = ? AND user_id = ?{$lock}",
            [$addressId, $userId]
        );
    }

    public static function clearDefaultAddresses(int $userId): void
    {
        Database::execute('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
    }

    public static function insertAddress(int $userId, array $clean, int $isDefault): int
    {
        Database::execute(
            'INSERT INTO user_addresses (user_id, receiver_name, receiver_phone, province, district, ward, street_address, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $clean['receiver_name'], $clean['receiver_phone'], $clean['province'], $clean['district'], $clean['ward'], $clean['street_address'], $isDefault]
        );
        return Database::lastInsertId();
    }

    public static function updateAddress(int $userId, int $addressId, array $clean, int $isDefault): void
    {
        Database::execute(
            'UPDATE user_addresses SET receiver_name = ?, receiver_phone = ?, province = ?, district = ?, ward = ?, street_address = ?, is_default = ?
             WHERE id = ? AND user_id = ?',
            [$clean['receiver_name'], $clean['receiver_phone'], $clean['province'], $clean['district'], $clean['ward'], $clean['street_address'], $isDefault, $addressId, $userId]
        );
    }

    public static function markAddressDefault(int $userId, int $addressId): void
    {
        Database::execute('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
        Database::execute('UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?', [$addressId, $userId]);
    }

    public static function deleteAddress(int $userId, int $addressId): int
    {
        return Database::execute('DELETE FROM user_addresses WHERE id = ? AND user_id = ?', [$addressId, $userId]);
    }

    public static function promoteLatestAddressToDefault(int $userId): void
    {
        $latestId = Database::fetchValue('SELECT id FROM user_addresses WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$userId]);
        if ($latestId) {
            Database::execute('UPDATE user_addresses SET is_default = 1 WHERE id = ?', [(int) $latestId]);
        }
    }

    private static function normalizeUser(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['role_id'] = (int) $row['role_id'];
        $row['blocked_by'] = $row['blocked_by'] === null ? null : (int) $row['blocked_by'];
        $row['revision'] = array_key_exists('revision', $row) && $row['revision'] !== null
            ? (int) $row['revision']
            : (!empty($row['updated_at']) ? (int) strtotime((string) $row['updated_at']) : 0);
        return $row;
    }
}
