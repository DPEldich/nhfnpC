<?php
declare(strict_types=1);

namespace App\Data;

/** Project checkout snapshots and committed order operations onto the shared demo tables. */
final class OrderBook
{
    public static function checkoutRows(string $table): array
    {
        $nextOrder = max(array_column(MockData::seed('orders'), 'id'));
        $nextItem = max(array_column(MockData::seed('order_items'), 'id'));
        $nextPart = max(array_column(MockData::seed('order_item_components'), 'id'));
        $rows = [];
        foreach (DemoStore::rows('orders') as $order) {
            $order['id'] = ++$nextOrder;
            foreach ($order['items'] as $item) {
                $item['id'] = ++$nextItem;
                $item['order_id'] = $order['id'];
                foreach ($item['components'] as $part) {
                    $part['id'] = ++$nextPart;
                    $part['order_item_id'] = $item['id'];
                    if ($table === 'order_item_components') $rows[] = $part;
                }
                unset($item['components']);
                if ($table === 'order_items') $rows[] = $item;
            }
            unset($order['items'], $order['token']);
            if ($table === 'orders') $rows[] = $order;
        }
        return $rows;
    }

    public static function project(string $table, array $rows): array
    {
        $state = DemoStore::rows('fulfillment');
        if ($table === 'financial_transactions' || $table === 'sale_receipts') return array_merge($rows, $state[$table] ?? []);
        $overlay = $state[$table] ?? [];
        if (!$overlay) return $rows;
        $counter = ['product_variants' => 'stock_quantity', 'flash_sale_items' => 'sold_count', 'promotions' => 'used_count'][$table] ?? null;
        foreach ($rows as &$row) {
            $patch = $overlay[$row['id']] ?? null;
            if ($patch === null) continue;
            if ($counter) $row[$counter] += $patch;
            else $row = array_replace($row, $patch);
        }
        return $rows;
    }
}
