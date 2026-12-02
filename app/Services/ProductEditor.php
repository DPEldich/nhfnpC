<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\MockData;

final class ProductEditor
{
    public const TYPES = ['component' => 'Linh kiện', 'prebuilt_pc' => 'PC ráp sẵn', 'gear' => 'Gaming gear', 'accessory' => 'Phụ kiện'];

    // Attribute IDs in the same order as category_attributes in seed_demo.sql.
    public const ATTRIBUTES = [7 => [1,16], 8 => [1,3,4,7,9,15], 9 => [3,5,6,8], 10 => [18,16,11],
        11 => [19,20], 12 => [17], 13 => [10,12,14], 14 => [2,13], 3 => [21,22,23,24], 15 => [25], 16 => [25]];

    public static function orderVariants(): array
    {
        $ids = array_merge(array_column(MockData::rows('order_items'), 'variant_id'),
            array_column(MockData::rows('order_item_components'), 'component_variant_id'));
        return array_fill_keys($ids, true);
    }

    public static function listing(array $filters): array
    {
        $categories = array_column(MockData::rows('categories'), null, 'id');
        $sold = self::orderVariants();
        $rows = [];
        foreach (MockData::products() as $p) {
            $category = $categories[$p['category_id']];
            $sku = implode(' ', array_column($p['variants'], 'sku'));
            if (($filters['q'] !== '' && mb_stripos($p['name'] . ' ' . $sku, $filters['q']) === false)
                || ($filters['category'] && !in_array((int)$filters['category'], [$category['id'], $category['parent_id']], true))
                || ($filters['brand'] && $filters['brand'] !== (string)$p['brand_id'])
                || ($filters['type'] && $filters['type'] !== $p['product_type'])
                || ($filters['status'] !== '' && $filters['status'] !== (string)$p['is_active'])) continue;
            $rows[] = $p + ['category_name' => $category['name'], 'has_sold' => (bool)array_intersect_key(array_column($p['variants'], null, 'id'), $sold)];
        }
        return array_reverse($rows);
    }

    public static function options(): array
    {
        return ['categories' => MockData::categories(), 'brands' => MockData::rows('brands'), 'types' => self::TYPES];
    }

    public static function components(): array
    {
        $slots = array_column(MockData::rows('categories'), 'component_slot', 'id');
        $parts = [];
        foreach (MockData::products() as $p) {
            if ($p['product_type'] !== 'component') continue;
            $slot = $slots[$p['category_id']] ?? 'other';
            foreach ($p['variants'] as $v) {
                $parts[$v['id']] = ['id' => $v['id'], 'label' => $v['sku'] . ' · ' . $p['name'], 'slot' => $slot];
            }
        }
        return $parts;
    }
}
