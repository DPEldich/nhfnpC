<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class SupplierModel
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM suppliers ORDER BY id ASC');
    }

    public static function findById(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM suppliers WHERE id = ?', [$id]);
    }

    public static function findByUserId(int $userId): ?array
    {
        return Database::fetchOne('SELECT * FROM suppliers WHERE user_id = ? LIMIT 1', [$userId]);
    }

    public static function codeExists(string $code): bool
    {
        return (bool) Database::fetchValue('SELECT 1 FROM suppliers WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code]);
    }

    public static function userLinked(int $userId): bool
    {
        return (bool) Database::fetchValue('SELECT 1 FROM suppliers WHERE user_id = ? LIMIT 1', [$userId]);
    }

    public static function create(array $data): int
    {
        Database::execute(
            "INSERT INTO suppliers (user_id, code, company_name, contact_name, phone, email, address, tax_code, created_by, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [
                $data['user_id'], $data['code'], $data['company_name'], $data['contact_name'] ?: null,
                $data['phone'], $data['email'] ?: null, $data['address'] ?: null, $data['tax_code'] ?: null,
                $data['created_by'],
            ]
        );
        return Database::lastInsertId();
    }

    public static function namesMap(): array
    {
        return array_column(Database::fetchAll('SELECT id, company_name FROM suppliers'), 'company_name', 'id');
    }
}
