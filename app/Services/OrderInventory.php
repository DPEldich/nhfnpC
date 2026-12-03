<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{InventoryModel, OrderModel, ProductModel, PromotionModel, SerialModel};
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
                $lines[] = [
                    'variant_id' => (int) ($part['component_variant_id'] ?? $part['variant_id']),
                    'quantity' => (int) $part['quantity'],
                    'order_item_id' => $component ? null : (int) $item['id'],
                    'order_item_component_id' => $component ? (int) $part['id'] : null,
                    'months' => (int) $part['warranty_months'],
                    'sku' => $part['sku_snapshot'],
                    'serials' => $part['serials'] ?? [],
                ];
            }
        }
        return $lines;
    }

    /**
     * Milestone 1 (pending -> confirmed) or Pre-export Cancel (confirmed -> cancelled).
     * Must run inside an active READ COMMITTED PDO transaction.
     * Lock order: orders -> product_variants (id ASC) -> product_serials (id ASC) -> promotions -> flash_sale_items (id ASC).
     */
    public static function reserve(array $order, bool $hold, ?int $actor = null): void
    {
        $candidateIds = array_column($order['items'], 'variant_id');
        foreach ($order['items'] as $item) {
            foreach ($item['components'] as $c) {
                $candidateIds[] = (int) $c['component_variant_id'];
            }
            if ($hold && $item['product_type_snapshot'] === 'prebuilt_pc' && empty($item['components'])) {
                foreach (ProductModel::prebuiltItemsForVariant((int) $item['variant_id']) as $b) {
                    $candidateIds[] = (int) $b['component_variant_id'];
                }
            }
        }
        $variants = ProductModel::lockVariantsOrdered($candidateIds);

        // Refresh 1-level BOM snapshot on confirm while holding deterministic variant locks
        if ($hold) {
            $refreshed = false;
            foreach ($order['items'] as $item) {
                if ($item['product_type_snapshot'] === 'prebuilt_pc' && empty($item['components'])) {
                    $bom = ProductModel::prebuiltItemsForVariant((int) $item['variant_id']);
                    if (!$bom) throw new DomainException('Cấu hình PC ráp sẵn không có linh kiện.');
                    $parts = [];
                    foreach ($bom as $b) {
                        $compVid = (int) $b['component_variant_id'];
                        if (!isset($variants[$compVid])) {
                            throw new DomainException('Cấu hình PC vừa thay đổi. Vui lòng thử xác nhận lại.');
                        }
                        if ($b['product_type'] !== 'component' || !$b['variant_active'] || !$b['product_active']) {
                            throw new DomainException('Linh kiện trong bộ PC đã ngừng bán hoặc không hợp lệ.');
                        }
                        $parts[] = [
                            'component_variant_id' => $compVid,
                            'slot_type' => $b['slot_type'],
                            'component_name_snapshot' => $b['component_name'],
                            'sku_snapshot' => $b['sku'],
                            'quantity' => (int) $b['quantity'] * (int) $item['quantity'],
                            'warranty_months' => (int) $b['warranty_months'],
                        ];
                    }
                    OrderModel::replaceItemComponents((int) $item['id'], $parts);
                    $refreshed = true;
                }
            }
            if ($refreshed) {
                $order = OrderModel::attachDetails(OrderModel::findById($order['id']));
            }
        }

        $lines = self::lines($order);
        usort($lines, static fn (array $a, array $b) =>
            ($a['variant_id'] <=> $b['variant_id'])
            ?: (($a['order_item_id'] ?? 0) <=> ($b['order_item_id'] ?? 0))
            ?: (($a['order_item_component_id'] ?? 0) <=> ($b['order_item_component_id'] ?? 0))
        );

        $lockedSerials = [];
        if ($hold) {
            foreach ($order['items'] as $item) {
                $v = $variants[$item['variant_id']] ?? null;
                if (!$v || !$v['is_active'] || !$v['product_active']) {
                    throw new DomainException('SKU trong đơn đã ngừng bán.');
                }
            }
        } else {
            $reservedIds = [];
            foreach ($lines as $line) {
                foreach ($line['serials'] as $s) {
                    if ($s['status'] === 'reserved') {
                        $reservedIds[] = (int) $s['id'];
                    }
                }
            }
            $lockedSerials = SerialModel::lockByIdsOrdered($reservedIds);
        }

        $dbNow = SerialModel::dbNow();

        foreach ($lines as $line) {
            $vid = $line['variant_id'];
            $v = $variants[$vid] ?? null;
            $qty = $line['quantity'];
            if ($hold) {
                if (!$v || !$v['is_active'] || !$v['product_active'] || !ProductModel::decrementStock($vid, $qty)) {
                    throw new DomainException('Không đủ tồn khả dụng cho ' . $line['sku'] . '.');
                }
                if ($v['has_serial']) {
                    $picked = SerialModel::lockAvailableForVariant($vid, $qty);
                    if (count($picked) !== $qty) {
                        throw new DomainException('Không đủ serial đúng trạng thái cho ' . $line['sku'] . '.');
                    }
                    foreach ($picked as $s) {
                        $ok = SerialModel::reserve((int) $s['id'], $vid, $line['order_item_id'], $line['order_item_component_id'], [
                            'order_id' => (int) $order['id'],
                            'at' => $dbNow,
                            'actor_id' => $actor,
                            'existing_history' => $s['reservation_history'] ?? null,
                        ]);
                        if (!$ok) {
                            throw new DomainException('Không thể giữ serial ' . $s['serial_code'] . '.');
                        }
                    }
                }
            } else {
                ProductModel::incrementStock($vid, $qty);
                $reserved = array_values(array_filter($line['serials'], static fn ($s) => $s['status'] === 'reserved'));
                usort($reserved, static fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);
                if ($v && $v['has_serial'] && count($reserved) !== $qty) {
                    throw new DomainException('Không đủ serial đúng trạng thái cho ' . $line['sku'] . '.');
                }
                foreach ($reserved as $s) {
                    $sid = (int) $s['id'];
                    $lockedRow = $lockedSerials[$sid] ?? null;
                    $lockedItemId = ($lockedRow['order_item_id'] ?? null) === null ? null : (int) $lockedRow['order_item_id'];
                    $lockedCompId = ($lockedRow['order_item_component_id'] ?? null) === null ? null : (int) $lockedRow['order_item_component_id'];
                    if (!$lockedRow || $lockedRow['status'] !== 'reserved'
                        || $lockedItemId !== $line['order_item_id']
                        || $lockedCompId !== $line['order_item_component_id']) {
                        throw new DomainException('Không thể giải phóng serial ' . $s['serial_code'] . '.');
                    }
                    $ok = SerialModel::releaseReserved($sid, [
                        'order_id' => (int) $order['id'],
                        'order_item_id' => $line['order_item_id'],
                        'order_item_component_id' => $line['order_item_component_id'],
                        'at' => $dbNow,
                        'actor_id' => $actor,
                        'existing_history' => $lockedRow['reservation_history'] ?? null,
                    ]);
                    if (!$ok) {
                        throw new DomainException('Không thể giải phóng serial ' . $s['serial_code'] . '.');
                    }
                }
            }
        }

        self::quotas($order, $hold);
    }

    private static function quotas(array $order, bool $hold): void
    {
        if ($pid = $order['promotion_id'] ?? null) {
            if ($hold) {
                if (!PromotionModel::incrementPromotionUsed((int) $pid)) {
                    throw new DomainException('Ưu đãi đã hết hạn hoặc hết lượt sử dụng.');
                }
            } else {
                PromotionModel::decrementPromotionUsed((int) $pid);
            }
        }

        $required = [];
        foreach ($order['items'] as $line) {
            if ($sid = $line['flash_sale_item_id'] ?? null) {
                $required[(int) $sid] = ($required[(int) $sid] ?? 0) + (int) $line['quantity'];
            }
        }
        ksort($required);
        $now = date('Y-m-d H:i:s');
        foreach ($required as $sid => $qty) {
            if (!$hold) {
                PromotionModel::decrementFlashSold($sid, $qty);
                continue;
            }
            $sale = PromotionModel::lockFlashSaleItem($sid);
            if (!$sale || !$sale['sale_active'] || $sale['start_at'] > $now || $sale['end_at'] <= $now) {
                throw new DomainException('Flash Sale đã hết hạn hoặc ngừng áp dụng.');
            }
            if ($sale['max_per_user'] !== null) {
                if ($order['customer_id'] === null) {
                    throw new DomainException('Flash Sale giới hạn số lượng yêu cầu đăng nhập.');
                }
                $used = PromotionModel::customerFlashPurchased($sid, (int) $order['customer_id']);
                if ($used + $qty > $sale['max_per_user']) {
                    throw new DomainException('Flash Sale đã vượt hạn mức mỗi khách.');
                }
            }
            if (!PromotionModel::incrementFlashSold($sid, $qty)) {
                throw new DomainException('Flash Sale đã hết suất khuyến mãi.');
            }
        }
    }

    /**
     * Milestone 2 (confirmed -> shipping) or POS immediate export.
     * Creates 1 order_sale receipt, allocates FIFO lots for non-serial items, transitions serials to sold.
     * Lock order: orders -> product_variants (id ASC) -> inventory_receipt_items (FIFO id ASC) -> product_serials (id ASC).
     */
    public static function ship(array $order, int $actor, bool $posFromInStock = false): int
    {
        $lines = self::lines($order);
        usort($lines, static fn (array $a, array $b) =>
            ($a['variant_id'] <=> $b['variant_id'])
            ?: (($a['order_item_id'] ?? 0) <=> ($b['order_item_id'] ?? 0))
            ?: (($a['order_item_component_id'] ?? 0) <=> ($b['order_item_component_id'] ?? 0))
        );
        $variantIds = array_column($lines, 'variant_id');
        $variants = ProductModel::lockVariantsOrdered($variantIds);
        $allSerialIds = [];
        foreach ($lines as $line) {
            foreach ($line['serials'] as $s) {
                $allSerialIds[] = (int) $s['id'];
            }
        }
        $code = 'PX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $receiptId = InventoryModel::createReceipt([
            'receipt_code' => $code,
            'receipt_type' => 'export',
            'reason' => 'order_sale',
            'order_id' => $order['id'],
            'created_by' => $actor,
            'total_amount' => 0,
            'note' => 'Xuất bán đơn ' . $order['order_code'],
            'receipt_date' => date('Y-m-d H:i:s'),
        ]);

        $today = new DateTimeImmutable('today');
        $totalCost = 0;

        // Allocate non-serial FIFO lots first (variant_id ASC, iri.id ASC), then lock serials in id ASC
        foreach ($lines as $line) {
            $vid = $line['variant_id'];
            $v = $variants[$vid];
            if ($line['serials'] || $v['has_serial']) {
                continue;
            }
            $needed = $line['quantity'];
            $lots = InventoryModel::lockAvailableLotsFifo($vid);
            foreach ($lots as $lot) {
                $take = min($lot['remaining'], $needed);
                if ($take <= 0) continue;
                $lotCost = (float) $lot['unit_cost'];
                InventoryModel::addReceiptItem([
                    'receipt_id' => $receiptId,
                    'variant_id' => $vid,
                    'origin_item_id' => $lot['id'],
                    'order_item_id' => $line['order_item_id'],
                    'order_item_component_id' => $line['order_item_component_id'],
                    'quantity' => $take,
                    'unit_cost' => $lotCost,
                ]);
                $totalCost += $lotCost * $take;
                $needed -= $take;
                if ($needed === 0) break;
            }
            if ($needed > 0) {
                throw new DomainException('Số dư lô nhập không đủ để xuất hàng cho ' . $line['sku'] . '.');
            }
        }

        if ($allSerialIds) {
            SerialModel::lockByIdsOrdered($allSerialIds);
        }

        foreach ($lines as $line) {
            $vid = $line['variant_id'];
            $v = $variants[$vid];
            if (!$line['serials'] && !$v['has_serial']) {
                continue;
            }
            $unitCost = (float) $v['cost_price'];
            if (count($line['serials']) !== $line['quantity']) {
                throw new DomainException('Thiếu serial đã giữ cho ' . $line['sku'] . '.');
            }
            $end = self::addMonths($today, $line['months'])->format('Y-m-d');
            $start = $today->format('Y-m-d');

            $receiptItemId = InventoryModel::addReceiptItem([
                'receipt_id' => $receiptId,
                'variant_id' => $vid,
                'origin_item_id' => null,
                'order_item_id' => $line['order_item_id'],
                'order_item_component_id' => $line['order_item_component_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $unitCost,
            ]);
            $totalCost += $unitCost * $line['quantity'];

            $serials = $line['serials'];
            usort($serials, static fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);
            foreach ($serials as $s) {
                $ok = SerialModel::markSold(
                    (int) $s['id'],
                    $start,
                    $end,
                    $line['order_item_id'],
                    $line['order_item_component_id'],
                    $posFromInStock
                );
                if (!$ok) {
                    throw new DomainException('Serial ' . $s['serial_code'] . ' không ở trạng thái hợp lệ để xuất bán.');
                }
                InventoryModel::attachReceiptSerial($receiptItemId, (int) $s['id'], $vid);
            }
        }

        if ($totalCost > 0) {
            \App\Core\Database::execute('UPDATE inventory_receipts SET total_amount = ? WHERE id = ?', [$totalCost, $receiptId]);
        }
        return $receiptId;
    }

    /**
     * Branch B: Full return AFTER export (creates customer_return reversal receipt).
     * Lock order: orders -> product_variants (id ASC) -> inventory_receipts -> product_serials (id ASC).
     */
    public static function receiveReturn(array $order, int $actor, bool $inspected): void
    {
        $lines = InventoryModel::saleReceiptLines($order['id']);
        if (!$lines) {
            throw new DomainException('Không tìm thấy chi tiết xuất kho của đơn.');
        }

        // Lock variants in deterministic id ASC order before locking receipt & serials
        ProductModel::lockVariantsOrdered(array_column($lines, 'variant_id'));

        $exportReceipt = InventoryModel::lockSaleReceiptForOrder($order['id']);
        if (!$exportReceipt) {
            throw new DomainException('Không tìm thấy phiếu xuất gốc của đơn.');
        }

        // Group serialized lines by receipt_item_id and resolve delivered serials deterministically
        $groupedSerialLines = [];
        $nonSerialLines = [];
        $deliveredSerialIds = [];
        foreach ($lines as $line) {
            if ($line['serial_id'] !== null) {
                $delivered = WarrantyService::deliveredDevice($line);
                $sid = (int) $delivered['serial_id'];
                $line['_delivered_serial_id'] = $sid;
                $deliveredSerialIds[] = $sid;
                $groupedSerialLines[$line['receipt_item_id']][] = $line;
            } else {
                $nonSerialLines[] = $line;
            }
        }

        $lockedSerials = $deliveredSerialIds ? SerialModel::lockByIdsOrdered($deliveredSerialIds) : [];

        // Validate all serials BEFORE creating reversal receipt
        foreach ($groupedSerialLines as $group) {
            foreach ($group as $line) {
                $sid = (int) $line['_delivered_serial_id'];
                $serial = $lockedSerials[$sid] ?? null;
                if (!$serial || $serial['status'] !== 'sold'
                    || ($serial['order_item_id'] === null ? null : (int) $serial['order_item_id']) !== $line['order_item_id']
                    || ($serial['order_item_component_id'] === null ? null : (int) $serial['order_item_component_id']) !== $line['order_item_component_id']) {
                    throw new DomainException('Serial đang được xử lý hoặc chưa thể nhận lại.');
                }
            }
        }

        $returnCode = 'PN-TH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $returnReceiptId = InventoryModel::createReceipt([
            'receipt_code' => $returnCode,
            'receipt_type' => 'import',
            'reason' => 'customer_return',
            'order_id' => $order['id'],
            'reversal_of_id' => $exportReceipt['id'],
            'created_by' => $actor,
            'total_amount' => 0,
            'note' => 'Nhận trả hàng đơn ' . $order['order_code'],
            'receipt_date' => date('Y-m-d H:i:s'),
        ]);

        $totalCost = 0;
        foreach ($groupedSerialLines as $group) {
            $first = $group[0];
            $retItemId = InventoryModel::addReceiptItem([
                'receipt_id' => $returnReceiptId,
                'variant_id' => $first['variant_id'],
                'origin_item_id' => null,
                'order_item_id' => $first['order_item_id'],
                'order_item_component_id' => $first['order_item_component_id'],
                'quantity' => count($group),
                'unit_cost' => $first['unit_cost'],
            ]);
            $totalCost += $first['unit_cost'] * count($group);

            foreach ($group as $line) {
                $sid = (int) $line['_delivered_serial_id'];
                SerialModel::setStatus($sid, 'quarantine');
                InventoryModel::attachReceiptSerial($retItemId, $sid, $first['variant_id']);
            }
        }

        foreach ($nonSerialLines as $line) {
            InventoryModel::addReceiptItem([
                'receipt_id' => $returnReceiptId,
                'variant_id' => $line['variant_id'],
                'origin_item_id' => $inspected ? $line['origin_item_id'] : null,
                'order_item_id' => $line['order_item_id'],
                'order_item_component_id' => $line['order_item_component_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'],
            ]);
            $totalCost += $line['unit_cost'] * $line['quantity'];
            if ($inspected) {
                ProductModel::incrementStock($line['variant_id'], $line['quantity']);
            }
        }

        if ($totalCost > 0) {
            \App\Core\Database::execute('UPDATE inventory_receipts SET total_amount = ? WHERE id = ?', [$totalCost, $returnReceiptId]);
        }
    }

    public static function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $first = $date->modify('first day of this month')->modify('+' . $months . ' months');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), min((int) $date->format('d'), (int) $first->format('t')));
    }
}
