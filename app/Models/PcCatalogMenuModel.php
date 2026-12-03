<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Narrow read queries for PcCatalogMenu coverage computation.
 */
final class PcCatalogMenuModel
{
    public static function activeSkusByCategoryIds(array $categoryIds): array
    {
        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        if (!$categoryIds) {
            return [];
        }

        $inCat = implode(',', array_fill(0, count($categoryIds), '?'));
        $now = date('Y-m-d H:i:s');

        return Database::fetchAll(
            "SELECT pv.id AS variant_id,
                    p.id AS product_id,
                    p.category_id,
                    b.slug AS brand_slug,
                    CASE WHEN fs_a.flash_price IS NOT NULL AND fs_a.flash_price < COALESCE(pv.sale_price, pv.price)
                         THEN fs_a.flash_price
                         ELSE COALESCE(pv.sale_price, pv.price)
                    END AS effective_price
             FROM products p
             JOIN brands b ON b.id = p.brand_id
             JOIN product_variants pv ON pv.product_id = p.id AND pv.is_active = 1
             LEFT JOIN (
                 SELECT fsi.variant_id, MIN(fsi.flash_price) AS flash_price
                 FROM flash_sale_items fsi
                 JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
                 WHERE fs.is_active = 1 AND fs.start_at <= ? AND ? < fs.end_at
                   AND fsi.sold_count < fsi.quantity_limit
                 GROUP BY fsi.variant_id
             ) fs_a ON fs_a.variant_id = pv.id
             WHERE p.deleted_at IS NULL
               AND p.is_active = 1
               AND p.category_id IN ({$inCat})",
            array_merge([$now, $now], $categoryIds)
        );
    }

    public static function filterableAttributesByProducts(array $productIds, array $attributeCodes): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        $attributeCodes = array_values(array_unique(array_filter(array_map('strval', $attributeCodes))));
        if (!$productIds || !$attributeCodes) {
            return [];
        }

        $inProd = implode(',', array_fill(0, count($productIds), '?'));
        $inAttr = implode(',', array_fill(0, count($attributeCodes), '?'));

        return Database::fetchAll(
            "SELECT pa.product_id, pa.variant_id, a.code, pa.value_text, pa.value_number
             FROM product_attributes pa
             JOIN attributes a ON a.id = pa.attribute_id
             WHERE pa.product_id IN ({$inProd})
               AND a.is_filterable = 1
               AND a.code IN ({$inAttr})",
            array_merge($productIds, $attributeCodes)
        );
    }
}
