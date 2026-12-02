<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\MockData;
use DateTimeImmutable;
use DomainException;

final class OrderInventory
{
    private static function lines(array $order): array
    {
        $lines = [];
        foreach ($order['items'] as $item) {
            foreach ($item['components'] ?: [$item] as $part) {
                $component = isset($part['component_variant_id']);
                $lines[] = ['variant_id' => $part['component_variant_id'] ?? $part['variant_id'], 'quantity' => $part['quantity'],
                    'order_item_id' => $component ? null : $item['id'], 'order_item_component_id' => $component ? $part['id'] : null,
                    'months' => $part['warranty_months'], 'sku' => $part['sku_snapshot'], 'serials' => $part['serials']];
            }
        }
        return $lines;
    }

    private static function delta(array &$state, string $table, int $id, int $change): void
    {
        $state[$table][$id] = ($state[$table][$id] ?? 0) + $change;
    }

    public static function reserve(array &$state, array $order, bool $hold): void
    {
        $variants = array_column(MockData::rows('product_variants'), null, 'id');
        $products = array_column(MockData::rows('products'), null, 'id');
        $serials = array_column(MockData::rows('product_serials'), null, 'id');
        if ($hold) foreach ($order['items'] as $item) {
            $v = $variants[$item['variant_id']] ?? null;
            if (!$v || !$v['is_active'] || !$products[$v['product_id']]['is_active']) throw new DomainException('SKU trong đơn đã ngừng bán.');
        }
        foreach (self::lines($order) as $line) {
            $id = $line['variant_id'];
            $variant = $variants[$id];
            $product = $products[$variant['product_id']];
            $qty = $line['quantity'];
            if ($hold && (!$variant['is_active'] || !$product['is_active'] || $variant['stock_quantity'] < $qty))
                throw new DomainException('Không đủ tồn khả dụng cho ' . $line['sku'] . '.');
            $change = $hold ? -$qty : $qty;
            $variants[$id]['stock_quantity'] += $change;
            self::delta($state, 'product_variants', $id, $change);
            if (!$product['has_serial'] && !$line['serials']) continue;
            $selected = $hold ? array_slice(array_filter($serials, static fn ($s) =>
                $s['variant_id'] === $id && $s['status'] === 'in_stock' && !$s['order_item_id'] && !$s['order_item_component_id']), 0, $qty)
                : array_filter($line['serials'], static fn ($s) => $s['status'] === 'reserved');
            if (count($selected) !== $qty) throw new DomainException('Không đủ serial đúng trạng thái cho ' . $line['sku'] . '.');
            foreach ($selected as $s) {
                $patch = ['status' => $hold ? 'reserved' : 'in_stock', 'order_item_id' => $hold ? $line['order_item_id'] : null,
                    'order_item_component_id' => $hold ? $line['order_item_component_id'] : null];
                $state['product_serials'][$s['id']] = $patch;
                $serials[$s['id']] = array_replace($s, $patch);
            }
        }
        self::quotas($state, $order, $hold);
    }

    private static function quotas(array &$state, array $order, bool $hold): void
    {
        $now = date('Y-m-d H:i:s');
        $promos = array_column(MockData::rows('promotions'), null, 'id');
        if ($pid = $order['promotion_id'] ?? null) {
            $p = $promos[$pid];
            if ($hold && (!$p['is_active'] || $p['start_at'] > $now || $p['end_at'] <= $now || ($p['usage_limit'] !== null && $p['used_count'] >= $p['usage_limit'])))
                throw new DomainException('Ưu đãi đã hết hạn hoặc hết lượt sử dụng.');
            self::delta($state, 'promotions', $pid, $hold ? 1 : -1);
        }
        $sales = array_column(MockData::rows('flash_sale_items'), null, 'id');
        $campaigns = array_column(MockData::rows('flash_sales'), null, 'id');
        $orders = array_column(MockData::rows('orders'), null, 'id');
        $required = [];
        foreach ($order['items'] as $line) {
            if ($sid = $line['flash_sale_item_id'] ?? null) $required[$sid] = ($required[$sid] ?? 0) + $line['quantity'];
        }
        foreach ($required as $sid => $quantity) {
            $sale = $sales[$sid];
            $campaign = $campaigns[$sale['flash_sale_id']];
            $used = 0;
            foreach (MockData::rows('order_items') as $line) {
                $other = $orders[$line['order_id']];
                if ($line['flash_sale_item_id'] === $sid && $other['customer_id'] === $order['customer_id']
                    && (in_array($other['order_status'], ['confirmed','shipping','completed'], true) || !empty($other['returned_at']))) $used += $line['quantity'];
            }
            if ($hold && (!$campaign['is_active'] || $campaign['start_at'] > $now || $campaign['end_at'] <= $now ||
                $sale['sold_count'] + $quantity > $sale['quantity_limit'] || ($sale['max_per_user'] !== null && $used + $quantity > $sale['max_per_user'])))
                throw new DomainException('Flash Sale đã hết hạn hoặc vượt hạn mức.');
            self::delta($state, 'flash_sale_items', $sid, $hold ? $quantity : -$quantity);
        }
    }

