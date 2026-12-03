<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{ContentModel, FinanceModel, OrderModel};
use DomainException;

final class OrderManagement
{
    public const STEPS = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'shipping' => 'Đang giao', 'completed' => 'Hoàn tất'];
    public const ACTIONS = ['confirm' => 'Xác nhận & giữ serial', 'ship' => 'Xuất kho & giao hàng', 'complete' => 'Hoàn tất đơn',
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
        Database::transaction(static function () use ($code, $action, $actor, $buyer, $inspected): void {
            $order = OrderModel::findByCode($code, true);
            if (!$order || ($buyer && ($order['customer_id'] !== $actor || $action !== 'cancel'))) {
                throw new DomainException('Không tìm thấy đơn hàng phù hợp.');
            }
            if ($action === 'cancel' && $order['order_status'] === 'cancelled') {
                return; // Idempotent cancel
            }
            if (!in_array($action, self::actions($order), true)) {
                throw new DomainException('Đơn hàng đã thay đổi hoặc thao tác không hợp lệ. Hãy xem lại trạng thái.');
            }
            self::transition(OrderModel::attachDetails($order), $action, $actor, $buyer, $inspected);
        }, 'READ COMMITTED');
    }

    private static function transition(array $order, string $action, int $actor, bool $buyer, bool $inspected): void
    {
        $id = $order['id'];
        $now = date('Y-m-d H:i:s');
        $patch = [];
        if (!$buyer) $patch['staff_id'] = $actor;

        switch ($action) {
            case 'confirm':
                OrderInventory::reserve($order, true, $actor);
                $patch['order_status'] = 'confirmed';
                break;
            case 'ship':
                OrderInventory::ship($order, $actor, false);
                $patch['order_status'] = 'shipping';
                break;
            case 'complete':
                $patch['order_status'] = 'completed';
                $patch['completed_at'] = $now;
                break;
            case 'cancel':
                if ($order['order_status'] === 'confirmed') {
                    OrderInventory::reserve($order, false, $actor);
                }
                $patch['order_status'] = 'cancelled';
                break;
            case 'return':
                OrderInventory::receiveReturn($order, $actor, $inspected);
                $patch['order_status'] = 'cancelled';
                ContentModel::hideReviewsForOrder($id);
                break;
            case 'pay':
            case 'refund':
                $isPay = $action === 'pay';
                self::recordCash($order, $actor, $isPay, $now);
                $patch['payment_status'] = $isPay ? 'paid' : 'refunded';
                if ($isPay) {
                    $patch['paid_at'] = $now;
                } else {
                    ContentModel::hideReviewsForOrder($id);
                }
                break;
        }
        OrderModel::updateOrder($id, $patch);
    }

    public static function recordCash(array $order, int $actor, bool $income, string $now): void
    {
        if (!$order['total_amount'] || (float) $order['total_amount'] <= 0) {
            return;
        }
        $key = ($income ? 'sale:' : 'refund:') . $order['id'];
        if (FinanceModel::eventExists($key)) {
            throw new DomainException('Đơn đã được ghi sổ.');
        }
        $code = 'TC-DH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        FinanceModel::insert([
            'transaction_code' => $code,
            'event_key' => $key,
            'type' => $income ? 'income' : 'expense',
            'category' => $income ? 'order_sale' : 'order_refund',
            'amount' => $order['total_amount'],
            'order_id' => $order['id'],
            'inventory_receipt_id' => null,
            'created_by' => $actor,
            'description' => ($income ? 'Thu tiền đơn ' : 'Hoàn tiền đơn ') . $order['order_code'],
            'transaction_date' => $now,
        ]);
    }

    public static function location(array $order): array
    {
        if ($order['order_channel'] !== 'online') return ['', ''];
        $parts = array_map('trim', explode(',', (string) ($order['shipping_address'] ?? '')));
        $province = array_pop($parts) ?? '';
        $district = array_pop($parts) ?? '';
        return [
            match ($province) { 'TP.HCM' => 'TP. Hồ Chí Minh', 'Hà Nội' => 'TP. Hà Nội', default => $province },
            preg_replace('/^Q\.\s*/iu', 'Quận ', $district),
        ];
    }

    public static function search(array $f): array
    {
        $rows = $locations = [];
        foreach (OrderModel::all() as $o) {
            [$province, $district] = self::location($o);
            if ($province !== '') $locations[$province][$district] = $district;
            $day = substr((string) $o['created_at'], 0, 10);
            if (($f['q'] !== '' && mb_stripos(implode(' ', [$o['order_code'], $o['customer_name'], $o['customer_phone']]), $f['q']) === false)
                || ($f['status'] && $o['order_status'] !== $f['status']) || ($f['channel'] && $o['order_channel'] !== $f['channel'])
                || ($f['from'] && $day < $f['from']) || ($f['to'] && $day > $f['to'])
                || ($f['province'] && $province !== $f['province']) || ($f['district'] && $district !== $f['district'])) continue;
            $rows[] = $o + ['province' => $province, 'district' => $district];
        }
        return compact('rows', 'locations');
    }
}
