<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{InventoryModel, ProductModel, SerialModel, SupplierModel, WarrantyModel};
use DomainException;

final class WarrantyDesk
{
    public const STAFF = ['submitted' => 'received_by_staff', 'received_by_staff' => 'sent_to_supplier', 'supplier_returned' => 'ready_for_pickup', 'ready_for_pickup' => 'completed'];
    public const REJECTABLE = ['submitted', 'received_by_staff'];
    public const PARTNER = ['sent_to_supplier' => 'supplier_received', 'supplier_received' => 'supplier_processing', 'supplier_processing' => 'supplier_returned'];

    public static function partners(array $user): array
    {
        if ($user['role'] === 'ADMIN') {
            return array_column(SupplierModel::all(), null, 'id');
        }
        $partner = SupplierModel::findByUserId((int) $user['id']);
        return $partner ? [(int) $partner['id'] => $partner] : [];
    }

    public static function visible(array $claim, array $user): bool
    {
        return isset(self::partners($user)[$claim['supplier_id']])
            && !in_array($claim['status'], ['submitted', 'received_by_staff', 'rejected'], true);
    }

    public static function intake(array $f, int $actor): int
    {
        $serial = strtoupper(trim((string) ($f['serial'] ?? '')));
        if ($serial !== '') {
            $device = WarrantyService::forSerial($serial);
        } else {
            $lines = InventoryModel::saleReceiptLines(null, (int) ($f['item'] ?? 0));
            if (!$lines) throw new DomainException('Chọn dòng phiếu xuất hoặc nhập serial.');
            $device = WarrantyService::deliveredDevice($lines[0]);
        }
        if ($device['order']['customer_id'] === null) {
            WarrantyService::verifyPos($device['order']['order_code'], trim((string) ($f['secret'] ?? '')));
        }
        return WarrantyService::claim($device, null, null, trim((string) ($f['issue'] ?? '')), $actor);
    }

    public static function advance(array $f, array $user, bool $portal): void
    {
        Database::transaction(static function () use ($f, $user, $portal): void {
            $id = (int) ($f['id'] ?? 0);
            $claim = WarrantyModel::findById($id, true);
            if (!$claim || ($portal && ($user['role'] !== 'NCC' || !self::visible($claim, $user)))) {
                throw new DomainException('Phiếu không thuộc phạm vi xử lý.');
            }
            $old = $claim['status'];
            $target = (string) ($f['next'] ?? '');
            $rejecting = !$portal && $target === 'rejected' && in_array($old, self::REJECTABLE, true);
            $next = $rejecting ? 'rejected' : (($portal ? self::PARTNER : self::STAFF)[$old] ?? null);
            if (!$next || $target !== $next) {
                throw new DomainException('Trạng thái phiếu đã thay đổi.');
            }
            $note = trim((string) ($f['note'] ?? ''));
            if (mb_strlen($note) > 2000 || (in_array($next, ['supplier_returned', 'rejected'], true) && $note === '')) {
                throw new DomainException('Kiểm tra nội dung phản hồi / lý do (bắt buộc, tối đa 2.000 ký tự).');
            }

            $patch = ['status' => $next];
            if ($note !== '') $patch[$portal ? 'supplier_note' : 'staff_note'] = $note;
            if ($next === 'received_by_staff' || $rejecting) {
                $patch['received_by_staff_id'] = $claim['received_by_staff_id'] ?? $user['id'];
            }
            if ($rejecting && $claim['serial_id'] !== null) {
                $s = SerialModel::findById($claim['serial_id'], true);
                if ($s && $s['status'] === 'warranty_processing') {
                    SerialModel::setStatus($claim['serial_id'], 'sold');
                }
            }
            if ($next === 'supplier_returned' && trim((string) ($f['replacement'] ?? '')) !== '') {
                $patch['replacement_serial_id'] = self::registerReplacement($claim, strtoupper(trim((string) $f['replacement'])), $user['id']);
            }
            if ($next === 'completed') {
                self::deliver($claim, (string) ($f['handover'] ?? ''));
            }

            if (!WarrantyModel::updateClaim($id, $old, $patch)) {
                throw new DomainException('Trạng thái phiếu đã thay đổi.');
            }
            WarrantyModel::addLog($id, $user['id'], $old, $next, $note !== '' ? $note : null);
        }, 'READ COMMITTED');
    }

