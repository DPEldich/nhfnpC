<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{BuildPcModel, CategoryModel, ProductModel};
use DomainException;

final class PcBuilds
{
    public const SLOTS = ['cpu' => 'Bộ xử lý', 'mainboard' => 'Bo mạch chủ', 'ram' => 'Bộ nhớ RAM',
        'vga' => 'Card đồ họa', 'ssd' => 'Ổ SSD', 'hdd' => 'Ổ cứng HDD', 'psu' => 'Bộ nguồn',
        'case' => 'Vỏ máy', 'cooler' => 'Tản nhiệt CPU', 'fan' => 'Quạt thùng máy'];
    public const MULTIPLE = ['ram', 'ssd', 'hdd', 'fan'];
    private const EXTRA_SLOTS = ['monitor' => 'Màn hình', 'keyboard' => 'Bàn phím',
        'mouse' => 'Chuột', 'headset' => 'Tai nghe', 'other' => 'Khác'];

    public static function catalog(): array
    {
        $categories = array_column(CategoryModel::all(), 'component_slot', 'id');
        $catalog = [];
        foreach (ProductModel::all(true) as $p) {
            $slot = $categories[$p['category_id']] ?? null;
            if (!$slot || !isset(self::SLOTS[$slot])) continue;
            foreach ($p['variants'] as $v) {
                if (!$v['is_active']) continue;
                $catalog[$v['id']] = [
                    'id' => $v['id'], 'slot' => $slot, 'sku' => $v['sku'],
                    'name' => $p['name'], 'version' => $v['variant_name'], 'image' => asset($v['image_url']),
                    'price' => $v['sale_price'] ?? $v['price'], 'stock' => $v['stock_quantity'],
                    'brand' => trim((string) ($p['brand'] ?? '')),
                    'specs' => ProductModel::specifications($p, $v),
                ];
            }
        }
        return $catalog;
    }

    public static function saved(int $owner): array
    {
        return BuildPcModel::listByUser($owner);
    }

    public static function quote(int $buildId, int $userId): ?array
    {
        $build = BuildPcModel::findQuoteByIdForUser($buildId, $userId);
        if (!$build) {
            return null;
        }
        $tz = new \DateTimeZone((string) app_config('timezone', 'Asia/Ho_Chi_Minh'));
        $issuedAt = new \DateTimeImmutable('now', $tz);
        $slotLabels = self::SLOTS + self::EXTRA_SLOTS;

        $lines = [];
        $totalQuantity = 0;
        $grandTotal = 0;
        foreach ($build['items'] as $row) {
            $unitPrice = $row['sale_price'] ?? $row['price'];
            $quantity = $row['quantity'];
            $lineTotal = $unitPrice * $quantity;
            $isActive = $row['product_is_active'] === 1
                && $row['variant_is_active'] === 1
                && $row['product_deleted_at'] === null;
            $totalQuantity += $quantity;
            $grandTotal += $lineTotal;
            $lines[] = [
                'slot_label' => $slotLabels[$row['slot_type']] ?? $row['slot_type'],
                'sku' => $row['sku'],
                'product_name' => $row['product_name'],
                'variant_name' => $row['variant_name'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'warranty_months' => $row['warranty_months'],
                'is_active' => $isActive,
            ];
        }

        return [
            'id' => $build['id'],
            'name' => $build['name'],
            'issued_at_iso' => $issuedAt->format(DATE_ATOM),
            'issued_at_display' => $issuedAt->format('d/m/Y · H:i'),
            'items' => $lines,
            'total_quantity' => $totalQuantity,
            'grand_total' => $grandTotal,
            'is_empty' => $lines === [],
        ];
    }

    public static function items(mixed $input, array $catalog): array
    {
        if (!is_array($input) || !$input) throw new DomainException('Hãy chọn ít nhất một linh kiện.');
        $used = [];
        foreach ($input as $id => $quantity) {
            $part = $catalog[$id] ?? null;
            if (!$part || !is_int($quantity) || $quantity < 1 || $quantity > 999) {
                throw new DomainException('Linh kiện hoặc số lượng không hợp lệ.');
            }
            $slot = $part['slot'];
            if (!in_array($slot, self::MULTIPLE, true) && (isset($used[$slot]) || $quantity !== 1)) {
                throw new DomainException('Mỗi khe đơn chỉ nhận một linh kiện.');
            }
            $used[$slot] = true;
        }
        return $input;
    }

    public static function persist(int $owner, array $data, bool $delete): ?array
    {
        $id = $data['id'] ?? '';
        $name = $data['name'] ?? '';
        if (!is_string($id) || !is_string($name)) throw new DomainException('Cấu hình không hợp lệ.');
        if (!$delete && (trim($name) === '' || mb_strlen($name) > 150)) {
            throw new DomainException('Tên cấu hình cần có từ 1 đến 150 ký tự.');
        }
        $catalog = $delete ? [] : self::catalog();
        $items = $delete ? [] : self::items($data['items'] ?? null, $catalog);
        return Database::transaction(static function () use ($owner, $id, $name, $items, $catalog, $delete, $data): ?array {
            $buildId = $id === '' ? null : (int) $id;
            $expectedRev = null;
            if ($buildId !== null || $delete) {
                if (!$buildId) throw new DomainException('Cấu hình không hợp lệ.');
                $old = BuildPcModel::lockByIdForUser($buildId, $owner);
                $rev = filter_var($data['revision'] ?? null, FILTER_VALIDATE_INT);
                if (!$old || $rev === false || $old['revision'] !== $rev) {
                    throw new DomainException('Cấu hình đã thay đổi. Hãy tải lại trang.');
                }
                $expectedRev = $rev;
            }
            if ($delete) {
                BuildPcModel::delete($buildId, $owner, $expectedRev);
                return null;
            }
            $slots = array_column($catalog, 'slot', 'id');
            return BuildPcModel::save($owner, $buildId, trim($name), $items, $slots, $expectedRev);
        });
    }
}
