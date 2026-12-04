<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\PcGamingCurator;

final class ProductModel
{
    private const DIACRITICS = [
        'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
        'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
        'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
        'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
        'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
        'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y','đ'=>'d',
    ];

    private const MAIN_FACETS = ['socket', 'ram_type', 'vram_gb', 'connection_type', 'storage_interface'];

    public static function all(bool $onlyActive = false): array
    {
        $where = $onlyActive ? 'WHERE p.deleted_at IS NULL AND p.is_active = 1' : 'WHERE p.deleted_at IS NULL';
        $rawProducts = Database::fetchAll(
            "SELECT p.*, b.name AS brand, b.slug AS brand_slug
             FROM products p
             JOIN brands b ON b.id = p.brand_id
             {$where}
             ORDER BY p.id ASC"
        );
        return self::hydrateProducts($rawProducts);
    }

    public static function findBySlug(string $slug): ?array
    {
        if ($slug === '') {
            return null;
        }
        $row = Database::fetchOne(
            'SELECT p.*, b.name AS brand, b.slug AS brand_slug
             FROM products p
             JOIN brands b ON b.id = p.brand_id
             WHERE p.slug = ? AND p.deleted_at IS NULL
             LIMIT 1',
            [$slug]
        );
        if (!$row) {
            return null;
        }
        $hydrated = self::hydrateProducts([$row]);
        return $hydrated ? reset($hydrated) : null;
    }