    public static function ship(array &$state, array $order, int $actor): void
    {
        $receipt = self::receipt($state, $order, $actor, null);
        $lastLine = max(array_column(MockData::rows('sale_receipts'), 'receipt_item_id'));
        $today = new DateTimeImmutable('today');
        foreach (self::lines($order) as $line) {
            $base = ['receipt_id' => $receipt, 'order_id' => $order['id'], 'order_item_id' => $line['order_item_id'],
                'order_item_component_id' => $line['order_item_component_id'], 'variant_id' => $line['variant_id']];
            if (!$line['serials']) {
                self::shipLots($state, $base, $line['quantity'], $lastLine);
                continue;
            }
            if (count($line['serials']) !== $line['quantity']) throw new DomainException('Thiếu serial đã giữ.');
            $month = $today->modify('first day of this month')->modify('+' . $line['months'] . ' months');
            $end = $month->setDate((int)$month->format('Y'), (int)$month->format('m'), min((int)$today->format('d'), (int)$month->format('t')));
            foreach ($line['serials'] as $s) {
                if ($s['status'] !== 'reserved') throw new DomainException('Serial không còn ở trạng thái đã giữ.');
                $state['product_serials'][$s['id']] = ['status' => 'sold', 'order_item_id' => $line['order_item_id'],
                    'order_item_component_id' => $line['order_item_component_id'], 'warranty_start_date' => $today->format('Y-m-d'),
                    'warranty_end_date' => $end->format('Y-m-d')];
                $state['sale_receipts'][] = $base + ['receipt_item_id' => ++$lastLine, 'serial_id' => $s['id'], 'quantity' => 1, 'supplier_id' => $s['supplier_id']];
            }
        }
    }

    private static function shipLots(array &$state, array $base, int $needed, int &$last): void
    {
        foreach (MockData::seed('nonserial_lots') as $lot) {
            if ($lot['variant_id'] !== $base['variant_id']) continue;
            $remaining = $lot['remaining'] + ($state['lot_balance'][$lot['id']] ?? 0);
            $take = min($remaining, $needed);
            if ($take <= 0) continue;
            self::delta($state, 'lot_balance', $lot['id'], -$take);
            $state['sale_receipts'][] = $base + ['receipt_item_id' => ++$last, 'serial_id' => null, 'quantity' => $take,
                'supplier_id' => $lot['supplier_id'], 'origin_item_id' => $lot['id']];
            $needed -= $take;
            if (!$needed) return;
        }
        throw new DomainException('Số dư lô nhập không đủ để xuất hàng.');
    }

    private static function receipt(array &$state, array $order, int $actor, ?int $reversal): int
    {
        $id = max(array_column(MockData::seed('sale_receipts'), 'receipt_id')) + count($state['receipts'] ?? []) + 1;
        $state['receipts'][] = ['id' => $id, 'receipt_code' => ($reversal ? 'PN-' : 'PX-') . date('Ymd') . '-' . $id,
            'reason' => $reversal ? 'customer_return' : 'order_sale', 'receipt_type' => $reversal ? 'import' : 'export',
            'order_id' => $order['id'], 'reversal_of_id' => $reversal, 'created_by' => $actor, 'receipt_date' => date('Y-m-d H:i:s')];
        return $id;
    }

    public static function receiveReturn(array &$state, array $order, int $actor, bool $inspected): void
    {
        $lines = array_filter(MockData::rows('sale_receipts'), static fn ($r) => $r['order_id'] === $order['id']);
        if (!$lines) throw new DomainException('Không tìm thấy phiếu xuất gốc của đơn.');
        $receipt = self::receipt($state, $order, $actor, reset($lines)['receipt_id']);
        $serials = array_column(MockData::rows('product_serials'), null, 'id');
        foreach ($lines as $line) {
            if ($sid = $line['serial_id']) {
                if ($serials[$sid]['status'] !== 'sold' || $serials[$sid]['order_item_id'] !== $line['order_item_id']
                    || $serials[$sid]['order_item_component_id'] !== $line['order_item_component_id']) throw new DomainException('Serial đang được xử lý hoặc chưa thể nhận lại.');
                $state['product_serials'][$sid] = array_replace($serials[$sid], ['status' => 'quarantine']);
            } elseif ($inspected) {
                self::delta($state, 'product_variants', $line['variant_id'], $line['quantity']);
                self::delta($state, 'lot_balance', $line['origin_item_id'], $line['quantity']);
            }
            $state['return_items'][] = array_replace($line, ['receipt_id' => $receipt, 'sale_receipt_item_id' => $line['receipt_item_id'],
                'restocked' => !$line['serial_id'] && $inspected]);
        }
    }
}
