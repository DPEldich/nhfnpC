<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\PcCatalogMenuModel;

/**
 * Computes grouped mega-menu sections for PC and Linh kien PC using batched SQL coverage checks.
 */
final class PcCatalogMenu
{
    private const EXPANDED_SLUGS = ['linh-kien-pc', 'pc-rap-san'];

    private const WATCHED_ATTR_CODES = [
        'storage_capacity_gb',
        'gpu_model',
        'gpu_series',
        'gpu_tier',
        'chipset',
        'cpu_family',
        'cpu_generation',
        'cpu_packaging',
        'ram_form',
        'ram_capacity_gb',
        'ram_type',
        'psu_wattage',
        'case_style',
        'cooler_style',
        'pc_line',
    ];

    private const STORAGE_CAPACITIES = [
        '256' => '256GB',
        '512' => '512GB',
        '1000' => '1TB',
        '2000' => '2TB',
        '4000' => '4TB',
        '8000' => '8TB',
    ];

    private const PARTS_KNOWN_SLUGS = [
        'ssd', 'hdd', 'o-cung-di-dong', 'vga', 'mainboard',
        'cpu', 'ram', 'psu', 'case', 'tan-nhiet', 'quat-tan-nhiet',
    ];

    private const PC_DEMAND_ITEMS = [
        ['label' => 'Tất cả PC', 'category' => 'pc-rap-san'],
        ['label' => 'PC Gaming', 'category' => 'pc-gaming'],
        ['label' => 'PC Văn phòng', 'category' => 'pc-van-phong'],
        ['label' => 'PC Đồ họa', 'category' => 'pc-do-hoa'],
        ['label' => 'PC All-in-One', 'category' => 'pc-all-in-one'],
        ['label' => 'PC Mini', 'category' => 'pc-mini'],
        ['label' => 'PC AI', 'category' => 'pc-ai'],
        ['label' => 'PC Agent Computer', 'category' => 'pc-ai', 'attrs' => ['pc_line' => 'Agent Computer']],
    ];

    private const PC_GPU_MODELS = [
        'RTX 5090', 'RTX 5080', 'RTX 5070', 'RTX 5070 Ti',
        'RTX 5060', 'RTX 5060 Ti', 'RTX 5050', 'RTX 3060', 'RTX 3050',
    ];

    private const PC_BRANDS = [
        'phong-vu' => 'Phong Vũ',
        'asus' => 'ASUS',
        'dell' => 'Dell',
        'hp' => 'HP',
        'lenovo' => 'Lenovo',
        'msi' => 'MSI',
    ];

    private const PC_PRICE_TIERS = [
        ['label' => 'Từ 10 triệu', 'min' => 10000000],
        ['label' => 'Từ 15 triệu', 'min' => 15000000],
        ['label' => 'Từ 20 triệu', 'min' => 20000000],
        ['label' => 'Từ 30 triệu', 'min' => 30000000],
        ['label' => 'Trên 30 triệu', 'min' => 30000001],
    ];

    /**
     * Attach computed `menu_groups` onto `linh-kien-pc` and `pc-rap-san` nodes while preserving all other categories.
     */
    public static function enrich(array $categories): array
    {
        $expandedParents = [];
        foreach ($categories as $category) {
            if (in_array((string) ($category['slug'] ?? ''), self::EXPANDED_SLUGS, true)) {
                $expandedParents[] = $category;
            }
        }
        if (!$expandedParents) {
            return $categories;
        }

        $coverage = self::loadCoverage($expandedParents);
        foreach ($categories as $key => $category) {
            $slug = (string) ($category['slug'] ?? '');
            if ($slug === 'linh-kien-pc') {
                $categories[$key]['menu_groups'] = self::buildPartsGroups($category, $coverage);
            } elseif ($slug === 'pc-rap-san') {
                $categories[$key]['menu_groups'] = self::buildPcGroups($category, $coverage);
            }
        }
        return $categories;
    }