    private static function registerReplacement(array $claim, string $code, int $actor): int
    {
        if (!$claim['serial_id'] || mb_strlen($code) > 100 || SerialModel::codeExists($code)) {
            throw new DomainException('Cần mã serial mới chưa có trong kho cho thiết bị có serial.');
        }
        $receiptId = InventoryModel::createReceipt([
            'receipt_code' => 'PN-BH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'receipt_type' => 'import',
            'reason' => 'warranty_replacement',
            'supplier_id' => $claim['supplier_id'],
            'order_id' => null,
            'reversal_of_id' => null,
            'created_by' => $actor,
            'total_amount' => 0,
            'note' => 'Serial đổi mới cho phiếu ' . $claim['claim_code'],
            'receipt_date' => date('Y-m-d H:i:s'),
        ]);
        $itemId = InventoryModel::addReceiptItem([
            'receipt_id' => $receiptId,
            'variant_id' => $claim['variant_id'],
            'origin_item_id' => null,
            'order_item_id' => null,
            'order_item_component_id' => null,
            'quantity' => 1,
            'unit_cost' => 0,
        ]);
        $newSerialId = SerialModel::create([
            'serial_code' => $code,
            'variant_id' => $claim['variant_id'],
            'supplier_id' => $claim['supplier_id'],
            'import_receipt_id' => $receiptId,
            'status' => 'quarantine',
        ]);
        InventoryModel::attachReceiptSerial($itemId, $newSerialId, $claim['variant_id']);
        return $newSerialId;
    }

    private static function deliver(array $claim, string $choice): void
    {
        $replacement = $claim['replacement_serial_id'] ?? null;
        if ($choice !== ($replacement ? 'replace' : 'repair')) {
            throw new DomainException('Hướng bàn giao phải khớp thiết bị hãng gửi lại.');
        }
        if (!$claim['serial_id']) return;

        $lockIds = $replacement ? [$claim['serial_id'], $replacement] : [$claim['serial_id']];
        $locked = SerialModel::lockByIdsOrdered($lockIds);
        $old = $locked[$claim['serial_id']] ?? null;
        if (!$old || $old['status'] !== 'warranty_processing') {
            throw new DomainException('Serial cũ không ở trạng thái bảo hành.');
        }
        if ($replacement) {
            $new = $locked[$replacement] ?? null;
            if (!$new || $new['status'] !== 'quarantine' || $new['order_item_id'] !== null
                || $new['order_item_component_id'] !== null || (int) $old['variant_id'] !== (int) $new['variant_id']) {
                throw new DomainException('Serial thay thế không phù hợp.');
            }
            SerialModel::transferWarrantyToReplacement((int) $old['id'], (int) $new['id'], $old);
        } else {
            SerialModel::setStatus((int) $old['id'], 'sold');
        }
    }

    public static function details(array $rows, int $id, bool $includeIntakeLines = false, ?array $selectedClaim = null, ?array $intakeLines = null): array
    {
        $claim = $id > 0
            ? (array_column($rows, null, 'id')[$id] ?? $selectedClaim)
            : ($rows[0] ?? null);
        $line = $claim ? InventoryModel::saleReceiptLineById((int) $claim['sale_receipt_item_id']) : null;
        $lines = $intakeLines !== null
            ? $intakeLines
            : ($includeIntakeLines ? InventoryModel::recentSaleLinesForIntake(100) : []);

        $receiptIds = array_column($lines, 'receipt_id');
        $variantIds = array_merge(array_column($rows, 'variant_id'), array_column($lines, 'variant_id'));
        $serialIds = array_column($lines, 'serial_id');
        if ($line) {
            $receiptIds[] = $line['receipt_id'];
            $variantIds[] = $line['variant_id'];
            if ($line['serial_id'] !== null) $serialIds[] = $line['serial_id'];
        }
        if ($claim) {
            $variantIds[] = $claim['variant_id'];
            if ($claim['serial_id'] !== null) $serialIds[] = $claim['serial_id'];
            if ($claim['replacement_serial_id'] !== null) $serialIds[] = $claim['replacement_serial_id'];
        }

        $receipts = InventoryModel::receiptCodesByIds($receiptIds);
        $events = $claim ? WarrantyModel::logsForClaim($claim['id']) : [];
        $coverage = ($claim && $claim['serial_id']) ? SerialModel::findById($claim['serial_id']) : null;
        return compact('rows', 'claim', 'lines', 'receipts', 'line', 'events', 'coverage') + [
            'statuses' => AccountOrders::CLAIM_STATUS,
            'serials' => SerialModel::codesMapByIds($serialIds),
            'skus' => ProductModel::variantSkusByIds($variantIds),
        ];
    }
}
