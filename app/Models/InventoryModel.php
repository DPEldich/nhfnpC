<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class InventoryModel
{
    public static function receipts(): array
    {
        $rows = Database::fetchAll('SELECT * FROM inventory_receipts ORDER BY id ASC');
        return array_map(self::normalizeReceipt(...), $rows);
    }

    public static function findReceiptById(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = Database::fetchOne("SELECT * FROM inventory_receipts WHERE id = ?{$lock}", [$id]);
        return $row ? self::normalizeReceipt($row) : null;
    }

    public static function receiptDetailById(int $receiptId): ?array
    {
        if ($receiptId <= 0) {
            return null;
        }
        $header = Database::fetchOne(
            "SELECT ir.*,
                    sup.code AS supplier_code, sup.company_name AS supplier_name,
                    o.order_code, o.order_channel, o.order_status, o.payment_status,
                    rev.receipt_code AS reversal_receipt_code
             FROM inventory_receipts ir
             LEFT JOIN suppliers sup ON sup.id = ir.supplier_id
             LEFT JOIN orders o ON o.id = ir.order_id
             LEFT JOIN inventory_receipts rev ON rev.id = ir.reversal_of_id
             WHERE ir.id = ?
             LIMIT 1",
            [$receiptId]
        );
        if (!$header) {
            return null;
        }
        $receipt = self::normalizeReceipt($header);
        $receipt['supplier_code'] = $header['supplier_code'] ?? null;
        $receipt['supplier_name'] = $header['supplier_name'] ?? null;
        $receipt['order_code'] = $header['order_code'] ?? null;
        $receipt['order_channel'] = $header['order_channel'] ?? null;
        $receipt['order_status'] = $header['order_status'] ?? null;
        $receipt['payment_status'] = $header['payment_status'] ?? null;
        $receipt['reversal_receipt_code'] = $header['reversal_receipt_code'] ?? null;

        $items = Database::fetchAll(
            "SELECT iri.id, iri.receipt_id, iri.variant_id, iri.origin_item_id,
                    iri.order_item_id, iri.order_item_component_id,
                    iri.quantity, iri.unit_cost, iri.line_total,
                    pv.sku, pv.variant_name, p.name AS product_name,
                    oic.slot_type, oi_comp.sku_snapshot AS parent_sku
             FROM inventory_receipt_items iri
             JOIN product_variants pv ON pv.id = iri.variant_id
             JOIN products p ON p.id = pv.product_id
             LEFT JOIN order_item_components oic ON oic.id = iri.order_item_component_id
             LEFT JOIN order_items oi_comp ON oi_comp.id = oic.order_item_id
             WHERE iri.receipt_id = ?
             ORDER BY iri.id ASC",
            [$receiptId]
        );

        $itemIds = array_map(static fn ($r) => (int) $r['id'], $items);
        $serialsByItem = [];
        if ($itemIds) {
            $in = implode(',', array_fill(0, count($itemIds), '?'));
            foreach (Database::fetchAll(
                "SELECT iris.receipt_item_id, ps.id AS serial_id, ps.serial_code, ps.status
                 FROM inventory_receipt_item_serials iris
                 JOIN product_serials ps ON ps.id = iris.serial_id
                 WHERE iris.receipt_item_id IN ({$in})
                 ORDER BY ps.id ASC",
                $itemIds
            ) as $sr) {
                $serialsByItem[(int) $sr['receipt_item_id']][] = [
                    'id' => (int) $sr['serial_id'],
                    'serial_code' => (string) $sr['serial_code'],
                    'status' => (string) $sr['status'],
                ];
            }
        }

        $receipt['items'] = array_map(static function (array $row) use ($serialsByItem): array {
            $id = (int) $row['id'];
            $cost = (float) $row['unit_cost'];
            $line = (float) $row['line_total'];
            return [
                'id' => $id,
                'variant_id' => (int) $row['variant_id'],
                'sku' => (string) $row['sku'],
                'variant_name' => (string) ($row['variant_name'] ?? ''),
                'product_name' => (string) $row['product_name'],
                'quantity' => (int) $row['quantity'],
                'unit_cost' => floor($cost) == $cost ? (int) $cost : $cost,
                'line_total' => floor($line) == $line ? (int) $line : $line,
                'parent_sku' => $row['parent_sku'] ?? null,
                'slot_type' => $row['slot_type'] ?? null,
                'serials' => $serialsByItem[$id] ?? [],
            ];
        }, $items);

        return $receipt;
    }

    public static function lockSaleReceiptForOrder(int $orderId): ?array
    {
        $row = Database::fetchOne(
            "SELECT * FROM inventory_receipts
             WHERE order_id = ? AND receipt_type = 'export' AND reason = 'order_sale'
             FOR UPDATE",
            [$orderId]
        );
        return $row ? self::normalizeReceipt($row) : null;
    }

    public static function createReceipt(array $data): int
    {
        Database::execute(
            'INSERT INTO inventory_receipts (receipt_code, receipt_type, reason, supplier_id, order_id, reversal_of_id, created_by, total_amount, note, receipt_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['receipt_code'], $data['receipt_type'], $data['reason'],
                $data['supplier_id'] ?? null, $data['order_id'] ?? null, $data['reversal_of_id'] ?? null,
                $data['created_by'], $data['total_amount'] ?? 0, $data['note'] ?? null,
                $data['receipt_date'] ?? date('Y-m-d H:i:s'),
            ]
        );
        return Database::lastInsertId();
    }

    public static function addReceiptItem(array $data): int
    {
        $qty = (int) $data['quantity'];
        $cost = (float) ($data['unit_cost'] ?? 0);
        $total = $cost * $qty;
        Database::execute(
            'INSERT INTO inventory_receipt_items (receipt_id, variant_id, origin_item_id, order_item_id, order_item_component_id, quantity, unit_cost, line_total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['receipt_id'], $data['variant_id'], $data['origin_item_id'] ?? null,
                $data['order_item_id'] ?? null, $data['order_item_component_id'] ?? null,
                $qty, $cost, $total,
            ]
        );
        return Database::lastInsertId();
    }

    public static function attachReceiptSerial(int $receiptItemId, int $serialId, int $variantId): void
    {
        Database::execute(
            'INSERT INTO inventory_receipt_item_serials (receipt_item_id, serial_id, variant_id) VALUES (?, ?, ?)',
            [$receiptItemId, $serialId, $variantId]
        );
    }

    /**
     * Lock import lots for a non-serial variant in FIFO order (id ASC) under READ COMMITTED
     * and compute remaining balance via one grouped sum query after deterministic locks.
     */
    public static function lockAvailableLotsFifo(int $variantId): array
    {
        $lots = Database::fetchAll(
            "SELECT iri.id, iri.variant_id, iri.quantity, iri.unit_cost, ir.supplier_id
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             WHERE iri.variant_id = ? AND ir.reason = 'supplier_import'
             ORDER BY iri.id ASC
             FOR UPDATE",
            [$variantId]
        );
        if (!$lots) {
            return [];
        }
        $lotIds = array_map(static fn ($l) => (int) $l['id'], $lots);
        $in = implode(',', array_fill(0, count($lotIds), '?'));
        $aggRows = Database::fetchAll(
            "SELECT iri.origin_item_id,
                    COALESCE(SUM(CASE WHEN ir.reason = 'order_sale' THEN iri.quantity ELSE 0 END), 0) AS exported_qty,
                    COALESCE(SUM(CASE WHEN ir.reason = 'customer_return' THEN iri.quantity ELSE 0 END), 0) AS returned_qty
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             WHERE iri.origin_item_id IN ({$in})
               AND ir.reason IN ('order_sale', 'customer_return')
             GROUP BY iri.origin_item_id",
            $lotIds
        );
        $agg = [];
        foreach ($aggRows as $r) {
            $agg[(int) $r['origin_item_id']] = [
                'exported' => (int) $r['exported_qty'],
                'returned' => (int) $r['returned_qty'],
            ];
        }
        $out = [];
        foreach ($lots as $lot) {
            $lotId = (int) $lot['id'];
            $exported = $agg[$lotId]['exported'] ?? 0;
            $returned = $agg[$lotId]['returned'] ?? 0;
            $remaining = (int) $lot['quantity'] - $exported + $returned;
            if ($remaining > 0) {
                $out[] = [
                    'id' => $lotId,
                    'variant_id' => (int) $lot['variant_id'],
                    'supplier_id' => (int) $lot['supplier_id'],
                    'unit_cost' => (float) $lot['unit_cost'],
                    'remaining' => $remaining,
                ];
            }
        }
        return $out;
    }

    public static function receiptCodesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        return array_column(
            Database::fetchAll("SELECT id, receipt_code FROM inventory_receipts WHERE id IN ({$in})", $ids),
            'receipt_code',
            'id'
        );
    }

    public static function saleReceiptLineById(int $receiptItemId): ?array
    {
        $rows = self::saleReceiptLines(null, $receiptItemId);
        return $rows[0] ?? null;
    }

    public static function eligibleSaleLinesByReceiptCode(string $receiptCode): array
    {
        $receiptCode = trim($receiptCode);
        if ($receiptCode === '') {
            return [];
        }
        $rows = Database::fetchAll(
            "SELECT iri.id AS receipt_item_id, iri.receipt_id, ir.order_id,
                    iri.order_item_id, iri.order_item_component_id, iri.variant_id,
                    iri.quantity, iri.origin_item_id, iri.unit_cost,
                    iris.serial_id,
                    COALESCE(ps.supplier_id, ir_orig.supplier_id) AS supplier_id
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             JOIN orders o ON o.id = ir.order_id
             LEFT JOIN inventory_receipt_item_serials iris ON iris.receipt_item_id = iri.id
             LEFT JOIN product_serials ps ON ps.id = iris.serial_id
             LEFT JOIN inventory_receipt_items iri_orig ON iri_orig.id = iri.origin_item_id
             LEFT JOIN inventory_receipts ir_orig ON ir_orig.id = iri_orig.receipt_id
             WHERE ir.receipt_code = ?
               AND ir.reason = 'order_sale'
               AND o.order_status = 'completed'
               AND o.payment_status = 'paid'
             ORDER BY iri.id ASC, iris.serial_id ASC",
            [$receiptCode]
        );
        return self::indexIntakeLines($rows);
    }

    public static function recentSaleLinesForIntake(int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $rows = Database::fetchAll(
            "SELECT iri.id AS receipt_item_id, iri.receipt_id, ir.order_id,
                    iri.order_item_id, iri.order_item_component_id, iri.variant_id,
                    iri.quantity, iri.origin_item_id, iri.unit_cost,
                    iris.serial_id,
                    COALESCE(ps.supplier_id, ir_orig.supplier_id) AS supplier_id
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             JOIN orders o ON o.id = ir.order_id
             LEFT JOIN inventory_receipt_item_serials iris ON iris.receipt_item_id = iri.id
             LEFT JOIN product_serials ps ON ps.id = iris.serial_id
             LEFT JOIN inventory_receipt_items iri_orig ON iri_orig.id = iri.origin_item_id
             LEFT JOIN inventory_receipts ir_orig ON ir_orig.id = iri_orig.receipt_id
             WHERE ir.reason = 'order_sale'
               AND o.order_status = 'completed'
               AND o.payment_status = 'paid'
             ORDER BY iri.id DESC, iris.serial_id ASC
             LIMIT {$limit}"
        );
        return self::indexIntakeLines($rows);
    }

    private static function indexIntakeLines(array $rows): array
    {
        $byItem = [];
        foreach ($rows as $r) {
            $itemId = (int) $r['receipt_item_id'];
            if (!isset($byItem[$itemId])) {
                $byItem[$itemId] = [
                    'receipt_item_id' => $itemId,
                    'receipt_id' => (int) $r['receipt_id'],
                    'order_id' => (int) $r['order_id'],
                    'order_item_id' => $r['order_item_id'] === null ? null : (int) $r['order_item_id'],
                    'order_item_component_id' => $r['order_item_component_id'] === null ? null : (int) $r['order_item_component_id'],
                    'variant_id' => (int) $r['variant_id'],
                    'quantity' => (int) $r['quantity'],
                    'origin_item_id' => $r['origin_item_id'] === null ? null : (int) $r['origin_item_id'],
                    'unit_cost' => (float) $r['unit_cost'],
                    'serial_id' => $r['serial_id'] === null ? null : (int) $r['serial_id'],
                    'supplier_id' => $r['supplier_id'] === null ? null : (int) $r['supplier_id'],
                ];
            }
        }
        return $byItem;
    }

    /**
     * Expanded order_sale receipt lines (one row per serial if serialized, or one row per lot if non-serial),
     * matching the exact shape used by WarrantyService, WarrantyDesk, and OrderInventory::receiveReturn.
     */
    public static function saleReceiptLines(?int $orderId = null, ?int $receiptItemId = null, bool $forUpdate = false): array
    {
        $where = ["ir.reason = 'order_sale'"];
        $params = [];
        if ($orderId !== null) {
            $where[] = 'ir.order_id = ?';
            $params[] = $orderId;
        }
        if ($receiptItemId !== null) {
            $where[] = 'iri.id = ?';
            $params[] = $receiptItemId;
        }
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $rows = Database::fetchAll(
            'SELECT iri.id AS receipt_item_id, iri.receipt_id, ir.order_id,
                    iri.order_item_id, iri.order_item_component_id, iri.variant_id,
                    iri.quantity, iri.origin_item_id, iri.unit_cost,
                    iris.serial_id,
                    COALESCE(ps.supplier_id, ir_orig.supplier_id) AS supplier_id
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             LEFT JOIN inventory_receipt_item_serials iris ON iris.receipt_item_id = iri.id
             LEFT JOIN product_serials ps ON ps.id = iris.serial_id
             LEFT JOIN inventory_receipt_items iri_orig ON iri_orig.id = iri.origin_item_id
             LEFT JOIN inventory_receipts ir_orig ON ir_orig.id = iri_orig.receipt_id
             WHERE ' . implode(' AND ', $where) . "
             ORDER BY iri.id ASC, iris.serial_id ASC{$lock}",
            $params
        );
        return array_map(static fn (array $r) => [
            'receipt_item_id' => (int) $r['receipt_item_id'],
            'receipt_id' => (int) $r['receipt_id'],
            'order_id' => (int) $r['order_id'],
            'order_item_id' => $r['order_item_id'] === null ? null : (int) $r['order_item_id'],
            'order_item_component_id' => $r['order_item_component_id'] === null ? null : (int) $r['order_item_component_id'],
            'variant_id' => (int) $r['variant_id'],
            'quantity' => (int) $r['quantity'],
            'origin_item_id' => $r['origin_item_id'] === null ? null : (int) $r['origin_item_id'],
            'unit_cost' => (float) $r['unit_cost'],
            'serial_id' => $r['serial_id'] === null ? null : (int) $r['serial_id'],
            'supplier_id' => $r['supplier_id'] === null ? null : (int) $r['supplier_id'],
        ], $rows);
    }

    public static function saleLineForSerial(int $serialId): ?array
    {
        $row = Database::fetchOne(
            "SELECT iri.id AS receipt_item_id, iri.receipt_id, ir.order_id,
                    iri.order_item_id, iri.order_item_component_id, iri.variant_id,
                    iri.quantity, iri.origin_item_id, iri.unit_cost,
                    iris.serial_id, ps.supplier_id
             FROM inventory_receipt_item_serials iris
             JOIN inventory_receipt_items iri ON iri.id = iris.receipt_item_id
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             JOIN product_serials ps ON ps.id = iris.serial_id
             WHERE iris.serial_id = ? AND ir.reason = 'order_sale'
             ORDER BY iri.id DESC LIMIT 1",
            [$serialId]
        );
        if (!$row) {
            return null;
        }
        return [
            'receipt_item_id' => (int) $row['receipt_item_id'],
            'receipt_id' => (int) $row['receipt_id'],
            'order_id' => (int) $row['order_id'],
            'order_item_id' => $row['order_item_id'] === null ? null : (int) $row['order_item_id'],
            'order_item_component_id' => $row['order_item_component_id'] === null ? null : (int) $row['order_item_component_id'],
            'variant_id' => (int) $row['variant_id'],
            'quantity' => (int) $row['quantity'],
            'origin_item_id' => $row['origin_item_id'] === null ? null : (int) $row['origin_item_id'],
            'unit_cost' => (float) $row['unit_cost'],
            'serial_id' => (int) $row['serial_id'],
            'supplier_id' => (int) $row['supplier_id'],
        ];
    }

    public static function lockReceiptItem(int $receiptItemId): ?array
    {
        return Database::fetchOne(
            "SELECT iri.*, ir.order_id, ir.reason
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             WHERE iri.id = ? AND ir.reason = 'order_sale'
             FOR UPDATE",
            [$receiptItemId]
        );
    }

    private static function normalizeReceipt(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['supplier_id'] = $row['supplier_id'] === null ? null : (int) $row['supplier_id'];
        $row['order_id'] = $row['order_id'] === null ? null : (int) $row['order_id'];
        $row['reversal_of_id'] = $row['reversal_of_id'] === null ? null : (int) $row['reversal_of_id'];
        $row['created_by'] = $row['created_by'] === null ? null : (int) $row['created_by'];
        $f = (float) $row['total_amount'];
        $row['total_amount'] = floor($f) == $f ? (int) $f : $f;
        return $row;
    }

    /**
     * Counts active sellable SKUs (including dynamic prebuilt PCs) with available stock in [$min, $max].
     */
    public static function countSellableLowStock(int $min = 1, int $max = 5): int
    {
        $min = max(0, $min);
        $max = max($min, $max);
        $q = self::sellableStockQuery('', 'low', '', $min, $max);
        return (int) Database::fetchValue(
            "SELECT COUNT(*) {$q['from']} {$q['where']}",
            $q['params']
        );
    }

    /**
     * Lists active sellable SKUs sorted stably by available quantity ASC then SKU ASC.
     */
    public static function sellableStockPaginated(
        string $search = '',
        string $stockFilter = '',
        string $productType = '',
        int $min = 1,
        int $max = 5,
        int $page = 1,
        int $perPage = 25
    ): array {
        $perPage = max(1, min(500, $perPage));
        $page = max(1, $page);
        $q = self::sellableStockQuery($search, $stockFilter, $productType, $min, $max);
        $total = (int) Database::fetchValue(
            "SELECT COUNT(*) {$q['from']} {$q['where']}",
            $q['params']
        );
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $rows = $total === 0 ? [] : Database::fetchAll(
            "SELECT {$q['select']} {$q['from']} {$q['where']}
             ORDER BY available_qty ASC, pv.sku ASC, pv.id ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $q['params']
        );
        return [
            'rows' => array_map(self::normalizeStockRow(...), $rows),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Returns a prepared statement streaming all matching sellable stock rows without pagination.
     */
    public static function sellableStockStatement(
        string $search = '',
        string $stockFilter = '',
        string $productType = '',
        int $min = 1,
        int $max = 5
    ): \PDOStatement {
        $q = self::sellableStockQuery($search, $stockFilter, $productType, $min, $max);
        return Database::statement(
            "SELECT {$q['select']} {$q['from']} {$q['where']}
             ORDER BY available_qty ASC, pv.sku ASC, pv.id ASC",
            $q['params']
        );
    }

    public static function normalizeStockRow(array $row): array
    {
        return [
            'variant_id' => (int) $row['variant_id'],
            'product_id' => (int) $row['product_id'],
            'sku' => (string) $row['sku'],
            'product_name' => (string) $row['product_name'],
            'variant_name' => (string) ($row['variant_name'] ?? ''),
            'product_type' => (string) $row['product_type'],
            'category_name' => (string) ($row['category_name'] ?? ''),
            'brand_name' => (string) ($row['brand_name'] ?? ''),
            'raw_stock_qty' => (int) $row['raw_stock_qty'],
            'available_qty' => max(0, (int) $row['available_qty']),
            'bom_count' => (int) ($row['bom_count'] ?? 0),
        ];
    }

    private static function sellableStockQuery(
        string $search,
        string $stockFilter,
        string $productType,
        int $min,
        int $max
    ): array {
        $availExpr = "CAST((CASE
            WHEN p.product_type = 'prebuilt_pc' THEN COALESCE(bom.buildable_qty, 0)
            ELSE GREATEST(0, pv.stock_quantity)
        END) AS SIGNED)";

        $select = "pv.id AS variant_id,
            p.id AS product_id,
            pv.sku,
            p.name AS product_name,
            pv.variant_name,
            p.product_type,
            c.name AS category_name,
            b.name AS brand_name,
            pv.stock_quantity AS raw_stock_qty,
            COALESCE(bom.component_count, 0) AS bom_count,
            {$availExpr} AS available_qty";

        $from = "FROM product_variants pv
            JOIN products p ON p.id = pv.product_id
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            LEFT JOIN (
                SELECT
                    pbi.prebuilt_variant_id,
                    COUNT(*) AS component_count,
                    MIN(
                        CASE
                            WHEN cp.deleted_at IS NULL
                                 AND cp.is_active = 1
                                 AND cpv.is_active = 1
                                 AND cp.product_type = 'component'
                                 AND pbi.quantity > 0
                            THEN FLOOR(GREATEST(0, cpv.stock_quantity) / pbi.quantity)
                            ELSE 0
                        END
                    ) AS buildable_qty
                FROM pc_prebuilt_items pbi
                JOIN product_variants cpv ON cpv.id = pbi.component_variant_id
                JOIN products cp ON cp.id = cpv.product_id
                GROUP BY pbi.prebuilt_variant_id
            ) bom ON bom.prebuilt_variant_id = pv.id";

        $where = [
            'p.deleted_at IS NULL',
            'p.is_active = 1',
            'pv.is_active = 1',
            "NOT (LOWER(COALESCE(b.slug, '')) = 'ttgshop' OR LOWER(COALESCE(b.name, '')) = 'ttgshop' OR UPPER(pv.sku) LIKE 'TTG-%')",
        ];
        $params = [];

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = '(pv.sku LIKE ? OR p.name LIKE ? OR pv.variant_name LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($productType !== '') {
            $where[] = 'p.product_type = ?';
            $params[] = $productType;
        }

        if ($stockFilter === 'low') {
            $where[] = "{$availExpr} BETWEEN ? AND ?";
            $params[] = max(0, $min);
            $params[] = max($min, $max);
        } elseif ($stockFilter === 'out') {
            $where[] = "{$availExpr} <= 0";
        } elseif ($stockFilter === 'in') {
            $where[] = "{$availExpr} > 0";
        }

        return [
            'select' => $select,
            'from' => $from,
            'where' => 'WHERE ' . implode(' AND ', $where),
            'params' => $params,
        ];
    }
}
