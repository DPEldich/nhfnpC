<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Narrow read-only PDO queries for exact serial lifecycle tracing (no PII or tokens selected).
 */
final class SerialTraceModel
{
    public static function findTargetByCode(string $serialCode): ?array
    {
        $row = Database::fetchOne(
            'SELECT ps.id, ps.serial_code, ps.variant_id, ps.supplier_id, ps.import_receipt_id,
                    ps.order_item_id, ps.order_item_component_id, ps.status,
                    ps.warranty_start_date, ps.warranty_end_date, ps.reservation_history,
                    ps.created_at, ps.updated_at,
                    pv.sku, pv.variant_name,
                    p.id AS product_id, p.name AS product_name, p.slug AS product_slug, p.warranty_months,
                    sup.code AS supplier_code, sup.company_name AS supplier_name
             FROM product_serials ps
             JOIN product_variants pv ON pv.id = ps.variant_id
             JOIN products p ON p.id = pv.product_id
             JOIN suppliers sup ON sup.id = ps.supplier_id
             WHERE ps.serial_code = ?
             LIMIT 1',
            [$serialCode]
        );
        return $row ? self::normalizeSerial($row) : null;
    }

    public static function serialsByIds(array $serialIds): array
    {
        $ids = self::positiveIds($serialIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT ps.id, ps.serial_code, ps.variant_id, ps.supplier_id, ps.import_receipt_id,
                    ps.order_item_id, ps.order_item_component_id, ps.status,
                    ps.warranty_start_date, ps.warranty_end_date, ps.reservation_history,
                    ps.created_at, ps.updated_at,
                    pv.sku, pv.variant_name,
                    p.id AS product_id, p.name AS product_name, p.slug AS product_slug, p.warranty_months,
                    sup.code AS supplier_code, sup.company_name AS supplier_name
             FROM product_serials ps
             JOIN product_variants pv ON pv.id = ps.variant_id
             JOIN products p ON p.id = pv.product_id
             JOIN suppliers sup ON sup.id = ps.supplier_id
             WHERE ps.id IN ({$in})
             ORDER BY ps.id ASC",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $norm = self::normalizeSerial($row);
            $out[$norm['id']] = $norm;
        }
        return $out;
    }

