<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{FinanceModel, InventoryModel, ProductModel, SerialModel, SupplierModel};
use DomainException;

final class RetailStock
{
    public static function number(mixed $value, int $minimum = 1, int $maximum = 999999999): int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT);
        if ($n === false || $n < $minimum || $n > $maximum) {
            throw new DomainException('Số lượng hoặc số tiền ngoài phạm vi cho phép.');
        }
        return $n;
    }

    public static function catalog(): array
    {
        $rows = [];
        foreach (ProductModel::all(true) as $p) {
            foreach ($p['variants'] as $v) {
                if (!$v['is_active']) continue;
                $rows[$v['id']] = [
                    'id' => $v['id'], 'sku' => $v['sku'], 'name' => $p['name'], 'variant' => $v['variant_name'],
                    'price' => $v['sale_price'] ?? $v['price'], 'type' => $p['product_type'],
                    'months' => $p['warranty_months'], 'image' => $v['image_url'],
                    'serial' => (bool) $p['has_serial'], 'stock' => $v['stock_quantity'],
                    'parts' => $v['components'],
                ];
            }
        }
        return $rows;
    }

    public static function receipts(): array
    {
        return InventoryModel::receipts();
    }

    public static function receive(array $f, int $actor): int
    {
        return Database::transaction(static function () use ($f, $actor): int {
            $supplier = SupplierModel::findById((int) ($f['supplier'] ?? 0));
            if (!$supplier || $supplier['status'] !== 'active' || empty($f['lines']) || !is_array($f['lines'])) {
                throw new DomainException('Chọn nhà cung cấp và thêm hàng nhập.');
            }
            $catalog = self::catalog();
            $parsed = [];
            $seenCodes = [];
            $total = 0;

            foreach ($f['lines'] as $l) {
                $v = $catalog[(int) ($l['variant'] ?? 0)] ?? null;
                if (!$v || $v['type'] === 'prebuilt_pc') throw new DomainException('Chọn SKU nhập kho hợp lệ.');
                $qty = self::number($l['qty'] ?? '', 1, 10000);
                $cost = self::number($l['cost'] ?? '', 0);
                $codes = preg_split('/[\s,;]+/u', trim((string) ($l['serials'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if (count($codes) !== ($v['serial'] ? $qty : 0)) {
                    throw new DomainException('Danh sách serial phải khớp số lượng và loại hàng.');
                }
                $upperCodes = [];
                foreach ($codes as $code) {
                    $code = mb_strtoupper($code);
                    $key = mb_strtolower($code);
                    if (isset($seenCodes[$key]) || mb_strlen($code) > 100 || SerialModel::codeExists($code)) {
                        throw new DomainException('Serial trùng hoặc quá dài: ' . $code);
                    }
                    $seenCodes[$key] = true;
                    $upperCodes[] = $code;
                }
                $parsed[] = ['variant_id' => $v['id'], 'qty' => $qty, 'cost' => $cost, 'codes' => $upperCodes];
                $total += $qty * $cost;
            }

            // Lock variants in deterministic order before updating stock
            ProductModel::lockVariantsOrdered(array_column($parsed, 'variant_id'));

            $receiptCode = 'PN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $receiptId = InventoryModel::createReceipt([
                'receipt_code' => $receiptCode,
                'receipt_type' => 'import',
                'reason' => 'supplier_import',
                'supplier_id' => $supplier['id'],
                'order_id' => null,
                'reversal_of_id' => null,
                'created_by' => $actor,
                'total_amount' => $total,
                'note' => 'Nhập hàng từ ' . $supplier['company_name'],
                'receipt_date' => date('Y-m-d H:i:s'),
            ]);

            foreach ($parsed as $line) {
                $itemId = InventoryModel::addReceiptItem([
                    'receipt_id' => $receiptId,
                    'variant_id' => $line['variant_id'],
                    'origin_item_id' => null,
                    'order_item_id' => null,
                    'order_item_component_id' => null,
                    'quantity' => $line['qty'],
                    'unit_cost' => $line['cost'],
                ]);
                foreach ($line['codes'] as $code) {
                    $serialId = SerialModel::create([
                        'serial_code' => $code,
                        'variant_id' => $line['variant_id'],
                        'supplier_id' => $supplier['id'],
                        'import_receipt_id' => $receiptId,
                        'status' => 'in_stock',
                    ]);
                    InventoryModel::attachReceiptSerial($itemId, $serialId, $line['variant_id']);
                }
                ProductModel::incrementStock($line['variant_id'], $line['qty']);
                if ($line['cost'] > 0) {
                    ProductModel::updateVariantCost($line['variant_id'], (float) $line['cost']);
                }
            }

            return $receiptId;
        }, 'READ COMMITTED');
    }

    public static function expense(int $receiptId, int $actor): void
    {
        Database::transaction(static function () use ($receiptId, $actor): void {
            $r = InventoryModel::findReceiptById($receiptId, true);
            if (!$r || $r['reason'] !== 'supplier_import' || !$r['total_amount']) {
                throw new DomainException('Phiếu không có chi phí nhập kho.');
            }
            $key = 'import:' . $receiptId;
            if (FinanceModel::eventExists($key)) return;
            FinanceModel::insert([
                'transaction_code' => 'TC-KHO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
                'event_key' => $key,
                'type' => 'expense',
                'category' => 'stock_import',
                'amount' => $r['total_amount'],
                'order_id' => null,
                'inventory_receipt_id' => $receiptId,
                'created_by' => $actor,
                'description' => 'Chi nhập kho ' . $r['receipt_code'],
                'transaction_date' => date('Y-m-d H:i:s'),
            ]);
        }, 'READ COMMITTED');
    }
}
