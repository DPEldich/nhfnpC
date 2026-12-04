<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class OrderModel
{
    public static function all(): array
    {
        $rows = Database::fetchAll(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             ORDER BY o.created_at DESC, o.id DESC"
        );
        return array_map(self::normalizeOrder(...), $rows);
    }

    public static function countByStatus(string $status): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM orders WHERE order_status = ?', [$status]);
    }

    public static function countByStatusAndChannel(string $status, string $channel): int
    {
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM orders WHERE order_status = ? AND order_channel = ?',
            [$status, $channel]
        );
    }

    public static function byCustomerPaginated(int $customerId, string $status = '', int $page = 1, int $perPage = 10): array
    {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);
        $where = 'o.customer_id = ?';
        $params = [$customerId];
        if ($status !== '') {
            $where .= ' AND o.order_status = ?';
            $params[] = $status;
        }
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM orders o WHERE {$where}", $params);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $rows = $total === 0 ? [] : Database::fetchAll(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             WHERE {$where}
             ORDER BY o.created_at DESC, o.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        return [
            'rows' => array_map(self::normalizeOrder(...), $rows),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    public static function latestCodeByCustomer(int $customerId): ?string
    {
        $code = Database::fetchValue(
            'SELECT order_code FROM orders WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT 1',
            [$customerId]
        );
        return is_string($code) && $code !== '' ? $code : null;
    }

    public static function byCustomer(int $customerId): array
    {
        $rows = Database::fetchAll(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             WHERE o.customer_id = ?
             ORDER BY o.created_at DESC, o.id DESC",
            [$customerId]
        );
        return array_map(self::normalizeOrder(...), $rows);
    }

    public static function findById(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = Database::fetchOne(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             WHERE o.id = ?{$lock}",
            [$id]
        );
        return $row ? self::normalizeOrder($row) : null;
    }

    public static function findByCode(string $code, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = Database::fetchOne(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             WHERE o.order_code = ?{$lock}",
            [$code]
        );
        return $row ? self::normalizeOrder($row) : null;
    }

    public static function attachDetails(array $order): array
    {
        return self::attachDetailsBatch([$order])[0];
    }

    public static function attachDetailsBatch(array $orders): array
    {
        if (!$orders) {
            return [];
        }
        $orderIds = array_values(array_unique(array_map(static fn ($o) => (int) $o['id'], $orders)));
        $inOrders = implode(',', array_fill(0, count($orderIds), '?'));
        $items = Database::fetchAll(
            "SELECT oi.*, pv.image_url, pv.variant_name, p.slug
             FROM order_items oi
             LEFT JOIN product_variants pv ON pv.id = oi.variant_id
             LEFT JOIN products p ON p.id = pv.product_id
             WHERE oi.order_id IN ({$inOrders})
             ORDER BY oi.order_id ASC, oi.id ASC",
            $orderIds
        );
        $itemIds = array_map(static fn ($r) => (int) $r['id'], $items);
        $compsByItem = [];
        $compIds = [];
        if ($itemIds) {
            $in = implode(',', array_fill(0, count($itemIds), '?'));
            foreach (Database::fetchAll(
                "SELECT * FROM order_item_components WHERE order_item_id IN ({$in}) ORDER BY id ASC",
                $itemIds
            ) as $c) {
                $c['id'] = (int) $c['id'];
                $c['order_item_id'] = (int) $c['order_item_id'];
                $c['component_variant_id'] = (int) $c['component_variant_id'];
                $c['quantity'] = (int) $c['quantity'];
                $c['warranty_months'] = (int) $c['warranty_months'];
                $compsByItem[$c['order_item_id']][] = $c;
                $compIds[] = $c['id'];
            }
        }

        $serialsByItem = [];
        $serialsByComp = [];
        if ($itemIds) {
            $inItems = implode(',', array_fill(0, count($itemIds), '?'));
            foreach (Database::fetchAll(
                "SELECT * FROM product_serials WHERE order_item_id IN ({$inItems}) ORDER BY id ASC",
                $itemIds
            ) as $s) {
                $serialsByItem[(int) $s['order_item_id']][] = $s;
            }
        }
        if ($compIds) {
            $inComps = implode(',', array_fill(0, count($compIds), '?'));
            foreach (Database::fetchAll(
                "SELECT * FROM product_serials WHERE order_item_component_id IN ({$inComps}) ORDER BY id ASC",
                $compIds
            ) as $s) {
                $serialsByComp[(int) $s['order_item_component_id']][] = $s;
            }
        }

        $itemsByOrder = [];
        foreach ($items as $line) {
            $lid = (int) $line['id'];
            $oid = (int) $line['order_id'];
            $line['id'] = $lid;
            $line['order_id'] = $oid;
            $line['variant_id'] = (int) $line['variant_id'];
            $line['flash_sale_item_id'] = $line['flash_sale_item_id'] === null ? null : (int) $line['flash_sale_item_id'];
            $line['quantity'] = (int) $line['quantity'];
            $line['unit_price'] = self::num($line['unit_price']);
            $line['line_total'] = self::num($line['line_total']);
            $line['warranty_months'] = (int) $line['warranty_months'];
            $line['serials'] = $serialsByItem[$lid] ?? [];
            $line['components'] = [];
            foreach ($compsByItem[$lid] ?? [] as $comp) {
                $comp['serials'] = $serialsByComp[$comp['id']] ?? [];
                $comp['warranty_end_date'] = $comp['serials'][0]['warranty_end_date'] ?? null;
                $line['components'][] = $comp;
            }
            $itemsByOrder[$oid][] = $line;
        }

        foreach ($orders as &$order) {
            $order['items'] = $itemsByOrder[(int) $order['id']] ?? [];
        }
        unset($order);
        return $orders;
    }

    public static function findByCustomerAndToken(int $customerId, string $token): ?array
    {
        $row = Database::fetchOne(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             WHERE o.customer_id = ? AND o.checkout_token = ?
             LIMIT 1",
            [$customerId, $token]
        );
        return $row ? self::normalizeOrder($row) : null;
    }

    public static function createOrder(array $header, array $items): int
    {
        Database::execute(
            'INSERT INTO orders (
                order_code, order_channel, customer_id, staff_id, promotion_id,
                subtotal, discount_amount, shipping_fee, total_amount,
                payment_method, payment_status, order_status,
                customer_name, customer_phone, shipping_address,
                shipping_province, shipping_district,
                pos_claim_token_hash, checkout_token, cart_version_snapshot, note, paid_at, completed_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $header['order_code'], $header['order_channel'], $header['customer_id'], $header['staff_id'] ?? null,
                $header['promotion_id'] ?? null, $header['subtotal'], $header['discount_amount'],
                $header['shipping_fee'], $header['total_amount'], $header['payment_method'],
                $header['payment_status'], $header['order_status'], $header['customer_name'],
                $header['customer_phone'], $header['shipping_address'],
                $header['shipping_province'] ?? null, $header['shipping_district'] ?? null,
                $header['pos_claim_token_hash'] ?? null,
                $header['checkout_token'] ?? null,
                $header['cart_version_snapshot'] ?? null,
                $header['note'] ?? null,
                $header['paid_at'] ?? null, $header['completed_at'] ?? null,
            ]
        );
        $orderId = Database::lastInsertId();
        foreach ($items as $item) {
            Database::execute(
                'INSERT INTO order_items (
                    order_id, variant_id, flash_sale_item_id, product_type_snapshot,
                    product_name_snapshot, sku_snapshot, quantity, unit_price, line_total, warranty_months
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $orderId, $item['variant_id'], $item['flash_sale_item_id'] ?? null,
                    $item['product_type_snapshot'], $item['product_name_snapshot'], $item['sku_snapshot'],
                    $item['quantity'], $item['unit_price'], $item['line_total'], $item['warranty_months'],
                ]
            );
            $itemId = Database::lastInsertId();
            foreach ($item['components'] ?? [] as $comp) {
                Database::execute(
                    'INSERT INTO order_item_components (
                        order_item_id, component_variant_id, slot_type,
                        component_name_snapshot, sku_snapshot, quantity, warranty_months
                     ) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [
                        $itemId, $comp['component_variant_id'], $comp['slot_type'],
                        $comp['component_name_snapshot'], $comp['sku_snapshot'], $comp['quantity'],
                        $comp['warranty_months'],
                    ]
                );
            }
        }
        return $orderId;
    }

    public static function replaceItemComponents(int $orderItemId, array $components): void
    {
        Database::execute('DELETE FROM order_item_components WHERE order_item_id = ?', [$orderItemId]);
        foreach ($components as $comp) {
            Database::execute(
                'INSERT INTO order_item_components (
                    order_item_id, component_variant_id, slot_type,
                    component_name_snapshot, sku_snapshot, quantity, warranty_months
                 ) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $orderItemId, $comp['component_variant_id'], $comp['slot_type'],
                    $comp['component_name_snapshot'], $comp['sku_snapshot'], $comp['quantity'],
                    $comp['warranty_months'],
                ]
            );
        }
    }

    public static function updateOrder(int $id, array $patch): void
    {
        if (!$patch) {
            return;
        }
        $sets = [];
        $params = [];
        foreach ($patch as $col => $val) {
            $sets[] = "`{$col}` = ?";
            $params[] = $val;
        }
        $sets[] = 'updated_at = NOW()';
        $params[] = $id;
        Database::execute('UPDATE orders SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function findOrderItemById(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM order_items WHERE id = ?', [$id]);
    }

    public static function findOrderComponentById(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM order_item_components WHERE id = ?', [$id]);
    }

    public static function itemsByOrderId(int $orderId): array
    {
        $rows = Database::fetchAll(
            'SELECT id, order_id, variant_id, flash_sale_item_id, product_type_snapshot,
                    product_name_snapshot, sku_snapshot, quantity, unit_price, line_total, warranty_months
             FROM order_items
             WHERE order_id = ?
             ORDER BY id ASC',
            [$orderId]
        );
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['order_id'] = (int) $row['order_id'];
            $row['variant_id'] = (int) $row['variant_id'];
            $row['flash_sale_item_id'] = $row['flash_sale_item_id'] === null ? null : (int) $row['flash_sale_item_id'];
            $row['quantity'] = (int) $row['quantity'];
            $row['unit_price'] = self::num($row['unit_price']);
            $row['line_total'] = self::num($row['line_total']);
            $row['warranty_months'] = (int) $row['warranty_months'];
        }
        unset($row);
        return $rows;
    }

    private static function normalizeOrder(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['customer_id'] = $row['customer_id'] === null ? null : (int) $row['customer_id'];
        $row['staff_id'] = $row['staff_id'] === null ? null : (int) $row['staff_id'];
        $row['promotion_id'] = $row['promotion_id'] === null ? null : (int) $row['promotion_id'];
        $row['subtotal'] = self::num($row['subtotal']);
        $row['discount_amount'] = self::num($row['discount_amount']);
        $row['shipping_fee'] = self::num($row['shipping_fee']);
        $row['total_amount'] = self::num($row['total_amount']);
        return $row;
    }

    private static function num(mixed $v): int|float
    {
        $f = (float) $v;
        return floor($f) == $f ? (int) $f : $f;
    }
}
