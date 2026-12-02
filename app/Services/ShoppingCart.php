<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\MockData;
use DomainException;

final class ShoppingCart
{
    private array $catalog = [];
    private array $sales = [];
    private array $state;

    public function __construct(private array $buyer, bool $demoBag = true)
    {
        $id = $buyer['id'];
        if (!isset($_SESSION['bags'][$id])) {
            $sample = $demoBag && in_array($buyer['email'], ['kh1@pcstore.vn', 'nv2@pcstore.vn'], true);
            $_SESSION['bags'][$id] = ['items' => $sample ? ['PC-NCPC-14400F-16G' => 1, 'MS-G304-BLK' => 1] : [],
                'coupon' => '', 'revision' => bin2hex(random_bytes(16))];
        }
        $this->state = &$_SESSION['bags'][$id];
        foreach (MockData::products() as $product) {
            foreach ($product['variants'] as $variant) {
                if (!$product['is_active'] || !$variant['is_active']) continue;
                $this->catalog[$variant['sku']] = $variant + [
                    'name' => $product['name'], 'slug' => $product['slug'], 'product_type' => $product['product_type'],
                    'warranty_months' => $product['warranty_months'],
                ];
            }
        }
        $this->state['items'] = array_intersect_key($this->state['items'], $this->catalog);
        $campaigns = array_column(MockData::rows('flash_sales'), null, 'id');
        foreach (MockData::rows('flash_sale_items') as $item) {
            if (self::active($campaigns[$item['flash_sale_id']]) && $item['sold_count'] < $item['quantity_limit']) {
                $this->sales[$item['variant_id']] = $item;
            }
        }
    }

    private static function active(array $row): bool
    {
        $now = date('Y-m-d H:i:s');
        return $row['is_active'] && $row['start_at'] <= $now && $now < $row['end_at'];
    }

    private function sale(array $variant): ?array
    {
        $sale = $this->sales[$variant['id']] ?? null;
        if (!$sale || $sale['flash_price'] >= ($variant['sale_price'] ?? $variant['price'])) return null;
        $remaining = $sale['max_per_user'] ?? $sale['quantity_limit'];
        $orders = array_column(MockData::rows('orders'), null, 'id');
        foreach (MockData::rows('order_items') as $line) {
            $order = $orders[$line['order_id']];
            if ($line['flash_sale_item_id'] === $sale['id'] && $order['customer_id'] === $this->buyer['id']
                && (in_array($order['order_status'], ['confirmed', 'shipping', 'completed'], true) || !empty($order['returned_at']))) {
                $remaining -= $line['quantity'];
            }
        }
        if ($remaining <= 0) return null;
        return $sale + ['remaining' => min($remaining, $sale['quantity_limit'] - $sale['sold_count'])];
    }

    private function validateStock(array $quantities): void
    {
        $needed = [];
        foreach ($quantities as $sku => $qty) {
            $v = $this->catalog[$sku] ?? null;
            if (!$v || $qty < 1) throw new DomainException('Phiên bản không còn khả dụng.');
            $sale = $this->sale($v);
            if ($sale && $qty > $sale['remaining']) throw new DomainException('Số lượng vượt hạn mức Flash Sale còn lại.');
            if (!$v['components']) {
                $needed[$sku] = ($needed[$sku] ?? 0) + $qty;
            }
            foreach ($v['components'] as $part) {
                $key = $part['sku'];
                $needed[$key] = ($needed[$key] ?? 0) + $qty * $part['quantity'];
            }
        }
        foreach ($needed as $sku => $qty) {
            if ($qty > ($this->catalog[$sku]['stock_quantity'] ?? 0)) {
                throw new DomainException('Không đủ tồn kho cho SKU ' . $sku . '.');
            }
        }
    }

    public function change(string $action, string $sku): void
    {
        $items = $this->state['items'];
        if (!isset($this->catalog[$sku])) throw new DomainException('SKU không hợp lệ.');
        if ($action !== 'add' && !isset($items[$sku])) throw new DomainException('Sản phẩm đã được lấy khỏi giỏ.');
        switch ($action) {
            case 'add': case 'plus': $items[$sku] = ($items[$sku] ?? 0) + 1; break;
            case 'minus': $items[$sku]--; if ($items[$sku] < 1) unset($items[$sku]); break;
            case 'remove': unset($items[$sku]); break;
            default: throw new DomainException('Thao tác giỏ hàng không hợp lệ.');
        }
        $this->commitItems($items);
    }

    public function addItems(array $lines): void
    {
        $items = $this->state['items'];
        foreach ($lines as $sku => $qty) {
            $items[$sku] = ($items[$sku] ?? 0) + $qty;
        }
        $this->commitItems($items);
    }

