<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{CategoryModel, SalesReportModel};
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/**
 * Computes itemized sales revenue, proportionally reconciled order discounts, and recorded export costs.
 */
final class SalesReportService
{
    public const CHANNELS = [
        'online' => 'Đơn online',
        'offline_pos' => 'Bán tại quầy (POS)',
    ];

    public static function defaultRange(): array
    {
        $tz = new DateTimeZone((string) app_config('timezone', 'Asia/Ho_Chi_Minh'));
        $today = new DateTimeImmutable('today', $tz);
        return [
            'from' => $today->format('Y-m-01'),
            'to' => $today->format('Y-m-d'),
        ];
    }

    /**
     * Validates and normalizes filter inputs before running queries or emitting exports.
     */
    public static function normalizeFilters(array $input): array
    {
        $defaults = self::defaultRange();
        $rawFrom = isset($input['from']) && is_string($input['from']) ? trim($input['from']) : '';
        $rawTo = isset($input['to']) && is_string($input['to']) ? trim($input['to']) : '';
        $fromStr = $rawFrom !== '' ? $rawFrom : $defaults['from'];
        $toStr = $rawTo !== '' ? $rawTo : $defaults['to'];

        $fromDate = AdminReports::date($fromStr);
        $toDate = AdminReports::date($toStr);
        if (!$fromDate || !$toDate) {
            throw new DomainException('Ngày lọc không hợp lệ (định dạng YYYY-MM-DD).');
        }
        if ($fromDate > $toDate) {
            throw new DomainException('Khoảng ngày không hợp lệ: Từ ngày phải trước hoặc bằng Đến ngày.');
        }

        $channel = isset($input['channel']) && is_string($input['channel']) ? trim($input['channel']) : '';
        if ($channel !== '' && !isset(self::CHANNELS[$channel])) {
            throw new DomainException('Kênh bán hàng không hợp lệ.');
        }

        $catRaw = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
        $categoryId = null;
        $categoryIds = null;
        if ($catRaw !== '') {
            if (!preg_match('/^[1-9]\d*$/D', $catRaw)) {
                throw new DomainException('Danh mục lọc không hợp lệ.');
            }
            $categoryId = (int) $catRaw;
            $categoryIds = CategoryModel::expandIds($categoryId);
            if (!$categoryIds) {
                throw new DomainException('Danh mục không tồn tại.');
            }
        }

        $brandRaw = isset($input['brand']) && is_string($input['brand']) ? trim($input['brand']) : '';
        $brandId = null;
        if ($brandRaw !== '') {
            if (!preg_match('/^[1-9]\d*$/D', $brandRaw)) {
                throw new DomainException('Thương hiệu lọc không hợp lệ.');
            }
            $brandId = (int) $brandRaw;
            $validBrands = array_column(CategoryModel::brandsIncludingInactive(), 'id');
            if (!in_array($brandId, array_map('intval', $validBrands), true)) {
                throw new DomainException('Thương hiệu không tồn tại.');
            }
        }

        return [
            'from' => $fromDate->format('Y-m-d'),
            'to' => $toDate->format('Y-m-d'),
            'to_exclusive' => $toDate->modify('+1 day')->format('Y-m-d'),
            'category' => $categoryId !== null ? (string) $categoryId : '',
            'category_id' => $categoryId,
            'category_ids' => $categoryIds,
            'brand' => $brandId !== null ? (string) $brandId : '',
            'brand_id' => $brandId,
            'channel' => $channel,
        ];
    }

