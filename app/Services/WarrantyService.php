<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{InventoryModel, OrderModel, ProductModel, SerialModel, SupplierModel, WarrantyModel};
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
        $order = OrderModel::findByCode($code);
        if (!$order || $order['order_channel'] !== 'offline_pos' || $order['customer_id'] !== null
            || !$token || !hash_equals($order['pos_claim_token_hash'] ?? '', hash('sha256', $token))) {
            throw new DomainException('Mã hóa đơn hoặc mã bí mật chưa đúng.');
        }
        return $order;
    }

    public static function forSerial(string $code): array
    {
        $serial = SerialModel::findByCode(strtoupper(trim($code)));
        if (!$serial) {
            throw new DomainException('Không tìm thấy thiết bị đã xuất bán với mã serial này.');
        }
        $line = InventoryModel::saleLineForSerial((int) $serial['id']);
        if ($line) {
            return self::device($line);
        }
        $claim = WarrantyModel::findByReplacementSerial((int) $serial['id']);
        if ($claim) {
            $lines = InventoryModel::saleReceiptLines(null, $claim['sale_receipt_item_id']);
            if ($lines) {
                return self::device(array_replace($lines[0], ['serial_id' => (int) $serial['id']]));
            }
        }
        throw new DomainException('Không tìm thấy thiết bị đã xuất bán với mã serial này.');
    }

    public static function forPos(int $verifiedOrderId): array
    {
        $devices = [];
        foreach (InventoryModel::saleReceiptLines($verifiedOrderId) as $line) {
            $devices[$line['receipt_item_id']] = self::deliveredDevice($line);
        }
        return $devices;
    }

    public static function deliveredDevice(array $line): array
    {
        foreach (WarrantyModel::completedReplacementsForLine((int) $line['receipt_item_id']) as $claim) {
            if ($claim['serial_id'] === $line['serial_id'] && !empty($claim['replacement_serial_id'])) {
                $line['serial_id'] = $claim['replacement_serial_id'];
            }
        }
        return self::device($line);
    }

    public static function device(array $line): array
    {
        $order = OrderModel::findById((int) $line['order_id']);
        $variant = ProductModel::findVariantById((int) $line['variant_id']);
        $serial = $line['serial_id'] !== null ? SerialModel::findById((int) $line['serial_id']) : null;
        $component = $line['order_item_component_id'] !== null;
        $item = $component
            ? OrderModel::findOrderComponentById((int) $line['order_item_component_id'])
            : OrderModel::findOrderItemById((int) $line['order_item_id']);
        $claims = WarrantyModel::forSaleLine((int) $line['receipt_item_id'], $line['serial_id']);
        $supplierId = $serial ? (int) $serial['supplier_id'] : (int) $line['supplier_id'];
        $start = $serial ? $serial['warranty_start_date'] : substr((string) ($order['completed_at'] ?? ''), 0, 10);
        $end = $serial['warranty_end_date'] ?? null;
        if (!$serial && $start && (int) $item['warranty_months'] > 0) {
            $end = OrderInventory::addMonths(new DateTimeImmutable($start), (int) $item['warranty_months'])->format('Y-m-d');
        }
        $openCount = $serial
            ? count(array_filter($claims, static fn ($c) => !in_array($c['status'], ['completed', 'rejected'], true)))
            : WarrantyModel::countOpenForSaleLine((int) $line['receipt_item_id']);

        $matchesSale = !$serial || (
            $serial['status'] === 'sold'
            && (int) $serial['variant_id'] === (int) $line['variant_id']
            && ($serial['order_item_id'] === null ? null : (int) $serial['order_item_id']) === $line['order_item_id']
            && ($serial['order_item_component_id'] === null ? null : (int) $serial['order_item_component_id']) === $line['order_item_component_id']
        );
        $suppliers = SupplierModel::namesMap();
        return array_replace($line, [
            'order' => $order,
            'name' => $item['component_name_snapshot'] ?? $item['product_name_snapshot'],
            'image' => $variant['image_url'],
            'sku' => $variant['sku'],
            'serial_code' => $serial['serial_code'] ?? null,
            'supplier_id' => $supplierId,
            'supplier' => $suppliers[$supplierId] ?? '',
            'start' => $start,
            'end' => $end,
            'claims' => array_reverse($claims),
            'eligible' => $order['order_status'] === 'completed' && $order['payment_status'] === 'paid'
                && $matchesSale && $start && $start <= date('Y-m-d') && $end >= date('Y-m-d')
                && $openCount < ($serial ? 1 : (int) $line['quantity']),
        ]);
    }

    public static function authorized(array $device, ?array $buyer, ?int $posOrder): bool
    {
        $order = $device['order'];
        if ($order['customer_id'] !== null) return $buyer && $order['customer_id'] === $buyer['id'];
        return $order['order_channel'] === 'offline_pos' && $order['id'] === $posOrder;
    }

    public static function claim(array $device, ?array $buyer, ?int $posOrder, string $issue, ?int $staff = null): int
    {
        if (!$staff && !self::authorized($device, $buyer, $posOrder)) {
            throw new DomainException('Vui lòng xác thực quyền bảo hành của đơn hàng.');
        }
        $issue = trim($issue);
        if ($issue === '' || mb_strlen($issue) > 2000) {
            throw new DomainException('Nhập mô tả sự cố từ 1 đến 2.000 ký tự.');
        }

        return Database::transaction(static function () use ($device, $issue, $staff): int {
            // Lock sale receipt item (and serial if present) under READ COMMITTED per database_design.md 3.3
            $lockedLine = InventoryModel::lockReceiptItem((int) $device['receipt_item_id']);
            if (!$lockedLine) {
                throw new DomainException('Không tìm thấy chứng từ xuất bán hợp lệ.');
            }
            if ($device['serial_id'] !== null) {
                SerialModel::findById((int) $device['serial_id'], true);
            }
            $current = self::device($device);
            if (!$current['eligible']) {
                throw new DomainException('Thiết bị chưa đủ điều kiện hoặc đang có yêu cầu bảo hành.');
            }
            $order = $current['order'];
            if ($current['serial_id'] !== null) {
                SerialModel::setStatus((int) $current['serial_id'], 'warranty_processing');
            }
            return WarrantyModel::createClaim([
                'claim_code' => 'BH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
                'sale_receipt_item_id' => $current['receipt_item_id'],
                'variant_id' => $current['variant_id'],
                'serial_id' => $current['serial_id'],
                'customer_id' => $order['customer_id'],
                'customer_name' => $order['customer_name'],
                'customer_phone' => $order['customer_phone'],
                'received_by_staff_id' => $staff,
                'supplier_id' => $current['supplier_id'],
                'issue_description' => $issue,
                'status' => $staff ? 'received_by_staff' : 'submitted',
            ], $staff ?? $order['customer_id']);
        }, 'READ COMMITTED');
    }
}
