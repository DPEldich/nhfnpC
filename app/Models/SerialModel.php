<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class SerialModel
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM product_serials ORDER BY id ASC');
    }

    public static function browsePaginated(string $status = '', string $query = '', int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min(200, $perPage));
        $page = max(1, $page);
        [$whereSql, $params] = self::browseWhere($status, $query);
        $fromSql = 'FROM product_serials ps JOIN product_variants pv ON pv.id = ps.variant_id';
        $total = (int) Database::fetchValue("SELECT COUNT(*) {$fromSql} {$whereSql}", $params);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $rows = $total === 0 ? [] : Database::fetchAll(
            "SELECT ps.* {$fromSql} {$whereSql} ORDER BY ps.id ASC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        return [
            'rows' => $rows,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    public static function browseStatement(string $status = '', string $query = ''): \PDOStatement
    {
        [$whereSql, $params] = self::browseWhere($status, $query);
        return Database::statement(
            "SELECT ps.*, pv.sku, p.name AS product_name
             FROM product_serials ps
             JOIN product_variants pv ON pv.id = ps.variant_id
             LEFT JOIN products p ON p.id = pv.product_id
             {$whereSql}
             ORDER BY ps.id ASC",
            $params
        );
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private static function browseWhere(string $status, string $query): array
    {
        $where = [];
        $params = [];
        if ($status !== '') {
            $where[] = 'ps.status = ?';
            $params[] = $status;
        }
        $q = trim($query);
        if ($q !== '') {
            $like = '%' . strtr(mb_strtolower($q, 'UTF-8'), ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $where[] = "LOWER(CONCAT_WS(' ', ps.serial_code, pv.sku)) LIKE ? ESCAPE '\\\\'";
            $params[] = $like;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        return [$whereSql, $params];
    }

    public static function inStock(): array
    {
        return Database::fetchAll("SELECT * FROM product_serials WHERE status = 'in_stock' ORDER BY id ASC");
    }

    public static function codesMap(): array
    {
        return array_column(Database::fetchAll('SELECT id, serial_code FROM product_serials'), 'serial_code', 'id');
    }

    public static function codesMapByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        return array_column(
            Database::fetchAll("SELECT id, serial_code FROM product_serials WHERE id IN ({$in})", $ids),
            'serial_code',
            'id'
        );
    }

    public static function findById(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        return Database::fetchOne("SELECT * FROM product_serials WHERE id = ?{$lock}", [$id]);
    }

    public static function findByCode(string $code): ?array
    {
        return Database::fetchOne('SELECT * FROM product_serials WHERE serial_code = ? LIMIT 1', [$code]);
    }

    public static function codeExists(string $code): bool
    {
        return (bool) Database::fetchValue('SELECT 1 FROM product_serials WHERE LOWER(serial_code) = LOWER(?) LIMIT 1', [$code]);
    }

    public static function create(array $data): int
    {
        Database::execute(
            'INSERT INTO product_serials (serial_code, variant_id, supplier_id, import_receipt_id, order_item_id, order_item_component_id, status, warranty_start_date, warranty_end_date)
             VALUES (?, ?, ?, ?, NULL, NULL, ?, NULL, NULL)',
            [
                $data['serial_code'], $data['variant_id'], $data['supplier_id'],
                $data['import_receipt_id'], $data['status'] ?? 'in_stock',
            ]
        );
        return Database::lastInsertId();
    }

    public static function lockAvailableForVariant(int $variantId, int $limit): array
    {
        return Database::fetchAll(
            "SELECT * FROM product_serials
             WHERE variant_id = ? AND status = 'in_stock'
               AND order_item_id IS NULL AND order_item_component_id IS NULL
             ORDER BY id ASC LIMIT {$limit}
             FOR UPDATE",
            [$variantId]
        );
    }

    public static function lockByIdsOrdered(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        sort($ids);
        $in = implode(',', array_fill(0, count($ids), '?'));
        return array_column(
            Database::fetchAll("SELECT * FROM product_serials WHERE id IN ({$in}) ORDER BY id ASC FOR UPDATE", $ids),
            null,
            'id'
        );
    }

    public static function dbNow(): string
    {
        return (string) Database::fetchValue("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')");
    }

    public static function reserve(int $serialId, int $variantId, ?int $orderItemId, ?int $componentId, array $historyContext = []): bool
    {
        if (!isset($historyContext['order_id'])) {
            return Database::execute(
                "UPDATE product_serials
                 SET status = 'reserved', order_item_id = ?, order_item_component_id = ?, updated_at = NOW()
                 WHERE id = ? AND variant_id = ? AND status = 'in_stock'
                   AND order_item_id IS NULL AND order_item_component_id IS NULL",
                [$orderItemId, $componentId, $serialId, $variantId]
            ) === 1;
        }
        $existing = array_key_exists('existing_history', $historyContext)
            ? $historyContext['existing_history']
            : Database::fetchValue('SELECT reservation_history FROM product_serials WHERE id = ? FOR UPDATE', [$serialId]);
        $nextJson = self::appendReservationEvent($existing, [
            'event' => 'reserved',
            'order_id' => (int) $historyContext['order_id'],
            'order_item_id' => $orderItemId,
            'order_item_component_id' => $componentId,
            'at' => (string) ($historyContext['at'] ?? self::dbNow()),
            'actor_id' => isset($historyContext['actor_id']) ? (int) $historyContext['actor_id'] : null,
        ]);
        return Database::execute(
            "UPDATE product_serials
             SET status = 'reserved', order_item_id = ?, order_item_component_id = ?,
                 reservation_history = ?, updated_at = NOW()
             WHERE id = ? AND variant_id = ? AND status = 'in_stock'
               AND order_item_id IS NULL AND order_item_component_id IS NULL",
            [$orderItemId, $componentId, $nextJson, $serialId, $variantId]
        ) === 1;
    }

    public static function releaseReserved(int $serialId, array $historyContext = []): bool
    {
        if (!isset($historyContext['order_id'])) {
            return Database::execute(
                "UPDATE product_serials
                 SET status = 'in_stock', order_item_id = NULL, order_item_component_id = NULL, updated_at = NOW()
                 WHERE id = ? AND status = 'reserved'",
                [$serialId]
            ) === 1;
        }
        $existing = array_key_exists('existing_history', $historyContext)
            ? $historyContext['existing_history']
            : Database::fetchValue('SELECT reservation_history FROM product_serials WHERE id = ? FOR UPDATE', [$serialId]);
        $nextJson = self::appendReservationEvent($existing, [
            'event' => 'released',
            'order_id' => (int) $historyContext['order_id'],
            'order_item_id' => isset($historyContext['order_item_id']) ? (int) $historyContext['order_item_id'] : null,
            'order_item_component_id' => isset($historyContext['order_item_component_id']) ? (int) $historyContext['order_item_component_id'] : null,
            'at' => (string) ($historyContext['at'] ?? self::dbNow()),
            'actor_id' => isset($historyContext['actor_id']) ? (int) $historyContext['actor_id'] : null,
        ]);
        return Database::execute(
            "UPDATE product_serials
             SET status = 'in_stock', order_item_id = NULL, order_item_component_id = NULL,
                 reservation_history = ?, updated_at = NOW()
             WHERE id = ? AND status = 'reserved'",
            [$nextJson, $serialId]
        ) === 1;
    }

    private static function appendReservationEvent(mixed $rawHistory, array $entry): string
    {
        $list = [];
        if (is_string($rawHistory) && $rawHistory !== '') {
            $decoded = json_decode($rawHistory, true);
            if (is_array($decoded)) {
                $list = array_values(array_filter($decoded, 'is_array'));
            }
        } elseif (is_array($rawHistory)) {
            $list = array_values(array_filter($rawHistory, 'is_array'));
        }
        $list[] = $entry;
        return (string) json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function markSold(int $serialId, string $startDate, string $endDate, ?int $orderItemId = null, ?int $componentId = null, bool $fromInStock = false): bool
    {
        if ($fromInStock) {
            return Database::execute(
                "UPDATE product_serials
                 SET status = 'sold', order_item_id = ?, order_item_component_id = ?,
                     warranty_start_date = ?, warranty_end_date = ?, updated_at = NOW()
                 WHERE id = ? AND status = 'in_stock'
                   AND order_item_id IS NULL AND order_item_component_id IS NULL",
                [$orderItemId, $componentId, $startDate, $endDate, $serialId]
            ) === 1;
        }
        return Database::execute(
            "UPDATE product_serials
             SET status = 'sold', warranty_start_date = ?, warranty_end_date = ?, updated_at = NOW()
             WHERE id = ? AND status = 'reserved'",
            [$startDate, $endDate, $serialId]
        ) === 1;
    }

    public static function setStatus(int $serialId, string $status): void
    {
        if ($status === 'in_stock') {
            Database::execute(
                "UPDATE product_serials SET status = 'in_stock', order_item_id = NULL, order_item_component_id = NULL, warranty_start_date = NULL, warranty_end_date = NULL, updated_at = NOW() WHERE id = ?",
                [$serialId]
            );
            return;
        }
        Database::execute('UPDATE product_serials SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $serialId]);
    }

    public static function transferWarrantyToReplacement(int $oldSerialId, int $newSerialId, array $old): void
    {
        Database::execute(
            "UPDATE product_serials
             SET status = 'sold', order_item_id = ?, order_item_component_id = ?,
                 warranty_start_date = ?, warranty_end_date = ?, updated_at = NOW()
             WHERE id = ? AND status = 'quarantine'",
            [
                $old['order_item_id'], $old['order_item_component_id'],
                $old['warranty_start_date'], $old['warranty_end_date'], $newSerialId,
            ]
        );
        Database::execute(
            "UPDATE product_serials SET status = 'returned_to_supplier', updated_at = NOW() WHERE id = ?",
            [$oldSerialId]
        );
    }
}
