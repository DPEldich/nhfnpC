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
}
