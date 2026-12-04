<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{CategoryModel, ProductModel};

final class ProductEditor
{
    public const TYPES = ['component' => 'Linh kiện', 'prebuilt_pc' => 'PC ráp sẵn', 'gear' => 'Gaming gear', 'accessory' => 'Phụ kiện'];

    public static function categoryAttributes(): array
    {
        return CategoryModel::categoryAttributesMap();
    }

    public static function requiredAttributes(): array
    {
        return CategoryModel::requiredAttributesMap();
    }

    public static function listing(array $filters): array
    {
        $categories = CategoryModel::byId();
        $matched = [];
        $allVariantIds = [];
        foreach (ProductModel::all(false) as $p) {
            $category = $categories[$p['category_id']] ?? ['id' => 0, 'parent_id' => null, 'name' => '—'];
            $sku = implode(' ', array_column($p['variants'], 'sku'));
            if (($filters['q'] !== '' && mb_stripos($p['name'] . ' ' . $sku, $filters['q']) === false)
                || ($filters['category'] && !in_array((int) $filters['category'], [$category['id'], $category['parent_id']], true))
                || ($filters['brand'] && $filters['brand'] !== (string) $p['brand_id'])
                || ($filters['type'] && $filters['type'] !== $p['product_type'])
                || ($filters['status'] !== '' && $filters['status'] !== (string) $p['is_active'])) {
                continue;
            }
            $matched[] = $p + ['category_name' => $category['name']];
            foreach ($p['variants'] as $v) {
                $allVariantIds[] = (int) $v['id'];
            }
        }
        $deps = ProductModel::removalDependenciesForVariants($allVariantIds);
        $rows = [];
        foreach ($matched as $p) {
            $rows[] = $p + [
                'removal' => ProductService::removalDecision($p, array_column($p['variants'], 'id'), $deps),
            ];
        }
        return array_reverse($rows);
    }

    public static function allowedTypesByCategory(): array
    {
        return CategoryModel::allowedProductTypesMap();
    }

    public static function options(): array
    {
        return [
            'categories' => CategoryModel::tree(),
            'brands' => CategoryModel::brands(),
            'types' => self::TYPES,
        ];
    }

    public static function components(?array $product = null): array
    {
        $extraIds = [];
        foreach ($product['variants'] ?? [] as $variant) {
            foreach ($variant['components'] ?? [] as $comp) {
                if (!empty($comp['component_variant_id'])) {
                    $extraIds[] = (int) $comp['component_variant_id'];
                }
            }
        }
        return ProductModel::componentVariantsForEditor($extraIds);
    }
}
