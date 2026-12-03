<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class BuildPcModel
{
    public static function listByUser(int $userId): array
    {
        $builds = Database::fetchAll(
            'SELECT * FROM pc_builds WHERE user_id = ? ORDER BY id ASC',
            [$userId]
        );
        if (!$builds) {
            return [];
        }
        $ids = array_map(static fn ($b) => (int) $b['id'], $builds);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $items = Database::fetchAll(
            "SELECT build_id, variant_id, quantity FROM pc_build_items WHERE build_id IN ({$in}) ORDER BY id ASC",
            $ids
        );
        $byBuild = [];
        foreach ($items as $i) {
            $byBuild[(int) $i['build_id']][(int) $i['variant_id']] = (int) $i['quantity'];
        }
        $out = [];
        foreach ($builds as $b) {
            $id = (int) $b['id'];
            $out[] = [
                'id' => (string) $id,
                'name' => $b['name'],
                'revision' => self::revision($b),
                'items' => $byBuild[$id] ?? [],
            ];
        }
        return $out;
    }

    public static function lockByIdForUser(int $buildId, int $userId): ?array
    {
        $row = Database::fetchOne(
            'SELECT * FROM pc_builds WHERE id = ? AND user_id = ? FOR UPDATE',
            [$buildId, $userId]
        );
        if (!$row) {
            return null;
        }
        $row['revision'] = self::revision($row);
        return $row;
    }

    public static function save(int $userId, ?int $buildId, string $name, array $variantQty, array $variantSlots, ?int $expectedRevision = null): array
    {
        if ($buildId === null) {
            Database::execute('INSERT INTO pc_builds (user_id, name) VALUES (?, ?)', [$userId, $name]);
            $buildId = Database::lastInsertId();
        } else {
            $sql = 'UPDATE pc_builds SET name = ?, revision = revision + 1, updated_at = NOW() WHERE id = ? AND user_id = ?';
            $params = [$name, $buildId, $userId];
            if ($expectedRevision !== null) {
                $sql .= ' AND revision = ?';
                $params[] = $expectedRevision;
            }
            if (Database::execute($sql, $params) !== 1) {
                throw new \DomainException('Cấu hình đã thay đổi. Hãy tải lại trang.');
            }
            Database::execute('DELETE FROM pc_build_items WHERE build_id = ?', [$buildId]);
        }
        foreach ($variantQty as $vid => $qty) {
            $slot = $variantSlots[(int) $vid] ?? 'other';
            Database::execute(
                'INSERT INTO pc_build_items (build_id, slot_type, variant_id, quantity) VALUES (?, ?, ?, ?)',
                [$buildId, $slot, (int) $vid, (int) $qty]
            );
        }
        $saved = Database::fetchOne('SELECT * FROM pc_builds WHERE id = ?', [$buildId]);
        return [
            'id' => (string) $buildId,
            'name' => $saved['name'],
            'revision' => self::revision($saved),
            'items' => $variantQty,
        ];
    }

    public static function delete(int $buildId, int $userId, ?int $expectedRevision = null): void
    {
        $sql = 'DELETE FROM pc_builds WHERE id = ? AND user_id = ?';
        $params = [$buildId, $userId];
        if ($expectedRevision !== null) {
            $sql .= ' AND revision = ?';
            $params[] = $expectedRevision;
        }
        if (Database::execute($sql, $params) !== 1) {
            throw new \DomainException('Cấu hình đã thay đổi. Hãy tải lại trang.');
        }
    }

    public static function findQuoteByIdForUser(int $buildId, int $userId): ?array
    {
        if ($buildId < 1 || $userId < 1) {
            return null;
        }
        $rows = Database::fetchAll(
            'SELECT pb.id AS build_id, pb.name AS build_name,
                    pbi.id AS item_id, pbi.slot_type, pbi.quantity,
                    pv.sku, pv.variant_name, pv.price, pv.sale_price, pv.is_active AS variant_is_active,
                    p.name AS product_name, p.warranty_months, p.is_active AS product_is_active, p.deleted_at AS product_deleted_at
             FROM pc_builds pb
             LEFT JOIN pc_build_items pbi ON pbi.build_id = pb.id
             LEFT JOIN product_variants pv ON pv.id = pbi.variant_id
             LEFT JOIN products p ON p.id = pv.product_id
             WHERE pb.id = ? AND pb.user_id = ?
             ORDER BY pbi.id ASC',
            [$buildId, $userId]
        );
        if (!$rows) {
            return null;
        }
        $first = $rows[0];
        $items = [];
        foreach ($rows as $row) {
            if ($row['item_id'] === null) {
                continue;
            }
            $items[] = [
                'slot_type' => (string) $row['slot_type'],
                'quantity' => (int) $row['quantity'],
                'sku' => (string) ($row['sku'] ?? ''),
                'variant_name' => (string) ($row['variant_name'] ?? ''),
                'price' => (float) $row['price'],
                'sale_price' => $row['sale_price'] === null ? null : (float) $row['sale_price'],
                'variant_is_active' => (int) ($row['variant_is_active'] ?? 0),
                'product_name' => (string) ($row['product_name'] ?? ''),
                'warranty_months' => (int) ($row['warranty_months'] ?? 0),
                'product_is_active' => (int) ($row['product_is_active'] ?? 0),
                'product_deleted_at' => $row['product_deleted_at'],
            ];
        }
        return [
            'id' => (int) $first['build_id'],
            'name' => (string) $first['build_name'],
            'items' => $items,
        ];
    }

    private static function revision(array $row): int
    {
        if (array_key_exists('revision', $row) && $row['revision'] !== null) {
            return (int) $row['revision'];
        }
        return (int) (strtotime((string) ($row['updated_at'] ?: $row['created_at'] ?: '')) ?: 1);
    }

}