    public static function findBySku(string $sku): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $row = Database::fetchOne(
            'SELECT p.*, b.name AS brand, b.slug AS brand_slug
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             JOIN brands b ON b.id = p.brand_id
             WHERE pv.sku = ? AND p.deleted_at IS NULL AND p.is_active = 1 AND pv.is_active = 1
             LIMIT 1',
            [$sku]
        );
        if (!$row) {
            return null;
        }
        $hydrated = self::hydrateProducts([$row]);
        return $hydrated ? reset($hydrated) : null;
    }

    /**
     * Targeted hydration for an explicit slice of product rows (avoids full-catalog scans).
     */
    private static function hydrateProducts(array $rawProducts): array
    {
        if (!$rawProducts) {
            return [];
        }

        $products = [];
        foreach ($rawProducts as $row) {
            $id = (int) $row['id'];
            $products[$id] = self::normalizeProduct($row) + [
                'attributes' => [], 'variants' => [], 'images' => [],
            ];
        }

        $productIds = array_keys($products);
        $inP = implode(',', array_fill(0, count($productIds), '?'));

        $variants = [];
        foreach (Database::fetchAll("SELECT * FROM product_variants WHERE product_id IN ({$inP}) ORDER BY id ASC", $productIds) as $row) {
            $v = self::normalizeVariant($row);
            $variants[$v['id']] = $v + ['attributes' => [], 'components' => []];
        }

        $definitions = array_column(CategoryModel::attributes(), null, 'id');
        foreach (Database::fetchAll("SELECT * FROM product_attributes WHERE product_id IN ({$inP}) ORDER BY id ASC", $productIds) as $row) {
            $pid = (int) $row['product_id'];
            if (!isset($products[$pid]) || !isset($definitions[(int) $row['attribute_id']])) {
                continue;
            }
            $attr = self::normalizeAttr($row) + $definitions[(int) $row['attribute_id']];
            if ($attr['variant_id'] === null) {
                $products[$pid]['attributes'][] = $attr;
            } elseif (isset($variants[$attr['variant_id']])) {
                $variants[$attr['variant_id']]['attributes'][] = $attr;
            }
        }

        if ($variants) {
            $variantIds = array_keys($variants);
            $inV = implode(',', array_fill(0, count($variantIds), '?'));
            $bomRows = Database::fetchAll(
                "SELECT * FROM pc_prebuilt_items WHERE prebuilt_variant_id IN ({$inV}) ORDER BY sort_order ASC, id ASC",
                $variantIds
            );
            if ($bomRows) {
                $compVids = array_values(array_unique(array_map(static fn ($r) => (int) $r['component_variant_id'], $bomRows)));
                [$compProducts, $compVariants] = self::loadComponentData($compVids, $definitions);
                foreach ($bomRows as $row) {
                    $parentVid = (int) $row['prebuilt_variant_id'];
                    $compVid = (int) $row['component_variant_id'];
                    if (!isset($variants[$parentVid]) || !isset($compVariants[$compVid])) {
                        continue;
                    }
                    $part = $compVariants[$compVid];
                    $partProduct = $compProducts[$part['product_id']] ?? null;
                    if (!$partProduct) {
                        continue;
                    }
                    $isPartAvailable = !empty($part['is_active'])
                        && !empty($partProduct['is_active'])
                        && ($partProduct['deleted_at'] ?? null) === null;
                    $variants[$parentVid]['components'][] = [
                        'id' => (int) $row['id'],
                        'prebuilt_variant_id' => $parentVid,
                        'component_variant_id' => $compVid,
                        'slot_type' => $row['slot_type'],
                        'quantity' => (int) $row['quantity'],
                        'sort_order' => (int) $row['sort_order'],
                        'sku' => $part['sku'],
                        'variant_name' => $part['variant_name'],
                        'stock_quantity' => $isPartAvailable ? $part['stock_quantity'] : 0,
                        'is_active' => $isPartAvailable,
                        'is_deleted' => ($partProduct['deleted_at'] ?? null) !== null,
                        'specs' => self::specifications($partProduct, $part + ['attributes' => $part['attributes'] ?? []]),
                        'name' => $partProduct['name'],
                        'warranty_months' => $partProduct['warranty_months'],
                    ];
                }
            }

            $activeFlash = PromotionModel::activeFlashPrices($variantIds);
            foreach ($variants as $variant) {
                $regular = $variant['sale_price'] ?? $variant['price'];
                $flash = $activeFlash[$variant['id']] ?? null;
                if ($flash && $flash['flash_price'] >= $regular) {
                    $flash = null;
                }
                $variant['flash_sale'] = $flash;
                $variant['effective_price'] = $flash ? $flash['flash_price'] : $regular;
                if (($products[$variant['product_id']]['product_type'] ?? '') === 'prebuilt_pc' && empty($variant['components'])) {
                    $variant['stock_quantity'] = 0;
                }
                $products[$variant['product_id']]['variants'][] = $variant;
                if ($variant['is_default']) {
                    $products[$variant['product_id']]['default_variant'] = $variant;
                }
            }
        }

        foreach (Database::fetchAll("SELECT * FROM product_images WHERE product_id IN ({$inP}) ORDER BY sort_order ASC, id ASC", $productIds) as $row) {
            $pid = (int) $row['product_id'];
            if (isset($products[$pid])) {
                $products[$pid]['images'][] = [
                    'id' => (int) $row['id'],
                    'product_id' => $pid,
                    'variant_id' => $row['variant_id'] === null ? null : (int) $row['variant_id'],
                    'image_url' => $row['image_url'],
                    'is_thumbnail' => (int) $row['is_thumbnail'],
                    'sort_order' => (int) $row['sort_order'],
                ];
            }
        }

        foreach ($products as &$p) {
            if (!isset($p['default_variant']) && $p['variants']) {
                $p['default_variant'] = $p['variants'][0];
            }
            $activeVariants = array_values(array_filter($p['variants'], static fn ($v) => !empty($v['is_active'])));
            $p['active_variant_count'] = count($activeVariants);
            $minVariant = null;
            foreach ($activeVariants as $v) {
                if (
                    $minVariant === null
                    || $v['effective_price'] < $minVariant['effective_price']
                    || ($v['effective_price'] === $minVariant['effective_price'] && ($v['is_default'] > $minVariant['is_default'] || ($v['is_default'] === $minVariant['is_default'] && $v['id'] < $minVariant['id'])))
                ) {
                    $minVariant = $v;
                }
            }
            $p['min_effective_variant'] = $minVariant ?? ($p['default_variant'] ?? null);
            $p['min_effective_price'] = $p['min_effective_variant']['effective_price'] ?? 0;
            $p['is_showroom'] = PcGamingCurator::isShowroomOnly($p, $p['min_effective_variant'] ?? []);
        }
        unset($p);

        return $products;
    }

    private static function loadComponentData(array $compVariantIds, array $definitions): array
    {
        if (!$compVariantIds) {
            return [[], []];
        }
        $inV = implode(',', array_fill(0, count($compVariantIds), '?'));
        $compVariants = [];
        $compPids = [];
        foreach (Database::fetchAll("SELECT * FROM product_variants WHERE id IN ({$inV})", $compVariantIds) as $r) {
            $v = self::normalizeVariant($r);
            $compVariants[$v['id']] = $v + ['attributes' => []];
            $compPids[$v['product_id']] = $v['product_id'];
        }
        if (!$compPids) {
            return [[], []];
        }
        $pidList = array_values($compPids);
        $inP = implode(',', array_fill(0, count($pidList), '?'));
        $compProducts = [];
        // Retain soft-deleted component products inside BOM hydration so inactive/incomplete builds cannot appear valid with truncated parts.
        foreach (Database::fetchAll(
            "SELECT p.*, b.name AS brand, b.slug AS brand_slug FROM products p JOIN brands b ON b.id = p.brand_id WHERE p.id IN ({$inP})",
            $pidList
        ) as $r) {
            $compProducts[(int) $r['id']] = self::normalizeProduct($r) + ['attributes' => []];
        }
        foreach (Database::fetchAll(
            "SELECT * FROM product_attributes WHERE product_id IN ({$inP}) AND (variant_id IS NULL OR variant_id IN ({$inV})) ORDER BY id ASC",
            array_merge($pidList, $compVariantIds)
        ) as $r) {
            $aid = (int) $r['attribute_id'];
            if (!isset($definitions[$aid])) {
                continue;
            }
            $attr = self::normalizeAttr($r) + $definitions[$aid];
            if ($attr['variant_id'] === null) {
                if (isset($compProducts[$attr['product_id']])) {
                    $compProducts[$attr['product_id']]['attributes'][] = $attr;
                }
            } elseif (isset($compVariants[$attr['variant_id']])) {
                $compVariants[$attr['variant_id']]['attributes'][] = $attr;
            }
        }
        return [$compProducts, $compVariants];
    }

    public static function foldVietnamese(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($lower, \Normalizer::FORM_C);
            if (is_string($n)) {
                $lower = $n;
            }
        }
        $folded = strtr($lower, self::DIACRITICS);
        return (string) (preg_replace('/\p{M}/u', '', $folded) ?? $folded);
    }

    private static function escapeLike(string $token): string
    {
        return '%' . strtr($token, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    }

    private static function searchTokens(string $query): array
    {
        $folded = self::foldVietnamese($query);
        if ($folded === '') {
            return [];
        }
        $tokens = preg_split('/\s+/u', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_slice($tokens, 0, 10);
    }

    /**
     * Build per-variant token conditions so combined search terms match the same active variant.
     */
    private static function variantSearchConditions(string $query, array &$params): array
    {
        $tokens = self::searchTokens($query);
        if (!$tokens) {
            return [];
        }
        $haystack = "REPLACE(REPLACE(CONCAT_WS(' ', p.name, b.name, COALESCE(pv.variant_name, ''), pv.sku, REPLACE(COALESCE(pv.variant_name, ''), '-', ' ')), 'đ', 'd'), 'Đ', 'd') COLLATE utf8mb4_unicode_ci";
        $conds = [];
        foreach ($tokens as $token) {
            $conds[] = "{$haystack} LIKE ? ESCAPE '\\\\'";
            $params[] = self::escapeLike($token);
        }
        return $conds;
    }

    /**
     * Bounded SQL-backed quick search with variant-level matching & exact SKU priority.
     */
    public static function searchQuick(string $query, int $limit = 20): array
    {
        $rawQuery = trim($query);
        $limit = max(1, min(50, $limit));
        $now = date('Y-m-d H:i:s');
        $effectiveExpr = 'CASE WHEN fs_a.flash_price IS NOT NULL AND fs_a.flash_price < COALESCE(pv.sale_price, pv.price) THEN fs_a.flash_price ELSE COALESCE(pv.sale_price, pv.price) END';
        $tokenParams = [];
        $searchConds = self::variantSearchConditions($rawQuery, $tokenParams);
        if (!$searchConds) {
            return [];
        }
        $where = array_merge(['p.deleted_at IS NULL', 'p.is_active = 1'], $searchConds);

        $rows = Database::fetchAll(
            "SELECT * FROM (
                SELECT p.id, p.slug, p.name, p.product_type, p.is_featured,
                       b.slug AS brand_slug, b.name AS brand_name,
                       pv.sku, pv.variant_name, pv.image_url, pv.is_default,
                       ({$effectiveExpr}) AS effective_price,
                       (fs_a.flash_price IS NOT NULL AND fs_a.flash_price < COALESCE(pv.sale_price, pv.price)) AS is_flash_sale,
                       CASE WHEN LOWER(pv.sku) = LOWER(?) THEN 0 ELSE 1 END AS exact_sku_rank,
                       COALESCE(pv_tot.total_variants, 1) AS total_variants,
                       COUNT(*) OVER (PARTITION BY p.id) AS matching_variants,
                       ROW_NUMBER() OVER (
                           PARTITION BY p.id
                           ORDER BY CASE WHEN LOWER(pv.sku) = LOWER(?) THEN 0 ELSE 1 END ASC,
                                    ({$effectiveExpr}) ASC, pv.is_default DESC, pv.id ASC
                       ) AS rn
                FROM products p
                JOIN brands b ON b.id = p.brand_id
                JOIN product_variants pv ON pv.product_id = p.id AND pv.is_active = 1
                LEFT JOIN (
                    SELECT product_id, COUNT(*) AS total_variants
                    FROM product_variants
                    WHERE is_active = 1
                    GROUP BY product_id
                ) pv_tot ON pv_tot.product_id = p.id
                LEFT JOIN (
                    SELECT fsi.variant_id, MIN(fsi.flash_price) AS flash_price
                    FROM flash_sale_items fsi
                    JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
                    WHERE fs.is_active = 1 AND fs.start_at <= ? AND ? < fs.end_at
                      AND fsi.sold_count < fsi.quantity_limit
                    GROUP BY fsi.variant_id
                ) fs_a ON fs_a.variant_id = pv.id
                WHERE " . implode(' AND ', $where) . "
            ) ranked
            WHERE ranked.rn = 1
            ORDER BY ranked.exact_sku_rank ASC, ranked.is_featured DESC, ranked.effective_price ASC, ranked.id ASC
            LIMIT {$limit}",
            array_merge([$rawQuery, $rawQuery, $now, $now], $tokenParams)
        );

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'slug' => $row['slug'],
                'sku' => $row['sku'],
                'name' => $row['name'],
                'product_type' => $row['product_type'],
                'brand' => $row['brand_slug'],
                'brand_name' => $row['brand_name'],
                'image_url' => $row['image_url'],
                'price' => self::num($row['effective_price']),
                'is_flash_sale' => (bool) $row['is_flash_sale'],
                'matching_variants' => (int) $row['matching_variants'],
                'total_variants' => (int) $row['total_variants'],
                'is_showroom' => PcGamingCurator::isShowroomOnly(
                    ['brand_slug' => $row['brand_slug'], 'brand' => $row['brand_name']],
                    ['sku' => $row['sku']]
                ),
            ];
        }
        return $items;
    }

    /**
     * SQL-backed bounded catalog query (filters, variant-level price & EAV AND, sort, pagination, facets).
     */
    public static function catalogQuery(array $filters, int $page = 1, int $perPage = 6): array
    {
        $perPage = max(1, min(48, $perPage));
        $page = max(1, $page);

        $categoriesById = CategoryModel::byId();
        $categoriesBySlug = CategoryModel::bySlug();
        $scopeSlug = (string) ($filters['category'] ?? '');
        $categoryIds = null;
        if ($scopeSlug !== '') {
            $cat = $categoriesBySlug[$scopeSlug] ?? null;
            if (!$cat) {
                return [
                    'items' => [],
                    'facets' => [],
                    'meta' => ['page' => 1, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 1],
                ];
            }
            $categoryIds = [(int) $cat['id']];
            foreach ($categoriesById as $c) {
                if ((int) ($c['parent_id'] ?? 0) === (int) $cat['id']) {
                    $categoryIds[] = (int) $c['id'];
                }
            }
        }

        $facets = self::catalogFacets($categoryIds);

        $now = date('Y-m-d H:i:s');
        $effectiveExpr = 'CASE WHEN fs_a.flash_price IS NOT NULL AND fs_a.flash_price < COALESCE(pv.sale_price, pv.price) THEN fs_a.flash_price ELSE COALESCE(pv.sale_price, pv.price) END';
        $fromSql = "
            FROM products p
            JOIN brands b ON b.id = p.brand_id
            JOIN categories c ON c.id = p.category_id
            JOIN product_variants pv ON pv.product_id = p.id AND pv.is_active = 1
            LEFT JOIN (
                SELECT product_id, COUNT(*) AS total_variants
                FROM product_variants
                WHERE is_active = 1
                GROUP BY product_id
            ) pv_tot ON pv_tot.product_id = p.id
            LEFT JOIN (
                SELECT fsi.variant_id, MIN(fsi.flash_price) AS flash_price
                FROM flash_sale_items fsi
                JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
                WHERE fs.is_active = 1 AND fs.start_at <= ? AND ? < fs.end_at
                  AND fsi.sold_count < fsi.quantity_limit
                GROUP BY fsi.variant_id
            ) fs_a ON fs_a.variant_id = pv.id
        ";
        $baseParams = [$now, $now];
        $where = ['p.deleted_at IS NULL', 'p.is_active = 1'];
        $whereParams = [];

        if ($categoryIds !== null) {
            $inCat = implode(',', array_fill(0, count($categoryIds), '?'));
            $where[] = "p.category_id IN ({$inCat})";
            array_push($whereParams, ...$categoryIds);
        }

        $brandSlug = (string) ($filters['brand'] ?? '');
        if ($brandSlug !== '') {
            $where[] = 'b.slug = ?';
            $whereParams[] = $brandSlug;
        }

        $rawQuery = trim((string) ($filters['q'] ?? ''));
        array_push($where, ...self::variantSearchConditions($rawQuery, $whereParams));

        if ($filters['min_price'] !== null) {
            $where[] = "({$effectiveExpr}) >= ?";
            $whereParams[] = $filters['min_price'];
        }
        if ($filters['max_price'] !== null) {
            $where[] = "({$effectiveExpr}) <= ?";
            $whereParams[] = $filters['max_price'];
        }

        foreach ($filters['attrs'] ?? [] as $code => $val) {
            if (!is_string($code) || $code === '' || !is_string($val) || $val === '') {
                continue;
            }
            $isNum = is_numeric($val);
            $valCondV = $isNum ? '(pa_v.value_text = ? OR pa_v.value_number = ?)' : 'pa_v.value_text = ?';
            $valCondP = $isNum ? '(pa_p.value_text = ? OR pa_p.value_number = ?)' : 'pa_p.value_text = ?';
            $where[] = "(
                EXISTS (
                    SELECT 1 FROM product_attributes pa_v
                    JOIN attributes a_v ON a_v.id = pa_v.attribute_id
                    WHERE pa_v.product_id = p.id AND pa_v.variant_id = pv.id
                      AND a_v.code = ? AND a_v.is_filterable = 1 AND {$valCondV}
                )
                OR (
                    NOT EXISTS (
                        SELECT 1 FROM product_attributes pa_chk
                        JOIN attributes a_chk ON a_chk.id = pa_chk.attribute_id
                        WHERE pa_chk.product_id = p.id AND pa_chk.variant_id = pv.id AND a_chk.code = ?
                    )
                    AND EXISTS (
                        SELECT 1 FROM product_attributes pa_p
                        JOIN attributes a_p ON a_p.id = pa_p.attribute_id
                        WHERE pa_p.product_id = p.id AND pa_p.variant_id IS NULL
                          AND a_p.code = ? AND a_p.is_filterable = 1 AND {$valCondP}
                    )
                )
            )";
            $whereParams[] = $code;
            $whereParams[] = $val;
            if ($isNum) $whereParams[] = (float) $val;
            $whereParams[] = $code;
            $whereParams[] = $code;
            $whereParams[] = $val;
            if ($isNum) $whereParams[] = (float) $val;
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $allParams = array_merge($baseParams, $whereParams);

        $total = (int) Database::fetchValue("SELECT COUNT(DISTINCT p.id) {$fromSql} {$whereSql}", $allParams);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($total === 0) {
            return [
                'items' => [],
                'facets' => $facets,
                'meta' => ['page' => 1, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 1],
            ];
        }

        $sort = (string) ($filters['sort'] ?? 'newest');
        $orderBy = match ($sort) {
            'price_asc' => 'ranked.effective_price ASC, ranked.created_at DESC, ranked.id DESC',
            'price_desc' => 'ranked.effective_price DESC, ranked.created_at DESC, ranked.id DESC',
            default => $rawQuery !== ''
                ? 'ranked.exact_sku_rank ASC, ranked.created_at DESC, ranked.id DESC'
                : 'ranked.created_at DESC, ranked.id DESC',
        };
        $selectParams = $rawQuery !== ''
            ? array_merge([$rawQuery, $rawQuery], $allParams)
            : $allParams;
        $skuRankExpr = $rawQuery !== '' ? 'CASE WHEN LOWER(pv.sku) = LOWER(?) THEN 0 ELSE 1 END' : '1';
        $skuRowOrder = $rawQuery !== ''
            ? "CASE WHEN LOWER(pv.sku) = LOWER(?) THEN 0 ELSE 1 END ASC, ({$effectiveExpr}) ASC, pv.is_default DESC, pv.id ASC"
            : "({$effectiveExpr}) ASC, pv.is_default DESC, pv.id ASC";

        $pageRows = Database::fetchAll(
            "SELECT * FROM (
                SELECT p.id, p.name, p.slug, p.product_type, p.category_id, p.created_at,
                       b.slug AS brand_slug, b.name AS brand_name,
                       c.slug AS category_slug, c.parent_id AS category_parent_id,
                       pv.id AS variant_id, pv.sku, pv.variant_name, pv.is_default, pv.image_url,
                       pv.price AS list_price,
                       ({$effectiveExpr}) AS effective_price,
                       (fs_a.flash_price IS NOT NULL AND fs_a.flash_price < COALESCE(pv.sale_price, pv.price)) AS is_flash_sale,
                       ({$skuRankExpr}) AS exact_sku_rank,
                       COALESCE(pv_tot.total_variants, 1) AS total_variants,
                       COUNT(*) OVER (PARTITION BY p.id) AS matching_variants,
                       ROW_NUMBER() OVER (PARTITION BY p.id ORDER BY {$skuRowOrder}) AS rn
                {$fromSql}
                {$whereSql}
             ) ranked
             WHERE ranked.rn = 1
             ORDER BY {$orderBy}
             LIMIT {$perPage} OFFSET {$offset}",
            $selectParams
        );

        $items = [];
        foreach ($pageRows as $row) {
            $parentId = $row['category_parent_id'] === null ? null : (int) $row['category_parent_id'];
            $effectivePrice = self::num($row['effective_price']);
            $listPrice = self::num($row['list_price']);
            $isFlash = (bool) $row['is_flash_sale'];
            $variant = [
                'id' => (int) $row['variant_id'],
                'sku' => $row['sku'],
                'variant_name' => $row['variant_name'],
                'is_default' => (int) $row['is_default'],
                'price' => $effectivePrice,
                'original_price' => ($isFlash && $listPrice > $effectivePrice) ? $listPrice : null,
                'is_flash_sale' => $isFlash,
                'image_url' => $row['image_url'],
            ];
            $items[] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'slug' => $row['slug'],
                'product_type' => $row['product_type'],
                'brand' => $row['brand_slug'],
                'brand_name' => $row['brand_name'],
                'category' => $row['category_slug'],
                'parent' => $parentId !== null ? ($categoriesById[$parentId]['slug'] ?? null) : null,
                'created_at' => (string) $row['created_at'],
                'matching_variants' => (int) $row['matching_variants'],
                'total_variants' => (int) $row['total_variants'],
                'is_showroom' => PcGamingCurator::isShowroomOnly(
                    ['brand_slug' => $row['brand_slug'], 'brand' => $row['brand_name']],
                    $variant
                ),
                'variant' => $variant,
            ];
        }

        return [
            'items' => $items,
            'facets' => $facets,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    private static function catalogFacets(?array $categoryIds): array
    {
        $catFilter = '';
        $catParams = [];
        if ($categoryIds !== null) {
            $inCat = implode(',', array_fill(0, count($categoryIds), '?'));
            $catFilter = " AND p.category_id IN ({$inCat})";
            $catParams = $categoryIds;
        }
        $codeFilter = '';
        $codeParams = [];
        if ($categoryIds === null) {
            $inCode = implode(',', array_fill(0, count(self::MAIN_FACETS), '?'));
            $codeFilter = " AND a.code IN ({$inCode})";
            $codeParams = self::MAIN_FACETS;
        }
        $params = array_merge($catParams, $codeParams, $catParams, $codeParams);

        $rows = Database::fetchAll(
            "SELECT DISTINCT a.id AS attr_id, a.code, a.name, a.unit, pa.value_text, pa.value_number
             FROM product_attributes pa
             JOIN attributes a ON a.id = pa.attribute_id
             JOIN products p ON p.id = pa.product_id
             JOIN product_variants pv ON pv.id = pa.variant_id AND pv.product_id = p.id
             WHERE p.deleted_at IS NULL AND p.is_active = 1 AND pv.is_active = 1
               AND a.is_filterable = 1{$catFilter}{$codeFilter}
             UNION
             SELECT DISTINCT a.id AS attr_id, a.code, a.name, a.unit, pa.value_text, pa.value_number
             FROM product_attributes pa
             JOIN attributes a ON a.id = pa.attribute_id
             JOIN products p ON p.id = pa.product_id
             JOIN product_variants pv ON pv.product_id = p.id AND pv.is_active = 1
             WHERE p.deleted_at IS NULL AND p.is_active = 1
               AND pa.variant_id IS NULL AND a.is_filterable = 1{$catFilter}{$codeFilter}
               AND NOT EXISTS (
                   SELECT 1 FROM product_attributes pa2
                   WHERE pa2.product_id = p.id AND pa2.variant_id = pv.id AND pa2.attribute_id = pa.attribute_id
               )
             ORDER BY attr_id ASC",
            $params
        );

        $facets = [];
        foreach ($rows as $r) {
            $code = $r['code'];
            $val = (string) ($r['value_number'] !== null ? self::numStr($r['value_number']) : $r['value_text']);
            if (!isset($facets[$code])) {
                $facets[$code] = ['name' => $r['name'], 'unit' => $r['unit'], 'values' => []];
            }
            if (!in_array($val, $facets[$code]['values'], true)) {
                $facets[$code]['values'][] = $val;
            }
        }
        foreach ($facets as &$f) {
            usort($f['values'], static fn (string $a, string $b) => strnatcasecmp($a, $b));
        }
        unset($f);
        return $facets;
    }

    public static function variantSkusByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        return array_column(
            Database::fetchAll("SELECT id, sku FROM product_variants WHERE id IN ({$in})", $ids),
            'sku',
            'id'
        );
    }

    /** Group multi-value EAV rows, preferring the selected SKU over product defaults. */
    public static function specifications(array $product, array $variant): array
    {
        $group = static function (array $rows): array {
            $specs = [];
            foreach ($rows as $row) {
                $code = $row['code'];
                $specs[$code]['name'] = $row['name'];
                $specs[$code]['unit'] = $row['unit'];
                $specs[$code]['filterable'] = $row['is_filterable'];
                $specs[$code]['values'][] = (string) ($row['value_number'] !== null ? self::numStr($row['value_number']) : $row['value_text']);
            }
            return $specs;
        };
        return array_replace($group($product['attributes'] ?? []), $group($variant['attributes'] ?? []));
    }

    public static function variantsAll(): array
    {
        return array_map(
            self::normalizeVariant(...),
            Database::fetchAll('SELECT * FROM product_variants ORDER BY id ASC')
        );
    }

    public static function findVariantById(int $id): ?array
    {
        $row = Database::fetchOne('SELECT * FROM product_variants WHERE id = ?', [$id]);
        return $row ? self::normalizeVariant($row) : null;
    }

    public static function findVariantBySku(string $sku): ?array
    {
        $row = Database::fetchOne('SELECT * FROM product_variants WHERE sku = ? LIMIT 1', [$sku]);
        return $row ? self::normalizeVariant($row) : null;
    }

    public static function soldVariantIds(): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT variant_id AS id FROM order_items
             UNION
             SELECT DISTINCT component_variant_id AS id FROM order_item_components'
        );
        return array_fill_keys(array_map(static fn ($r) => (int) $r['id'], $rows), true);
    }

    /**
     * Batch-inspect removal dependency keys and active BOM parent links across all given variant IDs.
     *
     * @param array<int|string> $variantIds
     * @return array<int, array<string, mixed>>
     */
    public static function removalDependenciesForVariants(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $id): bool => $id > 0)));
        if (!$ids) {
            return [];
        }
        $now = date('Y-m-d H:i:s');
        $deps = [];
        foreach (array_chunk($ids, 300) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $rows = Database::fetchAll(
                "SELECT variant_id, 'order' AS reason FROM order_items WHERE variant_id IN ({$in})
                 UNION
                 SELECT component_variant_id AS variant_id, 'order' AS reason FROM order_item_components WHERE component_variant_id IN ({$in})
                 UNION
                 SELECT variant_id, 'receipt' AS reason FROM inventory_receipt_items WHERE variant_id IN ({$in})
                 UNION
                 SELECT variant_id, 'serial' AS reason FROM product_serials WHERE variant_id IN ({$in})
                 UNION
                 SELECT fsi.variant_id,
                        CASE WHEN fs.is_active = 1 AND fs.end_at > ? THEN 'active_flash_sale' ELSE 'ended_flash_sale' END AS reason
                 FROM flash_sale_items fsi
                 JOIN flash_sales fs ON fs.id = fsi.flash_sale_id
                 WHERE fsi.variant_id IN ({$in})",
                array_merge($chunk, $chunk, $chunk, $chunk, [$now], $chunk)
            );
            foreach ($rows as $row) {
                $deps[(int) $row['variant_id']][(string) $row['reason']] = true;
            }

            $bomRows = Database::fetchAll(
                "SELECT pbi.component_variant_id AS variant_id,
                        p_parent.id AS parent_product_id,
                        p_parent.name AS parent_product_name,
                        p_parent.slug AS parent_slug,
                        pv_parent.sku AS parent_sku,
                        (p_parent.deleted_at IS NULL AND p_parent.is_active = 1 AND pv_parent.is_active = 1) AS is_active_bom
                 FROM pc_prebuilt_items pbi
                 JOIN product_variants pv_parent ON pv_parent.id = pbi.prebuilt_variant_id
                 JOIN products p_parent ON p_parent.id = pv_parent.product_id
                 WHERE pbi.component_variant_id IN ({$in})
                 ORDER BY p_parent.id ASC, pv_parent.id ASC",
                $chunk
            );
            foreach ($bomRows as $row) {
                $vid = (int) $row['variant_id'];
                if ((int) $row['is_active_bom'] === 1) {
                    $deps[$vid]['active_bom'] = true;
                    $pid = (int) $row['parent_product_id'];
                    $deps[$vid]['active_bom_parents'][$pid] = [
                        'id' => $pid,
                        'name' => (string) $row['parent_product_name'],
                        'slug' => (string) $row['parent_slug'],
                        'sku' => (string) $row['parent_sku'],
                    ];
                } else {
                    $deps[$vid]['inactive_bom'] = true;
                }
            }
        }
        return $deps;
    }

    public static function componentVariantsForEditor(array $extraVariantIds = []): array
    {
        $rows = Database::fetchAll(
            "SELECT pv.id, pv.sku, pv.is_active AS variant_active,
                    p.name AS product_name, p.is_active AS product_active, p.deleted_at,
                    c.component_slot
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             JOIN categories c ON c.id = p.category_id
             WHERE p.product_type = 'component'
               AND p.deleted_at IS NULL
               AND p.is_active = 1
               AND pv.is_active = 1
             ORDER BY p.id ASC, pv.id ASC"
        );
        $parts = [];
        foreach ($rows as $row) {
            $vid = (int) $row['id'];
            $parts[$vid] = [
                'id' => $vid,
                'label' => $row['sku'] . ' · ' . $row['product_name'],
                'slot' => $row['component_slot'] ?: 'other',
            ];
        }
        $missing = array_values(array_diff(
            array_unique(array_filter(array_map('intval', $extraVariantIds), static fn (int $id): bool => $id > 0)),
            array_keys($parts)
        ));
        if ($missing) {
            $in = implode(',', array_fill(0, count($missing), '?'));
            $extraRows = Database::fetchAll(
                "SELECT pv.id, pv.sku, pv.is_active AS variant_active,
                        p.name AS product_name, p.is_active AS product_active, p.deleted_at,
                        c.component_slot
                 FROM product_variants pv
                 JOIN products p ON p.id = pv.product_id
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE pv.id IN ({$in})
                 ORDER BY pv.id ASC",
                $missing
            );
            foreach ($extraRows as $row) {
                $vid = (int) $row['id'];
                $inactive = $row['deleted_at'] !== null || empty($row['product_active']) || empty($row['variant_active']);
                $parts[$vid] = [
                    'id' => $vid,
                    'label' => $row['sku'] . ' · ' . $row['product_name'] . ($inactive ? ' [Ngừng bán]' : ''),
                    'slot' => $row['component_slot'] ?: 'other',
                ];
            }
        }
        return $parts;
    }

    public static function lockPrebuiltBomByVariantIds(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $id): bool => $id > 0)));
        if (!$ids) {
            return [];
        }
        sort($ids);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT * FROM pc_prebuilt_items
             WHERE prebuilt_variant_id IN ({$in})
             ORDER BY prebuilt_variant_id ASC, sort_order ASC, id ASC
             FOR UPDATE",
            $ids
        );
        $grouped = [];
        foreach ($rows as $row) {
            $pvid = (int) $row['prebuilt_variant_id'];
            $grouped[$pvid][] = [
                'id' => (int) $row['id'],
                'prebuilt_variant_id' => $pvid,
                'component_variant_id' => (int) $row['component_variant_id'],
                'slot_type' => (string) $row['slot_type'],
                'quantity' => (int) $row['quantity'],
                'sort_order' => (int) $row['sort_order'],
            ];
        }
        return $grouped;
    }

    public static function hasRetailReferences(array $variantIds): bool
    {
        if (!$variantIds) {
            return false;
        }
        $in = implode(',', array_fill(0, count($variantIds), '?'));
        $found = Database::fetchValue(
            "SELECT 1 FROM inventory_receipt_items WHERE variant_id IN ({$in})
             UNION SELECT 1 FROM flash_sale_items WHERE variant_id IN ({$in})
             UNION SELECT 1 FROM product_serials WHERE variant_id IN ({$in})
             LIMIT 1",
            array_merge($variantIds, $variantIds, $variantIds)
        );
        return (bool) $found;
    }

    public static function hasPrebuiltReferences(array $variantIds): bool
    {
        if (!$variantIds) {
            return false;
        }
        $in = implode(',', array_fill(0, count($variantIds), '?'));
        return (bool) Database::fetchValue(
            "SELECT 1 FROM pc_prebuilt_items WHERE component_variant_id IN ({$in}) LIMIT 1",
            $variantIds
        );
    }

    public static function prebuiltItemsForVariant(int $variantId): array
    {
        return Database::fetchAll(
            'SELECT pbi.*, pv.sku, pv.variant_name, pv.is_active AS variant_active,
                    p.id AS component_product_id, p.name AS component_name, p.product_type, p.warranty_months, p.has_serial, p.is_active AS product_active, p.deleted_at AS product_deleted_at
             FROM pc_prebuilt_items pbi
             JOIN product_variants pv ON pv.id = pbi.component_variant_id
             JOIN products p ON p.id = pv.product_id
             WHERE pbi.prebuilt_variant_id = ?
             ORDER BY pbi.sort_order ASC, pbi.id ASC',
            [$variantId]
        );
    }

    public static function prebuiltItemsByVariantIds(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT pbi.*, pv.sku, pv.variant_name, pv.is_active AS variant_active,
                    p.id AS component_product_id, p.name AS component_name, p.product_type, p.warranty_months, p.has_serial, p.is_active AS product_active, p.deleted_at AS product_deleted_at
             FROM pc_prebuilt_items pbi
             JOIN product_variants pv ON pv.id = pbi.component_variant_id
             JOIN products p ON p.id = pv.product_id
             WHERE pbi.prebuilt_variant_id IN ({$in})
             ORDER BY pbi.prebuilt_variant_id ASC, pbi.sort_order ASC, pbi.id ASC",
            $ids
        );
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['prebuilt_variant_id']][] = $row;
        }
        return $grouped;
    }

    public static function variantsByIdsWithProduct(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT pv.*, p.name AS product_name, p.slug AS product_slug, p.product_type,
                    p.warranty_months, p.is_active AS product_is_active, p.deleted_at AS product_deleted_at,
                    b.name AS brand, b.slug AS brand_slug
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE pv.id IN ({$in})
             ORDER BY pv.id ASC",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $v = self::normalizeVariant($row);
            $v['product_name'] = (string) $row['product_name'];
            $v['product_slug'] = (string) $row['product_slug'];
            $v['product_type'] = (string) $row['product_type'];
            $v['warranty_months'] = (int) $row['warranty_months'];
            $v['product_is_active'] = (int) $row['product_is_active'];
            $v['product_deleted_at'] = $row['product_deleted_at'];
            $v['brand'] = (string) ($row['brand'] ?? '');
            $v['brand_slug'] = (string) ($row['brand_slug'] ?? '');
            $out[$v['id']] = $v;
        }
        return $out;
    }

    public static function lockProduct(int $id): ?array
    {
        $row = Database::fetchOne('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
        return $row ? self::normalizeProduct($row) : null;
    }

    /** Lock all SKU IDs of a product in deterministic ID order. */
    public static function lockProductVariantIds(int $productId): array
    {
        return array_map('intval', array_column(
            Database::fetchAll('SELECT id FROM product_variants WHERE product_id = ? ORDER BY id ASC FOR UPDATE', [$productId]),
            'id'
        ));
    }

    public static function lockVariantsOrdered(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        sort($ids);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT pv.*, p.name AS product_name, p.product_type, p.warranty_months, p.has_serial, p.is_active AS product_active, p.deleted_at AS product_deleted_at
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             WHERE pv.id IN ({$in})
             ORDER BY pv.id ASC
             FOR UPDATE",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $v = self::normalizeVariant($row);
            $v['product_name'] = $row['product_name'];
            $v['product_type'] = $row['product_type'];
            $v['warranty_months'] = (int) $row['warranty_months'];
            $v['has_serial'] = (int) $row['has_serial'];
            $v['product_deleted_at'] = $row['product_deleted_at'];
            $v['product_active'] = ($row['product_deleted_at'] === null && (int) $row['product_active'] === 1) ? 1 : 0;
            $out[$v['id']] = $v;
        }
        return $out;
    }

    public static function decrementStock(int $variantId, int $qty): bool
    {
        return Database::execute(
            'UPDATE product_variants SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?',
            [$qty, $variantId, $qty]
        ) === 1;
    }

    public static function incrementStock(int $variantId, int $qty): void
    {
        Database::execute(
            'UPDATE product_variants SET stock_quantity = stock_quantity + ? WHERE id = ?',
            [$qty, $variantId]
        );
    }

    public static function updateVariantCost(int $variantId, float $cost): void
    {
        Database::execute('UPDATE product_variants SET cost_price = ? WHERE id = ?', [$cost, $variantId]);
    }

    public static function hide(int $id): void
    {
        Database::execute('UPDATE products SET is_active = 0, revision = revision + 1, updated_at = NOW() WHERE id = ?', [$id]);
    }

    public static function deleteSoft(int $id, array $variantIds = []): void
    {
        Database::execute(
            'UPDATE products SET is_active = 0, is_featured = 0, deleted_at = NOW(), revision = revision + 1, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );
        Database::execute(
            'UPDATE product_variants SET is_active = 0, updated_at = NOW() WHERE product_id = ?',
            [$id]
        );
        $vids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $v): bool => $v > 0)));
        if ($vids) {
            $in = implode(',', array_fill(0, count($vids), '?'));
            Database::execute("DELETE FROM cart_items WHERE variant_id IN ({$in})", $vids);
        }
    }

    public static function deleteHard(int $id): void
    {
        $vids = array_map('intval', array_column(
            Database::fetchAll('SELECT id FROM product_variants WHERE product_id = ?', [$id]),
            'id'
        ));
        if ($vids) {
            $in = implode(',', array_fill(0, count($vids), '?'));
            Database::execute("DELETE FROM pc_prebuilt_items WHERE prebuilt_variant_id IN ({$in})", $vids);
            Database::execute("DELETE FROM pc_build_items WHERE variant_id IN ({$in})", $vids);
        }
        Database::execute('DELETE FROM product_images WHERE product_id = ?', [$id]);
        Database::execute('DELETE FROM product_attributes WHERE product_id = ?', [$id]);
        Database::execute('DELETE FROM product_variants WHERE product_id = ?', [$id]);
        Database::execute('DELETE FROM products WHERE id = ?', [$id]);
    }

    public static function allReferencedImageUrls(): array
    {
        $rows = Database::fetchAll(
            'SELECT image_url FROM product_images WHERE image_url IS NOT NULL
             UNION
             SELECT image_url FROM product_variants WHERE image_url IS NOT NULL'
        );
        return array_column($rows, 'image_url');
    }

    public static function slugExists(string $slug, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            return (bool) Database::fetchValue('SELECT 1 FROM products WHERE slug = ? AND id <> ? LIMIT 1', [$slug, $excludeId]);
        }
        return (bool) Database::fetchValue('SELECT 1 FROM products WHERE slug = ? LIMIT 1', [$slug]);
    }

    public static function skuExistsElsewhere(string $sku, ?int $excludeProductId = null): bool
    {
        if ($excludeProductId !== null) {
            return (bool) Database::fetchValue(
                'SELECT 1 FROM product_variants WHERE LOWER(sku) = LOWER(?) AND product_id <> ? LIMIT 1',
                [$sku, $excludeProductId]
            );
        }
        return (bool) Database::fetchValue('SELECT 1 FROM product_variants WHERE LOWER(sku) = LOWER(?) LIMIT 1', [$sku]);
    }

    private static function normalizeProduct(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['category_id'] = (int) $row['category_id'];
        $row['brand_id'] = (int) $row['brand_id'];
        $row['warranty_months'] = (int) $row['warranty_months'];
        $row['has_serial'] = (int) $row['has_serial'];
        $row['created_by'] = $row['created_by'] === null ? null : (int) $row['created_by'];
        $row['is_featured'] = (int) $row['is_featured'];
        $row['is_active'] = (int) $row['is_active'];
        $row['revision'] = array_key_exists('revision', $row) && $row['revision'] !== null
            ? (int) $row['revision']
            : (!empty($row['updated_at']) ? (int) strtotime((string) $row['updated_at']) : 0);
        return $row;
    }

    private static function normalizeVariant(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['product_id'] = (int) $row['product_id'];
        $row['price'] = self::num($row['price']);
        $row['sale_price'] = $row['sale_price'] === null ? null : self::num($row['sale_price']);
        $row['cost_price'] = self::num($row['cost_price']);
        $row['stock_quantity'] = (int) $row['stock_quantity'];
        $row['is_default'] = (int) $row['is_default'];
        $row['is_active'] = (int) $row['is_active'];
        return $row;
    }

    private static function normalizeAttr(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'product_id' => (int) $row['product_id'],
            'variant_id' => $row['variant_id'] === null ? null : (int) $row['variant_id'],
            'attribute_id' => (int) $row['attribute_id'],
            'value_text' => $row['value_text'],
            'value_number' => $row['value_number'] === null ? null : self::num($row['value_number']),
            'variant_scope' => (int) ($row['variant_scope'] ?? ($row['variant_id'] ?? 0)),
        ];
    }

    private static function num(mixed $v): int|float
    {
        $f = (float) $v;
        return floor($f) == $f ? (int) $f : $f;
    }

    private static function numStr(mixed $v): string
    {
        return (string) self::num($v);
    }
}
