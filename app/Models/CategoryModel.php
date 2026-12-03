<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CategoryModel
{
    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT id, parent_id, name, slug, component_slot, icon_url, sort_order, is_active
             FROM categories
             WHERE is_active = 1
             ORDER BY sort_order ASC, id ASC'
        );
    }

    public static function tree(): array
    {
        $categories = array_column(self::all(), null, 'id');
        foreach ($categories as $category) {
            if ($category['parent_id'] !== null && isset($categories[$category['parent_id']])) {
                $categories[$category['parent_id']]['children'][] = $category;
            }
        }
        return array_filter($categories, static fn (array $c) => $c['parent_id'] === null);
    }

    public static function byId(): array
    {
        return array_column(self::all(), null, 'id');
    }

    public static function bySlug(): array
    {
        return array_column(self::all(), null, 'slug');
    }

    public static function brands(): array
    {
        return Database::fetchAll(
            'SELECT id, name, slug, logo_url, is_active FROM brands WHERE is_active = 1 ORDER BY id ASC'
        );
    }

    public static function allIncludingInactive(): array
    {
        return Database::fetchAll(
            'SELECT id, parent_id, name, slug, component_slot, icon_url, sort_order, is_active
             FROM categories
             ORDER BY sort_order ASC, id ASC'
        );
    }

    public static function treeIncludingInactive(): array
    {
        $categories = array_column(self::allIncludingInactive(), null, 'id');
        foreach ($categories as $category) {
            if ($category['parent_id'] !== null && isset($categories[$category['parent_id']])) {
                $categories[$category['parent_id']]['children'][] = $category;
            }
        }
        return array_filter($categories, static fn (array $c) => $c['parent_id'] === null);
    }

    public static function brandsIncludingInactive(): array
    {
        return Database::fetchAll(
            'SELECT id, name, slug, logo_url, is_active FROM brands ORDER BY name ASC, id ASC'
        );
    }

    /**
     * Expands a selected category ID to itself plus all descendant category IDs.
     *
     * @return int[]
     */
    public static function expandIds(int $categoryId): array
    {
        $all = self::allIncludingInactive();
        $exists = false;
        $children = [];
        foreach ($all as $row) {
            $id = (int) $row['id'];
            if ($id === $categoryId) {
                $exists = true;
            }
            if ($row['parent_id'] !== null) {
                $children[(int) $row['parent_id']][] = $id;
            }
        }
        if (!$exists) {
            return [];
        }
        $ids = [$categoryId];
        $queue = [$categoryId];
        while ($queue) {
            $current = array_shift($queue);
            foreach ($children[$current] ?? [] as $childId) {
                if (!in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }
        return $ids;
    }

    public static function attributes(): array
    {
        return Database::fetchAll(
            'SELECT id, code, name, unit, data_type, is_multi_value, is_filterable, is_highlight, is_compatibility_key
             FROM attributes
             ORDER BY id ASC'
        );
    }

    public static function categoryAttributesPolicy(): array
    {
        $rows = Database::fetchAll(
            'SELECT ca.category_id, ca.attribute_id, ca.is_required, ca.sort_order
             FROM category_attributes ca
             JOIN attributes a ON a.id = ca.attribute_id
             ORDER BY ca.category_id ASC, ca.sort_order ASC, ca.attribute_id ASC'
        );
        $policy = [];
        foreach ($rows as $row) {
            $catId = (int) $row['category_id'];
            $attrId = (int) $row['attribute_id'];
            $policy[$catId][$attrId] = [
                'attribute_id' => $attrId,
                'is_required' => (int) $row['is_required'],
                'sort_order' => (int) $row['sort_order'],
            ];
        }
        return $policy;
    }

    public static function categoryAttributes(int $categoryId): array
    {
        $rows = Database::fetchAll(
            'SELECT ca.attribute_id, ca.is_required, ca.sort_order
             FROM category_attributes ca
             JOIN attributes a ON a.id = ca.attribute_id
             WHERE ca.category_id = ?
             ORDER BY ca.sort_order ASC, ca.attribute_id ASC',
            [$categoryId]
        );
        $policy = [];
        foreach ($rows as $row) {
            $attrId = (int) $row['attribute_id'];
            $policy[$attrId] = [
                'attribute_id' => $attrId,
                'is_required' => (int) $row['is_required'],
                'sort_order' => (int) $row['sort_order'],
            ];
        }
        return $policy;
    }

    public static function categoryAttributesMap(): array
    {
        $map = [];
        foreach (self::categoryAttributesPolicy() as $catId => $attrs) {
            $map[$catId] = array_keys($attrs);
        }
        return $map;
    }

    public static function requiredAttributesMap(): array
    {
        $map = [];
        foreach (self::categoryAttributesPolicy() as $catId => $attrs) {
            foreach ($attrs as $attrId => $meta) {
                if (!empty($meta['is_required'])) {
                    $map[$catId][] = $attrId;
                }
            }
        }
        return $map;
    }
}
