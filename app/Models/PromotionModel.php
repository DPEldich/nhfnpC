<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PromotionModel
{
    public static function allPromotions(): array
    {
        $rows = Database::fetchAll('SELECT * FROM promotions ORDER BY id ASC');
        return array_map(self::normalizePromotion(...), $rows);
    }

    public static function findPromotionById(int $id): ?array
    {
        $row = Database::fetchOne('SELECT * FROM promotions WHERE id = ?', [$id]);
        return $row ? self::normalizePromotion($row) : null;
    }

    public static function findPromotionByCode(string $code): ?array
    {
        $row = Database::fetchOne('SELECT * FROM promotions WHERE code = ? LIMIT 1', [$code]);
        return $row ? self::normalizePromotion($row) : null;
    }

    public static function activeAutoRolePromotion(int $roleId): ?array
    {
        $now = date('Y-m-d H:i:s');
        $row = Database::fetchOne(
            'SELECT * FROM promotions
             WHERE applicable_role_id = ? AND is_auto_apply = 1 AND is_active = 1
               AND start_at <= ? AND ? < end_at
               AND (usage_limit IS NULL OR used_count < usage_limit)
             ORDER BY id ASC LIMIT 1',
            [$roleId, $now, $now]
        );
        return $row ? self::normalizePromotion($row) : null;
    }

    public static function allFlashSales(): array
    {
        return Database::fetchAll('SELECT * FROM flash_sales ORDER BY id ASC');
    }

    public static function allFlashSaleItems(): array
    {
        $rows = Database::fetchAll('SELECT * FROM flash_sale_items ORDER BY id ASC');
        return array_map(self::normalizeFlashItem(...), $rows);
    }

    /** Active Flash Sale entries keyed by variant_id for consistent Storefront display. */
    public static function activeFlashPrices(?array $variantIds = null): array
    {
        $now = date('Y-m-d H:i:s');
        $params = [$now, $now];
        $filter = '';
        if ($variantIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds))));
            if (!$ids) {
                return [];
            }
            $in = implode(',', array_fill(0, count($ids), '?'));
            $filter = " AND fsi.variant_id IN ({$in})";
            array_push($params, ...$ids);
        }
        $rows = Database::fetchAll(
            "SELECT fsi.*
             FROM flash_sale_items fsi
             JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
             WHERE fs.is_active = 1 AND fs.start_at <= ? AND ? < fs.end_at
               AND fsi.sold_count < fsi.quantity_limit{$filter}
             ORDER BY fsi.flash_price ASC, fsi.id ASC",
            $params
        );
        $active = [];
        foreach ($rows as $row) {
            $item = self::normalizeFlashItem($row);
            $vid = $item['variant_id'];
            if (!isset($active[$vid])) {
                $active[$vid] = $item + ['remaining' => $item['quantity_limit'] - $item['sold_count']];
            }
        }
        return $active;
    }

    public static function flashSalesWithItems(array $products): array
    {
        $sales = array_column(
            Database::fetchAll('SELECT * FROM flash_sales WHERE is_active = 1 ORDER BY id ASC'),
            null,
            'id'
        );
        foreach ($sales as &$sale) {
            $sale['items'] = [];
        }
        unset($sale);
        if (!$sales) {
            return [];
        }
        $variants = [];
        foreach ($products as $p) {
            foreach ($p['variants'] as $v) {
                $variants[$v['id']] = $v;
            }
        }
        foreach (self::allFlashSaleItems() as $item) {
            $variant = $variants[$item['variant_id']] ?? null;
            if (!isset($sales[$item['flash_sale_id']]) || !$variant || !$variant['is_active'] || empty($products[$variant['product_id']]['is_active'])) {
                continue;
            }
            $sales[$item['flash_sale_id']]['items'][] = $item + [
                'variant' => $variant,
                'product' => $products[$variant['product_id']],
            ];
        }
        return $sales;
    }

    public static function hasOverlappingFlashSale(array $variantIds, string $startAt, string $endAt): bool
    {
        if (!$variantIds) {
            return false;
        }
        $placeholders = implode(',', array_fill(0, count($variantIds), '?'));
        $params = array_merge($variantIds, [$endAt, $startAt]);
        $found = Database::fetchValue(
            "SELECT 1 FROM flash_sale_items fsi
             JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
             WHERE fs.is_active = 1 AND fsi.variant_id IN ({$placeholders})
               AND fs.start_at < ? AND fs.end_at > ?
             LIMIT 1",
            $params
        );
        return (bool) $found;
    }

    public static function hasOverlappingAutoRole(int $roleId, string $startAt, string $endAt): bool
    {
        $found = Database::fetchValue(
            'SELECT 1 FROM promotions
             WHERE is_active = 1 AND is_auto_apply = 1 AND applicable_role_id = ?
               AND start_at < ? AND end_at > ?
             LIMIT 1',
            [$roleId, $endAt, $startAt]
        );
        return (bool) $found;
    }

    public static function createPromotion(array $data): int
    {
        Database::execute(
            'INSERT INTO promotions (code, name, discount_type, discount_value, max_discount_amount, min_order_amount, applicable_role_id, is_auto_apply, usage_limit, used_count, start_at, end_at, created_by, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 1)',
            [
                $data['code'], $data['name'], $data['discount_type'], $data['discount_value'],
                $data['max_discount_amount'], $data['min_order_amount'], $data['applicable_role_id'],
                $data['is_auto_apply'], $data['usage_limit'], $data['start_at'], $data['end_at'], $data['created_by'],
            ]
        );
        return Database::lastInsertId();
    }

    public static function createFlashSale(array $header, array $items): int
    {
        Database::execute(
            'INSERT INTO flash_sales (name, start_at, end_at, created_by, is_active) VALUES (?, ?, ?, ?, 1)',
            [$header['name'], $header['start_at'], $header['end_at'], $header['created_by']]
        );
        $saleId = Database::lastInsertId();
        foreach ($items as $item) {
            Database::execute(
                'INSERT INTO flash_sale_items (flash_sale_id, variant_id, flash_price, quantity_limit, sold_count, max_per_user)
                 VALUES (?, ?, ?, ?, 0, ?)',
                [$saleId, $item['variant_id'], $item['flash_price'], $item['quantity_limit'], $item['max_per_user']]
            );
        }
        return $saleId;
    }

    public static function lockFlashSaleItem(int $id): ?array
    {
        $row = Database::fetchOne(
            'SELECT fsi.*, fs.start_at, fs.end_at, fs.is_active AS sale_active
             FROM flash_sale_items fsi
             JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
             WHERE fsi.id = ? FOR UPDATE',
            [$id]
        );
        return $row ? self::normalizeFlashItem($row) + [
            'start_at' => $row['start_at'], 'end_at' => $row['end_at'], 'sale_active' => (int) $row['sale_active'],
        ] : null;
    }

    public static function customerFlashPurchased(int $flashSaleItemId, int $customerId): int
    {
        return (int) Database::fetchValue(
            "SELECT COALESCE(SUM(oi.quantity), 0)
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             WHERE oi.flash_sale_item_id = ? AND o.customer_id = ?
               AND (o.order_status IN ('confirmed', 'shipping', 'completed')
                    OR EXISTS (SELECT 1 FROM inventory_receipts ir WHERE ir.order_id = o.id AND ir.reason = 'customer_return'))",
            [$flashSaleItemId, $customerId]
        );
    }

    public static function incrementFlashSold(int $id, int $qty): bool
    {
        return Database::execute(
            'UPDATE flash_sale_items SET sold_count = sold_count + ?
             WHERE id = ? AND CAST(sold_count AS SIGNED) + ? <= quantity_limit',
            [$qty, $id, $qty]
        ) === 1;
    }

    public static function decrementFlashSold(int $id, int $qty): void
    {
        Database::execute(
            'UPDATE flash_sale_items SET sold_count = GREATEST(0, CAST(sold_count AS SIGNED) - ?) WHERE id = ?',
            [$qty, $id]
        );
    }

    public static function incrementPromotionUsed(int $id): bool
    {
        $now = date('Y-m-d H:i:s');
        return Database::execute(
            'UPDATE promotions SET used_count = used_count + 1
             WHERE id = ? AND is_active = 1 AND start_at <= ? AND ? < end_at
               AND (usage_limit IS NULL OR used_count < usage_limit)',
            [$id, $now, $now]
        ) === 1;
    }

    public static function decrementPromotionUsed(int $id): void
    {
        Database::execute(
            'UPDATE promotions SET used_count = GREATEST(0, CAST(used_count AS SIGNED) - 1) WHERE id = ?',
            [$id]
        );
    }

    public static function hasFlashSaleVariant(array $variantIds): bool
    {
        if (!$variantIds) {
            return false;
        }
        $in = implode(',', array_fill(0, count($variantIds), '?'));
        return (bool) Database::fetchValue("SELECT 1 FROM flash_sale_items WHERE variant_id IN ({$in}) LIMIT 1", $variantIds);
    }

    private static function normalizePromotion(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['discount_value'] = (float) $row['discount_value'];
        $row['max_discount_amount'] = $row['max_discount_amount'] === null ? null : (float) $row['max_discount_amount'];
        $row['min_order_amount'] = (float) $row['min_order_amount'];
        $row['applicable_role_id'] = $row['applicable_role_id'] === null ? null : (int) $row['applicable_role_id'];
        $row['is_auto_apply'] = (int) $row['is_auto_apply'];
        $row['usage_limit'] = $row['usage_limit'] === null ? null : (int) $row['usage_limit'];
        $row['used_count'] = (int) $row['used_count'];
        $row['is_active'] = (int) $row['is_active'];
        return $row;
    }

    private static function normalizeFlashItem(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['flash_sale_id'] = (int) $row['flash_sale_id'];
        $row['variant_id'] = (int) $row['variant_id'];
        $row['flash_price'] = self::num($row['flash_price']);
        $row['quantity_limit'] = (int) $row['quantity_limit'];
        $row['sold_count'] = (int) $row['sold_count'];
        $row['max_per_user'] = $row['max_per_user'] === null ? null : (int) $row['max_per_user'];
        return $row;
    }

    private static function num(mixed $v): int|float
    {
        $f = (float) $v;
        return floor($f) == $f ? (int) $f : $f;
    }
}
