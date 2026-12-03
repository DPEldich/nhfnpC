<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{OrderModel, ProductModel, PromotionModel, SerialModel};
use DomainException;

final class CounterSale
{
    public const METHODS = ['cash' => 'Tiền mặt', 'card' => 'Thẻ', 'bank_transfer' => 'Chuyển khoản', 'momo' => 'MoMo'];

    public static function quote(array $f, bool $estimate = false): array
    {
        $id = $f['buyer'] ?? '';
        $buyer = $id === '' ? ['id' => null, 'role' => 'KH', 'full_name' => 'Khách vãng lai', 'phone' => ''] : UserManagement::identity((int) $id);
        if (!$buyer || !in_array($buyer['role'], ['KH', 'NV'], true)) {
            throw new DomainException('Tài khoản người mua không khả dụng.');
        }
        $lines = json_decode((string) ($f['basket'] ?? ''), true);
        if (!$lines || !is_array($lines) || count($lines) > 200) {
            throw new DomainException('Giỏ hàng cần từ 1 đến 200 món.');
        }
        $qty = $selected = [];
        foreach ($lines as $line) {
            $sku = $line['sku'] ?? '';
            if (!is_string($sku) || !is_array($line['serials'] ?? null)) {
                throw new DomainException('Dòng hàng không hợp lệ.');
            }
            $qty[$sku] = ($qty[$sku] ?? 0) + 1;
            foreach ($line['serials'] as $v => $ids) {
                if (!is_array($ids)) throw new DomainException('Chọn serial giao thật.');
                foreach ($ids as $sid) $selected[$sku][(int) $v][] = (int) $sid;
            }
        }
        $cart = new ShoppingCart($buyer, false, true);
        $cart->addItems($qty);
        if (!empty($f['coupon'])) $cart->voucher((string) $f['coupon']);
        $quote = $cart->quote();
        unset($quote['token']);
        $method = (string) ($f['method'] ?? '');
        if (!isset(self::METHODS[$method])) throw new DomainException('Chọn phương thức thanh toán.');
        $cash = $method === 'cash' && !$estimate ? RetailStock::number($f['cash'] ?? '', 0, PHP_INT_MAX) : $quote['total_amount'];
        if ($cash < $quote['total_amount']) throw new DomainException('Tiền khách đưa chưa đủ.');
        return $quote + compact('buyer', 'selected', 'method', 'cash') + ['change' => $cash - $quote['total_amount']];
    }

    /**
     * Execute POS sale in a single READ COMMITTED transaction:
     * lock variants & serials -> decrement stock -> create order -> export receipt -> mark serials sold -> record income.
     */
    public static function finish(array $q, int $actor, string $code, ?string $secret): void
    {
        Database::transaction(static function () use ($q, $actor, $code, $secret): void {
            $now = date('Y-m-d H:i:s');

            // Gather all variant IDs and selected serial IDs to lock in deterministic ASC order
            $variantIds = [];
            $selectedSerialIds = [];
            foreach ($q['items'] as $line) {
                $variantIds[] = (int) $line['variant_id'];
                foreach ($line['components'] as $c) {
                    $variantIds[] = (int) $c['component_variant_id'];
                }
                foreach ($q['selected'][$line['sku_snapshot']] ?? [] as $sids) {
                    array_push($selectedSerialIds, ...$sids);
                }
            }

            $variants = ProductModel::lockVariantsOrdered($variantIds);
            $lockedSerials = SerialModel::lockByIdsOrdered($selectedSerialIds);

            // Decrement stock for every physical SKU / component
            foreach ($q['items'] as $line) {
                $parts = $line['components'] ?: [['component_variant_id' => $line['variant_id'], 'quantity' => $line['quantity'], 'sku_snapshot' => $line['sku_snapshot']]];
                foreach ($parts as $part) {
                    $vid = (int) $part['component_variant_id'];
                    $v = $variants[$vid] ?? null;
                    if (!$v || !$v['is_active'] || !$v['product_active'] || !ProductModel::decrementStock($vid, (int) $part['quantity'])) {
                        throw new DomainException('Không đủ tồn kho cho ' . $part['sku_snapshot'] . '.');
                    }
                }
            }

            $orderId = OrderModel::createOrder([
                'order_code' => $code,
                'order_channel' => 'offline_pos',
                'customer_id' => $q['buyer']['id'],
                'staff_id' => $actor,
                'promotion_id' => $q['promotion']['id'] ?? null,
                'subtotal' => $q['subtotal'],
                'discount_amount' => $q['discount_amount'],
                'shipping_fee' => $q['shipping_fee'],
                'total_amount' => $q['total_amount'],
                'payment_method' => $q['method'],
                'payment_status' => 'paid',
                'order_status' => 'completed',
                'customer_name' => $q['buyer']['full_name'],
                'customer_phone' => (string) ($q['buyer']['phone'] ?? ''),
                'shipping_address' => null,
                'pos_claim_token_hash' => $secret ? hash('sha256', $secret) : null,
                'note' => null,
                'paid_at' => $now,
                'completed_at' => $now,
            ], $q['items']);

            $order = OrderModel::attachDetails(OrderModel::findById($orderId));

            // Validate and bind selected in_stock serials to each saved order item / component
            $usedSerials = [];
            foreach ($order['items'] as &$item) {
                $selections = $q['selected'][$item['sku_snapshot']] ?? [];
                if (!$item['components']) {
                    $item['serials'] = self::pickSerials($item['variant_id'], $item['quantity'], $selections, $variants, $lockedSerials, $usedSerials);
                } else {
                    foreach ($item['components'] as &$comp) {
                        $comp['serials'] = self::pickSerials($comp['component_variant_id'], $comp['quantity'], $selections, $variants, $lockedSerials, $usedSerials);
                    }
                    unset($comp);
                }
            }
            unset($item);

            OrderInventory::ship($order, $actor, true);
            if ($promoId = $q['promotion']['id'] ?? null) {
                if (!PromotionModel::incrementPromotionUsed((int) $promoId)) {
                    throw new DomainException('Ưu đãi đã hết hạn hoặc hết lượt sử dụng.');
                }
            }
            OrderManagement::recordCash($order, $actor, true, $now);
        }, 'READ COMMITTED');
    }

    private static function pickSerials(int $vid, int $qty, array $selections, array $variants, array $lockedSerials, array &$usedSerials): array
    {
        $v = $variants[$vid] ?? null;
        if (!$v || !$v['has_serial']) return [];
        $ids = $selections[$vid] ?? [];
        if (count($ids) !== $qty) throw new DomainException('Cần đủ serial cho ' . $v['sku']);
        $rows = [];
        foreach ($ids as $sid) {
            $sid = (int) $sid;
            $s = $lockedSerials[$sid] ?? null;
            if (!$s || isset($usedSerials[$sid]) || (int) $s['variant_id'] !== $vid || $s['status'] !== 'in_stock'
                || $s['order_item_id'] !== null || $s['order_item_component_id'] !== null) {
                throw new DomainException('Serial đã bán, trùng hoặc sai SKU.');
            }
            $usedSerials[$sid] = true;
            $rows[] = $s;
        }
        return $rows;
    }
}
