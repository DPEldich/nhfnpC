<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{DemoStore, MockData};
use DomainException;

final class AccountOrders
{
    public const STATUS = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận',
        'shipping' => 'Đang giao', 'completed' => 'Hoàn tất', 'cancelled' => 'Đã hủy'];
    public const CLAIM_STATUS = ['submitted' => 'Đã gửi yêu cầu', 'received_by_staff' => 'Đã tiếp nhận',
        'sent_to_supplier' => 'Đã gửi nhà cung cấp', 'supplier_received' => 'Nhà cung cấp đã nhận',
        'supplier_processing' => 'Đang xử lý', 'supplier_returned' => 'Đã gửi trả cửa hàng',
        'ready_for_pickup' => 'Sẵn sàng trả khách', 'completed' => 'Hoàn tất', 'rejected' => 'Đã từ chối'];

    public static function cancel(int $owner, string $code): void
    {
        DemoStore::update('cancellations', static function (array &$events) use ($owner, $code) {
            $order = BuyerOrders::invoice($owner, $code);
            if (!$order) throw new DomainException('Không tìm thấy đơn hàng.');
            if (isset($events[$code])) return;
            if (!in_array($order['order_status'], ['pending', 'confirmed'], true))
                throw new DomainException('Đơn hàng đã qua giai đoạn cho phép hủy.');
            if (isset($order['id']) && in_array($order['id'], array_column(MockData::rows('sale_receipts'), 'order_id'), true))
                throw new DomainException('Đơn đã xuất kho, không thể hủy.');
            $stock = $sales = [];
            if ($order['order_status'] === 'confirmed') {
                foreach ($order['items'] as $line) {
                    foreach ($line['components'] ?: [$line] as $part) {
                        $id = $part['component_variant_id'] ?? $part['variant_id'];
                        $stock[$id] = ($stock[$id] ?? 0) + $part['quantity'];
                    }
                    if ($id = $line['flash_sale_item_id'] ?? null) $sales[$id] = ($sales[$id] ?? 0) + $line['quantity'];
                }
            }
            $events[$code] = ['stock' => $stock, 'sales' => $sales,
                'promotion' => $order['order_status'] === 'confirmed' ? $order['promotion_id'] : null,
                'line_ids' => array_column($order['items'], 'id'),
                'component_ids' => array_merge([], ...array_map(static fn ($i) => array_column($i['components'], 'id'), $order['items']))];
        });
    }

    public static function claims(int $owner): array
    {
        $all = MockData::rows('warranty_claims');
        return array_reverse(array_values(array_filter($all, static fn ($r) => $r['customer_id'] === $owner)));
    }

    public static function eligibleSerials(array $order): array
    {
        $result = [];
        if ($order['order_status'] !== 'completed' || $order['payment_status'] !== 'paid') return [];
        foreach ($order['items'] as $item) {
            foreach (array_merge([$item], $item['components']) as $part) {
                foreach ($part['serials'] ?? [] as $serial) {
                    if ($serial['status'] === 'sold' && $serial['warranty_end_date'] >= date('Y-m-d')) {
                        $result[$serial['id']] = $serial + ['name' => $part['component_name_snapshot'] ?? $part['product_name_snapshot']];
                    }
                }
            }
        }
        return $result;
    }

    public static function claim(array $buyer, string $code, int $id, string $issue): void
    {
        $order = BuyerOrders::invoice($buyer['id'], $code);
        $serial = $order ? (self::eligibleSerials($order)[$id] ?? null) : null;
        if (!$serial) throw new DomainException('Serial chưa đủ điều kiện bảo hành.');
        $device = WarrantyService::forSerial($serial['serial_code']);
        if ($device['order_id'] !== $order['id']) throw new DomainException('Serial không thuộc đơn hàng.');
        WarrantyService::claim($device, $buyer, null, $issue);
    }
}
