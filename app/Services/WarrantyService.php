<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{DemoStore, MockData};
use DateTimeImmutable;
use DomainException;

final class WarrantyService
{
    public const STAGES = [
        'Gửi yêu cầu' => ['submitted'],
        'Cửa hàng tiếp nhận' => ['received_by_staff'],
        'Chuyển nhà cung cấp' => ['sent_to_supplier'],
        'Nhà cung cấp xử lý' => ['supplier_received', 'supplier_processing'],
        'Trả về cửa hàng' => ['supplier_returned', 'ready_for_pickup'],
        'Hoàn tất' => ['completed'],
    ];

    public static function verifyPos(string $code, string $token): array
    {
        $order = array_column(MockData::rows('orders'), null, 'order_code')[$code] ?? null;
        if (!$order || $order['order_channel'] !== 'offline_pos' || $order['customer_id'] !== null
            || !$token || !hash_equals($order['pos_claim_token_hash'] ?? '', hash('sha256', $token))) {
            throw new DomainException('Mã hóa đơn hoặc mã bí mật chưa đúng.');
        }
        return $order;
    }

    public static function forSerial(string $code): array
    {
        $serial = array_column(MockData::rows('product_serials'), null, 'serial_code')[$code] ?? null;
        foreach (MockData::rows('sale_receipts') as $line) {
            if ($serial && $line['serial_id'] === $serial['id']) return self::device($line);
        }
        throw new DomainException('Không tìm thấy thiết bị đã xuất bán với mã serial này.');
    }

    public static function forPos(int $verifiedOrderId): array
    {
        $devices = [];
        foreach (MockData::rows('sale_receipts') as $line) {
            if ($line['order_id'] === $verifiedOrderId) $devices[$line['receipt_item_id']] = self::device($line);
        }
        return $devices;
    }

    private static function device(array $line): array
    {
        $order = array_column(MockData::rows('orders'), null, 'id')[$line['order_id']];
        $variant = array_column(MockData::rows('product_variants'), null, 'id')[$line['variant_id']];
        $serial = array_column(MockData::rows('product_serials'), null, 'id')[$line['serial_id']] ?? null;
        $component = $line['order_item_component_id'] !== null;
        $item = $component
            ? array_column(MockData::rows('order_item_components'), null, 'id')[$line['order_item_component_id']]
            : array_column(MockData::rows('order_items'), null, 'id')[$line['order_item_id']];
        $claims = array_filter(MockData::rows('warranty_claims'), static fn ($claim) =>
            $claim['sale_receipt_item_id'] === $line['receipt_item_id'] && $claim['serial_id'] === $line['serial_id']);
        $supplierId = $serial['supplier_id'] ?? $line['supplier_id'];
        $start = $serial ? $serial['warranty_start_date'] : substr($order['completed_at'] ?? '', 0, 10);
        $end = $serial['warranty_end_date'] ?? null;
        if (!$serial && $start && $item['warranty_months'] > 0) {
            $end = (new DateTimeImmutable($start))->modify('+' . $item['warranty_months'] . ' months')->format('Y-m-d');
        }
        $open = array_filter($claims, static fn ($c) => !in_array($c['status'], ['completed', 'rejected'], true));
        $matchesSale = !$serial || ($serial['status'] === 'sold' && $serial['variant_id'] === $line['variant_id']
            && $serial['order_item_id'] === $line['order_item_id'] && $serial['order_item_component_id'] === $line['order_item_component_id']);
        return array_replace($line, [
            'order' => $order, 'name' => $item['component_name_snapshot'] ?? $item['product_name_snapshot'],
            'image' => $variant['image_url'], 'sku' => $variant['sku'], 'serial_code' => $serial['serial_code'] ?? null,
            'supplier_id' => $supplierId, 'supplier' => array_column(MockData::rows('suppliers'), 'company_name', 'id')[$supplierId],
            'start' => $start, 'end' => $end, 'claims' => array_reverse($claims),
            'eligible' => $order['order_status'] === 'completed' && $order['payment_status'] === 'paid'
                && $matchesSale && $start && $start <= date('Y-m-d') && $end >= date('Y-m-d')
                && count($open) < ($serial ? 1 : $line['quantity']),
        ]);
    }

    public static function authorized(array $device, ?array $buyer, ?int $posOrder): bool
    {
        $order = $device['order'];
        if ($order['customer_id'] !== null) return $buyer && $order['customer_id'] === $buyer['id'];
        return $order['order_channel'] === 'offline_pos' && $order['id'] === $posOrder;
    }

    public static function claim(array $device, ?array $buyer, ?int $posOrder, string $issue): void
    {
        if (!self::authorized($device, $buyer, $posOrder)) throw new DomainException('Vui lòng xác thực quyền bảo hành của đơn hàng.');
        if ($issue === '' || mb_strlen($issue) > 2000) throw new DomainException('Nhập mô tả sự cố từ 1 đến 2.000 ký tự.');
        DemoStore::update('warranty_claims', static function (array &$rows) use ($device, $issue) {
            // Re-read coverage and the open-claim count under the same lock used by both entry points.
            $current = self::device($device);
            if (!$current['eligible']) throw new DomainException('Thiết bị chưa đủ điều kiện hoặc đang có yêu cầu bảo hành.');
            $order = $current['order'];
            $rows[] = [
                'id' => max([0, ...array_column(MockData::rows('warranty_claims'), 'id')]) + 1,
                'claim_code' => 'BH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
                'customer_id' => $order['customer_id'], 'customer_name' => $order['customer_name'], 'customer_phone' => $order['customer_phone'],
                'variant_id' => $current['variant_id'], 'supplier_id' => $current['supplier_id'], 'serial_id' => $current['serial_id'],
                'sale_receipt_item_id' => $current['receipt_item_id'], 'issue_description' => $issue,
                'status' => 'submitted', 'created_at' => date('Y-m-d H:i:s'),
            ];
        });
    }
}