    private function commitItems(array $items): void
    {
        $this->validateStock($items);
        $this->state['items'] = $items;
        $this->state['revision'] = bin2hex(random_bytes(16));
        if (!$this->quote()['promotion']) $this->state['coupon'] = '';
    }

    public function voucher(string $code): void
    {
        $code = strtoupper(trim($code));
        if ($code !== '') {
            if ($this->buyer['role'] === 'NV') throw new DomainException('Ưu đãi nhân viên đã được áp dụng tự động.');
            $promotion = $this->promotion($this->quote()['subtotal'], false, $code);
            if (!$promotion) throw new DomainException('Mã không hợp lệ hoặc đơn chưa đạt điều kiện áp dụng.');
        }
        $this->state['coupon'] = $code;
        $this->state['revision'] = bin2hex(random_bytes(16));
    }

    private function promotion(int $subtotal, bool $employee, string $coupon): ?array
    {
        if (!$subtotal) return null;
        $nv = array_column(MockData::rows('roles'), 'id', 'code')['NV'];
        foreach (MockData::rows('promotions') as $row) {
            if (!self::active($row) || $subtotal < $row['min_order_amount']) continue;
            if ($row['usage_limit'] !== null && $row['used_count'] >= $row['usage_limit']) continue;
            if ($employee && $row['is_auto_apply'] && $row['applicable_role_id'] === $nv) return $row;
            if (!$employee && $coupon !== '' && $row['code'] === $coupon && $row['applicable_role_id'] === null) return $row;
        }
        return null;
    }

    public function quote(bool $previewEmployee = false): array
    {
        $items = [];
        foreach ($this->state['items'] as $sku => $quantity) {
            $v = $this->catalog[$sku];
            $sale = $this->sale($v);
            $price = $sale['flash_price'] ?? $v['sale_price'] ?? $v['price'];
            $items[] = [
                'variant_id' => $v['id'], 'sku_snapshot' => $sku, 'product_name_snapshot' => $v['name'],
                'variant_name' => $v['variant_name'], 'product_type_snapshot' => $v['product_type'],
                'slug' => $v['slug'], 'image_url' => $v['image_url'], 'quantity' => $quantity,
                'unit_price' => $price, 'line_total' => $price * $quantity, 'warranty_months' => $v['warranty_months'],
                'flash_sale_item_id' => $sale['id'] ?? null, 'max_per_user' => $sale['max_per_user'] ?? null,
                'components' => $this->components($v['components'], $quantity),
            ];
        }
        $subtotal = array_sum(array_column($items, 'line_total'));
        $promotion = $this->promotion($subtotal, $previewEmployee || $this->buyer['role'] === 'NV', $this->state['coupon']);
        $discount = $promotion['discount_value'] ?? 0;
        if (($promotion['discount_type'] ?? '') === 'percent') {
            $discount = min((int) round($subtotal * $discount / 100), $promotion['max_discount_amount'] ?? $subtotal);
        }
        $discount = min($subtotal, $discount);
        return ['items' => $items, 'count' => array_sum($this->state['items']), 'subtotal' => $subtotal,
            'coupon' => $this->state['coupon'], 'promotion' => $promotion, 'discount_amount' => $discount,
            'shipping_fee' => 0, 'total_amount' => $subtotal - $discount,
            'token' => hash('sha256', serialize([$this->state['revision'], $items, $promotion, $discount]))];
    }

    private function components(array $parts, int $sets): array
    {
        $rows = [];
        foreach ($parts as $part) {
            $rows[] = ['component_variant_id' => $part['component_variant_id'], 'slot_type' => $part['slot_type'],
                'component_name_snapshot' => $part['name'], 'sku_snapshot' => $part['sku'],
                'quantity' => $part['quantity'] * $sets, 'warranty_months' => $part['warranty_months']];
        }
        return $rows;
    }

    public function checkoutQuote(string $token): array
    {
        $quote = $this->quote();
        if (!$quote['items'] || !hash_equals($quote['token'], $token)) {
            throw new DomainException('Giỏ hàng hoặc giá đã thay đổi. Vui lòng kiểm tra lại trước khi đặt.');
        }
        $this->validateStock($this->state['items']);
        return $quote;
    }

    public function clear(): void
    {
        $this->state = ['items' => [], 'coupon' => '', 'revision' => bin2hex(random_bytes(16))];
    }

    public static function count(?array $buyer): int
    {
        if (!$buyer) return 0;
        $items = $_SESSION['bags'][$buyer['id']]['items'] ?? null;
        if ($items !== null) return array_sum($items);
        return (new self($buyer))->quote()['count'];
    }
}