    public static function claimsConnectedToSerials(array $serialIds): array
    {
        $ids = self::positiveIds($serialIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT wc.id, wc.claim_code, wc.sale_receipt_item_id, wc.variant_id,
                    wc.serial_id, wc.received_by_staff_id, wc.supplier_id,
                    wc.issue_description, wc.status, wc.staff_note, wc.supplier_note,
                    wc.replacement_serial_id, wc.created_at, wc.updated_at,
                    sup.code AS supplier_code, sup.company_name AS supplier_name
             FROM warranty_claims wc
             JOIN suppliers sup ON sup.id = wc.supplier_id
             WHERE wc.serial_id IN ({$in}) OR wc.replacement_serial_id IN ({$in})
             ORDER BY wc.id ASC",
            array_merge($ids, $ids)
        );
        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['sale_receipt_item_id'] = (int) $row['sale_receipt_item_id'];
            $row['variant_id'] = (int) $row['variant_id'];
            $row['serial_id'] = $row['serial_id'] === null ? null : (int) $row['serial_id'];
            $row['received_by_staff_id'] = $row['received_by_staff_id'] === null ? null : (int) $row['received_by_staff_id'];
            $row['supplier_id'] = (int) $row['supplier_id'];
            $row['replacement_serial_id'] = $row['replacement_serial_id'] === null ? null : (int) $row['replacement_serial_id'];
            return $row;
        }, $rows);
    }

    public static function receiptMovementsForSerialIds(array $serialIds): array
    {
        $ids = self::positiveIds($serialIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT iris.serial_id, iris.receipt_item_id, iris.variant_id,
                    iri.receipt_id, iri.origin_item_id, iri.order_item_id, iri.order_item_component_id,
                    iri.quantity, iri.unit_cost, iri.line_total,
                    ir.receipt_code, ir.receipt_type, ir.reason, ir.supplier_id, ir.order_id,
                    ir.reversal_of_id, ir.note AS receipt_note, ir.receipt_date,
                    sup.code AS supplier_code, sup.company_name AS supplier_name,
                    pv.sku, pv.variant_name, p.name AS product_name
             FROM inventory_receipt_item_serials iris
             JOIN inventory_receipt_items iri ON iri.id = iris.receipt_item_id
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             LEFT JOIN suppliers sup ON sup.id = ir.supplier_id
             JOIN product_variants pv ON pv.id = iri.variant_id
             JOIN products p ON p.id = pv.product_id
             WHERE iris.serial_id IN ({$in})
             ORDER BY ir.receipt_date ASC, ir.id ASC, iri.id ASC, iris.serial_id ASC",
            $ids
        );
        return array_map(static function (array $row): array {
            $row['serial_id'] = (int) $row['serial_id'];
            $row['receipt_item_id'] = (int) $row['receipt_item_id'];
            $row['variant_id'] = (int) $row['variant_id'];
            $row['receipt_id'] = (int) $row['receipt_id'];
            $row['origin_item_id'] = $row['origin_item_id'] === null ? null : (int) $row['origin_item_id'];
            $row['order_item_id'] = $row['order_item_id'] === null ? null : (int) $row['order_item_id'];
            $row['order_item_component_id'] = $row['order_item_component_id'] === null ? null : (int) $row['order_item_component_id'];
            $row['quantity'] = (int) $row['quantity'];
            $row['supplier_id'] = $row['supplier_id'] === null ? null : (int) $row['supplier_id'];
            $row['order_id'] = $row['order_id'] === null ? null : (int) $row['order_id'];
            $row['reversal_of_id'] = $row['reversal_of_id'] === null ? null : (int) $row['reversal_of_id'];
            return $row;
        }, $rows);
    }

    public static function receiptsByIds(array $receiptIds): array
    {
        $ids = self::positiveIds($receiptIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT ir.id, ir.receipt_code, ir.receipt_type, ir.reason, ir.supplier_id, ir.order_id,
                    ir.reversal_of_id, ir.note AS receipt_note, ir.receipt_date,
                    sup.code AS supplier_code, sup.company_name AS supplier_name
             FROM inventory_receipts ir
             LEFT JOIN suppliers sup ON sup.id = ir.supplier_id
             WHERE ir.id IN ({$in})
             ORDER BY ir.id ASC",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $row['id'] = $id;
            $row['supplier_id'] = $row['supplier_id'] === null ? null : (int) $row['supplier_id'];
            $row['order_id'] = $row['order_id'] === null ? null : (int) $row['order_id'];
            $row['reversal_of_id'] = $row['reversal_of_id'] === null ? null : (int) $row['reversal_of_id'];
            $out[$id] = $row;
        }
        return $out;
    }

    public static function saleReceiptItemsByIds(array $receiptItemIds): array
    {
        $ids = self::positiveIds($receiptItemIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT iri.id AS receipt_item_id, iri.receipt_id, iri.variant_id,
                    iri.order_item_id, iri.order_item_component_id, iri.quantity, iri.unit_cost,
                    ir.receipt_code, ir.receipt_type, ir.reason, ir.order_id, ir.note AS receipt_note, ir.receipt_date,
                    pv.sku, pv.variant_name, p.name AS product_name
             FROM inventory_receipt_items iri
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             JOIN product_variants pv ON pv.id = iri.variant_id
             JOIN products p ON p.id = pv.product_id
             WHERE iri.id IN ({$in})
             ORDER BY iri.id ASC",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['receipt_item_id'];
            $row['receipt_item_id'] = $id;
            $row['receipt_id'] = (int) $row['receipt_id'];
            $row['variant_id'] = (int) $row['variant_id'];
            $row['order_item_id'] = $row['order_item_id'] === null ? null : (int) $row['order_item_id'];
            $row['order_item_component_id'] = $row['order_item_component_id'] === null ? null : (int) $row['order_item_component_id'];
            $row['quantity'] = (int) $row['quantity'];
            $row['order_id'] = $row['order_id'] === null ? null : (int) $row['order_id'];
            $out[$id] = $row;
        }
        return $out;
    }

    public static function orderItemsByIds(array $orderItemIds): array
    {
        $ids = self::positiveIds($orderItemIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT id, order_id, variant_id, product_type_snapshot, product_name_snapshot, sku_snapshot, quantity, warranty_months
             FROM order_items
             WHERE id IN ({$in})",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $row['id'] = $id;
            $row['order_id'] = (int) $row['order_id'];
            $row['variant_id'] = (int) $row['variant_id'];
            $row['quantity'] = (int) $row['quantity'];
            $row['warranty_months'] = (int) $row['warranty_months'];
            $out[$id] = $row;
        }
        return $out;
    }

    public static function orderComponentsByIds(array $componentIds): array
    {
        $ids = self::positiveIds($componentIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT oic.id, oic.order_item_id, oic.component_variant_id, oic.slot_type,
                    oic.component_name_snapshot, oic.sku_snapshot, oic.quantity, oic.warranty_months,
                    oi.order_id, oi.product_name_snapshot AS parent_product_name, oi.sku_snapshot AS parent_sku
             FROM order_item_components oic
             JOIN order_items oi ON oi.id = oic.order_item_id
             WHERE oic.id IN ({$in})",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $row['id'] = $id;
            $row['order_item_id'] = (int) $row['order_item_id'];
            $row['component_variant_id'] = (int) $row['component_variant_id'];
            $row['order_id'] = (int) $row['order_id'];
            $row['quantity'] = (int) $row['quantity'];
            $row['warranty_months'] = (int) $row['warranty_months'];
            $out[$id] = $row;
        }
        return $out;
    }

    public static function ordersByIds(array $orderIds): array
    {
        $ids = self::positiveIds($orderIds);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT o.id, o.order_code, o.order_channel, o.payment_method, o.payment_status,
                    o.order_status, o.paid_at, o.completed_at, o.created_at,
                    (SELECT ir.id FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS return_receipt_id,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             WHERE o.id IN ({$in})",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $row['id'] = $id;
            $row['return_receipt_id'] = $row['return_receipt_id'] === null ? null : (int) $row['return_receipt_id'];
            $out[$id] = $row;
        }
        return $out;
    }

    private static function positiveIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($v) => $v > 0)));
    }

    private static function normalizeSerial(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['variant_id'] = (int) $row['variant_id'];
        $row['supplier_id'] = (int) $row['supplier_id'];
        $row['import_receipt_id'] = (int) $row['import_receipt_id'];
        $row['order_item_id'] = $row['order_item_id'] === null ? null : (int) $row['order_item_id'];
        $row['order_item_component_id'] = $row['order_item_component_id'] === null ? null : (int) $row['order_item_component_id'];
        $row['product_id'] = (int) $row['product_id'];
        $row['warranty_months'] = (int) $row['warranty_months'];
        $row['reservation_history'] = array_key_exists('reservation_history', $row) ? $row['reservation_history'] : null;
        return $row;
    }
}
