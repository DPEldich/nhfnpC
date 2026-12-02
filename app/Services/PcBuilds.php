<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\DemoStore;
use App\Data\MockData;
use DomainException;

final class PcBuilds
{
    public const SLOTS = ['cpu' => 'Bộ xử lý', 'mainboard' => 'Bo mạch chủ', 'ram' => 'Bộ nhớ RAM',
        'vga' => 'Card đồ họa', 'ssd' => 'Ổ SSD', 'hdd' => 'Ổ cứng HDD', 'psu' => 'Bộ nguồn',
        'case' => 'Vỏ máy', 'cooler' => 'Tản nhiệt CPU', 'fan' => 'Quạt thùng máy'];
    public const MULTIPLE = ['ram', 'ssd', 'hdd', 'fan'];

    public static function catalog(): array
    {
        $categories = array_column(MockData::rows('categories'), 'component_slot', 'id');
        $catalog = [];
        foreach (MockData::products() as $p) {
            $slot = $categories[$p['category_id']];
            if (!$p['is_active'] || !isset(self::SLOTS[$slot])) continue;
            foreach ($p['variants'] as $v) {
                if (!$v['is_active']) continue;
                $catalog[$v['id']] = ['id' => $v['id'], 'slot' => $slot, 'sku' => $v['sku'],
                    'name' => $p['name'], 'version' => $v['variant_name'], 'image' => asset($v['image_url']),
                    'price' => $v['sale_price'] ?? $v['price'], 'stock' => $v['stock_quantity'],
                    'specs' => MockData::specifications($p, $v)];
            }
        }
        return $catalog;
    }

    private static function initial(int $owner): array
    {
        $saved = [];
        foreach (MockData::rows('pc_builds') as $row) {
            if ($row['user_id'] !== $owner) continue;
            $items = array_filter(MockData::rows('pc_build_items'), static fn ($i) => $i['build_id'] === $row['id']);
            $saved[$row['id']] = ['id' => (string) $row['id'], 'name' => $row['name'], 'revision' => 1,
                'items' => array_column($items, 'quantity', 'variant_id')];
        }
        return $saved;
    }

    public static function saved(int $owner): array
    {
        return array_values(DemoStore::rows('pc_builds')[$owner] ?? self::initial($owner));
    }

    public static function items(mixed $input, array $catalog): array
    {
        if (!is_array($input) || !$input) throw new DomainException('Hãy chọn ít nhất một linh kiện.');
        $used = [];
        foreach ($input as $id => $quantity) {
            $part = $catalog[$id] ?? null;
            if (!$part || !is_int($quantity) || $quantity < 1 || $quantity > 999)
                throw new DomainException('Linh kiện hoặc số lượng không hợp lệ.');
            $slot = $part['slot'];
            if (!in_array($slot, self::MULTIPLE, true) && (isset($used[$slot]) || $quantity !== 1))
                throw new DomainException('Mỗi khe đơn chỉ nhận một linh kiện.');
            $used[$slot] = true;
        }
        return $input;
    }

    public static function persist(int $owner, array $data, bool $delete): ?array
    {
        $id = $data['id'] ?? '';
        $name = $data['name'] ?? '';
        if (!is_string($id) || !is_string($name)) throw new DomainException('Cấu hình không hợp lệ.');
        if (!$delete && (trim($name) === '' || mb_strlen($name) > 150))
            throw new DomainException('Tên cấu hình cần có từ 1 đến 150 ký tự.');
        $items = $delete ? [] : self::items($data['items'] ?? null, self::catalog());
        return DemoStore::update('pc_builds', static function (array &$all) use ($owner, $id, $name, $items, $delete, $data) {
            $all[$owner] ??= self::initial($owner);
            if ($id !== '' || $delete) {
                $old = $all[$owner][$id] ?? null;
                if (!$old || $old['revision'] !== ($data['revision'] ?? null))
                    throw new DomainException('Cấu hình đã thay đổi. Hãy tải lại trang.');
            }
            if ($delete) {
                unset($all[$owner][$id]);
                return null;
            }
            $key = $id === '' ? bin2hex(random_bytes(12)) : $id;
            return $all[$owner][$key] = ['id' => $key, 'name' => trim($name), 'items' => $items,
                'revision' => ($old['revision'] ?? 0) + 1];
        });
    }
}