    /**
     * Generates the full reconciled sales report dataset for validated filters.
     */
    public static function generate(array $filters): array
    {
        $fromStart = $filters['from'] . ' 00:00:00';
        $toExclusive = $filters['to_exclusive'] . ' 00:00:00';
        $channel = $filters['channel'];

        $rawLines = SalesReportModel::qualifyingOrderLines($fromStart, $toExclusive, $channel);
        $directCosts = $rawLines ? SalesReportModel::directCostsByOrderItem($fromStart, $toExclusive, $channel) : [];
        $bundleCosts = $rawLines ? SalesReportModel::bundleCostsByOrderItem($fromStart, $toExclusive, $channel) : [];

        $linesByOrder = [];
        foreach ($rawLines as $line) {
            $linesByOrder[(int) $line['order_id']][] = $line;
        }

        $allowedCategoryMap = $filters['category_ids'] !== null
            ? array_fill_keys($filters['category_ids'], true)
            : null;
        $brandFilter = $filters['brand_id'];

        $groups = [];
        $matchedOrderIds = [];
        $totalQty = 0;
        $totalRevenueMinor = '0';
        $totalCostMinor = '0';
        $unavailableItemCount = 0;

        foreach ($linesByOrder as $orderId => $orderLines) {
            usort($orderLines, static fn (array $a, array $b) => (int) $a['order_item_id'] <=> (int) $b['order_item_id']);
            $netByItemId = self::allocateOrderNets($orderLines);

            foreach ($orderLines as $line) {
                $catId = $line['category_id'] === null ? null : (int) $line['category_id'];
                $brandId = $line['brand_id'] === null ? null : (int) $line['brand_id'];

                if ($allowedCategoryMap !== null && ($catId === null || !isset($allowedCategoryMap[$catId]))) {
                    continue;
                }
                if ($brandFilter !== null && $brandId !== $brandFilter) {
                    continue;
                }

                $oiId = (int) $line['order_item_id'];
                $qty = (int) $line['quantity'];
                $netMinor = $netByItemId[$oiId];
                [$costAvailable, $costMinor] = self::resolveItemCostMinor($line, $directCosts, $bundleCosts);

                $matchedOrderIds[$orderId] = true;
                $sku = (string) $line['sku_snapshot'];
                $name = (string) $line['product_name_snapshot'];
                $key = $sku . "\0" . $name;

                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'sku' => $sku,
                        'product_name' => $name,
                        'category_label' => self::categoryLabel($line),
                        'brand_name' => self::brandLabel($line),
                        'qty' => 0,
                        'net_minor' => '0',
                        'cost_minor' => '0',
                        'cost_available' => true,
                        'missing_cost_lines' => 0,
                        'line_count' => 0,
                    ];
                } elseif ($line['category_name'] !== null || $line['brand_name'] !== null) {
                    $groups[$key]['category_label'] = self::categoryLabel($line);
                    $groups[$key]['brand_name'] = self::brandLabel($line);
                }

                $groups[$key]['qty'] += $qty;
                $groups[$key]['line_count']++;
                $groups[$key]['net_minor'] = self::addInt($groups[$key]['net_minor'], $netMinor);

                $totalQty += $qty;
                $totalRevenueMinor = self::addInt($totalRevenueMinor, $netMinor);

                if ($costAvailable && $costMinor !== null) {
                    $groups[$key]['cost_minor'] = self::addInt($groups[$key]['cost_minor'], $costMinor);
                    $totalCostMinor = self::addInt($totalCostMinor, $costMinor);
                } else {
                    $groups[$key]['cost_available'] = false;
                    $groups[$key]['missing_cost_lines']++;
                    $unavailableItemCount++;
                }
            }
        }

        $rows = [];
        $unavailableRowCount = 0;
        foreach ($groups as $group) {
            $hasCost = $group['cost_available'];
            $netMinor = $group['net_minor'];
            $costMinor = $hasCost ? $group['cost_minor'] : null;
            $profitMinor = $hasCost && $costMinor !== null ? self::subInt($netMinor, $costMinor) : null;
            if (!$hasCost) {
                $unavailableRowCount++;
            }

            $rows[] = [
                'sku' => $group['sku'],
                'product_name' => $group['product_name'],
                'category_label' => $group['category_label'],
                'brand_name' => $group['brand_name'],
                'qty' => $group['qty'],
                'net_minor' => $netMinor,
                'cost_minor' => $costMinor,
                'profit_minor' => $profitMinor,
                'cost_available' => $hasCost,
                'missing_cost_lines' => $group['missing_cost_lines'],
                'net_display' => self::formatMinorVnd($netMinor),
                'cost_display' => $hasCost && $costMinor !== null ? self::formatMinorVnd($costMinor) : null,
                'profit_display' => $hasCost && $profitMinor !== null ? self::formatMinorVnd($profitMinor) : null,
                'net_csv' => self::minorToCsvNumber($netMinor),
                'cost_csv' => $hasCost && $costMinor !== null ? self::minorToCsvNumber($costMinor) : null,
                'profit_csv' => $hasCost && $profitMinor !== null ? self::minorToCsvNumber($profitMinor) : null,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $cmpRev = self::cmpInt($b['net_minor'], $a['net_minor']);
            if ($cmpRev !== 0) {
                return $cmpRev;
            }
            return ($b['qty'] <=> $a['qty'])
                ?: strcmp($a['sku'], $b['sku'])
                ?: strcmp($a['product_name'], $b['product_name']);
        });

        $totalsCostAvailable = $unavailableItemCount === 0;
        $totalProfitMinor = $totalsCostAvailable ? self::subInt($totalRevenueMinor, $totalCostMinor) : null;

        return [
            'rows' => $rows,
            'summary' => [
                'order_count' => count($matchedOrderIds),
                'sku_count' => count($rows),
                'total_qty' => $totalQty,
                'net_minor' => $totalRevenueMinor,
                'cost_minor' => $totalsCostAvailable ? $totalCostMinor : null,
                'profit_minor' => $totalProfitMinor,
                'cost_available' => $totalsCostAvailable,
                'unavailable_row_count' => $unavailableRowCount,
                'unavailable_item_count' => $unavailableItemCount,
                'net_display' => self::formatMinorVnd($totalRevenueMinor),
                'cost_display' => $totalsCostAvailable ? self::formatMinorVnd($totalCostMinor) : null,
                'profit_display' => $totalsCostAvailable && $totalProfitMinor !== null ? self::formatMinorVnd($totalProfitMinor) : null,
            ],
        ];
    }

    /**
     * Allocates order-wide discount across ALL items of an order prior to catalog filtering.
     *
     * @param array<int, array<string, mixed>> $orderLines Sorted deterministically by order_item_id ASC.
     * @return array<int, string> Map of order_item_id => net merchandise revenue in scale-2 minor units.
     */
    private static function allocateOrderNets(array $orderLines): array
    {
        $subtotalMinor = '0';
        $lineMinors = [];
        foreach ($orderLines as $line) {
            $oiId = (int) $line['order_item_id'];
            $minor = self::decimalToMinor((string) $line['line_total']);
            $lineMinors[$oiId] = $minor;
            $subtotalMinor = self::addInt($subtotalMinor, $minor);
        }

        $discountMinor = self::decimalToMinor((string) ($orderLines[0]['order_discount_amount'] ?? '0'));
        if (self::cmpInt($subtotalMinor, '0') <= 0 || self::cmpInt($discountMinor, '0') <= 0) {
            return $lineMinors;
        }

        $shares = [];
        $allocatedSum = '0';
        foreach ($orderLines as $line) {
            $oiId = (int) $line['order_item_id'];
            $lineMinor = $lineMinors[$oiId];
            if (self::cmpInt($lineMinor, '0') <= 0) {
                $shares[] = ['id' => $oiId, 'floor' => '0', 'rem' => '0'];
                continue;
            }
            $product = self::mulUint($discountMinor, $lineMinor);
            [$floor, $rem] = self::divModUint($product, $subtotalMinor);
            $shares[] = ['id' => $oiId, 'floor' => $floor, 'rem' => $rem];
            $allocatedSum = self::addInt($allocatedSum, $floor);
        }

        $leftoverMinor = (int) self::subInt($discountMinor, $allocatedSum);
        $byRem = $shares;
        usort($byRem, static function (array $a, array $b): int {
            $cmp = self::cmpInt($b['rem'], $a['rem']);
            return $cmp !== 0 ? $cmp : ($a['id'] <=> $b['id']);
        });

        $extra = [];
        for ($i = 0; $i < $leftoverMinor && $i < count($byRem); $i++) {
            $extra[$byRem[$i]['id']] = '1';
        }

        $nets = [];
        foreach ($shares as $share) {
            $id = $share['id'];
            $lineDiscount = isset($extra[$id]) ? self::addInt($share['floor'], '1') : $share['floor'];
            $nets[$id] = self::subInt($lineMinors[$id], $lineDiscount);
        }

        return $nets;
    }

    /**
     * Resolves exact recorded sale-receipt cost and completeness for a direct item or bundled PC.
     *
     * @return array{0: bool, 1: ?string}
     */
    private static function resolveItemCostMinor(array $line, array $directCosts, array $bundleCosts): array
    {
        $oiId = (int) $line['order_item_id'];
        $qty = (int) $line['quantity'];
        $bundle = $bundleCosts[$oiId] ?? null;

        if ($bundle !== null && $bundle['component_count'] > 0) {
            if ($bundle['complete_component_count'] !== $bundle['component_count']) {
                return [false, null];
            }
            return [true, self::decimalToMinor((string) $bundle['cost_total'])];
        }

        $direct = $directCosts[$oiId] ?? null;
        if (($line['product_type_snapshot'] ?? '') === 'prebuilt_pc') {
            if ($direct && $direct['receipt_line_count'] > 0 && $direct['exported_qty'] === $qty) {
                return [true, self::decimalToMinor((string) $direct['cost_total'])];
            }
            return [false, null];
        }

        if ($direct && $direct['receipt_line_count'] > 0 && $direct['exported_qty'] === $qty) {
            return [true, self::decimalToMinor((string) $direct['cost_total'])];
        }

        return [false, null];
    }

    private static function categoryLabel(array $line): string
    {
        if ($line['category_name'] === null) {
            return 'Chưa phân loại';
        }
        $name = (string) $line['category_name'];
        $parent = $line['category_parent_name'] !== null ? (string) $line['category_parent_name'] : '';
        $base = $parent !== '' ? ($parent . ' › ' . $name) : $name;
        return empty($line['category_active']) ? ($base . ' (Ngừng)') : $base;
    }

    private static function brandLabel(array $line): string
    {
        if ($line['brand_name'] === null) {
            return '—';
        }
        $name = (string) $line['brand_name'];
        return empty($line['brand_active']) ? ($name . ' (Ngừng)') : $name;
    }

    public static function formatMinorVnd(string $minor): string
    {
        $neg = str_starts_with($minor, '-');
        $abs = $neg ? substr($minor, 1) : $minor;
        if (strlen($abs) < 3) {
            $abs = str_pad($abs, 3, '0', STR_PAD_LEFT);
        }
        $whole = substr($abs, 0, -2);
        $frac = substr($abs, -2);
        $wholeFormatted = self::groupThousands($whole);
        $prefix = $neg ? '−' : '';
        if ($frac === '00') {
            return $prefix . $wholeFormatted . ' ₫';
        }
        return $prefix . $wholeFormatted . ',' . $frac . ' ₫';
    }

    public static function minorToCsvNumber(string $minor): string
    {
        $neg = str_starts_with($minor, '-');
        $abs = $neg ? substr($minor, 1) : $minor;
        if ($abs === '0') {
            return '0';
        }
        if (strlen($abs) < 3) {
            $abs = str_pad($abs, 3, '0', STR_PAD_LEFT);
        }
        $whole = substr($abs, 0, -2);
        $frac = substr($abs, -2);
        $prefix = $neg ? '-' : '';
        return $frac === '00' ? ($prefix . $whole) : ($prefix . $whole . '.' . $frac);
    }

    private static function groupThousands(string $digits): string
    {
        $digits = ltrim($digits, '0') ?: '0';
        $parts = [];
        while (strlen($digits) > 3) {
            $parts[] = substr($digits, -3);
            $digits = substr($digits, 0, -3);
        }
        $parts[] = $digits;
        return implode('.', array_reverse($parts));
    }

    private static function decimalToMinor(string $val): string
    {
        $val = trim($val);
        if ($val === '' || $val === '0') {
            return '0';
        }
        $neg = str_starts_with($val, '-');
        $unsigned = ltrim($val, '+-');
        [$whole, $frac] = array_pad(explode('.', $unsigned, 2), 2, '');
        $whole = preg_replace('/\D+/', '', $whole) ?: '0';
        $frac = substr(str_pad(preg_replace('/\D+/', '', $frac) ?: '', 2, '0'), 0, 2);
        $digits = ltrim($whole . $frac, '0');
        if ($digits === '') {
            return '0';
        }
        return ($neg ? '-' : '') . $digits;
    }

    private static function cmpUint(string $a, string $b): int
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
    }

    private static function cmpInt(string $a, string $b): int
    {
        $negA = str_starts_with($a, '-');
        $negB = str_starts_with($b, '-');
        if ($negA !== $negB) {
            return $negA ? -1 : 1;
        }
        $absA = $negA ? substr($a, 1) : $a;
        $absB = $negB ? substr($b, 1) : $b;
        $cmp = self::cmpUint($absA, $absB);
        return $negA ? -$cmp : $cmp;
    }

    private static function addUint(string $a, string $b): string
    {
        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $carry = 0;
        $out = '';
        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $sum = $carry + ($i >= 0 ? (int) $a[$i--] : 0) + ($j >= 0 ? (int) $b[$j--] : 0);
            $out .= (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }
        return ltrim(strrev($out), '0') ?: '0';
    }

    private static function subUint(string $a, string $b): string
    {
        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $borrow = 0;
        $out = '';
        while ($i >= 0) {
            $diff = (int) $a[$i--] - ($j >= 0 ? (int) $b[$j--] : 0) - $borrow;
            if ($diff < 0) {
                $diff += 10;
                $borrow = 1;
            } else {
                $borrow = 0;
            }
            $out .= (string) $diff;
        }
        return ltrim(strrev($out), '0') ?: '0';
    }

    private static function addInt(string $a, string $b): string
    {
        $negA = str_starts_with($a, '-');
        $negB = str_starts_with($b, '-');
        $absA = $negA ? substr($a, 1) : $a;
        $absB = $negB ? substr($b, 1) : $b;

        if ($negA === $negB) {
            $sum = self::addUint($absA, $absB);
            return ($negA && $sum !== '0') ? ('-' . $sum) : $sum;
        }
        $cmp = self::cmpUint($absA, $absB);
        if ($cmp === 0) {
            return '0';
        }
        if ($cmp > 0) {
            $diff = self::subUint($absA, $absB);
            return ($negA && $diff !== '0') ? ('-' . $diff) : $diff;
        }
        $diff = self::subUint($absB, $absA);
        return ($negB && $diff !== '0') ? ('-' . $diff) : $diff;
    }

    private static function subInt(string $a, string $b): string
    {
        if ($b === '0') {
            return $a;
        }
        $negated = str_starts_with($b, '-') ? substr($b, 1) : ('-' . $b);
        return self::addInt($a, $negated);
    }

    private static function mulUint(string $a, string $b): string
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        if ($a === '0' || $b === '0') {
            return '0';
        }
        $lenA = strlen($a);
        $lenB = strlen($b);
        $res = array_fill(0, $lenA + $lenB, 0);
        for ($i = $lenA - 1; $i >= 0; $i--) {
            $da = (int) $a[$i];
            for ($j = $lenB - 1; $j >= 0; $j--) {
                $sum = $res[$i + $j + 1] + $da * (int) $b[$j];
                $res[$i + $j + 1] = $sum % 10;
                $res[$i + $j] += intdiv($sum, 10);
            }
        }
        return ltrim(implode('', $res), '0') ?: '0';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function divModUint(string $num, string $den): array
    {
        $num = ltrim($num, '0') ?: '0';
        $den = ltrim($den, '0') ?: '0';
        if (self::cmpUint($num, $den) < 0) {
            return ['0', $num];
        }
        $q = '';
        $rem = '0';
        $len = strlen($num);
        for ($i = 0; $i < $len; $i++) {
            $rem = ($rem === '0') ? $num[$i] : ($rem . $num[$i]);
            $digit = 0;
            while (self::cmpUint($rem, $den) >= 0) {
                $rem = self::subUint($rem, $den);
                $digit++;
            }
            $q .= (string) $digit;
        }
        return [ltrim($q, '0') ?: '0', ltrim($rem, '0') ?: '0'];
    }
}
