<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{DemoStore, MockData, ProductCatalog};
use DomainException;

final class OrderManagement
{
    public const STEPS = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'shipping' => 'Đang giao', 'completed' => 'Hoàn thành'];
    public const ACTIONS = ['confirm' => 'Xác nhận & giữ serial', 'ship' => 'Xuất kho & giao hàng', 'complete' => 'Hoàn thành đơn',
        'pay' => 'Xác nhận thu tiền', 'cancel' => 'Hủy đơn', 'return' => 'Trả hàng hoàn kho', 'refund' => 'Xác nhận hoàn tiền'];

    public static function actions(array $order): array
    {
        $status = $order['order_status'];
        $actions = match ($status) {
            'pending' => ['confirm', 'cancel'], 'confirmed' => ['ship', 'cancel'], 'shipping' => ['complete', 'return'],
            'completed' => ['return'], default => [],
        };
        if ($order['order_channel'] === 'offline_pos') $actions = array_values(array_intersect($actions, ['return']));
        if ($status !== 'cancelled' && $order['payment_status'] === 'unpaid') $actions[] = 'pay';
        if ($status === 'cancelled' && $order['payment_status'] === 'paid') $actions[] = 'refund';
        return $actions;
    }

    public static function apply(string $code, string $action, int $actor, bool $buyer = false, bool $inspected = false): void
    {
        ProductCatalog::readConsistently(static function () use ($code, $action, $actor, $buyer, $inspected) {
            DemoStore::withLock('financial_transactions', LOCK_SH, static function () use ($code, $action, $actor, $buyer, $inspected) {
                $transition = static function (array &$state) use ($code, $action, $actor, $buyer, $inspected) {
                    $order = array_column(BuyerOrders::all(), null, 'order_code')[$code] ?? null;
                    if (!$order || ($buyer && ($order['customer_id'] !== $actor || $action !== 'cancel')))
                        throw new DomainException('Không tìm thấy đơn hàng phù hợp.');
                    if ($action === 'cancel' && $order['order_status'] === 'cancelled') return;
                    if (!in_array($action, self::actions($order), true)) throw new DomainException('Đơn hàng đã thay đổi hoặc thao tác không hợp lệ. Hãy xem lại trạng thái.');
                    self::transition($state, BuyerOrders::details($order), $action, $actor, $buyer, $inspected);
                };
                $save = static fn () => DemoStore::update('fulfillment', $transition);
                if ($action === 'return') DemoStore::withLock('warranty_claims', LOCK_SH, $save);
                else $save();
            });
        });
    }

    private static function transition(array &$state, array $order, string $action, int $actor, bool $buyer, bool $inspected): void
    {
        $id = $order['id'];
        $patch = $state['orders'][$id] ?? [];
        $now = date('Y-m-d H:i:s');
        if (!$buyer) $patch['staff_id'] = $actor;
        switch ($action) {
            case 'confirm':
                OrderInventory::reserve($state, $order, true);
                $patch['order_status'] = 'confirmed';
                break;
            case 'ship':
                OrderInventory::ship($state, $order, $actor);
                $patch['order_status'] = 'shipping';
                break;
            case 'complete':
                $patch['order_status'] = 'completed';
                $patch['completed_at'] = $now;
                break;
            case 'cancel':
                if ($order['order_status'] === 'confirmed') OrderInventory::reserve($state, $order, false);
                $patch['order_status'] = 'cancelled';
                break;
            case 'return':
                OrderInventory::receiveReturn($state, $order, $actor, $inspected);
                $patch['order_status'] = 'cancelled';
                $patch['returned_at'] = $now;
                break;
            case 'pay':
            case 'refund':
                self::cash($state, $order, $actor, $action === 'pay', $now);
                $patch['payment_status'] = $action === 'pay' ? 'paid' : 'refunded';
                if ($action === 'pay') $patch['paid_at'] = $now;
                break;
        }
        $patch['updated_at'] = $now;
        $state['orders'][$id] = $patch;
    }

    private static function cash(array &$state, array $order, int $actor, bool $income, string $now): void
    {
        if (!$order['total_amount']) return;
        $rows = array_merge(MockData::rows('financial_transactions'), DemoStore::rows('financial_transactions'));
        $key = ($income ? 'sale:' : 'refund:') . $order['id'];
        if (in_array($key, array_column($rows, 'event_key'), true)) throw new DomainException('Đơn đã được ghi sổ.');
        $id = max(array_column($rows, 'id')) + 1;
        $state['financial_transactions'][] = ['id' => $id, 'transaction_code' => 'TC-DH-' . $id, 'event_key' => $key,
            'type' => $income ? 'income' : 'expense', 'category' => $income ? 'order_sale' : 'order_refund', 'amount' => $order['total_amount'],
            'order_id' => $order['id'], 'inventory_receipt_id' => null, 'created_by' => $actor,
            'description' => ($income ? 'Thu tiền đơn ' : 'Hoàn tiền đơn ') . $order['order_code'], 'transaction_date' => $now];
    }

    public static function location(array $order): array
    {
        if ($order['order_channel'] !== 'online') return ['', ''];
        if (isset($order['province'], $order['district'])) return [$order['province'], $order['district']];
        $parts = array_map('trim', explode(',', $order['shipping_address'] ?? ''));
        $province = array_pop($parts) ?? '';
        $district = array_pop($parts) ?? '';
        return [match ($province) { 'TP.HCM' => 'TP. Hồ Chí Minh', 'Hà Nội' => 'TP. Hà Nội', default => $province },
            preg_replace('/^Q\.\s*/iu', 'Quận ', $district)];
    }

    public static function search(array $f): array
    {
        $rows = $locations = [];
        foreach (BuyerOrders::all() as $o) {
            [$province, $district] = self::location($o);
            if ($province !== '') $locations[$province][$district] = $district;
            $day = substr($o['created_at'], 0, 10);
            if (($f['q'] !== '' && mb_stripos(implode(' ', [$o['order_code'], $o['customer_name'], $o['customer_phone']]), $f['q']) === false)
                || ($f['status'] && $o['order_status'] !== $f['status']) || ($f['channel'] && $o['order_channel'] !== $f['channel'])
                || ($f['from'] && $day < $f['from']) || ($f['to'] && $day > $f['to'])
                || ($f['province'] && $province !== $f['province']) || ($f['district'] && $district !== $f['district'])) continue;
            $rows[] = $o + ['province' => $province, 'district' => $district];
        }
        return compact('rows', 'locations');
    }
}