    private static function loadCoverage(array $expandedParents): array
    {
        $scopeIds = [];
        $allCatIds = [];
        foreach ($expandedParents as $parent) {
            $parentId = (int) $parent['id'];
            $parentSlug = (string) $parent['slug'];
            $groupCatIds = [$parentId];
            $allCatIds[$parentId] = $parentId;
            foreach ($parent['children'] ?? [] as $child) {
                $childId = (int) $child['id'];
                $childSlug = (string) $child['slug'];
                $scopeIds[$childSlug] = [$childId];
                $groupCatIds[] = $childId;
                $allCatIds[$childId] = $childId;
            }
            $scopeIds[$parentSlug] = array_values(array_unique($groupCatIds));
        }

        if (!$allCatIds) {
            return ['scopeIds' => $scopeIds, 'skusByCat' => [], 'prodAttrs' => [], 'varAttrs' => []];
        }

        $skuRows = PcCatalogMenuModel::activeSkusByCategoryIds(array_values($allCatIds));

        $skusByCat = [];
        $productIds = [];
        foreach ($skuRows as $row) {
            $pid = (int) $row['product_id'];
            $cid = (int) $row['category_id'];
            $productIds[$pid] = $pid;
            $skusByCat[$cid][] = [
                'pid' => $pid,
                'vid' => (int) $row['variant_id'],
                'brand' => strtolower(trim((string) $row['brand_slug'])),
                'price' => (float) $row['effective_price'],
            ];
        }

        $prodAttrs = [];
        $varAttrs = [];
        if ($productIds) {
            $attrRows = PcCatalogMenuModel::filterableAttributesByProducts(
                array_values($productIds),
                self::WATCHED_ATTR_CODES
            );
            foreach ($attrRows as $row) {
                $entry = [
                    'text' => trim((string) $row['value_text']),
                    'num' => $row['value_number'] === null ? null : (float) $row['value_number'],
                ];
                $code = (string) $row['code'];
                if ($row['variant_id'] === null) {
                    $prodAttrs[(int) $row['product_id']][$code][] = $entry;
                } else {
                    $varAttrs[(int) $row['variant_id']][$code][] = $entry;
                }
            }
        }

        return [
            'scopeIds' => $scopeIds,
            'skusByCat' => $skusByCat,
            'prodAttrs' => $prodAttrs,
            'varAttrs' => $varAttrs,
        ];
    }

