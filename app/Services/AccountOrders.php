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
        OrderManagement::apply($code, 'cancel', $owner, true);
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
