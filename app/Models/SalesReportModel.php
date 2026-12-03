<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Prepared reporting queries for completed, paid, non-returned sales lines and aggregated export costs.
 */
final class SalesReportModel
{
    /**
     * Fetches all order_items for currently completed+paid non-returned orders in [fromInclusive, toExclusive).
     */
    public static function qualifyingOrderLines(string $fromStart, string $toExclusive, string $channel = ''): array
    {
        [$whereSql, $params] = self::orderFilterSql('o', $fromStart, $toExclusive, $channel);

        return Database::fetchAll(
            "SELECT
                o.id AS order_id,
                o.order_code,
                o.order_channel,
                o.discount_amount AS order_discount_amount,
                o.completed_at,
                oi.id AS order_item_id,
                oi.variant_id,
                oi.sku_snapshot,
                oi.product_name_snapshot,
                oi.product_type_snapshot,
                oi.quantity,
                oi.line_total,
                p.category_id,
                p.brand_id,
                c.name AS category_name,
                c.is_active AS category_active,
                cp.name AS category_parent_name,
                b.name AS brand_name,
                b.is_active AS brand_active
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             LEFT JOIN product_variants pv ON pv.id = oi.variant_id
             LEFT JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN categories cp ON cp.id = c.parent_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE {$whereSql}
             ORDER BY o.id ASC, oi.id ASC",
            $params
        );
    }

    /**
     * Aggregates order_sale receipt lines by direct order_item_id before combining with sale lines.
     */
    public static function directCostsByOrderItem(string $fromStart, string $toExclusive, string $channel = ''): array
    {
        [$whereSql, $params] = self::orderFilterSql('o', $fromStart, $toExclusive, $channel);

        $rows = Database::fetchAll(
            "SELECT
                iri.order_item_id,
                COUNT(*) AS receipt_line_count,
                SUM(iri.quantity) AS exported_qty,
                SUM(iri.line_total) AS cost_total
             FROM orders o
             JOIN inventory_receipts ir
               ON ir.order_id = o.id
              AND ir.reason = 'order_sale'
             JOIN inventory_receipt_items iri
               ON iri.receipt_id = ir.id
              AND iri.order_item_id IS NOT NULL
             WHERE {$whereSql}
             GROUP BY iri.order_item_id",
            $params
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['order_item_id']] = [
                'receipt_line_count' => (int) $row['receipt_line_count'],
                'exported_qty' => (int) $row['exported_qty'],
                'cost_total' => (string) $row['cost_total'],
            ];
        }
        return $map;
    }

    /**
     * Aggregates order_sale receipt lines by order_item_component_id first, then rolls up per bundle order_item_id.
     */
    public static function bundleCostsByOrderItem(string $fromStart, string $toExclusive, string $channel = ''): array
    {
        [$whereOuter, $paramsOuter] = self::orderFilterSql('o', $fromStart, $toExclusive, $channel);
        [$whereInner, $paramsInner] = self::orderFilterSql('o2', $fromStart, $toExclusive, $channel);

        $rows = Database::fetchAll(
            "SELECT
                oic.order_item_id,
                COUNT(*) AS component_count,
                SUM(
                    CASE
                        WHEN COALESCE(ri_agg.receipt_line_count, 0) > 0
                         AND COALESCE(ri_agg.exported_qty, 0) = oic.quantity
                        THEN 1 ELSE 0
                    END
                ) AS complete_component_count,
                COALESCE(SUM(COALESCE(ri_agg.cost_total, 0)), 0) AS cost_total
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             JOIN order_item_components oic ON oic.order_item_id = oi.id
             LEFT JOIN (
                 SELECT
                     iri.order_item_component_id,
                     COUNT(*) AS receipt_line_count,
                     SUM(iri.quantity) AS exported_qty,
                     SUM(iri.line_total) AS cost_total
                 FROM orders o2
                 JOIN inventory_receipts ir
                   ON ir.order_id = o2.id
                  AND ir.reason = 'order_sale'
                 JOIN inventory_receipt_items iri
                   ON iri.receipt_id = ir.id
                  AND iri.order_item_component_id IS NOT NULL
                 WHERE {$whereInner}
                 GROUP BY iri.order_item_component_id
             ) ri_agg ON ri_agg.order_item_component_id = oic.id
             WHERE {$whereOuter}
             GROUP BY oic.order_item_id",
            array_merge($paramsInner, $paramsOuter)
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['order_item_id']] = [
                'component_count' => (int) $row['component_count'],
                'complete_component_count' => (int) $row['complete_component_count'],
                'cost_total' => (string) $row['cost_total'],
            ];
        }
        return $map;
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private static function orderFilterSql(string $alias, string $fromStart, string $toExclusive, string $channel): array
    {
        $where = [
            "{$alias}.completed_at IS NOT NULL",
            "{$alias}.completed_at >= ?",
            "{$alias}.completed_at < ?",
            "{$alias}.order_status = 'completed'",
            "{$alias}.payment_status = 'paid'",
            "NOT EXISTS (SELECT 1 FROM inventory_receipts ir_ret WHERE ir_ret.order_id = {$alias}.id AND ir_ret.reason = 'customer_return')",
            "NOT EXISTS (SELECT 1 FROM financial_transactions ft_ref WHERE ft_ref.order_id = {$alias}.id AND ft_ref.category = 'order_refund')",
        ];
        $params = [$fromStart, $toExclusive];

        if ($channel !== '') {
            $where[] = "{$alias}.order_channel = ?";
            $params[] = $channel;
        }

        return [implode(' AND ', $where), $params];
    }
}