    private static function buildPartsGroups(array $parent, array $coverage): array
    {
        $cpuIntel = [['label' => 'Tất cả CPU Intel', 'category' => 'cpu', 'brand' => 'intel']];
        foreach (['Core i3', 'Core i5', 'Core i7', 'Core i9', 'Core Ultra'] as $fam) {
            $cpuIntel[] = ['label' => $fam, 'category' => 'cpu', 'brand' => 'intel', 'attrs' => ['cpu_family' => $fam]];
        }
        foreach (['Gen 12', 'Gen 14'] as $gen) {
            $cpuIntel[] = ['label' => 'Intel ' . $gen, 'category' => 'cpu', 'brand' => 'intel', 'attrs' => ['cpu_generation' => $gen]];
        }

        $cpuAmd = [['label' => 'Tất cả CPU AMD', 'category' => 'cpu', 'brand' => 'amd']];
        foreach (['Ryzen 3', 'Ryzen 5', 'Ryzen 7', 'Ryzen 9', 'Threadripper'] as $fam) {
            $cpuAmd[] = ['label' => $fam, 'category' => 'cpu', 'brand' => 'amd', 'attrs' => ['cpu_family' => $fam]];
        }
        $cpuAmd[] = ['label' => 'Ryzen 9000 Series', 'category' => 'cpu', 'brand' => 'amd', 'attrs' => ['cpu_generation' => '9000 Series']];

        $mainboard = [['label' => 'Tất cả Mainboard', 'category' => 'mainboard', 'span' => true]];
        foreach (['H610', 'B760', 'B860', 'Z790', 'Z890', 'B650', 'B840', 'X670', 'X870'] as $chipset) {
            $mainboard[] = ['label' => $chipset, 'category' => 'mainboard', 'attrs' => ['chipset' => $chipset]];
        }

        $vga = [
            ['label' => 'Tất cả VGA', 'category' => 'vga', 'span' => true],
            ['label' => 'RTX 50 series', 'category' => 'vga', 'attrs' => ['gpu_series' => 'RTX 50 series'], 'span' => true],
        ];
        foreach (self::PC_GPU_MODELS as $model) {
            $vga[] = ['label' => $model, 'category' => 'vga', 'attrs' => ['gpu_model' => $model]];
        }

        $ram = [
            ['label' => 'Tất cả RAM', 'category' => 'ram'],
            ['label' => 'DIMM (Desktop)', 'category' => 'ram', 'attrs' => ['ram_form' => 'DIMM']],
            ['label' => 'SO-DIMM (Laptop)', 'category' => 'ram', 'attrs' => ['ram_form' => 'SO-DIMM']],
        ];
        foreach (['8', '16', '32'] as $cap) {
            $ram[] = ['label' => 'RAM ' . $cap . 'GB', 'category' => 'ram', 'attrs' => ['ram_capacity_gb' => $cap]];
        }
        foreach (['DDR4', 'DDR5'] as $type) {
            $ram[] = ['label' => 'RAM ' . $type, 'category' => 'ram', 'attrs' => ['ram_type' => $type]];
        }

        $storage = [['label' => 'Tất cả SSD', 'category' => 'ssd', 'span' => true]];
        foreach (self::STORAGE_CAPACITIES as $val => $label) {
            $storage[] = ['label' => 'SSD ' . $label, 'category' => 'ssd', 'attrs' => ['storage_capacity_gb' => (string) $val]];
        }
        $storage[] = ['label' => 'Tất cả HDD', 'category' => 'hdd', 'span' => true];
        foreach (self::STORAGE_CAPACITIES as $val => $label) {
            $storage[] = ['label' => 'HDD ' . $label, 'category' => 'hdd', 'attrs' => ['storage_capacity_gb' => (string) $val]];
        }
        $storage[] = ['label' => 'Ổ cứng di động', 'category' => 'o-cung-di-dong', 'span' => true];

        $psu = [['label' => 'Tất cả Nguồn (PSU)', 'category' => 'psu']];
        foreach (['500', '650', '750', '850', '1000'] as $watt) {
            $psu[] = ['label' => 'Nguồn ' . $watt . 'W', 'category' => 'psu', 'attrs' => ['psu_wattage' => $watt]];
        }

        $case = [['label' => 'Tất cả Case', 'category' => 'case']];
        foreach (['Bể cá', 'ATX', 'Mini-ITX', 'ITX', 'Mid Tower'] as $style) {
            $case[] = ['label' => 'Case ' . $style, 'category' => 'case', 'attrs' => ['case_style' => $style]];
        }

        $cooling = [
            ['label' => 'Tất cả Tản nhiệt', 'category' => 'tan-nhiet'],
            ['label' => 'Tản nhiệt Khí', 'category' => 'tan-nhiet', 'attrs' => ['cooler_style' => 'Khí']],
            ['label' => 'Tản nhiệt Nước', 'category' => 'tan-nhiet', 'attrs' => ['cooler_style' => 'Nước']],
            ['label' => 'Quạt tản nhiệt', 'category' => 'quat-tan-nhiet'],
        ];

        $trayLink = self::resolveLink(
            ['label' => 'CPU Tray', 'category' => 'cpu', 'attrs' => ['cpu_packaging' => 'Tray']],
            $coverage
        );
        $allCpuLink = self::resolveLink(['label' => 'Tất cả CPU', 'category' => 'cpu'], $coverage);
        $cpuTray = [];
        if ($trayLink !== null) {
            $cpuTray[] = ['label' => 'CPU Tray', 'category' => 'cpu', 'attrs' => ['cpu_packaging' => 'Tray']];
        }
        if ($allCpuLink !== null) {
            $cpuTray[] = ['label' => 'Tất cả CPU', 'category' => 'cpu'];
        }
        $cpuTrayTitle = $trayLink !== null ? 'CPU Tray' : 'CPU';

        $definitions = [
            ['title' => 'CPU Intel', 'items' => $cpuIntel, 'compact' => false],
            ['title' => 'CPU AMD', 'items' => $cpuAmd, 'compact' => false],
            ['title' => 'Mainboard', 'items' => $mainboard, 'compact' => true],
            ['title' => 'VGA', 'items' => $vga, 'compact' => true],
            ['title' => 'RAM', 'items' => $ram, 'compact' => false],
            ['title' => 'Ổ cứng', 'items' => $storage, 'compact' => true],
            ['title' => 'PSU', 'items' => $psu, 'compact' => false],
            ['title' => 'Case', 'items' => $case, 'compact' => false],
            ['title' => 'Tản nhiệt', 'items' => $cooling, 'compact' => false],
            ['title' => $cpuTrayTitle, 'items' => $cpuTray, 'compact' => false],
        ];

        $extraItems = [];
        foreach ($parent['children'] ?? [] as $child) {
            $childSlug = (string) ($child['slug'] ?? '');
            if ($childSlug !== '' && !in_array($childSlug, self::PARTS_KNOWN_SLUGS, true)) {
                $extraItems[] = ['label' => (string) $child['name'], 'category' => $childSlug];
            }
        }
        if ($extraItems) {
            $definitions[] = ['title' => 'Linh kiện khác', 'items' => $extraItems, 'compact' => false];
        }

        return self::resolveGroups($definitions, $coverage);
    }

    private static function buildPcGroups(array $parent, array $coverage): array
    {
        $demand = self::PC_DEMAND_ITEMS;
        $knownDemand = ['pc-gaming', 'pc-van-phong', 'pc-do-hoa', 'pc-all-in-one', 'pc-mini', 'pc-ai'];
        foreach ($parent['children'] ?? [] as $child) {
            $childSlug = (string) ($child['slug'] ?? '');
            if ($childSlug !== '' && !in_array($childSlug, $knownDemand, true)) {
                $demand[] = ['label' => (string) $child['name'], 'category' => $childSlug];
            }
        }
        $demand[] = ['label' => 'Build PC Studio', 'href' => 'build-pc.php', 'always' => true];

        $gpuConfig = [
            ['label' => 'RTX 50 series', 'category' => 'pc-rap-san', 'attrs' => ['gpu_series' => 'RTX 50 series']],
            ['label' => 'RTX 5090', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5090']],
            ['label' => 'RTX 5080', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5080']],
            ['label' => 'RTX 5070 & 5070 Ti', 'category' => 'pc-rap-san', 'attrs' => ['gpu_tier' => 'RTX 5070 & 5070 Ti']],
            ['label' => 'RTX 5070', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5070']],
            ['label' => 'RTX 5070 Ti', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5070 Ti']],
            ['label' => 'RTX 5060 & 5060 Ti', 'category' => 'pc-rap-san', 'attrs' => ['gpu_tier' => 'RTX 5060 & 5060 Ti']],
            ['label' => 'RTX 5060', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5060']],
            ['label' => 'RTX 5060 Ti', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5060 Ti']],
            ['label' => 'RTX 5050', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 5050']],
            ['label' => 'RTX 3060', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 3060']],
            ['label' => 'RTX 3050', 'category' => 'pc-rap-san', 'attrs' => ['gpu_model' => 'RTX 3050']],
        ];

        $brands = [];
        foreach (self::PC_BRANDS as $slug => $name) {
            $brands[] = ['label' => $name, 'category' => 'pc-rap-san', 'brand' => $slug];
        }

        $prices = [];
        foreach (self::PC_PRICE_TIERS as $tier) {
            $prices[] = ['label' => $tier['label'], 'category' => 'pc-rap-san', 'min_price' => $tier['min']];
        }

        $pcIntel = [
            ['label' => 'Core Ultra', 'category' => 'pc-rap-san', 'attrs' => ['cpu_family' => 'Core Ultra']],
            [
                'label' => 'Core Ultra 200S',
                'category' => 'pc-rap-san',
                'attrs' => ['cpu_family' => 'Core Ultra', 'cpu_generation' => '200S'],
                'fallback_attrs' => ['cpu_generation' => '200S'],
            ],
        ];
        foreach (['Core i3', 'Core i5', 'Core i7', 'Core i9'] as $fam) {
            $pcIntel[] = ['label' => $fam, 'category' => 'pc-rap-san', 'attrs' => ['cpu_family' => $fam]];
        }

        $pcAmd = [];
        foreach (['Ryzen 5', 'Ryzen 7', 'Ryzen 9'] as $fam) {
            $pcAmd[] = ['label' => $fam, 'category' => 'pc-rap-san', 'attrs' => ['cpu_family' => $fam]];
        }

        return self::resolveGroups([
            ['title' => 'Nhu cầu', 'items' => $demand, 'compact' => false],
            ['title' => 'Cấu hình VGA', 'items' => $gpuConfig, 'compact' => false],
            ['title' => 'Thương hiệu', 'items' => $brands, 'compact' => false],
            ['title' => 'Phân khúc giá', 'items' => $prices, 'compact' => false],
            ['title' => 'PC Intel', 'items' => $pcIntel, 'compact' => false],
            ['title' => 'PC AMD', 'items' => $pcAmd, 'compact' => false],
        ], $coverage);
    }

    private static function resolveGroups(array $definitions, array $coverage): array
    {
        $groups = [];
        foreach ($definitions as $def) {
            $links = [];
            foreach ($def['items'] as $item) {
                $resolved = self::resolveLink($item, $coverage);
                if ($resolved !== null) {
                    $links[] = $resolved;
                }
            }
            if ($links) {
                $groups[] = [
                    'title' => $def['title'],
                    'compact' => !empty($def['compact']),
                    'links' => $links,
                ];
            }
        }
        return $groups;
    }

    private static function resolveLink(array $item, array $coverage): ?array
    {
        if (!empty($item['always'])) {
            return [
                'label' => $item['label'],
                'url' => (string) $item['href'],
                'span' => !empty($item['span']),
            ];
        }

        $attrs = $item['attrs'] ?? [];
        if (self::matchesItem($item, $attrs, $coverage)) {
            return [
                'label' => $item['label'],
                'url' => self::buildCatalogUrl($item, $attrs),
                'span' => !empty($item['span']),
            ];
        }

        if (!empty($item['fallback_attrs']) && self::matchesItem($item, $item['fallback_attrs'], $coverage)) {
            return [
                'label' => $item['label'],
                'url' => self::buildCatalogUrl($item, $item['fallback_attrs']),
                'span' => !empty($item['span']),
            ];
        }

        return null;
    }

    private static function matchesItem(array $item, array $attrs, array $coverage): bool
    {
        $catSlug = (string) ($item['category'] ?? '');
        $catIds = $coverage['scopeIds'][$catSlug] ?? [];
        if (!$catIds) {
            return false;
        }

        $brand = isset($item['brand']) ? strtolower((string) $item['brand']) : null;
        $minPrice = isset($item['min_price']) ? (float) $item['min_price'] : null;
        $maxPrice = isset($item['max_price']) ? (float) $item['max_price'] : null;

        foreach ($catIds as $cid) {
            foreach ($coverage['skusByCat'][$cid] ?? [] as $sku) {
                if ($brand !== null && $sku['brand'] !== $brand) {
                    continue;
                }
                if ($minPrice !== null && $sku['price'] < $minPrice) {
                    continue;
                }
                if ($maxPrice !== null && $sku['price'] > $maxPrice) {
                    continue;
                }
                if ($attrs && !self::skuMatchesAttrs($sku, $attrs, $coverage)) {
                    continue;
                }
                return true;
            }
        }
        return false;
    }

    private static function skuMatchesAttrs(array $sku, array $attrs, array $coverage): bool
    {
        $pid = $sku['pid'];
        $vid = $sku['vid'];
        foreach ($attrs as $code => $expected) {
            $entries = $coverage['varAttrs'][$vid][$code] ?? $coverage['prodAttrs'][$pid][$code] ?? [];
            if (!self::attrMatches($entries, (string) $expected)) {
                return false;
            }
        }
        return true;
    }

    private static function attrMatches(array $entries, string $expected): bool
    {
        if (!$entries) {
            return false;
        }
        $isNum = is_numeric($expected);
        $expectedNum = $isNum ? (float) $expected : 0.0;
        $expectedLower = mb_strtolower($expected, 'UTF-8');
        foreach ($entries as $entry) {
            if (mb_strtolower($entry['text'], 'UTF-8') === $expectedLower) {
                return true;
            }
            if ($isNum && $entry['num'] !== null && abs($entry['num'] - $expectedNum) < 0.0001) {
                return true;
            }
        }
        return false;
    }

    private static function buildCatalogUrl(array $item, array $attrs): string
    {
        $query = ['category' => (string) $item['category']];
        if (!empty($item['brand'])) {
            $query['brand'] = (string) $item['brand'];
        }
        if (isset($item['min_price'])) {
            $query['min_price'] = (string) $item['min_price'];
        }
        if (isset($item['max_price'])) {
            $query['max_price'] = (string) $item['max_price'];
        }
        foreach ($attrs as $code => $value) {
            $query['attr_' . $code] = (string) $value;
        }
        return 'catalog.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
